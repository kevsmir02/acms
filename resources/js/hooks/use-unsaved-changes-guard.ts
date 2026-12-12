import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';

const DEFAULT_UNSAVED_MESSAGE =
    'You have unsaved changes. Leave without saving?';

export interface UnsavedChangesGuard {
    confirmDiscard: () => boolean;
    bypassNextNavigation: () => void;
}

export function useUnsavedChangesGuard(
    isDirty: boolean,
    message = DEFAULT_UNSAVED_MESSAGE,
): UnsavedChangesGuard {
    const isDirtyRef = useRef(isDirty);
    const messageRef = useRef(message);
    const bypassRef = useRef(false);
    const bypassTimeoutRef = useRef<number | null>(null);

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
            if (!isDirtyRef.current) {
                return;
            }

            if (bypassRef.current) {
                resetBypass();

                return;
            }

            if (event.detail.visit.method !== 'get') {
                return;
            }

            if (!window.confirm(messageRef.current)) {
                return false;
            }
        });

        const removeFinishListener = router.on('finish', () => {
            resetBypass();
        });

        return () => {
            removeBeforeListener();
            removeFinishListener();
            resetBypass();
        };
    }, [resetBypass]);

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
    };
}
