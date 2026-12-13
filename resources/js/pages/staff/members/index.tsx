import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, Plus, Users } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PaginationBar } from '@/components/pagination-bar';
import { SegmentedControl } from '@/components/segmented-control';
import { MemberStandingBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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

export default function StaffMemberRosterPage({
    members,
    pagination,
    filters,
    filterOptions,
}: StaffMemberRosterPageProps) {
    const { auth } = usePage().props;
    const canManageMembers = auth.account?.canManageMembers ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint(768);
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
                <>
                    <SegmentedControl
                        ariaLabel="Directory column view"
                        value={viewMode}
                        onChange={handleToggleViewMode}
                        options={[
                            { value: 'summary', label: 'Summary view' },
                            {
                                value: 'comparison',
                                label: 'Comparison columns',
                            },
                        ]}
                    />
                    {canManageMembers ? (
                        <Button asChild size="sm">
                            <Link href={createStaffMember.url()}>
                                <Plus className="size-4" aria-hidden="true" />
                                Enroll member
                            </Link>
                        </Button>
                    ) : null}
                </>
            }
        >
            <Head title="Member Roster" />

            {isComparisonView ? (
                <Alert variant="info" showIcon role="status">
                    <AlertDescription>
                        Comparison view active: authorized directory contact and
                        licence columns are displayed on request. Switch back to
                        Summary view to minimize personal fields on screen.
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card className="overflow-hidden">
                <form
                    onSubmit={handleSubmit}
                    role="search"
                    aria-label="Search and filter member roster"
                    className="grid grid-cols-1 gap-3 border-b border-border bg-sunken px-4 py-3 sm:grid-cols-12 sm:items-end"
                >
                    <div className="space-y-1 sm:col-span-4">
                        <Label htmlFor="roster-search">Search members</Label>
                        <Input
                            id="roster-search"
                            name="search"
                            type="search"
                            placeholder="Name, PMA number, or PRC number…"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            className={
                                filters.search !== ''
                                    ? 'border-primary shadow-[inset_0_0_0_1px_var(--primary)]'
                                    : undefined
                            }
                        />
                    </div>

                    <div className="space-y-1 sm:col-span-3">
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
                            className={
                                filters.classification !== null
                                    ? 'border-primary shadow-[inset_0_0_0_1px_var(--primary)]'
                                    : undefined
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

                    <div className="space-y-1 sm:col-span-3">
                        <Label htmlFor="roster-designation">Designation</Label>
                        <NativeSelect
                            id="roster-designation"
                            name="designation"
                            value={designation}
                            onChange={(event) =>
                                setDesignation(event.target.value)
                            }
                            className={
                                filters.designation !== null
                                    ? 'border-primary shadow-[inset_0_0_0_1px_var(--primary)]'
                                    : undefined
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

                    <div className="space-y-1 sm:col-span-2">
                        <Label htmlFor="roster-standing">Standing</Label>
                        <NativeSelect
                            id="roster-standing"
                            name="standing"
                            value={standing}
                            onChange={(event) =>
                                setStanding(event.target.value)
                            }
                            className={
                                filters.standing !== null
                                    ? 'border-primary shadow-[inset_0_0_0_1px_var(--primary)]'
                                    : undefined
                            }
                        >
                            <option value="">All standings</option>
                            {filterOptions.standings.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 sm:col-span-12">
                        <Button type="submit" variant="outline" size="sm">
                            Apply filters
                        </Button>
                        {hasActiveFilters ? (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={handleClearFilters}
                            >
                                Clear filters
                            </Button>
                        ) : null}
                        {pagination.total > 0 ? (
                            <p className="ml-auto text-[13px] text-muted-foreground tabular-nums">
                                Showing {pagination.from ?? 0}–
                                {pagination.to ?? 0} of {pagination.total}{' '}
                                {pagination.total === 1 ? 'member' : 'members'}
                            </p>
                        ) : null}
                    </div>
                </form>

                {members.length === 0 ? (
                    pagination.total > 0 ? (
                        <div role="status">
                            <EmptyState
                                icon={Users}
                                title="No members on this page"
                                description="This page exceeds the available member results."
                                actions={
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
                                }
                            />
                        </div>
                    ) : hasActiveFilters ? (
                        <div role="status">
                            <EmptyState
                                icon={Users}
                                title="No matching members found"
                                description="No members match your current search or filter criteria."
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
                        </div>
                    ) : (
                        <div role="status" className="p-4">
                            <EmptyState
                                variant="dashed"
                                icon={Users}
                                title="No members in the roster"
                                description="There are currently no member records available to browse."
                                actions={
                                    canManageMembers ? (
                                        <Button asChild size="sm">
                                            <Link
                                                href={createStaffMember.url()}
                                            >
                                                Enroll member
                                            </Link>
                                        </Button>
                                    ) : null
                                }
                            />
                        </div>
                    )
                ) : isDesktopOrPrint ? (
                    <Table
                        scrollableLabel={
                            isComparisonView
                                ? 'Society member comparison table'
                                : undefined
                        }
                    >
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Name</TableHead>
                                <TableHead scope="col">PMA Number</TableHead>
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
                                        <TableHead scope="col">Phone</TableHead>
                                        <TableHead scope="col">
                                            Mailing Address
                                        </TableHead>
                                    </>
                                ) : null}
                                <TableHead scope="col">
                                    Classification
                                </TableHead>
                                <TableHead scope="col">Standing</TableHead>
                                <TableHead scope="col">Designations</TableHead>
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
                                            className="inline-flex min-h-9 items-center rounded-sm text-foreground underline-offset-[3px] hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            {formatRosterName(member)}
                                        </Link>
                                    </TableCell>
                                    <TableCell>
                                        {member.pmaNumber ? (
                                            <span
                                                data-identifier=""
                                                translate="no"
                                            >
                                                {member.pmaNumber}
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                Not assigned
                                            </span>
                                        )}
                                    </TableCell>
                                    {isComparisonView ? (
                                        <>
                                            <TableCell>
                                                {member.prcNumber ? (
                                                    <span
                                                        data-identifier=""
                                                        translate="no"
                                                    >
                                                        {member.prcNumber}
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Not recorded
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs whitespace-nowrap tabular-nums">
                                                {member.licenceExpiryDate ?? (
                                                    <span className="text-muted-foreground">
                                                        Not recorded
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {member.fieldOfPractice ?? (
                                                    <span className="text-muted-foreground">
                                                        Not recorded
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs whitespace-nowrap tabular-nums">
                                                {member.birthDate ?? (
                                                    <span className="text-muted-foreground">
                                                        Not recorded
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell
                                                translate="no"
                                                className="text-xs"
                                            >
                                                {member.contactEmail ?? (
                                                    <span className="text-muted-foreground">
                                                        Not recorded
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell
                                                translate="no"
                                                className="text-xs whitespace-nowrap tabular-nums"
                                            >
                                                {member.phone ?? (
                                                    <span className="text-muted-foreground">
                                                        Not recorded
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="max-w-56 text-xs whitespace-normal">
                                                {member.mailingAddress ?? (
                                                    <span className="text-muted-foreground">
                                                        Not recorded
                                                    </span>
                                                )}
                                            </TableCell>
                                        </>
                                    ) : null}
                                    <TableCell>
                                        <Badge variant="outline">
                                            {member.membershipClassification}
                                        </Badge>
                                    </TableCell>
                                    <TableCell>
                                        <MemberStandingBadge
                                            standing={member.standing}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        {member.designations.length > 0 ? (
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
                ) : (
                    <ul
                        aria-label="Member directory list"
                        className="divide-y divide-border"
                    >
                        {members.map((member) => (
                            <li key={member.id}>
                                <Link
                                    href={showStaffMember.url(
                                        member.id,
                                        memberDetailQuery,
                                    )}
                                    className="flex min-h-16 items-center justify-between gap-3 px-4 py-3 transition-colors hover:bg-sunken focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                                >
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <p className="text-[15px]/5 font-semibold break-words text-foreground">
                                            {formatRosterName(member)}
                                        </p>
                                        <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                                            <span
                                                data-identifier=""
                                                translate="no"
                                            >
                                                {member.pmaNumber ??
                                                    'Not assigned'}
                                            </span>
                                            <span aria-hidden="true">·</span>
                                            <span>
                                                {
                                                    member.membershipClassification
                                                }
                                            </span>
                                            {member.designations.length > 0 ? (
                                                <>
                                                    <span aria-hidden="true">
                                                        ·
                                                    </span>
                                                    <span>
                                                        {member.designations.join(
                                                            ', ',
                                                        )}
                                                    </span>
                                                </>
                                            ) : null}
                                        </div>
                                        <div className="pt-0.5">
                                            <MemberStandingBadge
                                                standing={member.standing}
                                            />
                                        </div>
                                    </div>
                                    <ChevronRight
                                        className="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                <PaginationBar
                    pagination={pagination}
                    ariaLabel="Member roster pagination"
                />
            </Card>
        </StaffWorkspaceLayout>
    );
}
