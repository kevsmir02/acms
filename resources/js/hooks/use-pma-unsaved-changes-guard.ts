import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

interface UsePmaUnsavedChangesGuardOptions {
    isDirty: boolean;
    isProcessing?: boolean;
    message?: string;
}

const DEFAULT_UNSAVED_CHANGES_MESSAGE =
    'You have unsaved changes. Are you sure you want to leave this page?';

type PopStateGuard = (event: PopStateEvent) => boolean;

const activePopStateGuards = new Set<PopStateGuard>();
let popStateDispatcherInstalled = false;

export function installEarlyPmaPopstateGuard(): void {
    if (typeof window === 'undefined' || popStateDispatcherInstalled) {
        return;
    }

    popStateDispatcherInstalled = true;

    window.addEventListener('popstate', (event) => {
        for (const guard of Array.from(activePopStateGuards)) {
            if (guard(event)) {
                return;
            }
        }
    });
}

export function usePmaUnsavedChangesGuard({
    isDirty,
    isProcessing = false,
    message = DEFAULT_UNSAVED_CHANGES_MESSAGE,
}: UsePmaUnsavedChangesGuardOptions) {
    const bypassGuardRef = useRef(false);
    const lastHistorySnapshotRef = useRef<{
        state: unknown;
        url: string;
    } | null>(null);
    const shouldWarn = isDirty && !isProcessing;

    useEffect(() => {
        const snapshot = () => {
            bypassGuardRef.current = false;
            lastHistorySnapshotRef.current = {
                state: window.history.state,
                url: window.location.href,
            };
        };

        const resetBypass = () => {
            bypassGuardRef.current = false;
        };

        snapshot();

        const removeNavigateListener = router.on('navigate', snapshot);
        const removeSuccessListener = router.on('success', snapshot);
        const removeFinishListener = router.on('finish', resetBypass);
        const removeErrorListener = router.on('error', resetBypass);

        return () => {
            removeNavigateListener();
            removeSuccessListener();
            removeFinishListener();
            removeErrorListener();
        };
    }, []);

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

    useEffect(() => {
        if (!shouldWarn) {
            return;
        }

        installEarlyPmaPopstateGuard();

        const handlePopState: PopStateGuard = (event) => {
            if (bypassGuardRef.current) {
                return false;
            }

            if (!window.confirm(message)) {
                event.stopImmediatePropagation();

                const snapshot = lastHistorySnapshotRef.current;

                if (snapshot !== null) {
                    window.history.pushState(snapshot.state, '', snapshot.url);
                }

                return true;
            }

            bypassGuardRef.current = true;

            return false;
        };

        activePopStateGuards.add(handlePopState);

        return () => {
            activePopStateGuards.delete(handlePopState);
        };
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
