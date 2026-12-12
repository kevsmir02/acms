import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Staff classification catalogue and roster search smoke', () => {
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

    test('supports classification CRUD, non-destructive deactivation preserving member labels, and default protection', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.classifications@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);

        const nav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        await expect(nav.getByRole('link', { name: 'Members' })).toBeVisible();
        const classificationsNavLink = nav.getByRole('link', {
            name: 'Classifications',
        });
        await expect(classificationsNavLink).toBeVisible();

        await classificationsNavLink.click();
        await expect(page).toHaveURL(/\/staff\/classifications$/);
        await expect(
            page.getByRole('heading', {
                name: 'Membership Classifications',
                level: 1,
            }),
        ).toBeVisible();
        await expect(classificationsNavLink).toHaveAttribute(
            'aria-current',
            'page',
        );

        const defaultRow = page.locator('tbody tr', {
            hasText: 'Regular Member',
        });
        await expect(defaultRow).toContainText('Active');
        await expect(defaultRow).toContainText('Default');
        await expect(defaultRow).toContainText('Default cannot be deactivated');

        await page.getByRole('button', { name: 'Add classification' }).click();
        const createDialog = page.getByRole('dialog', {
            name: 'Add Classification',
        });
        await expect(createDialog).toBeVisible();
        await createDialog
            .getByLabel('New classification name')
            .fill('Emeritus Member');
        await createDialog
            .getByLabel('Description (optional)')
            .fill('Recognized senior physicians.');
        await createDialog
            .getByRole('button', { name: 'Add classification' })
            .click();

        await expect(createDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'Classification "Emeritus Member" has been created.',
        );

        const emeritusRow = page.locator('tbody tr', {
            hasText: 'Emeritus Member',
        });
        await expect(emeritusRow).toBeVisible();
        await expect(emeritusRow).toContainText(
            'Recognized senior physicians.',
        );

        await page.getByRole('button', { name: 'Add classification' }).click();
        await expect(createDialog).toBeVisible();
        await createDialog
            .getByLabel('New classification name')
            .fill('  emeritus member  ');
        await createDialog
            .getByRole('button', { name: 'Add classification' })
            .click();
        await expect(
            createDialog.getByText(
                'A membership classification with this name already exists.',
            ),
        ).toBeVisible();
        page.once('dialog', (dialog) => dialog.accept());
        await createDialog.getByRole('button', { name: 'Cancel' }).click();
        await expect(createDialog).toHaveCount(0);

        await emeritusRow.getByRole('button', { name: 'Edit' }).click();
        const editDialog = page.getByRole('dialog', {
            name: 'Edit Classification: Emeritus Member',
        });
        await expect(editDialog).toBeVisible();
        await expect(
            editDialog.getByLabel('Classification name', { exact: true }),
        ).toBeFocused();
        await editDialog
            .getByLabel('Classification name', { exact: true })
            .fill('Emeritus Physician');
        await editDialog
            .getByLabel('Description', { exact: true })
            .fill('Updated senior physician description.');
        await editDialog.getByRole('button', { name: 'Save changes' }).click();

        await expect(editDialog).toHaveCount(0);
        await expect(page.getByRole('status')).toContainText(
            'Classification "Emeritus Physician" has been updated.',
        );
        await expect(
            page.locator('tbody tr', { hasText: 'Emeritus Physician' }),
        ).toContainText('Updated senior physician description.');

        const lifePastPresidentRow = page.locator('tbody tr', {
            hasText: 'Life Member - Past President',
        });
        await lifePastPresidentRow
            .getByRole('button', { name: 'Deactivate' })
            .click();
        const deactivateDialog = page.getByRole('alertdialog', {
            name: 'Deactivate classification?',
        });
        await expect(deactivateDialog).toBeVisible();
        await deactivateDialog
            .getByRole('button', { name: 'Confirm deactivate' })
            .click();
        await expect(deactivateDialog).toHaveCount(0);

        await expect(page.getByRole('status')).toContainText(
            'Classification "Life Member - Past President" has been deactivated.',
        );
        await expect(lifePastPresidentRow).toContainText('Inactive');

        await nav.getByRole('link', { name: 'Members' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        const elenaRow = page.locator('tbody tr', {
            hasText: 'Santos, Elena Cruz',
        });
        await expect(elenaRow).toContainText('Life Member - Past President');
    });

    test('supports roster search, classification and designation filters, preserved state, and empty states while denying classifications to roster-only staff', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);

        const nav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        await expect(
            nav.getByRole('link', { name: 'Classifications' }),
        ).toHaveCount(0);

        await page.getByLabel('Search members').fill('0091001');
        await page.getByRole('button', { name: 'Apply filters' }).click();

        await expect(page).toHaveURL(/\/staff\/members\?search=0091001$/);
        await expect(page.getByLabel('Search members')).toHaveValue('0091001');
        await expect(page.locator('tbody tr')).toHaveCount(1);
        await expect(page.locator('tbody tr').first()).toContainText(
            'Santos, Elena Cruz',
        );

        await page.getByRole('button', { name: 'Clear filters' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);
        await expect(page.locator('tbody tr')).toHaveCount(2);

        await page.getByLabel('Designation').selectOption('Officer');
        await page.getByRole('button', { name: 'Apply filters' }).click();

        await expect(page).toHaveURL(/designation=Officer/);
        await expect(page.getByLabel('Designation')).toHaveValue('Officer');
        await expect(page.locator('tbody tr')).toHaveCount(1);
        await expect(page.locator('tbody tr').first()).toContainText(
            'Reyes, Marco Dizon',
        );

        await page.getByLabel('Search members').fill('PMA-SYN-9999');
        await page.getByRole('button', { name: 'Apply filters' }).click();

        const emptyStatus = page.getByRole('status');
        await expect(emptyStatus).toContainText('No matching members found');
        await expect(page.locator('table')).toHaveCount(0);

        await page.getByRole('button', { name: 'Reset filters' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);
        await expect(page.locator('tbody tr')).toHaveCount(2);

        const deniedResponse = await page.goto('/staff/classifications');
        expect(deniedResponse?.status()).toBe(403);
    });

    test('hides classification navigation and denies direct access for ordinary members', async ({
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
        await expect(
            nav.getByRole('link', { name: 'Classifications' }),
        ).toHaveCount(0);

        const deniedResponse = await page.goto('/staff/classifications');
        expect(deniedResponse?.status()).toBe(403);
    });
});
