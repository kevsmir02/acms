import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('F4 evidenced exemptions, exceptional charges, GATE-04 holds, and designation drift', () => {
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

    test('creates Past President schedule with dated evidence, holds Officer overlaps under GATE-04, refuses designation drift, and assigns documented zero-amount exemption', async ({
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
                $waived = App\\Models\\MembershipClassification::factory()->create([
                    'name' => 'Honorary Waived Member',
                    'is_active' => true,
                    'is_default' => false,
                ]);
                $fy = App\\Models\\FiscalYear::query()->where('label', 'FY 2025-2026')->firstOrFail();

                App\\Models\\Member::factory()->forClassification($regular)->create([
                    'first_name' => 'Patricio',
                    'last_name' => 'CleanPastPres',
                    'pma_number' => 'PMA-SYN-4001',
                    'standing' => App\\Enums\\MemberStanding::Active,
                    'designations' => ['Past President'],
                ]);
                App\\Models\\Member::factory()->forClassification($waived)->create([
                    'first_name' => 'Zenaida',
                    'last_name' => 'ZeroWaiver',
                    'pma_number' => 'PMA-SYN-4002',
                    'standing' => App\\Enums\\MemberStanding::Active,
                    'designations' => [],
                ]);

                $zeroSchedule = App\\Models\\FeeSchedule::factory()->create([
                    'name' => 'Synthetic Documented Zero Waiver',
                    'kind' => App\\Enums\\FeeScheduleKind::AnnualDues,
                    'fiscal_year_id' => $fy->id,
                    'membership_classification_id' => $waived->id,
                    'nominal_total' => '0.00',
                    'exemption_metadata' => [
                        'ruleLabel' => 'Documented Full Waiver',
                        'notes' => 'Authorized synthetic zero-dues exemption.',
                        'exemptComponents' => ['pma_dues', 'acms_dues', 'mutual_aid_dues'],
                    ],
                    'evidence_reference' => 'SYN-WAIVER-E2E-01',
                    'is_active' => true,
                    'deactivated_at' => null,
                ]);
                App\\Models\\FeeScheduleComponent::factory()->create([
                    'fee_schedule_id' => $zeroSchedule->id,
                    'component_type' => App\\Enums\\FeeScheduleComponentType::PmaDues,
                    'label' => 'PMA Dues',
                    'amount' => '0.00',
                    'is_exempt' => true,
                    'sort_order' => 0,
                ]);
                App\\Models\\FeeScheduleComponent::factory()->create([
                    'fee_schedule_id' => $zeroSchedule->id,
                    'component_type' => App\\Enums\\FeeScheduleComponentType::AcmsDues,
                    'label' => 'ACMS Dues',
                    'amount' => '0.00',
                    'is_exempt' => true,
                    'sort_order' => 1,
                ]);
                App\\Models\\FeeScheduleComponent::factory()->create([
                    'fee_schedule_id' => $zeroSchedule->id,
                    'component_type' => App\\Enums\\FeeScheduleComponentType::MutualAidDues,
                    'label' => 'Mutual Aid Dues',
                    'amount' => '0.00',
                    'is_exempt' => true,
                    'sort_order' => 2,
                ]);

                $operator = App\\Models\\User::query()
                    ->where('email', App\\Support\\SyntheticFixtures\\SyntheticFixtureSeeder::STAFF_FINANCE_ASSESSMENTS_EMAIL)
                    ->firstOrFail();
                $operator->grantPermission(App\\Enums\\Permission::ManageFinanceSchedules);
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

        await page.goto('/staff/finance/fee-schedules');
        await page.getByRole('button', { name: 'Add fee schedule' }).click();

        const scheduleDialog = page.getByRole('dialog', {
            name: 'Add Fee Schedule',
        });
        await scheduleDialog
            .getByLabel('Schedule name')
            .fill('Synthetic Regular Past President Dues');
        await scheduleDialog
            .getByLabel('Fiscal year')
            .selectOption({ label: 'FY 2025-2026 (2025-06-01 to 2026-05-31)' });
        await scheduleDialog
            .getByLabel('Target classification (optional)')
            .selectOption({ label: 'Regular Member' });
        await scheduleDialog
            .getByLabel('Target designation (optional)')
            .selectOption('Past President');

        await expect(
            scheduleDialog.getByText(
                'Officer designation exemptions and overlaps remain unavailable for automatic targeting pending GATE-04.',
            ),
        ).toBeVisible();

        await scheduleDialog
            .getByLabel('PMA Dues amount (PHP)')
            .fill('1500.00');
        await scheduleDialog
            .locator('input[data-error-target="components.1.is_exempt"]')
            .check();
        await scheduleDialog
            .getByLabel('Mutual Aid Dues amount (PHP)')
            .fill('200.00');
        await scheduleDialog
            .getByLabel('Exemption rule label (optional)')
            .fill('Past President ACMS Dues Exemption');
        await scheduleDialog
            .getByLabel('Evidence reference (optional)')
            .fill('SYN-PP-E2E-2025');

        await expect(
            scheduleDialog.getByTestId('new_schedule-derived-total'),
        ).toContainText('PHP');
        await expect(
            scheduleDialog.getByTestId('new_schedule-derived-total'),
        ).toContainText('1,700.00');

        await scheduleDialog
            .getByRole('button', { name: 'Add fee schedule' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Fee schedule "Synthetic Regular Past President Dues" has been created.',
        );

        await page.goto('/staff/finance/assessments');
        await page
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();

        const assignDialog = page.getByRole('dialog', {
            name: 'Assign Dues Assessment',
        });
        const scheduleSelect = assignDialog.getByLabel('Active fee schedule');
        const ppOptionValue = await scheduleSelect
            .locator('option', {
                hasText: 'Synthetic Regular Past President Dues',
            })
            .getAttribute('value');
        expect(ppOptionValue).not.toBeNull();
        await scheduleSelect.selectOption(ppOptionValue as string);

        await expect(
            assignDialog.getByText('Target designation: Past President'),
        ).toBeVisible();
        await expect(
            assignDialog.getByText('Evidence ref: SYN-PP-E2E-2025'),
        ).toBeVisible();

        await assignDialog
            .getByLabel('Assignment scope')
            .selectOption('cohort');
        await assignDialog
            .getByRole('button', { name: 'Preview impact' })
            .click();

        await expect(
            assignDialog.getByText('Held from automatic assignment (GATE-04):'),
        ).toBeVisible();
        await expect(
            assignDialog.getByText(
                'Unsupported Past President + Officer overlap for Marco Dizon Reyes is held pending GATE-04.',
            ),
        ).toBeVisible();
        await expect(
            assignDialog.getByText(
                'Confirmation required: Assign 1 dues assessment totaling PHP 1,700.00.',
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
                $member = App\\Models\\Member::query()->where('pma_number', 'PMA-SYN-4001')->firstOrFail();
                $member->update(['designations' => ['Past President', 'Officer']]);
                `,
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        await assignDialog
            .getByRole('button', {
                name: 'Confirm and assign 1 dues assessment',
            })
            .click();

        await expect(assignDialog.getByRole('alert')).toContainText(
            'Member eligibility, existing obligations, or the selected fee schedule changed since preview. Refresh the preview and confirm again.',
        );

        execFileSync(
            'php',
            [
                '-r',
                `
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                $member = App\\Models\\Member::query()->where('pma_number', 'PMA-SYN-4001')->firstOrFail();
                $member->update(['designations' => ['Past President']]);
                `,
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        await assignDialog
            .getByRole('button', { name: 'Refresh preview' })
            .click();
        await expect(
            assignDialog.getByText(
                'Confirmation required: Assign 1 dues assessment totaling PHP 1,700.00.',
            ),
        ).toBeVisible();
        await assignDialog
            .getByRole('button', {
                name: 'Confirm and assign 1 dues assessment',
            })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assigned 1 dues assessment.',
        );

        await page
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();
        const zeroDialog = page.getByRole('dialog', {
            name: 'Assign Dues Assessment',
        });
        const zeroOptionValue = await zeroDialog
            .getByLabel('Active fee schedule')
            .locator('option', {
                hasText: 'Synthetic Documented Zero Waiver',
            })
            .getAttribute('value');
        expect(zeroOptionValue).not.toBeNull();
        await zeroDialog
            .getByLabel('Active fee schedule')
            .selectOption(zeroOptionValue as string);
        await zeroDialog.getByLabel('Assignment scope').selectOption('cohort');
        await zeroDialog
            .getByRole('button', { name: 'Preview impact' })
            .click();

        await expect(
            zeroDialog.getByText(
                'Documented zero-amount exemption outcome (PHP 0.00): Documented Full Waiver',
            ),
        ).toBeVisible();
        await zeroDialog
            .getByRole('button', {
                name: 'Confirm and assign 1 dues assessment',
            })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assigned 1 dues assessment.',
        );
    });
});
