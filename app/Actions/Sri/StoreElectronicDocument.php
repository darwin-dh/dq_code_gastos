<?php

namespace App\Actions\Sri;

use App\Models\ElectronicDocument;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves a document returned by SriClient::document(): the supplier or customer,
 * the header with its XML and the detail lines. Consulting the same access key
 * again updates the same rows.
 */
class StoreElectronicDocument
{
    /**
     * @param  array<string, mixed>  $document
     */
    public function handle(User $user, array $document): ElectronicDocument
    {
        return DB::transaction(function () use ($user, $document) {
            $partner = $this->partner($user, $document);

            $stored = ElectronicDocument::query()->firstOrNew([
                'user_id' => $user->id,
                'access_key' => $document['access_key']['value'],
            ]);

            $stored->fill([
                'partner_id' => $partner?->id,
                'document_type' => $document['document_type_code'],
                'number' => $document['document']['number'],
                'issue_date' => $document['document']['issue_date'],
                'authorization_number' => $document['authorization_number'],
                'authorized_at' => $document['authorized_at'] ?: null,
                'environment' => $document['environment'],
                'issuer_ruc' => $document['issuer']['ruc'],
                'issuer_name' => mb_substr($document['issuer']['name'], 0, 255),
                'buyer_identification' => $document['buyer']['identification'] ?: null,
                'buyer_name' => mb_substr($document['buyer']['name'], 0, 255) ?: null,
                'subtotal_cents' => $this->cents($document['totals']['subtotal']),
                'discount_cents' => $this->cents($document['totals']['discount']),
                'tax_cents' => $this->cents($document['totals']['tax']),
                'tip_cents' => $this->cents($document['totals']['tip']),
                'total_cents' => $this->cents($document['totals']['total']),
                'xml' => $document['xml'],
            ]);
            $stored->user()->associate($user);
            $stored->save();

            $stored->items()->delete();
            foreach ($document['items'] as $position => $item) {
                $stored->items()->create([
                    'position' => $position + 1,
                    'code' => mb_substr($item['code'], 0, 50) ?: null,
                    'auxiliary_code' => mb_substr($item['auxiliary_code'], 0, 50) ?: null,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount_cents' => $this->cents($item['discount']),
                    'subtotal_cents' => $this->cents($item['subtotal']),
                    'taxes' => $item['taxes'],
                ]);
            }

            return $stored;
        });
    }

    /**
     * The other party of the invoice: the issuer when the user bought (proveedor),
     * the buyer when the invoice was issued by the user's own RUC (cliente).
     *
     * @param  array<string, mixed>  $document
     */
    private function partner(User $user, array $document): ?Partner
    {
        $isSale = $user->company !== null && $user->company->ruc === $document['issuer']['ruc'];

        $data = $isSale
            ? [
                'identification' => $document['buyer']['identification'],
                'identification_type' => $document['buyer']['identification_type'] ?: null,
                'name' => $document['buyer']['name'],
                'trade_name' => null,
                'address' => $document['buyer']['address'],
            ]
            : [
                'identification' => $document['issuer']['ruc'],
                'identification_type' => '04',
                'name' => $document['issuer']['name'],
                'trade_name' => $document['issuer']['trade_name'],
                'address' => $document['issuer']['main_address'] ?: $document['issuer']['address'],
            ];

        // "Consumidor final" (9999999999999) is not a real customer.
        if (($data['identification'] ?? '') === '' || preg_match('/^9{10,13}$/', $data['identification'])) {
            return null;
        }

        $partner = $user->partners()->firstOrNew(['identification' => mb_substr($data['identification'], 0, 20)]);
        $partner->fill([
            'identification_type' => $data['identification_type'],
            'name' => mb_substr($data['name'], 0, 255),
            'trade_name' => $data['trade_name'] ? mb_substr($data['trade_name'], 0, 255) : $partner->trade_name,
            'address' => $data['address'] ? mb_substr($data['address'], 0, 255) : $partner->address,
        ]);
        $partner->is_supplier = $partner->is_supplier || ! $isSale;
        $partner->is_customer = $partner->is_customer || $isSale;
        $partner->save();

        return $partner;
    }

    private function cents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
