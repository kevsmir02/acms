import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';
import { index as staffRosterIndex } from '@/routes/staff/members';

interface StaffMemberDetail {
    id: string;
    firstName: string;
    middleName: string | null;
    lastName: string;
    fullName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    contactEmail: string | null;
    phone: string | null;
    mailingAddress: string | null;
    birthDate: string | null;
    fieldOfPractice: string | null;
    licenceExpiryDate: string | null;
    membershipClassification: string;
    historicalClassification: string | null;
    designations: string[];
}

interface StaffMemberDetailPageProps {
    member: StaffMemberDetail;
}

function DetailField({
    label,
    value,
    emptyText = 'Not provided',
}: {
    label: string;
    value: string | null;
    emptyText?: string;
}) {
    return (
        <div className="space-y-1">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="text-sm font-medium break-words text-foreground">
                {value && value.trim() !== '' ? value : emptyText}
            </dd>
        </div>
    );
}

export default function StaffMemberDetailPage({
    member,
}: StaffMemberDetailPageProps) {
    return (
        <AppLayout title="Member Details">
            <Head title={`${member.fullName} — Member Details`} />

            <div>
                <Button asChild variant="outline" size="sm">
                    <Link href={staffRosterIndex.url()}>
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Back to Member Roster
                    </Link>
                </Button>
            </div>

            <Card>
                <CardHeader className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            {member.fullName}
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="secondary">
                                {member.membershipClassification}
                            </Badge>
                            {member.designations.map((designation) => (
                                <Badge key={designation} variant="outline">
                                    {designation}
                                </Badge>
                            ))}
                        </div>
                    </div>
                    <CardDescription>
                        Read-only member record. Staff editing is outside this
                        workflow.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <section aria-labelledby="staff-identity-heading">
                        <h2
                            id="staff-identity-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Society Identity and Classification
                        </h2>
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="First name"
                                value={member.firstName}
                            />
                            <DetailField
                                label="Middle name"
                                value={member.middleName}
                            />
                            <DetailField
                                label="Last name"
                                value={member.lastName}
                            />
                            <DetailField
                                label="PMA number"
                                value={member.pmaNumber}
                            />
                            <DetailField
                                label="PRC number"
                                value={member.prcNumber}
                            />
                            <DetailField
                                label="Recorded classification"
                                value={member.membershipClassification}
                            />
                            <DetailField
                                label="Original historical classification"
                                value={member.historicalClassification}
                                emptyText="Not recorded"
                            />
                            <DetailField
                                label="Society designations"
                                value={
                                    member.designations.length > 0
                                        ? member.designations.join(', ')
                                        : null
                                }
                                emptyText="None"
                            />
                        </dl>
                    </section>

                    <Separator />

                    <section aria-labelledby="staff-contact-heading">
                        <h2
                            id="staff-contact-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Contact and Practice Details
                        </h2>
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Contact email"
                                value={member.contactEmail}
                            />
                            <DetailField label="Phone" value={member.phone} />
                            <div className="sm:col-span-2">
                                <DetailField
                                    label="Mailing address"
                                    value={member.mailingAddress}
                                />
                            </div>
                            <DetailField
                                label="Birth date"
                                value={member.birthDate}
                            />
                            <DetailField
                                label="Field of practice"
                                value={member.fieldOfPractice}
                            />
                            <DetailField
                                label="Licence expiry date"
                                value={member.licenceExpiryDate}
                            />
                        </dl>
                    </section>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
