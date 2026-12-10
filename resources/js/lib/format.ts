export function formatMaxFileSize(bytes: number): string {
    if (bytes >= 1024 * 1024 && bytes % (1024 * 1024) === 0) {
        return `${bytes / (1024 * 1024)} MB`;
    }

    if (bytes >= 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${bytes} bytes`;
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
