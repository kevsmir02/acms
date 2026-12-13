import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent, useEffect, useRef } from 'react';
import { FormField } from '@/components/form-field';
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
            <Card className="rounded-xl border-border bg-card shadow-e2">
                <CardHeader className="space-y-1 px-7 pt-7 pb-4">
                    <CardTitle
                        as="h1"
                        className="text-xl/7 font-semibold tracking-[-0.011em]"
                    >
                        Account Recovery
                    </CardTitle>
                    <CardDescription className="text-[15px]/6">
                        Request password recovery for an existing verified ACMS
                        Sign-in account binding.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-[18px] px-7 pb-7">
                    {status ? (
                        <Alert variant="success" showIcon>
                            <AlertDescription>{status}</AlertDescription>
                        </Alert>
                    ) : null}

                    <form
                        ref={formRef}
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        <FormField
                            id="recovery_email"
                            label="Sign-in email"
                            error={errors.email}
                            errorRole="polite"
                        >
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
                                className="h-11 text-base sm:text-base"
                            />
                        </FormField>

                        <Button
                            type="submit"
                            size="lg"
                            className="w-full"
                            loading={form.processing}
                        >
                            Request account recovery
                        </Button>
                    </form>

                    <div
                        role="note"
                        className="rounded-lg bg-sunken px-3.5 py-3 text-[13px]/5 text-ink-2"
                    >
                        Cannot access your email, experiencing bounced messages,
                        or using an unverified, shared, secretary-managed, or
                        privileged staff account? Contact chapter staff for
                        assisted account recovery.
                    </div>

                    <Button
                        asChild
                        variant="outline"
                        size="lg"
                        className="w-full"
                    >
                        <Link href={login.url()}>Return to Sign in</Link>
                    </Button>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
