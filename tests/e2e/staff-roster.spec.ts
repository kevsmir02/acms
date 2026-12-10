import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    APP_ENV: 'testing',
    DB_CONNECTION: 'pgsql',
    DB_HOST: process.env.TEST_DB_HOST ?? process.env.DB_HOST ?? '127.0.0.1',
    DB_PORT: process.env.TEST_DB_PORT ?? '5433',
    DB_DATABASE: process.env.TEST_DB_DATABASE ?? 'acms_test',
    DB_USERNAME: process.env.TEST_DB_USERNAME ?? 'acms_test',
    DB_PASSWORD: process.env.TEST_DB_PASSWORD ?? 'acms_test_secret',
    ACMS_ALLOW_SYNTHETIC_FIXTURES: 'true',
    ACMS_SYNTHETIC_FIXTURE_DATABASES:
        process.env.TEST_DB_DATABASE ?? 'acms_test',
};

test.describe('Staff roster browsing and read-only member detail smoke', () => {
    test('supports keyboard navigation, focus, name ordering, read-only detail, and navigation consistency', async ({
        page,
    }) => {
        await page.goto('/staff/members');
        await expect(page).toHaveURL(/\/login$/);

        const emailInput = page.getByLabel('Sign-in email');
        const passwordInput = page.getByLabel('Password');
        const submitButton = page.getByRole('button', { name: 'Sign in' });

        await expect(emailInput).toBeFocused();
        await emailInput.fill('staff.roster@synthetic.acms.test');

        await page.keyboard.press('Tab');
        await expect(passwordInput).toBeFocused();
        await passwordInput.fill('AcmsSynthetic!2026');

        await page.keyboard.press('Tab');
        await expect(submitButton).toBeFocused();
        await page.keyboard.press('Enter');

        await expect(page).toHaveURL(/\/staff\/members$/);
        await expect(
            page.getByRole('heading', { name: 'Member Roster', level: 1 }),
        ).toBeVisible();

        const nav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        const rosterNavLink = nav.getByRole('link', { name: 'Member Roster' });
        await expect(rosterNavLink).toBeVisible();
        await expect(rosterNavLink).toHaveAttribute('aria-current', 'page');
        await expect(nav.getByRole('link', { name: 'My Profile' })).toHaveCount(
            0,
        );

        const rows = page.locator('tbody tr');
        await expect(rows).toHaveCount(2);
        await expect(rows.nth(0)).toContainText('Reyes, Marco Dizon');
        await expect(rows.nth(0)).toContainText('PMA-SYN-1002');
        await expect(rows.nth(0)).toContainText('Regular Member');
        await expect(rows.nth(1)).toContainText('Santos, Elena Cruz');
        await expect(rows.nth(1)).toContainText('PMA-SYN-1001');
        await expect(rows.nth(1)).toContainText('Life Member - Past President');

        await expect(
            page.getByText('elena.santos.contact@synthetic.acms.test'),
        ).toHaveCount(0);
        await expect(page.getByText('+63 917 555 0101')).toHaveCount(0);

        const firstMemberLink = page.getByRole('link', {
            name: 'Reyes, Marco Dizon',
        });
        const secondMemberLink = page.getByRole('link', {
            name: 'Santos, Elena Cruz',
        });

        await firstMemberLink.focus();
        await expect(firstMemberLink).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(secondMemberLink).toBeFocused();
        await page.keyboard.press('Enter');

        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);
        await expect(
            page.getByRole('heading', { name: 'Member Details', level: 1 }),
        ).toBeVisible();
        await expect(rosterNavLink).toHaveAttribute('aria-current', 'page');

        await expect(page.getByText('Elena Cruz Santos')).toBeVisible();
        await expect(page.getByText('PMA-SYN-1001')).toBeVisible();
        await expect(page.getByText('0091001')).toBeVisible();
        await expect(
            page.getByText('Life Member - Past President').first(),
        ).toBeVisible();
        await expect(
            page.getByText('Original historical classification'),
        ).toBeVisible();
        await expect(
            page.getByText('Past President', { exact: true }).first(),
        ).toBeVisible();
        await expect(
            page.getByText('elena.santos.contact@synthetic.acms.test'),
        ).toBeVisible();
        await expect(page.getByText('+63 917 555 0101')).toBeVisible();
        await expect(page.getByText('Internal Medicine')).toBeVisible();
        await expect(page.getByText('1978-04-12')).toBeVisible();
        await expect(page.getByText('2028-04-12')).toBeVisible();

        const main = page.locator('main');
        await expect(main.locator('form')).toHaveCount(0);
        await expect(main.locator('input, textarea, select')).toHaveCount(0);
        await expect(main.getByRole('button')).toHaveCount(0);

        const backToRosterLink = page.getByRole('link', {
            name: 'Back to Member Roster',
        });
        await backToRosterLink.focus();
        await expect(backToRosterLink).toBeFocused();
        await page.keyboard.press('Enter');

        await expect(page).toHaveURL(/\/staff\/members$/);

        const signOutButton = page.getByRole('button', { name: 'Sign out' });
        await signOutButton.focus();
        await expect(signOutButton).toBeFocused();
        await page.keyboard.press('Enter');

        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('status')).toContainText(
            'You have been signed out.',
        );

        await page.goto('/staff/members');
        await expect(page).toHaveURL(/\/login$/);
    });

    test('hides staff roster navigation from ordinary members and denies direct access', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/profile$/);

        const nav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        const profileLink = nav.getByRole('link', { name: 'My Profile' });
        await expect(profileLink).toBeVisible();
        await expect(profileLink).toHaveAttribute('aria-current', 'page');
        await expect(
            nav.getByRole('link', { name: 'Member Roster' }),
        ).toHaveCount(0);

        const deniedResponse = await page.goto('/staff/members');
        expect(deniedResponse?.status()).toBe(403);
        await expect(page.getByText('PMA-SYN-1002')).toHaveCount(0);
        await expect(
            page.getByText('marco.reyes.contact@synthetic.acms.test'),
        ).toHaveCount(0);
    });

    test('displays a clear empty roster state when no members exist', async ({
        page,
    }) => {
        execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute=App\\Models\\MemberProfileEvent::query()->delete(); App\\Models\\User::query()->update(["member_id" => null]); App\\Models\\Member::query()->delete();',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        try {
            await page.goto('/login');
            await page
                .getByLabel('Sign-in email')
                .fill('staff.roster@synthetic.acms.test');
            await page.getByLabel('Password').fill('AcmsSynthetic!2026');
            await page.getByRole('button', { name: 'Sign in' }).click();

            await expect(page).toHaveURL(/\/staff\/members$/);
            await expect(
                page.getByRole('heading', { name: 'Member Roster', level: 1 }),
            ).toBeVisible();

            const emptyStatus = page.getByRole('status');
            await expect(emptyStatus).toBeVisible();
            await expect(emptyStatus).toContainText('No members in the roster');
            await expect(emptyStatus).toContainText(
                'There are currently no member records available to browse.',
            );
            await expect(page.locator('table')).toHaveCount(0);
        } finally {
            execFileSync('php', ['artisan', 'acms:seed-synthetic-fixtures'], {
                env: testDbEnv,
                stdio: 'pipe',
            });
        }
    });
});
