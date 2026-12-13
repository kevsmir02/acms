import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Archive,
    Award,
    Download,
    Plus,
    Search,
    ShieldAlert,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { PaginationBar } from '@/components/pagination-bar';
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
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatDateOnly, formatManilaDateTime } from '@/lib/format';
import {
    create as createCogsCertificate,
    index as cogsCertificatesIndex,
} from '@/routes/staff/cogs/certificates';
import { index as historicalCogsIndex } from '@/routes/staff/cogs/historical';
import type { StaffCogsCertificateIndexProps } from '@/types/cogs';

export default function StaffCogsCertificatesIndexPage({
    certificates,
    summaryCounts,
    pagination,
    filters,
    fiscalYearOptions,
    authorityLimitsNotice,
}: StaffCogsCertificateIndexProps) {
    const { auth } = usePage().props;
    const canIssue = auth.account?.canIssueCogsCertificates ?? false;

    const [search, setSearch] = useState(filters.search);
    const [releaseStatus, setReleaseStatus] = useState(filters.releaseStatus);
    const [lifecycleStatus, setLifecycleStatus] = useState(
        filters.lifecycleStatus,
    );
    const [fiscalYearId, setFiscalYearId] = useState(filters.fiscalYearId);

    function applyFilters(next: {
        search: string;
        releaseStatus: string;
        lifecycleStatus: string;
        fiscalYearId: string;
    }) {
        const query: Record<string, string> = {};

        if (next.search.trim() !== '') {
            query.search = next.search.trim();
        }

        if (next.releaseStatus !== 'all') {
            query.release_status = next.releaseStatus;
        }

        if (next.lifecycleStatus !== 'all') {
            query.lifecycle_status = next.lifecycleStatus;
        }

        if (next.fiscalYearId !== 'all') {
            query.fiscal_year_id = next.fiscalYearId;
        }

        router.get(cogsCertificatesIndex.url(), query, {
            preserveScroll: true,
            replace: true,
        });
    }

    function handleSearchSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        applyFilters({
            search,
            releaseStatus,
            lifecycleStatus,
            fiscalYearId,
        });
    }

    return (
        <StaffWorkspaceLayout
            title="COGS Certificates"
            description="Preserved Certificate of Good Standing issuances, verified synthetic specimen PDFs, and explicit Member Portal release authorizations."
            width="wide"
            actions={
                <>
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="min-h-11 lg:min-h-9"
                    >
                        <Link href={historicalCogsIndex.url()}>
                            <Archive className="size-4" aria-hidden="true" />
                            Historical COGS
                        </Link>
                    </Button>
                    {canIssue ? (
                        <Button
                            asChild
                            size="sm"
                            className="min-h-11 lg:min-h-9"
                        >
                            <Link href={createCogsCertificate.url()}>
                                <Plus className="size-4" aria-hidden="true" />
                                Issue COGS
                            </Link>
                        </Button>
                    ) : null}
                </>
            }
        >
            <Head title="COGS Certificates" />

            <Alert>
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>
                    Synthetic Specimen &amp; Policy Holds (ART-03 / GATE-03 /
                    GATE-06)
                </AlertTitle>
                <AlertDescription>{authorityLimitsNotice}</AlertDescription>
            </Alert>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Total Preserved</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.totalIssued}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Awaiting Release Authorization
                        </CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.awaitingRelease}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Released to Member Portal
                        </CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.released}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Superseded / Withdrawn
                        </CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.superseded + summaryCounts.withdrawn}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Filter Issued Certificates
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={handleSearchSubmit}
                        className="grid grid-cols-1 gap-4 md:grid-cols-5"
                    >
                        <div className="space-y-1.5 md:col-span-2">
                            <Label htmlFor="cogs-certificates-search">
                                Search control number, member, PMA, or PRC
                            </Label>
                            <div className="flex gap-2">
                                <Input
                                    id="cogs-certificates-search"
                                    name="search"
                                    type="search"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="PMA-CN-2026-… or Santos…"
                                    className="min-h-11 lg:min-h-9"
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    className="min-h-11 shrink-0 lg:min-h-9"
                                >
                                    <Search
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Search
                                </Button>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="cogs-certificates-release-status">
                                Release status
                            </Label>
                            <NativeSelect
                                id="cogs-certificates-release-status"
                                name="release_status"
                                value={releaseStatus}
                                onChange={(event) => {
                                    const nextStatus = event.target.value;
                                    setReleaseStatus(nextStatus);
                                    applyFilters({
                                        search,
                                        releaseStatus: nextStatus,
                                        lifecycleStatus,
                                        fiscalYearId,
                                    });
                                }}
                                className="min-h-11 lg:min-h-9"
                            >
                                <option value="all">All statuses</option>
                                <option value="unreleased">
                                    Awaiting release
                                </option>
                                <option value="released">Released</option>
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="cogs-certificates-lifecycle-status">
                                Lifecycle status
                            </Label>
                            <NativeSelect
                                id="cogs-certificates-lifecycle-status"
                                name="lifecycle_status"
                                value={lifecycleStatus}
                                onChange={(event) => {
                                    const nextLifecycle = event.target.value;
                                    setLifecycleStatus(nextLifecycle);
                                    applyFilters({
                                        search,
                                        releaseStatus,
                                        lifecycleStatus: nextLifecycle,
                                        fiscalYearId,
                                    });
                                }}
                                className="min-h-11 lg:min-h-9"
                            >
                                <option value="all">All versions</option>
                                <option value="current">Current active</option>
                                <option value="replaced">
                                    Superseded (Replaced)
                                </option>
                                <option value="withdrawn">Withdrawn</option>
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="cogs-certificates-fiscal-year">
                                Fiscal year
                            </Label>
                            <NativeSelect
                                id="cogs-certificates-fiscal-year"
                                name="fiscal_year_id"
                                value={fiscalYearId}
                                onChange={(event) => {
                                    const nextFy = event.target.value;
                                    setFiscalYearId(nextFy);
                                    applyFilters({
                                        search,
                                        releaseStatus,
                                        lifecycleStatus,
                                        fiscalYearId: nextFy,
                                    });
                                }}
                                className="min-h-11 lg:min-h-9"
                            >
                                <option value="all">All fiscal years</option>
                                {fiscalYearOptions.map((fy) => (
                                    <option key={fy.id} value={fy.id}>
                                        {fy.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <Award className="size-5 shrink-0" aria-hidden="true" />
                        Preserved COGS Registry
                    </CardTitle>
                    <CardDescription>
                        Every issued certificate preserves its verified private
                        PDF and Q19 eligibility basis immutably.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {certificates.length === 0 ? (
                        <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No issued COGS certificates match the current
                            filters.
                        </div>
                    ) : (
                        <ul className="divide-y divide-border">
                            {certificates.map((certificate) => (
                                <li
                                    key={certificate.id}
                                    className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 lg:flex-row lg:items-center lg:justify-between"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={certificate.detailUrl}
                                                translate="no"
                                                className="font-mono text-sm font-semibold text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {
                                                    certificate.controlNumberLiteral
                                                }
                                            </Link>
                                            <StatusBadge role="neutral">
                                                v{certificate.versionNumber}
                                            </StatusBadge>
                                            {certificate.lifecycleStatus ===
                                            'replaced' ? (
                                                <StatusBadge role="warning">
                                                    {
                                                        certificate.lifecycleStatusLabel
                                                    }
                                                </StatusBadge>
                                            ) : certificate.lifecycleStatus ===
                                              'withdrawn' ? (
                                                <StatusBadge role="danger">
                                                    {
                                                        certificate.lifecycleStatusLabel
                                                    }
                                                </StatusBadge>
                                            ) : (
                                                <StatusBadge
                                                    role={
                                                        certificate.isReleased
                                                            ? 'success'
                                                            : 'warning'
                                                    }
                                                >
                                                    {
                                                        certificate.releaseStatusLabel
                                                    }
                                                </StatusBadge>
                                            )}
                                        </div>

                                        <p className="text-sm font-medium text-foreground">
                                            {certificate.member.fullName} ·{' '}
                                            {certificate.fiscalYear.label}
                                            {certificate.replacesControlNumberLiteral ? (
                                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                    Replaces{' '}
                                                    <span
                                                        translate="no"
                                                        className="font-mono"
                                                    >
                                                        {
                                                            certificate.replacesControlNumberLiteral
                                                        }
                                                    </span>
                                                </span>
                                            ) : null}
                                        </p>
                                        <p className="text-xs text-muted-foreground tabular-nums">
                                            Certificate date:{' '}
                                            {formatDateOnly(
                                                certificate.certificateDate,
                                            )}{' '}
                                            · Valid until:{' '}
                                            {formatDateOnly(
                                                certificate.expiresOn,
                                            )}{' '}
                                            · Issued:{' '}
                                            {formatManilaDateTime(
                                                certificate.issuedAtUtc,
                                            )}
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="min-h-11 lg:min-h-9"
                                        >
                                            <Link href={certificate.detailUrl}>
                                                View details
                                            </Link>
                                        </Button>
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="min-h-11 lg:min-h-9"
                                        >
                                            <a href={certificate.downloadUrl}>
                                                <Download
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                Preserved PDF
                                            </a>
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}

                    <PaginationBar
                        pagination={pagination}
                        ariaLabel="COGS certificates pagination"
                    />
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
