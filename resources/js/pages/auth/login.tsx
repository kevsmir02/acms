import { Form, Head, Link } from '@inertiajs/react';
import { Eye, EyeOff, Loader2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { request as requestAccountRecovery } from '@/routes/account/recovery';
import { store } from '@/routes/login';

interface LoginProps {
    status: string | null;
}

interface LoginFormFields {
    email: string;
    password: string;
}

export default function Login({ status }: LoginProps) {
    const emailInputRef = useRef<HTMLInputElement>(null);
    const [showPassword, setShowPassword] = useState(false);

    useEffect(() => {
        const isDesktopFinePointer =
            typeof window !== 'undefined' &&
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(pointer: fine)').matches &&
            window.innerWidth >= 768;

        if (isDesktopFinePointer) {
            emailInputRef.current?.focus();
        }
    }, []);

    return (
        <AuthLayout>
            <Head title="Sign in" />
            <Card className="border-border shadow-sm">
                <CardHeader className="space-y-1">
                    <CardTitle as="h1" className="text-xl tracking-tight">
                        Sign in
                    </CardTitle>
                    <CardDescription>
                        Sign in with your activated ACMS account credentials.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {status ? (
                        <Alert role="status">
                            <AlertDescription>{status}</AlertDescription>
                        </Alert>
                    ) : null}

                    <Form<LoginFormFields>
                        {...store.form()}
                        noValidate
                        resetOnError={['password']}
                        className="space-y-4"
                    >
                        {({ errors, processing }) => {
                            const emailDescribedBy = errors.email
                                ? 'login-error-alert'
                                : undefined;
                            const passwordDescribedBy =
                                [
                                    errors.email ? 'login-error-alert' : null,
                                    errors.password ? 'password-error' : null,
                                ]
                                    .filter(Boolean)
                                    .join(' ') || undefined;

                            return (
                                <>
                                    {errors.email ? (
                                        <Alert
                                            id="login-error-alert"
                                            variant="destructive"
                                            role="alert"
                                        >
                                            <AlertDescription>
                                                {errors.email}
                                            </AlertDescription>
                                        </Alert>
                                    ) : null}

                                    <div className="space-y-2">
                                        <Label htmlFor="email">
                                            Sign-in email
                                        </Label>
                                        <Input
                                            ref={emailInputRef}
                                            id="email"
                                            name="email"
                                            type="email"
                                            required
                                            autoComplete="username"
                                            autoCorrect="off"
                                            autoCapitalize="none"
                                            spellCheck={false}
                                            aria-describedby={emailDescribedBy}
                                            placeholder="member@example.test…"
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="password">
                                            Password
                                        </Label>
                                        <div className="relative flex items-center">
                                            <Input
                                                id="password"
                                                name="password"
                                                type={
                                                    showPassword
                                                        ? 'text'
                                                        : 'password'
                                                }
                                                required
                                                autoComplete="current-password"
                                                aria-invalid={Boolean(
                                                    errors.password,
                                                )}
                                                aria-describedby={
                                                    passwordDescribedBy
                                                }
                                                className="pr-12"
                                            />
                                            <button
                                                type="button"
                                                aria-pressed={showPassword}
                                                onClick={() =>
                                                    setShowPassword(
                                                        (current) => !current,
                                                    )
                                                }
                                                className="absolute top-1/2 right-0 flex size-11 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground transition-colors outline-none hover:text-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                            >
                                                <span className="sr-only">
                                                    {showPassword
                                                        ? 'Hide password'
                                                        : 'Show password'}
                                                </span>
                                                {showPassword ? (
                                                    <EyeOff
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                ) : (
                                                    <Eye
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                )}
                                            </button>
                                        </div>
                                        {errors.password ? (
                                            <p
                                                id="password-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {errors.password}
                                            </p>
                                        ) : null}
                                    </div>

                                    <Button
                                        type="submit"
                                        className="min-h-11 w-full sm:min-h-9"
                                        disabled={processing}
                                    >
                                        {processing ? (
                                            <Loader2
                                                className="mr-1.5 size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        Sign in
                                    </Button>

                                    <div className="pt-1 text-center">
                                        <Link
                                            href={requestAccountRecovery.url()}
                                            className="inline-flex min-h-11 items-center text-sm font-medium text-primary underline-offset-4 hover:underline focus-visible:rounded-sm focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none sm:min-h-6"
                                        >
                                            Need to recover account access?
                                        </Link>
                                    </div>
                                </>
                            );
                        }}
                    </Form>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
