<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Finance\PaymentProofStorage;
use App\Support\Finance\StoredPaymentProof;
use App\Support\Finance\ValidatedPaymentProof;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class MemberPaymentProofSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_proofs_disk_is_configured_as_non_served_throwing_private_storage(): void
    {
        $diskConfig = config('filesystems.disks.payment_proofs');

        $this->assertIsArray($diskConfig);
        $this->assertSame('local', $diskConfig['driver'] ?? null);
        $this->assertSame(storage_path('app/private/payment-proofs'), $diskConfig['root'] ?? null);
        $this->assertFalse($diskConfig['serve'] ?? true);
        $this->assertTrue($diskConfig['throw'] ?? false);
    }

    public function test_guests_and_unlinked_users_cannot_submit_payment_proofs(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'status' => ObligationStatus::Active,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
        ]);

        $payload = [
            'obligation_ids' => [$obligation->id],
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-06-15',
            'proof_file' => $this->validPdfUpload('deposit-slip.pdf'),
        ];

        $this->post('/obligations/submissions', $payload)
            ->assertRedirect('/login');

        $outsider = User::factory()->create(['member_id' => null]);
        $this->actingAs($outsider)
            ->post('/obligations/submissions', $payload)
            ->assertForbidden();

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ManageFinanceAssessments);
        $this->actingAs($staff)
            ->post('/obligations/submissions', $payload)
            ->assertForbidden();

        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, PaymentSubmissionObligation::query()->count());
        $this->assertSame(0, PaymentReviewAttempt::query()->count());
        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());
    }

    public function test_member_submits_valid_proof_covering_multiple_explicitly_selected_obligations_with_immutable_attempt_snapshot(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-8888',
        ]);
        $user = User::factory()->forMember($member)->create();

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2900.00',
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create(['title' => 'Pre-2024 Dues Arrears']);

        $dues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule->id,
                'name' => 'Regular Annual Dues FY 2025-2026',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy->id,
                'fiscalYearLabel' => 'FY 2025-2026',
                'membershipClassificationId' => null,
                'membershipClassificationName' => null,
                'nominalTotal' => '2900.00',
            ],
            'status' => ObligationStatus::Active,
        ]);

        $balance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1250.35',
            'amount_owed' => '1250.35',
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'status' => ObligationStatus::Active,
        ]);

        $unselectedBalance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '500.00',
            'amount_owed' => '500.00',
            'covered_period_label' => 'Pre-2023 Unselected',
            'status' => ObligationStatus::Active,
        ]);

        $upload = $this->validPdfUpload('Elena-Santos-PMA-SYN-8888-receipt.pdf');
        $expectedSha256 = hash_file('sha256', (string) $upload->getRealPath());

        $this->actingAs($user)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [(string) $balance->id, (string) $dues->id],
                'submitted_amount' => '4150.35',
                'transfer_date' => '2026-06-18',
                'proof_file' => $upload,
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHas('status', 'Your payment proof has been submitted for review.');

        $submission = PaymentSubmission::query()->firstOrFail();
        $this->assertSame($member->id, $submission->member_id);
        $this->assertSame($user->id, $submission->created_by_user_id);
        $this->assertSame(PaymentSubmitterRole::Member, $submission->submitted_by_role);
        $this->assertSame('4150.35', $submission->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-18', $submission->transfer_date?->toDateString());
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $submission->status);

        $linkedIds = PaymentSubmissionObligation::query()
            ->where('payment_submission_id', $submission->id)
            ->orderBy('obligation_id')
            ->pluck('obligation_id')
            ->all();

        $expectedIds = [$dues->id, $balance->id];
        sort($expectedIds);
        $this->assertSame($expectedIds, $linkedIds);
        $this->assertNotContains($unselectedBalance->id, $linkedIds);

        $attempt = $submission->currentAttempt()->firstOrFail();
        $this->assertSame(1, $attempt->attempt_number);
        $this->assertNull($attempt->previous_attempt_id);
        $this->assertTrue($attempt->is_current);
        $this->assertSame($user->id, $attempt->submitted_by_user_id);
        $this->assertSame(PaymentSubmitterRole::Member, $attempt->submitted_by_role);
        $this->assertSame('4150.35', $attempt->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-18', $attempt->transfer_date?->toDateString());
        $this->assertNotNull($attempt->submitted_at);
        $this->assertFalse($attempt->submitted_date_unknown);
        $this->assertSame('payment_proofs', $attempt->proof_disk);
        $this->assertSame('application/pdf', $attempt->proof_mime_type);
        $this->assertSame($expectedSha256, $attempt->proof_sha256);
        $this->assertFalse($attempt->proof_file_missing);
        $this->assertSame(PaymentReviewDecision::Pending, $attempt->decision);
        $this->assertCount(2, $attempt->claimed_obligations_snapshot);

        $storageKey = (string) $attempt->proof_storage_key;
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.pdf$/', $storageKey);
        $this->assertStringNotContainsString('Elena', $storageKey);
        $this->assertStringNotContainsString('Santos', $storageKey);
        $this->assertStringNotContainsString('8888', $storageKey);
        Storage::disk('payment_proofs')->assertExists($storageKey);
    }

    public function test_member_can_upload_jpeg_png_and_webp_proofs(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();

        $cases = [
            ['file' => UploadedFile::fake()->image('slip.jpg', 40, 40), 'mime' => 'image/jpeg', 'ext' => 'jpg'],
            ['file' => UploadedFile::fake()->image('slip.png', 40, 40), 'mime' => 'image/png', 'ext' => 'png'],
            ['file' => $this->validWebpUpload('slip.webp'), 'mime' => 'image/webp', 'ext' => 'webp'],
        ];

        foreach ($cases as $case) {
            $balanceDefinition = BalanceDefinition::factory()->create();
            $obligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
                'member_id' => $member->id,
                'original_amount_owed' => '1000.00',
                'amount_owed' => '1000.00',
            ]);

            $this->actingAs($user)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$obligation->id],
                    'submitted_amount' => '1000.00',
                    'proof_file' => $case['file'],
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $attempt = PaymentReviewAttempt::query()->latest('id')->firstOrFail();
            $this->assertSame($case['mime'], $attempt->proof_mime_type);
            $this->assertStringEndsWith('.'.$case['ext'], (string) $attempt->proof_storage_key);
            Storage::disk('payment_proofs')->assertExists((string) $attempt->proof_storage_key);
        }
    }

    public function test_invalid_files_oversized_files_empty_obligations_non_positive_amounts_and_peer_obligations_are_rejected_without_orphan_files(): void
    {
        Storage::fake('payment_proofs');
        config()->set('acms.payment_proofs.max_size_bytes', 2048);

        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $peer = Member::factory()->create();

        $ownObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
        ]);
        $peerObligation = Obligation::factory()->create([
            'member_id' => $peer->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
        ]);

        $spoofedPdf = UploadedFile::fake()->createWithContent('spoofed.pdf', 'This is not a real PDF document.');
        $textFile = UploadedFile::fake()->createWithContent('notes.txt', 'Plain text file.');
        $oversizedPdf = UploadedFile::fake()->createWithContent(
            'huge.pdf',
            "%PDF-1.4\n".str_repeat('A', 4096)."\n%%EOF\n",
        );

        $invalidRequests = [
            [
                'payload' => [
                    'obligation_ids' => [],
                    'submitted_amount' => '2900.00',
                    'proof_file' => $this->validPdfUpload('valid.pdf'),
                ],
                'errorKey' => 'obligation_ids',
            ],
            [
                'payload' => [
                    'obligation_ids' => [$ownObligation->id],
                    'submitted_amount' => '0.00',
                    'proof_file' => $this->validPdfUpload('valid.pdf'),
                ],
                'errorKey' => 'submitted_amount',
            ],
            [
                'payload' => [
                    'obligation_ids' => [$ownObligation->id],
                    'submitted_amount' => '-100.00',
                    'proof_file' => $this->validPdfUpload('valid.pdf'),
                ],
                'errorKey' => 'submitted_amount',
            ],
            [
                'payload' => [
                    'obligation_ids' => [$ownObligation->id],
                    'submitted_amount' => '2900.00',
                    'proof_file' => $textFile,
                ],
                'errorKey' => 'proof_file',
            ],
            [
                'payload' => [
                    'obligation_ids' => [$ownObligation->id],
                    'submitted_amount' => '2900.00',
                    'proof_file' => $spoofedPdf,
                ],
                'errorKey' => 'proof_file',
            ],
            [
                'payload' => [
                    'obligation_ids' => [$ownObligation->id],
                    'submitted_amount' => '2900.00',
                    'proof_file' => $oversizedPdf,
                ],
                'errorKey' => 'proof_file',
            ],
            [
                'payload' => [
                    'obligation_ids' => [$peerObligation->id],
                    'submitted_amount' => '2900.00',
                    'proof_file' => $this->validPdfUpload('valid.pdf'),
                ],
                'errorKey' => 'obligation_ids',
            ],
        ];

        foreach ($invalidRequests as $case) {
            $this->actingAs($user)
                ->from('/obligations')
                ->post('/obligations/submissions', $case['payload'])
                ->assertRedirect('/obligations')
                ->assertSessionHasErrors($case['errorKey']);
        }

        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, PaymentSubmissionObligation::query()->count());
        $this->assertSame(0, PaymentReviewAttempt::query()->count());
        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());
    }

    public function test_simulated_database_failure_after_private_file_write_deletes_new_file_and_leaves_zero_rows(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
        ]);

        $fileWrittenBeforeFailure = false;

        PaymentReviewAttempt::creating(static function () use (&$fileWrittenBeforeFailure): never {
            $fileWrittenBeforeFailure = count(Storage::disk('payment_proofs')->allFiles()) === 1;

            throw new RuntimeException('Simulated PostgreSQL failure after private file write.');
        });

        try {
            $this->actingAs($user)
                ->withoutExceptionHandling()
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$obligation->id],
                    'submitted_amount' => '2900.00',
                    'transfer_date' => '2026-06-15',
                    'proof_file' => $this->validPdfUpload('rollback-test.pdf'),
                ]);

            $this->fail('Expected simulated database exception to propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated PostgreSQL failure after private file write.', $exception->getMessage());
        } finally {
            PaymentReviewAttempt::flushEventListeners();
        }

        $this->assertTrue($fileWrittenBeforeFailure);
        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, PaymentSubmissionObligation::query()->count());
        $this->assertSame(0, PaymentReviewAttempt::query()->count());
        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());
    }

    public function test_storage_write_failure_rolls_back_and_leaves_zero_partial_rows(): void
    {
        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
        ]);

        $this->app->instance(
            PaymentProofStorage::class,
            new class extends PaymentProofStorage
            {
                public function store(ValidatedPaymentProof $proof): StoredPaymentProof
                {
                    throw new RuntimeException('Simulated private storage write failure.');
                }
            },
        );

        try {
            $this->actingAs($user)
                ->withoutExceptionHandling()
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$obligation->id],
                    'submitted_amount' => '2900.00',
                    'proof_file' => $this->validPdfUpload('storage-fail.pdf'),
                ]);

            $this->fail('Expected simulated storage exception to propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated private storage write failure.', $exception->getMessage());
        }

        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, PaymentSubmissionObligation::query()->count());
        $this->assertSame(0, PaymentReviewAttempt::query()->count());
    }

    public function test_failed_cleanup_after_db_failure_logs_only_sanitized_message_without_pii_or_filenames(): void
    {
        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message;
        });

        Storage::shouldReceive('disk')
            ->with('payment_proofs')
            ->andThrow(new RuntimeException('Simulated disk unavailable during cleanup.'));

        $storage = app(PaymentProofStorage::class);
        $storage->deleteQuietly(new StoredPaymentProof(
            disk: 'payment_proofs',
            storageKey: 'Elena-Santos-secret-key.pdf',
            mimeType: 'application/pdf',
            sizeBytes: 128,
            sha256: str_repeat('a', 64),
        ));

        $this->assertCount(1, $loggedMessages);
        $this->assertStringNotContainsString('Elena', $loggedMessages[0]);
        $this->assertStringNotContainsString('Santos', $loggedMessages[0]);
        $this->assertStringNotContainsString('secret-key', $loggedMessages[0]);
    }

    public function test_zero_value_active_obligations_are_not_prompted_as_unpaid_and_cannot_be_submitted_alone_or_in_mixed_claims(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $zeroObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'original_amount_owed' => '0.00',
            'amount_owed' => '0.00',
            'status' => ObligationStatus::Active,
        ]);

        $positiveObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $this->actingAs($memberUser)
            ->get('/obligations')
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use ($zeroObligation, $positiveObligation): void {
                $props = $page->toArray()['props'];
                $obligationsById = [];

                foreach ($props['groups'] as $group) {
                    foreach ($group['obligations'] as $item) {
                        $obligationsById[$item['id']] = $item;
                    }
                }

                $zeroItem = $obligationsById[(string) $zeroObligation->id];
                $positiveItem = $obligationsById[(string) $positiveObligation->id];

                $this->assertSame('no_payment_due', $zeroItem['displayStatus']);
                $this->assertSame('No Payment Due', $zeroItem['displayStatusLabel']);
                $this->assertFalse($zeroItem['canSelectForSubmission']);
                $this->assertSame('unpaid', $positiveItem['displayStatus']);
                $this->assertTrue($positiveItem['canSelectForSubmission']);
                $this->assertSame(1, $props['summary']['unpaidCount']);
                $this->assertSame(0, $props['summary']['paidCount']);
                $this->assertSame('2900.00', $props['summary']['totalUnpaidAmount']);
            });

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$zeroObligation->id],
                'submitted_amount' => '100.00',
                'transfer_date' => '2026-06-15',
                'proof_file' => $this->validPdfUpload('zero-only.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$positiveObligation->id, $zeroObligation->id],
                'submitted_amount' => '2900.00',
                'transfer_date' => '2026-06-15',
                'proof_file' => $this->validPdfUpload('mixed-claim.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $this->actingAs($staff)
            ->from("/staff/finance/payment-submissions?member={$member->id}")
            ->post("/staff/finance/members/{$member->id}/payment-submissions", [
                'obligation_ids' => [$positiveObligation->id, $zeroObligation->id],
                'submitted_amount' => '2900.00',
                'transfer_date' => '2026-06-15',
                'proof_file' => $this->validPdfUpload('staff-mixed.pdf'),
            ])
            ->assertRedirect("/staff/finance/payment-submissions?member={$member->id}")
            ->assertSessionHasErrors('obligation_ids');

        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());

        $declinedSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::Declined,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'obligation_id' => $positiveObligation->id,
        ]);
        PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '2900.00',
            'decided_by_user_id' => $staff->id,
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$declinedSubmission->id}/replace", [
                'obligation_ids' => [$positiveObligation->id, $zeroObligation->id],
                'submitted_amount' => '2900.00',
                'transfer_date' => '2026-06-16',
                'proof_file' => $this->validPdfUpload('replace-mixed.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $this->assertSame(1, PaymentReviewAttempt::query()->count());
    }

    private function validPdfUpload(string $filename): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $filename,
            "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n",
        );
    }

    private function validWebpUpload(string $filename): UploadedFile
    {
        $image = imagecreatetruecolor(8, 8);
        $this->assertNotFalse($image);

        ob_start();
        imagewebp($image);
        $contents = (string) ob_get_clean();

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }
}
