import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Checkpoint 3 — Verification Queue and Assessments & Balances', () => {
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

    test('verifies clipping-free Verification Queue pagination, search/flag filtering, filter preservation, and mobile layout', async ({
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
                $fy2024 = App\\Models\\FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
                $fy2025 = App\\Models\\FiscalYear::query()->where('label', 'FY 2025-2026')->firstOrFail();
                $member = App\\Models\\Member::query()->where('pma_number', 'PMA-SYN-1002')->firstOrFail();
                $memberUser = $member->signInAccount()->firstOrFail();
                App\\Models\\Obligation::factory()->create([
                    'member_id' => $member->id,
                    'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
                    'fiscal_year_id' => $fy2024->id,
                    'original_amount_owed' => '2500.00',
                    'amount_owed' => '2500.00',
                    'status' => App\\Enums\\ObligationStatus::Active,
                ]);
                for ($i = 1; $i <= 26; $i++) {
                    $m = $i === 1 ? $member : App\\Models\\Member::factory()->forClassification($regular)->create([
                        'first_name' => 'Physician'.$i,
                        'last_name' => sprintf('Queue%02d', $i),
                        'pma_number' => sprintf('PMA-Q-%04d', $i),
                    ]);
                    $u = $i === 1 ? $memberUser : App\\Models\\User::factory()->forMember($m)->create();
                    $o = App\\Models\\Obligation::factory()->create([
                        'member_id' => $m->id,
                        'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
                        'fiscal_year_id' => $fy2025->id,
                        'original_amount_owed' => '2900.00',
                        'amount_owed' => '2900.00',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);
                    $amount = $i === 2 ? '2000.00' : '2900.00';
                    $s = App\\Models\\PaymentSubmission::factory()->create([
                        'member_id' => $m->id,
                        'created_by_user_id' => $u->id,
                        'submitted_amount' => $amount,
                        'status' => App\\Enums\\PaymentSubmissionStatus::AwaitingReview,
                        'created_at' => now()->subMinutes(60 - $i),
                    ]);
                    App\\Models\\PaymentSubmissionObligation::query()->create([
                        'payment_submission_id' => $s->id,
                        'obligation_id' => $o->id,
                    ]);
                    App\\Models\\PaymentReviewAttempt::factory()->create([
                        'payment_submission_id' => $s->id,
                        'submitted_by_user_id' => $u->id,
                        'submitted_amount' => $amount,
                        'decision' => App\\Enums\\PaymentReviewDecision::Pending,
                    ]);
                }
                `,
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        for (const viewport of [
            { width: 1280, height: 800 },
            { width: 1440, height: 900 },
            { width: 1920, height: 1080 },
        ]) {
            await page.setViewportSize(viewport);
            const overflow = await page.evaluate(
                () => document.documentElement.scrollWidth > window.innerWidth,
            );
            expect(overflow).toBe(false);
            await expect(page.locator('table')).toBeVisible();
            await expect(page.locator('table thead th')).toHaveCount(6);
            await expect(
                page.getByRole('link', { name: 'Review submission' }).first(),
            ).toBeVisible();
        }

        await expect(
            page.getByText('Showing 1–25 of 26 submissions'),
        ).toBeVisible();
        await page.getByRole('link', { name: 'Next' }).click();
        await expect(page).toHaveURL(/page=2/);
        await expect(
            page.getByText('Showing 26–26 of 26 submissions'),
        ).toBeVisible();

        await page
            .getByLabel('Variance or arrears filter')
            .selectOption('shortfall');
        await page.getByRole('button', { name: 'Apply filters' }).click();
        await expect(page).toHaveURL(/review_flag=shortfall/);
        await expect(page).not.toHaveURL(/page=2/);
        await expect(
            page.getByText('Showing 1–1 of 1 submission'),
        ).toBeVisible();

        await page.getByRole('link', { name: 'Review submission' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/verifications\/\d+\?review_flag=shortfall/,
        );
        await page
            .getByRole('link', { name: 'Back to Verification Queue' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/verifications\?review_flag=shortfall/,
        );

        await page.setViewportSize({ width: 390, height: 844 });
        const mobileOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(mobileOverflow).toBe(false);
        await expect(
            page.getByRole('list', { name: 'Payment verification queue' }),
        ).toBeVisible();
    });

    test('verifies list-first Assessments & Balances overlays, searchable combobox, editable revision labels, dirty guard, and disabled Ctrl/Cmd+Enter', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.assessments@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto('/staff/finance/assessments');
        await expect(
            page.getByRole('heading', { name: 'Obligations Register' }),
        ).toBeVisible();
        await expect(page.getByRole('dialog')).toHaveCount(0);

        await page
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();
        const assignDialog = page.getByRole('dialog', {
            name: 'Assign Dues Assessment',
        });
        await assignDialog.getByLabel('Target member').click();
        await page
            .getByPlaceholder('Search by name, PMA number, or PRC number…')
            .fill('PMA-SYN-1002');
        await page.getByRole('option', { name: /Marco Dizon Reyes/ }).click();
        await assignDialog
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();
        await expect(page.getByRole('status')).toContainText(
            'Assigned 1 dues assessment.',
        );

        const duesCard = page.locator('article', {
            hasText: 'Synthetic Regular Annual Dues',
        });
        await duesCard.getByRole('button', { name: 'Revise unpaid' }).click();
        const reviseDialog = page.getByRole('dialog', {
            name: 'Revise Unpaid Obligation',
        });

        const firstLabelInput = reviseDialog
            .getByLabel('Component label')
            .first();
        await expect(firstLabelInput).toBeEditable();
        await firstLabelInput.fill('PMA National Dues (Revised)');

        const reasonTextarea = reviseDialog.getByLabel('Revision reason');
        await reasonTextarea.fill('Testing deliberate submit only.');
        await reasonTextarea.press('Control+Enter');
        await expect(reviseDialog).toBeVisible();

        let dialogCount = 0;
        page.on('dialog', async (dialog) => {
            dialogCount++;
            await dialog.dismiss();
        });
        await reviseDialog.getByRole('button', { name: 'Cancel' }).click();
        await expect.poll(() => dialogCount).toBe(1);
        await expect(reviseDialog).toBeVisible();

        await reviseDialog
            .getByRole('button', { name: 'Save revision' })
            .click();
        await expect(page.getByRole('status')).toContainText(
            'Obligation has been revised.',
        );
        await expect(duesCard).toContainText('PMA National Dues (Revised)');

        await page.getByLabel('Search obligations').fill('NonexistentQueryXYZ');
        await page.getByRole('button', { name: 'Apply' }).click();
        await expect(
            page.getByText('No obligations match the current filter.'),
        ).toBeVisible();
        await page
            .getByRole('button', { name: 'Clear filters' })
            .first()
            .click();
        await expect(duesCard).toBeVisible();
    });
});
