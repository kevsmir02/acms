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

test.describe('Assisted account access workflow (no trusted email channel)', () => {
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

    test('denies staff without accounts.assist, completes assisted activation for missing email, and enforces stale evidence and single-use bounds', async ({
        page,
    }) => {
        const noEmailMemberId = runTinker(
            [
                '$member = App\\Models\\Member::factory()->create(["first_name" => "Teresa", "middle_name" => "L.", "last_name" => "Mendoza", "pma_number" => "PMA-SYN-4701", "prc_number" => "0094701", "contact_email" => null]);',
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

        await page.goto(`/staff/members/${noEmailMemberId}`);
        await expect(
            page.getByText(
                'Assisted Account Access (No Trusted Email Channel)',
            ),
        ).toHaveCount(0);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.accounts.helper@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto(`/staff/members/${noEmailMemberId}`);
        await expect(
            page.getByText(
                'Assisted Account Access (No Trusted Email Channel)',
            ),
        ).toBeVisible();
        await expect(page.getByText('GATE-05 authority hold')).toBeVisible();
        await expect(page.locator('input[type="password"]')).toHaveCount(0);

        await page
            .getByLabel('Assigned Sign-in email')
            .fill('teresa.mendoza.assisted@synthetic.acms.test');
        await page
            .getByLabel('Email channel failure reason')
            .selectOption('missing_email');
        await page
            .getByLabel('Approved verification method')
            .selectOption('in_person_id_and_roster_match');
        await page
            .getByLabel('Identity evidence reference')
            .fill('SYN-ASSIST-E2E-STALE');
        await page
            .getByLabel('Identity verified at (Manila time)')
            .fill('2026-12-01T08:00');
        await page
            .getByRole('button', { name: 'Issue assisted handoff' })
            .click();

        await expect(
            page.getByText('Identity verification evidence is stale.'),
        ).toBeVisible();

        const freshManilaTimestamp = runTinker(
            'echo Carbon\\CarbonImmutable::now("Asia/Manila")->subMinutes(5)->format("Y-m-d\\TH:i");',
        );

        await page
            .getByLabel('Identity evidence reference')
            .fill('SYN-ASSIST-E2E-ACT-01');
        await page
            .getByLabel('Identity verified at (Manila time)')
            .fill(freshManilaTimestamp);
        await page
            .getByRole('button', { name: 'Issue assisted handoff' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assisted account activation handoff has been authorized.',
        );

        const handoffUrlInput = page.getByLabel(
            'One-time assisted handoff URL',
        );
        await expect(handoffUrlInput).toBeVisible();
        const handoffUrl = await handoffUrlInput.inputValue();
        expect(handoffUrl).toContain('/activate-account/');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto(handoffUrl);
        await expect(
            page.getByRole('heading', {
                name: 'Activate Sign-in Account',
                level: 1,
            }),
        ).toBeVisible();
        await expect(page.getByText('Assisted handoff')).toBeVisible();
        await expect(
            page.getByText(
                'Chapter staff never see, set, or store your password.',
            ),
        ).toBeVisible();
        await expect(
            page.getByText('teresa.mendoza.assisted@synthetic.acms.test'),
        ).toBeVisible();
        await expect(page.getByText('PMA-SYN-4701')).toHaveCount(0);

        await page
            .getByLabel('New password', { exact: true })
            .fill('TeresaPrivatePass!2026');
        await page
            .getByLabel('Confirm new password')
            .fill('TeresaPrivatePass!2026');
        await page.getByRole('button', { name: 'Activate account' }).click();

        await expect(page).toHaveURL(/\/profile$/);
        await expect(page.getByText('Teresa L. Mendoza')).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto(handoffUrl);
        await expect(page.getByRole('alert')).toContainText(
            'This account activation link is invalid, expired, or has already been used.',
        );
    });

    test('completes assisted recovery for shared email, invalidates prior session, blocks privileged accounts, and rejects token substitution', async ({
        browser,
        page,
    }) => {
        const sharedMemberId = runTinker(
            [
                '$sharedEmail = "shared.clinic.e2e@synthetic.acms.test";',
                '$memberA = App\\Models\\Member::factory()->create(["first_name" => "Victor", "middle_name" => null, "last_name" => "Aquino", "pma_number" => "PMA-SYN-4702", "contact_email" => $sharedEmail]);',
                'App\\Models\\Member::factory()->create(["first_name" => "Nora", "last_name" => "Aquino", "contact_email" => $sharedEmail]);',
                'App\\Models\\User::factory()->forMember($memberA)->create(["email" => $sharedEmail, "password" => "InitialSharedPass!2026"]);',
                'echo $memberA->id;',
            ].join(' '),
        );

        const priorContext = await browser.newContext();
        const priorPage = await priorContext.newPage();

        await priorPage.goto('/login');
        await priorPage
            .getByLabel('Sign-in email')
            .fill('shared.clinic.e2e@synthetic.acms.test');
        await priorPage.getByLabel('Password').fill('InitialSharedPass!2026');
        await priorPage.getByRole('button', { name: 'Sign in' }).click();
        await expect(priorPage).toHaveURL(/\/profile$/);

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.accounts.helper@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto(`/staff/members/${sharedMemberId}`);
        await expect(
            page.getByText('Eligible for assisted recovery'),
        ).toBeVisible();

        const freshManilaTimestamp = runTinker(
            'echo Carbon\\CarbonImmutable::now("Asia/Manila")->subMinutes(3)->format("Y-m-d\\TH:i");',
        );

        await page
            .getByLabel('Email channel failure reason')
            .selectOption('shared_email');
        await page
            .getByLabel('Approved verification method')
            .selectOption('official_member_callback');
        await page
            .getByLabel('Identity evidence reference')
            .fill('SYN-ASSIST-E2E-REC-01');
        await page
            .getByLabel('Identity verified at (Manila time)')
            .fill(freshManilaTimestamp);
        await page
            .getByRole('button', { name: 'Issue assisted handoff' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assisted account recovery handoff has been authorized.',
        );

        const recoveryUrl = await page
            .getByLabel('One-time assisted handoff URL')
            .inputValue();
        expect(recoveryUrl).toContain('/account-recovery/');
        const recoveryToken = recoveryUrl.split('/').pop() ?? '';

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto(`/activate-account/${recoveryToken}`);
        await expect(page.getByRole('alert')).toContainText(
            'This account activation link is invalid, expired, or has already been used.',
        );

        await page.goto(recoveryUrl);
        await expect(
            page.getByRole('heading', {
                name: 'Reset Sign-in Password',
                level: 1,
            }),
        ).toBeVisible();
        await expect(page.getByText('Assisted handoff')).toBeVisible();
        await expect(
            page.getByText('shared.clinic.e2e@synthetic.acms.test'),
        ).toBeVisible();

        await page
            .getByLabel('New password', { exact: true })
            .fill('VictorAssistedReset!2026');
        await page
            .getByLabel('Confirm new password')
            .fill('VictorAssistedReset!2026');
        await page.getByRole('button', { name: 'Reset password' }).click();

        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('status')).toContainText(
            'Your Sign-in password has been reset and prior active sessions have been signed out.',
        );

        await priorPage.goto('/profile');
        await expect(priorPage).toHaveURL(/\/login$/);
        await priorContext.close();

        await page
            .getByLabel('Sign-in email')
            .fill('shared.clinic.e2e@synthetic.acms.test');
        await page.getByLabel('Password').fill('VictorAssistedReset!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);
        await expect(page.getByText('Victor Aquino')).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        const privilegedMemberId = runTinker(
            [
                '$member = App\\Models\\Member::factory()->create(["first_name" => "Arturo", "last_name" => "Pineda"]);',
                '$user = App\\Models\\User::factory()->forMember($member)->create(["email" => "arturo.privileged@synthetic.acms.test"]);',
                '$user->grantPermission(App\\Enums\\Permission::VerifyPayments);',
                'echo $member->id;',
            ].join(' '),
        );

        await page
            .getByLabel('Sign-in email')
            .fill('staff.accounts.helper@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto(`/staff/members/${privilegedMemberId}`);
        await expect(page.getByText('Privileged access gated')).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Issue assisted handoff' }),
        ).toHaveCount(0);
    });
});
