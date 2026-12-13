import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect, useState } from 'react';
import { MemberStandingBadge } from '@/components/status-badge';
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
    create as createStaffMember,
    index as staffRosterIndex,
    show as showStaffMember,
} from '@/routes/staff/members';
import type {
    PaginationMeta,
    RosterFilterOptions,
    RosterFilters,
    RosterMember,
} from '@/types/member';

interface StaffMemberRosterPageProps {
    members: RosterMember[];
    pagination: PaginationMeta;
    filters: RosterFilters;
    filterOptions: RosterFilterOptions;
}

function formatRosterName(member: RosterMember): string {
    const givenNames = [member.firstName, member.middleName]
        .filter((part): part is string => part !== null && part.trim() !== '')
        .join(' ');

    return `${member.lastName}, ${givenNames}`;
}

function useIsDesktopOrPrint(): boolean {
    const [matches, setMatches] = useState<boolean>(() => {
        if (typeof window === 'undefined') {
            return true;
        }

        return window.matchMedia('(min-width: 768px), print').matches;
    });

    useEffect(() => {
        const mediaQuery = window.matchMedia('(min-width: 768px), print');
        const update = () => setMatches(mediaQuery.matches);

        update();
        mediaQuery.addEventListener('change', update);

        return () => mediaQuery.removeEventListener('change', update);
    }, []);

    return matches;
}

export default function StaffMemberRosterPage({
    members,
    pagination,
    filters,
    filterOptions,
}: StaffMemberRosterPageProps) {
    const { auth } = usePage().props;
    const canManageMembers = auth.account?.canManageMembers ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint();
    const [search, setSearch] = useState(filters.search);
    const [classification, setClassification] = useState(
        filters.classification ?? '',
    );
    const [designation, setDesignation] = useState(filters.designation ?? '');
    const [standing, setStanding] = useState(filters.standing ?? '');
    const viewMode = filters.view === 'comparison' ? 'comparison' : 'summary';
    const isComparisonView = viewMode === 'comparison';

    useEffect(() => {
        setSearch(filters.search);
        setClassification(filters.classification ?? '');
        setDesignation(filters.designation ?? '');
        setStanding(filters.standing ?? '');
    }, [
        filters.search,
        filters.classification,
        filters.designation,
        filters.standing,
    ]);

    const hasActiveFilters =
        filters.search !== '' ||
        filters.classification !== null ||
        filters.designation !== null ||
        filters.standing !== null;

    function buildFilterQuery(next: {
        search: string;
        classification: string | null;
        designation: string | null;
        standing: string | null;
        view?: 'summary' | 'comparison';
    }): Record<string, string> {
        const query: Record<string, string> = {};
        const trimmedSearch = next.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (next.classification !== null && next.classification !== '') {
            query.classification = next.classification;
        }

        if (next.designation !== null && next.designation !== '') {
            query.designation = next.designation;
        }

        if (next.standing !== null && next.standing !== '') {
            query.standing = next.standing;
        }

        const effectiveView = next.view ?? viewMode;

        if (effectiveView === 'comparison') {
            query.view = 'comparison';
        }

        return query;
    }

    function visitWithFilters(next: {
        search: string;
        classification: string;
        designation: string;
        standing: string;
        view?: 'summary' | 'comparison';
    }) {
        const query = buildFilterQuery(next);

        router.get(staffRosterIndex.url(), query, {
            preserveState: true,
            replace: true,
        });
    }

    function handleToggleViewMode(nextView: 'summary' | 'comparison') {
        visitWithFilters({
            search,
            classification,
            designation,
            standing,
            view: nextView,
        });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        visitWithFilters({ search, classification, designation, standing });
    }

    function handleClearFilters() {
        setSearch('');
        setClassification('');
        setDesignation('');
        setStanding('');
        router.get(staffRosterIndex.url(), {}, { replace: true });
    }

    const pageLinks =
        pagination.links.length > 2 ? pagination.links.slice(1, -1) : [];

    const memberDetailQuery = (() => {
        const query = buildFilterQuery(filters);

        if (pagination.currentPage > 1) {
            query.page = String(pagination.currentPage);
        }

        return Object.keys(query).length > 0 ? { query } : undefined;
    })();

    return (
        <StaffWorkspaceLayout
            title="Member Roster"
            description="Directory of society members ordered alphabetically by last name."
            width="wide"
            actions={
                canManageMembers ? (
                    <Button asChild size="sm">
                        <Link href={createStaffMember.url()}>
                            Enroll member
                        </Link>
                    </Button>
                ) : null
            }
        >
            <Head title="Member Roster" />

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">Society Members</CardTitle>
                    <CardDescription>
                        Search by name, PMA number, or PRC number, or filter by
                        membership classification, designation, or standing.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <form
                        onSubmit={handleSubmit}
                        role="search"
                        aria-label="Search and filter member roster"
                        className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/30 p-4 sm:grid-cols-12"
                    >
                        <div className="space-y-1.5 sm:col-span-4">
                            <Label htmlFor="roster-search">
                                Search members
                            </Label>
                            <Input
                                id="roster-search"
                                name="search"
                                type="search"
                                placeholder="Name, PMA number, or PRC number…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-1.5 sm:col-span-3">
                            <Label htmlFor="roster-classification">
                                Classification
                            </Label>
                            <NativeSelect
                                id="roster-classification"
                                name="classification"
                                value={classification}
                                onChange={(event) =>
                                    setClassification(event.target.value)
                                }
                            >
                                <option value="">All classifications</option>
                                {filterOptions.classifications.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.isActive
                                            ? option.name
                                            : `${option.name} (Inactive)`}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5 sm:col-span-3">
                            <Label htmlFor="roster-designation">
                                Designation
                            </Label>
                            <NativeSelect
                                id="roster-designation"
                                name="designation"
                                value={designation}
                                onChange={(event) =>
                                    setDesignation(event.target.value)
                                }
                            >
                                <option value="">All designations</option>
                                {filterOptions.designations.map((item) => (
                                    <option key={item} value={item}>
                                        {item}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5 sm:col-span-2">
                            <Label htmlFor="roster-standing">Standing</Label>
                            <NativeSelect
                                id="roster-standing"
                                name="standing"
                                value={standing}
                                onChange={(event) =>
                                    setStanding(event.target.value)
                                }
                            >
                                <option value="">All standings</option>
                                {filterOptions.standings.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2 sm:col-span-12">
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" size="sm">
                                    Apply filters
                                </Button>
                                {hasActiveFilters ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={handleClearFilters}
                                    >
                                        Clear filters
                                    </Button>
                                ) : null}
                            </div>
                            <div
                                role="group"
                                aria-label="Directory column view"
                                className="flex flex-wrap items-center gap-1.5"
                            >
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        !isComparisonView
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={!isComparisonView}
                                    onClick={() =>
                                        handleToggleViewMode('summary')
                                    }
                                >
                                    Summary view
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        isComparisonView ? 'default' : 'outline'
                                    }
                                    aria-pressed={isComparisonView}
                                    onClick={() =>
                                        handleToggleViewMode('comparison')
                                    }
                                >
                                    Comparison columns
                                </Button>
                            </div>
                        </div>
                    </form>

                    {isComparisonView ? (
                        <p
                            role="status"
                            className="rounded-md border bg-muted/40 px-3 py-2 text-xs text-muted-foreground"
                        >
                            Comparison view active: authorized directory contact
                            and licence columns are displayed on request. Switch
                            back to Summary view to minimize personal fields on
                            screen.
                        </p>
                    ) : null}

                    {pagination.total > 0 ? (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                            <p className="tabular-nums">
                                Showing {pagination.from ?? 0}–
                                {pagination.to ?? 0} of {pagination.total}{' '}
                                {pagination.total === 1 ? 'member' : 'members'}
                            </p>
                        </div>
                    ) : null}

                    {members.length === 0 ? (
                        pagination.total > 0 ? (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No members on this page
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    This page exceeds the available member
                                    results.
                                </p>
                                <div className="mt-4">
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={staffRosterIndex.url({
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
                                    No matching members found
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    No members match your current search or
                                    filter criteria.
                                </p>
                                <div className="mt-4">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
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
                                    No members in the roster
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    There are currently no member records
                                    available to browse.
                                </p>
                            </div>
                        )
                    ) : isDesktopOrPrint ? (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead scope="col">Name</TableHead>
                                        <TableHead scope="col">
                                            PMA Number
                                        </TableHead>
                                        {isComparisonView ? (
                                            <>
                                                <TableHead scope="col">
                                                    PRC Number
                                                </TableHead>
                                                <TableHead scope="col">
                                                    Licence Expiry
                                                </TableHead>
                                                <TableHead scope="col">
                                                    Field of Practice
                                                </TableHead>
                                                <TableHead scope="col">
                                                    Birthday
                                                </TableHead>
                                                <TableHead scope="col">
                                                    Contact Email
                                                </TableHead>
                                                <TableHead scope="col">
                                                    Phone
                                                </TableHead>
                                                <TableHead scope="col">
                                                    Mailing Address
                                                </TableHead>
                                            </>
                                        ) : null}
                                        <TableHead scope="col">
                                            Classification
                                        </TableHead>
                                        <TableHead scope="col">
                                            Standing
                                        </TableHead>
                                        <TableHead scope="col">
                                            Designations
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {members.map((member) => (
                                        <TableRow key={member.id}>
                                            <TableCell className="font-medium">
                                                <Link
                                                    href={showStaffMember.url(
                                                        member.id,
                                                        memberDetailQuery,
                                                    )}
                                                    className="inline-flex min-h-9 items-center rounded-sm text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    {formatRosterName(member)}
                                                </Link>
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="tabular-nums"
                                            >
                                                {member.pmaNumber ?? (
                                                    <span className="text-muted-foreground">
                                                        Not assigned
                                                    </span>
                                                )}
                                            </TableCell>
                                            {isComparisonView ? (
                                                <>
                                                    <TableCell
                                                        translate="no"
                                                        className="font-mono text-xs tabular-nums"
                                                    >
                                                        {member.prcNumber ??
                                                            '—'}
                                                    </TableCell>
                                                    <TableCell className="text-xs whitespace-nowrap tabular-nums">
                                                        {member.licenceExpiryDate ??
                                                            '—'}
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {member.fieldOfPractice ??
                                                            '—'}
                                                    </TableCell>
                                                    <TableCell className="text-xs whitespace-nowrap tabular-nums">
                                                        {member.birthDate ??
                                                            '—'}
                                                    </TableCell>
                                                    <TableCell
                                                        translate="no"
                                                        className="text-xs"
                                                    >
                                                        {member.contactEmail ??
                                                            '—'}
                                                    </TableCell>
                                                    <TableCell
                                                        translate="no"
                                                        className="text-xs whitespace-nowrap tabular-nums"
                                                    >
                                                        {member.phone ?? '—'}
                                                    </TableCell>
                                                    <TableCell className="max-w-56 text-xs whitespace-normal">
                                                        {member.mailingAddress ??
                                                            '—'}
                                                    </TableCell>
                                                </>
                                            ) : null}
                                            <TableCell>
                                                <Badge variant="secondary">
                                                    {
                                                        member.membershipClassification
                                                    }
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                <MemberStandingBadge
                                                    standing={member.standing}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                {member.designations.length >
                                                0 ? (
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {member.designations.map(
                                                            (item) => (
                                                                <Badge
                                                                    key={item}
                                                                    variant="outline"
                                                                >
                                                                    {item}
                                                                </Badge>
                                                            ),
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        None
                                                    </span>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    ) : (
                        <ul
                            aria-label="Member directory list"
                            className="space-y-3"
                        >
                            {members.map((member) => (
                                <li
                                    key={member.id}
                                    className="rounded-lg border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <Link
                                            href={showStaffMember.url(
                                                member.id,
                                                memberDetailQuery,
                                            )}
                                            className="inline-flex min-h-11 items-center rounded-sm text-base font-medium text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            {formatRosterName(member)}
                                        </Link>
                                        <MemberStandingBadge
                                            standing={member.standing}
                                        />
                                    </div>

                                    <dl className="mt-3 grid grid-cols-1 gap-2.5 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                PMA Number
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {member.pmaNumber ?? (
                                                    <span className="text-muted-foreground">
                                                        Not assigned
                                                    </span>
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Classification
                                            </dt>
                                            <dd className="mt-1">
                                                <Badge variant="secondary">
                                                    {
                                                        member.membershipClassification
                                                    }
                                                </Badge>
                                            </dd>
                                        </div>
                                        <div className="sm:col-span-2">
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Designations
                                            </dt>
                                            <dd className="mt-1">
                                                {member.designations.length >
                                                0 ? (
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {member.designations.map(
                                                            (item) => (
                                                                <Badge
                                                                    key={item}
                                                                    variant="outline"
                                                                >
                                                                    {item}
                                                                </Badge>
                                                            ),
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        None
                                                    </span>
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                </li>
                            ))}
                        </ul>
                    )}

                    {pagination.lastPage > 1 ? (
                        <nav
                            aria-label="Member roster pagination"
                            className="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                        >
                            <p className="text-sm text-muted-foreground tabular-nums">
                                Page {pagination.currentPage} of{' '}
                                {pagination.lastPage}
                            </p>
                            <div className="flex flex-wrap items-center gap-1.5">
                                {pagination.prevPageUrl ? (
                                    <Button asChild variant="outline" size="sm">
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
                                            className="tabular-nums"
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
                                    <Button asChild variant="outline" size="sm">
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
