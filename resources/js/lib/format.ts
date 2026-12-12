import { formatPhpCurrency } from '@/lib/money';

const MANILA_DATE_TIME_FORMATTER = new Intl.DateTimeFormat('en-PH', {
    timeZone: 'Asia/Manila',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
});

const DATE_ONLY_FORMATTER = new Intl.DateTimeFormat('en-PH', {
    timeZone: 'UTC',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
});

const DATE_ONLY_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;

export function formatMaxFileSize(bytes: number): string {
    if (bytes >= 1024 * 1024 && bytes % (1024 * 1024) === 0) {
        return `${bytes / (1024 * 1024)} MB`;
    }

    if (bytes >= 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${bytes} bytes`;
}

export function formatFileSizeNbsp(bytes: number): string {
    if (bytes >= 1024 * 1024 && bytes % (1024 * 1024) === 0) {
        return `${bytes / (1024 * 1024)}\u00A0MB`;
    }

    if (bytes >= 1024) {
        return `${Math.round(bytes / 1024)}\u00A0KB`;
    }

    return `${bytes}\u00A0bytes`;
}

export function formatUtcTimestamp(
    iso: string | null,
    unknown = false,
): string {
    if (unknown || iso === null) {
        return 'Date unknown';
    }

    return iso
        .replace('T', ' ')
        .replace(/\.\d+Z$/, ' UTC')
        .replace(/Z$/, ' UTC');
}

export function formatManilaDateTime(
    iso: string | null,
    unknown = false,
): string {
    if (unknown || iso === null || iso.trim() === '') {
        return 'Date unknown';
    }

    const parsed = new Date(iso);

    if (Number.isNaN(parsed.getTime())) {
        return iso;
    }

    return `${MANILA_DATE_TIME_FORMATTER.format(parsed)}\u00A0(Asia/Manila)`;
}

export function formatDateOnly(
    dateString: string | null,
    emptyText = 'Not provided',
): string {
    if (dateString === null || dateString.trim() === '') {
        return emptyText;
    }

    const match = DATE_ONLY_PATTERN.exec(dateString.trim());

    if (match === null) {
        return dateString;
    }

    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const utcDate = new Date(Date.UTC(year, month - 1, day));

    if (
        Number.isNaN(utcDate.getTime()) ||
        utcDate.getUTCFullYear() !== year ||
        utcDate.getUTCMonth() !== month - 1 ||
        utcDate.getUTCDate() !== day
    ) {
        return dateString;
    }

    return DATE_ONLY_FORMATTER.format(utcDate);
}

export function formatFilingDateDisplay(
    dateString: string | null,
    unknown: boolean,
): string {
    return unknown
        ? 'Date unknown'
        : formatDateOnly(dateString, 'Date unknown');
}

export function formatCurrencyNbsp(decimalString: string): string {
    return formatPhpCurrency(decimalString).replace('PHP ', 'PHP\u00A0');
}

export function formatObligationPeriod(
    fiscalYearLabel: string | null,
    coveredPeriodLabel: string | null,
    fallback = 'Unassigned period',
): string {
    const fiscalYear = fiscalYearLabel?.trim() || null;
    const coveredPeriod = coveredPeriodLabel?.trim() || null;

    if (fiscalYear && coveredPeriod && fiscalYear !== coveredPeriod) {
        return `${fiscalYear} · ${coveredPeriod}`;
    }

    return fiscalYear ?? coveredPeriod ?? fallback;
}
