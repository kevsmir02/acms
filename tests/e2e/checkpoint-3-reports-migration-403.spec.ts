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

test.describe('Checkpoint 3 — FR-03 multi-page PDF, Migration Reconciliation Detail, and Branded 403', () => {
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

    test('verifies FR-03 committed month navigation, empty-month validation, responsive layout, and actual multi-page PDF output', async ({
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
                for ($i = 1; $i <= 34; $i++) {
                    $m = App\\Models\\Member::factory()->forClassification($regular)->create([
                        'first_name' => 'PdfPhysician'.$i,
                        'last_name' => sprintf('MultiPage%02d', $i),
                        'pma_number' => sprintf('PMA-PDF-%04d', $i),
                    ]);
                    App\\Models\\Obligation::factory()->create([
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
                        'assigned_at' => Carbon\\CarbonImmutable::parse('2026-05-03 03:00:00', 'UTC')->addHours($i),
                        'assigned_date_unknown' => false,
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

        await page.goto('/staff/finance/reports/outstanding?month=2026-05');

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
        }

        await expect(page.locator('table tbody tr')).toHaveCount(34);

        const prevLink = page.getByRole('link', { name: 'Previous month' });
        await expect(prevLink).toHaveAttribute('href', /month=2026-04$/);

        await page
            .getByLabel('Settlement status')
            .selectOption('awaiting_review');
        await expect(prevLink).toHaveAttribute('href', /month=2026-04$/);
        await expect(prevLink).not.toHaveAttribute('href', /awaiting_review/);

        await page.getByLabel('Reporting month (Asia/Manila)').fill('');
        await page.getByRole('button', { name: 'Run report' }).click();
        await expect(page.getByRole('alert')).toContainText(
            'Select a reporting month before running the report.',
        );
        await page.getByLabel('Reporting month (Asia/Manila)').fill('2026-05');

        await page.setViewportSize({ width: 390, height: 844 });
        const mobileOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(mobileOverflow).toBe(false);
        await expect(page.locator('table')).toBeVisible();

        await page.setViewportSize({ width: 1440, height: 900 });
        await page.emulateMedia({ media: 'print' });

        const pdfBuffer = await page.pdf({
            format: 'A4',
            landscape: true,
            printBackground: true,
        });

        expect(pdfBuffer.subarray(0, 5).toString('ascii')).toBe('%PDF-');
        expect(countPdfPages(pdfBuffer)).toBeGreaterThanOrEqual(2);
    });

    test('verifies Migration Reconciliation Detail stage jump links, non-color-only negative labels, complete Stage 3 buckets, pagination, and on-demand disposition dialog', async ({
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

        await page
            .getByRole('link', { name: 'Inspect batch reconciliation' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/\d+$/,
        );

        const stageNav = page.getByRole('navigation', {
            name: 'Reconciliation stage navigation',
        });
        await expect(
            stageNav.getByRole('link', { name: 'Stage 1: Staging' }),
        ).toBeVisible();
        await expect(
            stageNav.getByRole('link', { name: 'Stage 2: Conversion' }),
        ).toBeVisible();
        await expect(
            stageNav.getByRole('link', { name: 'Stage 3: Readiness' }),
        ).toBeVisible();

        const stage1 = page.getByTestId('stage-1-staging-completeness');
        await expect(stage1).toContainText('(contains negative source amount)');
        await expect(stage1).toContainText('(negative source amount)');

        const stage3 = page.getByTestId('stage-3-production-readiness');
        await expect(stage3).toContainText('Unclassified');
        await expect(stage3).toContainText('Source gaps');
        await expect(stage3).toContainText('Conversion defects');
        await expect(stage3).toContainText('Requires adjudication');
        await expect(stage3).toContainText('Resolved');

        await expect(page.locator('textarea[name="rationale"]')).toHaveCount(0);
        await expect(
            page.locator('[data-testid^="discrepancy-card-"]'),
        ).toHaveCount(20);
        await expect(
            page.getByRole('navigation', {
                name: 'Migration discrepancies pagination',
            }),
        ).toBeVisible();

        const statusSelect = page
            .getByTestId('discrepancy-filter-form')
            .getByLabel('Disposition status');
        await expect(statusSelect).toContainText('Accepted source gap');
        await expect(statusSelect).not.toContainText('accepted_source_gap');

        await page.getByRole('link', { name: 'Next' }).click();
        await expect(page).toHaveURL(/page=2/);

        const firstCard = page
            .locator('[data-testid^="discrepancy-card-"]')
            .first();
        await firstCard
            .getByRole('button', { name: 'Record disposition' })
            .click();

        const dialog = page.getByRole('dialog', {
            name: 'Record Discrepancy Disposition',
        });
        await expect(dialog).toBeVisible();

        const rationale = dialog.getByLabel('Rationale');
        await rationale.fill('Testing deliberate submit only.');
        await rationale.press('Control+Enter');
        await expect(dialog).toBeVisible();

        page.once('dialog', async (confirmDialog) => {
            await confirmDialog.accept();
        });
        await dialog.getByRole('button', { name: 'Cancel' }).click();
        await expect(dialog).toBeHidden();
    });

    test('verifies branded HTTP 403 styling and recovery controls', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const response = await page.goto('/staff/finance/reports/outstanding');
        expect(response?.status()).toBe(403);
        await expect(page.getByText('HTTP 403')).toBeVisible();
        await expect(
            page.getByRole('heading', { name: 'Access denied', level: 1 }),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'Return to My Profile' }),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Sign out' }),
        ).toBeVisible();
    });
});
