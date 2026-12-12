import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function seedConfirmedWrongYearPayment(): {
    submissionId: string;
    targetObligationId: string;
    reportMonth: string;
} {
    const script = [
        "require 'vendor/autoload.php';",
        "$app = require 'bootstrap/app.php';",
        '$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();',
        '$nowUtc = Carbon\\CarbonImmutable::now("UTC");',
        '$todayManila = $nowUtc->setTimezone(App\\Support\\Finance\\ManilaReportMonth::TIMEZONE);',
        '$member = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1002")->firstOrFail();',
        '$memberUser = App\\Models\\User::query()->where("email", App\\Support\\SyntheticFixtures\\SyntheticFixtureSeeder::SECOND_MEMBER_EMAIL)->firstOrFail();',
        '$verifier = App\\Models\\User::query()->where("email", App\\Support\\SyntheticFixtures\\SyntheticFixtureSeeder::STAFF_PAYMENT_VERIFIER_EMAIL)->firstOrFail();',
        '$fy2024 = App\\Models\\FiscalYear::query()->firstOrCreate(["starts_on" => "2024-06-01"], ["label" => "FY 2024-2025", "ends_on" => "2025-05-31"]);',
        '$fy2025 = App\\Models\\FiscalYear::query()->where("starts_on", "2025-06-01")->firstOrFail();',
        '$ob2024 = App\\Models\\Obligation::query()->create([',
        '  "member_id" => $member->id,',
        '  "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues,',
        '  "fiscal_year_id" => $fy2024->id,',
        '  "original_amount_owed" => "2900.00",',
        '  "amount_owed" => "2900.00",',
        '  "original_schedule_snapshot" => ["feeScheduleId" => "1", "name" => "Synthetic Regular Annual Dues 2024", "description" => null, "kind" => "annual_dues", "fiscalYearId" => (string) $fy2024->id, "fiscalYearLabel" => "FY 2024-2025", "membershipClassificationId" => (string) $member->membership_classification_id, "membershipClassificationName" => "Regular Member", "nominalTotal" => "2900.00"],',
        '  "status" => App\\Enums\\ObligationStatus::Active,',
        '  "assigned_at" => $nowUtc,',
        '  "assigned_date_unknown" => false,',
        ']);',
        '$ob2025 = App\\Models\\Obligation::query()->create([',
        '  "member_id" => $member->id,',
        '  "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues,',
        '  "fiscal_year_id" => $fy2025->id,',
        '  "original_amount_owed" => "2900.00",',
        '  "amount_owed" => "2900.00",',
        '  "original_schedule_snapshot" => ["feeScheduleId" => "2", "name" => "Synthetic Regular Annual Dues 2025", "description" => null, "kind" => "annual_dues", "fiscalYearId" => (string) $fy2025->id, "fiscalYearLabel" => "FY 2025-2026", "membershipClassificationId" => (string) $member->membership_classification_id, "membershipClassificationName" => "Regular Member", "nominalTotal" => "2900.00"],',
        '  "status" => App\\Enums\\ObligationStatus::Active,',
        '  "assigned_at" => $nowUtc,',
        '  "assigned_date_unknown" => false,',
        ']);',
        '$submission = App\\Models\\PaymentSubmission::query()->create([',
        '  "member_id" => $member->id,',
        '  "created_by_user_id" => $memberUser->id,',
        '  "submitted_by_role" => App\\Enums\\PaymentSubmitterRole::Member,',
        '  "submitted_amount" => "2900.00",',
        '  "transfer_date" => $todayManila->toDateString(),',
        '  "status" => App\\Enums\\PaymentSubmissionStatus::AwaitingReview,',
        ']);',
        'App\\Models\\PaymentSubmissionObligation::query()->create(["payment_submission_id" => $submission->id, "obligation_id" => $ob2025->id]);',
        '$attempt = App\\Models\\PaymentReviewAttempt::query()->create([',
        '  "payment_submission_id" => $submission->id,',
        '  "attempt_number" => 1,',
        '  "previous_attempt_id" => null,',
        '  "is_current" => true,',
        '  "submitted_by_user_id" => $memberUser->id,',
        '  "submitted_by_role" => App\\Enums\\PaymentSubmitterRole::Member,',
        '  "submitted_amount" => "2900.00",',
        '  "transfer_date" => $todayManila->toDateString(),',
        '  "claimed_obligations_snapshot" => [["obligationId" => (string) $ob2025->id, "title" => "Synthetic Regular Annual Dues 2025", "obligationKind" => "annual_dues", "fiscalYearLabel" => "FY 2025-2026", "coveredPeriodLabel" => null, "amountOwed" => "2900.00"]],',
        '  "submitted_at" => $nowUtc,',
        '  "submitted_date_unknown" => false,',
        '  "proof_disk" => "payment_proofs",',
        '  "proof_storage_key" => null,',
        '  "proof_mime_type" => "application/pdf",',
        '  "proof_size_bytes" => 128,',
        '  "proof_sha256" => hash("sha256", "e2e-f3-wrong-year"),',
        '  "proof_file_missing" => true,',
        '  "decision" => App\\Enums\\PaymentReviewDecision::Pending,',
        ']);',
        '$app->make(App\\Actions\\Finance\\ConfirmPaymentSubmission::class)->execute($verifier, $submission, $attempt->id, [["obligation_id" => $ob2025->id, "allocated_amount" => App\\Support\\Money\\Money::fromDecimalString("2900.00")]], "Initial verification on FY 2025-2026.");',
        'echo json_encode(["submissionId" => (string) $submission->id, "targetObligationId" => (string) $ob2024->id, "reportMonth" => $todayManila->format("Y-m")]);',
    ].join('\n');

    const output = execFileSync('php', ['-r', script], {
        env: testDbEnv,
        encoding: 'utf-8',
    });

    return JSON.parse(output.trim()) as {
        submissionId: string;
        targetObligationId: string;
        reportMonth: string;
    };
}

test.describe('F3 paid allocation correction under authority', () => {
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

    test('moves a synthetic wrong-year allocation under authority, enforces permission and authority gates, and reconciles member ledger and reports without double recognition', async ({
        page,
    }) => {
        const fixture = seedConfirmedWrongYearPayment();

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.goto(
            `/staff/finance/verifications/${fixture.submissionId}?status=confirmed`,
        );
        await expect(
            page.getByText('Synthetic Regular Annual Dues 2025').first(),
        ).toBeVisible();
        await expect(
            page.getByTestId('paid-allocation-correction-form-card'),
        ).toHaveCount(0);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.finance.corrections@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.goto(
            `/staff/finance/verifications/${fixture.submissionId}?status=confirmed`,
        );
        const formCard = page.getByTestId(
            'paid-allocation-correction-form-card',
        );
        await expect(formCard).toBeVisible();

        await formCard
            .getByLabel('Target active unpaid obligation (move to)')
            .selectOption(fixture.targetObligationId);
        await formCard
            .getByRole('button', { name: 'Review & record correction…' })
            .click();
        await expect(
            formCard
                .locator('p[role="alert"]')
                .filter({
                    hasText:
                        'An approved external authority reference is required for every paid allocation correction.',
                }),
        ).toBeVisible();
        await expect(
            page.getByTestId('paid-allocation-correction-history'),
        ).toHaveCount(0);

        await formCard
            .getByLabel('Correction classification')
            .selectOption('member_allocation_error');
        await formCard
            .getByLabel('External authority reference')
            .fill('SYN-FIN-E2E-2026-001');
        await formCard
            .getByLabel('Written reason')
            .fill(
                'Member paid for prior-year FY 2024-2025 arrears under approved synthetic authority.',
            );
        await formCard
            .getByRole('button', { name: 'Review & record correction…' })
            .click();

        const dialog = page.getByRole('alertdialog', {
            name: 'Confirm Authorized Paid Allocation Correction',
        });
        await expect(dialog).toBeVisible();
        await expect(dialog).toContainText('SYN-FIN-E2E-2026-001');
        await dialog
            .getByRole('button', { name: 'Confirm paid allocation correction' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'SYN-FIN-E2E-2026-001',
        );
        const historyCard = page.getByTestId(
            'paid-allocation-correction-history',
        );
        await expect(historyCard).toBeVisible();
        await expect(historyCard).toContainText('Member allocation error');
        await expect(historyCard).toContainText('SYN-FIN-E2E-2026-001');
        await expect(historyCard).toContainText('FY 2025-2026');
        await expect(historyCard).toContainText('FY 2024-2025');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.goto('/obligations');
        const correctionHistoryOnMember = page.getByTestId(
            `member-submission-corrections-${fixture.submissionId}`,
        );
        await expect(correctionHistoryOnMember).toBeVisible();
        await expect(correctionHistoryOnMember).toContainText(
            'SYN-FIN-E2E-2026-001',
        );
        await expect(correctionHistoryOnMember).toContainText(
            'Member allocation error',
        );
        await expect(
            page.getByText('Current effective allocation:'),
        ).toBeVisible();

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

        await page.goto(
            `/staff/finance/reports/verified-collections?month=${fixture.reportMonth}`,
        );
        await expect(page.getByText('1 confirmed payment in')).toBeVisible();
        await expect(
            page.getByText('Reallocated · Member allocation error'),
        ).toBeVisible();
        await expect(
            page.getByText('Auth: SYN-FIN-E2E-2026-001'),
        ).toBeVisible();
        await expect(
            page.getByText('Synthetic Regular Annual Dues 2024'),
        ).toBeVisible();

        await page.goto(
            `/staff/finance/reports/outstanding?month=${fixture.reportMonth}`,
        );
        await expect(
            page.getByText('Synthetic Regular Annual Dues 2025'),
        ).toBeVisible();
        await expect(
            page.getByText('Synthetic Regular Annual Dues 2024'),
        ).toHaveCount(0);
    });
});
