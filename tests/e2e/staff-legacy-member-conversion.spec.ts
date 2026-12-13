import { execFileSync, spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('H2 resumable approved Member history conversion workflow', () => {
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

    test('verifies interrupt, resume, idempotent rerun, reconciliation ledger, usable roster, held identities, and not-ready production gate', async ({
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

        const interruptResult = spawnSync(
            'php',
            [
                'artisan',
                'acms:convert-legacy-members',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H2-E2E-01',
                '--max-units=2',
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
                '--execute=echo App\\Models\\LegacyConversionRun::query()->latest("id")->value("id");',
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
                'acms:convert-legacy-members',
                `--resume-run=${runId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H2-E2E-01',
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
                'acms:convert-legacy-members',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H2-E2E-02',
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
        await expect(stage2).toContainText('Converted: 3 / 35');

        const ledger = page.getByTestId('conversion-runs-ledger');
        await expect(ledger).toContainText('2 runs');
        await expect(ledger).toContainText('SYN-H2-E2E-01');
        await expect(ledger).toContainText('SYN-H2-E2E-02');
        await expect(ledger).toContainText('members-v1');
        await expect(ledger).toContainText('Resumed 1×');
        await expect(ledger).toContainText('users::101');
        await expect(ledger).toContainText('users::106');
        await expect(ledger).toContainText('users::107');
        await expect(ledger).toContainText('Reused (idempotent)');
        await expect(ledger).toContainText('unresolved_identity_candidate');

        const stage3 = page.getByTestId('stage-3-production-readiness');
        await expect(stage3).toContainText('Not Ready');
        await expect(stage3).toContainText('Synthetic rehearsal dataset');
        await expect(stage3).toContainText(
            'T-01 Production database extraction & cutover authorization',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await expect(
            page.getByRole('link', { name: 'Alpha, Sample A', exact: true }),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'Zeta, Sample', exact: true }),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'Eta, Sample', exact: true }),
        ).toBeVisible();
        await expect(page.getByText('Beta, Sample')).toHaveCount(0);
        await expect(page.getByText('Theta, Sample')).toHaveCount(0);

        await page
            .getByRole('link', { name: 'Eta, Sample', exact: true })
            .click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);
        await expect(page.getByText('Sample Eta')).toBeVisible();
        await expect(page.getByText('Life Member').first()).toBeVisible();
        await expect(page.getByText('SYN-PRC-0107')).toBeVisible();
    });
});
