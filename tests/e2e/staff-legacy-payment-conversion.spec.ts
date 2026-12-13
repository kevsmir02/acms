import { execFileSync, spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('H4 resumable payment history conversion and reporting reconciliation workflow', () => {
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

    test('verifies interrupt, resume, idempotent replay, per-collection payment controls without netting, and FR-01/FR-02/FR-03 agreement', async ({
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
                '--authorization-ref=SYN-H2-E2E-PRE-H4',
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
                '--authorization-ref=SYN-H3-E2E-PRE-H4',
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
                'acms:convert-legacy-payments',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H4-E2E-01',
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
                '--execute=echo App\\Models\\LegacyConversionRun::query()->where("conversion_scope", "payments")->latest("id")->value("id");',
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
                'acms:convert-legacy-payments',
                `--resume-run=${runId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H4-E2E-01',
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
                'acms:convert-legacy-payments',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H4-E2E-02',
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

        const paymentControls = page.getByTestId(
            'converted-payments-by-source-collection',
        );
        await expect(paymentControls).toContainText('user_payments');
        await expect(paymentControls).toContainText('2,500.00');
        await expect(paymentControls).toContainText(
            'user_payments_archive_2024',
        );
        await expect(paymentControls).toContainText('negative — no netting');
        await expect(paymentControls).toContainText('user_balance');

        const ledger = page.getByTestId('conversion-runs-ledger');
        await expect(ledger).toContainText('4 runs');
        await expect(ledger).toContainText('payments-v1');
        await expect(ledger).toContainText('SYN-H4-E2E-01');
        await expect(ledger).toContainText('SYN-H4-E2E-02');
        await expect(ledger).toContainText('Resumed 1×');
        await expect(ledger).toContainText('unproven_pending_amount');
        await expect(ledger).toContainText(
            'unresolved_signed_payment_exception',
        );
        await expect(ledger).toContainText('missing_proof_binary');
        await expect(ledger).toContainText('orphan_member_reference');

        const stage3 = page.getByTestId('stage-3-production-readiness');
        await expect(stage3).toContainText('Not Ready');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/reports/);

        await page.goto(
            '/staff/finance/reports/verified-collections?month=2025-07',
        );
        await expect(page.getByRole('main')).toContainText('2,500.00');
        await expect(page.getByRole('main')).toContainText('Sample A Alpha');

        await page.goto(
            '/staff/finance/reports/recorded-activity?month=2025-07',
        );
        const fr01Callout = page.getByRole('region', {
            name: 'Undated Historical Records Reconciliation Callout',
        });
        await expect(fr01Callout).toBeVisible();
        await expect(fr01Callout).toContainText('2,500.00');

        await page.goto('/staff/finance/reports/outstanding?month=2025-07');
        const fr03Callout = page.getByRole('region', {
            name: 'Undated Historical Records Reconciliation Callout',
        });
        await expect(fr03Callout).toBeVisible();
        await expect(fr03Callout).toContainText('6,200.00');
    });
});
