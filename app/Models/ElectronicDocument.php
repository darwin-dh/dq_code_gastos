<?php

namespace App\Models;

use App\Services\Sri\InvoiceParser;
use App\Services\Sri\SriClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An SRI electronic document (comprobante) with its authorized XML.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $partner_id
 * @property int|null $expense_id
 * @property string $access_key
 * @property string $document_type
 * @property string $number
 * @property CarbonImmutable|null $issue_date
 * @property string $authorization_number
 * @property string|null $authorized_at
 * @property string|null $environment
 * @property string $issuer_ruc
 * @property string $issuer_name
 * @property string|null $buyer_identification
 * @property string|null $buyer_name
 * @property int $subtotal_cents
 * @property int $discount_cents
 * @property int $tax_cents
 * @property int $tip_cents
 * @property int $total_cents
 * @property string $xml
 */
#[Fillable([
    'partner_id', 'access_key', 'document_type', 'number', 'issue_date', 'authorization_number',
    'authorized_at', 'environment', 'issuer_ruc', 'issuer_name', 'buyer_identification', 'buyer_name',
    'subtotal_cents', 'discount_cents', 'tax_cents', 'tip_cents', 'total_cents', 'xml',
])]
#[Hidden(['xml'])]
class ElectronicDocument extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'subtotal_cents' => 'integer',
            'discount_cents' => 'integer',
            'tax_cents' => 'integer',
            'tip_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }

    /**
     * Everything in the stored XML, parsed again (used by the RIDE).
     *
     * @return array<string, mixed>
     */
    public function parsed(): array
    {
        return InvoiceParser::parse(SriClient::parseXml($this->xml));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return HasMany<ElectronicDocumentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ElectronicDocumentItem::class)->orderBy('position');
    }
}
