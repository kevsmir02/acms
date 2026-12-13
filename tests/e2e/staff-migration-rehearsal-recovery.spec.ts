import { execFileSync } from 'node:child_process';
import { rmSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('H8 conversion rehearsal, source freeze, single final delta, and joint recovery inspection', () => {
    test.afterEach(() => {
        for (const directory of [
            'storage/app/private/legacy-media',
            'storage/app/private/historical-cogs-artifacts',
            'storage/app/private/legacy-election-archives',
            'storage/app/private/rehearsal-recovery-bundles',
        ]) {
            rmSync(resolve(process.cwd(), directory), {
                recursive: true,
                force: true,
            });
        }

        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('inspects reconciled clean + frozen + final-delta rehearsals and verified joint recovery, and enforces 403 for unauthorized staff', async ({
        page,
    }) => {
        execFileSync(
            'php',
            [
                'artisan',
                'acms:rehearse-migration',
                '--mode=clean',
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--election-custodian=staff.elections.archive.custodian@synthetic.acms.test',
                '--authorization-ref=SYN-H8-E2E-CLEAN',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        const cleanRunId = execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute=echo App\\Models\\MigrationRehearsalRun::query()->latest("id")->value("id");',
            ],
            { env: testDbEnv, encoding: 'utf8' },
        ).trim();
        expect(cleanRunId).toMatch(/^\d+$/);

        execFileSync(
            'php',
            [
                'artisan',
                'acms:freeze-migration-source',
                `--rehearsal=${cleanRunId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H8-E2E-FREEZE',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        execFileSync(
            'php',
            [
                'artisan',
                'acms:rehearse-migration',
                '--mode=changed_input_final_delta',
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--election-custodian=staff.elections.archive.custodian@synthetic.acms.test',
                '--authorization-ref=SYN-H8-E2E-DELTA',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        const deltaRunId = execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute=echo App\\Models\\MigrationRehearsalRun::query()->latest("id")->value("id");',
            ],
            { env: testDbEnv, encoding: 'utf8' },
        ).trim();
        expect(deltaRunId).toMatch(/^\d+$/);

        execFileSync(
            'php',
            [
                'artisan',
                'acms:rehearsal-capture-recovery',
                `--rehearsal=${deltaRunId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H8-E2E-CAPTURE',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        const recoveryId = execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute=echo App\\Models\\MigrationRecoveryRehearsal::query()->latest("id")->value("id");',
            ],
            { env: testDbEnv, encoding: 'utf8' },
        ).trim();
        expect(recoveryId).toMatch(/^\d+$/);

        execFileSync(
            'php',
            [
                'artisan',
                'acms:rehearsal-restore-recovery',
                `--recovery=${recoveryId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H8-E2E-RESTORE',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation.viewer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        await page.getByRole('link', { name: 'Rehearsal & Recovery' }).click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/rehearsals$/,
        );

        await expect(
            page.getByTestId('rehearsal-authority-holds-alert'),
        ).toContainText('No Live Cutover Authorized');
        await expect(
            page.getByTestId('rehearsal-authority-holds-alert'),
        ).toContainText('Forward Repair');
        await expect(page.getByTestId('summary-rehearsal-runs')).toHaveText(
            '2',
        );
        await expect(page.getByTestId('summary-source-freezes')).toHaveText(
            '1',
        );
        await expect(
            page.getByTestId('summary-verified-recoveries'),
        ).toHaveText('1');

        const freezeRow = page.getByTestId(
            'freeze-row-synthetic-legacy-rehearsal-v1',
        );
        await expect(freezeRow).toContainText('Final Delta Applied Once');

        const recoveryRow = page.getByTestId(`recovery-row-${recoveryId}`);
        await expect(recoveryRow).toContainText('Restored & Verified');
        await expect(recoveryRow).toContainText('Within Proposed RTO');
        await expect(recoveryRow).toContainText('Counts 100%');
        await expect(recoveryRow).toContainText('SHA-256 100%');

        const deltaRow = page.getByTestId(`rehearsal-row-${deltaRunId}`);
        await expect(deltaRow).toContainText('Final Delta Applied Once');
        await deltaRow.getByRole('link', { name: 'Inspect evidence' }).click();
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/migration/reconciliation/rehearsals/${deltaRunId}$`,
            ),
        );

        await expect(
            page.getByTestId('rehearsal-detail-authority-holds'),
        ).toContainText('GATE-02');
        await expect(
            page.getByTestId('rehearsal-unaccounted-count'),
        ).toHaveText('0');
        await expect(page.getByRole('main')).toContainText('SHA-256 Verified');
        await expect(page.getByRole('main')).toContainText(
            'Denied as Required',
        );
        await expect(
            page.getByTestId(`detail-recovery-${recoveryId}`),
        ).toContainText('100% Counts, Totals, Hashes & 403s Verified');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        const forbiddenIndex = await page.request.get(
            '/staff/migration/reconciliation/rehearsals',
        );
        expect(forbiddenIndex.status()).toBe(403);

        const forbiddenDetail = await page.request.get(
            `/staff/migration/reconciliation/rehearsals/${deltaRunId}`,
        );
        expect(forbiddenDetail.status()).toBe(403);
    });
});
