import { useEffect, useState } from 'react';

export function useIsDesktopOrPrint(): boolean {
    const [matches, setMatches] = useState<boolean>(() => {
        if (typeof window === 'undefined') {
            return true;
        }

        return window.matchMedia('(min-width: 768px), print').matches;
    });

    useEffect(() => {
        const mediaQuery = window.matchMedia('(min-width: 768px), print');
        const update = () => setMatches(mediaQuery.matches);

        update();
        mediaQuery.addEventListener('change', update);

        return () => mediaQuery.removeEventListener('change', update);
    }, []);

    return matches;
}
