import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

const pmaStorageDir = path.resolve(
    process.cwd(),
    'storage/app/private/pma-remittance-filings',
);

function collectRelativeFiles(dir: string, baseDir = dir): string[] {
    if (!fs.existsSync(dir)) {
        return [];
    }

    const entries = fs.readdirSync(dir, { withFileTypes: true });
    const files: string[] = [];

    for (const entry of entries) {
        const fullPath = path.join(dir, entry.name);

        if (entry.isDirectory()) {
            files.push(...collectRelativeFiles(fullPath, baseDir));
        } else {
            files.push(path.relative(baseDir, fullPath));
        }
    }

    return files;
}

function snapshotPmaFiles(): Set<string> {
    return new Set(collectRelativeFiles(pmaStorageDir));
}

function cleanupNewPmaFiles(before: Set<string>): void {
    for (const relativeFile of collectRelativeFiles(pmaStorageDir)) {
        if (!before.has(relativeFile)) {
            fs.rmSync(path.join(pmaStorageDir, relativeFile), { force: true });
        }
    }
}

test.describe('PMA remittance filings and evidenced COGS control-number request links', () => {
    let existingPmaFiles = new Set<string>();

    test.beforeEach(() => {
        existingPmaFiles = snapshotPmaFiles();
    });

    test.afterEach(() => {
        cleanupNewPmaFiles(existingPmaFiles);
        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('records private PDF filing, downloads verified bytes, links evidenced COGS request, reopens filing and detail page, and denies unauthorized reports staff', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.filings@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);

        const sidebar = page.locator('aside[data-acms-shell-chrome="sidebar"]');
        await expect(sidebar.getByText('Certificates')).toBeVisible();
        await sidebar.getByRole('link', { name: 'PMA Filings' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);

        await page
            .getByRole('link', { name: 'Record PMA filing' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );

        const pdfBuffer = Buffer.from(
            '%PDF-1.4\n1 0 obj<<>>endobj\n%synthetic-e2e-pma-filing-july-2026\ntrailer<<>>\n%%EOF\n',
            'utf-8',
        );
        const expectedSha256 = crypto
            .createHash('sha256')
            .update(pdfBuffer)
            .digest('hex');

        await page.getByLabel('Report reference').fill('PMA-REM-2026-07-E2E');
        await page
            .getByLabel('Remittance date', { exact: true })
            .fill('2026-07-01');
        await page
            .getByLabel('Filing date unknown (preserve as unknown)')
            .check();
        await page.getByLabel('Filed report artifact').setInputFiles({
            name: 'pma-remittance-july-2026.pdf',
            mimeType: 'application/pdf',
            buffer: pdfBuffer,
        });
        await page
            .getByLabel('Provenance notes (optional)')
            .fill('Synthetic E2E private PDF remittance filing.');

        await page.getByRole('button', { name: 'Record filing' }).click();

        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);
        const filingUrl = page.url();

        await expect(page.getByRole('status').first()).toContainText(
            'Filed PMA remittance report recorded.',
        );
        await expect(
            page.getByRole('heading', {
                name: 'PMA-REM-2026-07-E2E',
                level: 1,
            }),
        ).toBeVisible();
        await expect(page.getByText('Jul 1, 2026')).toBeVisible();
        await expect(page.getByText('Date unknown')).toBeVisible();
        await expect(
            page.getByText('staff.pma.filings@synthetic.acms.test').first(),
        ).toBeVisible();
        await expect(page.getByText(expectedSha256)).toBeVisible();

        const downloadPromise = page.waitForEvent('download');
        await page
            .getByRole('link', { name: 'Download preserved artifact' })
            .click();
        const download = await downloadPromise;
        const downloadPath = await download.path();
        expect(downloadPath).not.toBeNull();
        const downloadedBytes = fs.readFileSync(downloadPath!);
        expect(downloadedBytes.equals(pdfBuffer)).toBe(true);
        const downloadedSha256 = crypto
            .createHash('sha256')
            .update(downloadedBytes)
            .digest('hex');
        expect(downloadedSha256).toBe(expectedSha256);

        await page.getByRole('button', { name: 'Link COGS request' }).click();
        await expect(page.getByLabel('COGS request reference')).toBeFocused();
        await expect(
            page.getByText('Enter the COGS control-number request reference.'),
        ).toBeVisible();

        const externalRef =
            'https://external.invalid/secretariat/cogs-e2e-2026-07';

        await page
            .getByLabel('COGS request reference')
            .fill('COGS-REQ-2026-07-E2E-01');
        await page
            .getByLabel('Relationship evidence source')
            .fill('PMA National acknowledgment email log #07');
        await page
            .getByLabel('Relationship evidence basis')
            .fill(
                'Confirmed in PMA National acknowledgment email dated July 5, 2026 matching July remittance.',
            );
        await page
            .getByLabel('External custody reference (optional)')
            .fill(externalRef);
        await page
            .getByLabel(
                /I confirm that supporting evidence establishes this COGS control-number request belongs to filing/,
            )
            .check();

        await page.getByRole('button', { name: 'Link COGS request' }).click();

        await expect(page.getByRole('status').first()).toContainText(
            'COGS control-number request linked to filing.',
        );
        await expect(
            page.getByRole('link', { name: 'COGS-REQ-2026-07-E2E-01' }),
        ).toBeVisible();
        await expect(page.getByText(externalRef)).toBeVisible();
        await expect(page.locator(`a[href="${externalRef}"]`)).toHaveCount(0);

        await sidebar.getByRole('link', { name: 'PMA Filings' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);
        await expect(page.getByText('1 linked')).toBeVisible();

        await page.getByRole('link', { name: 'PMA-REM-2026-07-E2E' }).click();
        await expect(page).toHaveURL(filingUrl);
        await expect(page.getByText(expectedSha256)).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'COGS-REQ-2026-07-E2E-01' }),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'COGS-REQ-2026-07-E2E-01' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/\d+\/cogs-requests\/\d+$/,
        );
        const requestLinkUrl = page.url();

        await expect(
            page.getByRole('heading', {
                name: 'COGS-REQ-2026-07-E2E-01',
                level: 1,
            }),
        ).toBeVisible();
        await expect(page.getByText('Relationship confirmed')).toBeVisible();
        await expect(
            page.getByText('PMA National acknowledgment email log #07'),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Confirmed in PMA National acknowledgment email dated July 5, 2026 matching July remittance.',
            ),
        ).toBeVisible();
        await expect(page.getByText(externalRef)).toBeVisible();
        await expect(page.locator(`a[href="${externalRef}"]`)).toHaveCount(0);

        await sidebar.getByRole('link', { name: 'PMA Filings' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);
        await page
            .getByRole('link', { name: 'Record PMA filing' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );

        await page
            .getByLabel('Report reference')
            .fill('PMA-REM-2026-07-E2E-02');
        await page
            .getByLabel('Remittance date unknown (preserve as unknown)')
            .check();
        await page
            .getByLabel('Filing date unknown (preserve as unknown)')
            .check();
        await page
            .getByRole('radio', { name: 'External custody reference' })
            .check();
        await page
            .getByLabel('Approved custody location')
            .fill('ACMS Secretariat Filing Cabinet B');
        await page
            .getByLabel('External evidence reference')
            .fill('Binder 2026-07 Tab 4');
        await page
            .getByLabel('Reference attribution')
            .fill('ACMS Chapter Secretary');
        await page.getByRole('button', { name: 'Record filing' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);

        await page
            .getByLabel('COGS request reference')
            .fill('COGS-REQ-2026-07-E2E-01');
        await page
            .getByLabel('Relationship evidence source')
            .fill('PMA COGS Sheet FY 2026-2027 rows 19-34');
        await page
            .getByLabel('Relationship evidence basis')
            .fill(
                'PMA 2026-2027 COGS sheet Column G lists the matching reference PMA-REM-2026-07-E2E-02 for the supplemental batch.',
            );
        await page
            .getByLabel(
                /I confirm that supporting evidence establishes this COGS control-number request belongs to filing/,
            )
            .check();
        await page.getByRole('button', { name: 'Link COGS request' }).click();

        await expect(page.getByRole('status').first()).toContainText(
            'COGS control-number request linked to filing.',
        );
        await expect(
            page.getByRole('link', { name: 'COGS-REQ-2026-07-E2E-01' }),
        ).toBeVisible();
        await expect(page.getByText(externalRef)).toBeVisible();
        await expect(
            page.getByText('PMA COGS Sheet FY 2026-2027 rows 19-34'),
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
            sidebar.getByRole('link', { name: 'PMA Filings' }),
        ).toHaveCount(0);
        await expect(
            sidebar.getByRole('link', { name: 'Record PMA Filing' }),
        ).toHaveCount(0);

        const deniedIndexResponse = await page.goto(
            '/staff/pma/remittance-filings',
        );
        expect(deniedIndexResponse?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();

        const deniedDetailResponse = await page.goto(requestLinkUrl);
        expect(deniedDetailResponse?.status()).toBe(403);
        await expect(
            page.getByRole('heading', { name: 'Access denied' }),
        ).toBeVisible();
    });

    test('recorder-only operator can submit successive filings cleanly without idempotency collision', async ({
        page,
    }) => {
        execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute',
                [
                    '$user = App\\Models\\User::query()->create([',
                    "    'email' => 'staff.pma.recorder_only@synthetic.acms.test',",
                    "    'password' => 'AcmsSynthetic!2026',",
                    "    'email_verified_at' => now(),",
                    "    'activated_at' => now(),",
                    "    'member_id' => null,",
                    ']);',
                    '$user->grantPermission(App\\Enums\\Permission::RecordPmaRemittanceFilings);',
                ].join(' '),
            ],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.recorder_only@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );

        let unexpectedDialogCount = 0;
        page.on('dialog', async (dialog) => {
            unexpectedDialogCount += 1;
            await dialog.accept();
        });

        const pdfOne = Buffer.from(
            '%PDF-1.4\n%recorder-only-filing-one\n%%EOF\n',
            'utf-8',
        );
        const pdfTwo = Buffer.from(
            '%PDF-1.4\n%recorder-only-filing-two-distinct-bytes\n%%EOF\n',
            'utf-8',
        );

        await page.getByLabel('Report reference').fill('PMA-REM-2026-REC-01');
        await page
            .getByLabel('Remittance date', { exact: true })
            .fill('2026-07-02');
        await page
            .getByLabel('Filing date unknown (preserve as unknown)')
            .check();
        await page.getByLabel('Filed report artifact').setInputFiles({
            name: 'recorder-first.pdf',
            mimeType: 'application/pdf',
            buffer: pdfOne,
        });
        await page
            .getByLabel('Provenance notes (optional)')
            .fill('First recorder-only submission.');

        await page.getByRole('button', { name: 'Record filing' }).click();

        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );
        await expect(page.getByRole('status').first()).toContainText(
            'Filed PMA remittance report recorded.',
        );
        await expect(page.getByLabel('Report reference')).toHaveValue('');
        await expect(
            page.getByLabel('Remittance date', { exact: true }),
        ).toHaveValue('');
        await expect(
            page.getByLabel('Filing date unknown (preserve as unknown)'),
        ).not.toBeChecked();
        await expect(page.getByLabel('Filed report artifact')).toHaveValue('');
        await expect(
            page.getByLabel('Provenance notes (optional)'),
        ).toHaveValue('');

        await page.getByLabel('Report reference').fill('PMA-REM-2026-REC-01');
        await page
            .getByLabel('Remittance date unknown (preserve as unknown)')
            .check();
        await page
            .getByLabel('Filing date unknown (preserve as unknown)')
            .check();
        await page.getByLabel('Filed report artifact').setInputFiles({
            name: 'recorder-second.pdf',
            mimeType: 'application/pdf',
            buffer: pdfTwo,
        });
        await page
            .getByLabel('Provenance notes (optional)')
            .fill('Second distinct submission reusing report reference.');

        await page.getByRole('button', { name: 'Record filing' }).click();

        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );
        await expect(page.getByRole('status').first()).toContainText(
            'Filed PMA remittance report recorded.',
        );
        await expect(page.getByRole('alert')).toHaveCount(0);
        expect(unexpectedDialogCount).toBe(0);

        const countOutput = execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute',
                "echo App\\Models\\PmaRemittanceFiling::query()->where('report_reference', 'PMA-REM-2026-REC-01')->count();",
            ],
            {
                env: testDbEnv,
                encoding: 'utf-8',
            },
        ).trim();
        expect(countOutput).toBe('2');
    });

    test('enforces focus-first-error, unsaved-changes guard, deliberate link submission, and mobile hit targets', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.filings@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);

        await page
            .getByRole('link', { name: 'Record PMA filing' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );

        await page.getByRole('button', { name: 'Record filing' }).click();
        await expect(page.getByLabel('Report reference')).toBeFocused();

        await page.getByLabel('Report reference').fill('PMA-REM-2026-GUARD-01');
        await page
            .getByLabel('Remittance date unknown (preserve as unknown)')
            .check();
        await page
            .getByLabel('Filing date unknown (preserve as unknown)')
            .check();
        await page.getByRole('button', { name: 'Record filing' }).click();
        await expect(page.getByLabel('Filed report artifact')).toBeFocused();

        page.once('dialog', async (dialog) => {
            await dialog.dismiss();
        });
        await page.getByRole('link', { name: 'Cancel' }).click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );

        page.once('dialog', async (dialog) => {
            await dialog.accept();
        });
        await page.getByRole('link', { name: 'Cancel' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);

        await page
            .getByRole('link', { name: 'Record PMA filing' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );

        await page.setViewportSize({ width: 375, height: 812 });
        const remittanceUnknownBox = await page
            .locator('label[for="remittance_date_unknown"]')
            .boundingBox();
        const filingUnknownBox = await page
            .locator('label[for="filing_date_unknown"]')
            .boundingBox();
        const reportRefInputBox = await page
            .getByLabel('Report reference')
            .boundingBox();
        const recordButtonBox = await page
            .getByRole('button', { name: 'Record filing' })
            .boundingBox();
        const cancelLinkBox = await page
            .getByRole('link', { name: 'Cancel' })
            .boundingBox();
        expect(remittanceUnknownBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(filingUnknownBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(reportRefInputBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(recordButtonBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(cancelLinkBox?.height ?? 0).toBeGreaterThanOrEqual(44);

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.getByLabel('Report reference').fill('PMA-REM-2026-BACK-01');

        let createBackDismissDialogs = 0;
        const handleCreateBackDismiss = async (dialog: {
            message: () => string;
            dismiss: () => Promise<void>;
        }) => {
            expect(dialog.message()).toContain('You have unsaved changes');
            createBackDismissDialogs += 1;
            await dialog.dismiss();
        };
        page.on('dialog', handleCreateBackDismiss);
        await page.goBack();
        await expect.poll(() => createBackDismissDialogs).toBe(1);
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );
        await expect(page.getByLabel('Report reference')).toHaveValue(
            'PMA-REM-2026-BACK-01',
        );
        page.off('dialog', handleCreateBackDismiss);
        expect(createBackDismissDialogs).toBe(1);

        let createBackAcceptDialogs = 0;
        const handleCreateBackAccept = async (dialog: {
            message: () => string;
            accept: () => Promise<void>;
        }) => {
            expect(dialog.message()).toContain('You have unsaved changes');
            createBackAcceptDialogs += 1;
            await dialog.accept();
        };
        page.on('dialog', handleCreateBackAccept);
        await page.goBack();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);
        await expect(
            page.getByRole('heading', {
                name: 'PMA Remittance Filings',
                level: 1,
            }),
        ).toBeVisible();
        page.off('dialog', handleCreateBackAccept);
        expect(createBackAcceptDialogs).toBe(1);

        await page.goForward();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );
        await expect(page.getByLabel('Report reference')).toHaveValue('');

        const longReportReference = `PMA-${'R'.repeat(124)}`;
        const longRequestReference = `COGS-${'Q'.repeat(123)}`;

        await page.getByLabel('Report reference').fill(longReportReference);
        await page
            .getByLabel('Remittance date unknown (preserve as unknown)')
            .check();
        await page
            .getByLabel('Filing date unknown (preserve as unknown)')
            .check();
        await page
            .getByRole('radio', { name: 'External custody reference' })
            .check();
        await page
            .getByLabel('Approved custody location')
            .fill('ACMS Secretariat Cabinet A');
        await page
            .getByLabel('External evidence reference')
            .fill('Binder 2026-07 Tab 2');
        await page
            .getByLabel('Reference attribution')
            .fill('ACMS Chapter Secretary');

        await page.getByRole('button', { name: 'Record filing' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);

        const basisTextarea = page.getByLabel('Relationship evidence basis');
        await basisTextarea.fill(
            'Secretariat COGS register entry #18 confirms this request belongs to the filing.',
        );
        await basisTextarea.press('Control+Enter');
        await expect(page.getByRole('alert')).toHaveCount(0);
        await expect(
            page.getByText('No COGS control-number requests linked yet'),
        ).toBeVisible();

        page.once('dialog', async (dialog) => {
            await dialog.dismiss();
        });
        await page.getByRole('link', { name: 'Back to PMA Filings' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);

        let showBackDismissDialogs = 0;
        const handleShowBackDismiss = async (dialog: {
            message: () => string;
            dismiss: () => Promise<void>;
        }) => {
            expect(dialog.message()).toContain('You have unsaved changes');
            showBackDismissDialogs += 1;
            await dialog.dismiss();
        };
        page.on('dialog', handleShowBackDismiss);
        await page.goBack();
        await expect.poll(() => showBackDismissDialogs).toBe(1);
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);
        await expect(basisTextarea).toHaveValue(
            'Secretariat COGS register entry #18 confirms this request belongs to the filing.',
        );
        page.off('dialog', handleShowBackDismiss);
        expect(showBackDismissDialogs).toBe(1);

        const showFilingUrl = page.url();
        let showBackAcceptDialogs = 0;
        const handleShowBackAccept = async (dialog: {
            message: () => string;
            accept: () => Promise<void>;
        }) => {
            expect(dialog.message()).toContain('You have unsaved changes');
            showBackAcceptDialogs += 1;
            await dialog.accept();
        };
        page.on('dialog', handleShowBackAccept);
        await page.goBack();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );
        await expect(
            page.getByRole('heading', {
                name: 'Record PMA Filing',
                level: 1,
            }),
        ).toBeVisible();
        page.off('dialog', handleShowBackAccept);
        expect(showBackAcceptDialogs).toBe(1);

        await page.goto(showFilingUrl);
        await expect(page).toHaveURL(showFilingUrl);
        await page
            .getByLabel('Relationship evidence basis')
            .fill(
                'Secretariat COGS register entry #18 confirms this request belongs to the filing.',
            );

        await page
            .getByLabel('COGS request reference')
            .fill(longRequestReference);
        await page
            .getByLabel('Relationship evidence source')
            .fill('Secretariat COGS register entry #18');
        await page
            .getByLabel(
                /I confirm that supporting evidence establishes this COGS control-number request belongs to filing/,
            )
            .check();
        await page.getByRole('button', { name: 'Link COGS request' }).click();
        await expect(
            page.getByRole('link', { name: longRequestReference }),
        ).toBeVisible();

        await page.setViewportSize({ width: 375, height: 812 });
        const detailOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(detailOverflow).toBe(false);

        const confirmedLabelBox = await page
            .locator('label[for="relationship_confirmed"]')
            .boundingBox();
        const requestLinkBox = await page
            .getByRole('link', { name: longRequestReference })
            .boundingBox();
        const requestRefInputBox = await page
            .getByLabel('COGS request reference')
            .boundingBox();
        const linkButtonBox = await page
            .getByRole('button', { name: 'Link COGS request' })
            .boundingBox();
        expect(confirmedLabelBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(requestLinkBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(requestRefInputBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(linkButtonBox?.height ?? 0).toBeGreaterThanOrEqual(44);

        await page.getByRole('link', { name: longRequestReference }).click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/\d+\/cogs-requests\/\d+$/,
        );

        const requestDetailOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(requestDetailOverflow).toBe(false);

        const parentFilingLinkBox = await page
            .getByRole('definition')
            .getByRole('link', { name: longReportReference })
            .boundingBox();
        const backToFilingBox = await page
            .getByRole('link', { name: 'Back to filing' })
            .boundingBox();
        expect(parentFilingLinkBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(backToFilingBox?.height ?? 0).toBeGreaterThanOrEqual(44);

        await page.getByRole('link', { name: 'PMA Filings' }).first().click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);

        const indexOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        );
        expect(indexOverflow).toBe(false);

        const searchBox = await page.getByLabel('Search filings').boundingBox();
        const filterSelectBox = await page
            .getByLabel('Evidence mode')
            .boundingBox();
        const applyFiltersBox = await page
            .getByRole('button', { name: 'Apply filters' })
            .boundingBox();
        expect(searchBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(filterSelectBox?.height ?? 0).toBeGreaterThanOrEqual(44);
        expect(applyFiltersBox?.height ?? 0).toBeGreaterThanOrEqual(44);
    });
});
