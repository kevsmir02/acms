import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Historical balance assigned_at blank default and provenance validation', () => {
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

    test('loads blank assigned_at, rejects blank submission inline, and records explicit Asia/Manila or unknown-date balance', async ({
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
            page.getByRole('heading', {
                name: 'Assessments & Balances',
                level: 1,
            }),
        ).toBeVisible();

        await page
            .getByRole('button', { name: 'Encode historical balance' })
            .click();
        const balanceDialog = page.getByRole('dialog', {
            name: 'Encode Historical Balance',
        });

        const assignedAtInput = balanceDialog.getByLabel(
            'Original assignment date/time (Asia/Manila)',
        );
        const unknownCheckbox = balanceDialog.getByLabel(
            'Original assignment date unknown (never fabricate timestamp)',
        );

        await expect(assignedAtInput).toHaveAttribute(
            'id',
            'balance_assigned_at',
        );
        await expect(assignedAtInput).toHaveAttribute('type', 'datetime-local');
        await expect(assignedAtInput).toHaveValue('');
        await expect(assignedAtInput).toBeEnabled();
        await expect(unknownCheckbox).not.toBeChecked();

        await balanceDialog
            .getByLabel('Historical amount owed (PHP)')
            .fill('1450.25');
        await balanceDialog
            .getByLabel('Covered period label')
            .fill('2022 Paper Ledger');
        await balanceDialog
            .getByLabel('Provenance source')
            .selectOption('paper_record');
        await balanceDialog
            .getByRole('button', { name: 'Record historical balance' })
            .click();

        await expect(assignedAtInput).toHaveAttribute('aria-invalid', 'true');
        await expect(
            balanceDialog.locator('#balance_assigned_at-error'),
        ).toContainText(
            'Provide an explicit assigned timestamp or mark the assignment date as unknown.',
        );
        await expect(
            page.locator('article', { hasText: '2022 Paper Ledger' }),
        ).toHaveCount(0);

        await unknownCheckbox.check();
        await expect(assignedAtInput).toBeDisabled();
        await expect(assignedAtInput).toHaveValue('');

        await unknownCheckbox.uncheck();
        await expect(assignedAtInput).toBeEnabled();
        await expect(assignedAtInput).toHaveValue('');

        await assignedAtInput.fill('2022-05-15T09:30');
        await balanceDialog
            .getByRole('button', { name: 'Record historical balance' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Historical balance has been recorded.',
        );
        await expect(balanceDialog).toBeHidden();

        const datedBalanceCard = page.locator('article', {
            hasText: '2022 Paper Ledger',
        });
        await expect(datedBalanceCard).toContainText('PHP 1,450.25');
        await expect(datedBalanceCard).toContainText('May 15, 2022');
        await expect(datedBalanceCard).toContainText('9:30 AM');
        await expect(datedBalanceCard).toContainText('Asia/Manila');

        await page
            .getByRole('button', { name: 'Encode historical balance' })
            .click();
        const secondBalanceDialog = page.getByRole('dialog', {
            name: 'Encode Historical Balance',
        });
        const secondAssignedAtInput = secondBalanceDialog.getByLabel(
            'Original assignment date/time (Asia/Manila)',
        );
        const secondUnknownCheckbox = secondBalanceDialog.getByLabel(
            'Original assignment date unknown (never fabricate timestamp)',
        );
        await expect(secondAssignedAtInput).toHaveValue('');
        await expect(secondAssignedAtInput).toBeEnabled();
        await expect(secondUnknownCheckbox).not.toBeChecked();

        await secondBalanceDialog
            .getByLabel('Historical amount owed (PHP)')
            .fill('620.00');
        await secondBalanceDialog
            .getByLabel('Covered period label')
            .fill('Undated Archive Balance');
        await secondBalanceDialog
            .getByLabel('Provenance source')
            .selectOption('legacy_archive');
        await secondUnknownCheckbox.check();
        await expect(secondAssignedAtInput).toBeDisabled();
        await secondBalanceDialog
            .getByRole('button', { name: 'Record historical balance' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Historical balance has been recorded.',
        );
        await expect(secondBalanceDialog).toBeHidden();

        const unknownBalanceCard = page.locator('article', {
            hasText: 'Undated Archive Balance',
        });
        await expect(unknownBalanceCard).toContainText('PHP 620.00');
        await expect(unknownBalanceCard).toContainText(
            'Original assignment date unknown',
        );
    });
});
