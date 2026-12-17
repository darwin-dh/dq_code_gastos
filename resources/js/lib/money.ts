const amountFormatter = new Intl.NumberFormat('es-ES', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
    useGrouping: true,
});

const MONTHS = [
    'enero',
    'febrero',
    'marzo',
    'abril',
    'mayo',
    'junio',
    'julio',
    'agosto',
    'septiembre',
    'octubre',
    'noviembre',
    'diciembre',
];

export const MONTH_INITIALS = [
    'E',
    'F',
    'M',
    'A',
    'M',
    'J',
    'J',
    'A',
    'S',
    'O',
    'N',
    'D',
];

/** 1000 → "$10,00" */
export function formatMoney(cents: number): string {
    return `$${amountFormatter.format(cents / 100)}`;
}

function parseMonth(month: string): { year: number; index: number } {
    const [year, monthNumber] = month.split('-').map(Number);

    return { year, index: monthNumber - 1 };
}

/** "2026-12" → "diciembre 2026" */
export function monthLong(month: string): string {
    const { year, index } = parseMonth(month);

    return `${MONTHS[index]} ${year}`;
}

/** "2026-12" → "diciembre" */
export function monthName(month: string): string {
    return MONTHS[parseMonth(month).index];
}

/** "2026-12" → "dic 2026" */
export function monthShort(month: string): string {
    const { year, index } = parseMonth(month);

    return `${MONTHS[index].slice(0, 3)} ${year}`;
}

/** Index (0–11) of the month inside its year. */
export function monthIndex(month: string): number {
    return parseMonth(month).index;
}

/** "2026-12", 1 → "2027-01" */
export function shiftMonth(month: string, delta: number): string {
    const { year, index } = parseMonth(month);
    const date = new Date(year, index + delta, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

/** "2026-12-14" → "14 dic" */
export function dayShort(date: string): string {
    const [, monthNumber, day] = date.split('-').map(Number);

    return `${day} ${MONTHS[monthNumber - 1].slice(0, 3)}`;
}
