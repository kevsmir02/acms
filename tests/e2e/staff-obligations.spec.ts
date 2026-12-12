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

        await page
            .getByRole('button', { name: 'Assign dues assessment' })
            .click();
        const assignDialog = page.getByRole('dialog', {
            name: 'Assign Dues Assessment',
        });
        await assignDialog.getByLabel('Assignment scope').selectOption('batch');
        await assignDialog
            .getByLabel('Marco Dizon Reyes — Regular Member')
            .check();
        await assignDialog
            .getByRole('button', { name: 'Preview impact' })
            .click();
        await assignDialog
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

        await page
            .getByRole('button', { name: 'Encode historical balance' })
            .click();
        const balanceDialog = page.getByRole('dialog', {
            name: 'Encode Historical Balance',
        });
        await balanceDialog
            .getByLabel('Historical amount owed (PHP)')
            .fill('1250.35');
        await balanceDialog
            .getByLabel('Covered period label')
            .fill('Pre-2024 Paper Ledger');
        await balanceDialog
            .getByLabel('Provenance source')
            .selectOption('paper_record');
        await balanceDialog
            .getByLabel('Original assignment date/time (Asia/Manila)')
            .fill('2023-06-15T09:30');
        await balanceDialog
            .getByLabel('Provenance reference notes (optional)')
            .fill('Treasurer ledger p. 14.');
        await balanceDialog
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
        const reviseDialog = page.getByRole('dialog', {
            name: 'Revise Unpaid Obligation',
        });
        await reviseDialog.getByLabel('PMA Dues amount (PHP)').fill('1500.10');
        await reviseDialog
            .locator('label', { hasText: 'Exempt (0.00)' })
            .nth(1)
            .locator('input[type="checkbox"]')
            .check();
        await reviseDialog
            .getByLabel('Mutual Aid Dues amount (PHP)')
            .fill('500.20');
        await reviseDialog
            .getByLabel('Revision reason')
            .fill('Applied approved ACMS dues exemption.');
        await reviseDialog
            .getByLabel('External approval reference (optional)')
            .fill('BOARD-2026-15');
        await reviseDialog
            .getByRole('button', { name: 'Save revision' })
            .click();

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
        const voidDialog = page.getByRole('alertdialog', {
            name: 'Void Unpaid Obligation',
        });
        await voidDialog
            .getByLabel('Void reason')
            .fill('Superseded by audited balance.');
        await voidDialog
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
