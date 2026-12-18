<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $electronic_document_id
 * @property int $position
 * @property string|null $code
 * @property string|null $auxiliary_code
 * @property string $description
 * @property string $quantity
 * @property string $unit_price
 * @property int $discount_cents
 * @property int $subtotal_cents
 * @property list<array<string, string>>|null $taxes
 */
#[Fillable(['position', 'code', 'auxiliary_code', 'description', 'quantity', 'unit_price', 'discount_cents', 'subtotal_cents', 'taxes'])]
class ElectronicDocumentItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'unit_price' => 'decimal:6',
            'discount_cents' => 'integer',
            'subtotal_cents' => 'integer',
            'taxes' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ElectronicDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ElectronicDocument::class, 'electronic_document_id');
    }
}
