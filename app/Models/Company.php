<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A taxpayer ("empresa") as registered in the SRI catastro.
 *
 * @property int $id
 * @property string $ruc
 * @property string $name
 * @property string|null $status
 * @property string|null $type
 * @property string|null $regime
 * @property string|null $category
 * @property string|null $activity
 * @property bool|null $keeps_accounting
 * @property bool|null $withholding_agent
 * @property bool|null $special_taxpayer
 * @property string|null $started_at
 * @property list<array<string, mixed>>|null $establishments
 */
#[Fillable([
    'ruc', 'name', 'status', 'type', 'regime', 'category', 'activity', 'keeps_accounting',
    'withholding_agent', 'special_taxpayer', 'started_at', 'establishments', 'consulted_at',
])]
class Company extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'keeps_accounting' => 'boolean',
            'withholding_agent' => 'boolean',
            'special_taxpayer' => 'boolean',
            'establishments' => 'array',
            'consulted_at' => 'datetime',
        ];
    }

    /**
     * Save (or refresh) the SRI record returned by SriClient::taxpayer().
     *
     * @param  array<string, mixed>  $taxpayer
     */
    public static function fromTaxpayer(array $taxpayer): self
    {
        return self::updateOrCreate(
            ['ruc' => $taxpayer['ruc']],
            [
                ...collect($taxpayer)->only([
                    'name', 'status', 'type', 'regime', 'category', 'activity', 'keeps_accounting',
                    'withholding_agent', 'special_taxpayer', 'started_at', 'establishments',
                ])->all(),
                'consulted_at' => now(),
            ],
        );
    }

    /**
     * Same shape the SRI dialog receives from SriClient::taxpayer().
     *
     * @return array<string, mixed>
     */
    public function toTaxpayer(): array
    {
        return [
            'ruc' => $this->ruc,
            'name' => $this->name,
            'status' => $this->status,
            'type' => $this->type,
            'regime' => $this->regime,
            'category' => $this->category,
            'activity' => $this->activity,
            'keeps_accounting' => $this->keeps_accounting,
            'withholding_agent' => $this->withholding_agent,
            'special_taxpayer' => $this->special_taxpayer,
            'started_at' => $this->started_at,
            'establishments' => $this->establishments ?? [],
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
