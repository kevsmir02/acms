import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Staff member enrolment, editing, standing continuity, and synthetic account linking smoke', () => {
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

    test('supports enrolling a member, editing standing to resigned, and linking a synthetic sign-in account that retains access', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.members@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);

        const enrollLink = page.getByRole('link', { name: 'Enroll member' });
        await expect(enrollLink).toBeVisible();
        await enrollLink.click();

        await expect(page).toHaveURL(/\/staff\/members\/create$/);
        await expect(
            page.getByRole('heading', { name: 'Enroll Member', level: 1 }),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Optional provenance reference only. Recording an external approval reference does not substitute for required external authorization outside ACMS.',
            ),
        ).toBeVisible();

        const classificationSelect = page.getByLabel(
            'Membership classification',
        );
        await expect(
            classificationSelect.locator('option:checked'),
        ).toContainText('Regular Member');

        await page.getByLabel('First name').fill('Carmen');
        await page.getByLabel('Middle name').fill('Lopez');
        await page.getByLabel('Last name').fill('Dela Cruz');
        await page.getByLabel('PMA number').fill('PMA-SYN-9101');
        await page.getByLabel('PRC number').fill('0099101');
        await page
            .getByLabel('Contact email')
            .fill('carmen.contact@synthetic.acms.test');
        await page.getByLabel('Phone').fill('+63 917 555 9101');
        await page.getByLabel('Field of practice').fill('Family Medicine');
        await classificationSelect.selectOption({ label: 'Life Member' });
        await page.getByLabel('Past President').check();
        await page
            .getByLabel('External approval reference (optional)')
            .fill('BOARD-RES-2026-91');

        await page.getByRole('button', { name: 'Enroll member' }).click();

        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);
        await expect(page.getByRole('status')).toContainText(
            'Member record has been created.',
        );
        await expect(page.getByText('Carmen Lopez Dela Cruz')).toBeVisible();
        await expect(page.getByText('Life Member').first()).toBeVisible();
        await expect(
            page.getByText('Past President', { exact: true }).first(),
        ).toBeVisible();
        await expect(page.getByText('Active').first()).toBeVisible();

        await page.getByRole('link', { name: 'Edit member' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/\d+\/edit$/);
        await expect(
            page.getByRole('heading', { name: 'Edit Member', level: 1 }),
        ).toBeVisible();
        await expect(page.locator('input[type="password"]')).toHaveCount(0);

        await page
            .getByLabel('Contact email')
            .fill('carmen.updated.contact@synthetic.acms.test');
        await page.getByLabel('Officer').check();
        await page.getByLabel('Member standing').selectOption('resigned');
        await page
            .getByLabel(/External approval reference/)
            .fill('BOARD-RES-2026-92');
        await page
            .getByLabel(/Change reason/)
            .fill(
                'Approved synthetic resignation and officer designation update.',
            );
        await page.getByRole('button', { name: 'Save changes' }).click();

        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);
        await expect(page.getByRole('status')).toContainText(
            'Member record has been updated.',
        );
        await expect(page.getByText('Resigned').first()).toBeVisible();
        await expect(
            page
                .getByText('carmen.updated.contact@synthetic.acms.test')
                .first(),
        ).toBeVisible();
        await expect(
            page.getByText('Officer', { exact: true }).first(),
        ).toBeVisible();

        await expect(
            page.getByText('Synthetic Sign-in Account Linking'),
        ).toBeVisible();
        await page
            .getByLabel('Sign-in email')
            .fill('carmen.signin@synthetic.acms.test');
        await page
            .getByLabel('Synthetic password', { exact: true })
            .fill('PMA-SYN-9101');
        await page
            .getByLabel('Confirm synthetic password')
            .fill('PMA-SYN-9101');
        await page
            .getByRole('button', { name: 'Link synthetic Sign-in account' })
            .click();

        await expect(
            page.getByText(
                'Password must be independent of the member PMA and PRC numbers.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Synthetic password', { exact: true })
            .fill('FreshSyntheticPass!2026');
        await page
            .getByLabel('Confirm synthetic password')
            .fill('FreshSyntheticPass!2026');
        await page
            .getByRole('button', { name: 'Link synthetic Sign-in account' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Synthetic Sign-in account has been linked to this member.',
        );
        await expect(
            page.getByText('Sign-in account linked').first(),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('carmen.signin@synthetic.acms.test');
        await page.getByLabel('Password').fill('FreshSyntheticPass!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/profile$/);
        await expect(page.getByText('Carmen Lopez Dela Cruz')).toBeVisible();
        await expect(page.getByLabel('Contact email')).toHaveValue(
            'carmen.updated.contact@synthetic.acms.test',
        );
    });

    test('hides member management actions from roster-only staff and denies direct enrolment access', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);
        await expect(
            page.getByRole('link', { name: 'Enroll member' }),
        ).toHaveCount(0);

        const deniedResponse = await page.goto('/staff/members/create');
        expect(deniedResponse?.status()).toBe(403);
    });
});
