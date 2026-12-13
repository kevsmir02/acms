import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

interface SeededCertificationScenario {
    openElectionId: string;
    tiedClosedElectionId: string;
}

function seedSyntheticCertificationScenario(): SeededCertificationScenario {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();

        $setup = App\\Models\\User::query()->where('email', 'staff.elections@synthetic.acms.test')->firstOrFail();
        $rollOfficer = App\\Models\\User::query()->where('email', 'staff.elections.roll@synthetic.acms.test')->firstOrFail();
        $santosUser = App\\Models\\User::query()->where('email', 'member.santos@synthetic.acms.test')->firstOrFail();
        $reyesUser = App\\Models\\User::query()->where('email', 'member.reyes@synthetic.acms.test')->firstOrFail();
        $santos = $santosUser->member;
        $reyes = $reyesUser->member;

        $now = Carbon\\CarbonImmutable::now('UTC');

        $makeRoll = static function (
            App\\Models\\Election $election,
            array $members,
            string $source,
            string $authorityRef,
        ) use ($rollOfficer): App\\Models\\ElectionVoterRollVersion {
            $draft = app(App\\Actions\\Elections\\CreateElectionVoterRollVersion::class)->execute(
                actor: $rollOfficer,
                election: $election,
                listSource: $source,
                authorityReference: $authorityRef,
                changeSummary: 'Synthetic E5 E2E roll setup.',
            );

            foreach ($members as $member) {
                app(App\\Actions\\Elections\\AddElectionVoterRollEntry::class)->execute(
                    actor: $rollOfficer,
                    election: $election,
                    version: $draft,
                    entryStatus: App\\Enums\\ElectionVoterRollEntryStatus::Admitted,
                    admissionBasis: App\\Enums\\ElectionVoterRollAdmissionBasis::ApprovedRollList,
                    memberId: $member->id,
                    legacyIdentityCandidateId: null,
                    sourceReference: 'SYN-E5-E2E-ROW-'.$member->id,
                    authorityReference: $authorityRef,
                    contactChannelStatus: App\\Enums\\ElectionVoterContactChannelStatus::MemberVerified,
                );
            }

            return app(App\\Actions\\Elections\\FreezeElectionVoterRollVersion::class)->execute(
                actor: $rollOfficer,
                election: $election,
                version: $draft,
            );
        };

        $openElection = App\\Models\\Election::query()->create([
            'election_code' => 'SYN-E5-OPEN-2027',
            'title' => 'Synthetic Open Window Election E5',
            'scope_label' => 'Synthetic Open E5',
            'authority_source' => 'Synthetic COMELEC',
            'authority_reference' => 'SYN-E5-OPEN-REF',
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHours(2),
            'preparation_status' => App\\Enums\\ElectionPreparationStatus::Prepared,
            'voting_status' => App\\Enums\\ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 1,
            'ballot_max_selections' => 5,
            'prepared_at' => $now->subHours(2),
            'prepared_by_user_id' => $setup->id,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $openPos = App\\Models\\ElectionPosition::query()->create([
            'election_id' => $openElection->id,
            'title' => 'Secretary',
            'seat_count' => 1,
            'sort_order' => 1,
            'authority_reference' => 'SYN-E5-OPEN-REF',
            'is_active' => true,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $openCand = App\\Models\\ElectionCandidate::query()->create([
            'election_id' => $openElection->id,
            'election_position_id' => $openPos->id,
            'display_name' => 'Dr. Sealed Preclose Nominee',
            'candidate_code' => 'SYN-SEALED-01',
            'status' => App\\Enums\\ElectionCandidateStatus::Active,
            'sort_order' => 1,
            'approval_source' => 'Synthetic COMELEC',
            'approval_reference' => 'SYN-E5-OPEN-REF',
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $makeRoll($openElection, [$santos, $reyes], 'Synthetic Open Roll v1', 'SYN-E5-OPEN-ROLL-1');

        app(App\\Actions\\Elections\\ConfirmPrivateBallot::class)->execute(
            actor: $santosUser,
            election: $openElection,
            candidateIds: [$openCand->id],
            idempotencyKey: 'syn-e5-e2e-open-1',
        );

        $tiedElection = App\\Models\\Election::query()->create([
            'election_code' => 'SYN-E5-TIED-2027',
            'title' => 'Synthetic Closed Certification Election E5',
            'scope_label' => 'Synthetic Closed E5',
            'authority_source' => 'Synthetic COMELEC',
            'authority_reference' => 'SYN-E5-TIED-REF',
            'voting_opens_at' => $now->subHours(2),
            'voting_closes_at' => $now->addHours(2),
            'preparation_status' => App\\Enums\\ElectionPreparationStatus::Prepared,
            'voting_status' => App\\Enums\\ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 0,
            'ballot_max_selections' => 5,
            'prepared_at' => $now->subHours(3),
            'prepared_by_user_id' => $setup->id,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $tiedPos = App\\Models\\ElectionPosition::query()->create([
            'election_id' => $tiedElection->id,
            'title' => 'President',
            'seat_count' => 1,
            'sort_order' => 1,
            'authority_reference' => 'SYN-E5-TIED-REF',
            'is_active' => true,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $candAlpha = App\\Models\\ElectionCandidate::query()->create([
            'election_id' => $tiedElection->id,
            'election_position_id' => $tiedPos->id,
            'display_name' => 'Dr. Nominee Alpha',
            'candidate_code' => 'SYN-ALPHA-01',
            'status' => App\\Enums\\ElectionCandidateStatus::Active,
            'sort_order' => 1,
            'approval_source' => 'Synthetic COMELEC',
            'approval_reference' => 'SYN-E5-TIED-REF',
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $candBeta = App\\Models\\ElectionCandidate::query()->create([
            'election_id' => $tiedElection->id,
            'election_position_id' => $tiedPos->id,
            'display_name' => 'Dr. Nominee Beta',
            'candidate_code' => 'SYN-BETA-02',
            'status' => App\\Enums\\ElectionCandidateStatus::Active,
            'sort_order' => 2,
            'approval_source' => 'Synthetic COMELEC',
            'approval_reference' => 'SYN-E5-TIED-REF',
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $makeRoll($tiedElection, [$santos, $reyes], 'Synthetic Closed Roll v1', 'SYN-E5-TIED-ROLL-1');

        app(App\\Actions\\Elections\\ConfirmPrivateBallot::class)->execute(
            actor: $santosUser,
            election: $tiedElection,
            candidateIds: [$candAlpha->id],
            idempotencyKey: 'syn-e5-e2e-tied-santos',
        );

        app(App\\Actions\\Elections\\ConfirmPrivateBallot::class)->execute(
            actor: $reyesUser,
            election: $tiedElection,
            candidateIds: [$candBeta->id],
            idempotencyKey: 'syn-e5-e2e-tied-reyes',
        );

        $tiedElection->update([
            'voting_opens_at' => $now->subHours(4),
            'voting_closes_at' => $now->subMinute(),
        ]);

        echo json_encode([
            'openElectionId' => (string) $openElection->id,
            'tiedClosedElectionId' => (string) $tiedElection->id,
        ]);
    `;

    const raw = execFileSync('php', ['-r', php], {
        env: testDbEnv,
        encoding: 'utf-8',
    });

    return JSON.parse(raw.trim()) as SeededCertificationScenario;
}

function freezeCorrectedRollV2(electionId: string): void {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();

        $rollOfficer = App\\Models\\User::query()->where('email', 'staff.elections.roll@synthetic.acms.test')->firstOrFail();
        $election = App\\Models\\Election::query()->findOrFail(${Number(electionId)});
        $regularClassification = App\\Models\\MembershipClassification::activeDefault();
        $thirdMember = App\\Models\\Member::query()->create([
            'first_name' => 'Clara',
            'middle_name' => 'Vega',
            'last_name' => 'Mendoza',
            'pma_number' => 'PMA-SYN-1009',
            'prc_number' => '0091009',
            'contact_email' => 'clara.mendoza.e5@synthetic.acms.test',
            'membership_classification_id' => $regularClassification->id,
            'membership_classification' => $regularClassification->name,
            'standing' => App\\Enums\\MemberStanding::Active,
        ]);

        $v2Draft = app(App\\Actions\\Elections\\CreateElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            listSource: 'Synthetic Corrected Roll v2',
            authorityReference: 'SYN-E5-TIED-ROLL-2',
            changeSummary: 'Admitted third voter for post-certification supersession.',
        );
        app(App\\Actions\\Elections\\AddElectionVoterRollEntry::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v2Draft,
            entryStatus: App\\Enums\\ElectionVoterRollEntryStatus::Admitted,
            admissionBasis: App\\Enums\\ElectionVoterRollAdmissionBasis::NewlyAdmitted,
            memberId: $thirdMember->id,
            legacyIdentityCandidateId: null,
            sourceReference: 'SYN-E5-E2E-ROW-3',
            authorityReference: 'SYN-E5-TIED-ROLL-2',
            contactChannelStatus: App\\Enums\\ElectionVoterContactChannelStatus::MemberVerified,
            changeReason: 'Approved roster amendment.',
        );
        app(App\\Actions\\Elections\\FreezeElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v2Draft,
        );
    `;

    execFileSync('php', ['-r', php], {
        env: testDbEnv,
        stdio: 'pipe',
    });
}

async function signIn(
    page: import('@playwright/test').Page,
    email: string,
): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Sign-in email').fill(email);
    await page.getByLabel('Password').fill('AcmsSynthetic!2026');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/staff\/elections$/);
}

test.describe('Staff election result certification and preservation (E5)', () => {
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

    test('blocks unauthorized actors, suppresses premature tallies, holds unresolved ties for adjudication, certifies v1, supersedes to v2, and preserves identical v1 handoff without voter disclosure', async ({
        page,
    }) => {
        const { openElectionId, tiedClosedElectionId } =
            seedSyntheticCertificationScenario();

        await page.setViewportSize({ width: 1280, height: 800 });

        await signIn(page, 'staff.elections.counts@synthetic.acms.test');
        const deniedCertForCounts = await page.goto(
            `/staff/elections/${tiedClosedElectionId}/certification`,
        );
        expect(deniedCertForCounts?.status()).toBe(403);
        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await signIn(page, 'staff.elections.certifier@synthetic.acms.test');

        await page.goto(`/staff/elections/${openElectionId}/certification`);
        await expect(
            page.getByRole('heading', {
                name: 'Premature Certification Blocked & Tallies Suppressed',
            }),
        ).toBeVisible();
        const openBodyText = await page.locator('main').innerText();
        expect(openBodyText).not.toContain('Dr. Sealed Preclose Nominee');
        expect(openBodyText).not.toContain('Elena Cruz Santos');
        await expect(
            page.getByRole('button', {
                name: 'Certify Official Results (v1)',
            }),
        ).toBeDisabled();

        await page.goto(`/staff/elections/${tiedClosedElectionId}`);
        await page
            .getByRole('link', { name: 'Result Certification', exact: true })
            .click();
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/elections/${tiedClosedElectionId}/certification$`,
            ),
        );

        await expect(
            page.getByText('Unresolved Seat-Boundary Tie — President'),
        ).toBeVisible();
        await expect(
            page.getByRole('button', {
                name: 'Certify Official Results (v1)',
            }),
        ).toBeDisabled();

        await page.getByRole('button', { name: 'Open tie hold…' }).click();
        await page
            .getByLabel('Basis for certification hold')
            .fill(
                '1-1 seat-boundary tie for President awaiting COMELEC ruling.',
            );
        await page.getByRole('button', { name: 'Record hold' }).click();
        await expect(
            page.getByText('President seat-boundary tie docket'),
        ).toBeVisible();

        await page
            .getByRole('button', { name: 'Record adjudication…' })
            .click();
        await page
            .getByLabel('Adjudication authority reference')
            .fill('SYN-COMELEC-ADJ-E2E-01');
        await page
            .getByLabel('External adjudication disposition')
            .fill(
                'External COMELEC tie-break decision recorded under GATE-01.',
            );
        await page.getByRole('button', { name: 'Resolve hold' }).click();
        await expect(page.getByText('SYN-COMELEC-ADJ-E2E-01')).toBeVisible();

        await expect(
            page.getByRole('button', {
                name: 'Certify Official Results (v1)',
            }),
        ).toBeEnabled();
        await page
            .getByLabel('Certification authority reference')
            .fill('SYN-COMELEC-CERT-E2E-V1');
        await page
            .getByLabel('Official certification notes (optional)')
            .fill(
                'Initial official certification v1 after COMELEC tie ruling.',
            );
        await page
            .getByRole('button', { name: 'Certify Official Results (v1)' })
            .click();

        await expect(page.getByText('SYN-COMELEC-CERT-E2E-V1')).toBeVisible();
        await expect(page.getByText('Current Official').first()).toBeVisible();

        await page.getByRole('link', { name: 'Open Handoff v1' }).click();
        await expect(page).toHaveURL(/\/certification\/\d+\/handoff$/);
        await expect(
            page.getByText('EL-CERT-V1', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('SHA-256 Integrity Verified'),
        ).toBeVisible();

        const v1HandoffUrl = page.url();
        const v1DigestBefore = (
            await page.locator('p.font-mono.break-all').first().innerText()
        ).trim();
        expect(v1DigestBefore).toMatch(/^[0-9a-f]{64}$/);

        const v1TextBefore = await page.locator('main').innerText();
        expect(v1TextBefore).toContain('100.00%');
        expect(v1TextBefore).toContain('Dr. Nominee Alpha');
        expect(v1TextBefore).toContain('Dr. Nominee Beta');
        expect(v1TextBefore).toContain('GATE-01');
        expect(v1TextBefore).not.toContain('Elena Cruz Santos');
        expect(v1TextBefore).not.toContain('Marco Dizon Reyes');
        expect(v1TextBefore).not.toContain('PMA-SYN-1001');

        freezeCorrectedRollV2(tiedClosedElectionId);

        await page.goto(
            `/staff/elections/${tiedClosedElectionId}/certification`,
        );
        await page.getByRole('button', { name: 'Supersede v1…' }).click();
        await page
            .getByLabel('New certification authority reference')
            .fill('SYN-COMELEC-CERT-E2E-V2');
        await page
            .getByLabel('Supersession authority / order reference')
            .fill('SYN-COMELEC-ORDER-E2E-V2');
        await page
            .getByLabel('Reason for supersession')
            .fill(
                'Updated turnout denominator based on amended frozen roll v2.',
            );
        await page
            .getByRole('button', { name: 'Confirm superseding result v2' })
            .click();

        await expect(page.getByText('SYN-COMELEC-CERT-E2E-V2')).toBeVisible();
        await expect(page.getByText('Superseded by v2')).toBeVisible();

        await page.getByRole('link', { name: 'Open Handoff v2' }).click();
        await expect(
            page.getByText('EL-CERT-V2', { exact: true }),
        ).toBeVisible();
        await expect(page.getByText('66.67%').first()).toBeVisible();
        await expect(
            page.getByText('SYN-COMELEC-ORDER-E2E-V2').first(),
        ).toBeVisible();

        await page.emulateMedia({ media: 'print' });
        await expect(
            page.locator('aside[data-acms-shell-chrome="sidebar"]'),
        ).toBeHidden();
        const printText = await page.locator('main').innerText();
        expect(printText).toContain('SYN-COMELEC-CERT-E2E-V2');
        expect(printText).toContain('66.67%');
        expect(printText).not.toContain('Elena Cruz Santos');
        expect(printText).not.toContain('Clara Vega Mendoza');
        expect(printText).not.toContain('PMA-SYN-1009');
        await page.emulateMedia({ media: 'screen' });

        await page.setViewportSize({ width: 375, height: 812 });
        const mobileOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(mobileOverflow).toBe(false);
        await page.setViewportSize({ width: 1280, height: 800 });

        await page.goto(v1HandoffUrl);
        await expect(
            page.getByText('EL-CERT-V1', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('Superseded Official Record — Preserved Verbatim'),
        ).toBeVisible();
        await expect(
            page.getByText('SHA-256 Integrity Verified'),
        ).toBeVisible();

        const v1DigestAfter = (
            await page.locator('p.font-mono.break-all').first().innerText()
        ).trim();
        expect(v1DigestAfter).toBe(v1DigestBefore);

        const v1TextAfter = await page.locator('main').innerText();
        expect(v1TextAfter).toContain('100.00%');
        expect(v1TextAfter).not.toContain('Clara Vega Mendoza');
        expect(v1TextAfter).not.toContain('Elena Cruz Santos');
    });
});
