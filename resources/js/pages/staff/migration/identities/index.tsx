import { Head, Link, router } from '@inertiajs/react';
import { ShieldAlert, UserCheck, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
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
import { Input } from '@/components/ui/input';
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

    const handleResetFilters = () => {
        setSearch('');
        setClassification('all');
        setStatus('all');
        setDataset('all');
        router.get(identitiesIndex.url());
    };

    return (
        <StaffWorkspaceLayout
            title="Competing Member Identities"
            description="Distinguish placeholders, dual roles, and genuinely competing identifiers with attributable decisions and GATE-05 merge holds."
            width="wide"
        >
            <Head title="Competing Member Identities" />

            <MigrationReconciliationNav />

            <Alert data-testid="gate-05-merge-hold-banner">
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>{gate05Notice.title}</AlertTitle>
                <AlertDescription className="space-y-2">
                    <p>{gate05Notice.description}</p>
                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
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

            <section
                aria-label="Identity resolution summary"
                className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
            >
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Total candidates</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.total}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Held for review: {summary.heldForReview} · Pending
                        review: {summary.pendingDecisionReview}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Placeholders &amp; Dual Roles
                        </CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.confirmedPlaceholder +
                                summary.confirmedDualRole}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Placeholders: {summary.confirmedPlaceholder} · Confirmed
                        dual roles: {summary.confirmedDualRole}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Separate &amp; Authorized Mappings
                        </CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.keptSeparate +
                                summary.mappingAuthorized +
                                summary.mappingApplied}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Separate: {summary.keptSeparate} · Authorized:{' '}
                        {summary.mappingAuthorized} · Applied:{' '}
                        {summary.mappingApplied}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>GATE-05 Merge Holds</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.mergeHeldGate05}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Operational dual-role accounts:{' '}
                        {dualRoleAccounts.length}
                    </CardContent>
                </Card>
            </section>

            <Card data-testid="identity-candidates-section">
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Staged &amp; Ambiguous Member Identity Candidates
                    </CardTitle>
                    <CardDescription>
                        Every ambiguous candidate remains held until a
                        reconciler records an explicit, attributable decision
                        with retained source references.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <form
                        onSubmit={handleFilterSubmit}
                        className="grid gap-3 rounded-md border bg-muted/20 p-3 sm:grid-cols-2 lg:grid-cols-5"
                    >
                        <div className="space-y-1">
                            <Label htmlFor="identity-search">Search</Label>
                            <Input
                                id="identity-search"
                                name="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Name, PMA, PRC, or ref…"
                                spellCheck={false}
                            />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="identity-classification-filter">
                                Classification
                            </Label>
                            <NativeSelect
                                id="identity-classification-filter"
                                name="classification"
                                value={classification}
                                onChange={(event) =>
                                    setClassification(event.target.value)
                                }
                            >
                                <option value="all">All classifications</option>
                                {filterOptions.classifications.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1">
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
                            >
                                <option value="all">All statuses</option>
                                {filterOptions.statuses.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1">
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
                            >
                                <option value="all">All datasets</option>
                                {filterOptions.datasets.map((datasetOption) => (
                                    <option
                                        key={datasetOption}
                                        value={datasetOption}
                                    >
                                        {datasetOption}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="flex items-end gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                className="min-h-9 flex-1"
                            >
                                Apply filters
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="min-h-9"
                                onClick={handleResetFilters}
                            >
                                Reset
                            </Button>
                        </div>
                    </form>

                    {candidates.length === 0 ? (
                        <div className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No identity candidates match the selected filters.
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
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
                                                        <span className="text-xs font-medium text-amber-700 dark:text-amber-400">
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

            <Card data-testid="dual-role-accounts-section">
                <CardHeader>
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
                <CardContent>
                    {dualRoleAccounts.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No operational dual-role accounts are currently
                            provisioned.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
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
