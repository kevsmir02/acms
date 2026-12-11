import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

const pmaStorageDir = path.resolve(
    process.cwd(),
    'storage/app/private/pma-remittance-filings',
);

function snapshotPmaFiles(): Set<string> {
    if (!fs.existsSync(pmaStorageDir)) {
        return new Set();
    }

    return new Set(fs.readdirSync(pmaStorageDir));
}

function cleanupNewPmaFiles(before: Set<string>): void {
    if (!fs.existsSync(pmaStorageDir)) {
        return;
    }

    for (const file of fs.readdirSync(pmaStorageDir)) {
        if (!before.has(file)) {
            fs.rmSync(path.join(pmaStorageDir, file), { force: true });
        }
    }
}

test.describe('PMA remittance filings and evidenced COGS control-number request links', () => {
    let existingPmaFiles = new Set<string>();

    test.beforeEach(() => {
        existingPmaFiles = snapshotPmaFiles();
    });

    test.afterEach(() => {
        cleanupNewPmaFiles(existingPmaFiles);
        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('records private PDF filing, downloads verified bytes, links evidenced COGS request, reopens filing and detail page, and denies unauthorized reports staff', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.filings@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);

        const sidebar = page.locator('aside[data-acms-shell-chrome="sidebar"]');
        await expect(sidebar.getByText('Certificates')).toBeVisible();
        await sidebar.getByRole('link', { name: 'PMA Filings' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);

        await page
            .getByRole('link', { name: 'Record PMA filing' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );

        const pdfBuffer = Buffer.from(
            '%PDF-1.4\n1 0 obj<<>>endobj\n%synthetic-e2e-pma-filing-july-2026\ntrailer<<>>\n%%EOF\n',
            'utf-8',
        );
        const expectedSha256 = crypto
            .createHash('sha256')
            .update(pdfBuffer)
            .digest('hex');

        await page.getByLabel('Report reference').fill('PMA-REM-2026-07-E2E');
        await page
            .getByLabel('Remittance date', { exact: true })
            .fill('2026-07-01');
        await page
            .getByLabel('Filing date unknown (preserve as unknown)')
            .check();
        await page.getByLabel('Filed report artifact').setInputFiles({
            name: 'pma-remittance-july-2026.pdf',
            mimeType: 'application/pdf',
            buffer: pdfBuffer,
        });
        await page
            .getByLabel('Provenance notes (optional)')
            .fill('Synthetic E2E private PDF remittance filing.');

        await page.getByRole('button', { name: 'Record filing' }).click();

        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);
        const filingUrl = page.url();

        await expect(page.getByRole('status').first()).toContainText(
            'Filed PMA remittance report recorded.',
        );
        await expect(
            page.getByRole('heading', {
                name: 'PMA-REM-2026-07-E2E',
                level: 1,
            }),
        ).toBeVisible();
        await expect(page.getByText('Jul 1, 2026')).toBeVisible();
        await expect(page.getByText('Date unknown')).toBeVisible();
        await expect(
            page.getByText('staff.pma.filings@synthetic.acms.test').first(),
        ).toBeVisible();
        await expect(page.getByText(expectedSha256)).toBeVisible();

        const downloadPromise = page.waitForEvent('download');
        await page
            .getByRole('link', { name: 'Download preserved artifact' })
            .click();
        const download = await downloadPromise;
        const downloadPath = await download.path();
        expect(downloadPath).not.toBeNull();
        const downloadedBytes = fs.readFileSync(downloadPath!);
        expect(downloadedBytes.equals(pdfBuffer)).toBe(true);
        const downloadedSha256 = crypto
            .createHash('sha256')
            .update(downloadedBytes)
            .digest('hex');
        expect(downloadedSha256).toBe(expectedSha256);

        await page.getByRole('button', { name: 'Link COGS request' }).click();
        await expect(page.getByLabel('COGS request reference')).toBeFocused();
        await expect(
            page.getByText('Enter the COGS control-number request reference.'),
        ).toBeVisible();

        const externalRef =
            'https://external.invalid/secretariat/cogs-e2e-2026-07';

        await page
            .getByLabel('COGS request reference')
            .fill('COGS-REQ-2026-07-E2E-01');
        await page
            .getByLabel('Relationship evidence basis')
            .fill(
                'Confirmed in PMA National acknowledgment email dated July 5, 2026 matching July remittance.',
            );
        await page
            .getByLabel('External custody reference (optional)')
            .fill(externalRef);
        await page
            .getByLabel(
                /I confirm that supporting evidence establishes this COGS control-number request belongs to filing/,
            )
            .check();

        await page.getByRole('button', { name: 'Link COGS request' }).click();

        await expect(page.getByRole('status').first()).toContainText(
            'COGS control-number request linked to filing.',
        );
        await expect(
            page.getByRole('link', { name: 'COGS-REQ-2026-07-E2E-01' }),
        ).toBeVisible();
        await expect(page.getByText(externalRef)).toBeVisible();
        await expect(page.locator(`a[href="${externalRef}"]`)).toHaveCount(0);

        await sidebar.getByRole('link', { name: 'PMA Filings' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);
        await expect(page.getByText('1 linked')).toBeVisible();

        await page.getByRole('link', { name: 'PMA-REM-2026-07-E2E' }).click();
        await expect(page).toHaveURL(filingUrl);
        await expect(page.getByText(expectedSha256)).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'COGS-REQ-2026-07-E2E-01' }),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'COGS-REQ-2026-07-E2E-01' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/\d+\/cogs-requests\/\d+$/,
        );
        const requestLinkUrl = page.url();

        await expect(
            page.getByRole('heading', {
                name: 'COGS-REQ-2026-07-E2E-01',
                level: 1,
            }),
        ).toBeVisible();
        await expect(page.getByText('Relationship confirmed')).toBeVisible();
        await expect(
            page.getByText(
                'Confirmed in PMA National acknowledgment email dated July 5, 2026 matching July remittance.',
            ),
        ).toBeVisible();
        await expect(page.getByText(externalRef)).toBeVisible();
        await expect(page.locator(`a[href="${externalRef}"]`)).toHaveCount(0);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/reports/);

        await expect(
            sidebar.getByRole('link', { name: 'PMA Filings' }),
        ).toHaveCount(0);
        await expect(
            sidebar.getByRole('link', { name: 'Record PMA Filing' }),
        ).toHaveCount(0);

        const deniedIndexResponse = await page.goto(
            '/staff/pma/remittance-filings',
        );
        expect(deniedIndexResponse?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();

        const deniedDetailResponse = await page.goto(requestLinkUrl);
        expect(deniedDetailResponse?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();
    });
});
