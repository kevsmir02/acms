import { expect, test } from '@playwright/test';

test.describe('Member sign-in, profile view, and sign-out smoke', () => {
    test('supports keyboard navigation, validation feedback, narrow viewport layout, and session revocation', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 375, height: 812 });

        await page.goto('/profile');
        await expect(page).toHaveURL(/\/login$/);

        const loginOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(loginOverflow).toBe(false);

        const emailInput = page.getByLabel('Sign-in email');
        const passwordInput = page.getByLabel('Password');
        const togglePasswordButton = page.getByRole('button', {
            name: 'Show password',
        });
        const submitButton = page.getByRole('button', { name: 'Sign in' });

        await expect(emailInput).not.toBeFocused();
        await emailInput.focus();
        await expect(emailInput).toBeFocused();
        await emailInput.fill('member.santos@synthetic.acms.test');

        await page.keyboard.press('Tab');
        await expect(passwordInput).toBeFocused();
        await passwordInput.fill('WrongPassword!2026');

        await page.keyboard.press('Tab');
        await expect(togglePasswordButton).toBeFocused();

        await page.keyboard.press('Tab');
        await expect(submitButton).toBeFocused();
        await page.keyboard.press('Enter');

        const errorAlert = page.getByRole('alert').first();
        await expect(errorAlert).toBeVisible();
        await expect(errorAlert).toContainText(
            'These credentials do not match our records.',
        );

        await passwordInput.fill('AcmsSynthetic!2026');
        await submitButton.click();

        await expect(page).toHaveURL(/\/profile$/);
        await expect(
            page.getByRole('heading', { name: 'My Profile', level: 1 }),
        ).toBeVisible();

        await expect(page.getByText('Elena Cruz Santos')).toBeVisible();
        await expect(page.getByText('PMA-SYN-1001')).toBeVisible();
        await expect(page.getByText('0091001')).toBeVisible();
        await expect(
            page.getByText('Life Member - Past President').first(),
        ).toBeVisible();
        await expect(page.getByLabel('Contact email')).toHaveValue(
            'elena.santos.contact@synthetic.acms.test',
        );
        await expect(page.getByLabel('Phone')).toHaveValue('+63 917 555 0101');
        await expect(page.getByLabel('Field of practice')).toHaveValue(
            'Internal Medicine',
        );
        await expect(page.getByLabel('Birth date')).toHaveValue('1978-04-12');
        await expect(page.getByLabel('Licence expiry date')).toHaveValue(
            '2028-04-12',
        );

        const profileOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(profileOverflow).toBe(false);

        const signOutButton = page.getByRole('button', { name: 'Sign out' });
        await signOutButton.focus();
        await expect(signOutButton).toBeFocused();
        await page.keyboard.press('Enter');

        await expect(page).toHaveURL(/\/login$/);
        const statusNotice = page.getByRole('status');
        await expect(statusNotice).toBeVisible();
        await expect(statusNotice).toContainText('You have been signed out.');

        await page.goto('/profile');
        await expect(page).toHaveURL(/\/login$/);
    });
});
