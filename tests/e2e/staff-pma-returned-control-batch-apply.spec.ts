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
    }).trim();
}

test.describe('Returned PMA control batch apply through individual issuance', () => {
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

    test('applies selected ready rows, separates applied/unchanged/conflicted outcomes after eligibility edit, never releases, and hides apply controls from staging-only staff', async ({
        page,
    }) => {
        const batchId = runTinker(
            [
                '$disk = Illuminate\\Support\\Facades\\Storage::disk("cogs_certificates"); foreach ($disk->allFiles() as $f) { $disk->delete($f); }',
                '$issuer = App\\Models\\User::query()->where("email", "staff.cogs.batch.issuer@synthetic.acms.test")->firstOrFail();',
                '$verifier = App\\Models\\User::query()->where("email", "staff.cogs.verifier@synthetic.acms.test")->firstOrFail();',
                '$fy = App\\Models\\FiscalYear::query()->where("label", "FY 2025-2026")->firstOrFail();',
                '$schedule = App\\Models\\FeeSchedule::query()->where("fiscal_year_id", $fy->id)->firstOrFail();',
                '$elena = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1001")->firstOrFail();',
                '$marco = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1002")->firstOrFail();',
                '$clara = App\\Models\\Member::factory()->create(["first_name" => "Clara", "middle_name" => "Synthetic", "last_name" => "Mendoza", "pma_number" => "PMA-SYN-1003", "prc_number" => "0091003", "standing" => App\\Enums\\MemberStanding::Active]);',
                '$exemptionBasis = ["ruleLabel" => "Approved Life Member exemption", "notes" => "Synthetic Life Member exemption", "exemptComponents" => ["pma_dues", "acms_dues", "mutual_aid_dues"]];',
                'App\\Models\\Obligation::factory()->create(["member_id" => $elena->id, "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues, "fiscal_year_id" => $fy->id, "assigned_by_user_id" => $issuer->id, "original_amount_owed" => "0.00", "amount_owed" => "0.00", "exemption_basis" => $exemptionBasis, "original_exemption_basis" => $exemptionBasis, "status" => App\\Enums\\ObligationStatus::Active]);',
                'foreach ([$marco, $clara] as $paidMember) {',
                '  $ob = App\\Models\\Obligation::factory()->create(["member_id" => $paidMember->id, "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues, "fiscal_year_id" => $fy->id, "fee_schedule_id" => $schedule->id, "assigned_by_user_id" => $issuer->id, "original_amount_owed" => "2900.00", "amount_owed" => "2900.00", "status" => App\\Enums\\ObligationStatus::Active]);',
                '  $sub = App\\Models\\PaymentSubmission::factory()->create(["member_id" => $paidMember->id, "created_by_user_id" => $issuer->id, "submitted_amount" => "2900.00", "status" => App\\Enums\\PaymentSubmissionStatus::Confirmed]);',
                '  App\\Models\\PaymentSubmissionObligation::create(["payment_submission_id" => $sub->id, "obligation_id" => $ob->id]);',
                '  $att = App\\Models\\PaymentReviewAttempt::factory()->approved()->create(["payment_submission_id" => $sub->id, "submitted_by_user_id" => $issuer->id, "decided_by_user_id" => $issuer->id, "submitted_amount" => "2900.00"]);',
                '  $cp = App\\Models\\ConfirmedPayment::factory()->create(["payment_submission_id" => $sub->id, "payment_review_attempt_id" => $att->id, "member_id" => $paidMember->id, "confirmed_amount" => "2900.00", "approved_by_user_id" => $issuer->id]);',
                '  App\\Models\\PaymentAllocation::factory()->create(["confirmed_payment_id" => $cp->id, "obligation_id" => $ob->id, "allocated_amount" => "2900.00"]);',
                '}',
                'foreach ([$elena, $marco, $clara] as $m) {',
                '  app(App\\Actions\\Certificates\\RecordPrcLicenceVerification::class)->execute(actor: $verifier, member: $m, status: App\\Enums\\PrcLicenceVerificationStatus::Verified, verifiedExpiryDate: "2029-05-31", verifiedPrcNumber: $m->prc_number, evidenceSource: "PRC LERIS Online Verification", externalEvidenceReference: "LERIS-E2E-".$m->prc_number);',
                '}',
                '$filing = App\\Models\\PmaRemittanceFiling::factory()->create(["report_reference" => "PMA-REM-P6-E2E-01", "recorded_by_user_id" => $issuer->id]);',
                '$payload = json_encode(["schema_version" => "pma_returned_controls_export_v1", "export_label" => "Synthetic P6 E2E Reviewed Batch", "tabs" => [["tab_name" => "FY 2025-2026 Returns", "rows" => [',
                '  ["row_number" => 2, "row_kind" => "control_return", "control_number" => "PMA-P6-E2E-001", "reported_member_name" => "Elena Cruz Santos", "reported_pma_number" => "PMA-SYN-1001", "fiscal_period" => "FY 2025-2026", "external_return_date" => "2026-07-14", "remittance_linkage_mode" => "evidenced_no_remittance", "no_remittance_reason" => "exempt_membership_classification", "no_remittance_evidence_source" => "ACMS Secretariat Life Member Roster #E2E", "no_remittance_evidence_basis" => "Approved Life Member exempt from annual PMA dues remittance.", "no_remittance_confirmed" => true],',
                '  ["row_number" => 3, "row_kind" => "control_return", "control_number" => "PMA-P6-E2E-002", "reported_member_name" => "Marco Dizon Reyes", "reported_pma_number" => "PMA-SYN-1002", "fiscal_period" => "FY 2025-2026", "external_return_date" => "2026-07-14", "remittance_linkage_mode" => "evidenced_remittance", "filing_references" => ["PMA-REM-P6-E2E-01"]],',
                '  ["row_number" => 4, "row_kind" => "control_return", "control_number" => "PMA-P6-E2E-003", "reported_member_name" => "Clara Synthetic Mendoza", "reported_pma_number" => "PMA-SYN-1003", "fiscal_period" => "FY 2025-2026", "external_return_date" => "2026-07-14", "remittance_linkage_mode" => "evidenced_remittance", "filing_references" => ["PMA-REM-P6-E2E-01"]],',
                '  ["row_number" => 5, "row_kind" => "control_return", "control_number" => "PMA-P6-E2E-HELD-004", "reported_member_name" => "Marco Dizon Reyes", "reported_pma_number" => "PMA-SYN-1002", "fiscal_period" => "FY 2025-2026", "external_return_date" => null, "remittance_linkage_mode" => "evidenced_remittance", "filing_references" => ["PMA-REM-P6-E2E-01"]],',
                '  ["row_number" => 6, "row_kind" => "summary", "control_number" => null, "notes" => "Subtotal footer row"]',
                ']]]], JSON_THROW_ON_ERROR);',
                '$staged = app(App\\Actions\\Pma\\StageReturnedControlBatch::class)->execute(actor: $issuer, batchLabel: "Synthetic P6 E2E Reviewed Batch", returnSource: "PMA National Returned Controls Export #P6-E2E", returnSourceReference: null, sourceFormat: App\\Enums\\ReturnedControlBatchSourceFormat::Json, rawExportContent: $payload, sourceFilename: "p6-e2e.json");',
                'echo $staged->batch->id;',
            ].join(' '),
        );

        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.batch.issuer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);

        await page.goto(`/staff/pma/returned-control-batches/${batchId}`);

        await expect(
            page.getByText(
                'GATE-03 / GATE-04 / Q14/22 — Reviewed Batch Issuance (Separate Release Milestone)',
            ),
        ).toBeVisible();

        const rowCheckboxes = page.locator('input[name="selected_row_ids[]"]');
        await expect(rowCheckboxes).toHaveCount(3);
        await expect(page.getByText('Not selectable').first()).toBeVisible();

        await page
            .getByLabel('Select PMA-P6-E2E-001 for individual issuance')
            .check();
        await page
            .getByRole('button', {
                name: 'Apply selected rows through individual issuance',
            })
            .click();

        await expect(page.getByRole('status').first()).toContainText(
            '1 applied, 0 unchanged, 0 conflicted, 0 failed; 0 releases',
        );
        await expect(
            page.getByText('Batch Apply Run #1 Outcome Breakdown'),
        ).toBeVisible();

        const certLink = page
            .getByRole('link', { name: /View COGS Certificate #/ })
            .first();
        await expect(certLink).toBeVisible();
        await certLink.click();

        await expect(page).toHaveURL(/\/staff\/cogs\/certificates\/\d+$/);
        await expect(
            page.getByText('Awaiting release authorization').first(),
        ).toBeVisible();

        runTinker(
            [
                '$verifier = App\\Models\\User::query()->where("email", "staff.cogs.verifier@synthetic.acms.test")->firstOrFail();',
                '$marco = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1002")->firstOrFail();',
                'app(App\\Actions\\Certificates\\RecordPrcLicenceVerification::class)->execute(actor: $verifier, member: $marco, status: App\\Enums\\PrcLicenceVerificationStatus::Rejected, verifiedExpiryDate: null, verifiedPrcNumber: $marco->prc_number, evidenceSource: "PRC LERIS Recheck", externalEvidenceReference: "LERIS-E2E-REJECT-1002");',
            ].join(' '),
        );

        await page.goto(`/staff/pma/returned-control-batches/${batchId}`);

        await page
            .getByRole('button', { name: 'Select all ready on page (3)' })
            .click();
        await page
            .getByRole('button', {
                name: 'Apply selected rows through individual issuance',
            })
            .click();

        await expect(page.getByRole('status').first()).toContainText(
            '1 applied, 1 unchanged, 1 conflicted, 0 failed; 0 releases',
        );
        await expect(
            page.getByText('Batch Apply Run #2 Outcome Breakdown'),
        ).toBeVisible();

        const counts = runTinker(
            'echo json_encode([App\\Models\\ReturnedControlNumber::query()->count(), App\\Models\\CogsCertificate::query()->count(), App\\Models\\CogsCertificateRelease::query()->count(), count(Illuminate\\Support\\Facades\\Storage::disk("cogs_certificates")->allFiles())]);',
        );
        expect(counts).toBe('[2,2,0,2]');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.controls@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls$/);

        await page.goto(`/staff/pma/returned-control-batches/${batchId}`);
        await expect(
            page.getByText(
                'GATE-04 Authority Hold — Inspection Only (No Apply or Assignment)',
            ),
        ).toBeVisible();
        await expect(
            page.locator('input[name="selected_row_ids[]"]'),
        ).toHaveCount(0);
        await expect(
            page.getByRole('button', {
                name: 'Apply selected rows through individual issuance',
            }),
        ).toHaveCount(0);
    });
});
