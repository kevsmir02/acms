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

export interface BypassNavigationOptions {
    method?: 'get' | 'post' | 'put' | 'patch' | 'delete';
    url?: string;
    allowUnload?: boolean;
}

interface ScopedBypass {
    method: string | null;
    pathname: string | null;
    allowUnload: boolean;
    fromPopstate: boolean;
}

function normalizePathname(url: string): string | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        return new URL(url, window.location.origin).pathname;
    } catch {
        return null;
    }
}

function matchesBypassVisit(
    bypass: ScopedBypass,
    method: string,
    url: string,
): boolean {
    if (bypass.method !== null && bypass.method !== method) {
        return false;
    }

    if (bypass.pathname !== null) {
        const visitPathname = normalizePathname(url);

        if (visitPathname !== bypass.pathname) {
            return false;
        }
    }

    return true;
}

export interface UnsavedChangesGuard {
    confirmDiscard: () => boolean;
    bypassNextNavigation: (options?: BypassNavigationOptions) => void;
    resetBypass: () => void;
}

export function useUnsavedChangesGuard(
    isDirty: boolean,
    message = DEFAULT_UNSAVED_MESSAGE,
): UnsavedChangesGuard {
    const isDirtyRef = useRef(isDirty);
    const messageRef = useRef(message);
    const bypassRef = useRef<ScopedBypass | null>(null);
    const bypassTimeoutRef = useRef<number | null>(null);
    const lastHistorySnapshotRef = useRef<{
        state: unknown;
        url: string;
    } | null>(null);

    isDirtyRef.current = isDirty;
    messageRef.current = message;

    const resetBypass = useCallback(() => {
        bypassRef.current = null;

        if (bypassTimeoutRef.current !== null) {
            window.clearTimeout(bypassTimeoutRef.current);
            bypassTimeoutRef.current = null;
        }
    }, []);

    const armBypass = useCallback(
        (bypass: ScopedBypass) => {
            resetBypass();
            bypassRef.current = bypass;

            if (typeof window !== 'undefined') {
                bypassTimeoutRef.current = window.setTimeout(() => {
                    bypassRef.current = null;
                    bypassTimeoutRef.current = null;
                }, 2000);
            }
        },
        [resetBypass],
    );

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
        const removeFinishListener = router.on('finish', (event) => {
            const activeBypass = bypassRef.current;

            if (activeBypass === null) {
                return;
            }

            if (
                matchesBypassVisit(
                    activeBypass,
                    event.detail.visit.method,
                    event.detail.visit.url.toString(),
                )
            ) {
                resetBypass();
            }
        });
        const removeErrorListener = router.on('error', () => {
            if (bypassRef.current !== null && !bypassRef.current.fromPopstate) {
                resetBypass();
            }
        });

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
            if (!isDirtyRef.current || bypassRef.current?.allowUnload) {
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

            const visitMethod = event.detail.visit.method;
            const visitUrl = event.detail.visit.url.toString();
            const logoutPathname = normalizePathname(logout.url());
            const isLogoutVisit =
                visitMethod === 'post' &&
                logoutPathname !== null &&
                normalizePathname(visitUrl) === logoutPathname;

            if (visitMethod !== 'get' && !isLogoutVisit) {
                return;
            }

            const activeBypass = bypassRef.current;

            if (
                activeBypass !== null &&
                matchesBypassVisit(activeBypass, visitMethod, visitUrl)
            ) {
                if (visitMethod === 'get') {
                    resetBypass();
                }

                return;
            }

            if (!window.confirm(messageRef.current)) {
                event.preventDefault();

                return false;
            }

            if (isLogoutVisit) {
                armBypass({
                    method: 'post',
                    pathname: logoutPathname,
                    allowUnload: true,
                    fromPopstate: false,
                });
            }
        });

        return () => {
            removeBeforeListener();
        };
    }, [armBypass, resetBypass]);

    useEffect(() => {
        if (!isDirty) {
            return;
        }

        installEarlyPopstateGuard();

        const handlePopState: PopStateGuard = (event) => {
            if (!isDirtyRef.current) {
                return false;
            }

            const activeBypass = bypassRef.current;

            if (
                activeBypass !== null &&
                (activeBypass.fromPopstate ||
                    (activeBypass.method === null &&
                        activeBypass.pathname === null))
            ) {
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

            armBypass({
                method: 'get',
                pathname: null,
                allowUnload: true,
                fromPopstate: true,
            });

            return false;
        };

        activePopStateGuards.add(handlePopState);

        return () => {
            activePopStateGuards.delete(handlePopState);
        };
    }, [armBypass, isDirty]);

    const confirmDiscard = useCallback((): boolean => {
        if (!isDirtyRef.current) {
            return true;
        }

        if (typeof window === 'undefined') {
            return true;
        }

        return window.confirm(messageRef.current);
    }, []);

    const bypassNextNavigation = useCallback(
        (options?: BypassNavigationOptions) => {
            const hasScope =
                options?.method !== undefined || options?.url !== undefined;

            armBypass({
                method: options?.method ?? null,
                pathname:
                    options?.url !== undefined
                        ? normalizePathname(options.url)
                        : null,
                allowUnload: options?.allowUnload ?? !hasScope,
                fromPopstate: false,
            });
        },
        [armBypass],
    );

    return {
        confirmDiscard,
        bypassNextNavigation,
        resetBypass,
    };
}
