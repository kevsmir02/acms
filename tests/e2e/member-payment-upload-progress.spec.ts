import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

const proofStorageDir = path.resolve(
    process.cwd(),
    'storage/app/private/payment-proofs',
);

function snapshotProofFiles(): Set<string> {
    if (!fs.existsSync(proofStorageDir)) {
        return new Set();
    }

    return new Set(fs.readdirSync(proofStorageDir));
}

function cleanupNewProofFiles(before: Set<string>): void {
    if (!fs.existsSync(proofStorageDir)) {
        return;
    }

    for (const file of fs.readdirSync(proofStorageDir)) {
        if (!before.has(file)) {
            fs.rmSync(path.join(proofStorageDir, file), { force: true });
        }
    }
}

test.describe('Member payment proof upload in-flight lock and progress', () => {
    let existingProofFiles = new Set<string>();

    test.beforeEach(() => {
        existingProofFiles = snapshotProofFiles();
    });

    test.afterEach(() => {
        cleanupNewProofFiles(existingProofFiles);
        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('disables upload controls and shows upload progress while throttled submission is in flight', async ({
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

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.goto('/obligations');
        await expect(
            page.getByRole('heading', { name: 'My Obligations', level: 1 }),
        ).toBeVisible();

        const checkbox = page.locator('input[name="obligation_ids[]"]').first();
        await checkbox.check();
        await page.getByRole('button', { name: 'Use selected total' }).click();

        const padding = '0'.repeat(256 * 1024);
        const pdfBuffer = Buffer.from(
            `%PDF-1.4\n%${padding}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n`,
            'utf-8',
        );
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'throttled-deposit-slip.pdf',
                mimeType: 'application/pdf',
                buffer: pdfBuffer,
            });

        const cdp = await page.context().newCDPSession(page);
        await cdp.send('Network.enable');
        await cdp.send('Network.emulateNetworkConditions', {
            offline: false,
            latency: 50,
            downloadThroughput: -1,
            uploadThroughput: 32 * 1024,
        });

        try {
            await page
                .getByRole('button', { name: 'Submit payment proof' })
                .click();

            await expect(
                page.getByRole('button', { name: 'Replace file…' }),
            ).toBeDisabled();
            await expect(
                page.getByRole('button', { name: /Remove file/ }),
            ).toBeDisabled();
            await expect(
                page.getByLabel('Bank transfer or deposit slip file'),
            ).toBeDisabled();
            await expect(page.getByText(/uploading \d+ %/)).toBeVisible();
            await expect(page.locator('.bg-brand-green-600')).toBeVisible();
        } finally {
            await cdp.send('Network.emulateNetworkConditions', {
                offline: false,
                latency: 0,
                downloadThroughput: -1,
                uploadThroughput: -1,
            });
        }

        await expect(page.getByRole('status')).toContainText(
            'Your payment proof has been submitted for review.',
        );
    });
});
