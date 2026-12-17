<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $expense_id
 * @property string $path
 * @property string|null $original_name
 * @property string|null $mime_type
 * @property int $size
 */
#[Fillable(['path', 'original_name', 'mime_type', 'size'])]
class ExpenseReceipt extends Model
{
    protected static function booted(): void
    {
        // Remove the file from disk when the record goes away.
        static::deleting(function (ExpenseReceipt $receipt) {
            Storage::disk('local')->delete($receipt->path);
        });
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
