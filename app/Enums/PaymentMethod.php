<?php

namespace App\Enums;

use Illuminate\Support\Str;

enum PaymentMethod: string
{
    case Cash = 'efectivo';
    case DebitCard = 'debito';
    case CreditCard = 'credito';
    case Transfer = 'transferencia';
    case Other = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::DebitCard => 'Tarjeta de débito',
            self::CreditCard => 'Tarjeta de crédito',
            self::Transfer => 'Transferencia',
            self::Other => 'Otro',
        };
    }

    /**
     * Resolve a payment method from its value or its human label (used by CSV import).
     */
    public static function fromInput(string $input): ?self
    {
        $needle = mb_strtolower(trim(Str::ascii($input)));

        foreach (self::cases() as $case) {
            if ($needle === $case->value || $needle === mb_strtolower(Str::ascii($case->label()))) {
                return $case;
            }
        }

        return null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
