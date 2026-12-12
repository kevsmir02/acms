import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Rollout — Membership & Portal (#36)', () => {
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

    test('member detail places obligations above synthetic linking, preserves roster filters, and gates Assessments shortcut by permission', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.assessments@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto('/staff/members?search=Santos');
        await expect(page.getByLabel('Search members')).toHaveValue('Santos');

        await page
            .getByRole('link', { name: 'Santos, Elena Cruz' })
            .first()
            .click();

        await expect(page).toHaveURL(/\/staff\/members\/\d+\?search=Santos$/);

        const obligationsBox = await page
            .getByRole('heading', {
                name: 'Dues Assessments & Historical Balances',
            })
            .boundingBox();
        const syntheticHeading = page.getByRole('heading', {
            name: 'Synthetic Sign-in Account Linking',
        });
        expect(obligationsBox).not.toBeNull();
        await expect(syntheticHeading).toHaveCount(0);

        const assessmentsShortcut = page.getByRole('link', {
            name: 'Open in Assessments & Balances',
        });
        await expect(assessmentsShortcut).toBeVisible();

        await page
            .getByRole('link', { name: 'Back to Member Roster' })
            .first()
            .click();
        await expect(page).toHaveURL(/\/staff\/members\?search=Santos$/);
        await expect(page.getByLabel('Search members')).toHaveValue('Santos');
    });

    test('member manager sees obligations above synthetic linking, contextual classification review hint on edit, and zero mobile overflow on classifications', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.members@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);
        await page
            .getByRole('link', { name: 'Santos, Elena Cruz' })
            .first()
            .click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);

        const obligationsBox = await page
            .getByRole('heading', {
                name: 'Dues Assessments & Historical Balances',
            })
            .boundingBox();
        const syntheticBox = await page
            .getByRole('heading', {
                name: 'Synthetic Sign-in Account Linking',
            })
            .boundingBox();
        expect(obligationsBox).not.toBeNull();
        expect(syntheticBox).not.toBeNull();
        expect(obligationsBox!.y).toBeLessThan(syntheticBox!.y);

        await expect(
            page.getByRole('link', { name: 'Open in Assessments & Balances' }),
        ).toHaveCount(0);

        await page.getByRole('link', { name: 'Edit member' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+\/edit$/);

        const classificationSelect = page.getByLabel(
            'Membership classification',
        );
        await classificationSelect.selectOption({
            label: 'Regular Member (Default)',
        });
        await expect(
            page.getByText(
                /flags existing unpaid dues assessments for staff review/i,
            ),
        ).toBeVisible();

        page.once('dialog', (dialog) => dialog.accept());
        await page.getByRole('link', { name: 'Cancel' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/staff/classifications');
        const hasOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(hasOverflow).toBe(false);
    });

    test('member profile shows read-only sign-in account identity and keeps Save changes above the fold on desktop', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/profile$/);
        await expect(
            page.locator('main').getByText('member.santos@synthetic.acms.test'),
        ).toBeVisible();

        const saveButtonBox = await page
            .getByRole('button', { name: 'Save changes' })
            .boundingBox();
        expect(saveButtonBox).not.toBeNull();
        expect(saveButtonBox!.y + saveButtonBox!.height).toBeLessThanOrEqual(
            900,
        );
    });
});
