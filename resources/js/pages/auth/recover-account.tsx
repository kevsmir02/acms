import { Head, Link, useForm } from '@inertiajs/react';
import { Eye, EyeOff, Loader2 } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
import { formatManilaDateTime } from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import { login } from '@/routes';
import {
    request as requestAccountRecovery,
    store as storeAccountRecovery,
} from '@/routes/account/recovery';

interface RecoverAccountProps {
    tokenValid: boolean;
    token: string | null;
    verifiedEmail: string | null;
    expiresAt: string | null;
    isSynthetic: boolean;
    handlingMode?: string | null;
}

interface RecoverAccountFormData {
    token: string;
    password: string;
    password_confirmation: string;
}

export default function RecoverAccount({
    tokenValid,
    token,
    verifiedEmail,
    expiresAt,
    isSynthetic,
    handlingMode = null,
}: RecoverAccountProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const passwordInputRef = useRef<HTMLInputElement | null>(null);
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmation, setShowConfirmation] = useState(false);

    const form = useForm<RecoverAccountFormData>({
        token: token ?? '',
        password: '',
        password_confirmation: '',
    });

    useEffect(() => {
        if (!tokenValid) {
            return;
        }

        const isDesktopFinePointer =
            typeof window !== 'undefined' &&
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(pointer: fine)').matches &&
            window.innerWidth >= 768;

        if (isDesktopFinePointer) {
            passwordInputRef.current?.focus();
        }
    }, [tokenValid]);

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(storeAccountRecovery.url(), {
            onError: (errors) => {
                form.reset('password', 'password_confirmation');
                focusFirstError(
                    ['password', 'password_confirmation'],
                    errors,
                    formRef.current,
                );
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <AuthLayout>
            <Head title="Reset Sign-in Password" />
            <Card className="border-border shadow-sm">
                <CardHeader className="space-y-1.5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle as="h1" className="text-xl tracking-tight">
                            Reset Sign-in Password
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-1.5">
                            {tokenValid && handlingMode === 'assisted' ? (
                                <Badge variant="secondary">
                                    Assisted handoff
                                </Badge>
                            ) : null}
                            {tokenValid && isSynthetic ? (
                                <Badge variant="outline">
                                    Synthetic verification
                                </Badge>
                            ) : null}
                        </div>
                    </div>
                    <CardDescription>
                        {tokenValid
                            ? 'Set a fresh password for your verified ACMS Sign-in account. Prior active sessions will be signed out while preserving your Member record and transaction history.'
                            : 'This single-use recovery handoff cannot be redeemed.'}
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-4">
                    {!tokenValid ? (
                        <>
                            <Alert variant="destructive" role="alert">
                                <AlertDescription>
                                    {errors.token ??
                                        'This account recovery link is invalid, expired, or has already been used. Submit a new recovery request or contact chapter staff for assisted handling.'}
                                </AlertDescription>
                            </Alert>

                            <div className="flex flex-col gap-2">
                                <Button
                                    asChild
                                    className="min-h-11 w-full sm:min-h-9"
                                >
                                    <Link href={requestAccountRecovery.url()}>
                                        Request account recovery
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-11 w-full sm:min-h-9"
                                >
                                    <Link href={login.url()}>
                                        Return to Sign in
                                    </Link>
                                </Button>
                            </div>
                        </>
                    ) : (
                        <>
                            {verifiedEmail ? (
                                <div className="rounded-lg border border-border/70 bg-muted/20 p-3 text-sm">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Verified Sign-in email
                                    </p>
                                    <p
                                        translate="no"
                                        className="mt-0.5 font-medium break-all text-foreground"
                                    >
                                        {verifiedEmail}
                                    </p>
                                    {expiresAt ? (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Single-use recovery handoff expires{' '}
                                            {formatManilaDateTime(expiresAt)}.
                                        </p>
                                    ) : null}
                                </div>
                            ) : null}

                            {handlingMode === 'assisted' ? (
                                <Alert role="note">
                                    <AlertDescription>
                                        Direct assisted recovery handoff: set
                                        your new private password directly here.
                                        Chapter staff never see, set, or store
                                        your password.
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            {isSynthetic ? (
                                <Alert role="note">
                                    <AlertDescription>
                                        Synthetic verification handoff for
                                        non-production testing. Live proof,
                                        delivery, and privileged recovery remain
                                        governed by GATE-05.
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <form
                                ref={formRef}
                                onSubmit={handleSubmit}
                                noValidate
                                className="space-y-4"
                            >
                                {errors.token ? (
                                    <Alert variant="destructive" role="alert">
                                        <AlertDescription>
                                            {errors.token}
                                        </AlertDescription>
                                    </Alert>
                                ) : null}

                                <div className="space-y-2">
                                    <Label htmlFor="recovery_password">
                                        New password
                                    </Label>
                                    <div className="relative flex items-center">
                                        <Input
                                            ref={passwordInputRef}
                                            id="recovery_password"
                                            name="password"
                                            type={
                                                showPassword
                                                    ? 'text'
                                                    : 'password'
                                            }
                                            required
                                            autoComplete="new-password"
                                            value={form.data.password}
                                            onChange={(event) =>
                                                form.setData(
                                                    'password',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.password,
                                            )}
                                            aria-describedby={
                                                errors.password
                                                    ? 'recovery_password-hint recovery_password-error'
                                                    : 'recovery_password-hint'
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
                                    <p
                                        id="recovery_password-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Use at least 12 characters. Do not reuse
                                        your PMA or PRC number.
                                    </p>
                                    {errors.password ? (
                                        <p
                                            id="recovery_password-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.password}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="recovery_password_confirmation">
                                        Confirm new password
                                    </Label>
                                    <div className="relative flex items-center">
                                        <Input
                                            id="recovery_password_confirmation"
                                            name="password_confirmation"
                                            type={
                                                showConfirmation
                                                    ? 'text'
                                                    : 'password'
                                            }
                                            required
                                            autoComplete="new-password"
                                            value={
                                                form.data.password_confirmation
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'password_confirmation',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.password_confirmation,
                                            )}
                                            aria-describedby={
                                                errors.password_confirmation
                                                    ? 'recovery_password_confirmation-error'
                                                    : undefined
                                            }
                                            className="pr-12"
                                        />
                                        <button
                                            type="button"
                                            aria-pressed={showConfirmation}
                                            onClick={() =>
                                                setShowConfirmation(
                                                    (current) => !current,
                                                )
                                            }
                                            className="absolute top-1/2 right-0 flex size-11 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground transition-colors outline-none hover:text-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        >
                                            <span className="sr-only">
                                                {showConfirmation
                                                    ? 'Hide password confirmation'
                                                    : 'Show password confirmation'}
                                            </span>
                                            {showConfirmation ? (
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
                                    {errors.password_confirmation ? (
                                        <p
                                            id="recovery_password_confirmation-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.password_confirmation}
                                        </p>
                                    ) : null}
                                </div>

                                <Button
                                    type="submit"
                                    className="min-h-11 w-full sm:min-h-9"
                                    disabled={form.processing}
                                >
                                    {form.processing ? (
                                        <Loader2
                                            className="mr-1.5 size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Reset password
                                </Button>
                            </form>
                        </>
                    )}
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
