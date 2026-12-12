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

test.describe('Linked replacement review attempts and unified staff-on-behalf payment proof entry', () => {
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

    test('completes full decline -> member replacement -> verifier history inspection & confirmation, and staff-on-behalf historical balance & replacement entry', async ({
        page,
    }) => {
        const pdfV1 = Buffer.from('%PDF-1.4\n%attempt-1-v1\n%%EOF\n', 'utf-8');
        const pdfV2 = Buffer.from('%PDF-1.4\n%attempt-2-v2\n%%EOF\n', 'utf-8');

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
        await assignDialog
            .getByLabel('Assignment scope')
            .selectOption('cohort');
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

        await page.goto('/obligations');
        const checkboxes = page.locator('input[name="obligation_ids[]"]');
        await expect(checkboxes).toHaveCount(2);
        await checkboxes.nth(0).check();
        await page.getByLabel('Submitted amount (PHP)').fill('2500.00');
        await page
            .getByLabel('Bank transfer date (optional)')
            .fill('2026-06-10');
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'shortfall-dues.pdf',
                mimeType: 'application/pdf',
                buffer: pdfV1,
            });
        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();
        await expect(page.getByRole('status')).toContainText(
            'Your payment proof has been submitted for review.',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.setViewportSize({ width: 1280, height: 900 });
        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.getByRole('link', { name: 'Review submission' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications\/\d+$/);

        await page
            .getByLabel('Decline reason')
            .selectOption('insufficient_amount');
        await page
            .getByLabel('Decline notes (optional)')
            .fill('Short by PHP 400.00; upload full dues transfer slip.');
        await page.getByRole('button', { name: 'Decline submission' }).click();
        await page.getByRole('button', { name: 'Confirm decline' }).click();
        await expect(page.getByRole('status')).toContainText(
            'Payment submission has been declined',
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
        await page.goto('/obligations');

        await expect(
            page.getByText('Insufficient amount').first(),
        ).toBeVisible();
        await page
            .getByRole('button', { name: 'Upload replacement proof' })
            .click();

        await page.getByLabel('Replacement amount (PHP)').fill('2900.00');
        await page
            .getByLabel('Replacement transfer date (optional)')
            .fill('2026-06-15');
        await page
            .getByLabel('Replacement bank transfer or deposit slip file')
            .setInputFiles({
                name: 'corrected-dues.pdf',
                mimeType: 'application/pdf',
                buffer: pdfV2,
            });
        await page
            .getByRole('button', { name: 'Submit replacement proof' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Your replacement payment proof has been submitted for review.',
        );
        await expect(page.getByText('Attempt #2').first()).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.setViewportSize({ width: 1280, height: 900 });
        await page
            .getByLabel('Sign-in email')
            .fill('staff.onbehalf@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/payment-submissions$/);

        const deniedQueueResponse = await page.request.get(
            '/staff/finance/verifications',
        );
        expect(deniedQueueResponse.status()).toBe(403);

        const memberSelect = page.getByLabel('Member', { exact: true });
        const reyesOptionValue = await memberSelect
            .locator('option', { hasText: 'Marco' })
            .getAttribute('value');
        expect(reyesOptionValue).toBeTruthy();

        if ((await memberSelect.inputValue()) !== (reyesOptionValue ?? '')) {
            await memberSelect.selectOption(reyesOptionValue ?? '');
            await expect(page).toHaveURL(
                new RegExp(`member=${reyesOptionValue ?? ''}`),
            );
        }

        const staffCheckboxes = page.locator('input[name="obligation_ids[]"]');
        await expect(staffCheckboxes).toHaveCount(1);
        await staffCheckboxes.nth(0).check();
        await page.getByRole('button', { name: 'Use selected total' }).click();
        await expect(page.getByLabel('Submitted amount (PHP)')).toHaveValue(
            '1250.35',
        );
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'staff-balance-proof.pdf',
                mimeType: 'application/pdf',
                buffer: pdfV1,
            });
        await page
            .getByRole('button', { name: 'Submit payment proof on behalf' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Payment proof has been submitted on behalf of the member for review.',
        );
        await expect(page.getByText('Staff on Behalf').first()).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        const reviewLinks = page.getByRole('link', {
            name: 'Review submission',
        });
        await expect(reviewLinks).toHaveCount(2);

        await reviewLinks.nth(0).click();
        await expect(page.getByText('Replaces Attempt #1')).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'View attempt #1 proof' }),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'View attempt #2 proof' }),
        ).toBeVisible();

        await page.locator('input[type="checkbox"]').first().check();
        await page.getByRole('button', { name: 'Confirm payment' }).click();
        await expect(page.getByRole('status')).toContainText(
            'Payment submission confirmed and allocations recorded.',
        );
    });
});
