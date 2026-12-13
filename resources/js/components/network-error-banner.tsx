import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

export function NetworkErrorBanner() {
    const [hasError, setHasError] = useState(false);

    useEffect(() => {
        const removeErrorListener = router.on('networkError', () => {
            setHasError(true);
        });
        const removeStartListener = router.on('start', () => {
            setHasError(false);
        });

        return () => {
            removeErrorListener();
            removeStartListener();
        };
    }, []);

    if (!hasError) {
        return null;
    }

    return (
        <Alert
            variant="warning"
            showIcon
            role="alert"
            action={
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => {
                        setHasError(false);
                        router.reload();
                    }}
                >
                    Retry
                </Button>
            }
            onDismiss={() => setHasError(false)}
        >
            <AlertTitle>Couldn’t reach ACMS</AlertTitle>
            <AlertDescription>
                Your request was not sent. Check your connection and try again;
                the form is unchanged.
            </AlertDescription>
        </Alert>
    );
}
