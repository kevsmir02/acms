import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Authoritative batch and cohort dues assessment preview and drift guard', () => {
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

    test('displays fiscal year and classification clarity, supports cohort and batch preview confirmation, keeps individual unobstructed, and refuses drift with refresh preview', async ({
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
                $fy2026 = App\\Models\\FiscalYear::factory()->forStartYear(2026)->create(['label' => 'FY 2026-2027']);
                $schedule2026 = App\\Models\\FeeSchedule::factory()->create([
                    'name' => 'Synthetic Regular Annual Dues',
                    'kind' => App\\Enums\\FeeScheduleKind::AnnualDues,
                    'fiscal_year_id' => $fy2026->id,
                    'membership_classification_id' => $regular->id,
                    'nominal_total' => '3100.00',
                    'is_active' => true,
                    'deactivated_at' => null,
                ]);
                App\\Models\\FeeScheduleComponent::factory()->create([
                    'fee_schedule_id' => $schedule2026->id,
                    'component_type' => App\\Enums\\FeeScheduleComponentType::PmaDues,
                    'label' => 'PMA Dues',
                    'amount' => '1600.00',
                    'is_exempt' => false,
                    'sort_order' => 0,
                ]);
                App\\Models\\FeeScheduleComponent::factory()->create([
                    'fee_schedule_id' => $schedule2026->id,
                    'component_type' => App\\Enums\\FeeScheduleComponentType::AcmsDues,
                    'label' => 'ACMS Dues',
                    'amount' => '1000.00',
                    'is_exempt' => false,
                    'sort_order' => 1,
                ]);
                App\\Models\\FeeScheduleComponent::factory()->create([
                    'fee_schedule_id' => $schedule2026->id,
                    'component_type' => App\\Enums\\FeeScheduleComponentType::MutualAidDues,
                    'label' => 'Mutual Aid Dues',
                    'amount' => '500.00',
                    'is_exempt' => false,
                    'sort_order' => 2,
                ]);
                App\\Models\\Member::factory()->forClassification($regular)->create([
                    'first_name' => 'Clara',
                    'last_name' => 'Bautista',
                    'pma_number' => 'PMA-SYN-1003',
                    'standing' => App\\Enums\\MemberStanding::Inactive,
                    'designations' => [],
                ]);
                App\\Models\\Member::factory()->forClassification($regular)->create([
                    'first_name' => 'Carla',
                    'last_name' => 'Lim',
                    'pma_number' => 'PMA-SYN-1005',
                    'standing' => App\\Enums\\MemberStanding::Active,
                    'designations' => [],
                ]);
                `,
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.assessments@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto('/staff/finance/assessments');
        await page
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();
        const assignDialog = page.getByRole('dialog', {
            name: 'Assign Dues Assessment',
        });

        const scheduleSelect = assignDialog.getByLabel('Active fee schedule');
        await expect(scheduleSelect).toContainText(
            'Synthetic Regular Annual Dues — FY 2025-2026 · Regular Member (PHP 2,900.00)',
        );
        await expect(scheduleSelect).toContainText(
            'Synthetic Regular Annual Dues — FY 2026-2027 · Regular Member (PHP 3,100.00)',
        );

        await expect(
            assignDialog.getByText('Schedule Snapshot Preview: PHP 2,900.00'),
        ).toBeVisible();
        await expect(
            assignDialog.getByText('Fiscal year: FY 2025-2026'),
        ).toBeVisible();
        await expect(
            assignDialog.getByText('Target classification: Regular Member'),
        ).toBeVisible();

        await assignDialog
            .getByLabel('Assignment scope')
            .selectOption('individual');
        await assignDialog.getByLabel('Target member').click();
        await page
            .getByPlaceholder('Search by name, PMA number, or PRC number…')
            .fill('Marco Dizon Reyes');
        await page.getByRole('option', { name: /Marco Dizon Reyes/ }).click();
        await assignDialog
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assigned 1 dues assessment.',
        );

        await page
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();
        const batchDialog = page.getByRole('dialog', {
            name: 'Assign Dues Assessment',
        });
        const batchScheduleSelect = batchDialog.getByLabel(
            'Active fee schedule',
        );
        const fy2026OptionValue = await batchScheduleSelect
            .locator('option', { hasText: 'FY 2026-2027' })
            .getAttribute('value');
        expect(fy2026OptionValue).not.toBeNull();
        await batchScheduleSelect.selectOption(fy2026OptionValue as string);

        await expect(
            batchDialog.getByText('Schedule Snapshot Preview: PHP 3,100.00'),
        ).toBeVisible();
        await expect(
            batchDialog.getByText('Fiscal year: FY 2026-2027'),
        ).toBeVisible();

        await batchDialog.getByLabel('Assignment scope').selectOption('batch');
        const confirmButton = batchDialog.getByRole('button', {
            name: /Confirm and assign/,
        });
        await expect(confirmButton).toBeDisabled();

        await batchDialog
            .getByLabel('Elena Cruz Santos — Life Member - Past President')
            .check();
        await batchDialog
            .getByLabel('Marco Dizon Reyes — Regular Member')
            .check();
        await batchDialog
            .getByRole('button', { name: 'Preview impact' })
            .click();

        await expect(
            batchDialog.getByText('Authoritative Impact Preview'),
        ).toBeVisible();
        await expect(
            batchDialog.getByText('Excluded by classification mismatch'),
        ).toBeVisible();
        await expect(
            batchDialog.getByText(
                'Mismatched classification: Elena Cruz Santos',
            ),
        ).toBeVisible();
        await expect(confirmButton).toBeDisabled();

        await batchDialog
            .getByLabel('Elena Cruz Santos — Life Member - Past President')
            .uncheck();
        await expect(
            batchDialog.getByText('Authoritative Impact Preview'),
        ).toHaveCount(0);

        await batchDialog
            .getByRole('button', { name: 'Preview impact' })
            .click();
        await expect(
            batchDialog.getByText(
                'Confirmation required: Assign 1 dues assessment totaling PHP 3,100.00.',
            ),
        ).toBeVisible();
        await expect(
            batchDialog.getByRole('button', {
                name: 'Confirm and assign 1 dues assessment',
            }),
        ).toBeEnabled();
        await batchDialog
            .getByRole('button', {
                name: 'Confirm and assign 1 dues assessment',
            })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assigned 1 dues assessment.',
        );

        execFileSync(
            'php',
            [
                '-r',
                `
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                $fy2027 = App\\Models\\FiscalYear::factory()->forStartYear(2027)->create(['label' => 'FY 2027-2028']);
                $regular = App\\Models\\MembershipClassification::activeDefault();
                $s = App\\Models\\FeeSchedule::factory()->create([
                    'name' => 'Synthetic Regular Annual Dues',
                    'kind' => App\\Enums\\FeeScheduleKind::AnnualDues,
                    'fiscal_year_id' => $fy2027->id,
                    'membership_classification_id' => $regular->id,
                    'nominal_total' => '2900.00',
                    'is_active' => true,
                    'deactivated_at' => null,
                ]);
                App\\Models\\FeeScheduleComponent::factory()->create([
                    'fee_schedule_id' => $s->id,
                    'component_type' => App\\Enums\\FeeScheduleComponentType::PmaDues,
                    'label' => 'PMA Dues',
                    'amount' => '2900.00',
                    'is_exempt' => false,
                    'sort_order' => 0,
                ]);
                `,
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        await page.reload();
        await page
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();
        const cohortDialog = page.getByRole('dialog', {
            name: 'Assign Dues Assessment',
        });
        const fy2027OptionValue = await cohortDialog
            .getByLabel('Active fee schedule')
            .locator('option', { hasText: 'FY 2027-2028' })
            .getAttribute('value');
        expect(fy2027OptionValue).not.toBeNull();

        await cohortDialog
            .getByLabel('Active fee schedule')
            .selectOption(fy2027OptionValue as string);
        await cohortDialog
            .getByLabel('Assignment scope')
            .selectOption('cohort');
        await cohortDialog
            .getByRole('button', { name: 'Preview impact' })
            .click();

        await expect(
            cohortDialog.getByText('Excluded by standing'),
        ).toBeVisible();
        await expect(
            cohortDialog.getByText('Separated by society designation'),
        ).toBeVisible();
        await expect(
            cohortDialog.getByText(
                'Separated for explicit designation-aware assignment: Marco Dizon Reyes (Past President, Officer)',
            ),
        ).toBeVisible();
        await expect(
            cohortDialog.getByText(
                'Confirmation required: Assign 1 dues assessment totaling PHP 2,900.00.',
            ),
        ).toBeVisible();

        execFileSync(
            'php',
            [
                '-r',
                `
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                $regular = App\\Models\\MembershipClassification::activeDefault();
                App\\Models\\Member::factory()->forClassification($regular)->create([
                    'first_name' => 'Diego',
                    'last_name' => 'Navarro',
                    'pma_number' => 'PMA-SYN-1004',
                    'standing' => App\\Enums\\MemberStanding::Active,
                ]);
                `,
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        await cohortDialog
            .getByRole('button', {
                name: 'Confirm and assign 1 dues assessment',
            })
            .click();

        await expect(cohortDialog.getByRole('alert')).toContainText(
            'Member eligibility, existing obligations, or the selected fee schedule changed since preview. Refresh the preview and confirm again.',
        );
        await expect(
            cohortDialog.getByRole('button', { name: 'Refresh preview' }),
        ).toBeVisible();

        await cohortDialog
            .getByRole('button', { name: 'Refresh preview' })
            .click();
        await expect(
            cohortDialog.getByText(
                'Confirmation required: Assign 2 dues assessments totaling PHP 5,800.00.',
            ),
        ).toBeVisible();

        await cohortDialog
            .getByRole('button', {
                name: 'Confirm and assign 2 dues assessments',
            })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assigned 2 dues assessments.',
        );
    });
});
