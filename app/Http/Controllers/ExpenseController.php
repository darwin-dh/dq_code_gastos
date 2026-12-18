<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Http\Requests\ExpenseRequest;
use App\Models\ElectronicDocument;
use App\Models\Expense;
use App\Models\ExpenseReceipt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    /**
     * Monthly summary: total, yearly evolution, breakdown by category and the list of expenses.
     */
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $month = $this->month($request);

        $expenses = $user->expenses()
            ->withCount('receipts')
            ->withExists('electronicDocument')
            ->whereBetween('spent_on', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->orderByDesc('spent_on')
            ->orderByDesc('id')
            ->get();

        $total = (int) $expenses->sum('amount_cents');

        $previousMonth = $month->copy()->subMonthNoOverflow();
        $previousTotal = (int) $user->expenses()
            ->whereBetween('spent_on', [$previousMonth->copy()->startOfMonth(), $previousMonth->copy()->endOfMonth()])
            ->sum('amount_cents');
        $hasEarlierData = $user->expenses()->where('spent_on', '<', $month->copy()->startOfMonth())->exists();

        $byCategory = $expenses
            ->groupBy(fn (Expense $expense) => $expense->category->value)
            ->map(fn ($items, $category) => [
                'value' => $category,
                'label' => ExpenseCategory::from($category)->label(),
                'total' => (int) $items->sum('amount_cents'),
                'count' => $items->count(),
            ])
            ->sortByDesc('total')
            ->values();

        return Inertia::render('expenses/Index', [
            'month' => $month->format('Y-m'),
            'summary' => [
                'total' => $total,
                'count' => $expenses->count(),
                'previousTotal' => $previousTotal,
                'isFirstMonth' => ! $hasEarlierData,
            ],
            'evolution' => $this->yearlyEvolution($user, $month->year),
            'categories' => $byCategory,
            'expenses' => $expenses->map(fn (Expense $expense) => $this->present($expense)),
        ]);
    }

    public function create(Request $request): Response
    {
        $month = $this->month($request);

        return Inertia::render('expenses/Form', [
            ...$this->formProps($request, $month),
            'expense' => null,
            'defaultDate' => $month->isSameMonth(now()) ? now()->toDateString() : $month->copy()->startOfMonth()->toDateString(),
        ]);
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $document = $this->documentToLink($request, null);

        $expense = DB::transaction(function () use ($request, $user, $document) {
            $expense = $user->expenses()->create($request->expenseData());
            $this->storeReceipts($expense, $request->file('receipts', []));
            $document?->expense()->associate($expense)->save();

            return $expense;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto guardado.']);
        Inertia::flash('saved', true);

        return to_route('expenses.create', ['mes' => $expense->spent_on->format('Y-m')]);
    }

    public function edit(Request $request, Expense $expense): Response
    {
        $this->ensureOwner($request, $expense);
        $expense->load('receipts');

        return Inertia::render('expenses/Form', [
            ...$this->formProps($request, $expense->spent_on->copy()->startOfMonth()),
            'expense' => [
                ...$this->present($expense),
                'amount' => number_format($expense->amount_cents / 100, 2, '.', ''),
                'receipts' => $expense->receipts->map(fn (ExpenseReceipt $receipt) => [
                    'id' => $receipt->id,
                    'name' => $receipt->original_name,
                    'url' => route('expenses.receipts.show', [$expense, $receipt]),
                ]),
            ],
            'defaultDate' => $expense->spent_on->toDateString(),
        ]);
    }

    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $this->ensureOwner($request, $expense);

        $existing = $expense->receipts()->count();
        $incoming = count($request->file('receipts', []));

        if ($existing + $incoming > ExpenseRequest::MAX_RECEIPTS) {
            return back()->withErrors([
                'receipts' => 'Este gasto ya tiene '.$existing.' imágenes; el máximo es '.ExpenseRequest::MAX_RECEIPTS.'.',
            ]);
        }

        $document = $this->documentToLink($request, $expense);

        DB::transaction(function () use ($request, $expense, $document) {
            $expense->update($request->expenseData());
            $this->storeReceipts($expense, $request->file('receipts', []));
            $document?->expense()->associate($expense)->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto actualizado.']);

        return to_route('expenses.index', ['mes' => $expense->spent_on->format('Y-m')]);
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        $this->ensureOwner($request, $expense);

        $month = $expense->spent_on->format('Y-m');

        DB::transaction(function () use ($expense) {
            // Delete one by one so each receipt removes its file from disk.
            $expense->receipts->each->delete();
            $expense->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto eliminado.']);

        return to_route('expenses.index', ['mes' => $month]);
    }

    /**
     * Detail of an expense, with its SRI invoice when it has one.
     */
    public function show(Request $request, Expense $expense): Response
    {
        $this->ensureOwner($request, $expense);
        $expense->load(['receipts', 'electronicDocument.items', 'electronicDocument.partner']);
        $document = $expense->electronicDocument;

        return Inertia::render('expenses/Show', [
            'expense' => [
                ...$this->present($expense),
                'receipts' => $expense->receipts->map(fn (ExpenseReceipt $receipt) => [
                    'id' => $receipt->id,
                    'name' => $receipt->original_name,
                    'url' => route('expenses.receipts.show', [$expense, $receipt]),
                ]),
            ],
            'document' => $document === null ? null : [
                'id' => $document->id,
                'access_key' => $document->access_key,
                'number' => $document->number,
                'issue_date' => $document->issue_date?->toDateString(),
                'authorization_number' => $document->authorization_number,
                'authorized_at' => $document->authorized_at,
                'environment' => $document->environment,
                'issuer' => ['ruc' => $document->issuer_ruc, 'name' => $document->issuer_name],
                'partner' => $document->partner === null ? null : [
                    'name' => $document->partner->name,
                    'trade_name' => $document->partner->trade_name,
                    'identification' => $document->partner->identification,
                    'address' => $document->partner->address,
                    'is_supplier' => $document->partner->is_supplier,
                    'is_customer' => $document->partner->is_customer,
                ],
                'buyer' => ['identification' => $document->buyer_identification, 'name' => $document->buyer_name],
                'items' => $document->items->map(fn ($item) => [
                    'code' => $item->code,
                    'description' => $item->description,
                    'quantity' => rtrim(rtrim($item->quantity, '0'), '.'),
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount_cents,
                    'subtotal' => $item->subtotal_cents,
                ]),
                'totals' => [
                    'subtotal' => $document->subtotal_cents,
                    'discount' => $document->discount_cents,
                    'tax' => $document->tax_cents,
                    'tip' => $document->tip_cents,
                    'total' => $document->total_cents,
                ],
                'ride_url' => route('expenses.ride', $expense),
                'xml_url' => route('expenses.xml', $expense),
            ],
        ]);
    }

    /**
     * The invoice linked in the request, if it can be linked to this expense.
     */
    private function documentToLink(ExpenseRequest $request, ?Expense $expense): ?ElectronicDocument
    {
        if (! $request->filled('electronic_document_id')) {
            return null;
        }

        $document = $this->user($request)->electronicDocuments()
            ->whereKey($request->integer('electronic_document_id'))
            ->firstOrFail();

        if ($document->expense_id !== null && $document->expense_id !== $expense?->id) {
            throw ValidationException::withMessages([
                'electronic_document_id' => 'Esa factura ya está registrada en otro gasto.',
            ]);
        }

        return $document;
    }

    /**
     * @param  array<int, UploadedFile>|UploadedFile|null  $files
     */
    private function storeReceipts(Expense $expense, array|UploadedFile|null $files): void
    {
        foreach (array_filter(is_array($files) ? $files : [$files]) as $file) {
            $path = $file->store('receipts/'.$expense->user_id, 'local');

            if ($path === false) {
                abort(500, 'No se pudo guardar la imagen.');
            }

            $expense->receipts()->create([
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime_type' => $file->getMimeType(),
                'size' => (int) $file->getSize(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(Request $request, CarbonImmutable $month): array
    {
        $user = $this->user($request);

        $monthQuery = $user->expenses()
            ->whereBetween('spent_on', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()]);

        return [
            'month' => $month->format('Y-m'),
            'summary' => [
                'total' => (int) (clone $monthQuery)->sum('amount_cents'),
                'count' => (clone $monthQuery)->count(),
            ],
            'categories' => ExpenseCategory::options(),
            'paymentMethods' => PaymentMethod::options(),
            'maxReceipts' => ExpenseRequest::MAX_RECEIPTS,
            'sri' => [
                'ruc' => $user->company?->ruc,
                'taxpayer' => $user->company?->toTaxpayer(),
            ],
        ];
    }

    /**
     * Totals per month (in cents) for the given year, January first.
     *
     * @return list<int>
     */
    private function yearlyEvolution(User $user, int $year): array
    {
        $totals = array_fill(0, 12, 0);

        $user->expenses()
            ->whereBetween('spent_on', ["{$year}-01-01", "{$year}-12-31"])
            ->get(['spent_on', 'amount_cents'])
            ->each(function (Expense $expense) use (&$totals) {
                $totals[$expense->spent_on->month - 1] += $expense->amount_cents;
            });

        return array_values($totals);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'amount' => $expense->amount_cents,
            'spent_on' => $expense->spent_on->toDateString(),
            'category' => $expense->category->value,
            'category_label' => $expense->category->label(),
            'payment_method' => $expense->payment_method->value,
            'payment_method_label' => $expense->payment_method->label(),
            'description' => $expense->description,
            'receipts_count' => $expense->receipts_count ?? $expense->receipts()->count(),
            'has_invoice' => (bool) ($expense->electronic_document_exists ?? $expense->electronicDocument()->exists()),
        ];
    }

    /**
     * The month being viewed, from ?mes=YYYY-MM (defaults to the current month).
     */
    private function month(Request $request): CarbonImmutable
    {
        $value = $request->query('mes');

        if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)) {
            $year = (int) $m[1];

            if ($year >= 2000 && $year <= 2100) {
                return CarbonImmutable::create($year, (int) $m[2], 1)->startOfDay();
            }
        }

        return now()->startOfMonth();
    }

    private function ensureOwner(Request $request, Expense $expense): void
    {
        // 404 instead of 403 so other users' ids are not revealed.
        abort_unless($expense->user_id === $this->user($request)->id, 404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
