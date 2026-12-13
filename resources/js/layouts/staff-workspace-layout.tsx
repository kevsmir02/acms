import { Form, Link, usePage } from '@inertiajs/react';
import {
    Archive,
    ArrowLeftRight,
    Award,
    Box,
    ChartColumn,
    ChartNoAxesColumn,
    ChevronLeft,
    ChevronRight,
    CircleCheck,
    CreditCard,
    FileText,
    GitMerge,
    Layers,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
    SlidersVertical,
    SquareCheck,
    Tag,
    Undo2,
    User,
    Users,
    Vote,
} from 'lucide-react';
import { type ComponentType, type ReactNode, useEffect, useState } from 'react';
import { NetworkErrorBanner } from '@/components/network-error-banner';
import {
    PageHeader,
    type PageHeaderOverflowAction,
} from '@/components/page-header';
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
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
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
import { index as staffHistoricalCogsIndex } from '@/routes/staff/cogs/historical';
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
    badges?: ReactNode;
    authority?: ReactNode;
    actions?: ReactNode;
    mobilePrimaryAction?: ReactNode;
    mobileOverflowActions?: PageHeaderOverflowAction[];
    hidePageHeaderInPrint?: boolean;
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

function RailLink({
    href,
    label,
    active,
    icon: Icon,
    collapsed,
    onNavigate,
}: {
    href: string;
    label: string;
    active: boolean;
    icon: ComponentType<{ className?: string }>;
    collapsed: boolean;
    onNavigate?: () => void;
}) {
    const link = (
        <Link
            href={href}
            aria-current={active ? 'page' : undefined}
            aria-label={label}
            onClick={onNavigate}
            className={`flex min-h-11 items-center gap-2.5 rounded-md px-2.5 text-sm transition-[color,background-color] duration-[120ms] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white lg:h-9 lg:min-h-0 ${
                collapsed ? 'justify-center px-2' : ''
            } ${
                active
                    ? 'bg-sidebar-active font-semibold text-white'
                    : 'text-sidebar-foreground hover:bg-sidebar-hover hover:text-white'
            }`}
        >
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            <span className={collapsed ? 'sr-only' : 'truncate'}>{label}</span>
        </Link>
    );

    if (!collapsed) {
        return link;
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>{link}</TooltipTrigger>
            <TooltipContent side="right">{label}</TooltipContent>
        </Tooltip>
    );
}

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

    const memberLinks = [
        {
            label: 'My Profile',
            href: showProfile.url(),
            active: isProfileActive,
            icon: User,
        },
        {
            label: 'My Obligations',
            href: memberObligationsIndex.url(),
            active: isObligationsActive,
            icon: FileText,
        },
        {
            label: 'COGS Status',
            href: showMemberCogsStatus.url(),
            active: isCogsStatusActive,
            icon: SquareCheck,
        },
        {
            label: 'Elections',
            href: memberElectionsIndex.url(),
            active: isMemberElectionsActive,
            icon: Vote,
        },
    ];

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <div className="min-h-0 flex-1 overflow-y-auto px-2.5 pt-1.5 pb-4">
                <nav
                    aria-label="Primary navigation"
                    className="flex flex-col gap-0.5"
                >
                    {groups.map((group, groupIndex) => (
                        <div key={group.label} className="space-y-0.5">
                            {collapsed ? (
                                <>
                                    <p className="sr-only">{group.label}</p>
                                    {groupIndex > 0 ? (
                                        <div
                                            aria-hidden="true"
                                            className="my-2 h-px bg-sidebar-border"
                                        />
                                    ) : null}
                                </>
                            ) : (
                                <p className="px-[13px] pt-3.5 pb-1 text-[11px]/4 font-semibold tracking-[0.06em] text-sidebar-muted uppercase">
                                    {group.label}
                                </p>
                            )}
                            <ul className="flex flex-col gap-0.5">
                                {group.items.map((item) => (
                                    <li key={item.href}>
                                        <RailLink
                                            href={item.href}
                                            label={item.label}
                                            active={item.active}
                                            icon={item.icon}
                                            collapsed={collapsed}
                                            onNavigate={onNavigate}
                                        />
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </nav>
            </div>

            {hasMemberProfile ? (
                <div className="shrink-0 border-t border-sidebar-border bg-sidebar p-2.5">
                    <div
                        className={
                            collapsed
                                ? 'sr-only'
                                : 'flex items-center gap-1.5 px-2.5 pb-1.5 text-[11px]/4 font-semibold tracking-[0.06em] text-sidebar-muted uppercase'
                        }
                    >
                        <ArrowLeftRight
                            className="size-3 shrink-0"
                            aria-hidden="true"
                        />
                        <span>Member Portal</span>
                    </div>
                    <nav
                        aria-label="Member Portal switcher"
                        className="flex flex-col gap-0.5"
                    >
                        {memberLinks.map((item) => (
                            <RailLink
                                key={item.href}
                                href={item.href}
                                label={item.label}
                                active={item.active}
                                icon={item.icon}
                                collapsed={collapsed}
                                onNavigate={onNavigate}
                            />
                        ))}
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
    badges,
    authority,
    actions,
    mobilePrimaryAction,
    mobileOverflowActions,
    hidePageHeaderInPrint = false,
    breadcrumbs,
    width = 'standard',
}: StaffWorkspaceLayoutProps) {
    const page = usePage();
    const { auth, flash } = page.props;
    const account = auth.account;
    const currentPath = page.url.split('?')[0] ?? '';

    const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
    const [mobileNavOpen, setMobileNavOpen] = useState(false);
    const [dismissedFlash, setDismissedFlash] = useState<string | null>(null);
    const isDesktopOrPrint = useIsDesktopOrPrint(1024);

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
            icon: Plus,
        });
    }
    if (account?.canManageClassifications) {
        membershipItems.push({
            label: 'Classifications',
            href: staffClassificationsIndex.url(),
            active: currentPath.startsWith(staffClassificationsIndex.url()),
            icon: Tag,
        });
    }

    const financeItems: SidebarNavItem[] = [];
    if (account?.canVerifyPayments || account?.canCorrectPaidAllocations) {
        financeItems.push({
            label: 'Payment Verification',
            href: staffVerificationsIndex.url(),
            active: currentPath.startsWith(staffVerificationsIndex.url()),
            icon: CircleCheck,
        });
    }
    if (account?.canSubmitPaymentsOnBehalf) {
        financeItems.push({
            label: 'Payment Entry',
            href: staffPaymentSubmissionsIndex.url(),
            active: currentPath.startsWith(staffPaymentSubmissionsIndex.url()),
            icon: CreditCard,
        });
    }
    if (account?.canManageFinanceAssessments) {
        financeItems.push({
            label: 'Assessments & Balances',
            href: staffAssessmentsIndex.url(),
            active: currentPath.startsWith(staffAssessmentsIndex.url()),
            icon: ChartNoAxesColumn,
        });
    }
    if (account?.canViewFinancialReports) {
        financeItems.push({
            label: 'Financial Reports',
            href: staffVerifiedCollectionsReport.url(),
            active: currentPath.startsWith(staffFinancialReportsIndex.url()),
            icon: ChartColumn,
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
            icon: Plus,
        });
    }
    if (account?.canViewCogsEligibility) {
        certificatesItems.push({
            label: 'COGS Eligibility',
            href: staffCogsEligibilityIndex.url(),
            active: currentPath.startsWith(staffCogsEligibilityIndex.url()),
            icon: SquareCheck,
        });
    }
    if (account?.canViewPmaRemittanceFilings) {
        certificatesItems.push({
            label: 'PMA Filings',
            href: staffPmaFilingsIndex.url(),
            active: currentPath.startsWith(staffPmaFilingsIndex.url()),
            icon: FileText,
        });
    } else if (account?.canRecordPmaRemittanceFilings) {
        certificatesItems.push({
            label: 'Record PMA Filing',
            href: createStaffPmaFiling.url(),
            active: currentPath === createStaffPmaFiling.url(),
            icon: Plus,
        });
    }
    if (account?.canViewReturnedControlNumbers) {
        certificatesItems.push({
            label: 'Returned Controls',
            href: staffReturnedControlsIndex.url(),
            active: currentPath.startsWith(staffReturnedControlsIndex.url()),
            icon: Undo2,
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
            icon: Plus,
        });
        certificatesItems.push({
            label: 'Stage Control Batch',
            href: createStaffReturnedControlBatch.url(),
            active: currentPath === createStaffReturnedControlBatch.url(),
            icon: Plus,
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
            icon: Vote,
        });
    }
    if (account?.canViewElectionArchives) {
        electionsItems.push({
            label: 'Election Archives',
            href: electionArchivesUrl,
            active: currentPath.startsWith(electionArchivesUrl),
            icon: Box,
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
            icon: SlidersVertical,
        });
    }
    if (account?.canViewMigrationReconciliation) {
        administrationItems.push({
            label: 'Migration Reconciliation',
            href: staffMigrationReconciliationIndex.url(),
            active: currentPath.startsWith(
                staffMigrationReconciliationIndex.url(),
            ),
            icon: GitMerge,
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
    const showFlash = Boolean(flash.status && flash.status !== dismissedFlash);
    const detailBackCrumb =
        breadcrumbs && breadcrumbs.length >= 2
            ? [...breadcrumbs]
                  .slice(0, -1)
                  .reverse()
                  .find((crumb): crumb is { label: string; href: string } =>
                      Boolean(crumb.href),
                  )
            : undefined;
    const isMobileDetailBar =
        !isDesktopOrPrint && detailBackCrumb !== undefined;

    return (
        <TooltipProvider>
            <div className="flex min-h-dvh bg-background text-foreground print:block print:min-h-0 print:bg-white">
                <a
                    href="#main-content"
                    className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground print:hidden"
                >
                    Skip to main content
                </a>

                <aside
                    data-acms-shell-chrome="sidebar"
                    data-collapsed={sidebarCollapsed ? 'true' : 'false'}
                    className={`hidden shrink-0 flex-col bg-sidebar text-sidebar-foreground lg:sticky lg:top-0 lg:flex lg:h-dvh lg:overflow-hidden print:hidden ${
                        sidebarCollapsed ? 'w-16' : 'w-64'
                    }`}
                >
                    <div
                        className={`flex h-16 shrink-0 items-center border-b border-sidebar-border ${
                            sidebarCollapsed
                                ? 'justify-center px-2'
                                : 'justify-between gap-2.5 px-4'
                        }`}
                    >
                        {sidebarCollapsed ? null : (
                            <div className="flex min-w-0 items-center gap-2.5">
                                <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-white p-px">
                                    <img
                                        src="/images/brand/acms-seal.png"
                                        alt=""
                                        width={32}
                                        height={32}
                                        className="size-full rounded-full object-contain"
                                    />
                                </span>
                                <div className="min-w-0">
                                    <span
                                        translate="no"
                                        className="block text-sm/[18px] font-semibold text-white"
                                    >
                                        ACMS
                                    </span>
                                    <span className="block truncate text-xs text-sidebar-muted">
                                        Staff Workspace
                                    </span>
                                </div>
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
                            className="text-sidebar-foreground hover:bg-sidebar-hover hover:text-white focus-visible:outline-white"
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
                        className={`sticky top-0 z-30 flex h-14 items-center justify-between gap-2 px-2 lg:h-16 lg:gap-3 lg:border-b lg:border-border lg:bg-card lg:px-6 lg:text-foreground print:hidden ${
                            isMobileDetailBar
                                ? 'border-b border-border bg-card text-foreground'
                                : 'bg-sidebar text-white'
                        }`}
                    >
                        <div className="flex min-w-0 flex-1 items-center gap-2 lg:gap-3">
                            {isMobileDetailBar ? (
                                <>
                                    <Link
                                        href={detailBackCrumb.href}
                                        aria-label={`Back to ${detailBackCrumb.label}`}
                                        className="inline-flex size-11 shrink-0 items-center justify-center rounded-md text-foreground transition-[color,background-color] duration-[120ms] hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:hidden"
                                    >
                                        <ChevronLeft
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                    <div className="min-w-0 flex-1 lg:hidden">
                                        <span className="block truncate text-[11px]/[14px] text-muted-foreground">
                                            {detailBackCrumb.label}
                                        </span>
                                        <span
                                            translate={titleTranslate}
                                            className="block truncate text-[15px]/5 font-semibold text-foreground"
                                        >
                                            {title}
                                        </span>
                                    </div>
                                </>
                            ) : (
                                <>
                                    <Sheet
                                        open={mobileNavOpen}
                                        onOpenChange={setMobileNavOpen}
                                    >
                                        <SheetTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-11 text-white hover:bg-sidebar-hover hover:text-white focus-visible:outline-white lg:hidden"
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
                                            className="flex h-full flex-col overflow-hidden border-sidebar-border bg-sidebar p-0 text-sidebar-foreground"
                                            closeButtonClassName="text-sidebar-foreground hover:bg-sidebar-hover hover:text-white focus-visible:outline-white"
                                        >
                                            <SheetHeader className="flex h-16 shrink-0 flex-row items-center gap-2.5 border-b border-sidebar-border px-4 py-0 text-left">
                                                <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-white p-px">
                                                    <img
                                                        src="/images/brand/acms-seal.png"
                                                        alt=""
                                                        width={32}
                                                        height={32}
                                                        className="size-full rounded-full object-contain"
                                                    />
                                                </span>
                                                <div className="min-w-0">
                                                    <SheetTitle className="text-sm/[18px] font-semibold text-white">
                                                        <span translate="no">
                                                            ACMS
                                                        </span>
                                                    </SheetTitle>
                                                    <SheetDescription className="text-xs text-sidebar-muted">
                                                        Staff Workspace
                                                    </SheetDescription>
                                                </div>
                                            </SheetHeader>
                                            <SidebarNavContent
                                                groups={navGroups}
                                                hasMemberProfile={
                                                    hasMemberProfile
                                                }
                                                currentPath={currentPath}
                                                collapsed={false}
                                                onNavigate={() =>
                                                    setMobileNavOpen(false)
                                                }
                                            />
                                        </SheetContent>
                                    </Sheet>

                                    {!isDesktopOrPrint ? (
                                        <>
                                            <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-white p-px lg:hidden">
                                                <img
                                                    src="/images/brand/acms-seal.png"
                                                    alt=""
                                                    width={28}
                                                    height={28}
                                                    className="size-full rounded-full object-contain"
                                                />
                                            </span>

                                            <span
                                                translate={titleTranslate}
                                                className="truncate text-[15px] font-semibold text-white lg:hidden"
                                            >
                                                {title}
                                            </span>
                                        </>
                                    ) : breadcrumbs &&
                                      breadcrumbs.length > 0 ? (
                                        <nav
                                            aria-label="Breadcrumb"
                                            className="hidden min-w-0 flex-1 items-center gap-1.5 text-[13px] text-muted-foreground lg:flex"
                                        >
                                            {breadcrumbs.map((crumb, index) => (
                                                <span
                                                    key={`${crumb.label}-${index}`}
                                                    className="inline-flex min-w-0 items-center gap-1.5"
                                                >
                                                    {index > 0 ? (
                                                        <ChevronRight
                                                            className="size-3.5 shrink-0 text-muted-foreground"
                                                            aria-hidden="true"
                                                        />
                                                    ) : null}
                                                    {crumb.href ? (
                                                        <Link
                                                            href={crumb.href}
                                                            className="truncate rounded-sm hover:text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                        >
                                                            {crumb.label}
                                                        </Link>
                                                    ) : (
                                                        <span
                                                            aria-current="page"
                                                            className="truncate font-medium text-foreground"
                                                        >
                                                            {crumb.label}
                                                        </span>
                                                    )}
                                                </span>
                                            ))}
                                        </nav>
                                    ) : (
                                        <span
                                            translate={titleTranslate}
                                            className="hidden min-w-0 flex-1 truncate text-[13px] font-medium text-foreground lg:block"
                                        >
                                            {title}
                                        </span>
                                    )}
                                </>
                            )}
                        </div>

                        {account ? (
                            <div className="flex shrink-0 items-center gap-2 lg:gap-3">
                                <div className="flex items-center gap-2">
                                    <span
                                        aria-hidden="true"
                                        className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-green-100 text-xs font-semibold text-accent-foreground lg:size-7"
                                    >
                                        {getInitials(account.email)}
                                    </span>
                                    <span
                                        translate="no"
                                        className="hidden max-w-56 truncate text-[13px] text-ink-2 lg:inline"
                                    >
                                        {account.email}
                                    </span>
                                </div>
                                <Form {...logout.form()}>
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            variant="ghost"
                                            size="sm"
                                            loading={processing}
                                            className={
                                                isMobileDetailBar
                                                    ? 'border border-border-strong bg-card text-foreground shadow-e1 hover:bg-sunken hover:text-foreground focus-visible:outline-ring'
                                                    : 'text-sidebar-foreground hover:bg-sidebar-hover hover:text-white focus-visible:outline-white lg:border lg:border-border-strong lg:bg-card lg:text-foreground lg:shadow-e1 lg:hover:bg-sunken lg:hover:text-foreground lg:focus-visible:outline-ring'
                                            }
                                        >
                                            Sign out
                                        </Button>
                                    )}
                                </Form>
                            </div>
                        ) : null}
                    </header>

                    <main
                        id="main-content"
                        className={`mx-auto w-full ${widthClass} flex-1 space-y-5 px-4 pt-5 pb-10 sm:px-6 sm:pt-7 print:max-w-none print:space-y-4 print:px-0 print:py-0`}
                    >
                        {!isDesktopOrPrint &&
                        breadcrumbs &&
                        breadcrumbs.length > 0 ? (
                            <nav
                                aria-label="Breadcrumb"
                                className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground lg:hidden print:hidden"
                            >
                                {breadcrumbs.map((crumb, index) => (
                                    <span
                                        key={`${crumb.label}-${index}`}
                                        className="inline-flex max-w-full min-w-0 items-center gap-1.5"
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
                                            <span
                                                aria-current="page"
                                                className="min-w-0 font-medium [overflow-wrap:anywhere] text-foreground"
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
                            titleTranslate={titleTranslate}
                            description={description}
                            badges={badges}
                            authority={authority}
                            actions={actions}
                            mobilePrimaryAction={mobilePrimaryAction}
                            mobileOverflowActions={mobileOverflowActions}
                            hideInPrint={hidePageHeaderInPrint}
                            variant="staff"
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
                                <AlertDescription>
                                    {flash.status}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        {children}
                    </main>
                </div>
            </div>
        </TooltipProvider>
    );
}
