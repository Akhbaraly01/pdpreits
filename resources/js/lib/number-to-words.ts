const ONES = [
    '',
    'One',
    'Two',
    'Three',
    'Four',
    'Five',
    'Six',
    'Seven',
    'Eight',
    'Nine',
    'Ten',
    'Eleven',
    'Twelve',
    'Thirteen',
    'Fourteen',
    'Fifteen',
    'Sixteen',
    'Seventeen',
    'Eighteen',
    'Nineteen',
];

const TENS = [
    '',
    '',
    'Twenty',
    'Thirty',
    'Forty',
    'Fifty',
    'Sixty',
    'Seventy',
    'Eighty',
    'Ninety',
];

function underThousand(value: number): string {
    const parts: string[] = [];

    if (value >= 100) {
        parts.push(`${ONES[Math.floor(value / 100)]} Hundred`);
        value %= 100;
    }

    if (value >= 20) {
        const tens = TENS[Math.floor(value / 10)];
        const ones = ONES[value % 10];
        parts.push(ones ? `${tens} ${ones}` : tens);
    } else if (value > 0) {
        parts.push(ONES[value]);
    }

    return parts.join(' ');
}

export function numberToWords(value: number | string | null | undefined): string {
    const parsed = Math.trunc(Number(value));

    if (!Number.isFinite(parsed)) {
        return '';
    }

    if (parsed === 0) {
        return 'Zero';
    }

    if (parsed < 0) {
        return `Minus ${numberToWords(-parsed)}`;
    }

    const groups = [
        { divisor: 1_000_000_000, label: 'Billion' },
        { divisor: 1_000_000, label: 'Million' },
        { divisor: 1_000, label: 'Thousand' },
    ];

    const parts: string[] = [];
    let remainder = parsed;

    for (const group of groups) {
        if (remainder >= group.divisor) {
            const count = Math.floor(remainder / group.divisor);
            parts.push(`${underThousand(count)} ${group.label}`);
            remainder %= group.divisor;
        }
    }

    if (remainder > 0) {
        parts.push(underThousand(remainder));
    }

    return parts.join(' ');
}
