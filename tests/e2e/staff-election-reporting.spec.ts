import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

interface SeededReportingScenario {
    openElectionId: string;
    interimAuthorizedElectionId: string;
    closedAbstentionElectionId: string;
}

function seedSyntheticElectionReportingScenario(): SeededReportingScenario {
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

        $regularClassification = App\\Models\\MembershipClassification::activeDefault();
        $thirdMember = App\\Models\\Member::query()->create([
            'first_name' => 'Clara',
            'middle_name' => 'Vega',
            'last_name' => 'Mendoza',
            'pma_number' => 'PMA-SYN-1003',
            'prc_number' => '0091003',
            'contact_email' => 'clara.mendoza.contact@synthetic.acms.test',
            'membership_classification_id' => $regularClassification->id,
            'membership_classification' => $regularClassification->name,
            'standing' => App\\Enums\\MemberStanding::Active,
        ]);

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
                changeSummary: 'Synthetic E4 E2E roll setup.',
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
                    sourceReference: 'SYN-E4-ROW-'.$member->id,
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
            'election_code' => 'SYN-E4-OPEN-2027',
            'title' => 'Synthetic Open Window Election 2027',
            'scope_label' => 'Synthetic Open Scope',
            'authority_source' => 'Synthetic COMELEC',
            'authority_reference' => 'SYN-E4-OPEN-REF',
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHours(2),
            'preparation_status' => App\\Enums\\ElectionPreparationStatus::Prepared,
            'voting_status' => App\\Enums\\ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 1,
            'ballot_max_selections' => 5,
            'interim_counts_authorized' => false,
            'interim_counts_authority_reference' => null,
            'prepared_at' => $now->subHours(2),
            'prepared_by_user_id' => $setup->id,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $openPos = App\\Models\\ElectionPosition::query()->create([
            'election_id' => $openElection->id,
            'title' => 'Treasurer',
            'seat_count' => 1,
            'sort_order' => 1,
            'authority_reference' => 'SYN-E4-OPEN-REF',
            'is_active' => true,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $openCand = App\\Models\\ElectionCandidate::query()->create([
            'election_id' => $openElection->id,
            'election_position_id' => $openPos->id,
            'display_name' => 'Dr. Suppressed Tally Nominee',
            'candidate_code' => 'SYN-SUP-01',
            'status' => App\\Enums\\ElectionCandidateStatus::Active,
            'sort_order' => 1,
            'approval_source' => 'Synthetic COMELEC',
            'approval_reference' => 'SYN-E4-OPEN-REF',
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $makeRoll($openElection, [$santos, $reyes], 'Synthetic Open Roll v1', 'SYN-OPEN-ROLL-1');

        app(App\\Actions\\Elections\\ConfirmPrivateBallot::class)->execute(
            actor: $santosUser,
            election: $openElection,
            candidateIds: [$openCand->id],
            idempotencyKey: 'syn-e4-e2e-open-1',
        );

        $interimElection = App\\Models\\Election::query()->create([
            'election_code' => 'SYN-E4-INTERIM-2027',
            'title' => 'Synthetic Authorized Interim Election 2027',
            'scope_label' => 'Synthetic Interim Scope',
            'authority_source' => 'Synthetic COMELEC',
            'authority_reference' => 'SYN-E4-INTERIM-REF',
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHours(2),
            'preparation_status' => App\\Enums\\ElectionPreparationStatus::Prepared,
            'voting_status' => App\\Enums\\ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 1,
            'ballot_max_selections' => 5,
            'interim_counts_authorized' => true,
            'interim_counts_authority_reference' => 'SYN-COMELEC-INTERIM-E2E-01',
            'prepared_at' => $now->subHours(2),
            'prepared_by_user_id' => $setup->id,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $interimPos = App\\Models\\ElectionPosition::query()->create([
            'election_id' => $interimElection->id,
            'title' => 'Secretary',
            'seat_count' => 1,
            'sort_order' => 1,
            'authority_reference' => 'SYN-E4-INTERIM-REF',
            'is_active' => true,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $interimCand = App\\Models\\ElectionCandidate::query()->create([
            'election_id' => $interimElection->id,
            'election_position_id' => $interimPos->id,
            'display_name' => 'Dr. Interim Authorized Nominee',
            'candidate_code' => 'SYN-INT-01',
            'status' => App\\Enums\\ElectionCandidateStatus::Active,
            'sort_order' => 1,
            'approval_source' => 'Synthetic COMELEC',
            'approval_reference' => 'SYN-E4-INTERIM-REF',
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $makeRoll($interimElection, [$santos, $reyes], 'Synthetic Interim Roll v1', 'SYN-INTERIM-ROLL-1');

        app(App\\Actions\\Elections\\ConfirmPrivateBallot::class)->execute(
            actor: $santosUser,
            election: $interimElection,
            candidateIds: [$interimCand->id],
            idempotencyKey: 'syn-e4-e2e-interim-1',
        );

        $closedElection = App\\Models\\Election::query()->create([
            'election_code' => 'SYN-E4-CLOSED-2027',
            'title' => 'Synthetic Closed Abstention Election 2027',
            'scope_label' => 'Synthetic Post-Close Scope',
            'authority_source' => 'Synthetic COMELEC',
            'authority_reference' => 'SYN-E4-CLOSED-REF',
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHours(2),
            'preparation_status' => App\\Enums\\ElectionPreparationStatus::Prepared,
            'voting_status' => App\\Enums\\ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 0,
            'ballot_max_selections' => 5,
            'interim_counts_authorized' => false,
            'interim_counts_authority_reference' => null,
            'prepared_at' => $now->subHours(2),
            'prepared_by_user_id' => $setup->id,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $closedPos = App\\Models\\ElectionPosition::query()->create([
            'election_id' => $closedElection->id,
            'title' => 'President',
            'seat_count' => 1,
            'sort_order' => 1,
            'authority_reference' => 'SYN-E4-CLOSED-REF',
            'is_active' => true,
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $candAlpha = App\\Models\\ElectionCandidate::query()->create([
            'election_id' => $closedElection->id,
            'election_position_id' => $closedPos->id,
            'display_name' => 'Dr. Nominee Alpha',
            'candidate_code' => 'SYN-ALPHA-01',
            'status' => App\\Enums\\ElectionCandidateStatus::Active,
            'sort_order' => 1,
            'approval_source' => 'Synthetic COMELEC',
            'approval_reference' => 'SYN-E4-CLOSED-REF',
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        App\\Models\\ElectionCandidate::query()->create([
            'election_id' => $closedElection->id,
            'election_position_id' => $closedPos->id,
            'display_name' => 'Dr. Nominee Beta',
            'candidate_code' => 'SYN-BETA-02',
            'status' => App\\Enums\\ElectionCandidateStatus::Active,
            'sort_order' => 2,
            'approval_source' => 'Synthetic COMELEC',
            'approval_reference' => 'SYN-E4-CLOSED-REF',
            'created_by_user_id' => $setup->id,
            'updated_by_user_id' => $setup->id,
        ]);

        $makeRoll($closedElection, [$santos, $reyes], 'Synthetic Closed Roll v1', 'SYN-CLOSED-ROLL-1');

        app(App\\Actions\\Elections\\ConfirmPrivateBallot::class)->execute(
            actor: $santosUser,
            election: $closedElection,
            candidateIds: [$candAlpha->id],
            idempotencyKey: 'syn-e4-e2e-closed-santos',
        );

        app(App\\Actions\\Elections\\ConfirmPrivateBallot::class)->execute(
            actor: $santosUser,
            election: $closedElection,
            candidateIds: [$candAlpha->id],
            idempotencyKey: 'syn-e4-e2e-closed-santos',
        );

        app(App\\Actions\\Elections\\ConfirmPrivateBallot::class)->execute(
            actor: $reyesUser,
            election: $closedElection,
            candidateIds: [],
            idempotencyKey: 'syn-e4-e2e-closed-reyes-abstain',
        );

        $v2Draft = app(App\\Actions\\Elections\\CreateElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $closedElection,
            listSource: 'Synthetic Corrected Closed Roll v2',
            authorityReference: 'SYN-CLOSED-ROLL-2',
            changeSummary: 'Admitted third voter Clara Mendoza on corrected roll v2.',
        );
        app(App\\Actions\\Elections\\AddElectionVoterRollEntry::class)->execute(
            actor: $rollOfficer,
            election: $closedElection,
            version: $v2Draft,
            entryStatus: App\\Enums\\ElectionVoterRollEntryStatus::Admitted,
            admissionBasis: App\\Enums\\ElectionVoterRollAdmissionBasis::NewlyAdmitted,
            memberId: $thirdMember->id,
            legacyIdentityCandidateId: null,
            sourceReference: 'SYN-E4-ROW-3',
            authorityReference: 'SYN-CLOSED-ROLL-2',
            contactChannelStatus: App\\Enums\\ElectionVoterContactChannelStatus::MemberVerified,
            changeReason: 'Approved late roster addition.',
        );
        app(App\\Actions\\Elections\\FreezeElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $closedElection,
            version: $v2Draft,
        );

        $closedElection->update([
            'voting_opens_at' => $now->subHours(4),
            'voting_closes_at' => $now->subMinute(),
        ]);

        echo json_encode([
            'openElectionId' => (string) $openElection->id,
            'interimAuthorizedElectionId' => (string) $interimElection->id,
            'closedAbstentionElectionId' => (string) $closedElection->id,
        ]);
    `;

    const raw = execFileSync('php', ['-r', php], {
        env: testDbEnv,
        encoding: 'utf-8',
    });

    return JSON.parse(raw.trim()) as SeededReportingScenario;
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

test.describe('Staff election participation and aggregate counts reporting (E4)', () => {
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

    test('enforces ADR 0002 privilege separation, interim suppression, roster correction denominator, abstention accounting, and print filing without voter-choice links', async ({
        page,
    }) => {
        const {
            openElectionId,
            interimAuthorizedElectionId,
            closedAbstentionElectionId,
        } = seedSyntheticElectionReportingScenario();

        await page.setViewportSize({ width: 1280, height: 800 });

        await signIn(page, 'staff.elections.participation@synthetic.acms.test');

        await page
            .getByRole('link', {
                name: 'Synthetic Closed Abstention Election 2027',
            })
            .click();
        await expect(page).toHaveURL(
            new RegExp(`/staff/elections/${closedAbstentionElectionId}$`),
        );

        await expect(
            page.getByRole('link', {
                name: 'Participation Report',
                exact: true,
            }),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'Aggregate Counts' }),
        ).toHaveCount(0);
        await expect(
            page.getByRole('link', { name: /Eligible Voter Roll/i }),
        ).toHaveCount(0);

        await page
            .getByRole('link', { name: 'Participation Report', exact: true })
            .click();
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/elections/${closedAbstentionElectionId}/participation$`,
            ),
        );

        await expect(page.getByText('EL-PART', { exact: true })).toBeVisible();
        await expect(
            page.getByText('Frozen Roll v2', { exact: true }).first(),
        ).toBeVisible();
        await expect(
            page.getByText('Synthetic Corrected Closed Roll v2').first(),
        ).toBeVisible();
        await expect(page.getByText('66.67%').first()).toBeVisible();
        await expect(page.getByText('Elena Cruz Santos')).toBeVisible();
        await expect(page.getByText('Marco Dizon Reyes')).toBeVisible();

        const participationBodyText = await page.locator('main').innerText();
        expect(participationBodyText).not.toContain('Dr. Nominee Alpha');
        expect(participationBodyText).not.toContain('Dr. Nominee Beta');

        const deniedCountsForParticipation = await page.goto(
            `/staff/elections/${closedAbstentionElectionId}/counts`,
        );
        expect(deniedCountsForParticipation?.status()).toBe(403);
        const deniedFilingForParticipation = await page.goto(
            `/staff/elections/${closedAbstentionElectionId}/counts/filing`,
        );
        expect(deniedFilingForParticipation?.status()).toBe(403);
        const deniedRollForParticipation = await page.goto(
            `/staff/elections/${closedAbstentionElectionId}/voter-roll`,
        );
        expect(deniedRollForParticipation?.status()).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await signIn(page, 'staff.elections.counts@synthetic.acms.test');

        await page.goto(`/staff/elections/${openElectionId}/counts`);
        await expect(
            page.getByRole('heading', {
                name: 'Interim Aggregate Counts Suppressed',
            }),
        ).toBeVisible();
        const suppressedBodyText = await page.locator('main').innerText();
        expect(suppressedBodyText).not.toContain(
            'Dr. Suppressed Tally Nominee',
        );
        await expect(
            page.getByRole('link', {
                name: 'Open Authorized Filing / Print View',
            }),
        ).toHaveCount(0);

        const deniedInterimFiling = await page.goto(
            `/staff/elections/${openElectionId}/counts/filing`,
        );
        expect(deniedInterimFiling?.status()).toBe(403);

        await page.goto(
            `/staff/elections/${closedAbstentionElectionId}/counts`,
        );
        await expect(page.getByText('EL-CNT', { exact: true })).toBeVisible();
        await expect(
            page.getByText('Frozen Roll v2', { exact: true }).first(),
        ).toBeVisible();
        await expect(page.getByText('66.67%').first()).toBeVisible();
        await expect(page.getByText('1 abstention').first()).toBeVisible();
        await expect(page.getByText('Dr. Nominee Alpha')).toBeVisible();
        await expect(page.getByText('Dr. Nominee Beta')).toBeVisible();

        const countsBodyText = await page.locator('main').innerText();
        expect(countsBodyText).not.toContain('Elena Cruz Santos');
        expect(countsBodyText).not.toContain('Marco Dizon Reyes');
        expect(countsBodyText).not.toContain('Clara Vega Mendoza');
        expect(countsBodyText).not.toContain('PMA-SYN-1001');
        expect(countsBodyText).not.toContain('PMA-SYN-1002');

        await page
            .getByRole('link', { name: 'Open Authorized Filing / Print View' })
            .click();
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/elections/${closedAbstentionElectionId}/counts/filing$`,
            ),
        );
        await expect(
            page.getByText('EL-CNT-FILE', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('Filing Attestation & Certification Separation'),
        ).toBeVisible();

        await page.emulateMedia({ media: 'print' });
        await expect(
            page.locator('aside[data-acms-shell-chrome="sidebar"]'),
        ).toBeHidden();
        const printBodyText = await page.locator('main').innerText();
        expect(printBodyText).toContain('Dr. Nominee Alpha');
        expect(printBodyText).toContain('1 abstention');
        expect(printBodyText).toContain('Frozen Roll v2');
        expect(printBodyText).not.toContain('Elena Cruz Santos');
        expect(printBodyText).not.toContain('Marco Dizon Reyes');
        expect(printBodyText).not.toContain('PMA-SYN-1001');
        await page.emulateMedia({ media: 'screen' });

        await page.setViewportSize({ width: 375, height: 812 });
        const mobileOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(mobileOverflow).toBe(false);
        await page.setViewportSize({ width: 1280, height: 800 });

        const deniedParticipationForCounts = await page.goto(
            `/staff/elections/${closedAbstentionElectionId}/participation`,
        );
        expect(deniedParticipationForCounts?.status()).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await signIn(page, 'staff.elections.interim@synthetic.acms.test');

        await page.goto(`/staff/elections/${openElectionId}/counts`);
        await expect(
            page.getByRole('heading', {
                name: 'Interim Aggregate Counts Suppressed',
            }),
        ).toBeVisible();

        await page.goto(
            `/staff/elections/${interimAuthorizedElectionId}/counts`,
        );
        await expect(
            page.getByText(
                'Authorized Interim Aggregate Counts — Voting Window Not Closed',
            ),
        ).toBeVisible();
        await expect(
            page.getByText('SYN-COMELEC-INTERIM-E2E-01').first(),
        ).toBeVisible();
        await expect(
            page.getByText('Dr. Interim Authorized Nominee'),
        ).toBeVisible();
        const interimBodyText = await page.locator('main').innerText();
        expect(interimBodyText).not.toContain('Elena Cruz Santos');

        await page
            .getByRole('link', { name: 'Open Authorized Filing / Print View' })
            .click();
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/elections/${interimAuthorizedElectionId}/counts/filing$`,
            ),
        );
        await expect(
            page.getByText('EL-CNT-FILE', { exact: true }),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await signIn(page, 'staff.elections.certifier@synthetic.acms.test');
        await page.goto(`/staff/elections/${closedAbstentionElectionId}`);
        await expect(
            page.getByText(
                'Privilege held · Certification action unavailable pending E5',
            ),
        ).toBeVisible();

        for (const deniedPath of [
            `/staff/elections/${closedAbstentionElectionId}/participation`,
            `/staff/elections/${closedAbstentionElectionId}/counts`,
            `/staff/elections/${closedAbstentionElectionId}/counts/filing`,
            `/staff/elections/${closedAbstentionElectionId}/voter-roll`,
        ]) {
            const response = await page.goto(deniedPath);
            expect(response?.status()).toBe(403);
        }
    });
});
