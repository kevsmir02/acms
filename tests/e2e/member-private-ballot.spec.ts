import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

function seedSyntheticBallotRehearsalScenario(): {
    rehearsalElectionId: string;
    liveElectionId: string;
} {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();

        $staff = App\\Models\\User::query()->where('email', 'staff.elections@synthetic.acms.test')->firstOrFail();
        $santos = App\\Models\\User::query()->where('email', 'member.santos@synthetic.acms.test')->firstOrFail()->member;
        $reyes = App\\Models\\User::query()->where('email', 'member.reyes@synthetic.acms.test')->firstOrFail()->member;

        $now = Carbon\\CarbonImmutable::now('UTC');

        $rehearsal = App\\Models\\Election::query()->create([
            'election_code' => 'SYN-2027-REHEARSAL-E2E',
            'title' => 'Synthetic Rehearsal Ballot 2027',
            'scope_label' => 'Isolated Rehearsal',
            'authority_source' => 'Synthetic COMELEC Rehearsal Notice',
            'authority_reference' => 'SYN-REH-2027-01',
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHours(2),
            'preparation_status' => App\\Enums\\ElectionPreparationStatus::Prepared,
            'voting_status' => App\\Enums\\ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 1,
            'ballot_max_selections' => 15,
            'prepared_at' => $now->subMinutes(30),
            'prepared_by_user_id' => $staff->id,
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        $presPos = App\\Models\\ElectionPosition::query()->create([
            'election_id' => $rehearsal->id,
            'title' => 'Synthetic President',
            'seat_count' => 1,
            'sort_order' => 0,
            'authority_reference' => 'SYN-POS-1',
            'is_active' => true,
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        $boardPos = App\\Models\\ElectionPosition::query()->create([
            'election_id' => $rehearsal->id,
            'title' => 'Synthetic Board Member',
            'seat_count' => 2,
            'sort_order' => 1,
            'authority_reference' => 'SYN-POS-2',
            'is_active' => true,
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        foreach (['Dr. Alpha Sentinel', 'Dr. Beta Nominee'] as $idx => $name) {
            App\\Models\\ElectionCandidate::query()->create([
                'election_id' => $rehearsal->id,
                'election_position_id' => $presPos->id,
                'display_name' => $name,
                'candidate_code' => 'PRES-'.($idx + 1),
                'status' => App\\Enums\\ElectionCandidateStatus::Active,
                'sort_order' => $idx,
                'approval_source' => 'Synthetic COMELEC',
                'approval_reference' => 'SYN-CAND-P'.($idx + 1),
                'created_by_user_id' => $staff->id,
                'updated_by_user_id' => $staff->id,
            ]);
        }

        foreach (['Dr. Gamma Board', 'Dr. Delta Board', 'Dr. Epsilon Board'] as $idx => $name) {
            App\\Models\\ElectionCandidate::query()->create([
                'election_id' => $rehearsal->id,
                'election_position_id' => $boardPos->id,
                'display_name' => $name,
                'candidate_code' => 'BRD-'.($idx + 1),
                'status' => App\\Enums\\ElectionCandidateStatus::Active,
                'sort_order' => $idx,
                'approval_source' => 'Synthetic COMELEC',
                'approval_reference' => 'SYN-CAND-B'.($idx + 1),
                'created_by_user_id' => $staff->id,
                'updated_by_user_id' => $staff->id,
            ]);
        }

        $rollVersion = App\\Models\\ElectionVoterRollVersion::query()->create([
            'election_id' => $rehearsal->id,
            'version_number' => 1,
            'status' => App\\Enums\\ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'list_source' => 'Synthetic Rehearsal Roll',
            'authority_reference' => 'SYN-ROLL-2027-01',
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        App\\Models\\ElectionVoterRollEntry::query()->create([
            'election_id' => $rehearsal->id,
            'election_voter_roll_version_id' => $rollVersion->id,
            'member_id' => $santos->id,
            'entry_status' => App\\Enums\\ElectionVoterRollEntryStatus::Admitted,
            'admission_basis' => App\\Enums\\ElectionVoterRollAdmissionBasis::ApprovedRollList,
            'grants_roll_eligibility' => true,
            'source_reference' => 'SYN-ROW-1',
            'authority_reference' => 'SYN-ROLL-2027-01',
            'recorded_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        App\\Models\\ElectionVoterRollEntry::query()->create([
            'election_id' => $rehearsal->id,
            'election_voter_roll_version_id' => $rollVersion->id,
            'member_id' => $reyes->id,
            'entry_status' => App\\Enums\\ElectionVoterRollEntryStatus::HeldUnresolved,
            'admission_basis' => App\\Enums\\ElectionVoterRollAdmissionBasis::DisputedEligibility,
            'grants_roll_eligibility' => false,
            'source_reference' => 'SYN-ROW-2',
            'authority_reference' => 'SYN-ROLL-2027-01',
            'change_reason' => 'Held for synthetic E2E eligibility denial test.',
            'recorded_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        $rollVersion->forceFill([
            'status' => App\\Enums\\ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'frozen_at' => $now->subMinutes(15),
            'frozen_by_user_id' => $staff->id,
            'effective_changes_snapshot' => [
                'parent_version_number' => null,
                'admitted_count' => 1,
                'carried_forward_count' => 0,
                'newly_admitted_count' => 1,
                'exempt_count' => 0,
                'removed_count' => 0,
                'held_unresolved_count' => 1,
            ],
        ])->save();

        $live = App\\Models\\Election::query()->create([
            'election_code' => 'SYN-2027-LIVE-HELD',
            'title' => 'Synthetic Non-Rehearsal Election 2027',
            'scope_label' => 'GATE-01 Held',
            'authority_source' => 'Synthetic COMELEC Notice',
            'authority_reference' => 'SYN-LIVE-2027-01',
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHours(2),
            'preparation_status' => App\\Enums\\ElectionPreparationStatus::Prepared,
            'voting_status' => App\\Enums\\ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => false,
            'prepared_at' => $now->subMinutes(30),
            'prepared_by_user_id' => $staff->id,
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        echo json_encode([
            'rehearsalElectionId' => (string) $rehearsal->id,
            'liveElectionId' => (string) $live->id,
        ], JSON_THROW_ON_ERROR);
    `;

    const output = execFileSync('php', ['-r', php], {
        env: testDbEnv,
        encoding: 'utf8',
    });

    return JSON.parse(output.trim()) as {
        rehearsalElectionId: string;
        liveElectionId: string;
    };
}

test.describe('Member private ballot review and one-time confirmation (E3)', () => {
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

    test('eligible voter reviews and confirms one private ballot while ineligible voter and staff see no ballot selections', async ({
        page,
    }) => {
        const { rehearsalElectionId, liveElectionId } =
            seedSyntheticBallotRehearsalScenario();

        await page.setViewportSize({ width: 1280, height: 800 });

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.getByRole('link', { name: 'Elections' }).click();
        await expect(page).toHaveURL(/\/elections$/);
        await expect(
            page.getByText('Live voting disabled (GATE-01)'),
        ).toBeVisible();
        await expect(
            page.getByText('Synthetic Rehearsal Ballot 2027'),
        ).toBeVisible();
        await expect(
            page.getByText('Synthetic Non-Rehearsal Election 2027'),
        ).toBeVisible();

        await page.goto(`/elections/${liveElectionId}/ballot`);
        await expect(
            page.getByText('Ballot Confirmation Unavailable'),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Review ballot choices' }),
        ).toHaveCount(0);

        await page.goto(`/elections/${rehearsalElectionId}/ballot`);
        await expect(
            page.getByText('Isolated Synthetic Ballot Rehearsal'),
        ).toBeVisible();

        await page
            .getByRole('button', { name: 'Review ballot choices' })
            .click();
        await expect(
            page.getByText('Select at least 1 candidate before reviewing'),
        ).toBeVisible();

        await page.getByLabel(/Dr\. Alpha Sentinel/).check();
        await expect(page.getByLabel(/Dr\. Beta Nominee/)).toBeDisabled();

        await page.getByLabel(/Dr\. Gamma Board/).check();
        await page.getByLabel(/Dr\. Delta Board/).check();
        await expect(page.getByLabel(/Dr\. Epsilon Board/)).toBeDisabled();

        await expect(page.getByText('3 / 15 selected')).toBeVisible();

        await page
            .getByRole('button', { name: 'Review ballot choices' })
            .click();
        await expect(
            page.getByText('Review Your Ballot Before Final Confirmation'),
        ).toBeVisible();
        await expect(page.getByText('Dr. Alpha Sentinel')).toBeVisible();
        await expect(page.getByText('Dr. Gamma Board')).toBeVisible();
        await expect(page.getByText('Dr. Delta Board')).toBeVisible();

        await page
            .getByRole('button', { name: 'Back to edit choices' })
            .click();
        await expect(page.getByLabel(/Dr\. Alpha Sentinel/)).toBeChecked();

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

        await expect(page).toHaveURL(
            new RegExp(`/elections/${rehearsalElectionId}/ballot$`),
        );
        await expect(page.getByText('Private Ballot Confirmed')).toBeVisible();
        await expect(page.getByText(/SYN-RCPT-/)).toBeVisible();
        await expect(page.getByText('Your Accepted Selections')).toBeVisible();
        await expect(page.getByText('Ballot Privacy Preserved')).toBeVisible();

        const receiptBodyText = await page.locator('main').innerText();
        expect(receiptBodyText).toContain('Dr. Alpha Sentinel');
        expect(receiptBodyText).toContain('Dr. Gamma Board');
        expect(receiptBodyText).toContain('Dr. Delta Board');

        const receiptMatch = receiptBodyText.match(/SYN-RCPT-[A-F0-9-]+/);
        expect(receiptMatch).not.toBeNull();
        const receiptReference = receiptMatch![0];

        await page.reload();
        await expect(page.getByText('Private Ballot Confirmed')).toBeVisible();
        await expect(page.getByText(receiptReference)).toBeVisible();
        await expect(page.getByText('Your Accepted Selections')).toBeVisible();
        await expect(page.getByText('Dr. Alpha Sentinel')).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.goto(`/elections/${rehearsalElectionId}/ballot`);
        await expect(page.getByText('Private Ballot Confirmed')).toBeVisible();
        await expect(page.getByText(receiptReference)).toBeVisible();
        const newSessionBodyText = await page.locator('main').innerText();
        expect(newSessionBodyText).not.toContain('Dr. Alpha Sentinel');
        expect(newSessionBodyText).not.toContain('Dr. Gamma Board');
        expect(newSessionBodyText).not.toContain('Dr. Delta Board');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.setViewportSize({ width: 390, height: 844 });
        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.goto(`/elections/${rehearsalElectionId}/ballot`);
        await expect(
            page.getByText('Ballot Confirmation Unavailable'),
        ).toBeVisible();
        await expect(page.locator('main')).not.toContainText(receiptReference);
        await expect(
            page.getByRole('button', { name: 'Confirm private ballot' }),
        ).toHaveCount(0);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.setViewportSize({ width: 1280, height: 800 });
        await page
            .getByLabel('Sign-in email')
            .fill('staff.elections@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/elections$/);

        await page.goto(`/staff/elections/${rehearsalElectionId}`);
        await expect(page.locator('main')).not.toContainText(receiptReference);

        await page.goto(`/staff/elections/${rehearsalElectionId}/voter-roll`);
        await expect(page.locator('main')).not.toContainText(receiptReference);
    });
});
