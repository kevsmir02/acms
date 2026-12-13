<?php

namespace App\Console\Commands;

use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\ConfirmedPaymentTransferAllocation;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MemberProfileEvent;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\Database\DatabaseTargetGuardException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ClearTestRosterCommand extends Command
{
    protected $signature = 'acms:clear-test-roster {--connection= : Explicit database connection name to validate and clear}';

    protected $description = 'Fail-closed clearing of member roster records on an explicitly approved test database.';

    public function handle(DatabaseTargetGuard $guard): int
    {
        $connectionOption = $this->option('connection');
        $connection = is_string($connectionOption) && $connectionOption !== '' ? $connectionOption : null;

        try {
            $connectionName = $guard->assertSafeForDestructiveTestOperation($connection);
        } catch (DatabaseTargetGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        DB::connection($connectionName)->transaction(static function () use ($connectionName): void {
            DB::connection($connectionName)->table('paid_allocation_corrections')->delete();
            ConfirmedPaymentTransferAllocation::on($connectionName)->delete();
            ConfirmedPaymentTransfer::on($connectionName)->delete();
            PaymentAllocation::on($connectionName)->delete();
            ConfirmedPayment::on($connectionName)->delete();

            while (($maxAttemptNumber = PaymentReviewAttempt::on($connectionName)->max('attempt_number')) !== null) {
                PaymentReviewAttempt::on($connectionName)
                    ->where('attempt_number', $maxAttemptNumber)
                    ->delete();
            }

            PaymentSubmissionObligation::on($connectionName)->delete();
            PaymentSubmission::on($connectionName)->delete();
            ObligationEvent::on($connectionName)->delete();
            Obligation::on($connectionName)->delete();
            MemberAdminEvent::on($connectionName)->delete();
            MemberProfileEvent::on($connectionName)->delete();
            User::on($connectionName)->update(['member_id' => null]);
            Member::on($connectionName)->delete();
        });

        $this->info('Approved test roster cleared successfully.');

        return self::SUCCESS;
    }
}
