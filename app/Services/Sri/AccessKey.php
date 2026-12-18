<?php

namespace App\Services\Sri;

use Carbon\CarbonImmutable;

/**
 * A 49-digit SRI "clave de acceso". Its digits encode where the document comes from:
 *
 *   ddmmaaaa | tipo (2) | RUC emisor (13) | ambiente (1) | serie (6) | secuencial (9)
 *   | código numérico (8) | tipo de emisión (1) | dígito verificador (1)
 */
final class AccessKey
{
    public const DOCUMENT_TYPES = [
        '01' => 'Factura',
        '03' => 'Liquidación de compra',
        '04' => 'Nota de crédito',
        '05' => 'Nota de débito',
        '06' => 'Guía de remisión',
        '07' => 'Comprobante de retención',
    ];

    private function __construct(public readonly string $value) {}

    /**
     * Strip spaces/dashes and validate length and check digit. Returns null when invalid.
     */
    public static function tryParse(string $input): ?self
    {
        $digits = preg_replace('/[\s\-.]/', '', $input) ?? '';

        if (! preg_match('/^\d{49}$/', $digits) || self::checkDigit(substr($digits, 0, 48)) !== (int) $digits[48]) {
            return null;
        }

        return new self($digits);
    }

    /**
     * Módulo 11 with weights 2..7 from right to left, as defined in the SRI technical sheet.
     */
    public static function checkDigit(string $first48): int
    {
        $sum = 0;
        $weight = 2;

        for ($i = strlen($first48) - 1; $i >= 0; $i--) {
            $sum += (int) $first48[$i] * $weight;
            $weight = $weight === 7 ? 2 : $weight + 1;
        }

        $digit = 11 - ($sum % 11);

        return match ($digit) {
            11 => 0,
            10 => 1,
            default => $digit,
        };
    }

    public function issueDate(): ?CarbonImmutable
    {
        $raw = substr($this->value, 0, 8);
        $date = CarbonImmutable::createFromFormat('!dmY', $raw);

        return $date !== null && $date->format('dmY') === $raw ? $date : null;
    }

    public function documentTypeCode(): string
    {
        return substr($this->value, 8, 2);
    }

    public function issuerRuc(): string
    {
        return substr($this->value, 10, 13);
    }

    public function isProduction(): bool
    {
        return $this->value[23] === '2';
    }

    /** "001-002-000000123" */
    public function documentNumber(): string
    {
        return substr($this->value, 24, 3).'-'.substr($this->value, 27, 3).'-'.substr($this->value, 30, 9);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'issue_date' => $this->issueDate()?->toDateString(),
            'document_type' => self::DOCUMENT_TYPES[$this->documentTypeCode()] ?? 'Comprobante '.$this->documentTypeCode(),
            'document_type_code' => $this->documentTypeCode(),
            'issuer_ruc' => $this->issuerRuc(),
            'document_number' => $this->documentNumber(),
            'production' => $this->isProduction(),
        ];
    }
}
