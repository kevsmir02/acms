import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function runTinker(code: string): void {
    execFileSync('php', ['artisan', 'tinker', '--execute', code], {
        env: testDbEnv,
        stdio: 'pipe',
    });
}

test.describe('Checkpoint 1 Staff Workspace shell and paginated Member Roster', () => {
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

    test('supports collapsible desktop sidebar, standing and designations, multi-page pagination, and filter page reset', async ({
        page,
    }) => {
        runTinker(
            [
                '$regular = App\\Models\\MembershipClassification::activeDefault();',
                'for ($i = 1; $i <= 28; $i++) {',
                '  $pad = str_pad((string) $i, 2, "0", STR_PAD_LEFT);',
                '  App\\Models\\Member::factory()->forClassification($regular)->create([',
                '    "first_name" => "Synthetic",',
                '    "middle_name" => null,',
                '    "last_name" => "Zulu" . $pad,',
                '    "pma_number" => "PMA-CP1-" . $pad,',
                '    "standing" => $i === 28 ? App\\Enums\\MemberStanding::Inactive : App\\Enums\\MemberStanding::Active,',
                '    "designations" => $i === 27 ? ["Officer"] : [],',
                '  ]);',
                '}',
            ].join(' '),
        );

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);

        const sidebar = page.locator('aside[data-acms-shell-chrome="sidebar"]');
        await expect(sidebar).toBeVisible();
        await expect(sidebar).toHaveAttribute('data-collapsed', 'false');
        await expect(sidebar.getByText('Membership')).toBeVisible();
        await expect(sidebar.getByText('Finance', { exact: true })).toHaveCount(
            0,
        );
        await expect(
            sidebar.getByText('Administration', { exact: true }),
        ).toHaveCount(0);

        const collapseButton = page.getByRole('button', {
            name: 'Collapse navigation sidebar',
        });
        await collapseButton.click();
        await expect(sidebar).toHaveAttribute('data-collapsed', 'true');

        await page.reload();
        await expect(sidebar).toHaveAttribute('data-collapsed', 'true');

        const expandButton = page.getByRole('button', {
            name: 'Expand navigation sidebar',
        });
        await expandButton.click();
        await expect(sidebar).toHaveAttribute('data-collapsed', 'false');

        await expect(
            page.getByText('Showing 1–25 of 30 members'),
        ).toBeVisible();

        const firstRow = page.locator('tbody tr').first();
        await expect(firstRow).toContainText('Reyes, Marco Dizon');
        await expect(firstRow).toContainText('Active');
        await expect(firstRow).toContainText('Past President');
        await expect(firstRow).toContainText('Officer');

        const paginationNav = page.getByRole('navigation', {
            name: 'Member roster pagination',
        });
        await paginationNav.getByRole('link', { name: 'Next' }).click();

        await expect(page).toHaveURL(/\/staff\/members\?page=2$/);
        await expect(
            page.getByText('Showing 26–30 of 30 members'),
        ).toBeVisible();
        await expect(page.getByText('Page 2 of 2')).toBeVisible();

        const lastRow = page.locator('tbody tr').last();
        await expect(lastRow).toContainText('Zulu28, Synthetic');
        await expect(lastRow).toContainText('Inactive');

        await page.getByLabel('Search members').fill('Santos');
        await page.getByRole('button', { name: 'Apply filters' }).click();

        await expect(page).toHaveURL(/\/staff\/members\?search=Santos$/);
        await expect(page.getByText('Showing 1–1 of 1 member')).toBeVisible();
        await expect(page.locator('tbody tr')).toHaveCount(1);
        await expect(page.locator('tbody tr').first()).toContainText(
            'Santos, Elena Cruz',
        );
    });

    test('renders accessible mobile drawer and compact entity cards with 44px hit targets at 390x844', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);

        const mobileOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(mobileOverflow).toBe(false);

        const menuButton = page.getByRole('button', {
            name: 'Open navigation menu',
        });
        await expect(menuButton).toBeVisible();
        const menuBox = await menuButton.boundingBox();
        expect(menuBox).not.toBeNull();
        expect(menuBox!.height).toBeGreaterThanOrEqual(44);
        expect(menuBox!.width).toBeGreaterThanOrEqual(44);

        const mobileList = page.getByRole('list', {
            name: 'Member directory list',
        });
        await expect(mobileList).toBeVisible();
        await expect(page.locator('table')).toBeHidden();

        const firstMobileMemberLink = mobileList.getByRole('link', {
            name: 'Reyes, Marco Dizon',
        });
        const linkBox = await firstMobileMemberLink.boundingBox();
        expect(linkBox).not.toBeNull();
        expect(linkBox!.height).toBeGreaterThanOrEqual(44);

        await menuButton.click();
        const mobileNav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        await expect(
            mobileNav.getByRole('link', { name: 'Members' }),
        ).toBeVisible();
        await expect(page.locator('[data-slot="sheet-content"]')).toHaveCSS(
            'overscroll-behavior',
            'contain',
        );
        await page.keyboard.press('Escape');
        await expect(mobileNav).toBeHidden();
        await expect(menuButton).toBeFocused();
    });

    test('enforces members.manage without roster.view navigation and denies roster access', async ({
        page,
    }) => {
        runTinker(
            [
                '$user = App\\Models\\User::create([',
                '  "email" => "staff.enroll.only@synthetic.acms.test",',
                '  "password" => "AcmsSynthetic!2026",',
                '  "email_verified_at" => now(),',
                '  "activated_at" => now(),',
                '  "member_id" => null,',
                ']);',
                '$user->grantPermission(App\\Enums\\Permission::ManageMembers);',
            ].join(' '),
        );

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.enroll.only@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members\/create$/);

        const nav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        const enrollNavLink = nav.getByRole('link', { name: 'Enroll Member' });
        await expect(enrollNavLink).toBeVisible();
        await expect(enrollNavLink).toHaveAttribute('aria-current', 'page');
        await expect(nav.getByRole('link', { name: 'Members' })).toHaveCount(0);

        const deniedResponse = await page.goto('/staff/members');
        expect(deniedResponse?.status()).toBe(403);
    });

    test('exposes navigation-only Member Portal switcher for dual-role accounts and locks Inter primary typeface', async ({
        page,
    }) => {
        runTinker(
            'App\\Models\\User::query()->where("email", "member.santos@synthetic.acms.test")->firstOrFail()->grantPermission(App\\Enums\\Permission::BrowseRoster);',
        );

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto('/staff/members?font_preview=ibm-plex-sans');
        expect(
            await page.locator('html').getAttribute('data-acms-font'),
        ).toBeNull();
        const computedFontFamily = await page
            .locator('body')
            .evaluate((element) => window.getComputedStyle(element).fontFamily);
        expect(computedFontFamily).toContain('Inter');

        const switcherNav = page.getByRole('navigation', {
            name: 'Member Portal switcher',
        });
        await expect(
            switcherNav.getByRole('link', { name: 'My Profile' }),
        ).toBeVisible();
        await expect(
            switcherNav.getByRole('link', { name: 'My Obligations' }),
        ).toBeVisible();

        await switcherNav.getByRole('link', { name: 'My Profile' }).click();
        await expect(page).toHaveURL(/\/profile$/);
        await expect(
            page.getByRole('heading', { name: 'My Profile', level: 1 }),
        ).toBeVisible();

        await page.goto('/staff/members?font_preview=plus-jakarta-sans');
        expect(
            await page.locator('html').getAttribute('data-acms-font'),
        ).toBeNull();
        await expect(
            page.getByRole('heading', { name: 'Member Roster', level: 1 }),
        ).toBeVisible();
    });

    test('keeps desktop sidebar sticky at viewport height with pinned Member Portal switcher across 25-row scroll', async ({
        page,
    }) => {
        runTinker(
            [
                '$regular = App\\Models\\MembershipClassification::activeDefault();',
                'for ($i = 1; $i <= 28; $i++) {',
                '  $pad = str_pad((string) $i, 2, "0", STR_PAD_LEFT);',
                '  App\\Models\\Member::factory()->forClassification($regular)->create([',
                '    "first_name" => "Synthetic",',
                '    "middle_name" => null,',
                '    "last_name" => "Zulu" . $pad,',
                '    "pma_number" => "PMA-STICKY-" . $pad,',
                '  ]);',
                '}',
                '$dual = App\\Models\\User::query()->where("email", "member.santos@synthetic.acms.test")->firstOrFail();',
                'foreach (App\\Enums\\Permission::cases() as $permission) {',
                '  $dual->grantPermission($permission);',
                '}',
            ].join(' '),
        );

        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);
        await expect(
            page.getByText('Showing 1–25 of 30 members'),
        ).toBeVisible();

        const scrollHeight = await page.evaluate(
            () => document.body.scrollHeight,
        );
        expect(scrollHeight).toBeGreaterThan(900);

        const sidebar = page.locator('aside[data-acms-shell-chrome="sidebar"]');
        await expect(sidebar).toHaveCSS('position', 'sticky');
        await expect(sidebar).toHaveCSS('top', '0px');

        const sidebarBox = await sidebar.boundingBox();
        expect(sidebarBox).not.toBeNull();
        expect(sidebarBox!.height).toBeLessThanOrEqual(900);
        expect(sidebarBox!.height).toBeGreaterThanOrEqual(899);

        const switcherNav = page.getByRole('navigation', {
            name: 'Member Portal switcher',
        });
        const profileLink = switcherNav.getByRole('link', {
            name: 'My Profile',
        });
        const obligationsLink = switcherNav.getByRole('link', {
            name: 'My Obligations',
        });

        for (const link of [profileLink, obligationsLink]) {
            const box = await link.boundingBox();
            expect(box).not.toBeNull();
            expect(box!.y).toBeGreaterThanOrEqual(0);
            expect(box!.y + box!.height).toBeLessThanOrEqual(900);
        }

        await page.evaluate(() =>
            window.scrollTo(0, document.body.scrollHeight),
        );
        const scrollY = await page.evaluate(() => window.scrollY);
        expect(scrollY).toBeGreaterThan(0);

        const scrolledSidebarBox = await sidebar.boundingBox();
        expect(scrolledSidebarBox).not.toBeNull();
        expect(Math.abs(scrolledSidebarBox!.y)).toBeLessThanOrEqual(1);
        expect(scrolledSidebarBox!.height).toBeLessThanOrEqual(900);

        for (const link of [profileLink, obligationsLink]) {
            const box = await link.boundingBox();
            expect(box).not.toBeNull();
            expect(box!.y).toBeGreaterThanOrEqual(0);
            expect(box!.y + box!.height).toBeLessThanOrEqual(900);
        }

        await obligationsLink.focus();
        await expect(obligationsLink).toBeFocused();
    });
});
