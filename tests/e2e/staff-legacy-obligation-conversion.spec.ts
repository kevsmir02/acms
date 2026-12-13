import { execFileSync, spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('H3 resumable obligations and signed historical balances conversion workflow', () => {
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

    test('verifies interrupt, resume, idempotent replay, separate provenance subtotals on reconciliation dashboard, and FR-03 undated callout', async ({
        page,
    }) => {
        execFileSync(
            'php',
            ['artisan', 'acms:stage-legacy-dataset', '--synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        const batchId = execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute=echo App\\Models\\LegacyImportBatch::query()->latest("id")->value("id");',
            ],
            {
                env: testDbEnv,
                encoding: 'utf8',
            },
        ).trim();

        expect(batchId).toMatch(/^\d+$/);

        execFileSync(
            'php',
            [
                'artisan',
                'acms:convert-legacy-members',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H2-E2E-PRE-H3',
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        const interruptResult = spawnSync(
            'php',
            [
                'artisan',
                'acms:convert-legacy-obligations',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H3-E2E-01',
                '--max-units=4',
            ],
            {
                env: testDbEnv,
                encoding: 'utf8',
            },
        );
        expect(interruptResult.status).toBe(2);

        const runId = execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute=echo App\\Models\\LegacyConversionRun::query()->where("conversion_scope", "obligations")->latest("id")->value("id");',
            ],
            {
                env: testDbEnv,
                encoding: 'utf8',
            },
        ).trim();

        expect(runId).toMatch(/^\d+$/);

        execFileSync(
            'php',
            [
                'artisan',
                'acms:convert-legacy-obligations',
                `--resume-run=${runId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H3-E2E-01',
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        execFileSync(
            'php',
            [
                'artisan',
                'acms:convert-legacy-obligations',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H3-E2E-02',
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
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

        const stage2 = page.getByTestId('stage-2-conversion-completeness');
        await expect(stage2).toContainText('Converted: 7 / 35');

        const sourceSubtotals = page.getByTestId(
            'converted-obligations-by-provenance-source',
        );
        await expect(sourceSubtotals).toContainText('Paper Record');
        await expect(sourceSubtotals).toContainText('1,500.00');
        await expect(sourceSubtotals).toContainText('Legacy Current');
        await expect(sourceSubtotals).toContainText('7,200.00');
        await expect(sourceSubtotals).toContainText('Legacy Archive');

        const ledger = page.getByTestId('conversion-runs-ledger');
        await expect(ledger).toContainText('3 runs');
        await expect(ledger).toContainText('obligations-v1');
        await expect(ledger).toContainText('SYN-H3-E2E-01');
        await expect(ledger).toContainText('SYN-H3-E2E-02');
        await expect(ledger).toContainText('Resumed 1×');
        await expect(ledger).toContainText('user_payments::5001');
        await expect(ledger).toContainText('user_balance::8001');
        await expect(ledger).toContainText('Reused (idempotent)');
        await expect(ledger).toContainText('unresolved_signed_exception');
        await expect(ledger).toContainText('unresolved_overlap');
        await expect(ledger).toContainText('orphan_member_reference');

        const stage3 = page.getByTestId('stage-3-production-readiness');
        await expect(stage3).toContainText('Not Ready');
        await expect(stage3).toContainText('Synthetic rehearsal dataset');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/reports/);

        await page.goto('/staff/finance/reports/outstanding?month=2025-07');
        const callout = page.getByRole('region', {
            name: 'Undated Historical Records Reconciliation Callout',
        });
        await expect(callout).toBeVisible();
        await expect(callout).toContainText('8,700.00');

        const undatedSubtotals = page.getByTestId(
            'undated-provenance-subtotals',
        );
        await expect(undatedSubtotals).toContainText('Paper Record');
        await expect(undatedSubtotals).toContainText('1,500.00');
        await expect(undatedSubtotals).toContainText('Legacy Current');
        await expect(undatedSubtotals).toContainText('7,200.00');
    });
});
