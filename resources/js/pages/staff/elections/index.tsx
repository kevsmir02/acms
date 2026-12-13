import { Head, Link, router, usePage } from '@inertiajs/react';
import { Vote } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    FilterToolbar,
    SearchFilterInput,
    filterControlClass,
} from '@/components/filter-toolbar';
import { PaginationBar } from '@/components/pagination-bar';
import {
    ElectionPreparationBadge,
    StatusBadge,
} from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatManilaDateTime } from '@/lib/format';
import {
    create as createElection,
    index as electionsIndex,
    show as showElection,
} from '@/routes/staff/elections';
import { show as showVoterRoll } from '@/routes/staff/elections/voter-roll';
import type { StaffElectionsIndexProps } from '@/types/election';

export default function StaffElectionsIndexPage({
    elections,
    pagination,
    filters,
    preparationStatusOptions,
    liveVotingClearance,
}: StaffElectionsIndexProps) {
    const { auth } = usePage().props;
    const canManageSetup = auth.account?.canManageElectionSetup ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint();

    const [search, setSearch] = useState(filters.search);
    const [preparationStatus, setPreparationStatus] = useState(
        filters.preparationStatus,
    );

    useEffect(() => {
        setSearch(filters.search);
        setPreparationStatus(filters.preparationStatus);
    }, [filters.search, filters.preparationStatus]);

    const activeFilterLabels: string[] = [];

    if (filters.search !== '') {
        activeFilterLabels.push(`Search: “${filters.search}”`);
    }

    if (filters.preparationStatus !== 'all') {
        const matched = preparationStatusOptions.find(
            (option) => option.value === filters.preparationStatus,
        );
        activeFilterLabels.push(
            `Status: ${matched?.label ?? filters.preparationStatus}`,
        );
    }

    const activeFilterCount = activeFilterLabels.length;
    const hasActiveFilters = activeFilterCount > 0;

    function buildFilterQuery(next: {
        search: string;
        preparationStatus: string;
    }): Record<string, string> {
        const query: Record<string, string> = {};
        const trimmedSearch = next.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (next.preparationStatus !== '' && next.preparationStatus !== 'all') {
            query.preparation_status = next.preparationStatus;
        }

        return query;
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            electionsIndex.url(),
            buildFilterQuery({ search, preparationStatus }),
            {
                preserveState: true,
                replace: true,
            },
        );
    }

    function handleClearFilters() {
        setSearch('');
        setPreparationStatus('all');
        router.get(electionsIndex.url(), {}, { replace: true });
    }

    return (
        <StaffWorkspaceLayout
            title="Elections"
            description="Prepare distinct elections with approved positions, seat counts, candidate slates, voting windows, and attributable setup changes."
            width="wide"
            actions={
                canManageSetup ? (
                    <Button asChild size="sm">
                        <Link href={createElection.url()}>Set up election</Link>
                    </Button>
                ) : null
            }
            mobilePrimaryAction={
                canManageSetup ? (
                    <Button asChild size="lg">
                        <Link href={createElection.url()}>Set up election</Link>
                    </Button>
                ) : undefined
            }
        >
            <Head title="Elections" />

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    {liveVotingClearance.statusLabel} (
                    <span translate="no">
                        {liveVotingClearance.holdReference}
                    </span>
                    )
                </AlertTitle>
                <AlertDescription>
                    {liveVotingClearance.summary}
                </AlertDescription>
            </Alert>

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border px-4 py-3.5">
                    <CardTitle as="h2">Configured Elections</CardTitle>
                    <CardDescription>
                        Each election is identified independently of calendar or
                        fiscal year so multiple elections can share the same
                        year or voting date without combining ballots or slates.
                    </CardDescription>
                </CardHeader>

                <FilterToolbar
                    onSubmit={handleSubmit}
                    ariaLabel="Search and filter elections"
                    activeFilterCount={activeFilterCount}
                    activeFilterLabels={activeFilterLabels}
                    clearHref={electionsIndex.url()}
                    applyScreenReaderSuffix=" filters"
                    summary={
                        pagination.total > 0
                            ? `Showing ${pagination.from ?? 0}–${pagination.to ?? 0} of ${pagination.total} ${pagination.total === 1 ? 'election' : 'elections'}`
                            : undefined
                    }
                    search={
                        <div>
                            <Label
                                htmlFor="election-search"
                                className="sr-only"
                            >
                                Search elections
                            </Label>
                            <SearchFilterInput
                                id="election-search"
                                name="search"
                                type="search"
                                placeholder="Election code, title, scope label, or authority reference…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                active={filters.search !== ''}
                            />
                        </div>
                    }
                    filters={
                        <div>
                            <Label
                                htmlFor="election-preparation-status"
                                className="sr-only"
                            >
                                Preparation status
                            </Label>
                            <NativeSelect
                                id="election-preparation-status"
                                name="preparation_status"
                                value={preparationStatus}
                                onChange={(event) =>
                                    setPreparationStatus(event.target.value)
                                }
                                wrapperClassName="w-[215px]"
                                className={filterControlClass(
                                    filters.preparationStatus !== 'all',
                                )}
                            >
                                <option value="all">
                                    All preparation statuses
                                </option>
                                {preparationStatusOptions.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    }
                    mobileFilters={
                        <div className="space-y-1.5">
                            <Label htmlFor="election-preparation-status">
                                Preparation status
                            </Label>
                            <NativeSelect
                                id="election-preparation-status"
                                name="preparation_status"
                                value={preparationStatus}
                                onChange={(event) =>
                                    setPreparationStatus(event.target.value)
                                }
                                className={filterControlClass(
                                    filters.preparationStatus !== 'all',
                                    'h-11',
                                )}
                            >
                                <option value="all">
                                    All preparation statuses
                                </option>
                                {preparationStatusOptions.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    }
                />

                <CardContent className="p-0">
                    {elections.length === 0 ? (
                        pagination.total > 0 ? (
                            <EmptyState
                                icon={Vote}
                                title="No elections on this page"
                                description="This page exceeds the available configured elections."
                                actions={
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={electionsIndex.url({
                                                query: buildFilterQuery(
                                                    filters,
                                                ),
                                            })}
                                        >
                                            Return to first page
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : hasActiveFilters ? (
                            <EmptyState
                                icon={Vote}
                                title="No matching elections found"
                                description="No configured elections match your search or filter criteria."
                                actions={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={handleClearFilters}
                                    >
                                        Reset filters
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Vote}
                                title="No elections configured yet"
                                description="Create a distinct election record with its authorizing source, voting window, approved positions, seat counts, and certified slate."
                                actions={
                                    canManageSetup ? (
                                        <Button asChild size="sm">
                                            <Link href={createElection.url()}>
                                                Set up election
                                            </Link>
                                        </Button>
                                    ) : undefined
                                }
                            />
                        )
                    ) : isDesktopOrPrint ? (
                        <Table compact>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Election</TableHead>
                                    <TableHead scope="col">
                                        Voting Window
                                    </TableHead>
                                    <TableHead scope="col">Slate</TableHead>
                                    <TableHead scope="col">
                                        Voter Roll
                                    </TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead scope="col">Authority</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {elections.map((election) => (
                                    <TableRow key={election.id}>
                                        <TableCell className="space-y-0.5">
                                            <Link
                                                href={showElection.url(
                                                    election.id,
                                                )}
                                                className="inline-flex min-h-8 items-center rounded-sm font-medium text-primary underline underline-offset-[3px] hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {election.title}
                                            </Link>
                                            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                <span
                                                    translate="no"
                                                    data-identifier
                                                >
                                                    {election.electionCode}
                                                </span>
                                                {election.scopeLabel ? (
                                                    <span>
                                                        · {election.scopeLabel}
                                                    </span>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                        <TableCell className="space-y-0.5 text-xs tabular-nums">
                                            <div>
                                                Opens:{' '}
                                                {formatManilaDateTime(
                                                    election.votingOpensAt,
                                                )}
                                            </div>
                                            <div className="text-muted-foreground">
                                                Closes:{' '}
                                                {formatManilaDateTime(
                                                    election.votingClosesAt,
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-xs whitespace-nowrap tabular-nums">
                                            <div>
                                                {election.activePositionsCount}{' '}
                                                {election.activePositionsCount ===
                                                1
                                                    ? 'position'
                                                    : 'positions'}
                                            </div>
                                            <div className="text-muted-foreground">
                                                {election.activeCandidatesCount}{' '}
                                                {election.activeCandidatesCount ===
                                                1
                                                    ? 'active candidate'
                                                    : 'active candidates'}
                                            </div>
                                        </TableCell>
                                        <TableCell className="space-y-0.5 text-xs whitespace-nowrap tabular-nums">
                                            <div>
                                                {election.currentRollVersionNumber !==
                                                null
                                                    ? `v${election.currentRollVersionNumber} (${election.currentRollAdmittedCount} admitted)`
                                                    : election.draftRollVersionNumber !==
                                                        null
                                                      ? `Draft v${election.draftRollVersionNumber}`
                                                      : 'No roll yet'}
                                            </div>
                                            <div>
                                                <Link
                                                    href={showVoterRoll.url(
                                                        election.id,
                                                    )}
                                                    className="text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    Voter roll
                                                </Link>
                                            </div>
                                        </TableCell>
                                        <TableCell className="space-y-1">
                                            <div className="flex flex-wrap gap-1.5">
                                                <ElectionPreparationBadge
                                                    status={
                                                        election.preparationStatus
                                                    }
                                                    label={
                                                        election.preparationStatusLabel
                                                    }
                                                />
                                                <StatusBadge role="authority">
                                                    {election.votingStatusLabel}
                                                </StatusBadge>
                                            </div>
                                        </TableCell>
                                        <TableCell className="space-y-0.5 text-xs">
                                            <div
                                                translate="no"
                                                data-identifier
                                                className="font-medium text-foreground"
                                            >
                                                {election.authorityReference}
                                            </div>
                                            <div className="max-w-xs truncate text-muted-foreground">
                                                {election.authoritySource}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <ul
                            aria-label="Configured elections list"
                            className="divide-y divide-border"
                        >
                            {elections.map((election) => (
                                <li key={election.id} className="space-y-3 p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0 space-y-1">
                                            <Link
                                                href={showElection.url(
                                                    election.id,
                                                )}
                                                className="inline-flex min-h-11 max-w-full min-w-0 items-center rounded-sm text-base font-medium text-primary underline underline-offset-[3px] hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                <span className="min-w-0 [overflow-wrap:anywhere]">
                                                    {election.title}
                                                </span>
                                            </Link>
                                            <p
                                                translate="no"
                                                data-identifier
                                                className="text-xs text-muted-foreground"
                                            >
                                                {election.electionCode}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            <ElectionPreparationBadge
                                                status={
                                                    election.preparationStatus
                                                }
                                                label={
                                                    election.preparationStatusLabel
                                                }
                                            />
                                            <StatusBadge role="authority">
                                                {election.votingStatusLabel}
                                            </StatusBadge>
                                        </div>
                                    </div>

                                    <dl className="grid grid-cols-1 gap-2.5 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Voting Opens
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatManilaDateTime(
                                                    election.votingOpensAt,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Voting Closes
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatManilaDateTime(
                                                    election.votingClosesAt,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Approved Slate
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {election.activePositionsCount}{' '}
                                                positions ·{' '}
                                                {election.activeCandidatesCount}{' '}
                                                active candidates
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Authority Reference
                                            </dt>
                                            <dd
                                                translate="no"
                                                data-identifier
                                                className="mt-0.5 [overflow-wrap:anywhere]"
                                            >
                                                {election.authorityReference}
                                            </dd>
                                        </div>
                                    </dl>
                                </li>
                            ))}
                        </ul>
                    )}

                    {pagination.lastPage > 1 ? (
                        <div className="px-4 pb-3">
                            <PaginationBar
                                pagination={pagination}
                                ariaLabel="Elections pagination"
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
