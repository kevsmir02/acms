import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';
import { logout } from '@/routes';

const DEFAULT_UNSAVED_MESSAGE =
    'You have unsaved changes. Leave without saving?';

type PopStateGuard = (event: PopStateEvent) => boolean;

const activePopStateGuards = new Set<PopStateGuard>();
let popStateDispatcherInstalled = false;

export function installEarlyPopstateGuard(): void {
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

export interface UnsavedChangesGuard {
    confirmDiscard: () => boolean;
    bypassNextNavigation: () => void;
    resetBypass: () => void;
}

export function useUnsavedChangesGuard(
    isDirty: boolean,
    message = DEFAULT_UNSAVED_MESSAGE,
): UnsavedChangesGuard {
    const isDirtyRef = useRef(isDirty);
    const messageRef = useRef(message);
    const bypassRef = useRef(false);
    const bypassTimeoutRef = useRef<number | null>(null);
    const lastHistorySnapshotRef = useRef<{
        state: unknown;
        url: string;
    } | null>(null);

    isDirtyRef.current = isDirty;
    messageRef.current = message;

    const resetBypass = useCallback(() => {
        bypassRef.current = false;

        if (bypassTimeoutRef.current !== null) {
            window.clearTimeout(bypassTimeoutRef.current);
            bypassTimeoutRef.current = null;
        }
    }, []);

    useEffect(() => {
        const snapshot = () => {
            resetBypass();

            if (typeof window !== 'undefined') {
                lastHistorySnapshotRef.current = {
                    state: window.history.state,
                    url: window.location.href,
                };
            }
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
            resetBypass();
        };
    }, [resetBypass]);

    useEffect(() => {
        if (!isDirty) {
            return;
        }

        const handleBeforeUnload = (event: BeforeUnloadEvent): void => {
            if (!isDirtyRef.current || bypassRef.current) {
                return;
            }

            event.preventDefault();
            event.returnValue = '';
        };

        window.addEventListener('beforeunload', handleBeforeUnload);

        return () => {
            window.removeEventListener('beforeunload', handleBeforeUnload);
        };
    }, [isDirty]);

    useEffect(() => {
        const removeBeforeListener = router.on('before', (event) => {
            if (!isDirtyRef.current || event.detail.visit.prefetch) {
                return;
            }

            const isLogoutVisit =
                event.detail.visit.method === 'post' &&
                typeof window !== 'undefined' &&
                new URL(
                    event.detail.visit.url.toString(),
                    window.location.origin,
                ).pathname ===
                    new URL(logout.url(), window.location.origin).pathname;

            if (bypassRef.current) {
                if (event.detail.visit.method === 'get') {
                    resetBypass();
                }

                return;
            }

            if (event.detail.visit.method !== 'get' && !isLogoutVisit) {
                return;
            }

            if (!window.confirm(messageRef.current)) {
                event.preventDefault();

                return false;
            }

            if (isLogoutVisit) {
                bypassRef.current = true;
            }
        });

        return () => {
            removeBeforeListener();
        };
    }, [resetBypass]);

    useEffect(() => {
        if (!isDirty) {
            return;
        }

        installEarlyPopstateGuard();

        const handlePopState: PopStateGuard = (event) => {
            if (!isDirtyRef.current || bypassRef.current) {
                return false;
            }

            if (!window.confirm(messageRef.current)) {
                event.stopImmediatePropagation();

                const snapshot = lastHistorySnapshotRef.current;

                if (snapshot !== null) {
                    window.history.pushState(snapshot.state, '', snapshot.url);
                }

                return true;
            }

            bypassRef.current = true;

            return false;
        };

        activePopStateGuards.add(handlePopState);

        return () => {
            activePopStateGuards.delete(handlePopState);
        };
    }, [isDirty]);

    const confirmDiscard = useCallback((): boolean => {
        if (!isDirtyRef.current) {
            return true;
        }

        if (typeof window === 'undefined') {
            return true;
        }

        return window.confirm(messageRef.current);
    }, []);

    const bypassNextNavigation = useCallback(() => {
        resetBypass();
        bypassRef.current = true;

        if (typeof window !== 'undefined') {
            bypassTimeoutRef.current = window.setTimeout(() => {
                bypassRef.current = false;
                bypassTimeoutRef.current = null;
            }, 2000);
        }
    }, [resetBypass]);

    return {
        confirmDiscard,
        bypassNextNavigation,
        resetBypass,
    };
}
