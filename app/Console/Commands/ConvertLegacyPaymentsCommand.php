<?php

namespace App\Console\Commands;

use App\Actions\LegacyStaging\ConvertLegacyPayments;
use App\Enums\LegacySourceCollection;
use App\Enums\PaymentSubmissionStatus;
use App\Models\ConfirmedPayment;
use App\Models\PaymentSubmission;
use App\Support\LegacyStaging\LegacyConversionGuardException;
use App\Support\Money\MoneyTotal;
use Illuminate\Console\Command;

class ConvertLegacyPaymentsCommand extends Command
{
    public const int EXIT_INTERRUPTED = 2;

    protected $signature = 'acms:convert-legacy-payments
        {--batch= : Staged LegacyImportBatch ID to convert}
        {--resume-run= : Interrupted LegacyConversionRun ID to resume}
        {--synthetic : Confirm synthetic rehearsal operational conversion mode}
        {--operator= : Authorized operator sign-in email or user ID}
        {--authorization-ref= : Explicit synthetic conversion authorization reference}
        {--mapping-version= : Explicit mapping version identifier (default: payments-v1)}
        {--expected-sha256= : Optional expected batch source SHA-256 verification}
        {--max-units= : Optional maximum units to commit before interrupting resumably}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Convert evidenced staged payment history into operational submissions, review attempts, confirmed payments, and allocations resumably.';

    public function handle(ConvertLegacyPayments $convertLegacyPayments): int
    {
        $batchId = $this->parseNullablePositiveInt($this->option('batch'), '--batch');

        if ($batchId === false) {
            return self::FAILURE;
        }

        $resumeRunId = $this->parseNullablePositiveInt($this->option('resume-run'), '--resume-run');

        if ($resumeRunId === false) {
            return self::FAILURE;
        }

        $maxUnits = $this->parseNullablePositiveInt($this->option('max-units'), '--max-units');

        if ($maxUnits === false) {
            return self::FAILURE;
        }

        $operatorOption = $this->option('operator');
        $authRefOption = $this->option('authorization-ref');
        $mappingVersionOption = $this->option('mapping-version');
        $expectedShaOption = $this->option('expected-sha256');
        $connectionOption = $this->option('connection');

        try {
            $result = $convertLegacyPayments->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                batchId: $batchId,
                resumeRunId: $resumeRunId,
                operatorIdentifier: is_string($operatorOption) ? $operatorOption : null,
                authorizationReference: is_string($authRefOption) ? $authRefOption : null,
                mappingVersion: is_string($mappingVersionOption) ? $mappingVersionOption : null,
                expectedSha256: is_string($expectedShaOption) ? $expectedShaOption : null,
                maxUnits: $maxUnits,
                connection: is_string($connectionOption) ? $connectionOption : null,
            );
        } catch (LegacyConversionGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $run = $result->run;
        $batch = $result->batch;
        $connectionName = $batch->getConnectionName();

        $this->info(sprintf(
            'Payment conversion run #%d %s (batch #%d, dataset=%s, mapping=%s, synthetic=%s)',
            $run->id,
            $run->status->value,
            $batch->id,
            $batch->dataset_id,
            $run->mapping_version,
            $run->is_synthetic ? 'true' : 'false',
        ));
        $this->line(sprintf('Authorization ref: %s (synthetic rehearsal — confers no production authority)', $run->authorization_reference));
        $this->line(sprintf('Source SHA-256: %s', $run->source_sha256));
        $this->line(sprintf('Input snapshot SHA-256: %s', $run->input_snapshot_sha256));
        $this->line(sprintf('Dispositions snapshot SHA-256: %s', $run->dispositions_snapshot_sha256));
        $this->line(sprintf(
            'Units: total=%d | converted=%d | reused=%d | held=%d | excluded=%d | failed=%d | resumed=%d',
            $run->total_units_count,
            $run->converted_units_count,
            $run->reused_units_count,
            $run->held_units_count,
            $run->excluded_units_count,
            $run->failed_units_count,
            $run->resumed_count,
        ));
        $this->line(sprintf('Last processed cursor: %s', $run->last_processed_cursor ?? '(none)'));

        $confirmedPayments = ConfirmedPayment::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->get(['legacy_source_collection', 'confirmed_amount', 'approval_date_unknown']);

        $submissions = PaymentSubmission::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->get(['legacy_source_collection', 'status', 'submitted_amount']);

        $collectionParts = [];

        foreach ([
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ] as $collection) {
            $confirmedForCollection = $confirmedPayments->where('legacy_source_collection', $collection->value);
            $confirmedTotal = MoneyTotal::sum($confirmedForCollection->map(static fn (ConfirmedPayment $payment) => $payment->confirmed_amount));
            $undatedConfirmed = $confirmedForCollection->where('approval_date_unknown', true)->count();

            $awaitingForCollection = $submissions
                ->where('legacy_source_collection', $collection->value)
                ->where('status', PaymentSubmissionStatus::AwaitingReview);
            $awaitingTotal = MoneyTotal::sum($awaitingForCollection->map(static fn (PaymentSubmission $submission) => $submission->submitted_amount));

            $collectionParts[] = sprintf(
                '%s: confirmed=%d (PHP %s, undated=%d), awaiting_review=%d (PHP %s)',
                $collection->value,
                $confirmedForCollection->count(),
                $confirmedTotal->toDecimalString(),
                $undatedConfirmed,
                $awaitingForCollection->count(),
                $awaitingTotal->toDecimalString(),
            );
        }

        $this->line('Per-collection controls (no cross-collection netting): '.implode(' | ', $collectionParts));
        $this->line('Production migration readiness: not_ready (synthetic conversion confers no production authority; external gates remain unsigned)');

        if ($result->isInterrupted) {
            $this->warn(sprintf('Run #%d interrupted resumably. Resume with --resume-run=%d.', $run->id, $run->id));

            return self::EXIT_INTERRUPTED;
        }

        return self::SUCCESS;
    }

    private function parseNullablePositiveInt(mixed $value, string $flag): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && ctype_digit(trim($value)) && (int) trim($value) > 0) {
            return (int) trim($value);
        }

        $this->error(sprintf('Invalid integer value for %s.', $flag));

        return false;
    }
}
