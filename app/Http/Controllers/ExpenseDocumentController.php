<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument;
use App\Models\Expense;
use App\Support\Code128;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The SRI invoice linked to an expense: printable RIDE and the original XML.
 */
class ExpenseDocumentController extends Controller
{
    /**
     * RIDE (Representación Impresa del Documento Electrónico), built from the stored XML.
     */
    public function ride(Request $request, Expense $expense): View
    {
        $document = $this->document($request, $expense);
        $invoice = $document->parsed();

        // Subtotals per IVA rate, as printed on the RIDE.
        $subtotals = [];
        foreach ($invoice['totals']['taxes'] as $tax) {
            if ($tax['code'] === '2') {
                $subtotals[] = ['label' => 'SUBTOTAL '.mb_strtoupper(str_replace('IVA ', '', $tax['label'])), 'value' => $tax['base']];
            }
        }

        return view('ride', [
            'document' => $document,
            'invoice' => $invoice,
            'subtotals' => $subtotals,
            'barcode' => Code128::svg($document->access_key, 46),
        ]);
    }

    public function xml(Request $request, Expense $expense): Response
    {
        $document = $this->document($request, $expense);

        return response($document->xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="factura-'.$document->number.'.xml"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function document(Request $request, Expense $expense): ElectronicDocument
    {
        abort_unless($expense->user_id === $request->user()?->id, 404);

        $document = $expense->electronicDocument;
        abort_if($document === null, 404);

        return $document;
    }
}
