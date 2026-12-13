import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function runArtisan(args: string[]): string {
    return execFileSync('php', ['artisan', ...args], {
        env: testDbEnv,
        encoding: 'utf-8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

test.describe('Historical COGS & control evidence retrieval, profile-change immutability, and GATE-06 holds', () => {
    test.afterEach(() => {
        runArtisan([
            'tinker',
            '--execute',
            '$disk = Illuminate\\Support\\Facades\\Storage::disk("historical_cogs_artifacts"); foreach ($disk->allFiles() as $f) { $disk->delete($f); }',
        ]);
        runArtisan(['acms:prepare-test-database', '--seed-synthetic']);
    });

    test('custodian retrieves all four classifications and identical original PDF after profile edit while member and unauthorized staff are denied', async ({
        page,
    }) => {
        const firstImportOutput = runArtisan([
            'acms:import-historical-cogs',
            '--synthetic',
            '--operator=staff.reconciliation@synthetic.acms.test',
            '--authorization-ref=SYN-H6-E2E-001',
        ]);
        expect(firstImportOutput).toContain('imported=6');
        expect(firstImportOutput).toContain('unchanged=0');

        const repeatImportOutput = runArtisan([
            'acms:import-historical-cogs',
            '--synthetic',
            '--operator=staff.reconciliation@synthetic.acms.test',
            '--authorization-ref=SYN-H6-E2E-002',
        ]);
        expect(repeatImportOutput).toContain('imported=0');
        expect(repeatImportOutput).toContain('unchanged=6');

        const commOnlyId = runArtisan([
            'tinker',
            '--execute',
            'echo App\\Models\\HistoricalCogsRecord::query()->where("legacy_source_record_ref", "hist-cogs-1006")->sole()->id;',
        ]).trim();

        const missingDocId = runArtisan([
            'tinker',
            '--execute',
            'echo App\\Models\\HistoricalCogsRecord::query()->where("legacy_source_record_ref", "hist-cogs-1002")->sole()->id;',
        ]).trim();

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.authority@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);

        await page
            .getByRole('navigation', { name: 'Primary navigation' })
            .getByRole('link', { name: 'Historical COGS' })
            .click();

        await expect(page).toHaveURL(/\/staff\/cogs\/historical$/);
        await expect(
            page.getByRole('heading', {
                name: 'Historical COGS & Control Evidence',
                level: 1,
            }),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Member Portal Historical Visibility Hold (GATE-06)',
            ),
        ).toBeVisible();

        await expect(page.getByText('PMA-HIST-2024-0001')).toBeVisible();
        await expect(page.getByText('PMA-HIST-2024-0002')).toBeVisible();
        await expect(
            page.getByText(
                'Original PDF missing — no fabricated PDF available.',
            ),
        ).toBeVisible();
        await expect(
            page
                .getByText(
                    'Held — excluded from operational COGS; no PDF served.',
                )
                .first(),
        ).toBeVisible();
        await expect(page.getByText('Blank Control Number')).toBeVisible();
        await expect(
            page.getByText(
                'Send metadata only — no preserved or fabricated PDF.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Evidence classification')
            .selectOption('communication_only');
        await expect(page).toHaveURL(
            /\/staff\/cogs\/historical\?classification=communication_only$/,
        );
        await expect(page.getByText('SYN-MAIL-2023-0912-004')).toBeVisible();
        await expect(
            page.getByRole('link', { name: /Download Original PDF/i }),
        ).toHaveCount(0);

        const commDownload = await page.request.get(
            `/historical-cogs/${commOnlyId}/download`,
        );
        expect(commDownload.status()).toBe(404);

        const missingDownload = await page.request.get(
            `/historical-cogs/${missingDocId}/download`,
        );
        expect(missingDownload.status()).toBe(404);

        await page.getByLabel('Evidence classification').selectOption('all');
        await expect(page).toHaveURL(/\/staff\/cogs\/historical$/);

        await page.getByRole('link', { name: 'PMA-HIST-2024-0001' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/historical\/\d+$/);

        const detailUrl = page.url();
        const idMatch = detailUrl.match(/\/staff\/cogs\/historical\/(\d+)$/);
        expect(idMatch).not.toBeNull();
        const issuedRecordId = idMatch![1];

        const downloadLink = page.getByRole('link', {
            name: 'Download Verified Original PDF',
        });
        await expect(downloadLink).toBeVisible();
        const downloadHref = await downloadLink.getAttribute('href');
        expect(downloadHref).toBeTruthy();

        const firstDownload = await page.request.get(downloadHref!);
        expect(firstDownload.status()).toBe(200);
        expect(firstDownload.headers()['content-type']).toContain(
            'application/pdf',
        );
        const firstBytes = await firstDownload.body();
        const firstSha256 = createHash('sha256')
            .update(firstBytes)
            .digest('hex');
        expect(firstSha256).toBe(
            '39bd6e6637116fa494065b3bb7faa516fbaac6f260492ba971acaae531907259',
        );
        expect(firstBytes.toString('latin1')).toContain('Elena Cruz Santos');

        runArtisan([
            'tinker',
            '--execute',
            'App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1001")->update(["first_name" => "Helena", "last_name" => "UpdatedProfile", "contact_email" => "helena.e2e@synthetic.acms.test", "prc_number" => "0099991"]);',
        ]);

        await page.reload();
        await expect(
            page.getByText('Helena Cruz UpdatedProfile'),
        ).toBeVisible();
        await expect(page.getByText('Elena Cruz Santos')).toBeVisible();

        const secondDownload = await page.request.get(downloadHref!);
        expect(secondDownload.status()).toBe(200);
        const secondBytes = await secondDownload.body();
        const secondSha256 = createHash('sha256')
            .update(secondBytes)
            .digest('hex');
        expect(secondSha256).toBe(firstSha256);
        expect(secondBytes.toString('latin1')).toContain('Elena Cruz Santos');
        expect(secondBytes.toString('latin1')).not.toContain('UpdatedProfile');

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/staff/cogs/historical');
        await expect(page.getByText('PMA-HIST-2024-0001')).toBeVisible();
        const mobileOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(mobileOverflow).toBe(false);

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.getByRole('link', { name: 'COGS Status' }).click();
        await expect(page).toHaveURL(/\/cogs-status$/);
        await expect(
            page.getByText(
                'Historical Pre-Cutover Certificates (GATE-06 Hold)',
            ),
        ).toBeVisible();
        await expect(page.getByText('PMA-HIST-2024-0001')).toHaveCount(0);

        const memberIndexAttempt = await page.request.get(
            '/staff/cogs/historical',
        );
        expect(memberIndexAttempt.status()).toBe(403);

        const memberDownloadAttempt = await page.request.get(
            `/historical-cogs/${issuedRecordId}/download`,
        );
        expect(memberDownloadAttempt.status()).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        const unauthorizedStaffIndex = await page.request.get(
            '/staff/cogs/historical',
        );
        expect(unauthorizedStaffIndex.status()).toBe(403);

        const unauthorizedStaffDownload = await page.request.get(
            `/historical-cogs/${issuedRecordId}/download`,
        );
        expect(unauthorizedStaffDownload.status()).toBe(403);
    });
});
