import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function seedMonthlyReportScenario(): void {
    const phpCode = `
        $member = App\\Models\\Member::query()->where('pma_number', 'PMA-SYN-1002')->firstOrFail();
        $memberUser = App\\Models\\User::query()->where('email', 'member.reyes@synthetic.acms.test')->firstOrFail();
        $verifier = App\\Models\\User::query()->where('email', 'staff.verifier@synthetic.acms.test')->firstOrFail();
        $fy = App\\Models\\FiscalYear::query()->firstOrFail();
        $balanceDef = App\\Models\\BalanceDefinition::query()->firstOrFail();

        $duesObligation = App\\Models\\Obligation::query()->create([
            'member_id' => $member->id,
            'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => '1',
                'name' => 'Synthetic Regular Annual Dues',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy->id,
                'fiscalYearLabel' => $fy->label,
                'membershipClassificationId' => (string) $member->membership_classification_id,
                'membershipClassificationName' => $member->membership_classification,
                'nominalTotal' => '2900.00',
            ],
            'status' => App\\Enums\\ObligationStatus::Active,
            'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-02 03:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $submission = App\\Models\\PaymentSubmission::query()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-05-15',
            'status' => App\\Enums\\PaymentSubmissionStatus::Confirmed,
        ]);

        App\\Models\\PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $duesObligation->id,
        ]);

        $snapshot = [[
            'obligationId' => (string) $duesObligation->id,
            'title' => 'Synthetic Regular Annual Dues',
            'obligationKind' => App\\Enums\\ObligationKind::AnnualDues->value,
            'fiscalYearLabel' => $fy->label,
            'coveredPeriodLabel' => null,
            'amountOwed' => '2900.00',
        ]];

        $attempt1 = App\\Models\\PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => false,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '2800.00',
            'transfer_date' => '2026-05-10',
            'claimed_obligations_snapshot' => $snapshot,
            'submitted_at' => Carbon\\CarbonImmutable::parse('2026-05-10 04:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'proof_file_missing' => true,
            'decision' => App\\Enums\\PaymentReviewDecision::Declined,
            'decided_by_user_id' => $verifier->id,
            'decided_at' => Carbon\\CarbonImmutable::parse('2026-05-11 04:00:00', 'UTC'),
            'decline_reason' => App\\Enums\\PaymentDeclineReason::InsufficientAmount,
            'decision_notes' => 'Short by PHP 100.00',
        ]);

        $attempt2 = App\\Models\\PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $attempt1->id,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-05-15',
            'claimed_obligations_snapshot' => $snapshot,
            'submitted_at' => Carbon\\CarbonImmutable::parse('2026-05-15 04:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'proof_file_missing' => true,
            'decision' => App\\Enums\\PaymentReviewDecision::Approved,
            'decided_by_user_id' => $verifier->id,
            'decided_at' => Carbon\\CarbonImmutable::parse('2026-06-05 02:00:00', 'UTC'),
        ]);

        $confirmed = App\\Models\\ConfirmedPayment::query()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt2->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => Carbon\\CarbonImmutable::parse('2026-06-05 02:00:00', 'UTC'),
            'approval_date_unknown' => false,
        ]);

        App\\Models\\PaymentAllocation::query()->create([
            'confirmed_payment_id' => $confirmed->id,
            'obligation_id' => $duesObligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $undatedObligation = App\\Models\\Obligation::query()->create([
            'member_id' => $member->id,
            'obligation_kind' => App\\Enums\\ObligationKind::HistoricalBalance,
            'balance_definition_id' => $balanceDef->id,
            'covered_period_label' => 'Pre-2023 Paper Ledger',
            'provenance_source' => App\\Enums\\ObligationProvenanceSource::PaperRecord,
            'original_amount_owed' => '1450.75',
            'amount_owed' => '1450.75',
            'status' => App\\Enums\\ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        $undatedConfirmed = App\\Models\\ConfirmedPayment::query()->create([
            'member_id' => $member->id,
            'confirmed_amount' => '1450.75',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => null,
            'approval_date_unknown' => true,
        ]);

        App\\Models\\PaymentAllocation::query()->create([
            'confirmed_payment_id' => $undatedConfirmed->id,
            'obligation_id' => $undatedObligation->id,
            'allocated_amount' => '1450.75',
        ]);

        $undatedSubmission = App\\Models\\PaymentSubmission::query()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '850.25',
            'status' => App\\Enums\\PaymentSubmissionStatus::AwaitingReview,
        ]);

        App\\Models\\PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $undatedSubmission->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
            'submitted_amount' => '850.25',
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $undatedObligation->id,
                'title' => 'Synthetic Historical Dues Arrears',
                'obligationKind' => App\\Enums\\ObligationKind::HistoricalBalance->value,
                'fiscalYearLabel' => null,
                'coveredPeriodLabel' => 'Pre-2023 Paper Ledger',
                'amountOwed' => '1450.75',
            ]],
            'submitted_at' => null,
            'submitted_date_unknown' => true,
            'proof_file_missing' => true,
            'decision' => App\\Enums\\PaymentReviewDecision::Pending,
        ]);
    `;

    execFileSync('php', ['artisan', 'tinker', `--execute=${phpCode}`], {
        env: testDbEnv,
        stdio: 'pipe',
    });
}

test.describe('Monthly financial reports FR-01, FR-02, and FR-03 smoke', () => {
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

    test('enforces access control, filters FR-01 and FR-02 by Asia/Manila month, renders reconciliation callouts, and formats print layout cleanly', async ({
        page,
    }) => {
        seedMonthlyReportScenario();

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        expect(
            (await page.request.get('/staff/finance/reports')).status(),
        ).toBe(403);
        expect(
            (
                await page.request.get(
                    '/staff/finance/reports/recorded-activity?month=2026-05',
                )
            ).status(),
        ).toBe(403);
        expect(
            (
                await page.request.get(
                    '/staff/finance/reports/verified-collections?month=2026-06',
                )
            ).status(),
        ).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/verified-collections$/,
        );

        await page.getByLabel('Reporting month (Asia/Manila)').fill('2026-06');
        await page.getByRole('button', { name: 'Run report' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/verified-collections\?month=2026-06$/,
        );

        await expect(
            page.getByRole('heading', {
                name: 'Monthly Verified Payments / Collections — June 2026',
            }),
        ).toBeVisible();
        await expect(page.getByText('Marco Dizon Reyes')).toBeVisible();
        await expect(page.getByText('PHP 2,900.00').first()).toBeVisible();
        await expect(
            page.getByText('1 confirmed payment in June 2026'),
        ).toBeVisible();

        const fr02Reconciliation = page.getByRole('region', {
            name: 'Undated Historical Records Reconciliation Callout',
        });
        await expect(fr02Reconciliation).toBeVisible();
        await expect(fr02Reconciliation).toContainText('PHP 1,450.75');
        await expect(fr02Reconciliation).toContainText('approved_at');
        await expect(fr02Reconciliation).toContainText(
            'Legacy Migration Reconciliation',
        );
        await expect(
            fr02Reconciliation.getByRole('link', {
                name: 'Open Legacy Migration Reconciliation',
            }),
        ).toHaveCount(0);

        await page
            .getByRole('navigation', { name: 'Operational financial reports' })
            .getByRole('link', { name: 'Recorded Fee Activity (FR-01)' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/recorded-activity\?month=2026-06$/,
        );

        await page.getByLabel('Reporting month (Asia/Manila)').fill('2026-05');
        await page.getByRole('button', { name: 'Run report' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/recorded-activity\?month=2026-05$/,
        );

        await expect(
            page.getByRole('heading', {
                name: 'Monthly Recorded Fee Activity — May 2026',
            }),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Submission Activity Only — Not Recognized Collections',
            ),
        ).toBeVisible();
        await expect(page.getByText('Attempt #1 (Initial)')).toBeVisible();
        await expect(page.getByText('Attempt #2 (Replacement)')).toBeVisible();
        await expect(
            page.getByText('PHP 5,700.00', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Distinct submissions: 1 · Total attempts: 2 · Recorded attempt activity total (not recognized collections): PHP 5,700.00',
            ),
        ).toBeVisible();

        const fr01Reconciliation = page.getByRole('region', {
            name: 'Undated Historical Records Reconciliation Callout',
        });
        await expect(fr01Reconciliation).toBeVisible();
        await expect(fr01Reconciliation).toContainText('PHP 850.25');
        await expect(fr01Reconciliation).toContainText('submitted_at');

        await page.goto(
            '/staff/finance/reports/verified-collections?month=2026-06',
        );
        await page.emulateMedia({ media: 'print' });

        await expect(
            page.getByRole('navigation', { name: 'Primary navigation' }),
        ).toBeHidden();
        await expect(
            page.getByRole('button', { name: 'Print report' }),
        ).toBeHidden();
        await expect(
            page.getByRole('heading', {
                name: 'Monthly Verified Payments / Collections — June 2026',
            }),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Confirmed payment approval date (approved_at) evaluated in Asia/Manila',
            ),
        ).toBeVisible();
        await expect(
            page.getByRole('region', {
                name: 'Undated Historical Records Reconciliation Callout',
            }),
        ).toBeVisible();
        await expect(
            page.getByText('Monthly Verified Collections Totals (June 2026)'),
        ).toBeVisible();
        await expect(page.locator('tfoot')).toHaveCSS(
            'display',
            'table-row-group',
        );
        await expect(
            page.getByText(/Report-wide grand totals across all/i),
        ).toBeVisible();

        await page.emulateMedia({ media: 'screen' });
        execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                "--execute=App\\Models\\User::query()->where('email', 'staff.reports@synthetic.acms.test')->firstOrFail()->grantPermission(App\\Enums\\Permission::ViewMigrationReconciliation);",
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
        await page.reload();

        const fr02ReconciliationWithLink = page.getByRole('region', {
            name: 'Undated Historical Records Reconciliation Callout',
        });
        const reconciliationLink = fr02ReconciliationWithLink.getByRole(
            'link',
            {
                name: 'Open Legacy Migration Reconciliation',
            },
        );
        await expect(reconciliationLink).toBeVisible();
        await reconciliationLink.click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);
    });

    test('renders FR-03 Outstanding and Proof Awaiting Review with status sub-filtering, anti-leakage across months, reconciliation callout, and current-state print framing', async ({
        page,
    }) => {
        const phpCode = `
            $member = App\\Models\\Member::query()->where('pma_number', 'PMA-SYN-1002')->firstOrFail();
            $memberUser = App\\Models\\User::query()->where('email', 'member.reyes@synthetic.acms.test')->firstOrFail();
            $verifier = App\\Models\\User::query()->where('email', 'staff.verifier@synthetic.acms.test')->firstOrFail();
            $fy = App\\Models\\FiscalYear::query()->firstOrFail();
            $balanceDef = App\\Models\\BalanceDefinition::query()->firstOrFail();

            App\\Models\\Obligation::query()->create([
                'member_id' => $member->id,
                'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
                'fiscal_year_id' => $fy->id,
                'original_amount_owed' => '2900.00',
                'amount_owed' => '2900.00',
                'original_schedule_snapshot' => [
                    'feeScheduleId' => '1',
                    'name' => 'May Unpaid Dues Assessment',
                    'description' => null,
                    'kind' => 'annual_dues',
                    'fiscalYearId' => (string) $fy->id,
                    'fiscalYearLabel' => $fy->label,
                    'membershipClassificationId' => (string) $member->membership_classification_id,
                    'membershipClassificationName' => $member->membership_classification,
                    'nominalTotal' => '2900.00',
                ],
                'status' => App\\Enums\\ObligationStatus::Active,
                'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-05 03:00:00', 'UTC'),
                'assigned_date_unknown' => false,
            ]);

            $mayAwaiting = App\\Models\\Obligation::query()->create([
                'member_id' => $member->id,
                'obligation_kind' => App\\Enums\\ObligationKind::HistoricalBalance,
                'balance_definition_id' => $balanceDef->id,
                'covered_period_label' => 'FY 2023-2024',
                'provenance_source' => App\\Enums\\ObligationProvenanceSource::PaperRecord,
                'original_amount_owed' => '1350.50',
                'amount_owed' => '1350.50',
                'status' => App\\Enums\\ObligationStatus::Active,
                'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-20 03:00:00', 'UTC'),
                'assigned_date_unknown' => false,
            ]);

            $maySubmission = App\\Models\\PaymentSubmission::query()->create([
                'member_id' => $member->id,
                'created_by_user_id' => $memberUser->id,
                'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                'submitted_amount' => '1350.50',
                'status' => App\\Enums\\PaymentSubmissionStatus::AwaitingReview,
            ]);
            App\\Models\\PaymentSubmissionObligation::query()->create([
                'payment_submission_id' => $maySubmission->id,
                'obligation_id' => $mayAwaiting->id,
            ]);
            App\\Models\\PaymentReviewAttempt::query()->create([
                'payment_submission_id' => $maySubmission->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => true,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                'submitted_amount' => '1350.50',
                'claimed_obligations_snapshot' => [[
                    'obligationId' => (string) $mayAwaiting->id,
                    'title' => $balanceDef->title,
                    'obligationKind' => App\\Enums\\ObligationKind::HistoricalBalance->value,
                    'fiscalYearLabel' => null,
                    'coveredPeriodLabel' => 'FY 2023-2024',
                    'amountOwed' => '1350.50',
                ]],
                'submitted_at' => Carbon\\CarbonImmutable::parse('2026-06-05 04:00:00', 'UTC'),
                'submitted_date_unknown' => false,
                'proof_file_missing' => true,
                'decision' => App\\Enums\\PaymentReviewDecision::Pending,
            ]);

            App\\Models\\Obligation::query()->create([
                'member_id' => $member->id,
                'obligation_kind' => App\\Enums\\ObligationKind::HistoricalBalance,
                'balance_definition_id' => $balanceDef->id,
                'covered_period_label' => 'Undated Paper Ledger',
                'provenance_source' => App\\Enums\\ObligationProvenanceSource::PaperRecord,
                'original_amount_owed' => '975.25',
                'amount_owed' => '975.25',
                'status' => App\\Enums\\ObligationStatus::Active,
                'assigned_at' => null,
                'assigned_date_unknown' => true,
            ]);

            $undatedPaid = App\\Models\\Obligation::query()->create([
                'member_id' => $member->id,
                'obligation_kind' => App\\Enums\\ObligationKind::HistoricalBalance,
                'balance_definition_id' => $balanceDef->id,
                'covered_period_label' => 'Undated Already Settled',
                'provenance_source' => App\\Enums\\ObligationProvenanceSource::PaperRecord,
                'original_amount_owed' => '2100.00',
                'amount_owed' => '2100.00',
                'status' => App\\Enums\\ObligationStatus::Active,
                'assigned_at' => null,
                'assigned_date_unknown' => true,
            ]);
            $undatedConfirmed = App\\Models\\ConfirmedPayment::query()->create([
                'member_id' => $member->id,
                'confirmed_amount' => '2100.00',
                'approved_by_user_id' => $verifier->id,
                'approved_at' => null,
                'approval_date_unknown' => true,
            ]);
            App\\Models\\PaymentAllocation::query()->create([
                'confirmed_payment_id' => $undatedConfirmed->id,
                'obligation_id' => $undatedPaid->id,
                'allocated_amount' => '2100.00',
            ]);
        `;

        execFileSync('php', ['artisan', 'tinker', `--execute=${phpCode}`], {
            env: testDbEnv,
            stdio: 'pipe',
        });

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        expect(
            (
                await page.request.get(
                    '/staff/finance/reports/outstanding?month=2026-05',
                )
            ).status(),
        ).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/verified-collections$/,
        );

        await page
            .getByRole('navigation', { name: 'Operational financial reports' })
            .getByRole('link', {
                name: 'Outstanding & Awaiting Review (FR-03)',
            })
            .click();
        await expect(page).toHaveURL(/\/staff\/finance\/reports\/outstanding/);

        await page.getByLabel('Reporting month (Asia/Manila)').fill('2026-05');
        await page.getByRole('button', { name: 'Run report' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/outstanding\?month=2026-05$/,
        );

        await expect(
            page.getByRole('heading', {
                name: 'Monthly Outstanding & Proof Awaiting Review — May 2026',
            }),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Current Outstanding Obligations Assigned in May 2026 — Not Historical Month-End Balances',
            ),
        ).toBeVisible();
        await expect(
            page.getByText('May Unpaid Dues Assessment'),
        ).toBeVisible();
        await expect(page.getByText('FY 2023-2024')).toBeVisible();
        await expect(page.getByText('PHP 4,250.50').first()).toBeVisible();

        const fr03Reconciliation = page.getByRole('region', {
            name: 'Undated Historical Records Reconciliation Callout',
        });
        await expect(fr03Reconciliation).toBeVisible();
        await expect(fr03Reconciliation).toContainText('PHP 975.25');
        await expect(fr03Reconciliation).toContainText('assigned_at');

        await page
            .getByLabel('Settlement status')
            .selectOption('awaiting_review');
        await page.getByRole('button', { name: 'Run report' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/outstanding\?month=2026-05&status=awaiting_review$/,
        );
        await expect(page.getByText('May Unpaid Dues Assessment')).toBeHidden();
        await expect(page.getByText('FY 2023-2024')).toBeVisible();
        await expect(
            page.getByText('Pending verification — not recognized collections'),
        ).toBeVisible();

        await page.getByLabel('Reporting month (Asia/Manila)').fill('2026-06');
        await page
            .getByLabel('Settlement status')
            .selectOption('all_unsettled');
        await page.getByRole('button', { name: 'Run report' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/outstanding\?month=2026-06$/,
        );
        await expect(page.getByText('FY 2023-2024')).toBeHidden();
        await expect(
            page.getByText('No currently unsettled obligations matching'),
        ).toBeVisible();

        await page.goto('/staff/finance/reports/outstanding?month=2026-05');
        await page.emulateMedia({ media: 'print' });

        await expect(
            page.getByRole('navigation', { name: 'Primary navigation' }),
        ).toBeHidden();
        await expect(
            page.getByRole('button', { name: 'Print report' }),
        ).toBeHidden();
        await expect(
            page.getByRole('heading', {
                name: 'Monthly Outstanding & Proof Awaiting Review — May 2026',
            }),
        ).toBeVisible();
        await expect(page.locator('footer')).toContainText(
            'not a historical month-end outstanding balance',
        );
        await expect(
            page.getByRole('region', {
                name: 'Undated Historical Records Reconciliation Callout',
            }),
        ).toBeVisible();
        await expect(page.locator('tfoot')).toHaveCSS(
            'display',
            'table-row-group',
        );
        await expect(page.getByText(/Report-wide grand totals/i)).toBeVisible();
    });
});
