import { Head, Link, router } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import {
    CogsFindingStateBadge,
    CogsOverallStatusBadge,
    MemberStandingBadge,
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
import {
    index as staffCogsEligibilityIndex,
    show as staffCogsEligibilityShow,
} from '@/routes/staff/cogs/eligibility';
import type { StaffCogsEligibilityIndexProps } from '@/types/cogs';

const CHECK_SHORT_LABELS: Record<string, string> = {
    member_standing: 'Standing',
    period_dues: 'Period Dues',
    older_arrears: 'Arrears',
    approved_payment_proofs: 'Proofs',
    verified_prc_licence: 'PRC Licence',
};

export default function StaffCogsEligibilityIndexPage({
    fiscalYearOptions,
    selectedFiscalYear,
    rows,
    summary,
    filters,
    authorityLimitsNotice,
}: StaffCogsEligibilityIndexProps) {
    const isDesktopOrPrint = useIsDesktopOrPrint();
    const [fiscalYear, setFiscalYear] = useState(filters.fiscalYear ?? '');
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);

    useEffect(() => {
        setFiscalYear(filters.fiscalYear ?? '');
        setSearch(filters.search);
        setStatus(filters.status);
    }, [filters.fiscalYear, filters.search, filters.status]);

    const hasActiveFilters = filters.search !== '' || filters.status !== 'all';

    function buildQuery(next: {
        fiscalYear: string;
        search: string;
        status: string;
    }): Record<string, string> {
        const query: Record<string, string> = {};

        if (next.fiscalYear !== '') {
            query.fiscal_year = next.fiscalYear;
        }

        const trimmedSearch = next.search.trim();
        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (next.status !== '' && next.status !== 'all') {
            query.status = next.status;
        }

        return query;
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            staffCogsEligibilityIndex.url(),
            buildQuery({ fiscalYear, search, status }),
            {
                preserveState: true,
                replace: true,
            },
        );
    }

    function handleResetFilters() {
        setSearch('');
        setStatus('all');
        router.get(
            staffCogsEligibilityIndex.url(),
            fiscalYear !== '' ? { fiscal_year: fiscalYear } : {},
            { replace: true },
        );
    }

    function detailUrl(memberId: string): string {
        return selectedFiscalYear !== null
            ? staffCogsEligibilityShow.url(memberId, {
                  query: { fiscal_year: selectedFiscalYear.id },
              })
            : staffCogsEligibilityShow.url(memberId);
    }

    return (
        <StaffWorkspaceLayout
            title="COGS Eligibility"
            description="Live attributable eligibility evaluation across Member standing, target fiscal period dues, older arrears, approved payment proofs, and verified PRC licence evidence."
            width="wide"
        >
            <Head title="COGS Eligibility" />

            <Alert>
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>Authority Limits (GATE-03)</AlertTitle>
                <AlertDescription>{authorityLimitsNotice}</AlertDescription>
            </Alert>

            {selectedFiscalYear === null ? (
                <Card>
                    <CardHeader>
                        <CardTitle>No Fiscal Years Configured</CardTitle>
                        <CardDescription>
                            Create a fiscal year under Finance Setup before
                            evaluating member COGS eligibility.
                        </CardDescription>
                    </CardHeader>
                </Card>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <Card>
                            <CardHeader className="pb-2">
                                <CardDescription>Evaluated</CardDescription>
                                <CardTitle className="text-2xl tabular-nums">
                                    {summary.total}
                                </CardTitle>
                            </CardHeader>
                        </Card>
                        <Card>
                            <CardHeader className="pb-2">
                                <CardDescription>
                                    Eligible (All satisfied)
                                </CardDescription>
                                <CardTitle className="text-2xl text-[var(--status-success-text)] tabular-nums">
                                    {summary.cleared}
                                </CardTitle>
                            </CardHeader>
                        </Card>
                        <Card>
                            <CardHeader className="pb-2">
                                <CardDescription>
                                    Requires review
                                </CardDescription>
                                <CardTitle className="text-2xl text-[var(--status-warning-text)] tabular-nums">
                                    {summary.requiresReview}
                                </CardTitle>
                            </CardHeader>
                        </Card>
                        <Card>
                            <CardHeader className="pb-2">
                                <CardDescription>Not eligible</CardDescription>
                                <CardTitle className="text-2xl text-[var(--status-danger-text)] tabular-nums">
                                    {summary.notEligible}
                                </CardTitle>
                            </CardHeader>
                        </Card>
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Filter Eligibility Evaluation
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleSubmit}
                                className="grid grid-cols-1 gap-4 md:grid-cols-4 md:items-end"
                            >
                                <div className="space-y-1.5">
                                    <Label htmlFor="cogs-filter-fiscal-year">
                                        Fiscal year
                                    </Label>
                                    <NativeSelect
                                        id="cogs-filter-fiscal-year"
                                        name="fiscal_year"
                                        value={fiscalYear}
                                        onChange={(event) =>
                                            setFiscalYear(event.target.value)
                                        }
                                        className="min-h-11 lg:min-h-9"
                                    >
                                        {fiscalYearOptions.map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="cogs-filter-search">
                                        Search member
                                    </Label>
                                    <Input
                                        id="cogs-filter-search"
                                        name="search"
                                        type="search"
                                        value={search}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                        placeholder="Name, PMA #, or PRC #…"
                                        className="min-h-11 lg:min-h-9"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="cogs-filter-status">
                                        Eligibility status
                                    </Label>
                                    <NativeSelect
                                        id="cogs-filter-status"
                                        name="status"
                                        value={status}
                                        onChange={(event) =>
                                            setStatus(event.target.value)
                                        }
                                        className="min-h-11 lg:min-h-9"
                                    >
                                        <option value="all">
                                            All statuses
                                        </option>
                                        <option value="cleared">
                                            Eligible (All checks satisfied)
                                        </option>
                                        <option value="requires_review">
                                            Requires staff review
                                        </option>
                                        <option value="not_eligible">
                                            Not eligible
                                        </option>
                                    </NativeSelect>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        className="min-h-11 flex-1 lg:min-h-9"
                                    >
                                        Apply filters
                                    </Button>
                                    {hasActiveFilters ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={handleResetFilters}
                                            className="min-h-11 lg:min-h-9"
                                        >
                                            Clear
                                        </Button>
                                    ) : null}
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Member Findings for {selectedFiscalYear.label}
                            </CardTitle>
                            <CardDescription>
                                Select any Member to inspect attributable
                                findings and PRC licence verification history.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {rows.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    No members match the current filter
                                    selection.
                                </p>
                            ) : isDesktopOrPrint ? (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Member</TableHead>
                                            <TableHead>Overall</TableHead>
                                            <TableHead>Standing</TableHead>
                                            <TableHead>Period Dues</TableHead>
                                            <TableHead>Older Arrears</TableHead>
                                            <TableHead>
                                                Payment Proofs
                                            </TableHead>
                                            <TableHead>Verified PRC</TableHead>
                                            <TableHead className="text-right">
                                                Details
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row) => {
                                            const findingsMap = new Map(
                                                row.findings.map((f) => [
                                                    f.code,
                                                    f,
                                                ]),
                                            );

                                            return (
                                                <TableRow key={row.member.id}>
                                                    <TableCell>
                                                        <div className="space-y-0.5">
                                                            <Link
                                                                href={detailUrl(
                                                                    row.member
                                                                        .id,
                                                                )}
                                                                className="font-medium text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                            >
                                                                {
                                                                    row.member
                                                                        .fullName
                                                                }
                                                            </Link>
                                                            <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                                                <span>
                                                                    {
                                                                        row
                                                                            .member
                                                                            .membershipClassification
                                                                    }
                                                                </span>
                                                                {row.member
                                                                    .pmaNumber ? (
                                                                    <span translate="no">
                                                                        ·{' '}
                                                                        {
                                                                            row
                                                                                .member
                                                                                .pmaNumber
                                                                        }
                                                                    </span>
                                                                ) : null}
                                                            </div>
                                                        </div>
                                                    </TableCell>
                                                    <TableCell>
                                                        <CogsOverallStatusBadge
                                                            status={
                                                                row.overallStatus
                                                            }
                                                            label={
                                                                row.overallStatusLabel
                                                            }
                                                        />
                                                    </TableCell>
                                                    {[
                                                        'member_standing',
                                                        'period_dues',
                                                        'older_arrears',
                                                        'approved_payment_proofs',
                                                        'verified_prc_licence',
                                                    ].map((code) => {
                                                        const finding =
                                                            findingsMap.get(
                                                                code as
                                                                    | 'member_standing'
                                                                    | 'period_dues'
                                                                    | 'older_arrears'
                                                                    | 'approved_payment_proofs'
                                                                    | 'verified_prc_licence',
                                                            );

                                                        return (
                                                            <TableCell
                                                                key={code}
                                                            >
                                                                {finding ? (
                                                                    <CogsFindingStateBadge
                                                                        state={
                                                                            finding.state
                                                                        }
                                                                        label={
                                                                            finding.stateLabel
                                                                        }
                                                                    />
                                                                ) : null}
                                                            </TableCell>
                                                        );
                                                    })}
                                                    <TableCell className="text-right">
                                                        <Button
                                                            asChild
                                                            variant="outline"
                                                            size="sm"
                                                        >
                                                            <Link
                                                                href={detailUrl(
                                                                    row.member
                                                                        .id,
                                                                )}
                                                            >
                                                                Inspect
                                                            </Link>
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            ) : (
                                <div className="space-y-3">
                                    {rows.map((row) => (
                                        <div
                                            key={row.member.id}
                                            className="space-y-3 rounded-lg border border-border p-4"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="min-w-0 space-y-1">
                                                    <Link
                                                        href={detailUrl(
                                                            row.member.id,
                                                        )}
                                                        className="inline-flex min-h-11 items-center font-medium text-foreground hover:underline"
                                                    >
                                                        {row.member.fullName}
                                                    </Link>
                                                    <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                                        <MemberStandingBadge
                                                            standing={
                                                                row.member
                                                                    .standing
                                                            }
                                                        />
                                                        <span>
                                                            {
                                                                row.member
                                                                    .membershipClassification
                                                            }
                                                        </span>
                                                    </div>
                                                </div>
                                                <CogsOverallStatusBadge
                                                    status={row.overallStatus}
                                                    label={
                                                        row.overallStatusLabel
                                                    }
                                                />
                                            </div>

                                            <div className="flex flex-wrap gap-2">
                                                {row.findings.map((finding) => (
                                                    <div
                                                        key={finding.code}
                                                        className="inline-flex items-center gap-1.5 text-xs"
                                                    >
                                                        <span className="text-muted-foreground">
                                                            {CHECK_SHORT_LABELS[
                                                                finding.code
                                                            ] ?? finding.label}
                                                            :
                                                        </span>
                                                        <CogsFindingStateBadge
                                                            state={
                                                                finding.state
                                                            }
                                                            label={
                                                                finding.stateLabel
                                                            }
                                                        />
                                                    </div>
                                                ))}
                                            </div>

                                            <Button
                                                asChild
                                                variant="outline"
                                                className="min-h-11 w-full"
                                            >
                                                <Link
                                                    href={detailUrl(
                                                        row.member.id,
                                                    )}
                                                >
                                                    Inspect findings
                                                </Link>
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </>
            )}
        </StaffWorkspaceLayout>
    );
}
