import { Form, Head } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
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
import { store } from '@/routes/login';

interface LoginProps {
    status: string | null;
}

interface LoginFormFields {
    email: string;
    password: string;
}

export default function Login({ status }: LoginProps) {
    return (
        <AuthLayout>
            <Head title="Sign in" />
            <Card>
                <CardHeader>
                    <CardTitle className="text-xl">Sign in</CardTitle>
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
                        resetOnError={['password']}
                        className="space-y-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                {errors.email ? (
                                    <Alert variant="destructive" role="alert">
                                        <AlertDescription>
                                            {errors.email}
                                        </AlertDescription>
                                    </Alert>
                                ) : null}

                                <div className="space-y-2">
                                    <Label htmlFor="email">Sign-in email</Label>
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        required
                                        autoFocus
                                        autoComplete="username"
                                        aria-invalid={Boolean(errors.email)}
                                        placeholder="member@example.test"
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="password">Password</Label>
                                    <Input
                                        id="password"
                                        name="password"
                                        type="password"
                                        required
                                        autoComplete="current-password"
                                        aria-invalid={Boolean(errors.password)}
                                    />
                                    {errors.password ? (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {errors.password}
                                        </p>
                                    ) : null}
                                </div>

                                <Button
                                    type="submit"
                                    className="w-full"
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
                            </>
                        )}
                    </Form>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
