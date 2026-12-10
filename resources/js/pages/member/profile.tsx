import { Head } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';

interface MemberProfile {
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

interface MemberProfilePageProps {
    member: MemberProfile;
}

function ProfileField({
    label,
    value,
}: {
    label: string;
    value: string | null;
}) {
    return (
        <div className="space-y-1">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="text-sm font-medium break-words text-foreground">
                {value && value.trim() !== '' ? value : 'Not provided'}
            </dd>
        </div>
    );
}

export default function MemberProfilePage({ member }: MemberProfilePageProps) {
    return (
        <AppLayout title="My Profile">
            <Head title="My Profile" />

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
                        Name, PMA number, PRC number, and membership
                        classification are read-only society records.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <section aria-labelledby="identity-heading">
                        <h2
                            id="identity-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Society Identity (Read-only)
                        </h2>
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <ProfileField
                                label="First name"
                                value={member.firstName}
                            />
                            <ProfileField
                                label="Middle name"
                                value={member.middleName}
                            />
                            <ProfileField
                                label="Last name"
                                value={member.lastName}
                            />
                            <ProfileField
                                label="PMA number"
                                value={member.pmaNumber}
                            />
                            <ProfileField
                                label="PRC number"
                                value={member.prcNumber}
                            />
                            <ProfileField
                                label="Membership classification"
                                value={member.membershipClassification}
                            />
                        </dl>
                    </section>

                    <Separator />

                    <section aria-labelledby="contact-heading">
                        <h2
                            id="contact-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Contact and Practice Details
                        </h2>
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <ProfileField
                                label="Contact email"
                                value={member.contactEmail}
                            />
                            <ProfileField label="Phone" value={member.phone} />
                            <div className="sm:col-span-2">
                                <ProfileField
                                    label="Mailing address"
                                    value={member.mailingAddress}
                                />
                            </div>
                            <ProfileField
                                label="Birth date"
                                value={member.birthDate}
                            />
                            <ProfileField
                                label="Field of practice"
                                value={member.fieldOfPractice}
                            />
                            <ProfileField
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
