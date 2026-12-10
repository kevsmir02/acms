import { Form, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { logout } from '@/routes';
import { index as memberObligationsIndex } from '@/routes/member/obligations';
import { show as showProfile } from '@/routes/member/profile';
import { index as staffClassificationsIndex } from '@/routes/staff/classifications';
import { index as staffAssessmentsIndex } from '@/routes/staff/finance/assessments';
import { index as staffBalanceDefinitionsIndex } from '@/routes/staff/finance/balance-definitions';
import { index as staffFeeSchedulesIndex } from '@/routes/staff/finance/fee-schedules';
import { index as staffFiscalYearsIndex } from '@/routes/staff/finance/fiscal-years';
import { index as staffPaymentSubmissionsIndex } from '@/routes/staff/finance/payment-submissions';
import {
    index as staffFinancialReportsIndex,
    verifiedCollections as staffVerifiedCollectionsReport,
} from '@/routes/staff/finance/reports';
import { index as staffVerificationsIndex } from '@/routes/staff/finance/verifications';
import { index as staffMigrationReconciliationIndex } from '@/routes/staff/migration/reconciliation';
import {
    create as createStaffMember,
    index as staffRosterIndex,
} from '@/routes/staff/members';

interface AppLayoutProps {
    children: ReactNode;
    title: string;
}

export default function AppLayout({ children, title }: AppLayoutProps) {
    const page = usePage();
    const { auth, flash } = page.props;
    const account = auth.account;
    const currentPath = page.url.split('?')[0] ?? '';
    const isProfileActive = currentPath === showProfile.url();
    const isObligationsActive = currentPath.startsWith(
        memberObligationsIndex.url(),
    );
    const isRosterActive = currentPath.startsWith(staffRosterIndex.url());
    const isEnrollMemberActive = currentPath === createStaffMember.url();
    const isClassificationsActive = currentPath.startsWith(
        staffClassificationsIndex.url(),
    );
    const isFinanceSetupActive =
        currentPath.startsWith(staffFeeSchedulesIndex.url()) ||
        currentPath.startsWith(staffFiscalYearsIndex.url()) ||
        currentPath.startsWith(staffBalanceDefinitionsIndex.url());
    const isAssessmentsActive = currentPath.startsWith(
        staffAssessmentsIndex.url(),
    );
    const isPaymentEntryActive = currentPath.startsWith(
        staffPaymentSubmissionsIndex.url(),
    );
    const isVerificationsActive = currentPath.startsWith(
        staffVerificationsIndex.url(),
    );
    const isFinancialReportsActive = currentPath.startsWith(
        staffFinancialReportsIndex.url(),
    );
    const isMigrationReconciliationActive = currentPath.startsWith(
        staffMigrationReconciliationIndex.url(),
    );

    return (
        <div className="min-h-svh bg-muted/30 text-foreground print:min-h-0 print:bg-white">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground print:hidden"
            >
                Skip to main content
            </a>

            <header className="border-b bg-background print:hidden">
                <div className="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <div className="flex flex-wrap items-center gap-4">
                        <span className="text-sm font-semibold tracking-tight text-foreground">
                            ACMS
                        </span>
                        <nav
                            aria-label="Primary navigation"
                            className="flex flex-wrap items-center gap-2"
                        >
                            {account?.hasMemberProfile ? (
                                <>
                                    <Link
                                        href={showProfile.url()}
                                        aria-current={
                                            isProfileActive ? 'page' : undefined
                                        }
                                        className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                            isProfileActive
                                                ? 'bg-accent text-accent-foreground'
                                                : 'text-foreground'
                                        }`}
                                    >
                                        My Profile
                                    </Link>
                                    <Link
                                        href={memberObligationsIndex.url()}
                                        aria-current={
                                            isObligationsActive
                                                ? 'page'
                                                : undefined
                                        }
                                        className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                            isObligationsActive
                                                ? 'bg-accent text-accent-foreground'
                                                : 'text-foreground'
                                        }`}
                                    >
                                        My Obligations
                                    </Link>
                                </>
                            ) : null}
                            {account?.canBrowseRoster ? (
                                <Link
                                    href={staffRosterIndex.url()}
                                    aria-current={
                                        isRosterActive ? 'page' : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isRosterActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Member Roster
                                </Link>
                            ) : null}
                            {account?.canManageMembers &&
                            !account?.canBrowseRoster ? (
                                <Link
                                    href={createStaffMember.url()}
                                    aria-current={
                                        isEnrollMemberActive
                                            ? 'page'
                                            : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isEnrollMemberActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Enroll Member
                                </Link>
                            ) : null}
                            {account?.canManageClassifications ? (
                                <Link
                                    href={staffClassificationsIndex.url()}
                                    aria-current={
                                        isClassificationsActive
                                            ? 'page'
                                            : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isClassificationsActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Classifications
                                </Link>
                            ) : null}
                            {account?.canManageFinanceSchedules ? (
                                <Link
                                    href={staffFeeSchedulesIndex.url()}
                                    aria-current={
                                        isFinanceSetupActive
                                            ? 'page'
                                            : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isFinanceSetupActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Finance Setup
                                </Link>
                            ) : null}
                            {account?.canManageFinanceAssessments ? (
                                <Link
                                    href={staffAssessmentsIndex.url()}
                                    aria-current={
                                        isAssessmentsActive ? 'page' : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isAssessmentsActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Assessments & Balances
                                </Link>
                            ) : null}
                            {account?.canSubmitPaymentsOnBehalf ? (
                                <Link
                                    href={staffPaymentSubmissionsIndex.url()}
                                    aria-current={
                                        isPaymentEntryActive
                                            ? 'page'
                                            : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isPaymentEntryActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Payment Entry
                                </Link>
                            ) : null}
                            {account?.canVerifyPayments ? (
                                <Link
                                    href={staffVerificationsIndex.url()}
                                    aria-current={
                                        isVerificationsActive
                                            ? 'page'
                                            : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isVerificationsActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Payment Verification
                                </Link>
                            ) : null}
                            {account?.canViewFinancialReports ? (
                                <Link
                                    href={staffVerifiedCollectionsReport.url()}
                                    aria-current={
                                        isFinancialReportsActive
                                            ? 'page'
                                            : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isFinancialReportsActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Financial Reports
                                </Link>
                            ) : null}
                            {account?.canViewMigrationReconciliation ? (
                                <Link
                                    href={staffMigrationReconciliationIndex.url()}
                                    aria-current={
                                        isMigrationReconciliationActive
                                            ? 'page'
                                            : undefined
                                    }
                                    className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isMigrationReconciliationActive
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-foreground'
                                    }`}
                                >
                                    Reconciliation
                                </Link>
                            ) : null}
                        </nav>
                    </div>

                    {account ? (
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="max-w-[200px] truncate text-xs text-muted-foreground sm:max-w-none sm:text-sm">
                                {account.email}
                            </span>
                            <Form {...logout.form()}>
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        size="sm"
                                        disabled={processing}
                                    >
                                        {processing
                                            ? 'Signing out...'
                                            : 'Sign out'}
                                    </Button>
                                )}
                            </Form>
                        </div>
                    ) : null}
                </div>
            </header>

            <main
                id="main-content"
                className="mx-auto max-w-4xl space-y-6 px-4 py-6 sm:px-6 print:max-w-none print:space-y-4 print:px-0 print:py-0"
            >
                <div className="space-y-1 print:hidden">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {title}
                    </h1>
                </div>

                {flash.status ? (
                    <Alert role="status" className="print:hidden">
                        <AlertDescription>{flash.status}</AlertDescription>
                    </Alert>
                ) : null}

                {children}
            </main>
        </div>
    );
}
