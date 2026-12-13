import { Head, Link, router } from '@inertiajs/react';
import { UserCheck, Users } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    FilterToolbar,
    SearchFilterInput,
    filterControlClass,
} from '@/components/filter-toolbar';
import { MetricStrip } from '@/components/metric-strip';
import MigrationReconciliationNav from '@/components/migration-reconciliation-nav';
import { StatusBadge, type StatusRole } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    index as identitiesIndex,
    show as identityShow,
} from '@/routes/staff/migration/reconciliation/identities';
import { show as memberShow } from '@/routes/staff/members';
import type {
    MemberIdentityCandidateRow,
    MemberIdentityDualRoleAccount,
    MemberIdentityGate05Notice,
    MemberIdentityOperationalOverlap,
    MemberIdentitySummaryCounts,
} from '@/types/migration';

interface FilterOption {
    value: string;
    label: string;
}

interface MemberIdentityResolutionIndexPageProps {
    candidates: MemberIdentityCandidateRow[];
    summary: MemberIdentitySummaryCounts;
    dualRoleAccounts: MemberIdentityDualRoleAccount[];
    operationalCompetingIdentifiers: MemberIdentityOperationalOverlap[];
    filters: {
        search: string;
        classification: string;
        status: string;
        dataset: string;
    };
    filterOptions: {
        classifications: FilterOption[];
        statuses: FilterOption[];
        datasets: string[];
    };
    gate05Notice: MemberIdentityGate05Notice;
    canRecordDecisions: boolean;
    canApplyMappings: boolean;
    canBrowseRoster: boolean;
}

function resolutionStatusRole(status: string): StatusRole {
    switch (status) {
        case 'mapping_applied':
        case 'confirmed_dual_role':
            return 'success';
        case 'kept_separate':
        case 'mapping_authorized':
            return 'information';
        case 'pending_decision_review':
        case 'held_for_review':
            return 'warning';
        case 'merge_held_gate_05':
            return 'danger';
        default:
            return 'neutral';
    }
}

function classificationRole(classification: string): StatusRole {
    switch (classification) {
        case 'dual_role':
            return 'success';
        case 'placeholder':
            return 'neutral';
        case 'competing_identifier':
            return 'warning';
        default:
            return 'information';
    }
}

export default function StaffMemberIdentityResolutionIndexPage({
    candidates,
    summary,
    dualRoleAccounts,
    operationalCompetingIdentifiers,
    filters,
    filterOptions,
    gate05Notice,
    canRecordDecisions,
    canApplyMappings,
    canBrowseRoster,
}: MemberIdentityResolutionIndexPageProps) {
    const [search, setSearch] = useState(filters.search);
    const [classification, setClassification] = useState(
        filters.classification,
    );
    const [status, setStatus] = useState(filters.status);
    const [dataset, setDataset] = useState(filters.dataset);

    const handleFilterSubmit = (event: FormEvent) => {
        event.preventDefault();

        const query: Record<string, string> = {};

        if (search.trim() !== '') {
            query.search = search.trim();
        }

        if (classification !== 'all') {
            query.classification = classification;
        }

        if (status !== 'all') {
            query.status = status;
        }

        if (dataset !== 'all') {
            query.dataset = dataset;
        }

        router.get(identitiesIndex.url({ query }), {}, { preserveState: true });
    };

    useEffect(() => {
        setSearch(filters.search);
        setClassification(filters.classification);
        setStatus(filters.status);
        setDataset(filters.dataset);
    }, [
        filters.search,
        filters.classification,
        filters.status,
        filters.dataset,
    ]);

    const activeFilterLabels: string[] = [];

    if (filters.search !== '') {
        activeFilterLabels.push(`Search: “${filters.search}”`);
    }

    if (filters.classification !== 'all') {
        const matched = filterOptions.classifications.find(
            (option) => option.value === filters.classification,
        );
        activeFilterLabels.push(
            `Classification: ${matched?.label ?? filters.classification}`,
        );
    }

    if (filters.status !== 'all') {
        const matched = filterOptions.statuses.find(
            (option) => option.value === filters.status,
        );
        activeFilterLabels.push(`Status: ${matched?.label ?? filters.status}`);
    }

    if (filters.dataset !== 'all') {
        activeFilterLabels.push(`Dataset: ${filters.dataset}`);
    }

    const activeFilterCount = activeFilterLabels.length;

    return (
        <StaffWorkspaceLayout
            title="Competing Member Identities"
            description="Distinguish placeholders, dual roles, and genuinely competing identifiers with attributable decisions and GATE-05 merge holds."
            width="wide"
        >
            <Head title="Competing Member Identities" />

            <MigrationReconciliationNav />

            <Alert
                variant="authority"
                showIcon
                data-testid="gate-05-merge-hold-banner"
            >
                <AlertTitle>{gate05Notice.title}</AlertTitle>
                <AlertDescription className="space-y-2">
                    <p>{gate05Notice.description}</p>
                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-auto max-w-full py-1.5 text-left whitespace-normal"
                            disabled
                            aria-disabled="true"
                        >
                            Merge existing Member accounts (Held until GATE-05)
                        </Button>
                        {!canRecordDecisions ? (
                            <span className="text-xs text-muted-foreground">
                                Read-only reconciliation access: decision and
                                consolidation controls are hidden.
                            </span>
                        ) : !canApplyMappings ? (
                            <span className="text-xs text-muted-foreground">
                                Decision recording enabled. Applying operational
                                Member-link mappings additionally requires
                                Member Management authority.
                            </span>
                        ) : null}
                    </div>
                </AlertDescription>
            </Alert>

            <section aria-label="Identity resolution summary">
                <MetricStrip
                    items={[
                        {
                            label: 'Total candidates',
                            value: summary.total,
                            subline: `Held for review: ${summary.heldForReview} · Pending review: ${summary.pendingDecisionReview}`,
                        },
                        {
                            label: 'Placeholders & Dual Roles',
                            value:
                                summary.confirmedPlaceholder +
                                summary.confirmedDualRole,
                            subline: `Placeholders: ${summary.confirmedPlaceholder} · Confirmed dual roles: ${summary.confirmedDualRole}`,
                        },
                        {
                            label: 'Separate & Authorized Mappings',
                            value:
                                summary.keptSeparate +
                                summary.mappingAuthorized +
                                summary.mappingApplied,
                            subline: `Separate: ${summary.keptSeparate} · Authorized: ${summary.mappingAuthorized} · Applied: ${summary.mappingApplied}`,
                        },
                        {
                            label: 'GATE-05 Merge Holds',
                            value: summary.mergeHeldGate05,
                            subline: `Operational dual-role accounts: ${dualRoleAccounts.length}`,
                            tone:
                                summary.mergeHeldGate05 > 0
                                    ? 'danger'
                                    : 'default',
                        },
                    ]}
                />
            </section>

            <Card
                data-testid="identity-candidates-section"
                className="overflow-hidden"
            >
                <CardHeader className="border-b border-border">
                    <CardTitle as="h2" className="text-base">
                        Staged &amp; Ambiguous Member Identity Candidates
                    </CardTitle>
                    <CardDescription>
                        Every ambiguous candidate remains held until a
                        reconciler records an explicit, attributable decision
                        with retained source references.
                    </CardDescription>
                </CardHeader>
                <CardContent className="p-0">
                    <FilterToolbar
                        onSubmit={handleFilterSubmit}
                        ariaLabel="Search and filter identity candidates"
                        activeFilterCount={activeFilterCount}
                        activeFilterLabels={activeFilterLabels}
                        clearHref={identitiesIndex.url()}
                        applyScreenReaderSuffix=" filters"
                        summary={`Showing ${candidates.length} ${candidates.length === 1 ? 'candidate' : 'candidates'}`}
                        search={
                            <div>
                                <Label
                                    htmlFor="identity-search"
                                    className="sr-only"
                                >
                                    Search
                                </Label>
                                <SearchFilterInput
                                    id="identity-search"
                                    name="search"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Name, PMA, PRC, or ref…"
                                    spellCheck={false}
                                    active={filters.search !== ''}
                                />
                            </div>
                        }
                        filters={
                            <>
                                <div>
                                    <Label
                                        htmlFor="identity-classification-filter"
                                        className="sr-only"
                                    >
                                        Classification
                                    </Label>
                                    <NativeSelect
                                        id="identity-classification-filter"
                                        name="classification"
                                        value={classification}
                                        onChange={(event) =>
                                            setClassification(
                                                event.target.value,
                                            )
                                        }
                                        wrapperClassName="w-[185px]"
                                        className={filterControlClass(
                                            filters.classification !== 'all',
                                        )}
                                    >
                                        <option value="all">
                                            All classifications
                                        </option>
                                        {filterOptions.classifications.map(
                                            (option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>

                                <div>
                                    <Label
                                        htmlFor="identity-status-filter"
                                        className="sr-only"
                                    >
                                        Resolution status
                                    </Label>
                                    <NativeSelect
                                        id="identity-status-filter"
                                        name="status"
                                        value={status}
                                        onChange={(event) =>
                                            setStatus(event.target.value)
                                        }
                                        wrapperClassName="w-[185px]"
                                        className={filterControlClass(
                                            filters.status !== 'all',
                                        )}
                                    >
                                        <option value="all">
                                            All statuses
                                        </option>
                                        {filterOptions.statuses.map(
                                            (option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>

                                <div>
                                    <Label
                                        htmlFor="identity-dataset-filter"
                                        className="sr-only"
                                    >
                                        Source dataset
                                    </Label>
                                    <NativeSelect
                                        id="identity-dataset-filter"
                                        name="dataset"
                                        value={dataset}
                                        onChange={(event) =>
                                            setDataset(event.target.value)
                                        }
                                        wrapperClassName="w-[175px]"
                                        className={filterControlClass(
                                            filters.dataset !== 'all',
                                        )}
                                    >
                                        <option value="all">
                                            All datasets
                                        </option>
                                        {filterOptions.datasets.map(
                                            (datasetOption) => (
                                                <option
                                                    key={datasetOption}
                                                    value={datasetOption}
                                                >
                                                    {datasetOption}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>
                            </>
                        }
                        mobileFilters={
                            <>
                                <div className="space-y-1.5">
                                    <Label htmlFor="identity-classification-filter">
                                        Classification
                                    </Label>
                                    <NativeSelect
                                        id="identity-classification-filter"
                                        name="classification"
                                        value={classification}
                                        onChange={(event) =>
                                            setClassification(
                                                event.target.value,
                                            )
                                        }
                                        className={filterControlClass(
                                            filters.classification !== 'all',
                                            'h-11',
                                        )}
                                    >
                                        <option value="all">
                                            All classifications
                                        </option>
                                        {filterOptions.classifications.map(
                                            (option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="identity-status-filter">
                                        Resolution status
                                    </Label>
                                    <NativeSelect
                                        id="identity-status-filter"
                                        name="status"
                                        value={status}
                                        onChange={(event) =>
                                            setStatus(event.target.value)
                                        }
                                        className={filterControlClass(
                                            filters.status !== 'all',
                                            'h-11',
                                        )}
                                    >
                                        <option value="all">
                                            All statuses
                                        </option>
                                        {filterOptions.statuses.map(
                                            (option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="identity-dataset-filter">
                                        Source dataset
                                    </Label>
                                    <NativeSelect
                                        id="identity-dataset-filter"
                                        name="dataset"
                                        value={dataset}
                                        onChange={(event) =>
                                            setDataset(event.target.value)
                                        }
                                        className={filterControlClass(
                                            filters.dataset !== 'all',
                                            'h-11',
                                        )}
                                    >
                                        <option value="all">
                                            All datasets
                                        </option>
                                        {filterOptions.datasets.map(
                                            (datasetOption) => (
                                                <option
                                                    key={datasetOption}
                                                    value={datasetOption}
                                                >
                                                    {datasetOption}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>
                            </>
                        }
                    />

                    {candidates.length === 0 ? (
                        <EmptyState
                            icon={Users}
                            title="No matching identity candidates"
                            description="No identity candidates match the selected filters."
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <Table compact>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            Candidate &amp; Source
                                        </TableHead>
                                        <TableHead>
                                            External Identifiers
                                        </TableHead>
                                        <TableHead>Distinction</TableHead>
                                        <TableHead>Resolution Status</TableHead>
                                        <TableHead className="text-right">
                                            Action
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {candidates.map((candidate) => (
                                        <TableRow
                                            key={candidate.id}
                                            data-testid={`identity-candidate-row-${candidate.id}`}
                                        >
                                            <TableCell className="align-top">
                                                <div className="space-y-1">
                                                    <p className="font-medium">
                                                        {candidate.fullName}
                                                    </p>
                                                    <p
                                                        className="font-mono text-xs text-muted-foreground"
                                                        translate="no"
                                                    >
                                                        {candidate.dataset} ·{' '}
                                                        {candidate.collection} ·{' '}
                                                        {candidate.recordRef}
                                                    </p>
                                                    {candidate.recordedClassification ? (
                                                        <p className="text-xs text-muted-foreground">
                                                            Legacy category:{' '}
                                                            {
                                                                candidate.recordedClassification
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                            <TableCell className="align-top text-xs">
                                                <div
                                                    className="space-y-1 font-mono"
                                                    translate="no"
                                                >
                                                    <div>
                                                        PMA:{' '}
                                                        {candidate.pmaNumber ??
                                                            '—'}
                                                    </div>
                                                    <div>
                                                        PRC:{' '}
                                                        {candidate.prcNumber ??
                                                            '—'}
                                                    </div>
                                                </div>
                                                <div className="mt-1.5 flex flex-wrap gap-1">
                                                    {candidate.assessment
                                                        .collidingMembersCount >
                                                    0 ? (
                                                        <Badge variant="outline">
                                                            {
                                                                candidate
                                                                    .assessment
                                                                    .collidingMembersCount
                                                            }{' '}
                                                            operational match
                                                            {candidate
                                                                .assessment
                                                                .collidingMembersCount ===
                                                            1
                                                                ? ''
                                                                : 'es'}
                                                        </Badge>
                                                    ) : null}
                                                    {candidate.assessment
                                                        .collidingCandidatesCount >
                                                    0 ? (
                                                        <Badge variant="outline">
                                                            {
                                                                candidate
                                                                    .assessment
                                                                    .collidingCandidatesCount
                                                            }{' '}
                                                            peer candidate
                                                            {candidate
                                                                .assessment
                                                                .collidingCandidatesCount ===
                                                            1
                                                                ? ''
                                                                : 's'}
                                                        </Badge>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <div className="flex flex-col gap-1.5">
                                                    <StatusBadge
                                                        role={classificationRole(
                                                            candidate.identityClassification ===
                                                                'unclassified'
                                                                ? candidate
                                                                      .assessment
                                                                      .suggestedClassification
                                                                : candidate.identityClassification,
                                                        )}
                                                    >
                                                        {candidate.identityClassification ===
                                                        'unclassified'
                                                            ? `Signal: ${candidate.assessment.suggestedClassificationLabel}`
                                                            : candidate.identityClassificationLabel}
                                                    </StatusBadge>
                                                    {candidate.assessment
                                                        .mergeBlockedByGate05 ? (
                                                        <StatusBadge role="danger">
                                                            GATE-05 merge hold
                                                        </StatusBadge>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <div className="flex flex-col gap-1">
                                                    <StatusBadge
                                                        role={resolutionStatusRole(
                                                            candidate.resolutionStatus,
                                                        )}
                                                    >
                                                        {
                                                            candidate.resolutionStatusLabel
                                                        }
                                                    </StatusBadge>
                                                    {candidate.resolvedMemberName ? (
                                                        <span className="text-xs text-muted-foreground">
                                                            Mapped:{' '}
                                                            {
                                                                candidate.resolvedMemberName
                                                            }
                                                        </span>
                                                    ) : null}
                                                    {candidate.hasPendingReview ? (
                                                        <span className="text-xs font-medium text-status-warning-text">
                                                            Changed decision
                                                            awaiting review
                                                        </span>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right align-top">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={identityShow.url(
                                                            candidate.id,
                                                        )}
                                                    >
                                                        Inspect &amp; resolve
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <Card
                data-testid="dual-role-accounts-section"
                className="overflow-hidden"
            >
                <CardHeader className="border-b border-border">
                    <div className="flex items-center gap-2">
                        <UserCheck className="size-4" aria-hidden="true" />
                        <CardTitle as="h2" className="text-base">
                            Dual-Role Accounts (Single Person — Not Competing
                            Identities)
                        </CardTitle>
                    </div>
                    <CardDescription>
                        A person holding both a Member record and Staff
                        permissions represents one stable Member identity with
                        explicit staff grants. Dual-role accounts are never
                        competing identities or merge targets.
                    </CardDescription>
                </CardHeader>
                <CardContent className="p-0">
                    {dualRoleAccounts.length === 0 ? (
                        <p className="px-6 py-8 text-center text-sm text-muted-foreground">
                            No operational dual-role accounts are currently
                            provisioned.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table compact>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Member Identity</TableHead>
                                        <TableHead>Sign-in Account</TableHead>
                                        <TableHead>Staff Permissions</TableHead>
                                        <TableHead>Governance Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {dualRoleAccounts.map((account) => (
                                        <TableRow key={account.userId}>
                                            <TableCell className="align-top">
                                                <div className="space-y-0.5">
                                                    {canBrowseRoster ? (
                                                        <Link
                                                            href={memberShow.url(
                                                                account.memberId,
                                                            )}
                                                            className="font-medium underline underline-offset-4"
                                                        >
                                                            {
                                                                account.memberFullName
                                                            }
                                                        </Link>
                                                    ) : (
                                                        <span className="font-medium">
                                                            {
                                                                account.memberFullName
                                                            }
                                                        </span>
                                                    )}
                                                    <p
                                                        className="font-mono text-xs text-muted-foreground"
                                                        translate="no"
                                                    >
                                                        PMA:{' '}
                                                        {account.pmaNumber ??
                                                            '—'}{' '}
                                                        · PRC:{' '}
                                                        {account.prcNumber ??
                                                            '—'}
                                                    </p>
                                                </div>
                                            </TableCell>
                                            <TableCell
                                                className="align-top font-mono text-xs"
                                                translate="no"
                                            >
                                                {account.signInEmail}
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <div className="flex flex-wrap gap-1">
                                                    {account.staffPermissions.map(
                                                        (permission) => (
                                                            <Badge
                                                                key={permission}
                                                                variant="secondary"
                                                                translate="no"
                                                            >
                                                                {permission}
                                                            </Badge>
                                                        ),
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <StatusBadge role="success">
                                                    Dual-role · Single person
                                                </StatusBadge>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <Card data-testid="operational-overlaps-section">
                <CardHeader>
                    <div className="flex items-center gap-2">
                        <Users className="size-4" aria-hidden="true" />
                        <CardTitle as="h2" className="text-base">
                            Operational External Identifier Overlaps (Held
                            Pending GATE-05)
                        </CardTitle>
                    </div>
                    <CardDescription>
                        Existing operational Member records sharing a
                        non-placeholder external identifier remain separate with
                        no inferred merge until GATE-05 authority is granted.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {operationalCompetingIdentifiers.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No existing operational Member records currently
                            share a duplicate non-placeholder PMA or PRC number.
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {operationalCompetingIdentifiers.map((overlap) => (
                                <div
                                    key={`${overlap.identifierField}:${overlap.normalizedValue}`}
                                    className="space-y-2 rounded-md border p-3.5"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-sm font-medium">
                                            {overlap.identifierLabel}:{' '}
                                            <span
                                                className="font-mono"
                                                translate="no"
                                            >
                                                {overlap.displayValue}
                                            </span>
                                        </p>
                                        <StatusBadge role="danger">
                                            Existing-account merge held
                                            (GATE-05)
                                        </StatusBadge>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {overlap.gate05HoldNotice}
                                    </p>
                                    <ul className="space-y-1 text-xs">
                                        {overlap.members.map((member) => (
                                            <li
                                                key={member.id}
                                                className="flex flex-wrap items-center gap-2"
                                            >
                                                <span className="font-medium">
                                                    {member.fullName}
                                                </span>
                                                <span
                                                    className="font-mono text-muted-foreground"
                                                    translate="no"
                                                >
                                                    (Member #{member.id} ·
                                                    Standing: {member.standing})
                                                </span>
                                                {member.hasSignInAccount ? (
                                                    <Badge variant="outline">
                                                        Active sign-in account
                                                    </Badge>
                                                ) : null}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
