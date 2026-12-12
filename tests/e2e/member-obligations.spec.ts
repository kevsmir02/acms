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

test.describe('Member obligations and private payment proof submission smoke', () => {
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

    test('supports narrow mobile viewport obligations view, validation feedback, multi-obligation proof upload, authorized proof streaming, and peer denial', async ({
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
            .getByRole('button', { name: 'Record historical balance' })
            .click();
        await expect(page.getByRole('status')).toContainText(
            'Historical balance has been recorded.',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.setViewportSize({ width: 375, height: 812 });

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const mobileMenuButton = page.getByRole('button', {
            name: 'Open navigation menu',
        });
        if (await mobileMenuButton.isVisible()) {
            await mobileMenuButton.click();
        }

        const nav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        await nav.getByRole('link', { name: 'My Obligations' }).click();
        await expect(page).toHaveURL(/\/obligations$/);
        await expect(
            page.getByRole('heading', { name: 'My Obligations', level: 1 }),
        ).toBeVisible();

        await expect(page.getByText('FY 2025-2026').first()).toBeVisible();
        await expect(
            page.getByText('Pre-2024 Paper Ledger').first(),
        ).toBeVisible();
        await expect(page.getByText('PHP 4,150.35')).toBeVisible();

        const mobileOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(mobileOverflow).toBe(false);

        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();
        await expect(page.getByRole('alert').first()).toBeVisible();

        const checkboxes = page.locator('input[name="obligation_ids[]"]');
        await expect(checkboxes).toHaveCount(2);
        await checkboxes.nth(0).check();
        await checkboxes.nth(1).check();

        await page.getByRole('button', { name: 'Use selected total' }).click();
        await expect(page.getByLabel('Submitted amount (PHP)')).toHaveValue(
            '4150.35',
        );
        await page
            .getByLabel('Bank transfer date (optional)')
            .fill('2026-06-20');

        const pdfBuffer = Buffer.from(
            '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n',
            'utf-8',
        );
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'bank-deposit-slip.pdf',
                mimeType: 'application/pdf',
                buffer: pdfBuffer,
            });

        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Your payment proof has been submitted for review.',
        );
        await expect(page.getByText('Awaiting Review').first()).toBeVisible();

        const proofLink = page
            .getByRole('link', { name: 'View proof' })
            .first();
        await expect(proofLink).toBeVisible();
        const proofHref = await proofLink.getAttribute('href');
        expect(proofHref).toBeTruthy();

        const ownerProofResponse = await page.request.get(proofHref ?? '');
        expect(ownerProofResponse.status()).toBe(200);
        expect(ownerProofResponse.headers()['x-content-type-options']).toBe(
            'nosniff',
        );
        expect(ownerProofResponse.headers()['cache-control']).toContain(
            'private',
        );
        expect(ownerProofResponse.headers()['cache-control']).toContain(
            'no-store',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const peerProofResponse = await page.request.get(proofHref ?? '');
        expect(peerProofResponse.status()).toBe(403);
    });
});
