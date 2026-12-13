import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { rmSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function runTinker(code: string): string {
    return execFileSync('php', ['artisan', 'tinker', '--execute', code], {
        env: testDbEnv,
        stdio: ['ignore', 'pipe', 'pipe'],
        encoding: 'utf8',
    }).trim();
}

test.describe('V1 integrated rewrite verification across all five workstreams', () => {
    test.afterEach(() => {
        for (const directory of [
            'storage/app/private/legacy-media',
            'storage/app/private/historical-cogs-artifacts',
            'storage/app/private/legacy-election-archives',
            'storage/app/private/rehearsal-recovery-bundles',
            'storage/app/private/cogs-certificates',
            'storage/app/private/payment-proofs',
            'storage/app/private/pma-remittance-filings',
        ]) {
            rmSync(resolve(process.cwd(), directory), {
                recursive: true,
                force: true,
            });
        }

        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('traces a converted Member through H1-H8 recovery, M3 assisted access, F1-F5 arrears settlement, P1-P4 COGS release, E3 private ballot, H7 restricted archive, and 403 boundaries', async ({
        page,
    }) => {
        execFileSync(
            'php',
            [
                'artisan',
                'acms:rehearse-migration',
                '--mode=clean',
                '--synthetic',
                '--operator=staff.reconciliation@synthetic.acms.test',
                '--election-custodian=staff.elections.archive.custodian@synthetic.acms.test',
                '--authorization-ref=SYN-V1-E2E-CLEAN',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        const alphaId = runTinker(
            'echo App\\Models\\Member::query()->where("legacy_source_dataset", "synthetic-legacy-rehearsal-v1")->where("legacy_source_record_ref", "101")->value("id");',
        );
        expect(alphaId).toMatch(/^\d+$/);

        const recoveredProofInfo = JSON.parse(
            runTinker(
                '$a = App\\Models\\LegacyMediaArtifact::query()->where("manifest_entry_key", "proof-5001-receipt-v1")->firstOrFail(); echo json_encode(["id" => (string) $a->id, "sha256" => $a->actual_sha256]);',
            ),
        ) as { id: string; sha256: string };

        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        await page.getByRole('link', { name: 'Rehearsal & Recovery' }).click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/rehearsals$/,
        );
        await expect(
            page.getByTestId('rehearsal-authority-holds-alert'),
        ).toContainText('No Live Cutover Authorized');
        await expect(
            page.getByTestId('rehearsal-authority-holds-alert'),
        ).toContainText('Forward Repair');

        const mediaResponse = await page.request.get(
            `/legacy-media/${recoveredProofInfo.id}`,
        );
        expect(mediaResponse.status()).toBe(200);
        const mediaBytes = await mediaResponse.body();
        expect(createHash('sha256').update(mediaBytes).digest('hex')).toBe(
            recoveredProofInfo.sha256,
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.accounts.helper@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto(`/staff/members/${alphaId}`);
        const freshManilaTimestamp = runTinker(
            'echo Carbon\\CarbonImmutable::now("Asia/Manila")->subMinutes(5)->format("Y-m-d\\TH:i");',
        );
        await page
            .getByLabel('Assigned Sign-in email')
            .fill('alpha.v1.e2e@synthetic.acms.test');
        await page
            .getByLabel('Email channel failure reason')
            .selectOption('missing_email');
        await page
            .getByLabel('Approved verification method')
            .selectOption('in_person_id_and_roster_match');
        await page
            .getByLabel('Identity evidence reference')
            .fill('SYN-V1-E2E-ASSIST-01');
        await page
            .getByLabel('Identity verified at (Manila time)')
            .fill(freshManilaTimestamp);
        await page
            .getByRole('button', { name: 'Issue assisted handoff' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Assisted account activation handoff has been authorized.',
        );
        const handoffUrl = await page
            .getByLabel('One-time assisted handoff URL')
            .inputValue();
        expect(handoffUrl).toContain('/activate-account/');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto(handoffUrl);
        await page
            .getByLabel('New password', { exact: true })
            .fill('ConvertedV1!2026');
        await page
            .getByLabel('Confirm new password', { exact: true })
            .fill('ConvertedV1!2026');
        await page.getByRole('button', { name: 'Activate account' }).click();
        await expect(page).toHaveURL(/\/profile$/);
        await expect(page.getByText('SYN-PMA-0101')).toBeVisible();
        await expect(page.getByText('SYN-PRC-0101')).toBeVisible();

        await page.getByRole('link', { name: 'COGS Status' }).click();
        await expect(page).toHaveURL(/\/cogs-status$/);
        await expect(page.getByText('Action required').first()).toBeVisible();
        await expect(page.getByText(/GATE-06/).first()).toBeVisible();

        await page.setViewportSize({ width: 375, height: 812 });
        const mobileMenuButton = page.getByRole('button', {
            name: 'Open navigation menu',
        });
        if (await mobileMenuButton.isVisible()) {
            await mobileMenuButton.click();
        }
        await page
            .getByRole('navigation', { name: 'Primary navigation' })
            .getByRole('link', { name: 'My Obligations' })
            .click();
        await expect(page).toHaveURL(/\/obligations$/);

        const mobileOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(mobileOverflow).toBe(false);

        await page.locator('input[name="obligation_ids[]"]').first().check();
        await page.getByRole('button', { name: 'Use selected total' }).click();
        await expect(page.getByLabel('Submitted amount (PHP)')).toHaveValue(
            '2200.00',
        );
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'v1-alpha-arrears-2200.pdf',
                mimeType: 'application/pdf',
                buffer: Buffer.from(
                    '%PDF-1.4\n%v1-e2e-arrears-settlement\n%%EOF\n',
                    'utf-8',
                ),
            });
        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();
        await expect(page.getByRole('status')).toContainText(
            'Your payment proof has been submitted for review.',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.setViewportSize({ width: 1280, height: 900 });
        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.getByRole('link', { name: 'Review submission' }).click();
        await page.locator('input[type="checkbox"]').first().check();
        await page.getByRole('button', { name: 'Confirm payment' }).click();
        await expect(page.getByRole('status')).toContainText(
            'Payment submission confirmed and allocations recorded.',
        );

        await page.goto('/staff/elections/archives');
        await expect(
            page.getByRole('heading', { name: /Access Denied|Forbidden/i }),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/reports\/verified-collections$/,
        );
        await expect(page.getByText('PHP 2,200.00').first()).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        runTinker(
            [
                '$alpha = App\\Models\\Member::query()->where("legacy_source_dataset", "synthetic-legacy-rehearsal-v1")->where("legacy_source_record_ref", "101")->firstOrFail();',
                '$fy = App\\Models\\FiscalYear::query()->where("starts_on", "2025-06-01")->firstOrFail();',
                '$reconciler = App\\Models\\User::query()->where("email", "staff.reconciliation@synthetic.acms.test")->firstOrFail();',
                '$verifier = App\\Models\\User::query()->where("email", "staff.cogs.verifier@synthetic.acms.test")->firstOrFail();',
                '$batch = App\\Models\\LegacyImportBatch::query()->where("dataset_id", "synthetic-legacy-rehearsal-v1")->latest("id")->firstOrFail();',
                'foreach (App\\Models\\LegacyReconciliationDiscrepancy::query()->where("batch_id", $batch->id)->whereIn("legacy_source_record_ref", ["101", "5001", "5002"])->get() as $d) {',
                '  app(App\\Actions\\LegacyStaging\\RecordLegacyDiscrepancyDisposition::class)->execute($reconciler, $d, App\\Enums\\LegacyDiscrepancyClassification::SourceGap, App\\Enums\\LegacyDiscrepancyDispositionStatus::AcceptedSourceGap, "Synthetic V1 E2E Q25 acceptance", "SYN-V1-E2E-Q25");',
                '}',
                'app(App\\Actions\\Certificates\\RecordPrcLicenceVerification::class)->execute(actor: $verifier, member: $alpha, status: App\\Enums\\PrcLicenceVerificationStatus::Verified, verifiedExpiryDate: "2029-12-31", verifiedPrcNumber: $alpha->prc_number, evidenceSource: "PRC LERIS Online Verification", externalEvidenceReference: "SYN-V1-E2E-PRC");',
                '$filing = App\\Models\\PmaRemittanceFiling::factory()->create(["recorded_by_user_id" => $verifier->id]);',
                'App\\Models\\ReturnedControlNumber::factory()->create(["control_number_literal" => "PMA-V1-E2E-2026-01", "control_number_normalized" => "PMA-V1-E2E-2026-01", "member_id" => $alpha->id, "fiscal_year_id" => $fy->id, "remittance_linkage_mode" => App\\Enums\\PmaReturnedControlLinkageMode::EvidencedRemittance, "pma_remittance_filing_id" => $filing->id, "staging_status" => App\\Enums\\ReturnedControlStagingStatus::StagedForReview, "hold_reasons" => [], "encoded_by_user_id" => $verifier->id]);',
            ].join(' '),
        );

        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.issuer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);

        await page.getByRole('link', { name: 'Issue COGS' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates\/create$/);
        await expect(
            page.getByText(
                'All five live COGS eligibility checks are currently satisfied.',
            ),
        ).toBeVisible();
        await page
            .getByRole('button', { name: 'Issue Preserved COGS' })
            .click();

        await expect(page).toHaveURL(/\/staff\/cogs\/certificates\/\d+$/);
        const certId = page
            .url()
            .match(/\/staff\/cogs\/certificates\/(\d+)$/)![1];
        await expect(
            page.getByText('Awaiting Separate Release Authorization', {
                exact: true,
            }),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.cogs.releaser@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/cogs\/certificates$/);

        await page.getByRole('link', { name: 'PMA-V1-E2E-2026-01' }).click();
        await page
            .getByLabel('Explicit release authorization reason')
            .fill('Explicitly release synthetic V1 converted member COGS.');
        await page
            .getByLabel('Release authority reference (optional)')
            .fill('SYN-V1-E2E-REL-01');
        page.once('dialog', async (dialog) => {
            await dialog.accept();
        });
        await page
            .getByRole('button', { name: 'Authorize Member Portal Release' })
            .click();
        await expect(page.getByRole('status').first()).toContainText(
            'COGS certificate release explicitly authorized.',
        );

        const electionId = runTinker(
            [
                '$staff = App\\Models\\User::query()->where("email", "staff.elections@synthetic.acms.test")->firstOrFail();',
                '$alpha = App\\Models\\Member::query()->where("legacy_source_dataset", "synthetic-legacy-rehearsal-v1")->where("legacy_source_record_ref", "101")->firstOrFail();',
                '$now = Carbon\\CarbonImmutable::now("UTC");',
                '$e = App\\Models\\Election::query()->create(["election_code" => "SYN-V1-E2E-BALLOT", "title" => "V1 Integrated Synthetic Rehearsal Election", "scope_label" => "Synthetic Rehearsal", "authority_source" => "Local COMELEC Synthetic", "authority_reference" => "SYN-V1-ELEC", "voting_opens_at" => $now->subHour(), "voting_closes_at" => $now->addHours(2), "preparation_status" => App\\Enums\\ElectionPreparationStatus::Prepared, "voting_status" => App\\Enums\\ElectionVotingStatus::Disabled, "is_synthetic_rehearsal" => true, "ballot_min_selections" => 1, "ballot_max_selections" => 15, "prepared_at" => $now->subMinutes(30), "prepared_by_user_id" => $staff->id, "created_by_user_id" => $staff->id, "updated_by_user_id" => $staff->id]);',
                '$pos = App\\Models\\ElectionPosition::query()->create(["election_id" => $e->id, "title" => "Board of Directors", "seat_count" => 1, "sort_order" => 0, "authority_reference" => "SYN-V1-POS", "is_active" => true, "created_by_user_id" => $staff->id, "updated_by_user_id" => $staff->id]);',
                'App\\Models\\ElectionCandidate::query()->create(["election_id" => $e->id, "election_position_id" => $pos->id, "display_name" => "Dr. Synthetic Nominee One", "candidate_code" => "SYN-V1-N1", "status" => App\\Enums\\ElectionCandidateStatus::Active, "sort_order" => 0, "approval_source" => "Local COMELEC", "approval_reference" => "SYN-V1-SLATE-1", "created_by_user_id" => $staff->id, "updated_by_user_id" => $staff->id]);',
                '$rv = App\\Models\\ElectionVoterRollVersion::query()->create(["election_id" => $e->id, "version_number" => 1, "status" => App\\Enums\\ElectionVoterRollVersionStatus::Draft, "is_current" => false, "list_source" => "V1 Rehearsal Roll", "authority_reference" => "SYN-V1-ROLL", "created_by_user_id" => $staff->id, "updated_by_user_id" => $staff->id]);',
                'App\\Models\\ElectionVoterRollEntry::query()->create(["election_id" => $e->id, "election_voter_roll_version_id" => $rv->id, "member_id" => $alpha->id, "entry_status" => App\\Enums\\ElectionVoterRollEntryStatus::Admitted, "admission_basis" => App\\Enums\\ElectionVoterRollAdmissionBasis::ApprovedRollList, "grants_roll_eligibility" => true, "source_reference" => "SYN-V1-ROLL", "authority_reference" => "SYN-V1-ROLL", "contact_channel_status" => App\\Enums\\ElectionVoterContactChannelStatus::MemberVerified, "recorded_by_user_id" => $staff->id, "updated_by_user_id" => $staff->id]);',
                '$rv->forceFill(["status" => App\\Enums\\ElectionVoterRollVersionStatus::Frozen, "is_current" => true, "frozen_at" => $now->subMinutes(20), "frozen_by_user_id" => $staff->id, "effective_changes_snapshot" => ["parent_version_number" => null, "admitted_count" => 1, "carried_forward_count" => 0, "newly_admitted_count" => 1, "exempt_count" => 0, "removed_count" => 0, "held_unresolved_count" => 0]])->save();',
                'echo $e->id;',
            ].join(' '),
        );
        expect(electionId).toMatch(/^\d+$/);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('alpha.v1.e2e@synthetic.acms.test');
        await page.getByLabel('Password').fill('ConvertedV1!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.getByRole('link', { name: 'COGS Status' }).click();
        await expect(page).toHaveURL(/\/cogs-status$/);
        await expect(
            page.getByText('Eligibility requirements met').first(),
        ).toBeVisible();
        const certDownload = await page.request.get(
            `/cogs-certificates/${certId}/download`,
        );
        expect(certDownload.status()).toBe(200);
        const certBytes = await certDownload.body();
        expect(certBytes.subarray(0, 5).toString('utf-8')).toBe('%PDF-');

        await page.goto(`/elections/${electionId}/ballot`);
        await expect(
            page.getByRole('heading', {
                name: 'V1 Integrated Synthetic Rehearsal Election',
            }),
        ).toBeVisible();
        await page.getByLabel(/Dr\. Synthetic Nominee One/).check();
        await page
            .getByRole('button', { name: 'Review ballot choices' })
            .click();
        await page
            .getByLabel(
                'I have reviewed my selections and understand this confirmation is final.',
            )
            .check();
        await page
            .getByRole('button', { name: 'Confirm private ballot' })
            .click();
        await expect(page.getByText('Private Ballot Confirmed')).toBeVisible();
        await expect(page.getByText('Ballot Privacy Preserved')).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.elections.archive.custodian@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/elections\/archives$/);
        await expect(
            page.getByRole('heading', { name: 'Historical Election Archives' }),
        ).toBeVisible();
        await expect(page.getByText('GATE-01', { exact: true })).toBeVisible();
        await expect(page.getByText('GATE-06', { exact: true })).toBeVisible();
    });
});
