import { createInertiaApp, router } from '@inertiajs/react';

import { installEarlyPmaPopstateGuard } from '@/hooks/use-pma-unsaved-changes-guard';

const appName = import.meta.env.VITE_APP_NAME || 'ACMS';
const FONT_PREVIEW_STORAGE_KEY = 'acms.fontPreview';
const SUPPORTED_FONT_PREVIEWS = new Set([
    'inter',
    'ibm-plex-sans',
    'plus-jakarta-sans',
]);

function applyFontPreviewFromLocation(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const params = new URLSearchParams(window.location.search);
    const requested = params.get('font_preview');

    if (requested !== null && SUPPORTED_FONT_PREVIEWS.has(requested)) {
        if (requested === 'inter') {
            window.sessionStorage.removeItem(FONT_PREVIEW_STORAGE_KEY);
            document.documentElement.removeAttribute('data-acms-font');
        } else {
            window.sessionStorage.setItem(FONT_PREVIEW_STORAGE_KEY, requested);
            document.documentElement.setAttribute('data-acms-font', requested);
        }

        return;
    }

    const stored = window.sessionStorage.getItem(FONT_PREVIEW_STORAGE_KEY);

    if (stored && SUPPORTED_FONT_PREVIEWS.has(stored) && stored !== 'inter') {
        document.documentElement.setAttribute('data-acms-font', stored);
    } else {
        document.documentElement.removeAttribute('data-acms-font');
    }
}

applyFontPreviewFromLocation();
router.on('navigate', applyFontPreviewFromLocation);
installEarlyPmaPopstateGuard();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    strictMode: true,
    progress: {
        color: '#1e3a5f',
    },
});
