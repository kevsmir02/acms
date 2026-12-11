const DIRECT_FOCUSABLE_SELECTOR =
    'input:not([type="hidden"]):not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled), a[href], [tabindex]';

const DESCENDANT_FOCUSABLE_SELECTOR =
    'input:not([type="hidden"]):not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled), a[href], [tabindex]:not([tabindex="-1"])';

function escapeCssIdentifier(value: string): string {
    if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
        return CSS.escape(value);
    }

    return value.replace(/([^\w-])/g, '\\$1');
}

function resolveFocusableTarget(element: HTMLElement): HTMLElement | null {
    if (element.matches(DIRECT_FOCUSABLE_SELECTOR)) {
        return element;
    }

    return element.querySelector<HTMLElement>(DESCENDANT_FOCUSABLE_SELECTOR);
}

export function focusFirstError(
    fieldOrder: readonly string[],
    errors: Record<string, string | undefined>,
    container?: ParentNode | null,
): boolean {
    if (typeof document === 'undefined') {
        return false;
    }

    const root = container ?? document;

    for (const key of fieldOrder) {
        if (!errors[key]) {
            continue;
        }

        const escaped = escapeCssIdentifier(key);
        const selectors = [
            `#${escaped}`,
            `[name="${escaped}"]`,
            `[data-error-target="${escaped}"]`,
            `[name^="${escaped}["]`,
        ];

        for (const selector of selectors) {
            const candidate = root.querySelector<HTMLElement>(selector);

            if (!candidate) {
                continue;
            }

            const focusTarget = resolveFocusableTarget(candidate);

            if (!focusTarget) {
                continue;
            }

            const prefersReducedMotion =
                typeof window !== 'undefined' &&
                typeof window.matchMedia === 'function' &&
                window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            focusTarget.focus({ preventScroll: true });

            if (typeof focusTarget.scrollIntoView === 'function') {
                focusTarget.scrollIntoView({
                    behavior: prefersReducedMotion ? 'auto' : 'smooth',
                    block: 'center',
                });
            }

            return true;
        }
    }

    return false;
}
