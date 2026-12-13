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

test.describe('F2 keep excess and disputed payments unresolved', () => {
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

    test('surfaces excess 3000 vs 2900 variance, refuses exact settlement, preserves decision trail for manual follow-up, and keeps FR-02 unchanged', async ({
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
        const excessProofBuffer = Buffer.from(
            '%PDF-1.4\n%e2e-f2-excess-3000-may-31\n%%EOF\n',
            'utf-8',
        );

        await page.locator('input[name="obligation_ids[]"]').first().check();
        await page.getByLabel('Submitted amount (PHP)').fill('3000.00');
        await page
            .getByLabel('Bank transfer date (optional)')
            .fill('2026-05-31');
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'excess-3000-may-31.pdf',
                mimeType: 'application/pdf',
                buffer: excessProofBuffer,
            });
        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Your payment proof has been submitted for review.',
        );
        await expect(page.getByText('Excess variance:')).toBeVisible();
        await expect(page.getByText('100.00').first()).toBeVisible();
        await expect(
            page.getByText(
                'No automatic credit or future-period allocation is applied; Finance must authorize any later application.',
            ),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page
            .getByLabel('Variance or arrears filter')
            .selectOption('excess');
        await page.getByRole('button', { name: 'Apply filters' }).click();
        await expect(page).toHaveURL(/review_flag=excess/);

        await expect(
            page.locator('table').getByText('Excess').first(),
        ).toBeVisible();
        await expect(
            page.locator('table').getByText('3,000.00').first(),
        ).toBeVisible();
        await expect(
            page.locator('table').getByText(/Claimed:.*2,900\.00/),
        ).toBeVisible();

        await page.getByRole('link', { name: 'Review submission' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications\/\d+/);

        const proofLink = page.getByRole('link', { name: 'Open proof file' });
        await expect(proofLink).toBeVisible();
        const proofHref = await proofLink.getAttribute('href');
        expect(proofHref).toBeTruthy();

        const proofResponse = await page.request.get(proofHref ?? '');
        expect(proofResponse.status()).toBe(200);
        expect(proofResponse.headers()['x-content-type-options']).toBe(
            'nosniff',
        );

        await expect(
            page.getByText(
                'Unallocated excess cannot be confirmed automatically or applied to future fiscal periods.',
            ),
        ).toBeVisible();

        await page.locator('input[name="allocations[]"]').first().check();
        await page.getByRole('button', { name: 'Confirm payment' }).click();
        await expect(page.getByRole('alert').first()).toContainText(
            'Unallocated excess cannot be confirmed automatically',
        );

        const deniedRosterResponse = await page.request.get('/staff/members/1');
        expect(deniedRosterResponse.status()).toBe(403);

        const followUpNote =
            'Excess of PHP 100.00 (PHP 3,000.00 vs PHP 2,900.00). Follow up manually with member; Finance authorization required before any later application.';

        await page
            .getByLabel('Decline reason')
            .selectOption('mismatch_or_other');
        await page.getByLabel('Decline notes (optional)').fill(followUpNote);
        await page.getByRole('button', { name: 'Decline submission' }).click();
        await page.getByRole('button', { name: 'Confirm decline' }).click();

        await expect(page.getByRole('status')).toContainText(
            'Payment submission has been declined and review history preserved.',
        );
        await expect(page.getByText('Confirmed Payment #')).toHaveCount(0);
        await expect(page.getByText('3,000.00').first()).toBeVisible();
        await expect(page.getByText('Mismatch or other').first()).toBeVisible();
        await expect(page.getByText(followUpNote).first()).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.getByRole('link', { name: 'Reyes, Marco Dizon' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+/);
        await expect(
            page.getByText('marco.reyes.contact@synthetic.acms.test'),
        ).toBeVisible();
        await expect(page.getByText('+63 918 555 0102')).toBeVisible();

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
            page.getByText('0 confirmed payments').first(),
        ).toBeVisible();
        await expect(
            page.getByText('No confirmed payments were approved in'),
        ).toBeVisible();

        await page.goto('/staff/finance/reports/outstanding');
        await expect(
            page.locator('table').getByText('Marco Dizon Reyes').first(),
        ).toBeVisible();
        await expect(
            page.locator('table').getByText('2,900.00').first(),
        ).toBeVisible();
        await expect(
            page.locator('table').getByText('Declined').first(),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.goto('/obligations');
        await expect(page.getByText('2,900.00').first()).toBeVisible();
        await expect(page.getByText('Mismatch or other').first()).toBeVisible();
        await expect(page.getByText(followUpNote).first()).toBeVisible();
    });
});
