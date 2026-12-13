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

test.describe('COGS correction replacement, re-delivery distinction, lineage history, and evidenced withdrawal (P7)', () => {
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

    test('issuer-only is refused dispositions, authority performs typo correction preserving original hash and distinct re-delivery, enforces GATE-03/GATE-06 holds, and records evidenced withdrawal without deletion', async ({
        page,
    }) => {
        const seedOutput = runTinker(
            [
                '$fy = App\\Models\\FiscalYear::query()->firstOrFail();',
                '$schedule = App\\Models\\FeeSchedule::query()->where("fiscal_year_id", $fy->id)->firstOrFail();',
                '$verifier = App\\Models\\User::query()->where("email", "staff.cogs.verifier@synthetic.acms.test")->firstOrFail();',
                '$authority = App\\Models\\User::query()->where("email", "staff.cogs.authority@synthetic.acms.test")->firstOrFail();',
                '$reyes = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1002")->firstOrFail();',
                '$reyes->update(["last_name" => "Reyez"]);',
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
                '  externalEvidenceReference: "LERIS-E2E-P7-1002",',
                ');',
                '$filing = App\\Models\\PmaRemittanceFiling::factory()->create(["recorded_by_user_id" => $verifier->id]);',
                '$controlOne = App\\Models\\ReturnedControlNumber::factory()->create([',
                '  "control_number_literal" => "PMA-CN-E2E-P7-01",',
                '  "control_number_normalized" => "PMA-CN-E2E-P7-01",',
                '  "member_id" => $reyes->id,',
                '  "fiscal_year_id" => $fy->id,',
                '  "remittance_linkage_mode" => App\\Enums\\PmaReturnedControlLinkageMode::EvidencedRemittance,',
                '  "pma_remittance_filing_id" => $filing->id,',
                '  "staging_status" => App\\Enums\\ReturnedControlStagingStatus::StagedForReview,',
                '  "hold_reasons" => [],',
                '  "encoded_by_user_id" => $verifier->id,',
                '  "encoded_at" => Carbon\\CarbonImmutable::parse("2026-07-10 02:00:00", "UTC"),',
                ']);',
                '$certOne = app(App\\Actions\\Certificates\\IssueCogsCertificate::class)->execute(',
                '  actor: $authority,',
                '  returnedControl: $controlOne,',
                '  authorizeRelease: true,',
                '  releaseReason: "Initial release before synthetic typo correction.",',
                '  releaseAuthorityReference: "SYN-E2E-P7-REL-1",',
                ')->certificate;',
                '$reyes->update(["last_name" => "Reyes"]);',
                'App\\Models\\ReturnedControlNumber::factory()->create([',
                '  "control_number_literal" => "PMA-CN-E2E-P7-02",',
                '  "control_number_normalized" => "PMA-CN-E2E-P7-02",',
                '  "member_id" => $reyes->id,',
                '  "fiscal_year_id" => $fy->id,',
                '  "remittance_linkage_mode" => App\\Enums\\PmaReturnedControlLinkageMode::EvidencedRemittance,',
                '  "pma_remittance_filing_id" => $filing->id,',
                '  "staging_status" => App\\Enums\\ReturnedControlStagingStatus::StagedForReview,',
                '  "hold_reasons" => [],',
                '  "encoded_by_user_id" => $verifier->id,',
                '  "encoded_at" => Carbon\\CarbonImmutable::parse("2026-07-15 02:00:00", "UTC"),',
                ']);',
                'echo "CERT_V1_ID=".$certOne->id."|SHA=".$certOne->artifact_sha256;',
            ].join(' '),
        );

        const seedMatch = seedOutput.match(
            /CERT_V1_ID=(\d+)\|SHA=([a-f0-9]{64})/,
        );
        expect(seedMatch).not.toBeNull();
        const v1Id = seedMatch![1];
        const v1ExpectedSha = seedMatch![2];

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.issuer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);

        await page.getByRole('link', { name: 'PMA-CN-E2E-P7-01' }).click();
        await expect(page).toHaveURL(
            new RegExp(`/staff/cogs/certificates/${v1Id}$`),
        );

        await expect(
            page.getByText('Evidenced Disposition Authority Required'),
        ).toBeVisible();
        await expect(
            page.getByRole('button', {
                name: 'Issue Linked Replacement Certificate',
            }),
        ).toHaveCount(0);
        await expect(
            page.getByRole('button', { name: 'Record Evidenced Withdrawal' }),
        ).toHaveCount(0);

        const issuerRedelivery = await page.request.get(
            `/cogs-certificates/${v1Id}/download`,
        );
        expect(issuerRedelivery.status()).toBe(200);
        const issuerRedeliveryBytes = await issuerRedelivery.body();
        expect(
            createHash('sha256').update(issuerRedeliveryBytes).digest('hex'),
        ).toBe(v1ExpectedSha);
        expect(issuerRedeliveryBytes.toString('latin1')).toContain(
            'Marco Dizon Reyez',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.authority@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);

        await page.getByRole('link', { name: 'PMA-CN-E2E-P7-01' }).click();
        await expect(page).toHaveURL(
            new RegExp(`/staff/cogs/certificates/${v1Id}$`),
        );

        await expect(
            page.getByText('Policy & Custody Hold (GATE-03 / GATE-06)'),
        ).toBeVisible();

        await page
            .getByRole('button', {
                name: 'Issue Linked Replacement Certificate',
            })
            .click();
        await expect(page.getByLabel('Correction reason')).toBeFocused();
        await expect(
            page.getByText(
                'Provide a clear reason documenting why this replacement certificate is required.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Replacement authority reference')
            .fill('SYN-E2E-P7-CORR-01');
        await page
            .getByLabel('Correction reason')
            .fill('Corrected synthetic surname typo from Reyez to Reyes.');
        await page
            .getByLabel('Supporting correction evidence summary')
            .fill('Verified canonical member surname update and issuer memo.');
        await page
            .getByLabel('Replacement certificate date (Asia/Manila)')
            .fill('2026-07-10');

        await page
            .getByRole('button', {
                name: 'Issue Linked Replacement Certificate',
            })
            .click();
        await expect(
            page.getByText(/Backdating is not permitted on replacement/),
        ).toBeVisible();

        await page
            .getByLabel('Replacement certificate date (Asia/Manila)')
            .fill('2026-07-15');
        await page
            .getByRole('button', {
                name: 'Issue Linked Replacement Certificate',
            })
            .click();

        await expect(page.getByRole('status').first()).toContainText(
            'Evidenced replacement COGS v2 preserved and linked to v1',
        );
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates\/\d+$/);
        const v2Match = page.url().match(/\/staff\/cogs\/certificates\/(\d+)$/);
        expect(v2Match).not.toBeNull();
        const v2Id = v2Match![1];
        expect(v2Id).not.toBe(v1Id);
        await expect(page.getByText('PMA-CN-E2E-P7-01').first()).toBeVisible();
        await expect(page.getByText('PMA-CN-E2E-P7-02').first()).toBeVisible();
        await expect(page.getByText('Marco Dizon Reyez')).toBeVisible();
        await expect(page.getByText('Marco Dizon Reyes').first()).toBeVisible();
        await expect(page.getByText(v1ExpectedSha)).toBeVisible();

        const v1AfterReplace = await page.request.get(
            `/cogs-certificates/${v1Id}/download`,
        );
        expect(v1AfterReplace.status()).toBe(200);
        const v1AfterReplaceBytes = await v1AfterReplace.body();
        expect(
            createHash('sha256').update(v1AfterReplaceBytes).digest('hex'),
        ).toBe(v1ExpectedSha);
        expect(v1AfterReplaceBytes.toString('latin1')).toContain(
            'Marco Dizon Reyez',
        );

        const v2Download = await page.request.get(
            `/cogs-certificates/${v2Id}/download`,
        );
        expect(v2Download.status()).toBe(200);
        const v2Bytes = await v2Download.body();
        const v2Sha = createHash('sha256').update(v2Bytes).digest('hex');
        expect(v2Sha).not.toBe(v1ExpectedSha);
        expect(v2Bytes.toString('latin1')).toContain('Marco Dizon Reyes');
        expect(v2Bytes.toString('latin1')).toContain('Replacement Version v2');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const memberSupersededV1 = await page.request.get(
            `/cogs-certificates/${v1Id}/download`,
        );
        expect(memberSupersededV1.status()).toBe(403);

        await page.getByRole('link', { name: 'COGS Status' }).click();
        await expect(page).toHaveURL(/\/cogs-status$/);
        await expect(
            page.getByText(
                'Certificate Availability: Issued — awaiting release authorization',
            ),
        ).toBeVisible();
        await expect(
            page.getByText(
                /Prior superseded certificate versions are preserved.*GATE-06/,
            ),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.authority@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);

        await page.getByRole('link', { name: 'PMA-CN-E2E-P7-02' }).click();
        await expect(page).toHaveURL(
            new RegExp(`/staff/cogs/certificates/${v2Id}$`),
        );

        await page
            .getByLabel('Withdrawal authority reference')
            .fill('SYN-E2E-P7-WD-01');
        await page
            .getByLabel('Withdrawal reason')
            .fill(
                'Synthetic evidenced withdrawal verifying original PDF retention.',
            );
        await page
            .getByLabel('Supporting withdrawal evidence summary')
            .fill('Verified issuer withdrawal order SYN-E2E-P7-WD-01.');
        await page
            .getByRole('button', { name: 'Record Evidenced Withdrawal' })
            .click();

        await expect(page.getByRole('status').first()).toContainText(
            'Evidenced COGS withdrawal disposition recorded.',
        );
        await expect(
            page.getByText('Recorded Immutable Disposition'),
        ).toBeVisible();
        await expect(page.getByText('SYN-E2E-P7-WD-01').first()).toBeVisible();

        const staffWithdrawnV2 = await page.request.get(
            `/cogs-certificates/${v2Id}/download`,
        );
        expect(staffWithdrawnV2.status()).toBe(200);
        expect(
            createHash('sha256')
                .update(await staffWithdrawnV2.body())
                .digest('hex'),
        ).toBe(v2Sha);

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
                'Certificate Availability: Withdrawn — unavailable for download',
            ),
        ).toBeVisible();
        const memberWithdrawnV2 = await page.request.get(
            `/cogs-certificates/${v2Id}/download`,
        );
        expect(memberWithdrawnV2.status()).toBe(403);

        await page.setViewportSize({ width: 390, height: 844 });
        const mobileOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(mobileOverflow).toBe(false);
    });
});
