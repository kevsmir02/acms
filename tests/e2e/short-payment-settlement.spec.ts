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

test.describe('F1 short payment trace through exact aggregate settlement', () => {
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

    test('traces a short payment through additional transfer, rejects reused proof, confirms exact aggregate once, and reconciles reports', async ({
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
        const firstProofBuffer = Buffer.from(
            '%PDF-1.4\n%e2e-short-transfer-2000\n%%EOF\n',
            'utf-8',
        );
        const secondProofBuffer = Buffer.from(
            '%PDF-1.4\n%e2e-additional-transfer-900\n%%EOF\n',
            'utf-8',
        );

        await page.locator('input[name="obligation_ids[]"]').first().check();
        await page.getByLabel('Submitted amount (PHP)').fill('2000.00');
        await page
            .getByLabel('Bank transfer date (optional)')
            .fill('2026-06-10');
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'transfer-1-2000.pdf',
                mimeType: 'application/pdf',
                buffer: firstProofBuffer,
            });
        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Your payment proof has been submitted for review.',
        );
        await expect(page.getByText('Residual remaining:')).toBeVisible();
        await expect(page.getByText('900.00').first()).toBeVisible();

        await page
            .getByRole('button', { name: 'Submit additional transfer' })
            .click();
        await expect(
            page.getByText(
                'Submit Additional Transfer Proof (Separate Payment)',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Additional bank transfer date')
            .fill('2026-06-15');
        await page
            .getByLabel('Separate transfer receipt or deposit slip file')
            .setInputFiles({
                name: 'reused-transfer-1.pdf',
                mimeType: 'application/pdf',
                buffer: firstProofBuffer,
            });
        await page
            .locator('form[id^="additional-transfer-form-"]')
            .getByRole('button', { name: 'Submit additional transfer' })
            .click();

        await expect(page.getByRole('alert').first()).toContainText(
            'matches an existing submission',
        );

        await page
            .getByLabel('Separate transfer receipt or deposit slip file')
            .setInputFiles({
                name: 'transfer-2-900.pdf',
                mimeType: 'application/pdf',
                buffer: secondProofBuffer,
            });
        await page
            .locator('form[id^="additional-transfer-form-"]')
            .getByRole('button', { name: 'Submit additional transfer' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Your additional transfer proof has been submitted for review.',
        );
        await expect(
            page.getByText('2 transfers awaiting review').first(),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Submit additional transfer' }),
        ).toHaveCount(0);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await expect(
            page.getByText('2 related transfers').first(),
        ).toBeVisible();

        const reviewLinks = page.getByRole('link', {
            name: 'Review submission',
        });
        await expect(reviewLinks).toHaveCount(2);
        await reviewLinks.nth(1).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications\/\d+$/);

        await expect(
            page.getByText('Related Transfers for Same Obligation(s)'),
        ).toBeVisible();
        await expect(page.getByText('Exact aggregate match')).toBeVisible();

        await page.locator('input[name="allocations[]"]').first().check();
        await page.getByRole('button', { name: 'Confirm payment' }).click();
        await expect(page.getByRole('alert').first()).toContainText(
            'shortfall',
        );

        await page
            .locator('input[name="additional_transfers[]"]')
            .first()
            .check();
        await page
            .getByLabel('Verification notes (optional)')
            .fill(
                'Verified both dated transfers against synthetic bank record.',
            );
        await page.getByRole('button', { name: 'Confirm payment' }).click();

        await expect(page.getByRole('status')).toContainText(
            'Aggregate payment settlement confirmed across 2 transfers and allocations recorded.',
        );
        await expect(page.getByText('Confirmed Payment #')).toBeVisible();
        await expect(
            page.getByText('Contributing Dated Transfers (2)'),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/verified-collections/,
        );

        await expect(
            page.getByText('1 confirmed payment').first(),
        ).toBeVisible();
        await expect(page.getByText('2 transfers:').first()).toBeVisible();

        await page.goto('/staff/finance/reports/outstanding');
        await expect(
            page.getByText('No currently unsettled obligations'),
        ).toBeVisible();
    });
});
