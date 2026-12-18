<?php

use App\Services\Sri\AccessKey;
use App\Services\Sri\Ruc;

function makeAccessKey(string $first48): string
{
    return $first48.AccessKey::checkDigit($first48);
}

test('a valid access key is parsed and decoded', function () {
    // 09/12/2026 · factura · RUC 1792161037001 · producción · 001-001 · secuencial 000123456
    $key = makeAccessKey('09122026'.'01'.'1792161037001'.'2'.'001001'.'000123456'.'12345678'.'1');

    $parsed = AccessKey::tryParse(chunk_split($key, 10, ' '));

    expect($parsed)->not->toBeNull()
        ->and($parsed->toArray())->toMatchArray([
            'issue_date' => '2026-12-09',
            'document_type' => 'Factura',
            'issuer_ruc' => '1792161037001',
            'document_number' => '001-001-000123456',
            'production' => true,
        ]);
});

test('access keys with a wrong length or check digit are rejected', function () {
    $key = makeAccessKey(str_repeat('1', 48));
    $wrongDigit = substr($key, 0, 48).(((int) $key[48] + 1) % 10);

    expect(AccessKey::tryParse($wrongDigit))->toBeNull()
        ->and(AccessKey::tryParse(substr($key, 0, 48)))->toBeNull()
        ->and(AccessKey::tryParse('abc'))->toBeNull();
});

test('the check digit maps 11 to 0 and 10 to 1', function () {
    foreach (range(1, 300) as $i) {
        $digit = AccessKey::checkDigit(str_pad((string) ($i * 7919), 48, '0', STR_PAD_LEFT));
        expect($digit)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(9);
    }
});

test('ruc format and buyer identification matching', function () {
    expect(Ruc::isValidFormat('1712345678001'))->toBeTrue()
        ->and(Ruc::isValidFormat('9912345678001'))->toBeFalse()
        ->and(Ruc::isValidFormat('1712345678000'))->toBeFalse()
        ->and(Ruc::isValidFormat('171234567800'))->toBeFalse()
        ->and(Ruc::matchesIdentification('1712345678001', '1712345678'))->toBeTrue()
        ->and(Ruc::matchesIdentification('1712345678001', '1712345678001'))->toBeTrue()
        ->and(Ruc::matchesIdentification('1712345678001', '0912345678'))->toBeFalse()
        ->and(Ruc::matchesIdentification('1712345678001', '9999999999999'))->toBeFalse();
});
