import type { ReactNode } from 'react';

interface AuthLayoutProps {
    children: ReactNode;
}

export default function AuthLayout({ children }: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col items-center justify-center bg-muted/40 px-4 py-8">
            <div className="w-full max-w-md space-y-6">
                <header className="text-center">
                    <p className="text-xs font-semibold tracking-widest text-muted-foreground uppercase">
                        Angeles City Medical Society
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight text-foreground">
                        ACMS Portal
                    </h1>
                </header>
                <main>{children}</main>
            </div>
        </div>
    );
}
