<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier (proveedor) or customer (cliente) of a user, taken from invoice XMLs.
 *
 * @property int $id
 * @property int $user_id
 * @property string $identification
 * @property string|null $identification_type
 * @property string $name
 * @property string|null $trade_name
 * @property string|null $address
 * @property bool $is_supplier
 * @property bool $is_customer
 */
#[Fillable(['identification', 'identification_type', 'name', 'trade_name', 'address', 'is_supplier', 'is_customer'])]
class Partner extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_supplier' => 'boolean',
            'is_customer' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ElectronicDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ElectronicDocument::class);
    }
}
