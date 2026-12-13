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

test.describe('Individual returned PMA control numbers staging and matching', () => {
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

    test('records exempt no-remittance return without fake filing, holds compound/missing-year and repeated-across-members returns without overwriting, and denies unauthorized staff', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.controls@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls$/);

        const sidebar = page.locator('aside[data-acms-shell-chrome="sidebar"]');
        await expect(sidebar.getByText('Certificates')).toBeVisible();
        await expect(
            sidebar.getByRole('link', { name: 'Returned Controls' }),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'Record returned control' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/returned-controls\/create$/,
        );

        await page
            .getByRole('button', { name: 'Record returned control' })
            .click();
        await expect(
            page.getByLabel('Returned control number (literal)'),
        ).toBeFocused();
        await expect(
            page.getByText(
                'Enter the returned PMA control number exactly as supplied.',
            ),
        ).toBeVisible();

        const externalRef = 'https://external.invalid/pma-return-batch-e2e';

        await page
            .getByLabel('Returned control number (literal)')
            .fill('PMA-CN-E2E-EXEMPT-01');
        await page
            .getByLabel('PMA return source')
            .fill('PMA National Life Member Return Email Batch #E2E');
        await page
            .getByLabel(
                'Return source reference (optional plain-text metadata)',
            )
            .fill(externalRef);

        await page.locator('#returned-control-member').click();
        await page
            .getByPlaceholder('Search by name, PMA number, or PRC number…')
            .fill('Elena');
        await page.getByRole('option', { name: /Elena Cruz Santos/ }).click();

        await page
            .getByLabel('Canonical Fiscal Year')
            .selectOption({ label: 'FY 2025-2026' });
        await page.getByLabel('External PMA return date').fill('2026-07-14');

        await page
            .getByRole('radio', { name: 'Evidenced no-remittance exception' })
            .check();
        await page
            .getByLabel('No-remittance exception reason')
            .selectOption('exempt_membership_classification');
        await page
            .getByLabel('No-remittance evidence source')
            .fill('ACMS Secretariat Life Member Register #2026-E2E');
        await page
            .getByLabel('No-remittance evidence basis')
            .fill(
                'Elena Cruz Santos is an approved Life Member exempt from annual PMA dues remittance.',
            );
        await page
            .getByLabel(
                /I confirm explicit evidence establishes this no-remittance exception without creating a PMA remittance filing/,
            )
            .check();

        await page
            .getByRole('button', { name: 'Record returned control' })
            .click();

        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls\/\d+$/);
        const exemptRecordUrl = page.url();

        await expect(page.getByRole('status').first()).toContainText(
            'Returned PMA control number recorded and staged for pre-assignment review (not assigned or issued).',
        );
        await expect(
            page.getByRole('heading', {
                name: 'PMA-CN-E2E-EXEMPT-01',
                level: 1,
            }),
        ).toBeVisible();
        await expect(
            page.getByText('Staged for review', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('No PMA remittance filing created'),
        ).toBeVisible();
        await expect(page.getByText('Jul 14, 2026')).toBeVisible();
        await expect(page.getByText(externalRef)).toBeVisible();
        await expect(page.locator(`a[href="${externalRef}"]`)).toHaveCount(0);

        expect(
            runTinker(
                'echo App\\Models\\PmaRemittanceFiling::query()->count();',
            ),
        ).toBe('0');

        const seededFilingId = runTinker(
            [
                '$actor = App\\Models\\User::query()->where("email", "staff.pma.filings@synthetic.acms.test")->firstOrFail();',
                '$filing = App\\Models\\PmaRemittanceFiling::factory()->create(["report_reference" => "PMA-REM-E2E-CTRL-01", "recorded_by_user_id" => $actor->id]);',
                'echo $filing->id;',
            ].join(' '),
        );

        await page
            .getByRole('link', { name: 'Record another returned control' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/returned-controls\/create$/,
        );

        await page
            .getByLabel('Returned control number (literal)')
            .fill('PMA-CN-E2E-101 / PMA-CN-E2E-102');
        await page
            .getByLabel('PMA return source')
            .fill('PMA National Combined Return Sheet E2E');
        await page.locator('#returned-control-member').click();
        await page
            .getByPlaceholder('Search by name, PMA number, or PRC number…')
            .fill('Marco');
        await page.getByRole('option', { name: /Marco Dizon Reyes/ }).click();
        await page
            .getByLabel('External return date unknown (preserve as unknown)')
            .check();
        await page
            .getByLabel('Filed PMA remittance report')
            .selectOption(seededFilingId);

        await page
            .getByRole('button', { name: 'Record returned control' })
            .click();

        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls\/\d+$/);
        await expect(page.getByRole('status').first()).toContainText(
            'Returned PMA control number recorded and held for review before assignment.',
        );
        await expect(
            page.getByText('Held for resolution', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('Missing fiscal period', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('Compound control reference', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('pma-cn-e2e-101', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('pma-cn-e2e-102', { exact: true }),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'Record another returned control' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/returned-controls\/create$/,
        );

        await page
            .getByLabel('Returned control number (literal)')
            .fill('PMA-CN-E2E-EXEMPT-01');
        await page
            .getByLabel('PMA return source')
            .fill('PMA National Duplicate Number Email E2E');
        await page.locator('#returned-control-member').click();
        await page
            .getByPlaceholder('Search by name, PMA number, or PRC number…')
            .fill('Marco');
        await page.getByRole('option', { name: /Marco Dizon Reyes/ }).click();
        await page
            .getByLabel('Canonical Fiscal Year')
            .selectOption({ label: 'FY 2025-2026' });
        await page.getByLabel('External PMA return date').fill('2026-07-16');
        await page
            .getByLabel('Filed PMA remittance report')
            .selectOption(seededFilingId);

        await page
            .getByRole('button', { name: 'Record returned control' })
            .click();

        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls\/\d+$/);
        await expect(
            page.getByText('Held for resolution', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByText('Repeated control number across Members', {
                exact: true,
            }),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Related / Conflicting Returned Controls (Uniqueness Scope — GATE-04)',
            ),
        ).toBeVisible();

        await page
            .getByRole('list', { name: 'Conflicting returned controls' })
            .getByRole('link', { name: 'PMA-CN-E2E-EXEMPT-01' })
            .click();
        await expect(page).toHaveURL(exemptRecordUrl);
        await expect(
            page.getByText('Staged for review', { exact: true }),
        ).toBeVisible();
        await expect(page.getByText('Elena Cruz Santos').first()).toBeVisible();

        await page.setViewportSize({ width: 375, height: 812 });
        const detailOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(detailOverflow).toBe(false);

        await page
            .getByRole('link', { name: 'Back to Returned Controls' })
            .click();
        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls$/);

        const indexOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(indexOverflow).toBe(false);

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reports@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/reports/);

        await expect(
            sidebar.getByRole('link', { name: 'Returned Controls' }),
        ).toHaveCount(0);

        const deniedIndex = await page.goto('/staff/pma/returned-controls');
        expect(deniedIndex?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();

        const deniedDetail = await page.goto(exemptRecordUrl);
        expect(deniedDetail?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();
    });

    test('enforces unsaved-changes guard and mobile hit targets on create form', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.controls@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls$/);

        await page
            .getByRole('link', { name: 'Record returned control' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/returned-controls\/create$/,
        );

        await page
            .getByLabel('Returned control number (literal)')
            .fill('PMA-CN-GUARD-TEST-01');

        page.once('dialog', async (dialog) => {
            await dialog.dismiss();
        });
        await page.getByRole('link', { name: 'Cancel' }).click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/returned-controls\/create$/,
        );

        await page.setViewportSize({ width: 375, height: 812 });
        const literalBox = await page
            .getByLabel('Returned control number (literal)')
            .boundingBox();
        const submitBox = await page
            .getByRole('button', { name: 'Record returned control' })
            .boundingBox();
        const cancelBox = await page
            .getByRole('link', { name: 'Cancel' })
            .boundingBox();
        expect(literalBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(submitBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(cancelBox?.height ?? 0).toBeGreaterThanOrEqual(44);

        const createOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(createOverflow).toBe(false);

        page.once('dialog', async (dialog) => {
            await dialog.accept();
        });
        await page.getByRole('link', { name: 'Cancel' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls$/);
    });
});
