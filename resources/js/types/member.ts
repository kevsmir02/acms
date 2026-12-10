export interface MemberProfile {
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
    designations: string[];
}

export interface StaffMemberDetail extends MemberProfile {
    historicalClassification: string | null;
}

export interface RosterMember {
    id: string;
    firstName: string;
    middleName: string | null;
    lastName: string;
    pmaNumber: string | null;
    membershipClassification: string;
}
