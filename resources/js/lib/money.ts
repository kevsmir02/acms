const DECIMAL_PATTERN = /^([+-]?)(\d+)(?:\.(\d{1,2}))?$/;

const MAX_MINOR_UNITS = 999_999_999_999n;
const MIN_MINOR_UNITS = -999_999_999_999n;

export function parseMoneyToMinorUnits(value: string): bigint | null {
    const trimmed = value.trim();

    if (trimmed === '') {
        return null;
    }

    const match = DECIMAL_PATTERN.exec(trimmed);

    if (match === null) {
        return null;
    }

    const sign = match[1] === '-' ? -1n : 1n;
    const wholeDigits = match[2].replace(/^0+/, '') || '0';
    const fractionalDigits = (match[3] ?? '').padEnd(2, '0');

    if (wholeDigits.length > 10) {
        return null;
    }

    const magnitude = BigInt(wholeDigits) * 100n + BigInt(fractionalDigits);
    const minorUnits = magnitude === 0n ? 0n : sign * magnitude;

    if (minorUnits > MAX_MINOR_UNITS || minorUnits < MIN_MINOR_UNITS) {
        return null;
    }

    return minorUnits;
}

export function formatMinorUnitsToDecimal(minorUnits: bigint): string {
    const sign = minorUnits < 0n ? '-' : '';
    const absolute = minorUnits < 0n ? -minorUnits : minorUnits;
    const whole = absolute / 100n;
    const fraction = absolute % 100n;

    return `${sign}${whole.toString()}.${fraction.toString().padStart(2, '0')}`;
}

export function normalizeDecimalMoney(value: string): string | null {
    const minorUnits = parseMoneyToMinorUnits(value);

    if (minorUnits === null) {
        return null;
    }

    return formatMinorUnitsToDecimal(minorUnits);
}

export function sumMoneyStrings(values: readonly string[]): string | null {
    let total = 0n;

    for (const value of values) {
        const parsed = parseMoneyToMinorUnits(value);

        if (parsed === null) {
            return null;
        }

        total += parsed;

        if (total > MAX_MINOR_UNITS || total < MIN_MINOR_UNITS) {
            return null;
        }
    }

    return formatMinorUnitsToDecimal(total);
}

export function formatPhpCurrency(decimalString: string): string {
    const trimmed = decimalString.trim();
    const match = DECIMAL_PATTERN.exec(trimmed);

    if (match === null) {
        return decimalString;
    }

    const isNegative = match[1] === '-';
    const wholeDigits = match[2].replace(/^0+/, '') || '0';
    const fractionalPart = (match[3] ?? '').padEnd(2, '0');
    const isZero = wholeDigits === '0' && fractionalPart === '00';
    const groupedWhole = wholeDigits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    return `${isNegative && !isZero ? '-' : ''}PHP ${groupedWhole}.${fractionalPart}`;
}
