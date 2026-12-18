<?php

use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseCsvController;
use App\Http\Controllers\ExpenseDocumentController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\SriController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/gastos')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('gastos', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('gastos/nuevo', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('gastos', [ExpenseController::class, 'store'])->name('expenses.store');

    Route::get('gastos/csv', [ExpenseCsvController::class, 'export'])->name('expenses.csv.export');
    Route::post('gastos/csv', [ExpenseCsvController::class, 'import'])
        ->middleware('throttle:10,1')
        ->name('expenses.csv.import');

    Route::middleware('throttle:30,1')->group(function () {
        Route::get('sri/contribuyente', [SriController::class, 'taxpayer'])->name('sri.taxpayer');
        Route::put('sri/mi-ruc', [SriController::class, 'saveRuc'])->name('sri.ruc.save');
        Route::delete('sri/mi-ruc', [SriController::class, 'forgetRuc'])->name('sri.ruc.forget');
        Route::post('sri/comprobante', [SriController::class, 'document'])->name('sri.document');
    });

    Route::get('gastos/{expense}', [ExpenseController::class, 'show'])->whereNumber('expense')->name('expenses.show');
    Route::get('gastos/{expense}/ride', [ExpenseDocumentController::class, 'ride'])->name('expenses.ride');
    Route::get('gastos/{expense}/xml', [ExpenseDocumentController::class, 'xml'])->name('expenses.xml');
    Route::get('gastos/{expense}/editar', [ExpenseController::class, 'edit'])->name('expenses.edit');
    Route::put('gastos/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('gastos/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    Route::get('gastos/{expense}/facturas/{receipt}', [ExpenseReceiptController::class, 'show'])
        ->name('expenses.receipts.show');
    Route::delete('gastos/{expense}/facturas/{receipt}', [ExpenseReceiptController::class, 'destroy'])
        ->name('expenses.receipts.destroy');
});

require __DIR__.'/settings.php';
