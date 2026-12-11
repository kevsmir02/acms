import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Staff dues assessments and historical balances smoke', () => {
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

    test('assigns cohort dues assessment, encodes historical balance, revises unpaid dues with exact centavos, voids balance, and displays on member detail', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.assessments@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);

        const primaryNav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        await primaryNav
            .getByRole('link', { name: 'Assessments & Balances' })
            .click();

        await expect(page).toHaveURL(/\/staff\/finance\/assessments$/);
        await expect(
            page.getByRole('heading', {
                name: 'Assessments & Balances',
                level: 1,
            }),
        ).toBeVisible();

        await page.getByLabel('Assignment scope').selectOption('cohort');
        await page.getByRole('button', { name: 'Preview impact' }).click();
        await page
            .getByRole('button', {
                name: 'Confirm and assign 1 dues assessment',
            })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assigned 1 dues assessment.',
        );

        const duesCard = page.locator('article', {
            hasText: 'Synthetic Regular Annual Dues',
        });
        await expect(duesCard).toContainText('Marco Dizon Reyes');
        await expect(duesCard).toContainText('PHP 2,900.00');
        await expect(duesCard).toContainText('Original snapshot: PHP 2,900.00');

        await page.getByLabel('Historical amount owed (PHP)').fill('1250.35');
        await page
            .getByLabel('Covered period label')
            .fill('Pre-2024 Paper Ledger');
        await page.getByLabel('Provenance source').selectOption('paper_record');
        await page
            .getByLabel('Original assignment date/time (Asia/Manila)')
            .fill('2023-06-15T09:30');
        await page
            .getByLabel('Provenance reference notes (optional)')
            .fill('Treasurer ledger p. 14.');
        await page
            .getByRole('button', { name: 'Record historical balance' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Historical balance has been recorded.',
        );

        const balanceCard = page.locator('article', {
            hasText: 'Synthetic Historical Dues Arrears',
        });
        await expect(balanceCard).toContainText('PHP 1,250.35');
        await expect(balanceCard).toContainText('Paper Record');
        await expect(balanceCard).toContainText('Pre-2024 Paper Ledger');

        await duesCard.getByRole('button', { name: 'Revise unpaid' }).click();
        await duesCard.getByLabel('PMA Dues amount (PHP)').fill('1500.10');
        await duesCard
            .locator('label', { hasText: 'Exempt (0.00)' })
            .nth(1)
            .locator('input[type="checkbox"]')
            .check();
        await duesCard
            .getByLabel('Mutual Aid Dues amount (PHP)')
            .fill('500.20');
        await duesCard
            .getByLabel('Revision reason')
            .fill('Applied approved ACMS dues exemption.');
        await duesCard
            .getByLabel('External approval reference (optional)')
            .fill('BOARD-2026-15');
        await duesCard.getByRole('button', { name: 'Save revision' }).click();

        await expect(page.getByRole('status')).toContainText(
            'Obligation has been revised.',
        );
        await expect(duesCard).toContainText('PHP 2,000.30');
        await expect(duesCard).toContainText(
            'Original snapshot: PHP 2,900.00 (revised)',
        );
        await expect(duesCard).toContainText(
            'Applied approved ACMS dues exemption.',
        );

        await balanceCard.getByRole('button', { name: 'Void unpaid' }).click();
        await balanceCard
            .getByLabel('Void reason')
            .fill('Superseded by audited balance.');
        await balanceCard
            .getByRole('button', { name: 'Confirm void obligation' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Obligation has been voided.',
        );
        await expect(balanceCard).toContainText('Voided');

        await duesCard.getByRole('link', { name: 'Marco Dizon Reyes' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);
        await expect(
            page.getByText('Dues Assessments & Historical Balances'),
        ).toBeVisible();
        await expect(
            page.locator('article', {
                hasText: 'Synthetic Regular Annual Dues',
            }),
        ).toContainText('PHP 2,000.30');
    });

    test('hides assessments navigation and denies direct access for ordinary members', async ({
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
            nav.getByRole('link', { name: 'Assessments & Balances' }),
        ).toHaveCount(0);

        const response = await page.goto('/staff/finance/assessments');
        expect(response?.status()).toBe(403);
    });
});
