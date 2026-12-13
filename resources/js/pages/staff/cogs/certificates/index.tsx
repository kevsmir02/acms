import { Head, Link, router, usePage } from '@inertiajs/react';
import { Archive, Award, Download, Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { MetricStrip } from '@/components/metric-strip';
import { PaginationBar } from '@/components/pagination-bar';
import { CertificateLifecycleBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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
                    <Button asChild variant="outline" size="sm">
                        <Link href={historicalCogsIndex.url()}>
                            <Archive className="size-4" aria-hidden="true" />
                            Historical COGS
                        </Link>
                    </Button>
                    {canIssue ? (
                        <Button asChild size="sm">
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

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    Synthetic Specimen &amp; Policy Holds (ART-03 / GATE-03 /
                    GATE-06)
                </AlertTitle>
                <AlertDescription>{authorityLimitsNotice}</AlertDescription>
            </Alert>

            <MetricStrip
                items={[
                    {
                        label: 'Total Preserved',
                        value: summaryCounts.totalIssued,
                    },
                    {
                        label: 'Awaiting Release Authorization',
                        value: summaryCounts.awaitingRelease,
                    },
                    {
                        label: 'Released to Member Portal',
                        value: summaryCounts.released,
                    },
                    {
                        label: 'Superseded / Withdrawn',
                        value:
                            summaryCounts.superseded + summaryCounts.withdrawn,
                    },
                ]}
            />

            <Card className="overflow-hidden">
                <form
                    onSubmit={handleSearchSubmit}
                    className="grid grid-cols-1 gap-3 border-b border-border bg-sunken px-4 py-3 md:grid-cols-5 md:items-end"
                >
                    <div className="space-y-1 md:col-span-2">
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
                            />
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                className="shrink-0"
                            >
                                <Search className="size-4" aria-hidden="true" />
                                Search
                            </Button>
                        </div>
                    </div>

                    <div className="space-y-1">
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
                        >
                            <option value="all">All statuses</option>
                            <option value="unreleased">Awaiting release</option>
                            <option value="released">Released</option>
                        </NativeSelect>
                    </div>

                    <div className="space-y-1">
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
                        >
                            <option value="all">All versions</option>
                            <option value="current">Current active</option>
                            <option value="replaced">
                                Superseded (Replaced)
                            </option>
                            <option value="withdrawn">Withdrawn</option>
                        </NativeSelect>
                    </div>

                    <div className="space-y-1">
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

                {certificates.length === 0 ? (
                    <EmptyState
                        icon={Award}
                        title="No issued COGS certificates match the current filters"
                        description="Every issued certificate preserves its verified private PDF and Q19 eligibility basis immutably."
                    />
                ) : (
                    <ul className="divide-y divide-border">
                        {certificates.map((certificate) => (
                            <li
                                key={certificate.id}
                                className="flex flex-col gap-3 px-4 py-3.5 transition-colors hover:bg-sunken/60 lg:flex-row lg:items-center lg:justify-between"
                            >
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <Link
                                            href={certificate.detailUrl}
                                            data-identifier=""
                                            translate="no"
                                            className="text-sm font-semibold text-foreground underline-offset-[3px] hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            {certificate.controlNumberLiteral}
                                        </Link>
                                        <Badge variant="outline">
                                            v{certificate.versionNumber}
                                        </Badge>
                                        {certificate.lifecycleStatus ===
                                        'replaced' ? (
                                            <CertificateLifecycleBadge
                                                status="replaced"
                                                label={
                                                    certificate.lifecycleStatusLabel
                                                }
                                            />
                                        ) : certificate.lifecycleStatus ===
                                          'withdrawn' ? (
                                            <CertificateLifecycleBadge
                                                status="withdrawn"
                                                label={
                                                    certificate.lifecycleStatusLabel
                                                }
                                            />
                                        ) : (
                                            <CertificateLifecycleBadge
                                                status={
                                                    certificate.isReleased
                                                        ? 'released'
                                                        : 'awaiting_release'
                                                }
                                                label={
                                                    certificate.releaseStatusLabel
                                                }
                                            />
                                        )}
                                    </div>

                                    <p className="text-sm font-medium text-foreground">
                                        {certificate.member.fullName} ·{' '}
                                        {certificate.fiscalYear.label}
                                        {certificate.replacesControlNumberLiteral ? (
                                            <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                Replaces{' '}
                                                <span
                                                    data-identifier=""
                                                    translate="no"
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
                                        {formatDateOnly(certificate.expiresOn)}{' '}
                                        · Issued:{' '}
                                        {formatManilaDateTime(
                                            certificate.issuedAtUtc,
                                        )}
                                    </p>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={certificate.detailUrl}>
                                            View details
                                        </Link>
                                    </Button>
                                    <Button asChild variant="outline" size="sm">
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
            </Card>
        </StaffWorkspaceLayout>
    );
}
