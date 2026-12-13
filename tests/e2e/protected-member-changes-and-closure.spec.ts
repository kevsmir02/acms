import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Protected member changes, disputed PRC hold, and documented deceased closure', () => {
    test.afterEach(() => {
        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('enforces approval reference and reason, holds disputed PRC unresolved, records audit history, closes deceased member, filters roster, and blocks sign-in', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.members@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.getByRole('link', { name: /Reyes, Marco/ }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);
        const memberShowUrl = page.url();

        await page.getByRole('link', { name: 'Edit member' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+\/edit$/);

        await page.getByLabel('PRC number').fill('0091999');
        await page.getByRole('button', { name: 'Save changes' }).click();

        await expect(
            page.getByText(/external approval reference is required/i),
        ).toBeVisible();
        await expect(
            page.getByText(/change reason is required/i),
        ).toBeVisible();

        await page.getByLabel('PRC number').fill('0091001');
        await page
            .getByLabel(/External approval reference/)
            .fill('SYN-DISPUTE-E2E-01');
        await page
            .getByLabel(/Change reason/)
            .fill('Attempted conflicting PRC assignment.');
        await page.getByRole('button', { name: 'Save changes' }).click();

        await expect(
            page.getByText(
                /already recorded on another member record\. Disputed PRC changes/i,
            ),
        ).toBeVisible();

        await page.getByLabel('PRC number').fill('0091999');
        await page
            .getByLabel(/External approval reference/)
            .fill('SYN-CORR-E2E-2026-01');
        await page
            .getByLabel(/Change reason/)
            .fill('Approved synthetic PRC identifier correction.');
        await page.getByRole('button', { name: 'Save changes' }).click();

        await expect(page).toHaveURL(memberShowUrl);
        await expect(page.getByRole('status')).toContainText(
            'Member record has been updated.',
        );
        await expect(page.getByText('0091999').first()).toBeVisible();
        await expect(
            page.getByText('Administrative Change & Audit History'),
        ).toBeVisible();
        await expect(page.getByText('SYN-CORR-E2E-2026-01')).toBeVisible();
        await expect(
            page.getByText('Approved synthetic PRC identifier correction.'),
        ).toBeVisible();

        await page.getByRole('link', { name: 'Edit member' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+\/edit$/);

        await page.getByLabel('Member standing').selectOption('deceased');
        await expect(
            page.getByText(/Closing this membership as Deceased requires/i),
        ).toBeVisible();
        await page
            .getByLabel(/External approval reference/)
            .fill('SYN-CLOSURE-E2E-2026-01');
        await page
            .getByLabel(/Change reason/)
            .fill('Documented synthetic deceased closure notice.');
        await page.getByRole('button', { name: 'Save changes' }).click();

        await expect(page).toHaveURL(memberShowUrl);
        await expect(
            page.getByText('Member record has been closed (deceased).'),
        ).toBeVisible();
        await expect(
            page.getByText('Membership Closed (Deceased)', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('SYN-CLOSURE-E2E-2026-01').first(),
        ).toBeVisible();
        await expect(
            page
                .getByText('Documented synthetic deceased closure notice.')
                .first(),
        ).toBeVisible();

        await page.getByRole('link', { name: 'Edit member' }).click();
        await expect(
            page.getByText(
                /Re-entry or reactivation to another standing remains unavailable/i,
            ),
        ).toBeVisible();
        await expect(
            page.locator('#standing option[value="active"]'),
        ).toBeDisabled();

        await page.goto('/staff/members');
        await page.getByLabel('Standing').selectOption('deceased');
        await page.getByRole('button', { name: 'Apply filters' }).click();

        await expect(page).toHaveURL(/standing=deceased/);
        await expect(page.locator('tbody tr')).toHaveCount(1);
        await expect(page.locator('tbody tr').first()).toContainText(
            'Reyes, Marco',
        );
        await expect(page.locator('tbody tr').first()).toContainText(
            'Deceased',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByText(/credentials do not match/i)).toBeVisible();
    });
});
