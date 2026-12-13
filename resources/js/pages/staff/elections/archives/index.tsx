import { Head, Link, router } from '@inertiajs/react';
import { Archive, Lock, ShieldAlert } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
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
import { formatManilaDateTime } from '@/lib/format';
import {
    index as archivesIndex,
    show as archivesShow,
} from '@/routes/staff/elections/archives';
import type {
    ElectionArchiveCustodyHolds,
    ElectionArchiveSummaryCounts,
    ElectionArchiveSummaryRow,
} from '@/types/election-archive';

interface FilterOption {
    value: string;
    label: string;
}

interface StaffElectionArchivesIndexPageProps {
    archives: ElectionArchiveSummaryRow[];
    summary: ElectionArchiveSummaryCounts;
    filters: {
        search: string;
        year: string;
        roster_disposition: string;
    };
    filterOptions: {
        years: FilterOption[];
        rosterDispositions: FilterOption[];
    };
    custodyHolds: ElectionArchiveCustodyHolds;
}

function rosterDispositionRole(
    disposition: 'preserved' | 'absent',
): StatusRole {
    return disposition === 'preserved' ? 'success' : 'warning';
}

export default function StaffElectionArchivesIndexPage({
    archives,
    summary,
    filters,
    filterOptions,
    custodyHolds,
}: StaffElectionArchivesIndexPageProps) {
    const [search, setSearch] = useState(filters.search);
    const [year, setYear] = useState(filters.year);
    const [rosterDisposition, setRosterDisposition] = useState(
        filters.roster_disposition,
    );

    const handleFilterSubmit = (event: FormEvent) => {
        event.preventDefault();

        const query: Record<string, string> = {};

        if (search.trim() !== '') {
            query.search = search.trim();
        }

        if (year !== 'all') {
            query.year = year;
        }

        if (rosterDisposition !== 'all') {
            query.roster_disposition = rosterDisposition;
        }

        router.get(
            archivesIndex.url({ query }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const handleResetFilters = () => {
        setSearch('');
        setYear('all');
        setRosterDisposition('all');
        router.get(
            archivesIndex.url(),
            {},
            { preserveState: true, replace: true },
        );
    };

    const hasActiveFilters =
        filters.search !== '' ||
        filters.year !== 'all' ||
        filters.roster_disposition !== 'all';

    return (
        <StaffWorkspaceLayout
            title="Historical Election Archives"
            description="Restricted-custody archive inventory preserved independently of live election operations and voting platforms."
            breadcrumbs={[{ label: 'Election Archives' }]}
            width="wide"
        >
            <Head title="Historical Election Archives" />

            <Alert>
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle className="flex flex-wrap items-center gap-2">
                    <span>Restricted Custody &amp; Authority Holds</span>
                    {custodyHolds.gates.map((gate) => (
                        <Badge key={gate} variant="outline" translate="no">
                            {gate}
                        </Badge>
                    ))}
                </AlertTitle>
                <AlertDescription className="space-y-2">
                    <p>{custodyHolds.summary}</p>
                    <div className="flex flex-wrap gap-2 pt-1 text-xs">
                        <Badge variant="secondary">
                            Named Ballot Disclosure: Unavailable
                        </Badge>
                        <Badge variant="secondary">
                            Present Roster Substitution: Prohibited
                        </Badge>
                        <Badge variant="secondary">
                            Inferred Certification: Prohibited
                        </Badge>
                    </div>
                </AlertDescription>
            </Alert>

            <section
                aria-label="Election archive summary"
                className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6"
            >
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Preserved Elections</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.totalArchives}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Preserved Rosters</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.preservedRosterCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Absent Year Rosters</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.absentRosterCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Unresolved Candidates</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.unresolvedCandidateCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Repeated Groups</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.repeatedGroupCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Sealed Ballots</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summary.sealedBallotCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </section>

            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Filter Archive Inventory
                    </CardTitle>
                    <CardDescription>
                        Search by stable election key, title, dataset, or legacy
                        reference. Same legacy IDs across years remain isolated
                        by stable election identity.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={handleFilterSubmit}
                        className="grid gap-4 md:grid-cols-4 md:items-end"
                    >
                        <div className="space-y-1.5 md:col-span-2">
                            <Label htmlFor="archive-search">Search</Label>
                            <Input
                                id="archive-search"
                                name="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="acms-election-2022…"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="archive-year">Election Year</Label>
                            <NativeSelect
                                id="archive-year"
                                name="year"
                                value={year}
                                onChange={(event) =>
                                    setYear(event.target.value)
                                }
                            >
                                <option value="all">All years</option>
                                {filterOptions.years.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="archive-roster-disposition">
                                Roster Disposition
                            </Label>
                            <NativeSelect
                                id="archive-roster-disposition"
                                name="roster_disposition"
                                value={rosterDisposition}
                                onChange={(event) =>
                                    setRosterDisposition(event.target.value)
                                }
                            >
                                <option value="all">All dispositions</option>
                                {filterOptions.rosterDispositions.map(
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

                        <div className="flex flex-wrap items-center gap-2 md:col-span-4">
                            <Button type="submit" size="sm">
                                Apply filters
                            </Button>
                            {hasActiveFilters ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={handleResetFilters}
                                >
                                    Reset filters
                                </Button>
                            ) : null}
                        </div>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <Archive className="size-4" aria-hidden="true" />
                        <span>Preserved Historical Elections</span>
                    </CardTitle>
                    <CardDescription>
                        Aggregate counts, roster status, unresolved IDs,
                        repeated choices, and sealed vault provenance only.
                        Individual named ballot selections are never exposed.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {archives.length === 0 ? (
                        <div className="rounded-md border border-dashed p-8 text-center">
                            <p className="text-sm font-medium text-foreground">
                                {hasActiveFilters
                                    ? 'No historical election archives match the current filters.'
                                    : 'No historical election archives have been preserved yet.'}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Authorized custodians preserve synthetic
                                archives through the guarded Artisan custody
                                command.
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            Year &amp; Stable Identity
                                        </TableHead>
                                        <TableHead>
                                            Roster Disposition
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Candidates
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Repeated Groups
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Sealed Ballots
                                        </TableHead>
                                        <TableHead>Custody Scope</TableHead>
                                        <TableHead className="text-right">
                                            Action
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {archives.map((archive) => (
                                        <TableRow key={archive.id}>
                                            <TableCell className="min-w-[240px]">
                                                <div className="space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-medium text-foreground">
                                                            {archive.title}
                                                        </span>
                                                        <Badge
                                                            variant="outline"
                                                            className="tabular-nums"
                                                        >
                                                            {
                                                                archive.electionYear
                                                            }
                                                        </Badge>
                                                        {archive.isSynthetic ? (
                                                            <Badge variant="secondary">
                                                                Synthetic
                                                            </Badge>
                                                        ) : null}
                                                    </div>
                                                    <p
                                                        translate="no"
                                                        className="text-xs text-muted-foreground"
                                                    >
                                                        {
                                                            archive.stableElectionKey
                                                        }{' '}
                                                        ·{' '}
                                                        {
                                                            archive.sourceElectionRef
                                                        }
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        Preserved{' '}
                                                        {formatManilaDateTime(
                                                            archive.preservedAt,
                                                        )}
                                                    </p>
                                                </div>
                                            </TableCell>
                                            <TableCell className="min-w-[200px]">
                                                <div className="space-y-1">
                                                    <StatusBadge
                                                        role={rosterDispositionRole(
                                                            archive.rosterDisposition,
                                                        )}
                                                    >
                                                        {
                                                            archive.rosterDispositionLabel
                                                        }
                                                    </StatusBadge>
                                                    <p className="text-xs text-muted-foreground tabular-nums">
                                                        {archive.rosterDisposition ===
                                                        'absent'
                                                            ? '0 rows (current roster not substituted)'
                                                            : `${archive.rosterEntryCount} historical roster entries`}
                                                    </p>
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                <div className="font-medium">
                                                    {
                                                        archive.recordedCandidateCount
                                                    }
                                                </div>
                                                {archive.unresolvedCandidateCount >
                                                0 ? (
                                                    <div className="text-xs text-amber-700 dark:text-amber-400">
                                                        {
                                                            archive.unresolvedCandidateCount
                                                        }{' '}
                                                        unresolved ID
                                                    </div>
                                                ) : (
                                                    <div className="text-xs text-muted-foreground">
                                                        0 unresolved
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                <div className="font-medium">
                                                    {archive.repeatedGroupCount}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {
                                                        archive.repeatedChoiceBallotCount
                                                    }{' '}
                                                    ballots
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                <div className="font-medium">
                                                    {
                                                        archive.recordedBallotCount
                                                    }
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    Vault sealed
                                                </div>
                                            </TableCell>
                                            <TableCell className="min-w-[180px]">
                                                <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                    <Lock
                                                        className="size-3.5 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                    <span>
                                                        {
                                                            archive.custodyStatusLabel
                                                        }
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={archivesShow.url({
                                                            archive: archive.id,
                                                        })}
                                                    >
                                                        Inspect archive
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
        </StaffWorkspaceLayout>
    );
}
