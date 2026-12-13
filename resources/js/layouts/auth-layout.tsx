import type { ReactNode } from 'react';
import { NetworkErrorBanner } from '@/components/network-error-banner';

interface AuthLayoutProps {
    children: ReactNode;
}

export default function AuthLayout({ children }: AuthLayoutProps) {
    return (
        <div className="flex min-h-dvh flex-wrap bg-background text-foreground">
            <aside className="hidden flex-[1_1_520px] flex-col justify-between bg-sidebar p-14 text-sidebar-foreground lg:flex">
                <div className="space-y-6">
                    <div className="inline-flex rounded-full bg-white p-[5px]">
                        <img
                            src="/images/brand/acms-seal.png"
                            alt=""
                            width={132}
                            height={132}
                            className="size-[132px] rounded-full object-contain"
                        />
                    </div>
                    <div className="space-y-3">
                        <p className="text-[11px]/4 font-semibold tracking-[0.06em] text-seal-lime uppercase">
                            Est. 1972 · Pampanga
                        </p>
                        <p
                            translate="no"
                            className="font-serif text-[40px]/12 font-semibold text-white"
                        >
                            Angeles City Medical Society
                        </p>
                        <p className="max-w-md text-[17px]/[27px] text-sidebar-foreground/90">
                            Membership registry, dues ledger, certificates of
                            good standing, and society governance.
                        </p>
                    </div>
                </div>

                <p className="text-[13px] text-brand-green-300">
                    For account assistance, contact the ACMS chapter
                    secretariat.
                </p>
            </aside>

            <div className="flex flex-[1_1_520px] flex-col items-center justify-center px-4 py-8 sm:px-6 sm:py-12">
                <header className="mb-6 flex flex-col items-center gap-2.5 text-center lg:hidden">
                    <img
                        src="/images/brand/acms-seal.png"
                        alt="Angeles City Medical Society seal"
                        width={64}
                        height={64}
                        className="size-16 rounded-full object-contain"
                    />
                    <p
                        translate="no"
                        className="font-serif text-xl/7 font-semibold text-foreground"
                    >
                        Angeles City Medical Society
                    </p>
                </header>
                <main className="w-full max-w-[420px] space-y-4">
                    <NetworkErrorBanner />
                    {children}
                </main>
            </div>
        </div>
    );
}
