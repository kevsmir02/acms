import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { show as showStaffMember } from '@/routes/staff/members';

interface RosterMember {
    id: string;
    firstName: string;
    middleName: string | null;
    lastName: string;
    fullName: string;
    pmaNumber: string | null;
    membershipClassification: string;
}

interface StaffMemberRosterPageProps {
    members: RosterMember[];
}

function formatRosterName(member: RosterMember): string {
    const givenNames = [member.firstName, member.middleName]
        .filter((part): part is string => part !== null && part.trim() !== '')
        .join(' ');

    return `${member.lastName}, ${givenNames}`;
}

export default function StaffMemberRosterPage({
    members,
}: StaffMemberRosterPageProps) {
    return (
        <AppLayout title="Member Roster">
            <Head title="Member Roster" />

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">Society Members</CardTitle>
                    <CardDescription>
                        Read-only member directory ordered alphabetically by
                        last name. Select a member to view their details.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    {members.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-10 text-center"
                        >
                            <h2 className="text-base font-semibold text-foreground">
                                No members in the roster
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                There are currently no member records available
                                to browse.
                            </p>
                        </div>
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
