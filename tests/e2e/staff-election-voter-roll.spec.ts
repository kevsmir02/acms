import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Staff versioned Eligible voter roll workflow (E2)', () => {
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

    test('freezes version 1 with exempt and held unresolved entries, rejects duplicates, creates and freezes version 2 with removal while preserving v1, and enforces role separation', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 1280, height: 800 });

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.elections@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/elections$/);

        await page
            .getByRole('link', { name: 'Set up election' })
            .first()
            .click();
        await expect(page).toHaveURL(/\/staff\/elections\/create$/);

        await page.getByLabel('Election code').fill('SYN-2027-ROLL-E2E');
        await page
            .getByLabel('Scope label (optional)')
            .fill('Synthetic Local Scope');
        await page
            .getByLabel('Election title')
            .fill('Synthetic Voter Roll Election 2027');
        await page
            .getByLabel('Authorizing source')
            .fill('Synthetic Local COMELEC Notice 2027-10');
        await page
            .getByLabel('Authority reference')
            .fill('SYN-LCOM-RES-2027-10');
        await page
            .getByLabel('Voting opens (Asia/Manila)')
            .fill('2027-03-14T08:00');
        await page
            .getByLabel('Voting closes (Asia/Manila)')
            .fill('2027-03-14T17:00');
        await page
            .getByRole('button', { name: 'Create draft election' })
            .click();

        await expect(page).toHaveURL(/\/staff\/elections\/\d+$/);
        const electionUrl = page.url();
        const voterRollUrl = `${electionUrl}/voter-roll`;

        await page
            .getByRole('link', { name: 'View Eligible Voter Roll' })
            .click();
        await expect(page).toHaveURL(voterRollUrl);
        await expect(
            page.getByText('GATE-01 Roll Authority & Non-Inference Boundary'),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Create draft roll v1' }),
        ).toHaveCount(0);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.elections.roll@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/elections$/);

        await expect(
            page.getByRole('link', { name: 'Set up election' }),
        ).toHaveCount(0);

        const deniedSetupCreate = await page.goto('/staff/elections/create');
        expect(deniedSetupCreate?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();

        await page.goto(voterRollUrl);
        await expect(
            page.getByRole('heading', {
                name: 'Eligible Voter Roll — Synthetic Voter Roll Election 2027',
                level: 1,
            }),
        ).toBeVisible();

        await page
            .getByLabel('Authoritative list source')
            .fill('Synthetic Local COMELEC Certified Roll v1');
        await page
            .getByLabel('Roll authority reference')
            .fill('SYN-LCOM-ROLL-2027-V1');
        await page
            .getByLabel('Effective changes summary (optional)')
            .fill('Initial certified roll version 1.');
        await page
            .getByRole('button', { name: 'Create draft roll v1' })
            .click();

        await expect(page).toHaveURL(/\/voter-roll\?version=1$/);
        await expect(page.getByText('Draft (Unfrozen)')).toBeVisible();

        await page.locator('#admit_member_id').click();
        await page.getByRole('option', { name: /Elena Cruz Santos/i }).click();
        await page.locator('#admit_source_reference').fill('SYN-V1-ROW-001');
        await page
            .getByRole('button', { name: 'Admit voter to draft' })
            .click();
        await expect(
            page.getByText('Approved voter admitted to draft roll version.'),
        ).toBeVisible();

        await page.locator('#admit_member_id').click();
        await page.getByRole('option', { name: /Elena Cruz Santos/i }).click();
        await page
            .locator('#admit_source_reference')
            .fill('SYN-V1-ROW-001-DUP');
        await page
            .getByRole('button', { name: 'Admit voter to draft' })
            .click();
        await expect(
            page.getByText(
                'This member is already admitted on this roll version. Each admitted voter may be bound at most once per Election roll version.',
            ),
        ).toBeVisible();

        await page.locator('#admit_member_id').click();
        await page.getByRole('option', { name: /Marco Dizon Reyes/i }).click();
        await page
            .getByLabel('Admission basis')
            .selectOption('approved_exempt');
        await page.locator('#admit_source_reference').fill('SYN-V1-ROW-002');
        await page
            .getByRole('button', { name: 'Admit voter to draft' })
            .click();
        await expect(
            page.getByText(
                'Provide explicit exception evidence for an approved exempt voter.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Exception authority reference')
            .fill('SYN-LCOM-EXEMPT-2027-01');
        await page
            .getByLabel('Exception evidence')
            .fill('Synthetic COMELEC resolution approved dues exemption.');
        await page
            .getByRole('button', { name: 'Admit voter to draft' })
            .click();
        await expect(
            page.getByText('Approved Exempt Voter').first(),
        ).toBeVisible();

        await page
            .getByLabel('Hold classification')
            .selectOption('disputed_eligibility');
        await page
            .getByLabel('Contact channel flag')
            .selectOption('secretary_managed');
        await page
            .getByLabel('Unresolved legacy identity candidate (optional)')
            .selectOption({ index: 1 });
        await page
            .getByLabel('Unresolved name / label')
            .fill('Disputed Legacy Row 03');
        await page.locator('#hold_source_reference').fill('SYN-V1-HOLD-003');
        await page
            .getByLabel('Hold / dispute rationale')
            .fill(
                'Disputed record with secretary-managed email held without voting access pending GATE-01.',
            );
        await page
            .getByRole('button', {
                name: 'Preserve as held (no voting access)',
            })
            .click();
        await expect(
            page.getByText(
                'Unresolved entry preserved as held without granting voting access.',
            ),
        ).toBeVisible();
        await expect(
            page.getByText('Held / Unresolved Entries (1)'),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Freeze roll v1…' }).click();
        const freezeV1Dialog = page.getByRole('dialog');
        await expect(freezeV1Dialog).toBeVisible();
        await freezeV1Dialog
            .getByRole('button', { name: 'Confirm freeze v1' })
            .click();
        await expect(freezeV1Dialog).toBeHidden();
        await expect(
            page.getByText('Current Authoritative Roll', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('Live voting disabled (GATE-01)').first(),
        ).toBeVisible();

        await page
            .getByLabel('Authoritative list source')
            .fill('Synthetic Local COMELEC Supplemental Roll v2');
        await page
            .getByLabel('Roll authority reference')
            .fill('SYN-LCOM-ROLL-2027-V2');
        await page
            .getByLabel('Effective changes summary')
            .fill('Remove Elena Santos per supplemental order.');
        await page
            .getByRole('button', { name: 'Create draft roll v2' })
            .click();
        await expect(page).toHaveURL(/\/voter-roll\?version=2$/);
        await expect(page.getByText('Admitted Voters (2)')).toBeVisible();

        const elenaRow = page.getByRole('row', { name: /Elena Cruz Santos/i });
        await elenaRow.getByRole('button', { name: 'Remove…' }).click();
        const removeDialog = page.getByRole('dialog');
        await expect(removeDialog).toBeVisible();
        await removeDialog
            .getByLabel('Removal authority reference')
            .fill('SYN-LCOM-REMOVE-2027-02');
        await removeDialog
            .getByLabel('Authorized removal rationale')
            .fill('Removed per supplemental COMELEC correction order.');
        await removeDialog
            .getByRole('button', { name: 'Record removal' })
            .click();
        await expect(removeDialog).toBeHidden();
        await expect(page.getByText('Admitted Voters (1)')).toBeVisible();
        await expect(page.getByText('Removed Voters (1)')).toBeVisible();

        await page.getByRole('button', { name: 'Freeze roll v2…' }).click();
        const freezeV2Dialog = page.getByRole('dialog');
        await expect(freezeV2Dialog).toBeVisible();
        await freezeV2Dialog
            .getByRole('button', { name: 'Confirm freeze v2' })
            .click();
        await expect(freezeV2Dialog).toBeHidden();
        await expect(page.getByText('Current Frozen Roll: v2')).toBeVisible();

        await page
            .getByRole('navigation', { name: 'Voter roll versions' })
            .getByRole('link', { name: /v1/i })
            .click();
        await expect(page).toHaveURL(/\/voter-roll\?version=1$/);
        await expect(
            page.getByText('Historical Frozen Snapshot'),
        ).toBeVisible();
        await expect(page.getByText('Admitted Voters (2)')).toBeVisible();
        await expect(page.getByText('Removed Voters (0)')).toBeVisible();

        await page.setViewportSize({ width: 375, height: 812 });
        const mobileOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(mobileOverflow).toBe(false);

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/reports/);

        const deniedRoll = await page.goto(voterRollUrl);
        expect(deniedRoll?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();
    });
});
