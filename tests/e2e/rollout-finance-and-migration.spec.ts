import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function countPdfPages(pdfBuffer: Buffer): number {
    const content = pdfBuffer.toString('latin1');
    const matches = content.match(/\/Type\s*\/Page\b(?!s)/g);

    return matches ? matches.length : 0;
}

test.describe('Rollout — Finance & Migration (#37)', () => {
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

    test('preserves inactive catalogue editability, catalogue filtering, and sequential fiscal year quick-fill', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.finance@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/fee-schedules$/);

        const regularRow = page.locator('tbody tr', {
            hasText: 'Synthetic Regular Annual Dues',
        });
        await regularRow.getByRole('button', { name: 'Deactivate' }).click();
        await page
            .getByRole('alertdialog')
            .getByRole('button', { name: 'Confirm deactivate' })
            .click();
        await expect(regularRow).toContainText('Inactive');

        await page.getByLabel('Status').selectOption('inactive');
        await expect(page.locator('tbody tr')).toHaveCount(1);

        await regularRow.getByRole('button', { name: 'Edit' }).click();
        const editFeeDialog = page.getByRole('dialog', {
            name: /Edit Fee Schedule:/,
        });
        await expect(editFeeDialog).toBeVisible();
        await editFeeDialog
            .getByLabel('Description (optional)')
            .fill('Inactive schedule still editable per D-15.');
        await editFeeDialog
            .getByRole('button', { name: 'Save changes' })
            .click();
        await expect(editFeeDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'has been updated',
        );

        await page
            .getByRole('navigation', { name: 'Finance setup sections' })
            .getByRole('link', { name: 'Fiscal Years' })
            .click();
        await expect(page).toHaveURL(/\/staff\/finance\/fiscal-years$/);

        await page.getByRole('button', { name: 'Add fiscal year' }).click();
        const fyDialog = page.getByRole('dialog', { name: 'Add Fiscal Year' });
        await fyDialog.getByRole('button', { name: /Quick-fill FY/ }).click();
        await expect(fyDialog.getByLabel('Start date (June 1)')).toHaveValue(
            /^\d{4}-06-01$/,
        );
        await expect(fyDialog.getByLabel('End date (May 31)')).toHaveValue(
            /^\d{4}-05-31$/,
        );
        await fyDialog.getByRole('button', { name: 'Add fiscal year' }).click();
        await expect(fyDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'has been created',
        );

        await page
            .getByRole('navigation', { name: 'Finance setup sections' })
            .getByRole('link', { name: 'Balance Definitions' })
            .click();
        await expect(page).toHaveURL(/\/staff\/finance\/balance-definitions$/);

        const balanceRow = page.locator('tbody tr').first();
        await balanceRow.getByRole('button', { name: 'Deactivate' }).click();
        await page
            .getByRole('alertdialog')
            .getByRole('button', { name: 'Confirm deactivate' })
            .click();
        await expect(balanceRow).toContainText('Inactive');

        await balanceRow.getByRole('button', { name: 'Edit' }).click();
        const editBalanceDialog = page.getByRole('dialog', {
            name: /Edit Balance Definition:/,
        });
        await expect(editBalanceDialog).toBeVisible();
        await editBalanceDialog
            .getByLabel('Description', { exact: true })
            .fill('Inactive balance definition remains editable.');
        await editBalanceDialog
            .getByRole('button', { name: 'Save changes' })
            .click();
        await expect(editBalanceDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'has been updated',
        );
    });

    test('verifies FR-01 and FR-02 multi-allocation alignment, category badges, and actual multi-page PDF output', async ({
        page,
    }) => {
        execFileSync(
            'php',
            [
                '-r',
                `
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                $regular = App\\Models\\MembershipClassification::activeDefault();
                $fy = App\\Models\\FiscalYear::query()->firstOrFail();
                $balanceDef = App\\Models\\BalanceDefinition::query()->firstOrFail();
                $verifier = App\\Models\\User::query()->where('email', 'staff.verifier@synthetic.acms.test')->firstOrFail();

                for ($i = 1; $i <= 26; $i++) {
                    $m = App\\Models\\Member::factory()->forClassification($regular)->create([
                        'first_name' => 'ReportDoc'.$i,
                        'last_name' => sprintf('Multipage%02d', $i),
                        'pma_number' => sprintf('PMA-RPT-%04d', $i),
                    ]);
                    $u = App\\Models\\User::factory()->forMember($m)->create();

                    $dues = App\\Models\\Obligation::factory()->create([
                        'member_id' => $m->id,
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
                            'membershipClassificationId' => (string) $m->membership_classification_id,
                            'membershipClassificationName' => $m->membership_classification,
                            'nominalTotal' => '2900.00',
                        ],
                        'status' => App\\Enums\\ObligationStatus::Active,
                        'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-02 03:00:00', 'UTC'),
                        'assigned_date_unknown' => false,
                    ]);

                    $balance = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $m->id,
                        'original_amount_owed' => '1200.00',
                        'amount_owed' => '1200.00',
                        'covered_period_label' => 'Pre-2024 Ledger',
                        'status' => App\\Enums\\ObligationStatus::Active,
                        'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-02 03:00:00', 'UTC'),
                        'assigned_date_unknown' => false,
                    ]);

                    $submission = App\\Models\\PaymentSubmission::factory()->create([
                        'member_id' => $m->id,
                        'created_by_user_id' => $u->id,
                        'submitted_amount' => '4100.00',
                        'status' => App\\Enums\\PaymentSubmissionStatus::Confirmed,
                    ]);

                    App\\Models\\PaymentSubmissionObligation::query()->create([
                        'payment_submission_id' => $submission->id,
                        'obligation_id' => $dues->id,
                    ]);
                    App\\Models\\PaymentSubmissionObligation::query()->create([
                        'payment_submission_id' => $submission->id,
                        'obligation_id' => $balance->id,
                    ]);

                    $attempt = App\\Models\\PaymentReviewAttempt::factory()->create([
                        'payment_submission_id' => $submission->id,
                        'attempt_number' => 1,
                        'is_current' => true,
                        'submitted_by_user_id' => $u->id,
                        'submitted_amount' => '4100.00',
                        'claimed_obligations_snapshot' => [
                            [
                                'obligationId' => (string) $dues->id,
                                'title' => 'Synthetic Regular Annual Dues',
                                'obligationKind' => App\\Enums\\ObligationKind::AnnualDues->value,
                                'fiscalYearLabel' => $fy->label,
                                'coveredPeriodLabel' => null,
                                'amountOwed' => '2900.00',
                            ],
                            [
                                'obligationId' => (string) $balance->id,
                                'title' => $balanceDef->title,
                                'obligationKind' => App\\Enums\\ObligationKind::HistoricalBalance->value,
                                'fiscalYearLabel' => null,
                                'coveredPeriodLabel' => 'Pre-2024 Ledger',
                                'amountOwed' => '1200.00',
                            ],
                        ],
                        'submitted_at' => Carbon\\CarbonImmutable::parse('2026-05-10 04:00:00', 'UTC')->addHours($i),
                        'submitted_date_unknown' => false,
                        'decision' => App\\Enums\\PaymentReviewDecision::Approved,
                        'decided_by_user_id' => $verifier->id,
                        'decided_at' => Carbon\\CarbonImmutable::parse('2026-06-05 02:00:00', 'UTC')->addHours($i),
                    ]);

                    $confirmed = App\\Models\\ConfirmedPayment::query()->create([
                        'payment_submission_id' => $submission->id,
                        'payment_review_attempt_id' => $attempt->id,
                        'member_id' => $m->id,
                        'confirmed_amount' => '4100.00',
                        'approved_by_user_id' => $verifier->id,
                        'approved_at' => Carbon\\CarbonImmutable::parse('2026-06-05 02:00:00', 'UTC')->addHours($i),
                        'approval_date_unknown' => false,
                    ]);

                    App\\Models\\PaymentAllocation::query()->create([
                        'confirmed_payment_id' => $confirmed->id,
                        'obligation_id' => $dues->id,
                        'allocated_amount' => '2900.00',
                    ]);
                    App\\Models\\PaymentAllocation::query()->create([
                        'confirmed_payment_id' => $confirmed->id,
                        'obligation_id' => $balance->id,
                        'allocated_amount' => '1200.00',
                    ]);
                }
                `,
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/verified-collections$/,
        );

        await page.goto(
            '/staff/finance/reports/recorded-activity?month=2026-05',
        );
        await expect(
            page.locator('tbody').getByText('Dues assessment').first(),
        ).toBeVisible();
        await expect(
            page.locator('tbody').getByText('Historical balance').first(),
        ).toBeVisible();

        await page.setViewportSize({ width: 1440, height: 900 });
        await page.emulateMedia({ media: 'print' });
        const fr01Pdf = await page.pdf({
            format: 'A4',
            landscape: true,
            printBackground: true,
        });
        expect(fr01Pdf.subarray(0, 5).toString('ascii')).toBe('%PDF-');
        expect(countPdfPages(fr01Pdf)).toBeGreaterThanOrEqual(2);

        await page.emulateMedia({ media: 'screen' });
        await page.goto(
            '/staff/finance/reports/verified-collections?month=2026-06',
        );
        await expect(page.locator('tbody tr')).toHaveCount(52);

        await page.emulateMedia({ media: 'print' });
        const fr02Pdf = await page.pdf({
            format: 'A4',
            landscape: true,
            printBackground: true,
        });
        expect(fr02Pdf.subarray(0, 5).toString('ascii')).toBe('%PDF-');
        expect(countPdfPages(fr02Pdf)).toBeGreaterThanOrEqual(2);
    });

    test('verifies Migration Reconciliation Index removes duplicate readiness badge and formats staged timestamp in Asia/Manila', async ({
        page,
    }) => {
        execFileSync(
            'php',
            ['artisan', 'acms:stage-legacy-dataset', '--synthetic'],
            { env: testDbEnv, stdio: 'pipe' },
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        const batchCard = page.locator('[data-testid^="batch-card-"]').first();
        await expect(batchCard).toContainText('(Asia/Manila)');
        await expect(batchCard.getByText('Not Ready')).toHaveCount(1);
    });
});
