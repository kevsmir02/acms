import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Staff election setup and approved slate workflow (E1)', () => {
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

    test('sets up two elections sharing a year, rejects invalid window, replaces candidate with audit trail, separates preparation from disabled live voting, and enforces permissions', async ({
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

        const sidebar = page.locator('aside[data-acms-shell-chrome="sidebar"]');
        await expect(
            sidebar.getByRole('link', { name: 'Elections' }),
        ).toBeVisible();
        await expect(
            page.getByText('Live voting disabled (GATE-01)').first(),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'Set up election' })
            .first()
            .click();
        await expect(page).toHaveURL(/\/staff\/elections\/create$/);

        await page.getByLabel('Election code').fill('SYN-2027-LOCAL');
        await page
            .getByLabel('Scope label (optional)')
            .fill('Synthetic Chapter Scope');
        await page
            .getByLabel('Election title')
            .fill('Synthetic Chapter Officers Election 2027');
        await page
            .getByLabel('Authorizing source')
            .fill('Synthetic Local COMELEC Notice 2027-01');
        await page
            .getByLabel('Authority reference')
            .fill('SYN-LCOM-RES-2027-01');
        await page
            .getByLabel('Voting opens (Asia/Manila)')
            .fill('2027-03-14T17:00');
        await page
            .getByLabel('Voting closes (Asia/Manila)')
            .fill('2027-03-14T08:00');

        await page
            .getByRole('button', { name: 'Create draft election' })
            .click();

        await expect(
            page.getByLabel('Voting closes (Asia/Manila)'),
        ).toBeFocused();
        await expect(
            page.getByText(
                'Voting close time must be later than the voting open time.',
            ),
        ).toBeVisible();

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
        const localElectionUrl = page.url();

        await expect(
            page.getByRole('heading', {
                name: 'Synthetic Chapter Officers Election 2027',
                level: 1,
            }),
        ).toBeVisible();
        await expect(page.getByText('Preparation: Draft')).toBeVisible();

        await page
            .getByRole('button', { name: 'Mark preparation complete' })
            .click();
        await expect(
            page.getByText(
                'Add at least one approved position before marking preparation complete.',
            ),
        ).toBeVisible();

        await page.getByLabel('Position title').fill('President');
        await page.getByLabel('Seats').fill('1');
        await page.getByRole('button', { name: 'Add position' }).click();
        await expect(
            page.getByText('Approved position added to election setup.'),
        ).toBeVisible();

        await page.getByLabel('Position title').fill('Board Member');
        await page.getByLabel('Seats').fill('3');
        await page.getByRole('button', { name: 'Add position' }).click();
        await expect(
            page
                .getByRole('list', { name: 'Approved election positions' })
                .getByText('Board Member'),
        ).toBeVisible();

        await page
            .getByLabel('Approved candidate name')
            .fill('Dr. Elena Cruz Santos');
        await page.getByLabel('Candidate code (optional)').fill('SYN-PRES-01');
        await page
            .getByRole('button', { name: 'Add approved candidate' })
            .click();
        await expect(
            page.getByText('Approved candidate added to election slate.'),
        ).toBeVisible();

        const positionSelect = page.getByLabel('Approved position');
        const boardOptionValue = await positionSelect
            .locator('option', { hasText: 'Board Member' })
            .getAttribute('value');
        expect(boardOptionValue).not.toBeNull();
        await positionSelect.selectOption(boardOptionValue!);
        await page
            .getByLabel('Approved candidate name')
            .fill('Dr. Marco Dizon Reyes');
        await page.getByLabel('Candidate code (optional)').fill('SYN-BRD-01');
        await page
            .getByRole('button', { name: 'Add approved candidate' })
            .click();
        await expect(page.getByText('Dr. Marco Dizon Reyes')).toBeVisible();

        const boardList = page.getByRole('list', {
            name: 'Candidates for Board Member',
        });
        await boardList.getByRole('button', { name: 'Replace…' }).click();
        const replaceDialog = page.getByRole('dialog');
        await expect(replaceDialog).toBeVisible();

        await replaceDialog
            .getByLabel('Replacement candidate display name')
            .fill('Dr. Clara Mendoza');
        await replaceDialog
            .getByLabel('Candidate code (optional)')
            .fill('SYN-BRD-02');
        await replaceDialog
            .getByLabel('Approval source')
            .fill('Synthetic COMELEC Substitution Resolution');
        await replaceDialog
            .getByLabel('Authority reference')
            .fill('SYN-COMELEC-SUB-2027-03');
        await replaceDialog
            .getByLabel('Authorized replacement rationale')
            .fill(
                'Original nominee filed voluntary withdrawal; committee certified approved substitute.',
            );
        await replaceDialog
            .getByRole('button', { name: 'Record replacement' })
            .click();

        await expect(replaceDialog).toBeHidden();
        await expect(
            page.getByText('Replaced by: Dr. Clara Mendoza'),
        ).toBeVisible();
        await expect(
            page
                .getByRole('list', { name: 'Election setup audit trail' })
                .getByText('Candidate Replaced'),
        ).toBeVisible();

        await page
            .getByRole('button', { name: 'Mark preparation complete' })
            .click();
        await expect(page.getByText('Preparation: Prepared')).toBeVisible();
        await expect(
            page.getByText('Live voting disabled (GATE-01)').first(),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Return to draft…' }).click();
        const returnDialog = page.getByRole('dialog');
        await expect(returnDialog).toBeVisible();
        await returnDialog
            .getByLabel('Authority reference')
            .fill('SYN-LCOM-REOPEN-2027-04');
        await returnDialog
            .getByLabel('Reason for reopening setup')
            .fill('Reopening draft to confirm schedule note before release.');
        await returnDialog
            .getByRole('button', { name: 'Return to draft' })
            .click();
        await expect(returnDialog).toBeHidden();
        await expect(page.getByText('Preparation: Draft')).toBeVisible();

        await page
            .getByRole('button', { name: 'Mark preparation complete' })
            .click();
        await expect(page.getByText('Preparation: Prepared')).toBeVisible();

        await sidebar.getByRole('link', { name: 'Elections' }).click();
        await expect(page).toHaveURL(/\/staff\/elections$/);
        await page
            .getByRole('link', { name: 'Set up election' })
            .first()
            .click();
        await expect(page).toHaveURL(/\/staff\/elections\/create$/);

        await page.getByLabel('Election code').fill('SYN-2027-NATIONAL');
        await page
            .getByLabel('Scope label (optional)')
            .fill('Synthetic National Scope');
        await page
            .getByLabel('Election title')
            .fill('Synthetic National Delegates Election 2027');
        await page
            .getByLabel('Authorizing source')
            .fill('Synthetic National Circular 2027-02');
        await page
            .getByLabel('Authority reference')
            .fill('SYN-NAT-CIR-2027-02');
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

        await sidebar.getByRole('link', { name: 'Elections' }).click();
        await expect(page).toHaveURL(/\/staff\/elections$/);
        await expect(
            page.getByRole('link', {
                name: 'Synthetic Chapter Officers Election 2027',
            }),
        ).toBeVisible();
        await expect(
            page.getByRole('link', {
                name: 'Synthetic National Delegates Election 2027',
            }),
        ).toBeVisible();

        await page.setViewportSize({ width: 375, height: 812 });
        const indexOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(indexOverflow).toBe(false);
        const searchBox = await page
            .getByLabel('Search elections')
            .boundingBox();
        expect(searchBox?.height ?? 0).toBeGreaterThanOrEqual(44);

        await page.goto(localElectionUrl);
        const detailOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(detailOverflow).toBe(false);

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.elections.viewer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/elections$/);
        await expect(
            page.getByRole('link', { name: 'Set up election' }),
        ).toHaveCount(0);

        await page.goto(localElectionUrl);
        await expect(
            page.getByRole('heading', {
                name: 'Synthetic Chapter Officers Election 2027',
                level: 1,
            }),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Return to draft…' }),
        ).toHaveCount(0);
        await expect(
            page.getByRole('button', { name: 'Add position' }),
        ).toHaveCount(0);

        const deniedCreate = await page.goto('/staff/elections/create');
        expect(deniedCreate?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/reports/);

        await expect(
            sidebar.getByRole('link', { name: 'Elections' }),
        ).toHaveCount(0);

        const deniedElections = await page.goto('/staff/elections');
        expect(deniedElections?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();
    });
});
