<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class ExpenseCsvController extends Controller
{
    public const MAX_ROWS = 2000;

    private const HEADER = ['fecha', 'monto', 'categoria', 'pago', 'descripcion'];

    /**
     * The expenses of a month as CSV (used by "Copiar CSV").
     */
    public function export(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $month = $this->month($request);

        $rows = $user->expenses()
            ->whereBetween('spent_on', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->orderBy('spent_on')
            ->orderBy('id')
            ->get()
            ->map(fn ($expense) => [
                $expense->spent_on->toDateString(),
                Money::format($expense->amount_cents),
                $expense->category->label(),
                $expense->payment_method->label(),
                (string) $expense->description,
            ]);

        $lines = [$this->line(self::HEADER)];

        foreach ($rows as $row) {
            $lines[] = $this->line($row);
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="gastos-'.$month->format('Y-m').'.csv"',
        ]);
    }

    /**
     * Import expenses from a CSV with the columns: fecha, monto, categoria, pago, descripcion.
     * Either every row is valid and imported, or nothing is imported.
     */
    public function import(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $request->validate(
            ['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']],
            [
                'file.required' => 'Elige un archivo CSV.',
                'file.mimes' => 'El archivo debe ser .csv',
                'file.max' => 'El archivo CSV puede pesar hasta 2 MB.',
            ],
        );

        $contents = (string) file_get_contents($request->file('file')->getRealPath());
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents; // strip UTF-8 BOM

        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $lines = array_values(array_filter(
            preg_split('/\r\n|\r|\n/', $contents) ?: [],
            fn (string $line) => trim($line) !== '',
        ));

        if ($lines === []) {
            throw ValidationException::withMessages(['file' => 'El archivo está vacío.']);
        }

        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';

        $firstRow = array_map(fn ($cell) => mb_strtolower(trim((string) $cell)), str_getcsv($lines[0], $delimiter, '"', ''));
        if (in_array('fecha', $firstRow, true) || in_array('monto', $firstRow, true)) {
            array_shift($lines);
        }

        if (count($lines) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Máximo '.self::MAX_ROWS.' filas por archivo.']);
        }

        $records = [];
        $errors = [];

        foreach ($lines as $index => $line) {
            $rowNumber = $index + 1;
            $cells = array_map(fn ($cell) => trim((string) $cell), str_getcsv($line, $delimiter, '"', ''));
            [$date, $amount, $category, $payment, $description] = array_pad($cells, 5, '');

            $parsedDate = $this->parseDate($date);
            $cents = Money::toCents($amount);
            $categoryCase = $category === '' ? ExpenseCategory::Other : ExpenseCategory::fromInput($category);
            $paymentCase = $payment === '' ? PaymentMethod::Other : PaymentMethod::fromInput($payment);

            $problem = match (true) {
                $parsedDate === null => "fecha \"{$date}\" no válida (usa AAAA-MM-DD o DD/MM/AAAA)",
                $cents === null || $cents < 1 => "monto \"{$amount}\" no válido",
                $categoryCase === null => "categoría \"{$category}\" desconocida",
                $paymentCase === null => "forma de pago \"{$payment}\" desconocida",
                mb_strlen($description) > 255 => 'descripción de más de 255 caracteres',
                default => null,
            };

            if ($problem !== null) {
                $errors[] = "Fila {$rowNumber}: {$problem}";

                continue;
            }

            $records[] = [
                'spent_on' => $parsedDate,
                'amount_cents' => $cents,
                'category' => $categoryCase,
                'payment_method' => $paymentCase,
                'description' => $description === '' ? null : $description,
            ];
        }

        if ($errors !== []) {
            $shown = array_slice($errors, 0, 5);
            $more = count($errors) - count($shown);

            throw ValidationException::withMessages([
                'file' => 'No se importó nada. '.implode('. ', $shown).($more > 0 ? " (y {$more} errores más)" : '').'.',
            ]);
        }

        if ($records === []) {
            throw ValidationException::withMessages(['file' => 'El archivo no tiene filas de gastos.']);
        }

        DB::transaction(function () use ($user, $records) {
            foreach ($records as $record) {
                $user->expenses()->create($record);
            }
        });

        $count = count($records);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $count === 1 ? 'Se importó 1 gasto.' : "Se importaron {$count} gastos.",
        ]);

        return back();
    }

    private function parseDate(string $value): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'j/n/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value);
            } catch (Throwable) {
                continue;
            }

            if ($date !== null && $date->format($format) === $value && $date->year >= 2000 && $date->year <= 2100) {
                return $date->toDateString();
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $cells
     */
    private function line(array $cells): string
    {
        return implode(',', array_map(function (string $cell) {
            // Neutralise spreadsheet formula injection, then quote when needed.
            if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@'], true) && ! is_numeric($cell)) {
                $cell = "'".$cell;
            }

            return preg_match('/[",\n\r]/', $cell) ? '"'.str_replace('"', '""', $cell).'"' : $cell;
        }, $cells));
    }

    private function month(Request $request): CarbonImmutable
    {
        $value = $request->query('mes');

        if (is_string($value) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/', $value, $m)) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1)->startOfDay();
        }

        return now()->startOfMonth();
    }
}
