import { execFileSync } from 'node:child_process';
import { rmSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('H5 private legacy media recovery, provenance inspection, and restricted retrieval workflow', () => {
    test.afterEach(() => {
        rmSync(resolve(process.cwd(), 'storage/app/private/legacy-media'), {
            recursive: true,
            force: true,
        });

        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('recovers synthetic media with provenance, verifies historical read-only GIF download, keeps restricted items blocked, and enforces authorization', async ({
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
                '--authorization-ref=SYN-H2-E2E-PRE-H5',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        execFileSync(
            'php',
            [
                'artisan',
                'acms:convert-legacy-obligations',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H3-E2E-PRE-H5',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        execFileSync(
            'php',
            [
                'artisan',
                'acms:convert-legacy-payments',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H4-E2E-PRE-H5',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        execFileSync(
            'php',
            [
                'artisan',
                'acms:recover-legacy-media',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H5-E2E-01',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        execFileSync(
            'php',
            [
                'artisan',
                'acms:recover-legacy-media',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--authorization-ref=SYN-H5-E2E-RETRY',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        const artifactIdsJson = execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute=echo json_encode(App\\Models\\LegacyMediaArtifact::query()->pluck("id", "manifest_entry_key")->all());',
            ],
            {
                env: testDbEnv,
                encoding: 'utf8',
            },
        ).trim();

        const artifactIds = JSON.parse(artifactIdsJson) as Record<
            string,
            number
        >;
        expect(artifactIds['proof-5001-historical-gif']).toBeGreaterThan(0);
        expect(artifactIds['candidate-media-101-unbound']).toBeGreaterThan(0);
        expect(artifactIds['proof-5003-absent-original']).toBeGreaterThan(0);

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        await page
            .getByRole('link', { name: 'Legacy Media Provenance' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/media$/,
        );

        await expect(page.getByTestId('media-summary-recovered')).toHaveText(
            '5',
        );
        await expect(page.getByTestId('media-summary-unbound')).toHaveText('2');
        await expect(page.getByTestId('media-summary-absent')).toHaveText('1');
        await expect(page.getByTestId('media-summary-holds')).toHaveText('3');

        const v1Row = page.getByTestId('media-row-proof-5001-receipt-v1');
        await expect(v1Row).toContainText('receipt.png');
        await expect(v1Row).toContainText('v1');

        const v2Row = page.getByTestId(
            'media-row-proof-5001-receipt-same-basename-v2',
        );
        await expect(v2Row).toContainText('receipt.png');
        await expect(v2Row).toContainText('v2');

        const gifRow = page.getByTestId('media-row-proof-5001-historical-gif');
        await expect(gifRow).toContainText('Historical GIF (Read-Only)');
        await gifRow.getByRole('link', { name: 'Inspect provenance' }).click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/media\/\d+$/,
        );

        await expect(page.getByRole('main')).toContainText(
            'Historical Read-Only GIF Preservation',
        );
        await expect(page.getByRole('main')).toContainText(
            'Reused (Idempotent Replay)',
        );

        const downloadHref = await page
            .getByTestId('download-verified-media-link')
            .getAttribute('href');
        expect(downloadHref).toBeTruthy();

        const gifDownloadResponse = await page.request.get(
            downloadHref as string,
        );
        expect(gifDownloadResponse.status()).toBe(200);
        expect(gifDownloadResponse.headers()['content-type']).toContain(
            'image/gif',
        );
        expect(gifDownloadResponse.headers()['x-acms-media-read-only']).toBe(
            'true',
        );

        await page.goto(
            `/staff/migration/reconciliation/media/${artifactIds['candidate-media-101-unbound']}`,
        );
        await expect(page.getByRole('main')).toContainText(
            'Archived Without Fabricated Target',
        );
        await expect(page.getByTestId('restricted-media-alert')).toBeVisible();
        await expect(
            page.getByTestId('download-verified-media-link'),
        ).toHaveCount(0);

        const unboundDirectResponse = await page.request.get(
            `/legacy-media/${artifactIds['candidate-media-101-unbound']}`,
        );
        expect(unboundDirectResponse.status()).toBe(403);

        const absentDirectResponse = await page.request.get(
            `/legacy-media/${artifactIds['proof-5003-absent-original']}`,
        );
        expect(absentDirectResponse.status()).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        const forbiddenMediaPage = await page.request.get(
            '/staff/migration/reconciliation/media',
        );
        expect(forbiddenMediaPage.status()).toBe(403);

        const forbiddenDownload = await page.request.get(
            `/legacy-media/${artifactIds['proof-5001-historical-gif']}`,
        );
        expect(forbiddenDownload.status()).toBe(403);
    });
});
