import { createInertiaApp } from '@inertiajs/react';

import { installEarlyPopstateGuard } from '@/hooks/use-unsaved-changes-guard';

const appName = import.meta.env.VITE_APP_NAME || 'ACMS';

installEarlyPopstateGuard();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    strictMode: true,
    progress: {
        delay: 250,
        color: 'var(--brand-green-600)',
    },
});
