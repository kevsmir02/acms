import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function runTinker(code: string): string {
    return execFileSync('php', ['artisan', 'tinker', '--execute', code], {
        env: testDbEnv,
        stdio: 'pipe',
        encoding: 'utf8',
    }).trim();
}

test.describe('Verified Sign-in account activation workflow', () => {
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

    test('authorizes verified activation handoff, rejects unsuitable contacts, activates member with nonblocking profile prompt and distinct contact email, and blocks replay', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.members@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.getByRole('link', { name: 'Enroll member' }).click();
        await expect(page).toHaveURL(/\/staff\/members\/create$/);

        await page.getByLabel('First name').fill('Nadia');
        await page.getByLabel('Last name').fill('Bautista');
        await page.getByLabel('PMA number').fill('PMA-SYN-7711');
        await page.getByLabel('PRC number').fill('0097711');
        await page
            .getByLabel('Contact email')
            .fill('nadia.editable.contact@synthetic.acms.test');
        await page.getByRole('button', { name: 'Enroll member' }).click();

        await expect(page).toHaveURL(/\/staff\/members\/\d+$/);
        await expect(
            page.getByText('Verified Account Activation'),
        ).toBeVisible();

        await page
            .getByLabel('Verified account email')
            .fill('nadia.secretary@synthetic.acms.test');
        await page
            .getByLabel('Contact channel ownership')
            .selectOption('third_party_managed');
        await page
            .getByLabel('Verification evidence reference')
            .fill('SYN-VERIFY-7711-DENY');
        await page
            .getByRole('button', { name: 'Issue activation handoff' })
            .click();

        await expect(
            page.getByText(
                'Only an independently verified member-owned contact channel may be bound for account activation.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Verified account email')
            .fill('elena.santos.contact@synthetic.acms.test');
        await page
            .getByLabel('Contact channel ownership')
            .selectOption('verified_member_owned');
        await page
            .getByLabel('Verification evidence reference')
            .fill('SYN-VERIFY-7711-SHARED');
        await page
            .getByRole('button', { name: 'Issue activation handoff' })
            .click();

        await expect(
            page.getByText(
                'This email address is recorded on another member profile and cannot be bound as an exclusive member-owned activation channel.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Verified account email')
            .fill('nadia.verified.signin@synthetic.acms.test');
        await page
            .getByLabel('Contact channel ownership')
            .selectOption('verified_member_owned');
        await page
            .getByLabel('Verification evidence reference')
            .fill('SYN-VERIFY-7711-OK');
        await page
            .getByRole('button', { name: 'Issue activation handoff' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Verified account activation handoff has been authorized.',
        );

        const handoffUrlInput = page.getByLabel(
            'One-time activation handoff URL',
        );
        await expect(handoffUrlInput).toBeVisible();
        const activationUrl = await handoffUrlInput.inputValue();
        expect(activationUrl).toContain('/activate-account/');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto(activationUrl);
        await expect(
            page.getByRole('heading', {
                name: 'Activate Sign-in Account',
                level: 1,
            }),
        ).toBeVisible();
        await expect(
            page.getByText('nadia.verified.signin@synthetic.acms.test'),
        ).toBeVisible();
        await expect(page.getByText('PMA-SYN-7711')).toHaveCount(0);

        await page
            .getByLabel('New password', { exact: true })
            .fill('PMA-SYN-7711');
        await page.getByLabel('Confirm new password').fill('PMA-SYN-7711');
        await page.getByRole('button', { name: 'Activate account' }).click();

        await expect(
            page.getByText(
                'Password must be independent of your member PMA and PRC numbers.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('New password', { exact: true })
            .fill('FreshNadiaSecret!2026');
        await page
            .getByLabel('Confirm new password')
            .fill('FreshNadiaSecret!2026');
        await page.getByRole('button', { name: 'Activate account' }).click();

        await expect(page).toHaveURL(/\/profile$/);
        await expect(page.getByRole('status')).toContainText(
            'Your Sign-in account has been activated.',
        );
        await expect(page.getByRole('note')).toContainText(
            'Your profile is missing',
        );
        await expect(page.getByText('Nadia Bautista')).toBeVisible();
        await expect(page.getByLabel('Contact email')).toHaveValue(
            'nadia.editable.contact@synthetic.acms.test',
        );

        await page.getByRole('link', { name: 'My Obligations' }).click();
        await expect(page).toHaveURL(/\/obligations$/);
        await expect(
            page.getByRole('heading', { name: 'My Obligations', level: 1 }),
        ).toBeVisible();

        await page.getByRole('link', { name: 'My Profile' }).click();
        await expect(page).toHaveURL(/\/profile$/);
        await page
            .getByLabel('Contact email')
            .fill('nadia.clinic.updated@synthetic.acms.test');
        await page.getByRole('button', { name: 'Save changes' }).click();

        await expect(page.getByRole('status')).toContainText(
            'Your profile has been updated.',
        );
        await expect(
            page.getByText('nadia.verified.signin@synthetic.acms.test').first(),
        ).toBeVisible();
        await expect(page.getByLabel('Contact email')).toHaveValue(
            'nadia.clinic.updated@synthetic.acms.test',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto(activationUrl);
        await expect(page.getByRole('alert')).toContainText(
            'This account activation link is invalid, expired, or has already been used.',
        );
        await expect(
            page.getByRole('link', { name: 'Return to Sign in' }),
        ).toBeVisible();
    });

    test('preserves dual-role staff-first landing when an unactivated staff member activates their account', async ({
        page,
    }) => {
        const activationUrl = runTinker(
            [
                '$member = App\\Models\\Member::factory()->create(["first_name" => "Rafael", "middle_name" => null, "last_name" => "Mendoza", "contact_email" => "rafael.contact@synthetic.acms.test", "phone" => null]);',
                '$account = App\\Models\\User::factory()->forMember($member)->unactivated()->create(["email" => "rafael.prelinked@synthetic.acms.test", "email_verified_at" => null]);',
                '$account->grantPermission(App\\Enums\\Permission::BrowseRoster);',
                '$actor = App\\Models\\User::query()->where("email", "staff.members@synthetic.acms.test")->firstOrFail();',
                '$result = app(App\\Actions\\Accounts\\AuthorizeMemberAccountActivation::class)->execute($actor, $member, "rafael.officer@synthetic.acms.test", App\\Enums\\AccountContactChannelOwnership::VerifiedMemberOwned, "SYN-VERIFY-DUAL-E2E");',
                'echo route("account.activation.show", ["token" => $result->rawToken], false);',
            ].join(' '),
        );

        await page.goto(activationUrl);
        await expect(
            page.getByText('rafael.officer@synthetic.acms.test'),
        ).toBeVisible();

        await page
            .getByLabel('New password', { exact: true })
            .fill('DualRoleOfficerSecret!2026');
        await page
            .getByLabel('Confirm new password')
            .fill('DualRoleOfficerSecret!2026');
        await page.getByRole('button', { name: 'Activate account' }).click();

        await expect(page).toHaveURL(/\/staff\/members$/);
        await expect(page.getByRole('status')).toContainText(
            'Your Sign-in account has been activated.',
        );
        await expect(
            page.getByRole('heading', { name: 'Member Roster', level: 1 }),
        ).toBeVisible();

        await page.getByRole('link', { name: 'My Profile' }).click();
        await expect(page).toHaveURL(/\/profile$/);
        await expect(page.getByText('Rafael Mendoza')).toBeVisible();
        await expect(page.getByRole('note')).toContainText(
            'Your profile is missing',
        );
    });
});
