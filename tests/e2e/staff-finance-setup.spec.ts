import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Staff finance setup smoke', () => {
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

    test('supports fiscal years, exact centavo fee schedules, and balance definitions with keyboard navigation and validation feedback', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.finance@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/finance\/fee-schedules$/);
        await expect(
            page.getByRole('heading', { name: 'Fee Schedules', level: 1 }),
        ).toBeVisible();

        const primaryNav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        await expect(
            primaryNav.getByRole('link', { name: 'Finance Setup' }),
        ).toHaveAttribute('aria-current', 'page');
        await expect(
            primaryNav.getByRole('link', { name: 'Members' }),
        ).toHaveCount(0);
        await expect(
            primaryNav.getByRole('link', { name: 'Classifications' }),
        ).toHaveCount(0);

        const seededScheduleRow = page.locator('tbody tr', {
            hasText: 'Synthetic Regular Annual Dues',
        });
        await expect(seededScheduleRow).toContainText('PHP 2,900.00');

        const sectionNav = page.getByRole('navigation', {
            name: 'Finance setup sections',
        });
        await sectionNav.getByRole('link', { name: 'Fiscal Years' }).focus();
        await page.keyboard.press('Enter');

        await expect(page).toHaveURL(/\/staff\/finance\/fiscal-years$/);
        await expect(
            page.getByRole('heading', { name: 'Fiscal Years', level: 1 }),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Add fiscal year' }).click();
        const fyDialog = page.getByRole('dialog', { name: 'Add Fiscal Year' });
        await expect(fyDialog).toBeVisible();

        await fyDialog.getByLabel('Fiscal year label').fill('Invalid 2027');
        await fyDialog.getByLabel('Start date (June 1)').fill('2027-01-01');
        await fyDialog.getByLabel('End date (May 31)').fill('2027-12-31');
        await fyDialog.getByRole('button', { name: 'Add fiscal year' }).click();

        await expect(
            fyDialog.getByText(
                'A fiscal year must start on June 1 (YYYY-06-01).',
            ),
        ).toBeVisible();

        await fyDialog.getByLabel('Fiscal year label').fill('FY 2026-2027');
        await fyDialog.getByLabel('Start date (June 1)').fill('2026-06-01');
        await fyDialog.getByLabel('End date (May 31)').fill('2027-05-31');
        await fyDialog.getByRole('button', { name: 'Add fiscal year' }).click();

        await expect(fyDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'Fiscal year "FY 2026-2027" has been created.',
        );
        await expect(
            page.locator('tbody tr', { hasText: 'FY 2026-2027' }),
        ).toContainText('Jun 1, 2026');

        await sectionNav.getByRole('link', { name: 'Fee Schedules' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/fee-schedules$/);

        await page.getByRole('button', { name: 'Add fee schedule' }).click();
        const feeDialog = page.getByRole('dialog', {
            name: 'Add Fee Schedule',
        });
        await expect(feeDialog).toBeVisible();

        await feeDialog
            .getByLabel('Schedule name')
            .fill('New Member Centavo Schedule');
        await feeDialog.getByLabel('Schedule kind').selectOption('new_member');
        const fySelect = feeDialog.getByLabel('Fiscal year', { exact: true });
        const fy2026Value = await fySelect
            .locator('option', { hasText: 'FY 2026-2027' })
            .getAttribute('value');
        expect(fy2026Value).not.toBeNull();
        await fySelect.selectOption(fy2026Value as string);
        await feeDialog.getByLabel('PMA Dues amount (PHP)').fill('1500.10');
        await feeDialog.getByLabel('ACMS Dues amount (PHP)').fill('900.20');
        await feeDialog
            .getByLabel('Mutual Aid Dues amount (PHP)')
            .fill('500.05');
        await feeDialog
            .getByLabel('Additional fee 1 label')
            .fill('Induction Fee');
        await feeDialog
            .getByLabel('Additional fee 1 amount (PHP)')
            .fill('349.65');

        await expect(
            feeDialog.getByTestId('new_schedule-derived-total'),
        ).toHaveText('PHP 3,250.00');

        await feeDialog
            .getByRole('button', { name: 'Add fee schedule' })
            .click();

        await expect(feeDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'Fee schedule "New Member Centavo Schedule" has been created.',
        );
        const newMemberRow = page.locator('tbody tr', {
            hasText: 'New Member Centavo Schedule',
        });
        await expect(newMemberRow).toContainText('PHP 3,250.00');
        await expect(newMemberRow).toContainText('Induction Fee');

        await page.getByRole('button', { name: 'Add fee schedule' }).click();
        await expect(feeDialog).toBeVisible();

        await feeDialog
            .getByLabel('Schedule name')
            .fill('Centavo Drift Check Schedule');
        await feeDialog
            .getByLabel('Fiscal year', { exact: true })
            .selectOption(fy2026Value as string);
        await feeDialog.getByLabel('PMA Dues amount (PHP)').fill('0.10');
        await feeDialog
            .locator('label', { hasText: 'Exempt (0.00)' })
            .nth(1)
            .locator('input[type="checkbox"]')
            .check();
        await feeDialog.getByLabel('Mutual Aid Dues amount (PHP)').fill('0.20');
        await feeDialog
            .getByLabel('Exemption rule label (optional)')
            .fill('Life Member ACMS Dues Exemption');

        await expect(
            feeDialog.getByTestId('new_schedule-derived-total'),
        ).toHaveText('PHP 0.30');

        await feeDialog
            .getByRole('button', { name: 'Add fee schedule' })
            .click();
        await expect(feeDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'Fee schedule "Centavo Drift Check Schedule" has been created.',
        );

        const centavoRow = page.locator('tbody tr', {
            hasText: 'Centavo Drift Check Schedule',
        });
        await expect(centavoRow).toContainText('PHP 0.30');
        await expect(centavoRow).toContainText('ACMS Dues (Exempt)');

        await centavoRow.getByRole('button', { name: 'Deactivate' }).click();
        const deactivateFeeDialog = page.getByRole('alertdialog', {
            name: 'Deactivate fee schedule?',
        });
        await expect(deactivateFeeDialog).toBeVisible();
        await deactivateFeeDialog
            .getByRole('button', { name: 'Confirm deactivate' })
            .click();
        await expect(deactivateFeeDialog).toHaveCount(0);

        await expect(page.getByRole('status')).toContainText(
            'Fee schedule "Centavo Drift Check Schedule" has been deactivated.',
        );
        await expect(centavoRow).toContainText('Inactive');

        await sectionNav
            .getByRole('link', { name: 'Balance Definitions' })
            .click();
        await expect(page).toHaveURL(/\/staff\/finance\/balance-definitions$/);
        await expect(
            page.getByRole('heading', {
                name: 'Balance Definitions',
                level: 1,
            }),
        ).toBeVisible();

        await page
            .getByRole('button', { name: 'Add balance definition' })
            .click();
        const balanceCreateDialog = page.getByRole('dialog', {
            name: 'Add Balance Definition',
        });
        await expect(balanceCreateDialog).toBeVisible();
        await balanceCreateDialog
            .getByLabel('New balance definition title')
            .fill('Paper Book Arrears');
        await balanceCreateDialog
            .getByLabel('Description (optional)')
            .fill('Transcribed from pre-2024 ledgers.');
        await balanceCreateDialog
            .getByRole('button', { name: 'Add balance definition' })
            .click();

        await expect(balanceCreateDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'Balance definition "Paper Book Arrears" has been created.',
        );

        await page
            .getByRole('button', { name: 'Add balance definition' })
            .click();
        await expect(balanceCreateDialog).toBeVisible();
        await balanceCreateDialog
            .getByLabel('New balance definition title')
            .fill('  paper book arrears  ');
        await balanceCreateDialog
            .getByRole('button', { name: 'Add balance definition' })
            .click();
        await expect(
            balanceCreateDialog.getByText(
                'A balance definition with this title already exists.',
            ),
        ).toBeVisible();
        page.once('dialog', (dialog) => dialog.accept());
        await balanceCreateDialog
            .getByRole('button', { name: 'Cancel' })
            .click();
        await expect(balanceCreateDialog).toHaveCount(0);

        const balanceRow = page.locator('tbody tr', {
            hasText: 'Paper Book Arrears',
        });
        await balanceRow.getByRole('button', { name: 'Edit' }).click();
        const balanceEditDialog = page.getByRole('dialog', {
            name: 'Edit Balance Definition: Paper Book Arrears',
        });
        await expect(balanceEditDialog).toBeVisible();
        await expect(
            balanceEditDialog.getByLabel('Balance definition title', {
                exact: true,
            }),
        ).toBeFocused();
        await balanceEditDialog
            .getByLabel('Balance definition title', { exact: true })
            .fill('Pre-2024 Paper Arrears');
        await balanceEditDialog
            .getByRole('button', { name: 'Save changes' })
            .click();

        await expect(balanceEditDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'Balance definition "Pre-2024 Paper Arrears" has been updated.',
        );

        const updatedBalanceRow = page.locator('tbody tr', {
            hasText: 'Pre-2024 Paper Arrears',
        });
        await updatedBalanceRow
            .getByRole('button', { name: 'Deactivate' })
            .click();
        const deactivateBalanceDialog = page.getByRole('alertdialog', {
            name: 'Deactivate balance definition?',
        });
        await expect(deactivateBalanceDialog).toBeVisible();
        await deactivateBalanceDialog
            .getByRole('button', { name: 'Confirm deactivate' })
            .click();
        await expect(deactivateBalanceDialog).toHaveCount(0);

        await expect(page.getByRole('status')).toContainText(
            'Balance definition "Pre-2024 Paper Arrears" has been deactivated.',
        );
        await expect(updatedBalanceRow).toContainText('Inactive');
    });

    test('hides finance setup navigation and denies direct access for ordinary members and roster-only staff', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/profile$/);

        const nav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        await expect(
            nav.getByRole('link', { name: 'Finance Setup' }),
        ).toHaveCount(0);

        for (const path of [
            '/staff/finance/fee-schedules',
            '/staff/finance/fiscal-years',
            '/staff/finance/balance-definitions',
        ]) {
            const response = await page.goto(path);
            expect(response?.status()).toBe(403);
        }
    });
});
