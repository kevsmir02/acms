import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Legacy Reconciliation Dashboard, three-stage readiness reporting, and attributable Q25 discrepancy disposition', () => {
    test.beforeEach(() => {
        execFileSync(
            'php',
            ['artisan', 'acms:stage-legacy-dataset', '--synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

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

    test('verifies three-stage readiness separation, discrepancy filtering, Q25 validation, attributable disposition history, and access control', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const memberDeniedResponse = await page.request.get(
            '/staff/migration/reconciliation',
        );
        expect(memberDeniedResponse.status()).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation.viewer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        await expect(
            page.getByRole('heading', {
                name: 'Legacy Migration Reconciliation',
                level: 1,
            }),
        ).toBeVisible();
        await expect(
            page.getByText('synthetic-legacy-rehearsal-v1'),
        ).toBeVisible();
        await expect(
            page.getByText(
                'Converted: 0 / 35 (Stage-only — no operational conversion executed)',
            ),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'Inspect batch reconciliation' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/\d+$/,
        );

        await expect(
            page.getByText('Read-only reconciliation access:').first(),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Record disposition' }),
        ).toHaveCount(0);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        await page
            .getByRole('link', { name: 'Inspect batch reconciliation' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/\d+$/,
        );

        const stage1 = page.getByTestId('stage-1-staging-completeness');
        await expect(stage1).toContainText('Stage 1 — Staging Completeness');
        await expect(stage1).toContainText(
            '35 / 35 staged (100% — zero silent drops)',
        );
        await expect(stage1).toContainText('Source rows');
        await expect(stage1).toContainText('Staged rows');
        await expect(stage1).toContainText('Source total');
        await expect(stage1).toContainText('Staged total');
        await expect(stage1).toContainText('-PHP 250.50');

        const stage2 = page.getByTestId('stage-2-conversion-completeness');
        await expect(stage2).toContainText('Stage 2 — Conversion Completeness');
        await expect(stage2).toContainText(
            'Converted: 0 / 35 (Stage-only — no operational conversion executed)',
        );
        await expect(stage2).toContainText('Staged rows');
        await expect(stage2).toContainText('Resolved (triage)');
        await expect(stage2).toContainText('Operational (converted)');
        await expect(stage2).toContainText('payment_submissions');

        const inventorySection = page.getByTestId(
            'source-inventory-reconciliation',
        );
        await expect(inventorySection).toContainText(
            'Source Collection Inventory Reconciliation',
        );
        await expect(inventorySection).toContainText(
            '8 / 8 collections present',
        );
        await expect(inventorySection.locator('tbody tr')).toHaveCount(8);

        const chronologySection = page.getByTestId(
            'chronology-evidence-readiness',
        );
        await expect(chronologySection).toContainText(
            'Chronology Evidence Readiness',
        );
        await expect(chronologySection).toContainText('Fabricated months: 0');
        await expect(chronologySection).toContainText('user_payments');
        await expect(chronologySection).toContainText(
            'user_payments_archive_2024',
        );
        await expect(chronologySection).toContainText('user_balance');
        await expect(chronologySection).toContainText(
            'Payment-only dates (no submission)',
        );

        const stage3 = page.getByTestId('stage-3-production-readiness');
        await expect(stage3).toContainText(
            'Stage 3 — Production Migration Readiness',
        );
        await expect(stage3).toContainText('Not Ready');
        await expect(stage3).toContainText('Synthetic rehearsal dataset');
        await expect(stage3).toContainText(
            'Unresolved missing chronology evidence (ADR 0004 §5)',
        );
        await expect(stage3).toContainText(
            'T-01 Production database extraction & cutover authorization',
        );

        const pageContent = await page.content();
        expect(pageContent).not.toContain(
            'SYNTHETIC_LEGACY_SECRET_ALPHA_DO_NOT_LEAK',
        );
        expect(pageContent).not.toContain('SYNTHETIC_TOKEN_ALPHA_DO_NOT_LEAK');

        const filterForm = page.getByTestId('discrepancy-filter-form');
        await expect(
            filterForm.getByLabel('Anomaly code').locator('option'),
        ).toHaveCount(22);
        await filterForm
            .getByLabel('Collection')
            .selectOption('user_payments_archive_2024');
        await filterForm
            .getByLabel('Anomaly code')
            .selectOption('negative_or_zero_archive_amount');
        await filterForm.getByRole('button', { name: 'Apply filters' }).click();

        await expect(page).toHaveURL(/collection=user_payments_archive_2024/);
        await expect(page).toHaveURL(/code=negative_or_zero_archive_amount/);

        const matchingCards = page.locator(
            '[data-discrepancy-code="negative_or_zero_archive_amount"]',
        );
        await expect(matchingCards).toHaveCount(2);

        const firstCard = matchingCards.first();
        await firstCard
            .getByRole('button', { name: 'Record disposition' })
            .click();

        const dispositionDialog = page.getByRole('dialog', {
            name: 'Record Discrepancy Disposition',
        });
        await dispositionDialog
            .getByLabel('Discrepancy classification')
            .selectOption('conversion_defect');
        await dispositionDialog
            .getByLabel('Disposition status')
            .selectOption('accepted_source_gap');
        await dispositionDialog
            .getByLabel('Rationale')
            .fill('Attempt invalid classification combination.');
        await dispositionDialog
            .getByRole('button', { name: 'Save disposition' })
            .click();

        await expect(
            dispositionDialog.getByRole('alert').first(),
        ).toContainText('conversion_defect');

        await dispositionDialog
            .getByLabel('Discrepancy classification')
            .selectOption('source_gap');
        await dispositionDialog
            .getByLabel('Disposition status')
            .selectOption('accepted_source_gap');
        await dispositionDialog
            .getByLabel('Rationale')
            .fill(
                'Verified negative archive adjustment preserved verbatim from legacy 2024 ledger.',
            );
        await dispositionDialog
            .getByLabel('External authority reference (optional)')
            .fill('Q27-ARCHIVE-2026-01');
        await dispositionDialog
            .getByRole('button', { name: 'Save disposition' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Discrepancy disposition recorded in audit history.',
        );

        await filterForm
            .getByLabel('Collection')
            .selectOption('user_payments_archive_2024');
        await filterForm
            .getByLabel('Anomaly code')
            .selectOption('negative_or_zero_archive_amount');
        await filterForm
            .getByLabel('Disposition status')
            .selectOption('accepted_source_gap');
        await filterForm.getByRole('button', { name: 'Apply filters' }).click();
        await expect(page).toHaveURL(/status=accepted_source_gap/);

        await expect(
            page.getByText('staff.reconciliation@synthetic.acms.test').first(),
        ).toBeVisible();
        await expect(page.getByText('Q27-ARCHIVE-2026-01')).toBeVisible();
        await expect(
            page.getByText(
                'Verified negative archive adjustment preserved verbatim from legacy 2024 ledger.',
            ),
        ).toBeVisible();

        await expect(stage2).toContainText(
            'Converted: 0 / 35 (Stage-only — no operational conversion executed)',
        );

        await filterForm
            .getByLabel('Collection')
            .selectOption('payments_archive_2024');
        await filterForm
            .getByLabel('Anomaly code')
            .selectOption('negative_or_zero_archive_amount');
        await filterForm.getByLabel('Disposition status').selectOption('all');
        await filterForm.getByRole('button', { name: 'Apply filters' }).click();
        await expect(page).toHaveURL(/collection=payments_archive_2024/);

        const archiveFeeCards = page.locator(
            '[data-discrepancy-collection="payments_archive_2024"][data-discrepancy-code="negative_or_zero_archive_amount"]',
        );
        await expect(archiveFeeCards).toHaveCount(2);

        const archiveFeeCard = archiveFeeCards.first();
        await archiveFeeCard
            .getByRole('button', { name: 'Record disposition' })
            .click();

        const excludeDialog = page.getByRole('dialog', {
            name: 'Record Discrepancy Disposition',
        });
        await excludeDialog
            .getByLabel('Discrepancy classification')
            .selectOption('conversion_defect');
        await excludeDialog
            .getByLabel('Disposition status')
            .selectOption('explicitly_excluded');
        await excludeDialog
            .getByLabel('Rationale')
            .fill('Attempt invalid defect exclusion.');
        await excludeDialog
            .getByRole('button', { name: 'Save disposition' })
            .click();
        await expect(excludeDialog.getByRole('alert').first()).toContainText(
            'explicitly_excluded',
        );

        await excludeDialog
            .getByLabel('Discrepancy classification')
            .selectOption('source_gap');
        await excludeDialog
            .getByLabel('Disposition status')
            .selectOption('explicitly_excluded');
        await excludeDialog
            .getByLabel('Rationale')
            .fill(
                'Archived zero fee explicitly excluded from live conversion.',
            );
        await excludeDialog
            .getByRole('button', { name: 'Save disposition' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Discrepancy disposition recorded in audit history.',
        );
        await expect(stage2).toContainText(
            'Converted: 0 / 35 (Stage-only — no operational conversion executed)',
        );
        await expect(stage2).toContainText(
            'Disposition-only (not converted): 1',
        );
    });
});
