import { Head, Link, router } from '@inertiajs/react';
import { Archive } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    FilterToolbar,
    SearchFilterInput,
    filterControlClass,
} from '@/components/filter-toolbar';
import { MetricStrip } from '@/components/metric-strip';
import {
    LegacyElectionCustodyBadge,
    LegacyElectionRosterDispositionBadge,
} from '@/components/status-badge';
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

    const activeFilterLabels: string[] = [];

    if (filters.search !== '') {
        activeFilterLabels.push(`Search: “${filters.search}”`);
    }

    if (filters.year !== 'all') {
        activeFilterLabels.push(`Year: ${filters.year}`);
    }

    if (filters.roster_disposition !== 'all') {
        const matched = filterOptions.rosterDispositions.find(
            (option) => option.value === filters.roster_disposition,
        );
        activeFilterLabels.push(
            `Roster: ${matched?.label ?? filters.roster_disposition}`,
        );
    }

    const activeFilterCount = activeFilterLabels.length;
    const hasActiveFilters = activeFilterCount > 0;

    return (
        <StaffWorkspaceLayout
            title="Historical Election Archives"
            description="Restricted-custody archive inventory preserved independently of live election operations and voting platforms."
            breadcrumbs={[{ label: 'Election Archives' }]}
            width="wide"
        >
            <Head title="Historical Election Archives" />

            <Alert variant="authority" showIcon>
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
                    <div className="flex flex-wrap gap-1.5 pt-1 text-xs">
                        <Badge variant="provenance">
                            Named Ballot Disclosure: Unavailable
                        </Badge>
                        <Badge variant="provenance">
                            Present Roster Substitution: Prohibited
                        </Badge>
                        <Badge variant="provenance">
                            Inferred Certification: Prohibited
                        </Badge>
                    </div>
                </AlertDescription>
            </Alert>

            <section aria-label="Election archive summary">
                <MetricStrip
                    items={[
                        {
                            label: 'Preserved Elections',
                            value: summary.totalArchives,
                        },
                        {
                            label: 'Preserved Rosters',
                            value: summary.preservedRosterCount,
                            tone: 'success',
                        },
                        {
                            label: 'Absent Year Rosters',
                            value: summary.absentRosterCount,
                            tone:
                                summary.absentRosterCount > 0
                                    ? 'warning'
                                    : 'default',
                        },
                        {
                            label: 'Unresolved Candidates',
                            value: summary.unresolvedCandidateCount,
                            tone:
                                summary.unresolvedCandidateCount > 0
                                    ? 'warning'
                                    : 'default',
                        },
                        {
                            label: 'Repeated Groups',
                            value: summary.repeatedGroupCount,
                        },
                        {
                            label: 'Sealed Ballots',
                            value: summary.sealedBallotCount,
                        },
                    ]}
                />
            </section>

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border px-4 py-3.5">
                    <CardTitle as="h2" className="flex items-center gap-2">
                        <Archive
                            className="size-4 text-seal-bronze"
                            aria-hidden="true"
                        />
                        <span>Preserved Historical Elections</span>
                    </CardTitle>
                    <CardDescription>
                        Aggregate counts, roster status, unresolved IDs,
                        repeated choices, and sealed vault provenance only.
                        Individual named ballot selections are never exposed.
                    </CardDescription>
                </CardHeader>

                <FilterToolbar
                    onSubmit={handleFilterSubmit}
                    ariaLabel="Search and filter historical election archives"
                    activeFilterCount={activeFilterCount}
                    activeFilterLabels={activeFilterLabels}
                    onClear={handleResetFilters}
                    clearAsButton
                    clearLabel="Reset filters"
                    applyScreenReaderSuffix=" filters"
                    summary={`Showing ${archives.length} ${archives.length === 1 ? 'archive' : 'archives'}`}
                    search={
                        <div>
                            <Label htmlFor="archive-search" className="sr-only">
                                Search
                            </Label>
                            <SearchFilterInput
                                id="archive-search"
                                name="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="acms-election-2022…"
                                active={filters.search !== ''}
                            />
                        </div>
                    }
                    filters={
                        <>
                            <div>
                                <Label
                                    htmlFor="archive-year"
                                    className="sr-only"
                                >
                                    Election Year
                                </Label>
                                <NativeSelect
                                    id="archive-year"
                                    name="year"
                                    value={year}
                                    onChange={(event) =>
                                        setYear(event.target.value)
                                    }
                                    wrapperClassName="w-[140px]"
                                    className={filterControlClass(
                                        filters.year !== 'all',
                                    )}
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

                            <div>
                                <Label
                                    htmlFor="archive-roster-disposition"
                                    className="sr-only"
                                >
                                    Roster Disposition
                                </Label>
                                <NativeSelect
                                    id="archive-roster-disposition"
                                    name="roster_disposition"
                                    value={rosterDisposition}
                                    onChange={(event) =>
                                        setRosterDisposition(event.target.value)
                                    }
                                    wrapperClassName="w-[215px]"
                                    className={filterControlClass(
                                        filters.roster_disposition !== 'all',
                                    )}
                                >
                                    <option value="all">
                                        All dispositions
                                    </option>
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
                        </>
                    }
                    mobileFilters={
                        <>
                            <div className="space-y-1.5">
                                <Label htmlFor="archive-year">
                                    Election Year
                                </Label>
                                <NativeSelect
                                    id="archive-year"
                                    name="year"
                                    value={year}
                                    onChange={(event) =>
                                        setYear(event.target.value)
                                    }
                                    className={filterControlClass(
                                        filters.year !== 'all',
                                        'h-11',
                                    )}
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
                                    className={filterControlClass(
                                        filters.roster_disposition !== 'all',
                                        'h-11',
                                    )}
                                >
                                    <option value="all">
                                        All dispositions
                                    </option>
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
                        </>
                    }
                />

                <CardContent className="p-0">
                    {archives.length === 0 ? (
                        <EmptyState
                            icon={Archive}
                            title={
                                hasActiveFilters
                                    ? 'No historical election archives match the current filters.'
                                    : 'No historical election archives have been preserved yet.'
                            }
                            description="Authorized custodians preserve synthetic archives through the guarded Artisan custody command."
                            actions={
                                hasActiveFilters ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={handleResetFilters}
                                    >
                                        Reset filters
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : (
                        <Table compact>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        Year &amp; Stable Identity
                                    </TableHead>
                                    <TableHead>Roster Disposition</TableHead>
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
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-medium text-foreground">
                                                        {archive.title}
                                                    </span>
                                                    <Badge
                                                        variant="outline"
                                                        className="tabular-nums"
                                                    >
                                                        {archive.electionYear}
                                                    </Badge>
                                                    {archive.isSynthetic ? (
                                                        <Badge variant="provenance">
                                                            Synthetic
                                                        </Badge>
                                                    ) : null}
                                                </div>
                                                <p
                                                    translate="no"
                                                    data-identifier
                                                    className="text-xs text-muted-foreground"
                                                >
                                                    {archive.stableElectionKey}{' '}
                                                    ·{' '}
                                                    {archive.sourceElectionRef}
                                                </p>
                                                <p className="text-xs text-muted-foreground tabular-nums">
                                                    Preserved{' '}
                                                    {formatManilaDateTime(
                                                        archive.preservedAt,
                                                    )}
                                                </p>
                                            </div>
                                        </TableCell>
                                        <TableCell className="min-w-[200px]">
                                            <div className="space-y-1">
                                                <LegacyElectionRosterDispositionBadge
                                                    status={
                                                        archive.rosterDisposition
                                                    }
                                                    label={
                                                        archive.rosterDispositionLabel
                                                    }
                                                />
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
                                                {archive.recordedCandidateCount}
                                            </div>
                                            {archive.unresolvedCandidateCount >
                                            0 ? (
                                                <div className="text-xs text-status-warning-text">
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
                                                {archive.recordedBallotCount}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                Vault sealed
                                            </div>
                                        </TableCell>
                                        <TableCell className="min-w-[180px]">
                                            <LegacyElectionCustodyBadge
                                                status={archive.custodyStatus}
                                                label={
                                                    archive.custodyStatusLabel
                                                }
                                            />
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
                    )}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
