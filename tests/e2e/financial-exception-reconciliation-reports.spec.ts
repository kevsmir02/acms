import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function countPdfPages(pdfBuffer: Buffer): number {
    const content = pdfBuffer.toString('latin1');
    const matches = content.match(/\/Type\s*\/Page\b/g);

    return matches ? matches.length : 0;
}

function seedF5ExceptionReconciliationScenario(): void {
    const phpCode = `
        $memberReyes = App\\Models\\Member::query()->where('pma_number', 'PMA-SYN-1002')->firstOrFail();
        $memberSantos = App\\Models\\Member::query()->where('pma_number', 'PMA-SYN-1001')->firstOrFail();
        $reyesUser = App\\Models\\User::query()->where('email', 'member.reyes@synthetic.acms.test')->firstOrFail();
        $verifier = App\\Models\\User::query()->where('email', 'staff.verifier@synthetic.acms.test')->firstOrFail();
        $reports = App\\Models\\User::query()->where('email', 'staff.reports@synthetic.acms.test')->firstOrFail();
        $balanceDef = App\\Models\\BalanceDefinition::query()->firstOrFail();

        $fy2023 = App\\Models\\FiscalYear::query()->create([
            'label' => 'FY 2023-2024',
            'starts_on' => '2023-06-01',
            'ends_on' => '2024-05-31',
        ]);
        $fy2024 = App\\Models\\FiscalYear::query()->create([
            'label' => 'FY 2024-2025',
            'starts_on' => '2024-06-01',
            'ends_on' => '2025-05-31',
        ]);
        $fy2025 = App\\Models\\FiscalYear::query()->firstOrFail();

        $replacementObligation = App\\Models\\Obligation::query()->create([
            'member_id' => $memberReyes->id,
            'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.35',
            'amount_owed' => '2900.35',
            'original_schedule_snapshot' => [
                'feeScheduleId' => '1',
                'name' => 'F5 Replacement Dues',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy2025->id,
                'fiscalYearLabel' => $fy2025->label,
                'membershipClassificationId' => (string) $memberReyes->membership_classification_id,
                'membershipClassificationName' => $memberReyes->membership_classification,
                'nominalTotal' => '2900.35',
            ],
            'status' => App\\Enums\\ObligationStatus::Active,
            'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-05 03:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $replSub = App\\Models\\PaymentSubmission::query()->create([
            'member_id' => $memberReyes->id,
            'created_by_user_id' => $reyesUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '2900.35',
            'transfer_date' => '2026-06-01',
            'status' => App\\Enums\\PaymentSubmissionStatus::Confirmed,
        ]);
        App\\Models\\PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $replSub->id,
            'obligation_id' => $replacementObligation->id,
        ]);
        $replSnap = [[
            'obligationId' => (string) $replacementObligation->id,
            'title' => 'F5 Replacement Dues',
            'obligationKind' => App\\Enums\\ObligationKind::AnnualDues->value,
            'fiscalYearLabel' => $fy2025->label,
            'coveredPeriodLabel' => null,
            'amountOwed' => '2900.35',
        ]];
        $replAtt1 = App\\Models\\PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $replSub->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => false,
            'submitted_by_user_id' => $reyesUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '2000.35',
            'transfer_date' => '2026-05-31',
            'claimed_obligations_snapshot' => $replSnap,
            'submitted_at' => Carbon\\CarbonImmutable::parse('2026-05-31 15:59:59', 'UTC'),
            'submitted_date_unknown' => false,
            'proof_file_missing' => true,
            'decision' => App\\Enums\\PaymentReviewDecision::Declined,
            'decided_by_user_id' => $verifier->id,
            'decided_at' => Carbon\\CarbonImmutable::parse('2026-05-31 15:59:59', 'UTC'),
            'decline_reason' => App\\Enums\\PaymentDeclineReason::InsufficientAmount,
        ]);
        $replAtt2 = App\\Models\\PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $replSub->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $replAtt1->id,
            'is_current' => true,
            'submitted_by_user_id' => $reyesUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '2900.35',
            'transfer_date' => '2026-06-01',
            'claimed_obligations_snapshot' => $replSnap,
            'submitted_at' => Carbon\\CarbonImmutable::parse('2026-05-31 16:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'proof_file_missing' => true,
            'decision' => App\\Enums\\PaymentReviewDecision::Approved,
            'decided_by_user_id' => $verifier->id,
            'decided_at' => Carbon\\CarbonImmutable::parse('2026-06-12 03:00:00', 'UTC'),
        ]);
        $replConfirmed = App\\Models\\ConfirmedPayment::query()->create([
            'payment_submission_id' => $replSub->id,
            'payment_review_attempt_id' => $replAtt2->id,
            'member_id' => $memberReyes->id,
            'confirmed_amount' => '2900.35',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => Carbon\\CarbonImmutable::parse('2026-06-12 03:00:00', 'UTC'),
            'approval_date_unknown' => false,
        ]);
        App\\Models\\PaymentAllocation::query()->create([
            'confirmed_payment_id' => $replConfirmed->id,
            'obligation_id' => $replacementObligation->id,
            'allocated_amount' => '2900.35',
        ]);

        $topUpObligation = App\\Models\\Obligation::query()->create([
            'member_id' => $memberReyes->id,
            'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => '1',
                'name' => 'F5 Top-Up Pending Dues',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy2024->id,
                'fiscalYearLabel' => $fy2024->label,
                'membershipClassificationId' => (string) $memberReyes->membership_classification_id,
                'membershipClassificationName' => $memberReyes->membership_classification,
                'nominalTotal' => '2900.00',
            ],
            'status' => App\\Enums\\ObligationStatus::Active,
            'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-10 03:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);
        $topUpSnap = [[
            'obligationId' => (string) $topUpObligation->id,
            'title' => 'F5 Top-Up Pending Dues',
            'obligationKind' => App\\Enums\\ObligationKind::AnnualDues->value,
            'fiscalYearLabel' => $fy2024->label,
            'coveredPeriodLabel' => null,
            'amountOwed' => '2900.00',
        ]];
        foreach ([['2000.00', '2026-05-31 15:00:00', '2026-05-31'], ['900.00', '2026-06-02 03:00:00', '2026-06-02']] as [$amt, $submittedAt, $transferDate]) {
            $tuSub = App\\Models\\PaymentSubmission::query()->create([
                'member_id' => $memberReyes->id,
                'created_by_user_id' => $reyesUser->id,
                'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                'submitted_amount' => $amt,
                'transfer_date' => $transferDate,
                'status' => App\\Enums\\PaymentSubmissionStatus::AwaitingReview,
            ]);
            App\\Models\\PaymentSubmissionObligation::query()->create([
                'payment_submission_id' => $tuSub->id,
                'obligation_id' => $topUpObligation->id,
            ]);
            App\\Models\\PaymentReviewAttempt::query()->create([
                'payment_submission_id' => $tuSub->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => true,
                'submitted_by_user_id' => $reyesUser->id,
                'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                'submitted_amount' => $amt,
                'transfer_date' => $transferDate,
                'claimed_obligations_snapshot' => $topUpSnap,
                'submitted_at' => Carbon\\CarbonImmutable::parse($submittedAt, 'UTC'),
                'submitted_date_unknown' => false,
                'proof_file_missing' => true,
                'decision' => App\\Enums\\PaymentReviewDecision::Pending,
            ]);
        }

        $excessObligation = App\\Models\\Obligation::query()->create([
            'member_id' => $memberSantos->id,
            'obligation_kind' => App\\Enums\\ObligationKind::SpecialAssessment,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => '1',
                'name' => 'F5 Unresolved Excess Target',
                'description' => null,
                'kind' => 'special_assessment',
                'fiscalYearId' => (string) $fy2025->id,
                'fiscalYearLabel' => $fy2025->label,
                'membershipClassificationId' => (string) $memberSantos->membership_classification_id,
                'membershipClassificationName' => $memberSantos->membership_classification,
                'nominalTotal' => '2900.00',
            ],
            'status' => App\\Enums\\ObligationStatus::Active,
            'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-12 03:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);
        $excessSub = App\\Models\\PaymentSubmission::query()->create([
            'member_id' => $memberSantos->id,
            'created_by_user_id' => $verifier->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::StaffOnBehalf,
            'submitted_amount' => '3000.00',
            'transfer_date' => '2026-06-03',
            'status' => App\\Enums\\PaymentSubmissionStatus::AwaitingReview,
        ]);
        App\\Models\\PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $excessSub->id,
            'obligation_id' => $excessObligation->id,
        ]);
        App\\Models\\PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $excessSub->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => true,
            'submitted_by_user_id' => $verifier->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::StaffOnBehalf,
            'submitted_amount' => '3000.00',
            'transfer_date' => '2026-06-03',
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $excessObligation->id,
                'title' => 'F5 Unresolved Excess Target',
                'obligationKind' => App\\Enums\\ObligationKind::SpecialAssessment->value,
                'fiscalYearLabel' => $fy2025->label,
                'coveredPeriodLabel' => null,
                'amountOwed' => '2900.00',
            ]],
            'submitted_at' => Carbon\\CarbonImmutable::parse('2026-06-03 03:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'proof_file_missing' => true,
            'decision' => App\\Enums\\PaymentReviewDecision::Pending,
        ]);

        $olderArrearsObligation = App\\Models\\Obligation::query()->create([
            'member_id' => $memberReyes->id,
            'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2023->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => '1',
                'name' => 'F5 Older FY 2023-2024 Arrears',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy2023->id,
                'fiscalYearLabel' => $fy2023->label,
                'membershipClassificationId' => (string) $memberReyes->membership_classification_id,
                'membershipClassificationName' => $memberReyes->membership_classification,
                'nominalTotal' => '2900.00',
            ],
            'status' => App\\Enums\\ObligationStatus::Active,
            'assigned_at' => Carbon\\CarbonImmutable::parse('2024-06-05 03:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $undatedObligation = App\\Models\\Obligation::query()->create([
            'member_id' => $memberReyes->id,
            'obligation_kind' => App\\Enums\\ObligationKind::HistoricalBalance,
            'balance_definition_id' => $balanceDef->id,
            'covered_period_label' => 'F5 Undated Paper Arrears',
            'provenance_source' => App\\Enums\\ObligationProvenanceSource::PaperRecord,
            'original_amount_owed' => '1125.15',
            'amount_owed' => '1125.15',
            'status' => App\\Enums\\ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        $undatedPaidObligation = App\\Models\\Obligation::query()->create([
            'member_id' => $memberSantos->id,
            'obligation_kind' => App\\Enums\\ObligationKind::HistoricalBalance,
            'balance_definition_id' => $balanceDef->id,
            'covered_period_label' => 'F5 Undated Settled Balance',
            'provenance_source' => App\\Enums\\ObligationProvenanceSource::LegacyArchive,
            'original_amount_owed' => '1450.35',
            'amount_owed' => '1450.35',
            'status' => App\\Enums\\ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);
        $undatedConfirmed = App\\Models\\ConfirmedPayment::query()->create([
            'member_id' => $memberSantos->id,
            'confirmed_amount' => '1450.35',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => null,
            'approval_date_unknown' => true,
        ]);
        App\\Models\\PaymentAllocation::query()->create([
            'confirmed_payment_id' => $undatedConfirmed->id,
            'obligation_id' => $undatedPaidObligation->id,
            'allocated_amount' => '1450.35',
        ]);

        $undatedSub = App\\Models\\PaymentSubmission::query()->create([
            'member_id' => $memberReyes->id,
            'created_by_user_id' => $reyesUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '875.15',
            'status' => App\\Enums\\PaymentSubmissionStatus::AwaitingReview,
        ]);
        App\\Models\\PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $undatedSub->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => true,
            'submitted_by_user_id' => $reyesUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '875.15',
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $undatedObligation->id,
                'title' => $balanceDef->title,
                'obligationKind' => App\\Enums\\ObligationKind::HistoricalBalance->value,
                'fiscalYearLabel' => null,
                'coveredPeriodLabel' => 'F5 Undated Paper Arrears',
                'amountOwed' => '1125.15',
            ]],
            'submitted_at' => null,
            'submitted_date_unknown' => true,
            'proof_file_missing' => true,
            'decision' => App\\Enums\\PaymentReviewDecision::Pending,
        ]);

        $threeYearObs = [];
        foreach ([$fy2023, $fy2024, $fy2025] as $idx => $fy) {
            $threeYearObs[] = App\\Models\\Obligation::query()->create([
                'member_id' => $memberSantos->id,
                'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
                'fiscal_year_id' => $fy->id,
                'original_amount_owed' => '2900.25',
                'amount_owed' => '2900.25',
                'original_schedule_snapshot' => [
                    'feeScheduleId' => '1',
                    'name' => 'F5 Three-Year Combined Dues ' . ($idx + 1),
                    'description' => null,
                    'kind' => 'annual_dues',
                    'fiscalYearId' => (string) $fy->id,
                    'fiscalYearLabel' => $fy->label,
                    'membershipClassificationId' => (string) $memberSantos->membership_classification_id,
                    'membershipClassificationName' => $memberSantos->membership_classification,
                    'nominalTotal' => '2900.25',
                ],
                'status' => App\\Enums\\ObligationStatus::Active,
                'assigned_at' => Carbon\\CarbonImmutable::parse('2026-06-01 03:00:00', 'UTC'),
                'assigned_date_unknown' => false,
            ]);
        }
        $threeYearConfirmed = App\\Models\\ConfirmedPayment::query()->create([
            'member_id' => $memberSantos->id,
            'confirmed_amount' => '8700.75',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => Carbon\\CarbonImmutable::parse('2026-06-14 03:00:00', 'UTC'),
            'approval_date_unknown' => false,
        ]);
        foreach ($threeYearObs as $ob) {
            App\\Models\\PaymentAllocation::query()->create([
                'confirmed_payment_id' => $threeYearConfirmed->id,
                'obligation_id' => $ob->id,
                'allocated_amount' => '2900.25',
            ]);
        }

        App\\Models\\PaidAllocationCorrection::query()->create([
            'confirmed_payment_id' => $replConfirmed->id,
            'actor_user_id' => $verifier->id,
            'correction_disposition' => App\\Enums\\PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation,
            'correction_scope' => App\\Enums\\PaidAllocationCorrectionScope::MemberAllocationError,
            'external_authority_reference' => 'SYN-F5-E2E-GATE04-001',
            'reason' => 'Synthetic E2E print and reconciliation check.',
            'effective_date_local' => '2026-06-15',
            'occurred_at' => Carbon\\CarbonImmutable::parse('2026-06-15 04:00:00', 'UTC'),
            'expected_allocation_version' => 1,
            'resulting_allocation_version' => 2,
            'before_allocations_snapshot' => [[
                'obligationId' => (string) $replacementObligation->id,
                'title' => 'F5 Replacement Dues',
                'obligationKind' => App\\Enums\\ObligationKind::AnnualDues->value,
                'fiscalYearLabel' => $fy2025->label,
                'coveredPeriodLabel' => null,
                'allocatedAmount' => '2900.35',
            ]],
            'after_allocations_snapshot' => [[
                'obligationId' => (string) $replacementObligation->id,
                'title' => 'F5 Replacement Dues',
                'obligationKind' => App\\Enums\\ObligationKind::AnnualDues->value,
                'fiscalYearLabel' => $fy2025->label,
                'coveredPeriodLabel' => null,
                'allocatedAmount' => '2900.35',
            ]],
            'before_allocated_total' => '2900.35',
            'after_allocated_total' => '2900.35',
        ]);

        for ($i = 1; $i <= 34; $i++) {
            $batchOb = App\\Models\\Obligation::query()->create([
                'member_id' => $memberSantos->id,
                'obligation_kind' => App\\Enums\\ObligationKind::SpecialAssessment,
                'fiscal_year_id' => $fy2025->id,
                'original_amount_owed' => '100.10',
                'amount_owed' => '100.10',
                'original_schedule_snapshot' => [
                    'feeScheduleId' => '1',
                    'name' => 'F5 Print Batch Item #' . $i,
                    'description' => null,
                    'kind' => 'special_assessment',
                    'fiscalYearId' => (string) $fy2025->id,
                    'fiscalYearLabel' => $fy2025->label,
                    'membershipClassificationId' => (string) $memberSantos->membership_classification_id,
                    'membershipClassificationName' => $memberSantos->membership_classification,
                    'nominalTotal' => '100.10',
                ],
                'status' => App\\Enums\\ObligationStatus::Active,
                'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-15 03:00:00', 'UTC')->addMinutes($i),
                'assigned_date_unknown' => false,
            ]);

            if ($i <= 32) {
                $cp = App\\Models\\ConfirmedPayment::query()->create([
                    'member_id' => $memberSantos->id,
                    'confirmed_amount' => '100.10',
                    'approved_by_user_id' => $verifier->id,
                    'approved_at' => Carbon\\CarbonImmutable::parse('2026-06-15 03:00:00', 'UTC')->addMinutes($i),
                    'approval_date_unknown' => false,
                ]);
                App\\Models\\PaymentAllocation::query()->create([
                    'confirmed_payment_id' => $cp->id,
                    'obligation_id' => $batchOb->id,
                    'allocated_amount' => '100.10',
                ]);
            }
        }

        $verifier->grantPermission(App\\Enums\\Permission::ViewFinancialReports);
        $reports->id;
        $olderArrearsObligation->id;
    `;

    execFileSync('php', ['artisan', 'tinker', `--execute=${phpCode}`], {
        env: testDbEnv,
        stdio: 'pipe',
    });
}

test.describe('F5 exception reconciliation across queue, ledger, FR-01–FR-03, and multi-page print', () => {
    test.afterEach(() => {
        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('demonstrates existing queue and report filters, reconciles exception totals, verifies GATE-04 vs GATE-07 separation, multi-page print, and denies unauthorized report access', async ({
        page,
    }) => {
        seedF5ExceptionReconciliationScenario();

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        for (const deniedUrl of [
            '/staff/finance/reports',
            '/staff/finance/reports/recorded-activity?month=2026-06',
            '/staff/finance/reports/verified-collections?month=2026-06',
            '/staff/finance/reports/outstanding?month=2026-05',
        ]) {
            expect((await page.request.get(deniedUrl)).status()).toBe(403);
        }

        await page.goto('/obligations');
        await expect(
            page.getByRole('heading', { name: 'F5 Replacement Dues' }),
        ).toBeVisible();
        await expect(
            page.getByRole('heading', {
                name: 'F5 Older FY 2023-2024 Arrears',
            }),
        ).toBeVisible();
        await expect(
            page.getByText('F5 Undated Paper Arrears').first(),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.goto(
            '/staff/finance/verifications?status=awaiting_review&review_flag=shortfall',
        );
        await expect(
            page.getByText('F5 Top-Up Pending Dues').first(),
        ).toBeVisible();

        await page.goto(
            '/staff/finance/verifications?status=awaiting_review&review_flag=excess',
        );
        await expect(
            page.getByText('F5 Unresolved Excess Target'),
        ).toBeVisible();
        await expect(page.getByText('PHP 3,000.00').first()).toBeVisible();

        await page.goto(
            '/staff/finance/reports/recorded-activity?month=2026-05',
        );
        await expect(page.getByText('PHP 4,000.35').first()).toBeVisible();
        await expect(
            page.getByTestId('report-validation-boundaries'),
        ).toContainText('GATE-04');
        await expect(
            page.getByTestId('report-validation-boundaries'),
        ).toContainText('GATE-07');
        await expect(
            page.getByRole('region', {
                name: 'Undated Historical Records Reconciliation Callout',
            }),
        ).toContainText('PHP 875.15');

        await page.goto(
            '/staff/finance/reports/verified-collections?month=2026-06',
        );
        await expect(page.getByText('PHP 14,804.30').first()).toBeVisible();
        await expect(
            page.getByText('F5 Three-Year Combined Dues 1'),
        ).toBeVisible();
        await expect(
            page.getByText('F5 Three-Year Combined Dues 3'),
        ).toBeVisible();
        await expect(page.getByText('F5 Unresolved Excess Target')).toHaveCount(
            0,
        );
        await expect(
            page.getByRole('region', {
                name: 'Undated Historical Records Reconciliation Callout',
            }),
        ).toContainText('PHP 1,450.35');

        await page.setViewportSize({ width: 1440, height: 900 });
        await page.emulateMedia({ media: 'print' });

        await expect(page.getByText('SYN-F5-E2E-GATE04-001')).toBeVisible();
        await expect(page.locator('tfoot')).toHaveCSS(
            'display',
            'table-row-group',
        );
        await expect(
            page.getByTestId('report-validation-boundaries'),
        ).toBeVisible();
        const printOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(printOverflow).toBe(false);

        const fr02Pdf = await page.pdf({
            format: 'A4',
            landscape: true,
            printBackground: true,
        });
        expect(fr02Pdf.subarray(0, 5).toString('ascii')).toBe('%PDF-');
        expect(countPdfPages(fr02Pdf)).toBeGreaterThanOrEqual(2);

        await page.emulateMedia({ media: 'screen' });
        await page.goto(
            '/staff/finance/reports/outstanding?month=2026-05&status=awaiting_review',
        );
        await expect(page.getByText('F5 Top-Up Pending Dues')).toBeVisible();
        await expect(
            page.getByText('2 awaiting transfers · Combined PHP 2,900.00'),
        ).toBeVisible();
        await expect(
            page.getByText('F5 Unresolved Excess Target'),
        ).toBeVisible();
        await expect(page.getByText('PHP 5,800.00').first()).toBeVisible();
        await expect(
            page.getByRole('region', {
                name: 'Undated Historical Records Reconciliation Callout',
            }),
        ).toContainText('PHP 1,125.15');

        await page.goto('/staff/finance/reports/outstanding?month=2024-06');
        await expect(
            page.getByText('F5 Older FY 2023-2024 Arrears'),
        ).toBeVisible();
        await expect(page.getByText('PHP 2,900.00').first()).toBeVisible();
    });
});
