import { Head, Link, router } from '@inertiajs/react';
import { FileImage, Lock, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import MigrationReconciliationNav from '@/components/migration-reconciliation-nav';
import { PaginationBar } from '@/components/pagination-bar';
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
import { formatFileSizeNbsp } from '@/lib/format';
import { show as memberShow } from '@/routes/staff/members';
import {
    index as mediaIndex,
    show as mediaShow,
} from '@/routes/staff/migration/reconciliation/media';
import type { PaginationMeta } from '@/types/member';
import type {
    LegacyMediaArtifactRow,
    LegacyMediaSummaryCounts,
} from '@/types/migration';

interface FilterOption {
    value: string;
    label: string;
}

interface BatchOption {
    id: string;
    datasetId: string;
    sourceLabel: string;
}

interface StaffLegacyMediaIndexPageProps {
    artifacts: LegacyMediaArtifactRow[];
    summary: LegacyMediaSummaryCounts;
    pagination: PaginationMeta;
    filters: {
        search: string;
        category: string;
        disposition: string;
        batch: string;
    };
    filterOptions: {
        categories: FilterOption[];
        dispositions: FilterOption[];
        batches: BatchOption[];
    };
    canBrowseRoster: boolean;
}

function dispositionRole(disposition: string): StatusRole {
    switch (disposition) {
        case 'recovered':
            return 'success';
        case 'unbound':
            return 'information';
        case 'absent_original':
        case 'conflicting_owner':
            return 'warning';
        case 'wrong_owner':
        case 'corrupt_payload':
            return 'danger';
        default:
            return 'neutral';
    }
}

export default function StaffLegacyMediaIndexPage({
    artifacts,
    summary,
    pagination,
    filters,
    filterOptions,
    canBrowseRoster,
}: StaffLegacyMediaIndexPageProps) {
    const [search, setSearch] = useState(filters.search);
    const [category, setCategory] = useState(filters.category);
    const [disposition, setDisposition] = useState(filters.disposition);
    const [batch, setBatch] = useState(filters.batch);

    const handleFilterSubmit = (event: FormEvent) => {
        event.preventDefault();

        const query: Record<string, string> = {};

        if (search.trim() !== '') {
            query.search = search.trim();
        }

        if (category !== 'all') {
            query.category = category;
        }

        if (disposition !== 'all') {
            query.disposition = disposition;
        }

        if (batch !== 'all') {
            query.batch = batch;
        }

        router.get(mediaIndex.url({ query }), {}, { preserveState: true });
    };

    const handleResetFilters = () => {
        setSearch('');
        setCategory('all');
        setDisposition('all');
        setBatch('all');
        router.get(mediaIndex.url());
    };

    return (
        <StaffWorkspaceLayout
            title="Legacy Media Provenance"
            description="Inspect recovered private originals, missing originals, historical read-only GIFs, and restricted custody dispositions across proofs, portraits, and candidate media."
            width="wide"
        >
            <Head title="Legacy Media Provenance" />

            <MigrationReconciliationNav />

            <Alert>
                <ShieldCheck className="size-4" aria-hidden="true" />
                <AlertTitle>
                    Private Custody, Read-Only Historical GIFs, and Unmatched
                    Restrictions
                </AlertTitle>
                <AlertDescription>
                    Recovered originals are stored exclusively on private
                    storage with source, owner, SHA-256 integrity, and basename
                    version verification before retrieval. Historical GIFs are
                    preserved read-only without changing live upload rules.
                    Missing, wrong-owner, conflicting, corrupt, and unbound
                    files remain restricted until matched without fabricating
                    payments or candidates.
                </AlertDescription>
            </Alert>

            <section
                aria-label="Legacy media disposition summary"
                data-testid="legacy-media-summary"
                className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
            >
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Recovered Originals</CardDescription>
                        <CardTitle
                            as="h2"
                            className="text-2xl tabular-nums"
                            data-testid="media-summary-recovered"
                        >
                            {summary.recovered}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Historical GIFs: {summary.historicalGifs} · Versioned
                        basenames (v2+): {summary.versionedCollisions}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Archived Unbound (Restricted)
                        </CardDescription>
                        <CardTitle
                            as="h2"
                            className="text-2xl tabular-nums"
                            data-testid="media-summary-unbound"
                        >
                            {summary.unbound}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Archived privately without fabricating payments or
                        candidates.
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Absent Originals</CardDescription>
                        <CardTitle
                            as="h2"
                            className="text-2xl tabular-nums"
                            data-testid="media-summary-absent"
                        >
                            {summary.absentOriginal}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Missing source binaries tracked separately from
                        recovered files.
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Owner / Integrity Holds
                        </CardDescription>
                        <CardTitle
                            as="h2"
                            className="text-2xl tabular-nums"
                            data-testid="media-summary-holds"
                        >
                            {summary.wrongOwner +
                                summary.conflictingOwner +
                                summary.corruptPayload}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Wrong owner: {summary.wrongOwner} · Conflicting:{' '}
                        {summary.conflictingOwner} · Corrupt:{' '}
                        {summary.corruptPayload}
                    </CardContent>
                </Card>
            </section>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Filter Media Inventory
                    </CardTitle>
                    <CardDescription>
                        Filter recovered and restricted media records by
                        category, disposition, batch, or provenance reference.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={handleFilterSubmit}
                        className="grid gap-3 md:grid-cols-5"
                    >
                        <div className="space-y-1.5 md:col-span-2">
                            <Label htmlFor="media-search">
                                Search entry, filename, or owner ref
                            </Label>
                            <Input
                                id="media-search"
                                name="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="e.g. receipt.png, 5001, gif…"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="media-category">Category</Label>
                            <NativeSelect
                                id="media-category"
                                name="category"
                                value={category}
                                onChange={(event) =>
                                    setCategory(event.target.value)
                                }
                            >
                                <option value="all">All categories</option>
                                {filterOptions.categories.map((option) => (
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
                            <Label htmlFor="media-disposition">
                                Disposition
                            </Label>
                            <NativeSelect
                                id="media-disposition"
                                name="disposition"
                                value={disposition}
                                onChange={(event) =>
                                    setDisposition(event.target.value)
                                }
                            >
                                <option value="all">All dispositions</option>
                                {filterOptions.dispositions.map((option) => (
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
                            <Label htmlFor="media-batch">Staged Batch</Label>
                            <NativeSelect
                                id="media-batch"
                                name="batch"
                                value={batch}
                                onChange={(event) =>
                                    setBatch(event.target.value)
                                }
                            >
                                <option value="all">All batches</option>
                                {filterOptions.batches.map((batchOption) => (
                                    <option
                                        key={batchOption.id}
                                        value={batchOption.id}
                                    >
                                        #{batchOption.id} ·{' '}
                                        {batchOption.datasetId}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 md:col-span-5">
                            <Button type="submit" size="sm">
                                Apply filters
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={handleResetFilters}
                            >
                                Reset
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Media Provenance Records ({pagination.total})
                    </CardTitle>
                    <CardDescription>
                        Select any record to inspect full source provenance,
                        SHA-256 verification, version history, and authorized
                        private retrieval eligibility.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {artifacts.length === 0 ? (
                        <div className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No legacy media provenance records match the current
                            filters. Run the guarded{' '}
                            <code translate="no">
                                acms:recover-legacy-media
                            </code>{' '}
                            CLI with an authorized synthetic manifest to
                            populate recovery records.
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table data-testid="legacy-media-table">
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            Entry &amp; Basename
                                        </TableHead>
                                        <TableHead>Category</TableHead>
                                        <TableHead>Disposition</TableHead>
                                        <TableHead>Verified Owner</TableHead>
                                        <TableHead>Format &amp; Hash</TableHead>
                                        <TableHead className="text-right">
                                            Action
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {artifacts.map((artifact) => (
                                        <TableRow
                                            key={artifact.id}
                                            data-testid={`media-row-${artifact.manifestEntryKey}`}
                                        >
                                            <TableCell className="min-w-0">
                                                <div className="space-y-1">
                                                    <p
                                                        className="font-mono text-xs font-medium break-all text-foreground"
                                                        translate="no"
                                                    >
                                                        {
                                                            artifact.manifestEntryKey
                                                        }
                                                    </p>
                                                    <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                                        <FileImage
                                                            className="size-3.5 shrink-0"
                                                            aria-hidden="true"
                                                        />
                                                        <span translate="no">
                                                            {
                                                                artifact.originalBasename
                                                            }
                                                        </span>
                                                        <Badge
                                                            variant="outline"
                                                            className="tabular-nums"
                                                        >
                                                            v
                                                            {
                                                                artifact.contentVersion
                                                            }
                                                        </Badge>
                                                        {artifact.isHistoricalGif ? (
                                                            <Badge variant="secondary">
                                                                Historical GIF
                                                                (Read-Only)
                                                            </Badge>
                                                        ) : null}
                                                    </div>
                                                </div>
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                <Badge variant="outline">
                                                    {
                                                        artifact.mediaCategoryLabel
                                                    }
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                <div className="space-y-1">
                                                    <StatusBadge
                                                        role={dispositionRole(
                                                            artifact.disposition,
                                                        )}
                                                    >
                                                        {
                                                            artifact.dispositionLabel
                                                        }
                                                    </StatusBadge>
                                                    {artifact.isRestricted ? (
                                                        <p className="flex items-center gap-1 text-xs text-muted-foreground">
                                                            <Lock
                                                                className="size-3 shrink-0"
                                                                aria-hidden="true"
                                                            />
                                                            Restricted custody
                                                        </p>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {artifact.ownerMemberId &&
                                                artifact.ownerMemberName ? (
                                                    <div className="space-y-0.5 text-xs">
                                                        {canBrowseRoster ? (
                                                            <Link
                                                                href={memberShow.url(
                                                                    artifact.ownerMemberId,
                                                                )}
                                                                className="font-medium text-foreground underline-offset-2 hover:underline"
                                                            >
                                                                {
                                                                    artifact.ownerMemberName
                                                                }
                                                            </Link>
                                                        ) : (
                                                            <span className="font-medium text-foreground">
                                                                {
                                                                    artifact.ownerMemberName
                                                                }
                                                            </span>
                                                        )}
                                                        <p className="text-muted-foreground">
                                                            Legacy ref:{' '}
                                                            <span translate="no">
                                                                {artifact.claimedOwnerLegacyRef ??
                                                                    '—'}
                                                            </span>
                                                        </p>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        Unverified (claimed:{' '}
                                                        <span translate="no">
                                                            {artifact.claimedOwnerLegacyRef ??
                                                                'none'}
                                                        </span>
                                                        )
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {artifact.detectedMimeType ? (
                                                    <div className="space-y-0.5">
                                                        <p translate="no">
                                                            {
                                                                artifact.detectedMimeType
                                                            }
                                                            {artifact.sizeBytes !==
                                                            null
                                                                ? ` · ${formatFileSizeNbsp(artifact.sizeBytes)}`
                                                                : ''}
                                                        </p>
                                                        {artifact.actualSha256Short ? (
                                                            <p
                                                                className="font-mono text-muted-foreground"
                                                                translate="no"
                                                            >
                                                                {
                                                                    artifact.actualSha256Short
                                                                }
                                                                …
                                                            </p>
                                                        ) : null}
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        No stored binary
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right whitespace-nowrap">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={mediaShow.url(
                                                            artifact.id,
                                                        )}
                                                    >
                                                        Inspect provenance
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}

                    <PaginationBar
                        pagination={pagination}
                        ariaLabel="Legacy media provenance pagination"
                    />
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
