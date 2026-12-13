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

test.describe('Returned PMA control batch staging and inspection', () => {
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

    test('stages synthetic multi-tab export, inspects tabs/periods/conflicts, replays idempotently, rejects malformed input, leaves effective controls unchanged, and denies unauthorized staff', async ({
        page,
    }) => {
        runTinker(
            [
                '$actor = App\\Models\\User::query()->where("email", "staff.pma.filings@synthetic.acms.test")->firstOrFail();',
                'App\\Models\\FiscalYear::firstOrCreate(["starts_on" => "2024-06-01"], ["label" => "FY 2024-2025", "ends_on" => "2025-05-31"]);',
                'App\\Models\\Member::factory()->create(["first_name" => "Rafael", "middle_name" => "Alvarez", "last_name" => "Torres", "pma_number" => "PMA-SYN-3001"]);',
                'App\\Models\\Member::factory()->create(["first_name" => "Rafael", "middle_name" => "Bautista", "last_name" => "Torres", "pma_number" => "PMA-SYN-3002"]);',
                '$f1 = App\\Models\\PmaRemittanceFiling::factory()->create(["report_reference" => "PMA-REM-E2E-B1", "recorded_by_user_id" => $actor->id]);',
                '$f2 = App\\Models\\PmaRemittanceFiling::factory()->create(["report_reference" => "PMA-REM-E2E-B2", "recorded_by_user_id" => $actor->id]);',
                '$req = App\\Models\\CogsControlNumberRequest::factory()->create(["request_reference" => "COGS-REQ-E2E-MULTI", "request_reference_normalized" => "cogs-req-e2e-multi", "created_by_user_id" => $actor->id]);',
                'App\\Models\\CogsControlNumberRequestLink::factory()->create(["pma_remittance_filing_id" => $f1->id, "cogs_control_number_request_id" => $req->id, "linked_by_user_id" => $actor->id]);',
                'App\\Models\\CogsControlNumberRequestLink::factory()->create(["pma_remittance_filing_id" => $f2->id, "cogs_control_number_request_id" => $req->id, "linked_by_user_id" => $actor->id]);',
            ].join(' '),
        );

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.controls@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/pma\/returned-controls$/);

        const sidebar = page.locator('aside[data-acms-shell-chrome="sidebar"]');
        await expect(
            sidebar.getByRole('link', { name: 'Control Batches' }),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'Returned control batches' })
            .click();
        await expect(page).toHaveURL(/\/staff\/pma\/returned-control-batches$/);

        await page
            .getByRole('link', { name: 'Stage control batch' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/returned-control-batches\/create$/,
        );

        await page
            .getByLabel('Batch label')
            .fill('Synthetic E2E Malformed Batch');
        await page
            .getByLabel('PMA return source')
            .fill('PMA National E2E Export #Bad');
        await page.locator('#export_file').setInputFiles({
            name: 'broken.json',
            mimeType: 'application/json',
            buffer: Buffer.from('{broken json payload', 'utf-8'),
        });
        await page
            .getByRole('button', { name: 'Stage batch for inspection' })
            .click();

        await expect(
            page.getByText(
                'The JSON export could not be parsed. Supply a valid UTF-8 JSON document.',
            ),
        ).toBeVisible();

        expect(
            runTinker(
                'echo App\\Models\\ReturnedControlBatch::query()->count();',
            ),
        ).toBe('0');

        const syntheticBatchPayload = JSON.stringify({
            schema_version: 'pma_returned_controls_export_v1',
            export_label: 'Synthetic E2E Multi-Tab Batch',
            tabs: [
                {
                    tab_name: 'FY 2025-2026 Returns',
                    rows: [
                        {
                            row_number: 2,
                            row_kind: 'control_return',
                            control_number: 'PMA-E2E-MULTI-001',
                            reported_member_name: 'Marco Dizon Reyes',
                            reported_pma_number: 'PMA-SYN-1002',
                            fiscal_period: 'FY 2025-2026',
                            external_return_date: '2026-07-14',
                            remittance_linkage_mode: 'evidenced_remittance',
                            filing_references: [
                                'PMA-REM-E2E-B1',
                                'PMA-REM-E2E-B2',
                            ],
                            request_references: ['COGS-REQ-E2E-MULTI'],
                        },
                        {
                            row_number: 3,
                            row_kind: 'control_return',
                            control_number: 'PMA-E2E-EXEMPT-002',
                            reported_member_name: 'Elena Cruz Santos',
                            reported_pma_number: 'PMA-SYN-1001',
                            fiscal_period: 'FY 2025-2026',
                            external_return_date: '2026-07-14',
                            remittance_linkage_mode: 'evidenced_no_remittance',
                            no_remittance_reason:
                                'exempt_membership_classification',
                            no_remittance_evidence_source:
                                'ACMS Secretariat Life Member Roster #E2E',
                            no_remittance_evidence_basis:
                                'Elena Cruz Santos is an approved Life Member exempt from annual PMA dues remittance.',
                            no_remittance_confirmed: true,
                        },
                        {
                            row_number: 4,
                            row_kind: 'control_return',
                            control_number: 'PMA-E2E-NODATE-003',
                            reported_member_name: 'Marco Dizon Reyes',
                            reported_pma_number: 'PMA-SYN-1002',
                            fiscal_period: 'FY 2025-2026',
                            external_return_date: null,
                            remittance_linkage_mode: 'evidenced_remittance',
                            filing_references: ['PMA-REM-E2E-B1'],
                        },
                        {
                            row_number: 5,
                            row_kind: 'control_return',
                            control_number: 'PMA-E2E-DUP-004',
                            reported_member_name: 'Marco Dizon Reyes',
                            reported_pma_number: 'PMA-SYN-1002',
                            fiscal_period: null,
                            external_return_date: '2026-07-14',
                            remittance_linkage_mode: 'evidenced_remittance',
                            filing_references: ['PMA-REM-E2E-B1'],
                        },
                    ],
                },
                {
                    tab_name: 'FY 2024-2025 & Exceptions',
                    rows: [
                        {
                            row_number: 2,
                            row_kind: 'control_return',
                            control_number: 'PMA-E2E-DUP-004',
                            reported_member_name: 'Elena Cruz Santos',
                            reported_pma_number: 'PMA-SYN-1001',
                            fiscal_period: 'FY 2024-2025',
                            external_return_date: '2025-07-18',
                            remittance_linkage_mode: 'evidenced_remittance',
                            filing_references: ['PMA-REM-E2E-B1'],
                        },
                        {
                            row_number: 3,
                            row_kind: 'control_return',
                            control_number: 'PMA-E2E-SAMENAME-005',
                            reported_member_name: 'Rafael Torres',
                            reported_pma_number: null,
                            fiscal_period: 'FY 2024-2025',
                            external_return_date: '2025-07-18',
                            remittance_linkage_mode: 'evidenced_remittance',
                            filing_references: ['PMA-REM-E2E-B1'],
                        },
                        {
                            row_number: 4,
                            row_kind: 'summary',
                            control_number: null,
                            notes: 'Subtotal footer row',
                        },
                    ],
                },
            ],
        });

        await page
            .getByLabel('Batch label')
            .fill('Synthetic E2E Multi-Tab Batch');
        await page
            .getByLabel('PMA return source')
            .fill('PMA National Returned Controls Workbook Export #E2E');
        await page.locator('#export_file').setInputFiles({
            name: 'synthetic-e2e-batch.json',
            mimeType: 'application/json',
            buffer: Buffer.from(syntheticBatchPayload, 'utf-8'),
        });
        await page
            .getByRole('button', { name: 'Stage batch for inspection' })
            .click();

        await expect(page).toHaveURL(
            /\/staff\/pma\/returned-control-batches\/\d+$/,
        );
        const batchShowUrl = page.url();

        await expect(
            page.getByText(
                'GATE-04 Authority Hold — Inspection Only (No Apply or Assignment)',
            ),
        ).toBeVisible();
        await expect(page.getByText('PMA-E2E-MULTI-001')).toBeVisible();
        await expect(page.getByText('Multi-report').first()).toBeVisible();
        await expect(
            page.getByText('Repeated control number within batch:').first(),
        ).toBeVisible();
        await expect(
            page.getByText('Same-name Member ambiguity:').first(),
        ).toBeVisible();
        await expect(
            page.getByText('Unsupported row shape:').first(),
        ).toBeVisible();

        await page.getByLabel('Review eligibility').selectOption('unsupported');
        await page.getByRole('button', { name: 'Apply filters' }).click();
        await expect(page).toHaveURL(/review_eligibility=unsupported/);
        await expect(
            page.getByText('Staged Row Inspection (1 matching rows)'),
        ).toBeVisible();

        await page.getByRole('button', { name: 'Clear' }).click();
        await page.getByLabel('Fiscal period').selectOption('missing');
        await page.getByRole('button', { name: 'Apply filters' }).click();
        await expect(page).toHaveURL(/fiscal_year_id=missing/);
        await expect(page.getByText('PMA-E2E-DUP-004')).toBeVisible();

        await page.getByRole('link', { name: 'Stage another batch' }).click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/returned-control-batches\/create$/,
        );

        await page
            .getByLabel('Batch label')
            .fill('Synthetic E2E Multi-Tab Batch');
        await page
            .getByLabel('PMA return source')
            .fill('PMA National Returned Controls Workbook Export #E2E');
        await page.locator('#export_file').setInputFiles({
            name: 'synthetic-e2e-batch.json',
            mimeType: 'application/json',
            buffer: Buffer.from(syntheticBatchPayload, 'utf-8'),
        });
        await page
            .getByRole('button', { name: 'Stage batch for inspection' })
            .click();

        await expect(page).toHaveURL(batchShowUrl);
        await expect(page.getByRole('status').first()).toContainText(
            'Matching returned control batch was already staged (idempotent replay; existing staged rows preserved).',
        );

        expect(
            runTinker(
                'echo json_encode([App\\Models\\ReturnedControlBatch::query()->count(), App\\Models\\ReturnedControlBatchRow::query()->count(), App\\Models\\ReturnedControlNumber::query()->count(), App\\Models\\CogsCertificate::query()->count(), App\\Models\\CogsCertificateRelease::query()->count()]);',
            ),
        ).toBe('[1,7,0,0,0]');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.roster@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        const deniedResponse = await page.goto(
            '/staff/pma/returned-control-batches',
        );
        expect(deniedResponse?.status()).toBe(403);
    });
});
