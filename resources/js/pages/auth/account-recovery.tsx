import { Head, Link, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useEffect, useRef } from 'react';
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
import { focusFirstError } from '@/lib/form-errors';
import { login } from '@/routes';
import { store as storeAccountRecoveryRequest } from '@/routes/account/recovery/request';

interface AccountRecoveryProps {
    status: string | null;
}

interface AccountRecoveryRequestFormData {
    email: string;
}

export default function AccountRecovery({ status }: AccountRecoveryProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const emailInputRef = useRef<HTMLInputElement | null>(null);

    const form = useForm<AccountRecoveryRequestFormData>({
        email: '',
    });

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

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(storeAccountRecoveryRequest.url(), {
            onSuccess: () => {
                form.reset('email');
            },
            onError: (errors) => {
                focusFirstError(['email'], errors, formRef.current);
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <AuthLayout>
            <Head title="Account Recovery" />
            <Card className="border-border shadow-sm">
                <CardHeader className="space-y-1">
                    <CardTitle as="h1" className="text-xl tracking-tight">
                        Account Recovery
                    </CardTitle>
                    <CardDescription>
                        Request password recovery for an existing verified ACMS
                        Sign-in account binding.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-4">
                    {status ? (
                        <Alert role="status">
                            <AlertDescription>{status}</AlertDescription>
                        </Alert>
                    ) : null}

                    <form
                        ref={formRef}
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        <div className="space-y-2">
                            <Label htmlFor="recovery_email">
                                Sign-in email
                            </Label>
                            <Input
                                ref={emailInputRef}
                                id="recovery_email"
                                name="email"
                                type="email"
                                required
                                autoComplete="username"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={form.data.email}
                                onChange={(event) =>
                                    form.setData('email', event.target.value)
                                }
                                aria-invalid={Boolean(errors.email)}
                                aria-describedby={
                                    errors.email
                                        ? 'recovery_email-error'
                                        : undefined
                                }
                                placeholder="member@example.test…"
                            />
                            {errors.email ? (
                                <p
                                    id="recovery_email-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.email}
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
                            Request account recovery
                        </Button>
                    </form>

                    <Alert role="note">
                        <AlertDescription>
                            Cannot access your email, experiencing bounced
                            messages, or using an unverified, shared,
                            secretary-managed, or privileged staff account?
                            Contact chapter staff for assisted account recovery.
                        </AlertDescription>
                    </Alert>

                    <Button
                        asChild
                        variant="outline"
                        className="min-h-11 w-full sm:min-h-9"
                    >
                        <Link href={login.url()}>Return to Sign in</Link>
                    </Button>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
