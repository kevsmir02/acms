import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect, useState } from 'react';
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
import AppLayout from '@/layouts/app-layout';
import {
    create as createStaffMember,
    index as staffRosterIndex,
    show as showStaffMember,
} from '@/routes/staff/members';
import type {
    RosterFilterOptions,
    RosterFilters,
    RosterMember,
} from '@/types/member';

interface StaffMemberRosterPageProps {
    members: RosterMember[];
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
    filters,
    filterOptions,
}: StaffMemberRosterPageProps) {
    const { auth } = usePage().props;
    const canManageMembers = auth.account?.canManageMembers ?? false;
    const [search, setSearch] = useState(filters.search);
    const [classification, setClassification] = useState(
        filters.classification ?? '',
    );
    const [designation, setDesignation] = useState(filters.designation ?? '');

    useEffect(() => {
        setSearch(filters.search);
        setClassification(filters.classification ?? '');
        setDesignation(filters.designation ?? '');
    }, [filters.search, filters.classification, filters.designation]);

    const hasActiveFilters =
        filters.search !== '' ||
        filters.classification !== null ||
        filters.designation !== null;

    function visitWithFilters(next: {
        search: string;
        classification: string;
        designation: string;
    }) {
        const query: Record<string, string> = {};
        const trimmedSearch = next.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (next.classification !== '') {
            query.classification = next.classification;
        }

        if (next.designation !== '') {
            query.designation = next.designation;
        }

        router.get(staffRosterIndex.url(), query, {
            preserveState: true,
            replace: true,
        });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        visitWithFilters({ search, classification, designation });
    }

    function handleClearFilters() {
        setSearch('');
        setClassification('');
        setDesignation('');
        router.get(staffRosterIndex.url(), {}, { replace: true });
    }

    return (
        <AppLayout title="Member Roster">
            <Head title="Member Roster" />

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <CardTitle className="text-lg">
                                Society Members
                            </CardTitle>
                            <CardDescription>
                                Member directory ordered alphabetically by last
                                name. Search by name, PMA number, or PRC number,
                                or filter by Membership classification or
                                designation.
                            </CardDescription>
                        </div>
                        {canManageMembers ? (
                            <Button asChild size="sm">
                                <Link href={createStaffMember.url()}>
                                    Enroll member
                                </Link>
                            </Button>
                        ) : null}
                    </div>
                </CardHeader>

                <CardContent className="space-y-6">
                    <form
                        onSubmit={handleSubmit}
                        role="search"
                        aria-label="Search and filter member roster"
                        className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/20 p-4 sm:grid-cols-12"
                    >
                        <div className="space-y-1.5 sm:col-span-5">
                            <Label htmlFor="roster-search">
                                Search members
                            </Label>
                            <Input
                                id="roster-search"
                                name="search"
                                type="search"
                                placeholder="Name, PMA number, or PRC number"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-1.5 sm:col-span-4">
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

                        <div className="flex flex-wrap items-center gap-2 sm:col-span-12">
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
                    </form>

                    {members.length === 0 ? (
                        hasActiveFilters ? (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h2 className="text-base font-semibold text-foreground">
                                    No matching members found
                                </h2>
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
                                <h2 className="text-base font-semibold text-foreground">
                                    No members in the roster
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    There are currently no member records
                                    available to browse.
                                </p>
                            </div>
                        )
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Name</TableHead>
                                    <TableHead scope="col">
                                        PMA Number
                                    </TableHead>
                                    <TableHead scope="col">
                                        Classification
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
                                                )}
                                                className="inline-flex rounded-sm text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {formatRosterName(member)}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {member.pmaNumber ?? 'Not assigned'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="secondary">
                                                {
                                                    member.membershipClassification
                                                }
                                            </Badge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
