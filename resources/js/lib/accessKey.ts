/** Same módulo 11 check the server runs, for instant feedback while typing. */
export function accessKeyDigits(input: string): string {
    return input.replace(/\D/g, '');
}

export function isValidAccessKey(digits: string): boolean {
    if (!/^\d{49}$/.test(digits)) {
        return false;
    }

    let sum = 0;
    let weight = 2;

    for (let i = 47; i >= 0; i--) {
        sum += Number(digits[i]) * weight;
        weight = weight === 7 ? 2 : weight + 1;
    }

    const check = 11 - (sum % 11);
    const expected = check === 11 ? 0 : check === 10 ? 1 : check;

    return expected === Number(digits[48]);
}

/** "18122026" → "2026-12-18" */
export function accessKeyDate(digits: string): string {
    return `${digits.slice(4, 8)}-${digits.slice(2, 4)}-${digits.slice(0, 2)}`;
}
