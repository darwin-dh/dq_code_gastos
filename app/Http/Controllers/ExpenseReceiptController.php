<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseReceipt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseReceiptController extends Controller
{
    public function show(Request $request, Expense $expense, ExpenseReceipt $receipt): StreamedResponse
    {
        $this->authorizeReceipt($request, $expense, $receipt);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($receipt->path), 404);

        return $disk->response($receipt->path, $receipt->original_name, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Expense $expense, ExpenseReceipt $receipt): RedirectResponse
    {
        $this->authorizeReceipt($request, $expense, $receipt);

        $receipt->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Imagen eliminada.']);

        return back();
    }

    private function authorizeReceipt(Request $request, Expense $expense, ExpenseReceipt $receipt): void
    {
        abort_unless(
            $expense->user_id === $request->user()?->id && $receipt->expense_id === $expense->id,
            404,
        );
    }
}
