import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Dual-role landing, branded HTTP 403 recovery, and login ergonomics', () => {
    test('login disables autofocus on mobile, exposes accessible password toggle, and renders auth errors neutrally', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/login');

        const emailInput = page.getByLabel('Sign-in email');
        const passwordInput = page.getByLabel('Password');
        const form = page.locator('form');

        await expect(emailInput).not.toBeFocused();
        await expect(form).toHaveAttribute('novalidate', '');
        await expect(emailInput).toHaveAttribute('autocorrect', 'off');
        await expect(emailInput).toHaveAttribute('autocapitalize', 'none');
        await expect(emailInput).toHaveAttribute('spellcheck', 'false');

        await expect(
            page.getByRole('link', { name: /register|sign up|activate/i }),
        ).toHaveCount(0);
        await expect(
            page.getByRole('link', { name: /recover/i }),
        ).toHaveAttribute('href', '/account-recovery');

        const toggleButton = page.getByRole('button', {
            name: 'Show password',
        });
        const toggleBox = await toggleButton.boundingBox();
        expect(toggleBox).not.toBeNull();
        expect(toggleBox!.width).toBeGreaterThanOrEqual(44);
        expect(toggleBox!.height).toBeGreaterThanOrEqual(44);

        await passwordInput.fill('SecretPreview!2026');
        await expect(passwordInput).toHaveAttribute('type', 'password');
        await expect(toggleButton).toHaveAttribute('aria-pressed', 'false');

        await toggleButton.click();
        const hideButton = page.getByRole('button', { name: 'Hide password' });
        await expect(hideButton).toBeVisible();
        await expect(hideButton).toHaveAttribute('aria-pressed', 'true');
        await expect(passwordInput).toHaveAttribute('type', 'text');

        await hideButton.click();
        await expect(passwordInput).toHaveAttribute('type', 'password');

        await emailInput.fill('member.santos@synthetic.acms.test');
        await passwordInput.fill('WrongPassword!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        const errorAlert = page.getByRole('alert').first();
        await expect(errorAlert).toBeVisible();
        await expect(errorAlert).toContainText(
            'These credentials do not match our records.',
        );
        await expect(emailInput).not.toHaveAttribute('aria-invalid', 'true');
    });

    test('renders branded HTTP 403 recovery for member cross-denial and unlinked zero-permission sign out', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const memberDeniedResponse = await page.goto('/staff/members');
        expect(memberDeniedResponse?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied', level: 1 }),
        ).toBeVisible();
        await expect(
            page.getByText('member.santos@synthetic.acms.test'),
        ).toBeVisible();

        await page.getByRole('link', { name: 'Return to My Profile' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('outsider.unlinked@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/profile$/);
        await expect(
            page.getByRole('heading', { name: 'Access denied', level: 1 }),
        ).toBeVisible();
        await expect(
            page.getByText('outsider.unlinked@synthetic.acms.test'),
        ).toBeVisible();
        await expect(page.getByRole('link', { name: /Return to/ })).toHaveCount(
            0,
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('status')).toContainText(
            'You have been signed out.',
        );
    });

    test('dual-role account lands staff-first on Member Roster after login and on root visit', async ({
        page,
    }) => {
        execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute',
                'App\\Models\\User::where("email", "member.reyes@synthetic.acms.test")->firstOrFail()->grantPermission(App\\Enums\\Permission::BrowseRoster);',
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        try {
            await page.goto('/login');
            await page
                .getByLabel('Sign-in email')
                .fill('member.reyes@synthetic.acms.test');
            await page.getByLabel('Password').fill('AcmsSynthetic!2026');
            await page.getByRole('button', { name: 'Sign in' }).click();

            await expect(page).toHaveURL(/\/staff\/members$/);
            await expect(
                page.getByRole('heading', { name: 'Member Roster', level: 1 }),
            ).toBeVisible();

            await page.goto('/');
            await expect(page).toHaveURL(/\/staff\/members$/);
        } finally {
            execFileSync(
                'php',
                [
                    'artisan',
                    'tinker',
                    '--execute',
                    'App\\Models\\User::where("email", "member.reyes@synthetic.acms.test")->first()?->permissions()->where("permission", "roster.view")->delete();',
                ],
                {
                    env: testDbEnv,
                    stdio: 'pipe',
                },
            );
        }
    });
});
