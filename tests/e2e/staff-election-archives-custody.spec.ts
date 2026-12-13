import { execFileSync } from 'node:child_process';
import { rmSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('H7 restricted election archives custody workflow', () => {
    test.afterEach(() => {
        rmSync(
            resolve(
                process.cwd(),
                'storage/app/private/legacy-election-archives',
            ),
            {
                recursive: true,
                force: true,
            },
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

    test('preserves multi-election archives under restricted custody, verifies same-ID isolation, absent roster, unresolved IDs, repeated choices, GATE-01/06 holds, and 403 denials', async ({
        page,
    }) => {
        execFileSync(
            'php',
            ['artisan', 'acms:stage-legacy-dataset', '--synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        const batchId = execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute=echo App\\Models\\LegacyImportBatch::query()->latest("id")->value("id");',
            ],
            {
                env: testDbEnv,
                encoding: 'utf8',
            },
        ).trim();

        expect(batchId).toMatch(/^\d+$/);

        execFileSync(
            'php',
            [
                'artisan',
                'acms:preserve-legacy-election-archives',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.elections.archive.custodian@synthetic.acms.test',
                '--authorization-ref=SYN-H7-E2E-01',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        execFileSync(
            'php',
            [
                'artisan',
                'acms:preserve-legacy-election-archives',
                `--batch=${batchId}`,
                '--synthetic',
                '--operator=staff.elections.archive.custodian@synthetic.acms.test',
                '--authorization-ref=SYN-H7-E2E-REPLAY',
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        await page.goto('/login');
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
        await expect(
            page.getByText(
                'ACMS 2022 Annual Board Election (Historical Archive)',
            ),
        ).toBeVisible();
        await expect(
            page.getByText(
                'ACMS 2023 Annual Board Election (Historical Archive)',
            ),
        ).toBeVisible();
        await expect(
            page.getByText(
                'ACMS 2024 Annual Board Election (Absent Roster Archive)',
            ),
        ).toBeVisible();

        await page.getByLabel('Roster Disposition').selectOption('absent');
        await page.getByRole('button', { name: 'Apply filters' }).click();

        await expect(page).toHaveURL(/roster_disposition=absent/);
        await expect(
            page.getByText(
                'ACMS 2024 Annual Board Election (Absent Roster Archive)',
            ),
        ).toBeVisible();
        await expect(
            page.getByText(
                'ACMS 2022 Annual Board Election (Historical Archive)',
            ),
        ).toBeHidden();

        await page.getByRole('button', { name: 'Reset filters' }).click();
        await expect(
            page.getByText(
                'ACMS 2022 Annual Board Election (Historical Archive)',
            ),
        ).toBeVisible();

        const row2022 = page.getByRole('row', {
            name: /acms-election-2022/,
        });
        await row2022.getByRole('link', { name: 'Inspect archive' }).click();

        await expect(
            page.getByRole('heading', {
                name: 'ACMS 2022 Annual Board Election (Historical Archive)',
            }),
        ).toBeVisible();
        await expect(
            page.getByText('Dr. Aurora Bautista').first(),
        ).toBeVisible();
        await expect(page.getByText('#999').first()).toBeVisible();
        await expect(page.getByText('Unresolved ID Preserved')).toBeVisible();
        await expect(
            page.getByText('Repeated Legacy Slate Group (1, 1, 2)'),
        ).toBeVisible();
        await expect(
            page.getByRole('button', {
                name: /Disclose Named Ballots/,
            }),
        ).toBeDisabled();
        await expect(
            page.getByRole('button', {
                name: /Promote to Certified Result/,
            }),
        ).toBeDisabled();
        await expect(
            page.getByRole('button', {
                name: /Substitute Present Member Roster/,
            }),
        ).toBeDisabled();

        const bodyText2022 = await page.locator('body').innerText();
        expect(bodyText2022).not.toContain('SECRET-VOTER-');

        const dossierHref = await page
            .getByRole('link', { name: /Download Aggregate Custody Dossier/ })
            .getAttribute('href');
        expect(dossierHref).toBeTruthy();

        const dossierResponse = await page.request.get(dossierHref!);
        expect(dossierResponse.status()).toBe(200);
        const dossierText = await dossierResponse.text();
        expect(dossierText).not.toContain('SECRET-VOTER-');
        expect(dossierText).not.toContain('selected_candidate_ids');
        const dossierJson = JSON.parse(dossierText) as {
            archive: { stableElectionKey: string };
            custodyHolds: {
                gates: string[];
                canDiscloseNamedBallots: boolean;
                canPromoteToCertifiedResult: boolean;
                canSubstituteCurrentRoster: boolean;
            };
        };
        expect(dossierJson.archive.stableElectionKey).toBe(
            'acms-election-2022',
        );
        expect(dossierJson.custodyHolds.gates).toEqual(['GATE-01', 'GATE-06']);
        expect(dossierJson.custodyHolds.canDiscloseNamedBallots).toBe(false);
        expect(dossierJson.custodyHolds.canPromoteToCertifiedResult).toBe(
            false,
        );
        expect(dossierJson.custodyHolds.canSubstituteCurrentRoster).toBe(false);

        await page.getByRole('link', { name: 'Back to Archives' }).click();
        await expect(page).toHaveURL(/\/staff\/elections\/archives$/);

        const row2023 = page.getByRole('row', {
            name: /acms-election-2023/,
        });
        await row2023.getByRole('link', { name: 'Inspect archive' }).click();
        await expect(
            page.getByText('Dr. Clarissa Mendoza').first(),
        ).toBeVisible();
        await expect(page.getByText('Dr. Aurora Bautista')).toHaveCount(0);

        await page.getByRole('link', { name: 'Back to Archives' }).click();
        const row2024 = page.getByRole('row', {
            name: /acms-election-2024/,
        });
        await row2024.getByRole('link', { name: 'Inspect archive' }).click();
        await expect(
            page.getByText('Absent Year Roster Preserved Without Substitution'),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Roster absent in historical source. Present Member roster was not substituted.',
            ),
        ).toBeVisible();
        await expect(
            page.getByText('Dr. Gabriel Soriano').first(),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.elections@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/elections$/);

        const deniedStaffResponse = await page.goto(
            '/staff/elections/archives',
        );
        expect(deniedStaffResponse?.status()).toBe(403);
        await expect(
            page.getByText('ACMS 2022 Annual Board Election'),
        ).toHaveCount(0);

        await page.goto('/staff/elections');
        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const deniedMemberResponse = await page.goto(
            '/staff/elections/archives',
        );
        expect(deniedMemberResponse?.status()).toBe(403);
    });
});
