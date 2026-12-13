import { Form, Head, Link } from '@inertiajs/react';
import { CircleAlert, Eye, EyeOff } from 'lucide-react';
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
            <Card className="rounded-xl border-border bg-card shadow-e2">
                <CardHeader className="space-y-1 px-7 pt-7 pb-4">
                    <CardTitle
                        as="h1"
                        className="text-2xl/8 font-semibold tracking-[-0.011em]"
                    >
                        Sign in
                    </CardTitle>
                    <CardDescription className="text-[15px]/6">
                        Sign in with your activated ACMS account credentials.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-[18px] px-7 pb-7">
                    {status ? (
                        <Alert variant="success" showIcon>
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
                                            variant="danger"
                                            showIcon
                                        >
                                            <AlertDescription>
                                                {errors.email}
                                            </AlertDescription>
                                        </Alert>
                                    ) : null}

                                    <div className="space-y-1.5">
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
                                            aria-invalid={Boolean(errors.email)}
                                            aria-describedby={emailDescribedBy}
                                            placeholder="member@example.test…"
                                            className="h-11 text-base"
                                        />
                                    </div>

                                    <div className="space-y-1.5">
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
                                                className="h-11 pr-12 text-base"
                                            />
                                            <button
                                                type="button"
                                                aria-pressed={showPassword}
                                                onClick={() =>
                                                    setShowPassword(
                                                        (current) => !current,
                                                    )
                                                }
                                                className="absolute top-1/2 right-0 flex size-11 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground transition-[color,background-color] duration-[120ms] outline-none hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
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
                                                className="flex items-start gap-1.5 text-xs/[18px] text-status-danger-text"
                                            >
                                                <CircleAlert
                                                    className="mt-0.5 size-3.5 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                <span>{errors.password}</span>
                                            </p>
                                        ) : null}
                                    </div>

                                    <Button
                                        type="submit"
                                        size="lg"
                                        className="w-full"
                                        loading={processing}
                                    >
                                        Sign in
                                    </Button>

                                    <div className="rounded-lg bg-sunken px-3.5 py-3 text-center text-[13px] text-ink-2">
                                        <Link
                                            href={requestAccountRecovery.url()}
                                            className="inline-flex min-h-11 items-center font-medium text-primary underline-offset-[3px] hover:text-primary-hover hover:underline focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:min-h-6"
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
