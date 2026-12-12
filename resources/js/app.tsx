import { createInertiaApp } from '@inertiajs/react';

import { installEarlyPmaPopstateGuard } from '@/hooks/use-pma-unsaved-changes-guard';

const appName = import.meta.env.VITE_APP_NAME || 'ACMS';

installEarlyPmaPopstateGuard();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    strictMode: true,
    progress: {
        color: '#1e3a5f',
    },
});
