import { useEffect, useState } from 'react';

export function useIsDesktopOrPrint(minWidthPx = 768): boolean {
    const query = `(min-width: ${minWidthPx}px), print`;

    const [matches, setMatches] = useState<boolean>(() => {
        if (typeof window === 'undefined') {
            return true;
        }

        return window.matchMedia(query).matches;
    });

    useEffect(() => {
        const mediaQuery = window.matchMedia(query);
        const update = () => setMatches(mediaQuery.matches);

        update();
        mediaQuery.addEventListener('change', update);

        return () => mediaQuery.removeEventListener('change', update);
    }, [query]);

    return matches;
}
