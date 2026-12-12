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

test.describe('Staff payment verification queue, Q13 multi-year review aid, confirmation, and structured declines', () => {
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

    test('verifies Q13 multi-year review aid, proof streaming, structured decline, explicit confirmation, and access denial', async ({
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

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const deniedQueueResponse = await page.request.get(
            '/staff/finance/verifications',
        );
        expect(deniedQueueResponse.status()).toBe(403);

        await page.goto('/obligations');
        const pdfBuffer = Buffer.from(
            '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n',
            'utf-8',
        );

        const checkboxes = page.locator('input[name="obligation_ids[]"]');
        await expect(checkboxes).toHaveCount(2);
        await checkboxes.nth(0).check();
        await page.getByLabel('Submitted amount (PHP)').fill('2900.00');
        await page
            .getByLabel('Bank transfer date (optional)')
            .fill('2026-06-21');
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'dues-2025.pdf',
                mimeType: 'application/pdf',
                buffer: pdfBuffer,
            });
        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();
        await expect(page.getByRole('status')).toContainText(
            'Your payment proof has been submitted for review.',
        );

        const remainingCheckbox = page.locator(
            'input[name="obligation_ids[]"]',
        );
        await expect(remainingCheckbox).toHaveCount(1);
        await remainingCheckbox.nth(0).check();
        await page.getByLabel('Submitted amount (PHP)').fill('1000.00');
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'shortfall-balance.pdf',
                mimeType: 'application/pdf',
                buffer: pdfBuffer,
            });
        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();
        await expect(remainingCheckbox).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'Your payment proof has been submitted for review.',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await expect(
            page.getByRole('heading', {
                name: 'Payment Verification',
                level: 1,
            }),
        ).toBeVisible();
        await expect(
            page.locator('table').getByText('Exact match'),
        ).toBeVisible();
        await expect(
            page.locator('table').getByText('Shortfall'),
        ).toBeVisible();

        const reviewLinks = page.getByRole('link', {
            name: 'Review submission',
        });
        await expect(reviewLinks).toHaveCount(2);

        await reviewLinks.nth(1).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications\/\d+$/);

        const proofLink = page.getByRole('link', { name: 'Open proof file' });
        await expect(proofLink).toBeVisible();
        const proofHref = await proofLink.getAttribute('href');
        expect(proofHref).toBeTruthy();

        const proofResponse = await page.request.get(proofHref ?? '');
        expect(proofResponse.status()).toBe(200);
        expect(proofResponse.headers()['x-content-type-options']).toBe(
            'nosniff',
        );

        await page.locator('input[type="checkbox"]').first().check();
        await page.getByRole('button', { name: 'Confirm payment' }).click();
        await expect(page.getByRole('alert').first()).toContainText(
            'shortfall',
        );

        await page.getByRole('button', { name: 'Decline submission' }).click();
        await expect(page.getByRole('alert').first()).toBeVisible();

        await page
            .getByLabel('Decline reason')
            .selectOption('insufficient_amount');
        await page
            .getByLabel('Decline notes (optional)')
            .fill('Short by PHP 250.35; please submit exact balance amount.');
        await page.getByRole('button', { name: 'Decline submission' }).click();
        await page.getByRole('button', { name: 'Confirm decline' }).click();
        await expect(page.getByRole('status')).toContainText(
            'Payment submission has been declined',
        );
        await expect(
            page.getByText('Insufficient amount').first(),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'Back to Verification Queue' })
            .click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);
        await expect(
            page.getByRole('link', { name: 'Review submission' }),
        ).toHaveCount(1);

        await page.getByRole('link', { name: 'Review submission' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications\/\d+$/);

        await expect(page.getByText('Multi-Year Arrears Notice')).toBeVisible();
        await expect(page.getByText('FY 2025-2026').first()).toBeVisible();
        await expect(
            page.getByText('Pre-2024 Paper Ledger').first(),
        ).toBeVisible();

        await page.locator('input[type="checkbox"]').first().check();
        await page
            .getByLabel('Verification notes (optional)')
            .fill('Matched against bank statement.');
        await page.getByRole('button', { name: 'Confirm payment' }).click();

        await expect(page.getByRole('status')).toContainText(
            'Payment submission confirmed and allocations recorded.',
        );
        await expect(page.getByText('Confirmed Payment #')).toBeVisible();
        await expect(page.getByText('Paid').first()).toBeVisible();
    });
});
