import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AuthLayout from '@/layouts/auth-layout';
import { login, logout } from '@/routes';

interface ForbiddenProps {
    accountEmail: string | null;
    homeUrl: string | null;
    homeLabel: string | null;
}

export default function Forbidden({
    accountEmail,
    homeUrl,
    homeLabel,
}: ForbiddenProps) {
    const { auth } = usePage().props;
    const activeEmail = accountEmail ?? auth.account?.email ?? null;
    const isAuthenticated = auth.account !== null || activeEmail !== null;

    return (
        <AuthLayout>
            <Head title="Access denied" />
            <Card>
                <CardHeader className="space-y-3">
                    <div className="flex items-center gap-2">
                        <StatusBadge role="authority" icon={Lock}>
                            <span translate="no">HTTP 403</span> · Access
                            Restricted
                        </StatusBadge>
                    </div>
                    <div className="space-y-1">
                        <CardTitle
                            as="h1"
                            className="font-serif text-2xl font-semibold tracking-tight"
                        >
                            Access denied
                        </CardTitle>
                        <CardDescription>
                            Your current Sign-in account does not have
                            permission to view or perform this action. Nothing
                            was changed.
                        </CardDescription>
                    </div>
                </CardHeader>
                <CardContent className="space-y-4">
                    {activeEmail ? (
                        <div className="rounded-md border border-border bg-sunken px-3 py-2.5 text-sm text-muted-foreground">
                            Signed in as{' '}
                            <span
                                translate="no"
                                className="font-medium break-all text-foreground"
                            >
                                {activeEmail}
                            </span>
                        </div>
                    ) : null}

                    {isAuthenticated && homeUrl === null ? (
                        <p className="text-sm text-muted-foreground">
                            This Sign-in account is not linked to a member
                            profile or assigned a staff workspace. Sign out to
                            switch accounts.
                        </p>
                    ) : null}

                    <div className="flex flex-wrap items-center gap-3 pt-1">
                        {homeUrl ? (
                            <Button asChild className="min-h-11 sm:min-h-9">
                                <Link href={homeUrl}>
                                    {homeLabel ?? 'Go to your home page'}
                                </Link>
                            </Button>
                        ) : null}

                        {isAuthenticated ? (
                            <Form {...logout.form()}>
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant={
                                            homeUrl ? 'outline' : 'default'
                                        }
                                        className="min-h-11 sm:min-h-9"
                                        loading={processing}
                                    >
                                        Sign out
                                    </Button>
                                )}
                            </Form>
                        ) : !homeUrl ? (
                            <Button asChild className="min-h-11 sm:min-h-9">
                                <Link href={login.url()}>Sign in</Link>
                            </Button>
                        ) : null}
                    </div>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
