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
        encoding: 'utf-8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

test.describe('COGS eligibility evaluation and safe member COGS status', () => {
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

    test('staff inspects attributable findings, records verified PRC evidence, and member sees safe own COGS status without staff notes or early downloads', async ({
        page,
    }) => {
        const reyesMemberId = runTinker(
            [
                '$fy = App\\Models\\FiscalYear::query()->firstOrFail();',
                '$schedule = App\\Models\\FeeSchedule::query()->where("fiscal_year_id", $fy->id)->firstOrFail();',
                '$staff = App\\Models\\User::query()->where("email", "staff.cogs.verifier@synthetic.acms.test")->firstOrFail();',
                '$reyes = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1002")->firstOrFail();',
                '$obligation = App\\Models\\Obligation::query()->create([',
                '  "member_id" => $reyes->id,',
                '  "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues,',
                '  "fiscal_year_id" => $fy->id,',
                '  "fee_schedule_id" => $schedule->id,',
                '  "assigned_by_user_id" => $staff->id,',
                '  "original_amount_owed" => "2900.00",',
                '  "amount_owed" => "2900.00",',
                '  "status" => App\\Enums\\ObligationStatus::Active,',
                '  "assigned_at" => now(),',
                '  "assigned_date_unknown" => false,',
                ']);',
                '$submission = App\\Models\\PaymentSubmission::factory()->create([',
                '  "member_id" => $reyes->id,',
                '  "created_by_user_id" => $staff->id,',
                '  "submitted_amount" => "2900.00",',
                '  "status" => App\\Enums\\PaymentSubmissionStatus::Confirmed,',
                ']);',
                'App\\Models\\PaymentSubmissionObligation::query()->create([',
                '  "payment_submission_id" => $submission->id,',
                '  "obligation_id" => $obligation->id,',
                ']);',
                '$attempt = App\\Models\\PaymentReviewAttempt::factory()->approved()->create([',
                '  "payment_submission_id" => $submission->id,',
                '  "submitted_by_user_id" => $staff->id,',
                '  "decided_by_user_id" => $staff->id,',
                '  "submitted_amount" => "2900.00",',
                ']);',
                '$confirmed = App\\Models\\ConfirmedPayment::factory()->create([',
                '  "payment_submission_id" => $submission->id,',
                '  "payment_review_attempt_id" => $attempt->id,',
                '  "member_id" => $reyes->id,',
                '  "confirmed_amount" => "2900.00",',
                '  "approved_by_user_id" => $staff->id,',
                ']);',
                'App\\Models\\PaymentAllocation::factory()->create([',
                '  "confirmed_payment_id" => $confirmed->id,',
                '  "obligation_id" => $obligation->id,',
                '  "allocated_amount" => "2900.00",',
                ']);',
                'echo $reyes->id;',
            ].join(' '),
        ).trim();

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/cogs\/eligibility$/);
        await expect(
            page.getByRole('heading', { name: 'COGS Eligibility', level: 1 }),
        ).toBeVisible();
        await expect(
            page.getByText('Authority Limits (GATE-03)'),
        ).toBeVisible();

        await page.getByRole('link', { name: 'Marco Dizon Reyes' }).click();
        await expect(page).toHaveURL(
            new RegExp(`/staff/cogs/eligibility/members/${reyesMemberId}`),
        );

        await expect(
            page.getByText(
                'No authorized PRC licence verification is on record.',
            ),
        ).toBeVisible();

        await page
            .getByRole('button', { name: 'Record PRC verification' })
            .click();
        await expect(page.getByLabel('Verified PRC expiry date')).toBeFocused();
        await expect(
            page.getByText(
                'Enter the verified PRC licence expiry date when recording a verified decision.',
            ),
        ).toBeVisible();

        await page.getByLabel('Verified PRC expiry date').fill('2029-09-30');
        await page
            .getByLabel('External verification source')
            .fill('PRC LERIS Online Verification');
        await page
            .getByLabel('External evidence reference')
            .fill('LERIS-E2E-SYN-99102');
        await page
            .getByLabel(
                'Internal staff notes (optional, never shown to member)',
            )
            .fill('INTERNAL-SECRET-E2E-NOTE-4455');

        page.once('dialog', async (dialog) => {
            await dialog.dismiss();
        });
        await page
            .getByRole('link', { name: 'Back to COGS Eligibility' })
            .click();
        await expect(page).toHaveURL(
            new RegExp(`/staff/cogs/eligibility/members/${reyesMemberId}`),
        );

        await page
            .getByRole('button', { name: 'Record PRC verification' })
            .click();

        await expect(page.getByRole('status').first()).toContainText(
            'Verified PRC licence evidence recorded.',
        );
        await expect(
            page.getByText('Eligible (All checks satisfied)').first(),
        ).toBeVisible();
        await expect(
            page.getByText('LERIS-E2E-SYN-99102').first(),
        ).toBeVisible();
        await expect(
            page.getByText('INTERNAL-SECRET-E2E-NOTE-4455'),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.getByRole('link', { name: 'COGS Status' }).click();
        await expect(page).toHaveURL(/\/cogs-status$/);
        await expect(
            page.getByRole('heading', { name: 'COGS Status', level: 1 }),
        ).toBeVisible();
        await expect(
            page.getByText('Eligibility requirements met').first(),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Certificate Availability: Not yet issued or released',
            ),
        ).toBeVisible();

        await expect(
            page.getByText('INTERNAL-SECRET-E2E-NOTE-4455'),
        ).toHaveCount(0);
        await expect(page.getByText('LERIS-E2E-SYN-99102')).toHaveCount(0);
        await expect(
            page.getByText('staff.cogs.verifier@synthetic.acms.test'),
        ).toHaveCount(0);
        await expect(page.getByRole('link', { name: /download/i })).toHaveCount(
            0,
        );

        const deniedStaffResponse = await page.goto(
            `/staff/cogs/eligibility/members/${reyesMemberId}`,
        );
        expect(deniedStaffResponse?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/cogs-status');
        await expect(
            page.getByRole('heading', { name: 'COGS Status', level: 1 }),
        ).toBeVisible();
        const mobileOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(mobileOverflow).toBe(false);
    });
});
