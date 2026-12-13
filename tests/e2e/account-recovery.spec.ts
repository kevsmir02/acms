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

test.describe('Verified Sign-in account recovery workflow', () => {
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

    test('provides neutral recovery request, enforces verified staff recovery issuance, invalidates prior active browser session, preserves member identity, and blocks replay and token substitution', async ({
        browser,
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByRole('link', { name: 'Need to recover account access?' })
            .click();
        await expect(page).toHaveURL(/\/account-recovery$/);
        await expect(
            page.getByRole('heading', { name: 'Account Recovery', level: 1 }),
        ).toBeVisible();
        await expect(page.getByRole('note')).toContainText(
            'Contact chapter staff for assisted account recovery.',
        );

        await page
            .getByLabel('Sign-in email')
            .fill('unknown.contact@synthetic.acms.test');
        await page
            .getByRole('button', { name: 'Request account recovery' })
            .click();
        const unknownStatus = (
            await page.getByRole('status').textContent()
        )?.trim();
        expect(unknownStatus).toContain('assisted account recovery');

        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page
            .getByRole('button', { name: 'Request account recovery' })
            .click();
        const memberStatus = (
            await page.getByRole('status').textContent()
        )?.trim();
        expect(memberStatus).toBe(unknownStatus);

        const priorSessionContext = await browser.newContext();
        const priorSessionPage = await priorSessionContext.newPage();

        await priorSessionPage.goto('/login');
        await priorSessionPage
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await priorSessionPage
            .getByLabel('Password')
            .fill('AcmsSynthetic!2026');
        await priorSessionPage.getByRole('button', { name: 'Sign in' }).click();
        await expect(priorSessionPage).toHaveURL(/\/profile$/);
        await expect(
            priorSessionPage.getByText('Elena Cruz Santos'),
        ).toBeVisible();

        const santosMemberId = runTinker(
            'echo App\\Models\\User::query()->where("email", "member.santos@synthetic.acms.test")->firstOrFail()->member_id;',
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.members@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto(`/staff/members/${santosMemberId}`);
        await expect(page.getByText('Verified Account Recovery')).toBeVisible();

        await page
            .getByLabel('Recovery contact channel ownership')
            .selectOption('third_party_managed');
        await page
            .getByLabel('Recovery evidence reference')
            .fill('SYN-REC-E2E-DENY');
        await page
            .getByRole('button', { name: 'Issue recovery handoff' })
            .click();

        await expect(
            page.getByText(
                'Only an independently verified member-owned contact channel may be used for account recovery.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Recovery contact channel ownership')
            .selectOption('verified_member_owned');
        await page
            .getByLabel('Recovery evidence reference')
            .fill('SYN-REC-E2E-OK');
        await page
            .getByRole('button', { name: 'Issue recovery handoff' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Verified account recovery handoff has been authorized.',
        );

        const recoveryUrlInput = page.getByLabel(
            'One-time recovery handoff URL',
        );
        await expect(recoveryUrlInput).toBeVisible();
        const recoveryUrl = await recoveryUrlInput.inputValue();
        expect(recoveryUrl).toContain('/account-recovery/');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto(recoveryUrl);
        await expect(
            page.getByRole('heading', {
                name: 'Reset Sign-in Password',
                level: 1,
            }),
        ).toBeVisible();
        await expect(
            page.getByText('member.santos@synthetic.acms.test'),
        ).toBeVisible();
        await expect(page.getByText('PMA-SYN-1001')).toHaveCount(0);

        await page
            .getByLabel('New password', { exact: true })
            .fill('PMA-SYN-1001-bad');
        await page.getByLabel('Confirm new password').fill('PMA-SYN-1001-bad');
        await page.getByRole('button', { name: 'Reset password' }).click();
        await expect(
            page.getByText(
                'Password must be independent of your member PMA and PRC numbers.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('New password', { exact: true })
            .fill('RecoveredElenaSecret!2026');
        await page
            .getByLabel('Confirm new password')
            .fill('RecoveredElenaSecret!2026');
        await page.getByRole('button', { name: 'Reset password' }).click();

        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('status')).toContainText(
            'Your Sign-in password has been reset and prior active sessions have been signed out.',
        );

        await priorSessionPage.goto('/profile');
        await expect(priorSessionPage).toHaveURL(/\/login$/);
        await priorSessionContext.close();

        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page.getByRole('alert')).toBeVisible();

        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('RecoveredElenaSecret!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/profile$/);
        await expect(page.getByText('Elena Cruz Santos')).toBeVisible();
        await expect(page.getByLabel('Contact email')).toHaveValue(
            'elena.santos.contact@synthetic.acms.test',
        );

        await page.getByRole('link', { name: 'My Obligations' }).click();
        await expect(page).toHaveURL(/\/obligations$/);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto(recoveryUrl);
        await expect(page.getByRole('alert')).toContainText(
            'This account recovery link is invalid, expired, or has already been used.',
        );

        const substitutedActivationToken = runTinker(
            [
                '$member = App\\Models\\Member::factory()->create();',
                '$actor = App\\Models\\User::query()->where("email", "staff.members@synthetic.acms.test")->firstOrFail();',
                '$res = app(App\\Actions\\Accounts\\AuthorizeMemberAccountActivation::class)->execute($actor, $member, "sub.activation@synthetic.acms.test", App\\Enums\\AccountContactChannelOwnership::VerifiedMemberOwned, "SYN-ACT-SUB-E2E");',
                'echo $res->rawToken;',
            ].join(' '),
        );

        await page.goto(`/account-recovery/${substitutedActivationToken}`);
        await expect(page.getByRole('alert')).toContainText(
            'This account recovery link is invalid, expired, or has already been used.',
        );
    });

    test('blocks inferred privileged account recovery for dual-role staff members in the staff UI', async ({
        page,
    }) => {
        const dualMemberId = runTinker(
            [
                '$member = App\\Models\\Member::factory()->create(["first_name" => "Clarissa", "last_name" => "Gomez"]);',
                '$user = App\\Models\\User::factory()->forMember($member)->create(["email" => "clarissa.officer@synthetic.acms.test"]);',
                '$user->grantPermission(App\\Enums\\Permission::VerifyPayments);',
                'echo $member->id;',
            ].join(' '),
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.members@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto(`/staff/members/${dualMemberId}`);
        await expect(page.getByText('Privileged recovery gated')).toBeVisible();
        await expect(
            page.getByText(
                'Privileged account recovery is blocked pending separate GATE-05 privileged recovery authority',
            ),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Issue recovery handoff' }),
        ).toHaveCount(0);
    });
});
