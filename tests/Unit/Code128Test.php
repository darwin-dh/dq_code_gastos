<?php

use App\Support\Code128;

test('code 128 uses set C for digit pairs, set B for an odd last digit and a mod 103 checksum', function () {
    // Start C (105), 12, 34, Code B (100), "5" (21), checksum, Stop (106)
    $values = Code128::values('12345');
    $checksum = (105 + 12 * 1 + 34 * 2 + 100 * 3 + 21 * 4) % 103;

    expect($values)->toBe([105, 12, 34, 100, 21, $checksum, 106]);
    expect(Code128::values('1234'))->toBe([105, 12, 34, (105 + 12 + 34 * 2) % 103, 106]);
});

test('code 128 renders an svg', function () {
    expect(Code128::svg(str_repeat('7', 49)))->toStartWith('<svg')->toContain('<rect');
    expect(fn () => Code128::svg('12a'))->toThrow(InvalidArgumentException::class);
});
