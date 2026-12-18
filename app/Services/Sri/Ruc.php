<?php

namespace App\Services\Sri;

/**
 * Format checks for an Ecuadorian RUC. The check digit rules differ by taxpayer type
 * (natural person, private company, public entity) and have exceptions, so only the
 * structure is validated here; the SRI lookup is the source of truth.
 */
final class Ruc
{
    public static function normalize(string $input): string
    {
        return preg_replace('/\D/', '', $input) ?? '';
    }

    public static function isValidFormat(string $ruc): bool
    {
        if (! preg_match('/^\d{13}$/', $ruc) || substr($ruc, 10) === '000') {
            return false;
        }

        $province = (int) substr($ruc, 0, 2);

        return ($province >= 1 && $province <= 24) || $province === 30;
    }

    /**
     * Whether a buyer identification (RUC or cédula) belongs to the same person as the RUC.
     * A natural person's RUC is their cédula followed by the establishment number.
     */
    public static function matchesIdentification(string $ruc, ?string $identification): bool
    {
        $identification = self::normalize((string) $identification);

        if ($identification === '') {
            return false;
        }

        return $identification === $ruc || (strlen($identification) === 10 && str_starts_with($ruc, $identification));
    }
}
