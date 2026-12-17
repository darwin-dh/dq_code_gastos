<?php

namespace App\Enums;

use Illuminate\Support\Str;

enum ExpenseCategory: string
{
    case Food = 'comida';
    case Transport = 'transporte';
    case Home = 'hogar';
    case Utilities = 'servicios';
    case Health = 'salud';
    case Education = 'educacion';
    case Entertainment = 'entretenimiento';
    case Shopping = 'compras';
    case Subscriptions = 'suscripciones';
    case Other = 'otros';

    public function label(): string
    {
        return match ($this) {
            self::Food => 'Comida',
            self::Transport => 'Transporte',
            self::Home => 'Hogar',
            self::Utilities => 'Servicios',
            self::Health => 'Salud',
            self::Education => 'Educación',
            self::Entertainment => 'Entretenimiento',
            self::Shopping => 'Compras',
            self::Subscriptions => 'Suscripciones',
            self::Other => 'Otros',
        };
    }

    /**
     * Resolve a category from its value or its human label (used by CSV import).
     */
    public static function fromInput(string $input): ?self
    {
        $needle = self::normalize($input);

        foreach (self::cases() as $case) {
            if ($needle === $case->value || $needle === self::normalize($case->label())) {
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

    private static function normalize(string $value): string
    {
        return mb_strtolower(trim(Str::ascii($value)));
    }
}
