<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'account' => $user === null ? null : [
                    'id' => (string) $user->id,
                    'email' => $user->email,
                    'hasMemberProfile' => $user->member_id !== null,
                    'canBrowseRoster' => $user->hasPermission(Permission::BrowseRoster),
                    'canManageClassifications' => $user->hasPermission(Permission::ManageClassifications),
                    'canManageMembers' => $user->hasPermission(Permission::ManageMembers),
                    'canProvisionAccounts' => $user->hasPermission(Permission::ProvisionAccounts),
                    'canAssistAccountAccess' => $user->hasPermission(Permission::AssistAccountAccess),
                    'canManageFinanceSchedules' => $user->hasPermission(Permission::ManageFinanceSchedules),
                    'canManageFinanceAssessments' => $user->hasPermission(Permission::ManageFinanceAssessments),
                    'canVerifyPayments' => $user->hasPermission(Permission::VerifyPayments),
                    'canCorrectPaidAllocations' => $user->hasPermission(Permission::CorrectPaidAllocations),
                    'canSubmitPaymentsOnBehalf' => $user->hasPermission(Permission::SubmitPaymentsOnBehalf),
                    'canViewFinancialReports' => $user->hasPermission(Permission::ViewFinancialReports),
                    'canViewMigrationReconciliation' => $user->hasPermission(Permission::ViewMigrationReconciliation),
                    'canRecordMigrationDispositions' => $user->hasPermission(Permission::RecordMigrationDispositions),
                    'canViewPmaRemittanceFilings' => $user->hasPermission(Permission::ViewPmaRemittanceFilings),
                    'canRecordPmaRemittanceFilings' => $user->hasPermission(Permission::RecordPmaRemittanceFilings),
                    'canLinkCogsControlNumberRequests' => $user->hasPermission(Permission::LinkCogsControlNumberRequests),
                    'canViewReturnedControlNumbers' => $user->hasPermission(Permission::ViewReturnedControlNumbers),
                    'canRecordReturnedControlNumbers' => $user->hasPermission(Permission::RecordReturnedControlNumbers),
                    'canViewCogsEligibility' => $user->hasPermission(Permission::ViewCogsEligibility),
                    'canVerifyPrcLicenceEvidence' => $user->hasPermission(Permission::VerifyPrcLicenceEvidence),
                    'canViewCogsCertificates' => $user->hasPermission(Permission::ViewCogsCertificates),
                    'canIssueCogsCertificates' => $user->hasPermission(Permission::IssueCogsCertificates),
                    'canReleaseCogsCertificates' => $user->hasPermission(Permission::ReleaseCogsCertificates),
                    'canRecordCogsCertificateDispositions' => $user->hasPermission(Permission::RecordCogsCertificateDispositions),
                    'canViewElections' => $user->hasPermission(Permission::ViewElections),
                    'canManageElectionSetup' => $user->hasPermission(Permission::ManageElectionSetup),
                    'canManageElectionVoterRoll' => $user->hasPermission(Permission::ManageElectionVoterRoll),
                    'canViewElectionParticipation' => $user->hasPermission(Permission::ViewElectionParticipation),
                    'canViewElectionCounts' => $user->hasPermission(Permission::ViewElectionCounts),
                    'canViewElectionInterimCounts' => $user->hasPermission(Permission::ViewElectionInterimCounts),
                    'canCertifyElectionResults' => $user->hasPermission(Permission::CertifyElectionResults),
                    'canViewElectionArchives' => $user->hasPermission(Permission::ViewElectionArchives),
                    'canPreserveElectionArchives' => $user->hasPermission(Permission::PreserveElectionArchives),
                ],
            ],
            'flash' => [
                'status' => fn (): ?string => is_string($status = $request->session()->get('status')) ? $status : null,
            ],
        ];
    }
}
