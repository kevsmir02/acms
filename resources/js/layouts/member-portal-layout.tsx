import { Form, Link, usePage } from '@inertiajs/react';
import { ArrowLeftRight, ChevronRight, Menu } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { NetworkErrorBanner } from '@/components/network-error-banner';
import { PageHeader } from '@/components/page-header';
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
    badges?: ReactNode;
    authority?: ReactNode;
    actions?: ReactNode;
    breadcrumbs?: MemberPortalBreadcrumb[];
    width?: MemberPortalWidth;
}

const WIDTH_CLASS_MAP: Record<MemberPortalWidth, string> = {
    focused: 'max-w-[var(--container-focused)]',
    standard: 'max-w-[var(--container-standard)]',
    wide: 'max-w-[var(--container-wide)]',
};

function getInitials(email: string): string {
    const localPart = email.split('@')[0] ?? '';
    const segments = localPart
        .split(/[._-]+/)
        .map((segment) => segment.trim())
        .filter(Boolean);

    if (segments.length >= 2) {
        return `${segments[0][0] ?? ''}${segments[1][0] ?? ''}`.toUpperCase();
    }

    return localPart.slice(0, 2).toUpperCase() || 'AC';
}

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
    badges,
    authority,
    actions,
    breadcrumbs,
    width = 'standard',
}: MemberPortalLayoutProps) {
    const page = usePage();
    const { auth, flash } = page.props;
    const account = auth.account;
    const currentPath = page.url.split('?')[0] ?? '';

    const [mobileNavOpen, setMobileNavOpen] = useState(false);
    const [dismissedFlash, setDismissedFlash] = useState<string | null>(null);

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
    const showFlash = Boolean(flash.status && flash.status !== dismissedFlash);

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
        <div className="flex min-h-dvh flex-col bg-background text-foreground print:block print:min-h-0 print:bg-white">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground print:hidden"
            >
                Skip to main content
            </a>

            <header
                data-acms-shell-chrome="header"
                className="sticky top-0 z-30 border-b border-border bg-card print:hidden"
            >
                <div className="mx-auto flex h-[60px] w-full max-w-[71rem] items-center justify-between gap-3 px-4 sm:px-6 md:h-16 md:gap-5">
                    <div className="flex min-w-0 items-center gap-3 md:gap-5">
                        <Link
                            href={hasMemberProfile ? showProfile.url() : '/'}
                            className="flex min-w-0 items-center gap-2.5 rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <img
                                src="/images/brand/acms-seal.png"
                                alt=""
                                width={36}
                                height={36}
                                className="size-8 shrink-0 rounded-full object-contain md:size-9"
                            />
                            <span
                                translate="no"
                                className="hidden font-serif text-[17px] font-semibold whitespace-nowrap text-foreground lg:inline"
                            >
                                Angeles City Medical Society
                            </span>
                            <span
                                translate="no"
                                className="hidden font-serif text-[17px] font-semibold text-foreground md:inline lg:hidden"
                            >
                                ACMS
                            </span>
                            <span className="truncate text-[15px] font-semibold text-foreground md:hidden">
                                {title}
                            </span>
                        </Link>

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
                                        className={`inline-flex h-[38px] items-center rounded-md px-3 text-[15px] whitespace-nowrap transition-[color,background-color] duration-[120ms] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                            item.active
                                                ? 'bg-accent font-semibold text-accent-foreground'
                                                : 'font-medium text-ink-2 hover:bg-muted hover:text-foreground'
                                        }`}
                                    >
                                        {item.label}
                                    </Link>
                                ))}
                            </nav>
                        ) : null}
                    </div>

                    <div className="flex shrink-0 items-center gap-2 sm:gap-2.5">
                        {account ? (
                            <>
                                {staffWorkspaceUrl ? (
                                    <Link
                                        href={staffWorkspaceUrl}
                                        className="hidden h-9 items-center gap-1.5 rounded-md border border-border-strong bg-card px-3 text-[13px] font-medium whitespace-nowrap text-ink-2 shadow-e1 transition-[color,background-color] duration-[120ms] hover:bg-sunken hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring md:inline-flex"
                                    >
                                        <ArrowLeftRight
                                            className="size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>Staff Workspace</span>
                                    </Link>
                                ) : null}

                                <span
                                    aria-hidden="true"
                                    className="hidden size-8 shrink-0 items-center justify-center rounded-full bg-brand-green-100 text-[13px] font-semibold text-accent-foreground sm:inline-flex"
                                >
                                    {getInitials(account.email)}
                                </span>

                                <Form {...logout.form()}>
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            size="sm"
                                            loading={processing}
                                            className="min-h-11 md:min-h-8"
                                        >
                                            Sign out
                                        </Button>
                                    )}
                                </Form>
                            </>
                        ) : null}

                        <Sheet
                            open={mobileNavOpen}
                            onOpenChange={setMobileNavOpen}
                        >
                            <SheetTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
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
                                side="right"
                                className="flex h-full flex-col overflow-hidden p-0"
                            >
                                <SheetHeader className="shrink-0 border-b border-border px-4 py-3.5 text-left">
                                    <SheetTitle className="flex items-center gap-2.5 text-[15px] font-semibold">
                                        <img
                                            src="/images/brand/acms-seal.png"
                                            alt=""
                                            width={28}
                                            height={28}
                                            className="size-7 rounded-full object-contain"
                                        />
                                        <span
                                            translate="no"
                                            className="font-serif"
                                        >
                                            ACMS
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
                                            className={`flex min-h-12 items-center rounded-md px-3 text-[15px] transition-[color,background-color] duration-[120ms] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                                item.active
                                                    ? 'bg-accent font-semibold text-accent-foreground'
                                                    : 'font-medium text-ink-2 hover:bg-muted hover:text-foreground'
                                            }`}
                                        >
                                            {item.label}
                                        </Link>
                                    ))}

                                    {staffWorkspaceUrl ? (
                                        <div className="mt-4 border-t border-border pt-4">
                                            <p className="px-3 pb-1 text-[11px]/4 font-semibold tracking-[0.06em] text-muted-foreground uppercase">
                                                Staff Access
                                            </p>
                                            <Link
                                                href={staffWorkspaceUrl}
                                                onClick={() =>
                                                    setMobileNavOpen(false)
                                                }
                                                className="flex min-h-12 items-center justify-between gap-2 rounded-md px-3 text-[15px] font-medium text-ink-2 transition-[color,background-color] duration-[120ms] hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                <span>Staff Workspace</span>
                                                <ArrowLeftRight
                                                    className="size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                            </Link>
                                        </div>
                                    ) : null}
                                </nav>
                            </SheetContent>
                        </Sheet>
                    </div>
                </div>
            </header>

            <main
                id="main-content"
                className={`mx-auto w-full ${widthClass} flex-1 space-y-6 px-4 pt-5 pb-14 text-base/6 sm:px-6 md:pt-10 print:max-w-none print:space-y-4 print:px-0 print:py-0`}
            >
                {breadcrumbs && breadcrumbs.length > 0 ? (
                    <nav
                        aria-label="Breadcrumb"
                        className="flex flex-wrap items-center gap-1.5 text-[13px] text-muted-foreground print:hidden"
                    >
                        {breadcrumbs.map((crumb, index) => (
                            <span
                                key={`${crumb.label}-${index}`}
                                className="inline-flex items-center gap-1.5"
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
                                    <span
                                        aria-current="page"
                                        className="font-medium text-foreground"
                                    >
                                        {crumb.label}
                                    </span>
                                )}
                            </span>
                        ))}
                    </nav>
                ) : null}

                <PageHeader
                    title={title}
                    description={description}
                    badges={badges}
                    authority={authority}
                    actions={actions}
                    variant="member"
                />

                <NetworkErrorBanner />

                {showFlash && flash.status ? (
                    <Alert
                        variant="success"
                        showIcon
                        onDismiss={() =>
                            setDismissedFlash(flash.status ?? null)
                        }
                        className="print:hidden"
                    >
                        <AlertDescription className="text-[15px]/6">
                            {flash.status}
                        </AlertDescription>
                    </Alert>
                ) : null}

                {children}
            </main>
        </div>
    );
}
