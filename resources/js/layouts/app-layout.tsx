import { Form, Link, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import StaffWorkspaceLayout, {
    type StaffWorkspaceBreadcrumb,
    type StaffWorkspaceWidth,
} from '@/layouts/staff-workspace-layout';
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
import {
    create as createStaffMember,
    index as staffRosterIndex,
} from '@/routes/staff/members';
import { index as staffMigrationReconciliationIndex } from '@/routes/staff/migration/reconciliation';
import {
    create as createStaffPmaFiling,
    index as staffPmaFilingsIndex,
} from '@/routes/staff/pma/remittance-filings';

interface AppLayoutProps {
    children: ReactNode;
    title: string;
    description?: string;
    actions?: ReactNode;
    breadcrumbs?: StaffWorkspaceBreadcrumb[];
    width?: StaffWorkspaceWidth;
}

interface NavLinkProps {
    href: string;
    active: boolean;
    children: ReactNode;
}

function NavLink({ href, active, children }: NavLinkProps) {
    return (
        <Link
            href={href}
            aria-current={active ? 'page' : undefined}
            className={`rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                active ? 'bg-accent text-accent-foreground' : 'text-foreground'
            }`}
        >
            {children}
        </Link>
    );
}

export default function AppLayout({
    children,
    title,
    description,
    actions,
    breadcrumbs,
    width = 'standard',
}: AppLayoutProps) {
    const page = usePage();
    const { auth, flash } = page.props;
    const account = auth.account;
    const currentPath = page.url.split('?')[0] ?? '';

    if (currentPath.startsWith('/staff')) {
        return (
            <StaffWorkspaceLayout
                title={title}
                description={description}
                actions={actions}
                breadcrumbs={breadcrumbs}
                width={width}
            >
                {children}
            </StaffWorkspaceLayout>
        );
    }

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
    const isPmaFilingsActive = currentPath.startsWith(
        staffPmaFilingsIndex.url(),
    );
    const isRecordPmaFilingActive = currentPath === createStaffPmaFiling.url();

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
                        <span
                            translate="no"
                            className="text-sm font-semibold tracking-tight text-foreground"
                        >
                            ACMS
                        </span>
                        <nav
                            aria-label="Primary navigation"
                            className="flex flex-wrap items-center gap-2"
                        >
                            {account?.hasMemberProfile ? (
                                <>
                                    <NavLink
                                        href={showProfile.url()}
                                        active={isProfileActive}
                                    >
                                        My Profile
                                    </NavLink>
                                    <NavLink
                                        href={memberObligationsIndex.url()}
                                        active={isObligationsActive}
                                    >
                                        My Obligations
                                    </NavLink>
                                </>
                            ) : null}
                            {account?.canBrowseRoster ? (
                                <NavLink
                                    href={staffRosterIndex.url()}
                                    active={isRosterActive}
                                >
                                    Members
                                </NavLink>
                            ) : null}
                            {account?.canManageMembers &&
                            !account?.canBrowseRoster ? (
                                <NavLink
                                    href={createStaffMember.url()}
                                    active={isEnrollMemberActive}
                                >
                                    Enroll Member
                                </NavLink>
                            ) : null}
                            {account?.canManageClassifications ? (
                                <NavLink
                                    href={staffClassificationsIndex.url()}
                                    active={isClassificationsActive}
                                >
                                    Classifications
                                </NavLink>
                            ) : null}
                            {account?.canManageFinanceSchedules ? (
                                <NavLink
                                    href={staffFeeSchedulesIndex.url()}
                                    active={isFinanceSetupActive}
                                >
                                    Finance Setup
                                </NavLink>
                            ) : null}
                            {account?.canManageFinanceAssessments ? (
                                <NavLink
                                    href={staffAssessmentsIndex.url()}
                                    active={isAssessmentsActive}
                                >
                                    Assessments & Balances
                                </NavLink>
                            ) : null}
                            {account?.canSubmitPaymentsOnBehalf ? (
                                <NavLink
                                    href={staffPaymentSubmissionsIndex.url()}
                                    active={isPaymentEntryActive}
                                >
                                    Payment Entry
                                </NavLink>
                            ) : null}
                            {account?.canVerifyPayments ? (
                                <NavLink
                                    href={staffVerificationsIndex.url()}
                                    active={isVerificationsActive}
                                >
                                    Payment Verification
                                </NavLink>
                            ) : null}
                            {account?.canViewFinancialReports ? (
                                <NavLink
                                    href={staffVerifiedCollectionsReport.url()}
                                    active={isFinancialReportsActive}
                                >
                                    Financial Reports
                                </NavLink>
                            ) : null}
                            {account?.canViewMigrationReconciliation ? (
                                <NavLink
                                    href={staffMigrationReconciliationIndex.url()}
                                    active={isMigrationReconciliationActive}
                                >
                                    Migration Reconciliation
                                </NavLink>
                            ) : null}
                            {account?.canViewPmaRemittanceFilings ? (
                                <NavLink
                                    href={staffPmaFilingsIndex.url()}
                                    active={isPmaFilingsActive}
                                >
                                    PMA Filings
                                </NavLink>
                            ) : null}
                            {account?.canRecordPmaRemittanceFilings &&
                            !account?.canViewPmaRemittanceFilings ? (
                                <NavLink
                                    href={createStaffPmaFiling.url()}
                                    active={isRecordPmaFilingActive}
                                >
                                    Record PMA Filing
                                </NavLink>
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
                                        {processing ? (
                                            <Loader2
                                                className="mr-1.5 size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        Sign out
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
