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

test.describe('Batch 2 integrated cross-slice smoke', () => {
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

    test('connects assessment assignment, live Q17 review flag, mobile member proof upload, live settlement guard refusal, confirmation, and FR-02 collections', async ({
        page,
    }) => {
        const pdfBytes = Buffer.from(
            '%PDF-1.4\n%batch-2-cross-slice-proof\n%%EOF\n',
            'utf-8',
        );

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
            .fill('staff.members@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.getByRole('link', { name: 'Reyes, Marco Dizon' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);
        await page.getByRole('link', { name: 'Edit member' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+\/edit$/);

        await page.getByLabel('Officer').uncheck();
        await page
            .getByLabel(/External approval reference/)
            .fill('Q27-CROSS-SLICE-2026');
        await page
            .getByLabel(/Change reason/)
            .fill('Synthetic officer term completion');
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(
            page
                .getByRole('status')
                .filter({ hasText: 'Member record has been updated.' }),
        ).toBeVisible();
        await expect(page.getByText('Review required:')).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.assessments@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);
        await page.goto('/staff/finance/assessments?needs_review=1');

        const flaggedCard = page.locator('article', {
            hasText: 'Synthetic Regular Annual Dues',
        });
        await expect(flaggedCard).toContainText('Needs Review');
        await expect(flaggedCard).toContainText('PHP 2,900.00');
        await expect(flaggedCard).toContainText(
            'Original snapshot: PHP 2,900.00',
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

        await page
            .getByRole('navigation', { name: 'Primary navigation' })
            .getByRole('link', { name: 'My Obligations' })
            .click();
        await expect(page).toHaveURL(/\/obligations$/);

        const mobileOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(mobileOverflow).toBe(false);

        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();
        await expect(page.getByRole('alert').first()).toBeVisible();

        await page.locator('input[name="obligation_ids[]"]').first().check();
        await page.getByRole('button', { name: 'Use selected total' }).click();
        await expect(page.getByLabel('Submitted amount (PHP)')).toHaveValue(
            '2900.00',
        );
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'cross-slice-dues.pdf',
                mimeType: 'application/pdf',
                buffer: pdfBytes,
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
            .fill('staff.assessments@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);
        await page.goto('/staff/finance/assessments');

        const activeReviewCard = page.locator('article', {
            hasText: 'Synthetic Regular Annual Dues',
        });
        await activeReviewCard
            .getByRole('button', { name: 'Void unpaid' })
            .click();
        const voidDialog = page.getByRole('alertdialog', {
            name: 'Void Unpaid Obligation',
        });
        await voidDialog
            .getByLabel('Void reason')
            .fill('Must be blocked by live settlement guard.');
        await voidDialog
            .getByRole('button', { name: 'Confirm void obligation' })
            .click();

        await expect(voidDialog.getByRole('alert').first()).toContainText(
            'active payment submission awaiting review',
        );
        page.once('dialog', async (dialog) => {
            await dialog.accept();
        });
        await voidDialog.getByRole('button', { name: 'Cancel' }).click();
        await expect(voidDialog).toBeHidden();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.getByRole('link', { name: 'Review submission' }).click();
        await page.locator('input[type="checkbox"]').first().check();
        await page.getByRole('button', { name: 'Confirm payment' }).click();
        await expect(page.getByRole('status')).toContainText(
            'Payment submission confirmed and allocations recorded.',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/verified-collections$/,
        );

        await expect(page.getByText('Marco Dizon Reyes')).toBeVisible();
        await expect(page.getByText('PHP 2,900.00').first()).toBeVisible();
        await expect(page.getByText('1 confirmed payment in')).toBeVisible();
    });

    test('preserves operational roster integrity alongside stage-only legacy reconciliation and keyboard sign-in', async ({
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

        await page.goto('/login');
        const emailInput = page.getByLabel('Sign-in email');
        await emailInput.focus();
        await page.keyboard.type('staff.reconciliation@synthetic.acms.test');
        await page.keyboard.press('Tab');
        await page.keyboard.type('AcmsSynthetic!2026');
        await page.keyboard.press('Enter');

        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);
        await page
            .getByRole('link', { name: 'Inspect batch reconciliation' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/\d+$/,
        );

        await expect(
            page.getByTestId('stage-1-staging-completeness'),
        ).toContainText('35 / 35 staged (100% — zero silent drops)');
        await expect(
            page.getByTestId('stage-2-conversion-completeness'),
        ).toContainText(
            'Converted: 0 / 35 (Stage-only — no operational conversion executed)',
        );
        await expect(
            page.getByTestId('stage-3-production-readiness'),
        ).toContainText('Not Ready');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await expect(page.getByText('Reyes, Marco Dizon')).toBeVisible();
        await expect(page.getByText('Santos, Elena Cruz')).toBeVisible();
    });
});
