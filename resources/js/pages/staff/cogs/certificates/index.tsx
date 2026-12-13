import { Head, Link, router, usePage } from '@inertiajs/react';
import { Archive, Award, Download, Plus } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    FilterToolbar,
    SearchFilterInput,
    filterControlClass,
} from '@/components/filter-toolbar';
import { MetricStrip } from '@/components/metric-strip';
import { PaginationBar } from '@/components/pagination-bar';
import { CertificateLifecycleBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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

    useEffect(() => {
        setSearch(filters.search);
        setReleaseStatus(filters.releaseStatus);
        setLifecycleStatus(filters.lifecycleStatus);
        setFiscalYearId(filters.fiscalYearId);
    }, [
        filters.search,
        filters.releaseStatus,
        filters.lifecycleStatus,
        filters.fiscalYearId,
    ]);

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

    const activeFilterLabels: string[] = [];

    if (filters.search !== '') {
        activeFilterLabels.push(`Search: “${filters.search}”`);
    }

    if (filters.releaseStatus !== 'all') {
        activeFilterLabels.push(
            `Release: ${filters.releaseStatus === 'released' ? 'Released' : 'Awaiting release'}`,
        );
    }

    if (filters.lifecycleStatus !== 'all') {
        const lifecycleLabels: Record<string, string> = {
            current: 'Current active',
            replaced: 'Superseded (Replaced)',
            withdrawn: 'Withdrawn',
        };
        activeFilterLabels.push(
            `Lifecycle: ${lifecycleLabels[filters.lifecycleStatus] ?? filters.lifecycleStatus}`,
        );
    }

    if (filters.fiscalYearId !== 'all') {
        const matchedFy = fiscalYearOptions.find(
            (fy) => String(fy.id) === String(filters.fiscalYearId),
        );
        activeFilterLabels.push(
            `Fiscal year: ${matchedFy?.label ?? filters.fiscalYearId}`,
        );
    }

    const activeFilterCount = activeFilterLabels.length;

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
            mobilePrimaryAction={
                canIssue ? (
                    <Button asChild size="lg">
                        <Link href={createCogsCertificate.url()}>
                            <Plus className="size-4" aria-hidden="true" />
                            Issue COGS
                        </Link>
                    </Button>
                ) : undefined
            }
            mobileOverflowActions={[
                {
                    label: 'Historical COGS',
                    href: historicalCogsIndex.url(),
                },
            ]}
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
                <FilterToolbar
                    onSubmit={handleSearchSubmit}
                    ariaLabel="Search and filter COGS certificates"
                    activeFilterCount={activeFilterCount}
                    activeFilterLabels={activeFilterLabels}
                    clearHref={cogsCertificatesIndex.url()}
                    summary={
                        pagination.total > 0
                            ? `Showing ${pagination.from ?? 0}–${pagination.to ?? 0} of ${pagination.total} ${pagination.total === 1 ? 'certificate' : 'certificates'}`
                            : undefined
                    }
                    search={
                        <div>
                            <Label
                                htmlFor="cogs-certificates-search"
                                className="sr-only"
                            >
                                Search control number, member, PMA, or PRC
                            </Label>
                            <SearchFilterInput
                                id="cogs-certificates-search"
                                name="search"
                                type="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="PMA-CN-2026-… or Santos…"
                                active={filters.search !== ''}
                            />
                        </div>
                    }
                    filters={
                        <>
                            <div>
                                <Label
                                    htmlFor="cogs-certificates-release-status"
                                    className="sr-only"
                                >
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
                                    wrapperClassName="w-[170px]"
                                    className={filterControlClass(
                                        filters.releaseStatus !== 'all',
                                    )}
                                >
                                    <option value="all">All statuses</option>
                                    <option value="unreleased">
                                        Awaiting release
                                    </option>
                                    <option value="released">Released</option>
                                </NativeSelect>
                            </div>

                            <div>
                                <Label
                                    htmlFor="cogs-certificates-lifecycle-status"
                                    className="sr-only"
                                >
                                    Lifecycle status
                                </Label>
                                <NativeSelect
                                    id="cogs-certificates-lifecycle-status"
                                    name="lifecycle_status"
                                    value={lifecycleStatus}
                                    onChange={(event) => {
                                        const nextLifecycle =
                                            event.target.value;
                                        setLifecycleStatus(nextLifecycle);
                                        applyFilters({
                                            search,
                                            releaseStatus,
                                            lifecycleStatus: nextLifecycle,
                                            fiscalYearId,
                                        });
                                    }}
                                    wrapperClassName="w-[185px]"
                                    className={filterControlClass(
                                        filters.lifecycleStatus !== 'all',
                                    )}
                                >
                                    <option value="all">All versions</option>
                                    <option value="current">
                                        Current active
                                    </option>
                                    <option value="replaced">
                                        Superseded (Replaced)
                                    </option>
                                    <option value="withdrawn">Withdrawn</option>
                                </NativeSelect>
                            </div>

                            <div>
                                <Label
                                    htmlFor="cogs-certificates-fiscal-year"
                                    className="sr-only"
                                >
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
                                    wrapperClassName="w-[175px]"
                                    className={filterControlClass(
                                        filters.fiscalYearId !== 'all',
                                    )}
                                >
                                    <option value="all">
                                        All fiscal years
                                    </option>
                                    {fiscalYearOptions.map((fy) => (
                                        <option key={fy.id} value={fy.id}>
                                            {fy.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </>
                    }
                    mobileFilters={
                        <>
                            <div className="space-y-1.5">
                                <Label htmlFor="cogs-certificates-release-status">
                                    Release status
                                </Label>
                                <NativeSelect
                                    id="cogs-certificates-release-status"
                                    name="release_status"
                                    value={releaseStatus}
                                    onChange={(event) =>
                                        setReleaseStatus(event.target.value)
                                    }
                                    className={filterControlClass(
                                        filters.releaseStatus !== 'all',
                                        'h-11',
                                    )}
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
                                    onChange={(event) =>
                                        setLifecycleStatus(event.target.value)
                                    }
                                    className={filterControlClass(
                                        filters.lifecycleStatus !== 'all',
                                        'h-11',
                                    )}
                                >
                                    <option value="all">All versions</option>
                                    <option value="current">
                                        Current active
                                    </option>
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
                                    onChange={(event) =>
                                        setFiscalYearId(event.target.value)
                                    }
                                    className={filterControlClass(
                                        filters.fiscalYearId !== 'all',
                                        'h-11',
                                    )}
                                >
                                    <option value="all">
                                        All fiscal years
                                    </option>
                                    {fiscalYearOptions.map((fy) => (
                                        <option key={fy.id} value={fy.id}>
                                            {fy.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </>
                    }
                />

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
                                            className="text-sm font-semibold text-primary underline underline-offset-[3px] hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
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
