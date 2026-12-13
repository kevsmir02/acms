import { Form, Link, usePage } from '@inertiajs/react';
import {
    Archive,
    Award,
    CheckCircle2,
    ChevronRight,
    ClipboardCheck,
    Database,
    FileBarChart2,
    FileCheck2,
    FilePlus2,
    FileText,
    Hash,
    Layers,
    Loader2,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Receipt,
    Settings2,
    ShieldCheck,
    Tags,
    User,
    UserPlus,
    Users,
    Vote,
    Wallet,
} from 'lucide-react';
import { type ComponentType, type ReactNode, useEffect, useState } from 'react';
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
import { index as staffHistoricalCogsIndex } from '@/routes/staff/cogs/historical';
import { index as staffCogsEligibilityIndex } from '@/routes/staff/cogs/eligibility';
import { index as staffElectionsIndex } from '@/routes/staff/elections';
import { index as staffElectionArchivesIndex } from '@/routes/staff/elections/archives';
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
import {
    create as createStaffReturnedControlBatch,
    index as staffReturnedControlBatchesIndex,
} from '@/routes/staff/pma/returned-control-batches';
import {
    create as createStaffReturnedControl,
    index as staffReturnedControlsIndex,
} from '@/routes/staff/pma/returned-controls';

export type StaffWorkspaceWidth = 'focused' | 'standard' | 'wide';

export interface StaffWorkspaceBreadcrumb {
    label: string;
    href?: string;
}

export interface StaffWorkspaceLayoutProps {
    children: ReactNode;
    title: string;
    titleTranslate?: 'yes' | 'no';
    description?: string;
    actions?: ReactNode;
    breadcrumbs?: StaffWorkspaceBreadcrumb[];
    width?: StaffWorkspaceWidth;
}

interface SidebarNavItem {
    label: string;
    href: string;
    active: boolean;
    icon: ComponentType<{ className?: string }>;
}

interface SidebarNavGroup {
    label: string;
    items: SidebarNavItem[];
}

const SIDEBAR_STORAGE_KEY = 'acms.staffSidebarCollapsed';

const WIDTH_CLASS_MAP: Record<StaffWorkspaceWidth, string> = {
    focused: 'max-w-[var(--container-focused)]',
    standard: 'max-w-[var(--container-standard)]',
    wide: 'max-w-[var(--container-wide)]',
};

function SidebarNavContent({
    groups,
    hasMemberProfile,
    currentPath,
    collapsed,
    onNavigate,
}: {
    groups: SidebarNavGroup[];
    hasMemberProfile: boolean;
    currentPath: string;
    collapsed: boolean;
    onNavigate?: () => void;
}) {
    const isProfileActive = currentPath === showProfile.url();
    const isObligationsActive = currentPath.startsWith(
        memberObligationsIndex.url(),
    );
    const isCogsStatusActive = currentPath.startsWith(
        showMemberCogsStatus.url(),
    );
    const isMemberElectionsActive = currentPath.startsWith(
        memberElectionsIndex.url(),
    );

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <div className="min-h-0 flex-1 overflow-y-auto px-2.5 py-4">
                <nav
                    aria-label="Primary navigation"
                    className="flex flex-col gap-5"
                >
                    {groups.map((group) => (
                        <div key={group.label} className="space-y-1">
                            <p
                                className={
                                    collapsed
                                        ? 'sr-only'
                                        : 'px-2.5 pb-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase'
                                }
                            >
                                {group.label}
                            </p>
                            <ul className="space-y-0.5">
                                {group.items.map((item) => {
                                    const Icon = item.icon;

                                    return (
                                        <li key={item.href}>
                                            <Link
                                                href={item.href}
                                                aria-current={
                                                    item.active
                                                        ? 'page'
                                                        : undefined
                                                }
                                                aria-label={item.label}
                                                title={
                                                    collapsed
                                                        ? item.label
                                                        : undefined
                                                }
                                                onClick={onNavigate}
                                                className={`flex min-h-11 items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-[color,background-color] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9 ${
                                                    collapsed
                                                        ? 'justify-center px-2'
                                                        : ''
                                                } ${
                                                    item.active
                                                        ? 'bg-accent text-accent-foreground'
                                                        : 'text-foreground/85 hover:bg-muted hover:text-foreground'
                                                }`}
                                            >
                                                <Icon
                                                    className="size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    className={
                                                        collapsed
                                                            ? 'sr-only'
                                                            : 'truncate'
                                                    }
                                                >
                                                    {item.label}
                                                </span>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    ))}
                </nav>
            </div>

            {hasMemberProfile ? (
                <div className="shrink-0 border-t border-[var(--sidebar-border)] bg-[var(--sidebar)] px-2.5 py-3">
                    <p
                        className={
                            collapsed
                                ? 'sr-only'
                                : 'px-2.5 pb-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase'
                        }
                    >
                        Member Portal
                    </p>
                    <nav
                        aria-label="Member Portal switcher"
                        className="space-y-0.5"
                    >
                        <Link
                            href={showProfile.url()}
                            aria-current={isProfileActive ? 'page' : undefined}
                            aria-label="My Profile"
                            title={collapsed ? 'My Profile' : undefined}
                            onClick={onNavigate}
                            className={`flex min-h-11 items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-[color,background-color] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9 ${
                                collapsed ? 'justify-center px-2' : ''
                            } ${
                                isProfileActive
                                    ? 'bg-accent text-accent-foreground'
                                    : 'text-foreground/85 hover:bg-muted hover:text-foreground'
                            }`}
                        >
                            <User
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span
                                className={collapsed ? 'sr-only' : 'truncate'}
                            >
                                My Profile
                            </span>
                        </Link>
                        <Link
                            href={memberObligationsIndex.url()}
                            aria-current={
                                isObligationsActive ? 'page' : undefined
                            }
                            aria-label="My Obligations"
                            title={collapsed ? 'My Obligations' : undefined}
                            onClick={onNavigate}
                            className={`flex min-h-11 items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-[color,background-color] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9 ${
                                collapsed ? 'justify-center px-2' : ''
                            } ${
                                isObligationsActive
                                    ? 'bg-accent text-accent-foreground'
                                    : 'text-foreground/85 hover:bg-muted hover:text-foreground'
                            }`}
                        >
                            <FileText
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span
                                className={collapsed ? 'sr-only' : 'truncate'}
                            >
                                My Obligations
                            </span>
                        </Link>
                        <Link
                            href={showMemberCogsStatus.url()}
                            aria-current={
                                isCogsStatusActive ? 'page' : undefined
                            }
                            aria-label="COGS Status"
                            title={collapsed ? 'COGS Status' : undefined}
                            onClick={onNavigate}
                            className={`flex min-h-11 items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-[color,background-color] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9 ${
                                collapsed ? 'justify-center px-2' : ''
                            } ${
                                isCogsStatusActive
                                    ? 'bg-accent text-accent-foreground'
                                    : 'text-foreground/85 hover:bg-muted hover:text-foreground'
                            }`}
                        >
                            <ShieldCheck
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span
                                className={collapsed ? 'sr-only' : 'truncate'}
                            >
                                COGS Status
                            </span>
                        </Link>
                        <Link
                            href={memberElectionsIndex.url()}
                            aria-current={
                                isMemberElectionsActive ? 'page' : undefined
                            }
                            aria-label="Elections"
                            title={collapsed ? 'Elections' : undefined}
                            onClick={onNavigate}
                            className={`flex min-h-11 items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-[color,background-color] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9 ${
                                collapsed ? 'justify-center px-2' : ''
                            } ${
                                isMemberElectionsActive
                                    ? 'bg-accent text-accent-foreground'
                                    : 'text-foreground/85 hover:bg-muted hover:text-foreground'
                            }`}
                        >
                            <Vote
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span
                                className={collapsed ? 'sr-only' : 'truncate'}
                            >
                                Elections
                            </span>
                        </Link>
                    </nav>
                </div>
            ) : null}
        </div>
    );
}

export default function StaffWorkspaceLayout({
    children,
    title,
    titleTranslate,
    description,
    actions,
    breadcrumbs,
    width = 'standard',
}: StaffWorkspaceLayoutProps) {
    const page = usePage();
    const { auth, flash } = page.props;
    const account = auth.account;
    const currentPath = page.url.split('?')[0] ?? '';

    const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
    const [mobileNavOpen, setMobileNavOpen] = useState(false);

    useEffect(() => {
        try {
            const stored = window.localStorage.getItem(SIDEBAR_STORAGE_KEY);
            if (stored === 'true') {
                setSidebarCollapsed(true);
            }
        } catch {
            setSidebarCollapsed(false);
        }
    }, []);

    function handleToggleSidebar() {
        setSidebarCollapsed((previous) => {
            const next = !previous;
            try {
                window.localStorage.setItem(
                    SIDEBAR_STORAGE_KEY,
                    next ? 'true' : 'false',
                );
            } catch {
                return next;
            }
            return next;
        });
    }

    const membershipItems: SidebarNavItem[] = [];
    if (account?.canBrowseRoster) {
        membershipItems.push({
            label: 'Members',
            href: staffRosterIndex.url(),
            active: currentPath.startsWith(staffRosterIndex.url()),
            icon: Users,
        });
    } else if (account?.canManageMembers) {
        membershipItems.push({
            label: 'Enroll Member',
            href: createStaffMember.url(),
            active: currentPath === createStaffMember.url(),
            icon: UserPlus,
        });
    }
    if (account?.canManageClassifications) {
        membershipItems.push({
            label: 'Classifications',
            href: staffClassificationsIndex.url(),
            active: currentPath.startsWith(staffClassificationsIndex.url()),
            icon: Tags,
        });
    }

    const financeItems: SidebarNavItem[] = [];
    if (account?.canVerifyPayments || account?.canCorrectPaidAllocations) {
        financeItems.push({
            label: 'Payment Verification',
            href: staffVerificationsIndex.url(),
            active: currentPath.startsWith(staffVerificationsIndex.url()),
            icon: CheckCircle2,
        });
    }
    if (account?.canSubmitPaymentsOnBehalf) {
        financeItems.push({
            label: 'Payment Entry',
            href: staffPaymentSubmissionsIndex.url(),
            active: currentPath.startsWith(staffPaymentSubmissionsIndex.url()),
            icon: Receipt,
        });
    }
    if (account?.canManageFinanceAssessments) {
        financeItems.push({
            label: 'Assessments & Balances',
            href: staffAssessmentsIndex.url(),
            active: currentPath.startsWith(staffAssessmentsIndex.url()),
            icon: Wallet,
        });
    }
    if (account?.canViewFinancialReports) {
        financeItems.push({
            label: 'Financial Reports',
            href: staffVerifiedCollectionsReport.url(),
            active: currentPath.startsWith(staffFinancialReportsIndex.url()),
            icon: FileBarChart2,
        });
    }

    const certificatesItems: SidebarNavItem[] = [];
    if (account?.canViewCogsCertificates) {
        certificatesItems.push({
            label: 'COGS Certificates',
            href: staffCogsCertificatesIndex.url(),
            active: currentPath.startsWith(staffCogsCertificatesIndex.url()),
            icon: Award,
        });
        certificatesItems.push({
            label: 'Historical COGS',
            href: staffHistoricalCogsIndex.url(),
            active: currentPath.startsWith(staffHistoricalCogsIndex.url()),
            icon: Archive,
        });
    } else if (account?.canIssueCogsCertificates) {
        certificatesItems.push({
            label: 'Issue COGS',
            href: createStaffCogsCertificate.url(),
            active: currentPath === createStaffCogsCertificate.url(),
            icon: Award,
        });
    }
    if (account?.canViewCogsEligibility) {
        certificatesItems.push({
            label: 'COGS Eligibility',
            href: staffCogsEligibilityIndex.url(),
            active: currentPath.startsWith(staffCogsEligibilityIndex.url()),
            icon: ShieldCheck,
        });
    }
    if (account?.canViewPmaRemittanceFilings) {
        certificatesItems.push({
            label: 'PMA Filings',
            href: staffPmaFilingsIndex.url(),
            active: currentPath.startsWith(staffPmaFilingsIndex.url()),
            icon: FileCheck2,
        });
    } else if (account?.canRecordPmaRemittanceFilings) {
        certificatesItems.push({
            label: 'Record PMA Filing',
            href: createStaffPmaFiling.url(),
            active: currentPath === createStaffPmaFiling.url(),
            icon: FilePlus2,
        });
    }
    if (account?.canViewReturnedControlNumbers) {
        certificatesItems.push({
            label: 'Returned Controls',
            href: staffReturnedControlsIndex.url(),
            active: currentPath.startsWith(staffReturnedControlsIndex.url()),
            icon: ClipboardCheck,
        });
        certificatesItems.push({
            label: 'Control Batches',
            href: staffReturnedControlBatchesIndex.url(),
            active: currentPath.startsWith(
                staffReturnedControlBatchesIndex.url(),
            ),
            icon: Layers,
        });
    } else if (account?.canRecordReturnedControlNumbers) {
        certificatesItems.push({
            label: 'Record Returned Control',
            href: createStaffReturnedControl.url(),
            active: currentPath === createStaffReturnedControl.url(),
            icon: Hash,
        });
        certificatesItems.push({
            label: 'Stage Control Batch',
            href: createStaffReturnedControlBatch.url(),
            active: currentPath === createStaffReturnedControlBatch.url(),
            icon: Layers,
        });
    }

    const electionsItems: SidebarNavItem[] = [];
    const electionArchivesUrl = staffElectionArchivesIndex.url();
    if (
        account?.canViewElections ||
        account?.canManageElectionSetup ||
        account?.canManageElectionVoterRoll ||
        account?.canViewElectionParticipation ||
        account?.canViewElectionCounts ||
        account?.canViewElectionInterimCounts ||
        account?.canCertifyElectionResults
    ) {
        electionsItems.push({
            label: 'Elections',
            href: staffElectionsIndex.url(),
            active:
                currentPath.startsWith(staffElectionsIndex.url()) &&
                !currentPath.startsWith(electionArchivesUrl),
            icon: ClipboardCheck,
        });
    }
    if (account?.canViewElectionArchives) {
        electionsItems.push({
            label: 'Election Archives',
            href: electionArchivesUrl,
            active: currentPath.startsWith(electionArchivesUrl),
            icon: Archive,
        });
    }

    const administrationItems: SidebarNavItem[] = [];
    if (account?.canManageFinanceSchedules) {
        administrationItems.push({
            label: 'Finance Setup',
            href: staffFeeSchedulesIndex.url(),
            active:
                currentPath.startsWith(staffFeeSchedulesIndex.url()) ||
                currentPath.startsWith(staffFiscalYearsIndex.url()) ||
                currentPath.startsWith(staffBalanceDefinitionsIndex.url()),
            icon: Settings2,
        });
    }
    if (account?.canViewMigrationReconciliation) {
        administrationItems.push({
            label: 'Migration Reconciliation',
            href: staffMigrationReconciliationIndex.url(),
            active: currentPath.startsWith(
                staffMigrationReconciliationIndex.url(),
            ),
            icon: Database,
        });
    }

    const navGroups: SidebarNavGroup[] = [
        { label: 'Membership', items: membershipItems },
        { label: 'Finance', items: financeItems },
        { label: 'Certificates', items: certificatesItems },
        { label: 'Elections', items: electionsItems },
        { label: 'Administration', items: administrationItems },
    ].filter((group) => group.items.length > 0);

    const hasMemberProfile = account?.hasMemberProfile ?? false;
    const widthClass = WIDTH_CLASS_MAP[width];

    return (
        <div className="flex min-h-svh bg-background text-foreground print:block print:min-h-0 print:bg-white">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground print:hidden"
            >
                Skip to main content
            </a>

            <aside
                data-acms-shell-chrome="sidebar"
                data-collapsed={sidebarCollapsed ? 'true' : 'false'}
                className={`hidden shrink-0 flex-col border-r border-[var(--sidebar-border)] bg-[var(--sidebar)] text-[var(--sidebar-foreground)] lg:sticky lg:top-0 lg:flex lg:h-svh lg:overflow-hidden print:hidden ${
                    sidebarCollapsed ? 'w-16' : 'w-64'
                }`}
            >
                <div
                    className={`flex h-14 shrink-0 items-center border-b border-[var(--sidebar-border)] px-3 ${
                        sidebarCollapsed ? 'justify-center' : 'justify-between'
                    }`}
                >
                    {sidebarCollapsed ? null : (
                        <div className="min-w-0">
                            <span
                                translate="no"
                                className="block text-sm font-semibold tracking-tight text-foreground"
                            >
                                ACMS
                            </span>
                            <span className="block truncate text-xs text-muted-foreground">
                                Staff Workspace
                            </span>
                        </div>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={handleToggleSidebar}
                        aria-expanded={!sidebarCollapsed}
                        aria-label={
                            sidebarCollapsed
                                ? 'Expand navigation sidebar'
                                : 'Collapse navigation sidebar'
                        }
                        title={
                            sidebarCollapsed
                                ? 'Expand navigation sidebar'
                                : 'Collapse navigation sidebar'
                        }
                    >
                        {sidebarCollapsed ? (
                            <PanelLeftOpen
                                className="size-4"
                                aria-hidden="true"
                            />
                        ) : (
                            <PanelLeftClose
                                className="size-4"
                                aria-hidden="true"
                            />
                        )}
                    </Button>
                </div>

                <SidebarNavContent
                    groups={navGroups}
                    hasMemberProfile={hasMemberProfile}
                    currentPath={currentPath}
                    collapsed={sidebarCollapsed}
                />
            </aside>

            <div className="flex min-w-0 flex-1 flex-col print:block">
                <header
                    data-acms-shell-chrome="topbar"
                    className="sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b bg-card/95 px-4 backdrop-blur supports-[backdrop-filter]:bg-card/85 sm:px-6 print:hidden"
                >
                    <div className="flex min-w-0 items-center gap-2.5">
                        <Sheet
                            open={mobileNavOpen}
                            onOpenChange={setMobileNavOpen}
                        >
                            <SheetTrigger asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    className="lg:hidden"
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
                                    <SheetTitle className="text-base">
                                        <span translate="no">ACMS</span> Staff
                                        Workspace
                                    </SheetTitle>
                                    <SheetDescription className="sr-only">
                                        Staff workspace navigation menu
                                    </SheetDescription>
                                </SheetHeader>
                                <SidebarNavContent
                                    groups={navGroups}
                                    hasMemberProfile={hasMemberProfile}
                                    currentPath={currentPath}
                                    collapsed={false}
                                    onNavigate={() => setMobileNavOpen(false)}
                                />
                            </SheetContent>
                        </Sheet>

                        <span
                            translate="no"
                            className="text-sm font-semibold tracking-tight text-foreground lg:hidden"
                        >
                            ACMS
                        </span>
                        <span className="hidden text-xs font-medium tracking-wide text-muted-foreground uppercase lg:inline">
                            Staff Workspace
                        </span>
                    </div>

                    {account ? (
                        <div className="flex min-w-0 items-center gap-3">
                            <span
                                translate="no"
                                className="hidden max-w-[240px] truncate text-xs text-muted-foreground sm:inline sm:text-sm"
                            >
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
                </header>

                <main
                    id="main-content"
                    className={`mx-auto w-full ${widthClass} flex-1 space-y-6 px-4 py-6 sm:px-6 print:max-w-none print:space-y-4 print:px-0 print:py-0`}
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
                                        className="inline-flex max-w-full min-w-0 items-center gap-1"
                                    >
                                        {index > 0 ? (
                                            <ChevronRight
                                                className="size-3.5 shrink-0"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        {crumb.href ? (
                                            <Link
                                                href={crumb.href}
                                                className="min-w-0 rounded-sm [overflow-wrap:anywhere] hover:text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {crumb.label}
                                            </Link>
                                        ) : (
                                            <span className="min-w-0 font-medium [overflow-wrap:anywhere] text-foreground">
                                                {crumb.label}
                                            </span>
                                        )}
                                    </span>
                                ))}
                            </nav>
                        ) : null}

                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="max-w-full min-w-0 space-y-1">
                                <h1
                                    translate={titleTranslate}
                                    className="text-2xl font-semibold tracking-tight [overflow-wrap:anywhere] break-words text-foreground"
                                >
                                    {title}
                                </h1>
                                {description ? (
                                    <p className="text-sm text-muted-foreground">
                                        {description}
                                    </p>
                                ) : null}
                            </div>
                            {actions ? (
                                <div className="flex max-w-full min-w-0 flex-wrap items-center gap-2">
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
        </div>
    );
}
