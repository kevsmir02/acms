import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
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

test.describe('COGS preserved issuance, independent release authorization, and byte-identical member download', () => {
    test.afterEach(() => {
        runTinker(
            '$disk = Illuminate\\Support\\Facades\\Storage::disk("cogs_certificates"); foreach ($disk->allFiles() as $f) { $disk->delete($f); }',
        );
        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('issuer preserves synthetic specimen without implicit release, releaser explicitly authorizes release, and member downloads byte-identical PDF even after profile edits', async ({
        page,
    }) => {
        runTinker(
            [
                '$fy = App\\Models\\FiscalYear::query()->firstOrFail();',
                '$schedule = App\\Models\\FeeSchedule::query()->where("fiscal_year_id", $fy->id)->firstOrFail();',
                '$verifier = App\\Models\\User::query()->where("email", "staff.cogs.verifier@synthetic.acms.test")->firstOrFail();',
                '$reyes = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1002")->firstOrFail();',
                '$obligation = App\\Models\\Obligation::query()->create([',
                '  "member_id" => $reyes->id,',
                '  "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues,',
                '  "fiscal_year_id" => $fy->id,',
                '  "fee_schedule_id" => $schedule->id,',
                '  "assigned_by_user_id" => $verifier->id,',
                '  "original_amount_owed" => "2900.00",',
                '  "amount_owed" => "2900.00",',
                '  "status" => App\\Enums\\ObligationStatus::Active,',
                '  "assigned_at" => now(),',
                '  "assigned_date_unknown" => false,',
                ']);',
                '$submission = App\\Models\\PaymentSubmission::factory()->create([',
                '  "member_id" => $reyes->id,',
                '  "created_by_user_id" => $verifier->id,',
                '  "submitted_amount" => "2900.00",',
                '  "status" => App\\Enums\\PaymentSubmissionStatus::Confirmed,',
                ']);',
                'App\\Models\\PaymentSubmissionObligation::query()->create([',
                '  "payment_submission_id" => $submission->id,',
                '  "obligation_id" => $obligation->id,',
                ']);',
                '$attempt = App\\Models\\PaymentReviewAttempt::factory()->approved()->create([',
                '  "payment_submission_id" => $submission->id,',
                '  "submitted_by_user_id" => $verifier->id,',
                '  "decided_by_user_id" => $verifier->id,',
                '  "submitted_amount" => "2900.00",',
                ']);',
                '$confirmed = App\\Models\\ConfirmedPayment::factory()->create([',
                '  "payment_submission_id" => $submission->id,',
                '  "payment_review_attempt_id" => $attempt->id,',
                '  "member_id" => $reyes->id,',
                '  "confirmed_amount" => "2900.00",',
                '  "approved_by_user_id" => $verifier->id,',
                ']);',
                'App\\Models\\PaymentAllocation::factory()->create([',
                '  "confirmed_payment_id" => $confirmed->id,',
                '  "obligation_id" => $obligation->id,',
                '  "allocated_amount" => "2900.00",',
                ']);',
                'app(App\\Actions\\Certificates\\RecordPrcLicenceVerification::class)->execute(',
                '  actor: $verifier,',
                '  member: $reyes,',
                '  status: App\\Enums\\PrcLicenceVerificationStatus::Verified,',
                '  verifiedExpiryDate: "2029-09-30",',
                '  verifiedPrcNumber: "0091002",',
                '  evidenceSource: "PRC LERIS Online Verification",',
                '  externalEvidenceReference: "LERIS-E2E-P4-1002",',
                ');',
                '$filing = App\\Models\\PmaRemittanceFiling::factory()->create(["recorded_by_user_id" => $verifier->id]);',
                'App\\Models\\ReturnedControlNumber::factory()->create([',
                '  "control_number_literal" => "PMA-CN-E2E-2026-01",',
                '  "control_number_normalized" => "PMA-CN-E2E-2026-01",',
                '  "member_id" => $reyes->id,',
                '  "fiscal_year_id" => $fy->id,',
                '  "remittance_linkage_mode" => App\\Enums\\PmaReturnedControlLinkageMode::EvidencedRemittance,',
                '  "pma_remittance_filing_id" => $filing->id,',
                '  "staging_status" => App\\Enums\\ReturnedControlStagingStatus::StagedForReview,',
                '  "hold_reasons" => [],',
                '  "encoded_by_user_id" => $verifier->id,',
                ']);',
            ].join(' '),
        );

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.issuer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);
        await expect(
            page.getByRole('heading', { name: 'COGS Certificates', level: 1 }),
        ).toBeVisible();

        await page.getByRole('link', { name: 'Issue COGS' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates\/create$/);
        await expect(
            page.getByText('Issuance Only (Separate Release Required)'),
        ).toBeVisible();
        await expect(
            page.getByText(
                'All five live COGS eligibility checks are currently satisfied.',
            ),
        ).toBeVisible();

        await page
            .getByRole('button', { name: 'Issue Preserved COGS' })
            .click();

        await expect(page).toHaveURL(/\/staff\/cogs\/certificates\/\d+$/);
        const certificateUrl = page.url();
        const certificateIdMatch = certificateUrl.match(
            /\/staff\/cogs\/certificates\/(\d+)$/,
        );
        expect(certificateIdMatch).not.toBeNull();
        const certificateId = certificateIdMatch![1];

        await expect(page.getByRole('status').first()).toContainText(
            'COGS synthetic specimen preserved and control number assigned',
        );
        await expect(
            page.getByText('Awaiting Separate Release Authorization', {
                exact: true,
            }),
        ).toBeVisible();
        await expect(
            page.getByRole('button', {
                name: 'Authorize Member Portal Release',
            }),
        ).toHaveCount(0);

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
            page.getByText(
                'Certificate Availability: Issued — awaiting release authorization',
            ),
        ).toBeVisible();
        await expect(page.getByRole('link', { name: /download/i })).toHaveCount(
            0,
        );

        const unreleasedDownload = await page.request.get(
            `/cogs-certificates/${certificateId}/download`,
        );
        expect(unreleasedDownload.status()).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.releaser@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);

        await page.getByRole('link', { name: 'PMA-CN-E2E-2026-01' }).click();
        await expect(page).toHaveURL(
            new RegExp(`/staff/cogs/certificates/${certificateId}$`),
        );

        await page
            .getByRole('button', { name: 'Authorize Member Portal Release' })
            .click();
        await expect(
            page.getByLabel('Explicit release authorization reason'),
        ).toBeFocused();
        await expect(
            page.getByText('Provide an explicit release authorization reason.'),
        ).toBeVisible();

        await page
            .getByLabel('Explicit release authorization reason')
            .fill('Verified live PRC licence and approved E2E release.');
        await page
            .getByLabel('Release authority reference (optional)')
            .fill('SYN-E2E-REL-2026-01');

        page.once('dialog', async (dialog) => {
            await dialog.dismiss();
        });
        await page
            .getByRole('link', { name: 'Back to COGS Certificates' })
            .click();
        await expect(page).toHaveURL(
            new RegExp(`/staff/cogs/certificates/${certificateId}$`),
        );

        await page
            .getByRole('button', { name: 'Authorize Member Portal Release' })
            .click();

        await expect(page.getByRole('status').first()).toContainText(
            'COGS certificate release explicitly authorized.',
        );
        await expect(
            page.getByText('Separately authorized after issuance'),
        ).toBeVisible();
        await expect(page.getByText('SYN-E2E-REL-2026-01')).toBeVisible();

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
            page.getByText(
                'Certificate Availability: Released and available for download',
            ),
        ).toBeVisible();

        const downloadLink = page.getByRole('link', {
            name: 'Download Preserved COGS PDF',
        });
        await expect(downloadLink).toBeVisible();
        const downloadHref = await downloadLink.getAttribute('href');
        expect(downloadHref).toBeTruthy();

        const firstDownload = await page.request.get(downloadHref!);
        expect(firstDownload.status()).toBe(200);
        expect(firstDownload.headers()['content-type']).toContain(
            'application/pdf',
        );
        const firstBytes = await firstDownload.body();
        const firstSha256 = createHash('sha256')
            .update(firstBytes)
            .digest('hex');
        const firstText = firstBytes.toString('latin1');
        expect(firstText.startsWith('%PDF-1.4')).toBe(true);
        expect(firstText).toContain('SYNTHETIC SPECIMEN');
        expect(firstText).toContain('Marco Dizon Reyes');
        expect(firstText).toContain('PMA-CN-E2E-2026-01');

        runTinker(
            'App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1002")->update(["first_name" => "EditedName", "last_name" => "AfterRelease"]);',
        );

        const secondDownload = await page.request.get(downloadHref!);
        expect(secondDownload.status()).toBe(200);
        const secondBytes = await secondDownload.body();
        const secondSha256 = createHash('sha256')
            .update(secondBytes)
            .digest('hex');
        expect(secondSha256).toBe(firstSha256);
        expect(secondBytes.toString('latin1')).toContain('Marco Dizon Reyes');
        expect(secondBytes.toString('latin1')).not.toContain('EditedName');

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/cogs-status');
        await expect(
            page.getByRole('link', { name: 'Download Preserved COGS PDF' }),
        ).toBeVisible();
        const mobileOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(mobileOverflow).toBe(false);
    });
});
