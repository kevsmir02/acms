import { Form, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ChevronRight, Loader2, Menu } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { logout } from '@/routes';
import { show as showMemberCogsStatus } from '@/routes/member/cogs-status';
import { index as memberElectionsIndex } from '@/routes/member/elections';
import { index as memberObligationsIndex } from '@/routes/member/obligations';
import { show as showProfile } from '@/routes/member/profile';
import { index as staffClassificationsIndex } from '@/routes/staff/classifications';
import {
    create as createStaffCogsCertificate,
    index as staffCogsCertificatesIndex,
} from '@/routes/staff/cogs/certificates';
import { index as staffCogsEligibilityIndex } from '@/routes/staff/cogs/eligibility';
import { index as staffElectionsIndex } from '@/routes/staff/elections';
import { index as staffElectionArchivesIndex } from '@/routes/staff/elections/archives';
import { index as staffAssessmentsIndex } from '@/routes/staff/finance/assessments';
import { index as staffFeeSchedulesIndex } from '@/routes/staff/finance/fee-schedules';
import { index as staffPaymentSubmissionsIndex } from '@/routes/staff/finance/payment-submissions';
import { verifiedCollections as staffVerifiedCollectionsReport } from '@/routes/staff/finance/reports';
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
import {
    create as createStaffReturnedControl,
    index as staffReturnedControlsIndex,
} from '@/routes/staff/pma/returned-controls';
import type { AuthAccount } from '@/types/global';

export type MemberPortalWidth = 'focused' | 'standard' | 'wide';

export interface MemberPortalBreadcrumb {
    label: string;
    href?: string;
}

export interface MemberPortalLayoutProps {
    children: ReactNode;
    title: string;
    description?: string;
    actions?: ReactNode;
    breadcrumbs?: MemberPortalBreadcrumb[];
    width?: MemberPortalWidth;
}

const WIDTH_CLASS_MAP: Record<MemberPortalWidth, string> = {
    focused: 'max-w-[var(--container-focused)]',
    standard: 'max-w-[var(--container-standard)]',
    wide: 'max-w-[var(--container-wide)]',
};

export function resolveStaffWorkspaceHomeUrl(
    account: AuthAccount | null,
): string | null {
    if (!account || !account.hasMemberProfile) {
        return null;
    }

    if (account.canBrowseRoster) {
        return staffRosterIndex.url();
    }

    if (account.canManageMembers) {
        return createStaffMember.url();
    }

    if (account.canManageClassifications) {
        return staffClassificationsIndex.url();
    }

    if (account.canManageFinanceSchedules) {
        return staffFeeSchedulesIndex.url();
    }

    if (account.canManageFinanceAssessments) {
        return staffAssessmentsIndex.url();
    }

    if (account.canVerifyPayments || account.canCorrectPaidAllocations) {
        return staffVerificationsIndex.url();
    }

    if (account.canSubmitPaymentsOnBehalf) {
        return staffPaymentSubmissionsIndex.url();
    }

    if (account.canViewFinancialReports) {
        return staffVerifiedCollectionsReport.url();
    }

    if (account.canViewMigrationReconciliation) {
        return staffMigrationReconciliationIndex.url();
    }

    if (account.canViewPmaRemittanceFilings) {
        return staffPmaFilingsIndex.url();
    }

    if (account.canRecordPmaRemittanceFilings) {
        return createStaffPmaFiling.url();
    }

    if (account.canViewCogsCertificates) {
        return staffCogsCertificatesIndex.url();
    }

    if (account.canIssueCogsCertificates) {
        return createStaffCogsCertificate.url();
    }

    if (account.canViewReturnedControlNumbers) {
        return staffReturnedControlsIndex.url();
    }

    if (account.canRecordReturnedControlNumbers) {
        return createStaffReturnedControl.url();
    }

    if (account.canViewCogsEligibility) {
        return staffCogsEligibilityIndex.url();
    }

    if (
        account.canViewElections ||
        account.canManageElectionSetup ||
        account.canManageElectionVoterRoll ||
        account.canViewElectionParticipation ||
        account.canViewElectionCounts ||
        account.canViewElectionInterimCounts ||
        account.canCertifyElectionResults
    ) {
        return staffElectionsIndex.url();
    }

    if (account.canViewElectionArchives) {
        return staffElectionArchivesIndex.url();
    }

    return null;
}

export default function MemberPortalLayout({
    children,
    title,
    description,
    actions,
    breadcrumbs,
    width = 'standard',
}: MemberPortalLayoutProps) {
    const page = usePage();
    const { auth, flash } = page.props;
    const account = auth.account;
    const currentPath = page.url.split('?')[0] ?? '';

    const [mobileNavOpen, setMobileNavOpen] = useState(false);

    const widthClass = WIDTH_CLASS_MAP[width];
    const hasMemberProfile = account?.hasMemberProfile ?? false;
    const isProfileActive = currentPath === showProfile.url();
    const isObligationsActive = currentPath.startsWith(
        memberObligationsIndex.url(),
    );
    const isCogsStatusActive = currentPath.startsWith(
        showMemberCogsStatus.url(),
    );
    const isElectionsActive = currentPath.startsWith(
        memberElectionsIndex.url(),
    );
    const staffWorkspaceUrl = resolveStaffWorkspaceHomeUrl(account);

    const navItems = hasMemberProfile
        ? [
              {
                  label: 'My Profile',
                  href: showProfile.url(),
                  active: isProfileActive,
              },
              {
                  label: 'My Obligations',
                  href: memberObligationsIndex.url(),
                  active: isObligationsActive,
              },
              {
                  label: 'COGS Status',
                  href: showMemberCogsStatus.url(),
                  active: isCogsStatusActive,
              },
              {
                  label: 'Elections',
                  href: memberElectionsIndex.url(),
                  active: isElectionsActive,
              },
          ]
        : [];

    return (
        <div className="flex min-h-svh flex-col bg-background text-foreground print:block print:min-h-0 print:bg-white">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground print:hidden"
            >
                Skip to main content
            </a>

            <header
                data-acms-shell-chrome="header"
                className="sticky top-0 z-30 border-b bg-card/95 backdrop-blur supports-[backdrop-filter]:bg-card/85 print:hidden"
            >
                <div
                    className={`mx-auto flex h-14 w-full ${widthClass} items-center justify-between gap-2 px-4 sm:gap-4 sm:px-6`}
                >
                    <div className="flex min-w-0 items-center gap-2 sm:gap-4">
                        <Sheet
                            open={mobileNavOpen}
                            onOpenChange={setMobileNavOpen}
                        >
                            <SheetTrigger asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    className="size-11 shrink-0 md:hidden"
                                    aria-label="Open navigation menu"
                                    aria-expanded={mobileNavOpen}
                                >
                                    <Menu
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </SheetTrigger>
                            <SheetContent
                                side="left"
                                className="flex h-full flex-col overflow-hidden p-0"
                            >
                                <SheetHeader className="shrink-0 border-b px-4 py-3 text-left">
                                    <SheetTitle className="flex items-center gap-2 text-base">
                                        <span translate="no">ACMS</span>
                                        <span className="inline-flex items-center rounded-md border border-border bg-[var(--brand-surface-tint)] px-2 py-0.5 text-xs font-medium text-[var(--brand-accent-foreground)]">
                                            Member Portal
                                        </span>
                                    </SheetTitle>
                                    <SheetDescription
                                        translate="no"
                                        className="truncate text-xs text-muted-foreground"
                                    >
                                        {account?.email ??
                                            'Member Portal navigation'}
                                    </SheetDescription>
                                </SheetHeader>

                                <nav
                                    aria-label="Primary navigation"
                                    className="flex flex-1 flex-col gap-1 overflow-y-auto px-3 py-4"
                                >
                                    {navItems.map((item) => (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            aria-current={
                                                item.active ? 'page' : undefined
                                            }
                                            onClick={() =>
                                                setMobileNavOpen(false)
                                            }
                                            className={`flex min-h-11 items-center rounded-md px-3 py-2 text-sm font-medium transition-[color,background-color] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                                item.active
                                                    ? 'bg-accent text-accent-foreground'
                                                    : 'text-foreground/85 hover:bg-muted hover:text-foreground'
                                            }`}
                                        >
                                            {item.label}
                                        </Link>
                                    ))}

                                    {staffWorkspaceUrl ? (
                                        <div className="mt-4 border-t pt-4">
                                            <p className="px-3 pb-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                                                Staff Access
                                            </p>
                                            <Link
                                                href={staffWorkspaceUrl}
                                                onClick={() =>
                                                    setMobileNavOpen(false)
                                                }
                                                className="flex min-h-11 items-center justify-between gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground/85 transition-[color,background-color] hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                <span>Staff Workspace</span>
                                                <ArrowRight
                                                    className="size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                            </Link>
                                        </div>
                                    ) : null}
                                </nav>
                            </SheetContent>
                        </Sheet>

                        <div className="flex min-w-0 items-center gap-2">
                            <span
                                translate="no"
                                className="text-sm font-semibold tracking-tight text-foreground"
                            >
                                ACMS
                            </span>
                            <span className="inline-flex shrink-0 items-center rounded-md border border-border bg-[var(--brand-surface-tint)] px-2 py-0.5 text-xs font-medium whitespace-nowrap text-[var(--brand-accent-foreground)]">
                                Member Portal
                            </span>
                        </div>

                        {navItems.length > 0 ? (
                            <nav
                                aria-label="Primary navigation"
                                className="hidden items-center gap-1 md:flex"
                            >
                                {navItems.map((item) => (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={
                                            item.active ? 'page' : undefined
                                        }
                                        className={`inline-flex min-h-9 items-center rounded-md px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-[color,background-color] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                            item.active
                                                ? 'bg-accent text-accent-foreground'
                                                : 'text-foreground/85 hover:bg-muted hover:text-foreground'
                                        }`}
                                    >
                                        {item.label}
                                    </Link>
                                ))}
                            </nav>
                        ) : null}
                    </div>

                    {account ? (
                        <div className="flex min-w-0 shrink-0 items-center gap-2 sm:gap-3">
                            {staffWorkspaceUrl ? (
                                <Link
                                    href={staffWorkspaceUrl}
                                    className="hidden min-h-9 items-center gap-1.5 rounded-md border border-border bg-background px-3 py-1.5 text-xs font-medium whitespace-nowrap text-foreground transition-[color,background-color] hover:bg-accent hover:text-accent-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring md:inline-flex"
                                >
                                    <span>Staff Workspace</span>
                                    <ArrowRight
                                        className="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                </Link>
                            ) : null}

                            <span
                                translate="no"
                                className="hidden max-w-[220px] truncate text-xs text-muted-foreground sm:inline sm:text-sm"
                            >
                                {account.email}
                            </span>

                            <Form {...logout.form()}>
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 md:min-h-8"
                                        disabled={processing}
                                    >
                                        {processing ? (
                                            <Loader2
                                                className="size-4 animate-spin"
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
                className={`mx-auto w-full ${widthClass} flex-1 space-y-6 px-4 py-6 sm:px-6 sm:py-8 print:max-w-none print:space-y-4 print:px-0 print:py-0`}
            >
                <div className="space-y-2 print:hidden">
                    {breadcrumbs && breadcrumbs.length > 0 ? (
                        <nav
                            aria-label="Breadcrumb"
                            className="flex flex-wrap items-center gap-1 text-xs text-muted-foreground"
                        >
                            {breadcrumbs.map((crumb, index) => (
                                <span
                                    key={`${crumb.label}-${index}`}
                                    className="inline-flex items-center gap-1"
                                >
                                    {index > 0 ? (
                                        <ChevronRight
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    {crumb.href ? (
                                        <Link
                                            href={crumb.href}
                                            className="rounded-sm hover:text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            {crumb.label}
                                        </Link>
                                    ) : (
                                        <span className="font-medium text-foreground">
                                            {crumb.label}
                                        </span>
                                    )}
                                </span>
                            ))}
                        </nav>
                    ) : null}

                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                            <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                                {title}
                            </h1>
                            {description ? (
                                <p className="text-sm text-muted-foreground">
                                    {description}
                                </p>
                            ) : null}
                        </div>
                        {actions ? (
                            <div className="flex shrink-0 flex-wrap items-center gap-2">
                                {actions}
                            </div>
                        ) : null}
                    </div>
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
