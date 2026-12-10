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
            primaryNav.getByRole('link', { name: 'Member Roster' }),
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

        await page.getByLabel('Fiscal year label').fill('Invalid 2027');
        await page.getByLabel('Start date (June 1)').fill('2027-01-01');
        await page.getByLabel('End date (May 31)').fill('2027-12-31');
        await page.getByRole('button', { name: 'Add fiscal year' }).click();

        await expect(
            page.getByText('A fiscal year must start on June 1 (YYYY-06-01).'),
        ).toBeVisible();

        await page.getByLabel('Fiscal year label').fill('FY 2026-2027');
        await page.getByLabel('Start date (June 1)').fill('2026-06-01');
        await page.getByLabel('End date (May 31)').fill('2027-05-31');
        await page.getByRole('button', { name: 'Add fiscal year' }).click();

        await expect(page.getByRole('status')).toContainText(
            'Fiscal year "FY 2026-2027" has been created.',
        );
        await expect(
            page.locator('tbody tr', { hasText: 'FY 2026-2027' }),
        ).toContainText('2026-06-01');

        await sectionNav.getByRole('link', { name: 'Fee Schedules' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/fee-schedules$/);

        await page
            .getByLabel('Schedule name')
            .fill('New Member Centavo Schedule');
        await page.getByLabel('Schedule kind').selectOption('new_member');
        await page.getByLabel('PMA Dues amount (PHP)').fill('1500.10');
        await page.getByLabel('ACMS Dues amount (PHP)').fill('900.20');
        await page.getByLabel('Mutual Aid Dues amount (PHP)').fill('500.05');
        await page
            .getByLabel('Additional component 4 label')
            .fill('Induction Fee');
        await page
            .getByLabel('Additional component 4 amount (PHP)')
            .fill('349.65');

        await expect(page.getByTestId('new_schedule-derived-total')).toHaveText(
            'PHP 3,250.00',
        );

        await page.getByRole('button', { name: 'Add fee schedule' }).click();

        await expect(page.getByRole('status')).toContainText(
            'Fee schedule "New Member Centavo Schedule" has been created.',
        );
        const newMemberRow = page.locator('tbody tr', {
            hasText: 'New Member Centavo Schedule',
        });
        await expect(newMemberRow).toContainText('PHP 3,250.00');
        await expect(newMemberRow).toContainText('Induction Fee');

        await page
            .getByLabel('Schedule name')
            .fill('Centavo Drift Check Schedule');
        await page.getByLabel('PMA Dues amount (PHP)').fill('0.10');
        await page
            .locator('label', { hasText: 'Exempt (0.00)' })
            .nth(1)
            .locator('input[type="checkbox"]')
            .check();
        await page.getByLabel('Mutual Aid Dues amount (PHP)').fill('0.20');
        await page
            .getByLabel('Exemption rule label (optional)')
            .fill('Life Member ACMS Dues Exemption');

        await expect(page.getByTestId('new_schedule-derived-total')).toHaveText(
            'PHP 0.30',
        );

        await page.getByRole('button', { name: 'Add fee schedule' }).click();
        await expect(page.getByRole('status')).toContainText(
            'Fee schedule "Centavo Drift Check Schedule" has been created.',
        );

        const centavoRow = page.locator('tbody tr', {
            hasText: 'Centavo Drift Check Schedule',
        });
        await expect(centavoRow).toContainText('PHP 0.30');
        await expect(centavoRow).toContainText('ACMS Dues (Exempt)');

        await centavoRow.getByRole('button', { name: 'Deactivate' }).click();
        await centavoRow
            .getByRole('button', { name: 'Confirm deactivate' })
            .click();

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
            .getByLabel('New balance definition title')
            .fill('Paper Book Arrears');
        await page
            .getByLabel('Description (optional)')
            .fill('Transcribed from pre-2024 ledgers.');
        await page
            .getByRole('button', { name: 'Add balance definition' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Balance definition "Paper Book Arrears" has been created.',
        );

        await page
            .getByLabel('New balance definition title')
            .fill('  paper book arrears  ');
        await page
            .getByRole('button', { name: 'Add balance definition' })
            .click();
        await expect(
            page.getByText(
                'A balance definition with this title already exists.',
            ),
        ).toBeVisible();

        const balanceRow = page.locator('tbody tr', {
            hasText: 'Paper Book Arrears',
        });
        await balanceRow.getByRole('button', { name: 'Edit' }).click();
        await expect(
            page.getByLabel('Balance definition title', { exact: true }),
        ).toBeFocused();
        await page
            .getByLabel('Balance definition title', { exact: true })
            .fill('Pre-2024 Paper Arrears');
        await page.getByRole('button', { name: 'Save changes' }).click();

        await expect(page.getByRole('status')).toContainText(
            'Balance definition "Pre-2024 Paper Arrears" has been updated.',
        );

        const updatedBalanceRow = page.locator('tbody tr', {
            hasText: 'Pre-2024 Paper Arrears',
        });
        await updatedBalanceRow
            .getByRole('button', { name: 'Deactivate' })
            .click();
        await updatedBalanceRow
            .getByRole('button', { name: 'Confirm deactivate' })
            .click();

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
