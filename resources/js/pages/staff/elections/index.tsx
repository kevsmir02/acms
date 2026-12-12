import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect, useState } from 'react';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatManilaDateTime } from '@/lib/format';
import {
    create as createElection,
    index as electionsIndex,
    show as showElection,
} from '@/routes/staff/elections';
import { show as showVoterRoll } from '@/routes/staff/elections/voter-roll';
import type {
    ElectionPreparationStatusValue,
    StaffElectionsIndexProps,
} from '@/types/election';

function preparationBadgeRole(
    status: ElectionPreparationStatusValue,
): 'success' | 'warning' {
    return status === 'prepared' ? 'success' : 'warning';
}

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

    const hasActiveFilters =
        filters.search !== '' || filters.preparationStatus !== 'all';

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

    const pageLinks =
        pagination.links.length > 2 ? pagination.links.slice(1, -1) : [];

    return (
        <StaffWorkspaceLayout
            title="Elections"
            description="Prepare distinct elections with approved positions, seat counts, candidate slates, voting windows, and attributable setup changes."
            width="wide"
            actions={
                canManageSetup ? (
                    <Button asChild size="sm" className="min-h-11 lg:min-h-8">
                        <Link href={createElection.url()}>Set up election</Link>
                    </Button>
                ) : null
            }
        >
            <Head title="Elections" />

            <Alert>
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

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Configured Elections
                    </CardTitle>
                    <CardDescription>
                        Each election is identified independently of calendar or
                        fiscal year so multiple elections can share the same
                        year or voting date without combining ballots or slates.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <form
                        onSubmit={handleSubmit}
                        role="search"
                        aria-label="Search and filter elections"
                        className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/30 p-4 sm:grid-cols-12"
                    >
                        <div className="space-y-1.5 sm:col-span-7">
                            <Label htmlFor="election-search">
                                Search elections
                            </Label>
                            <Input
                                id="election-search"
                                name="search"
                                type="search"
                                className="h-11 lg:h-9"
                                placeholder="Election code, title, scope label, or authority reference…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-1.5 sm:col-span-5">
                            <Label htmlFor="election-preparation-status">
                                Preparation status
                            </Label>
                            <NativeSelect
                                id="election-preparation-status"
                                name="preparation_status"
                                className="h-11 lg:h-9"
                                value={preparationStatus}
                                onChange={(event) =>
                                    setPreparationStatus(event.target.value)
                                }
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

                        <div className="flex flex-wrap items-center gap-2 sm:col-span-12">
                            <Button
                                type="submit"
                                size="sm"
                                className="min-h-11 lg:min-h-8"
                            >
                                Apply filters
                            </Button>
                            {hasActiveFilters ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 lg:min-h-8"
                                    onClick={handleClearFilters}
                                >
                                    Clear filters
                                </Button>
                            ) : null}
                        </div>
                    </form>

                    {pagination.total > 0 ? (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                            <p className="tabular-nums">
                                Showing {pagination.from ?? 0}–
                                {pagination.to ?? 0} of {pagination.total}{' '}
                                {pagination.total === 1
                                    ? 'election'
                                    : 'elections'}
                            </p>
                        </div>
                    ) : null}

                    {elections.length === 0 ? (
                        pagination.total > 0 ? (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No elections on this page
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    This page exceeds the available configured
                                    elections.
                                </p>
                                <div className="mt-4">
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                    >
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
                                </div>
                            </div>
                        ) : hasActiveFilters ? (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No matching elections found
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    No configured elections match your search or
                                    filter criteria.
                                </p>
                                <div className="mt-4">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        onClick={handleClearFilters}
                                    >
                                        Reset filters
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No elections configured yet
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Create a distinct election record with its
                                    authorizing source, voting window, approved
                                    positions, seat counts, and certified slate.
                                </p>
                                {canManageSetup ? (
                                    <div className="mt-4">
                                        <Button
                                            asChild
                                            size="sm"
                                            className="min-h-11 lg:min-h-8"
                                        >
                                            <Link href={createElection.url()}>
                                                Set up election
                                            </Link>
                                        </Button>
                                    </div>
                                ) : null}
                            </div>
                        )
                    ) : isDesktopOrPrint ? (
                        <Table>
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
                                        <TableCell className="space-y-1">
                                            <Link
                                                href={showElection.url(
                                                    election.id,
                                                )}
                                                className="inline-flex min-h-9 items-center rounded-sm font-medium text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {election.title}
                                            </Link>
                                            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                <span
                                                    translate="no"
                                                    className="font-mono"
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
                                                <StatusBadge
                                                    role={preparationBadgeRole(
                                                        election.preparationStatus,
                                                    )}
                                                >
                                                    {
                                                        election.preparationStatusLabel
                                                    }
                                                </StatusBadge>
                                                <StatusBadge role="neutral">
                                                    {election.votingStatusLabel}
                                                </StatusBadge>
                                            </div>
                                        </TableCell>
                                        <TableCell className="space-y-0.5 text-xs">
                                            <div
                                                translate="no"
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
                            className="space-y-3"
                        >
                            {elections.map((election) => (
                                <li
                                    key={election.id}
                                    className="space-y-3 rounded-lg border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0 space-y-1">
                                            <Link
                                                href={showElection.url(
                                                    election.id,
                                                )}
                                                className="inline-flex min-h-11 max-w-full min-w-0 items-center rounded-sm text-base font-medium text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                <span className="min-w-0 [overflow-wrap:anywhere]">
                                                    {election.title}
                                                </span>
                                            </Link>
                                            <p
                                                translate="no"
                                                className="font-mono text-xs text-muted-foreground"
                                            >
                                                {election.electionCode}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            <StatusBadge
                                                role={preparationBadgeRole(
                                                    election.preparationStatus,
                                                )}
                                            >
                                                {
                                                    election.preparationStatusLabel
                                                }
                                            </StatusBadge>
                                            <StatusBadge role="neutral">
                                                {election.votingStatusLabel}
                                            </StatusBadge>
                                        </div>
                                    </div>

                                    <dl className="grid grid-cols-1 gap-2.5 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Voting Opens
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatManilaDateTime(
                                                    election.votingOpensAt,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Voting Closes
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatManilaDateTime(
                                                    election.votingClosesAt,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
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
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Authority Reference
                                            </dt>
                                            <dd
                                                translate="no"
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
                        <nav
                            aria-label="Elections pagination"
                            className="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                        >
                            <p className="text-sm text-muted-foreground tabular-nums">
                                Page {pagination.currentPage} of{' '}
                                {pagination.lastPage}
                            </p>
                            <div className="flex flex-wrap items-center gap-1.5">
                                {pagination.prevPageUrl ? (
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                    >
                                        <Link
                                            href={pagination.prevPageUrl}
                                            preserveScroll
                                        >
                                            Previous
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        disabled
                                    >
                                        Previous
                                    </Button>
                                )}

                                {pageLinks.map((link, index) =>
                                    link.url === null ? (
                                        <span
                                            key={`ellipsis-${index}`}
                                            aria-hidden="true"
                                            className="px-2 text-sm text-muted-foreground"
                                        >
                                            …
                                        </span>
                                    ) : (
                                        <Button
                                            key={link.label}
                                            asChild
                                            variant={
                                                link.active
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            size="sm"
                                            className="min-h-11 min-w-11 tabular-nums lg:min-h-8 lg:min-w-8"
                                        >
                                            <Link
                                                href={link.url}
                                                aria-current={
                                                    link.active
                                                        ? 'page'
                                                        : undefined
                                                }
                                                aria-label={`Page ${link.label}`}
                                                preserveScroll
                                            >
                                                {link.label}
                                            </Link>
                                        </Button>
                                    ),
                                )}

                                {pagination.nextPageUrl ? (
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                    >
                                        <Link
                                            href={pagination.nextPageUrl}
                                            preserveScroll
                                        >
                                            Next
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        disabled
                                    >
                                        Next
                                    </Button>
                                )}
                            </div>
                        </nav>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
