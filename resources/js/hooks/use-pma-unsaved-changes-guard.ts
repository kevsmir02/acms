import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

interface UsePmaUnsavedChangesGuardOptions {
    isDirty: boolean;
    isProcessing?: boolean;
    message?: string;
}

const DEFAULT_UNSAVED_CHANGES_MESSAGE =
    'You have unsaved changes. Are you sure you want to leave this page?';

export function usePmaUnsavedChangesGuard({
    isDirty,
    isProcessing = false,
    message = DEFAULT_UNSAVED_CHANGES_MESSAGE,
}: UsePmaUnsavedChangesGuardOptions) {
    const bypassGuardRef = useRef(false);
    const shouldWarn = isDirty && !isProcessing;

    useEffect(() => {
        if (!shouldWarn) {
            return;
        }

        const handleBeforeUnload = (event: BeforeUnloadEvent) => {
            if (bypassGuardRef.current) {
                return;
            }

            event.preventDefault();
        };

        window.addEventListener('beforeunload', handleBeforeUnload);

        return () => {
            window.removeEventListener('beforeunload', handleBeforeUnload);
        };
    }, [shouldWarn]);

    useEffect(() => {
        if (!shouldWarn) {
            return;
        }

        return router.on('before', (event) => {
            if (bypassGuardRef.current || event.detail.visit.prefetch) {
                return;
            }

            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    }, [shouldWarn, message]);

    return {
        allowNextSubmit: () => {
            bypassGuardRef.current = true;
        },
        resetGuardBypass: () => {
            bypassGuardRef.current = false;
        },
    };
}
