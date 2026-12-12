import { expect, test, type Locator, type Page } from '@playwright/test';

async function tabUntilFocused(page: Page, target: Locator): Promise<void> {
    for (let step = 0; step < 6; step += 1) {
        await page.keyboard.press('Tab');
        if (await target.evaluate((el) => el === document.activeElement)) {
            return;
        }
    }

    await expect(target).toBeFocused();
}

test.describe('Member self-service profile editing smoke', () => {
    test('supports narrow viewport, keyboard navigation, validation feedback, and persisted updates', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 375, height: 812 });

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/profile$/);
        await expect(page.getByText('Marco Dizon Reyes')).toBeVisible();
        await expect(page.getByText('PMA-SYN-1002')).toBeVisible();
        await expect(page.getByText('0091002')).toBeVisible();

        const initialOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(initialOverflow).toBe(false);

        const contactEmailInput = page.getByLabel('Contact email');
        const phoneInput = page.getByLabel('Phone');
        const mailingAddressInput = page.getByLabel('Mailing address');
        const birthDateInput = page.getByLabel('Birth date');
        const fieldOfPracticeInput = page.getByLabel('Field of practice');
        const licenceExpiryInput = page.getByLabel('Licence expiry date');
        const saveButton = page.getByRole('button', { name: 'Save changes' });

        await contactEmailInput.focus();
        await expect(contactEmailInput).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(phoneInput).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(mailingAddressInput).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(birthDateInput).toBeFocused();
        await tabUntilFocused(page, fieldOfPracticeInput);
        await expect(fieldOfPracticeInput).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(licenceExpiryInput).toBeFocused();
        await tabUntilFocused(page, saveButton);
        await expect(saveButton).toBeFocused();

        await contactEmailInput.fill('not-an-email');
        await phoneInput.fill('invalid-phone!@#');
        await birthDateInput.fill('2099-01-01');
        await saveButton.focus();
        await page.keyboard.press('Enter');

        await expect(
            page.getByRole('alert').filter({
                hasText:
                    'Please review and correct the highlighted profile fields.',
            }),
        ).toBeVisible();
        await expect(
            page.getByText('Enter a valid contact email address.'),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Enter a valid phone number using digits and standard punctuation.',
            ),
        ).toBeVisible();
        await expect(
            page.getByText('Birth date must be in the past.'),
        ).toBeVisible();
        await expect(contactEmailInput).toHaveAttribute('aria-invalid', 'true');
        await expect(phoneInput).toHaveAttribute('aria-invalid', 'true');
        await expect(birthDateInput).toHaveAttribute('aria-invalid', 'true');

        await page.reload();
        await expect(page.getByLabel('Contact email')).toHaveValue(
            'marco.reyes.contact@synthetic.acms.test',
        );
        await expect(page.getByLabel('Phone')).toHaveValue('+63 918 555 0102');
        await expect(page.getByLabel('Birth date')).toHaveValue('1983-09-25');

        await page
            .getByLabel('Contact email')
            .fill('marco.updated@synthetic.acms.test');
        await page.getByLabel('Phone').fill('+63 918 555 0909');
        await page
            .getByLabel('Mailing address')
            .fill('305 Updated Clinic Building, Angeles City, Pampanga');
        await page.getByLabel('Birth date').fill('1984-10-15');
        await page.getByLabel('Field of practice').fill('Pediatric Cardiology');
        await page.getByLabel('Licence expiry date').fill('2030-10-15');

        const submitAfterEdit = page.getByRole('button', {
            name: 'Save changes',
        });
        await submitAfterEdit.focus();
        await expect(submitAfterEdit).toBeFocused();
        await page.keyboard.press('Enter');

        const statusNotice = page.getByRole('status');
        await expect(statusNotice).toBeVisible();
        await expect(statusNotice).toContainText(
            'Your profile has been updated.',
        );

        const mobileMenuButton = page.getByRole('button', {
            name: 'Open navigation menu',
        });
        const openedMobileDrawer = await mobileMenuButton.isVisible();
        if (openedMobileDrawer) {
            await mobileMenuButton.click();
            await expect(
                page
                    .getByRole('dialog')
                    .getByText('member.reyes@synthetic.acms.test'),
            ).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(mobileMenuButton).toBeFocused();
        } else {
            await expect(
                page.getByText('member.reyes@synthetic.acms.test'),
            ).toBeVisible();
        }

        const postSaveOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(postSaveOverflow).toBe(false);

        await page.reload();
        await expect(page.getByLabel('Contact email')).toHaveValue(
            'marco.updated@synthetic.acms.test',
        );
        await expect(page.getByLabel('Phone')).toHaveValue('+63 918 555 0909');
        await expect(page.getByLabel('Mailing address')).toHaveValue(
            '305 Updated Clinic Building, Angeles City, Pampanga',
        );
        await expect(page.getByLabel('Birth date')).toHaveValue('1984-10-15');
        await expect(page.getByLabel('Field of practice')).toHaveValue(
            'Pediatric Cardiology',
        );
        await expect(page.getByLabel('Licence expiry date')).toHaveValue(
            '2030-10-15',
        );
        await expect(page.getByText('Marco Dizon Reyes')).toBeVisible();
        await expect(page.getByText('PMA-SYN-1002')).toBeVisible();
        await expect(page.getByText('0091002')).toBeVisible();
    });
});
