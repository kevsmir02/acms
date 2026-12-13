import { execFileSync } from 'node:child_process';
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

function seedP1OperationalFixtures(): {
    regularObligationId: string;
    lifeObligationId: string;
} {
    const output = execFileSync(
        'php',
        [
            'artisan',
            'tinker',
            '--execute',
            [
                '$verifier = App\\Models\\User::query()->where("email", "staff.verifier@synthetic.acms.test")->firstOrFail();',
                '$regularMember = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1002")->firstOrFail();',
                '$regularUser = App\\Models\\User::query()->where("email", "member.reyes@synthetic.acms.test")->firstOrFail();',
                '$lifeMember = App\\Models\\Member::query()->where("pma_number", "PMA-SYN-1001")->firstOrFail();',
                '$fy = App\\Models\\FiscalYear::query()->firstOrCreate(["starts_on" => "2026-06-01"], ["label" => "FY 2026-2027", "ends_on" => "2027-05-31"]);',
                '$regularObl = App\\Models\\Obligation::query()->create([',
                '    "member_id" => $regularMember->id,',
                '    "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues,',
                '    "fiscal_year_id" => $fy->id,',
                '    "assigned_by_user_id" => $verifier->id,',
                '    "covered_period_label" => "FY 2026-2027",',
                '    "original_amount_owed" => "2900.00",',
                '    "amount_owed" => "2900.00",',
                '    "status" => App\\Enums\\ObligationStatus::Active,',
                '    "assigned_at" => now(),',
                '    "assigned_date_unknown" => false,',
                '    "component_breakdown" => [',
                '        ["componentType" => "pma_dues", "label" => "PMA Dues", "amount" => "1500.00", "isExempt" => false, "sortOrder" => 0],',
                '        ["componentType" => "acms_dues", "label" => "ACMS Dues", "amount" => "900.00", "isExempt" => false, "sortOrder" => 1],',
                '        ["componentType" => "mutual_aid_dues", "label" => "Mutual Aid Dues", "amount" => "500.00", "isExempt" => false, "sortOrder" => 2],',
                '    ],',
                '    "original_component_breakdown" => [',
                '        ["componentType" => "pma_dues", "label" => "PMA Dues", "amount" => "1500.00", "isExempt" => false, "sortOrder" => 0],',
                '        ["componentType" => "acms_dues", "label" => "ACMS Dues", "amount" => "900.00", "isExempt" => false, "sortOrder" => 1],',
                '        ["componentType" => "mutual_aid_dues", "label" => "Mutual Aid Dues", "amount" => "500.00", "isExempt" => false, "sortOrder" => 2],',
                '    ],',
                ']);',
                '$sub1 = App\\Models\\PaymentSubmission::query()->create(["member_id" => $regularMember->id, "created_by_user_id" => $regularUser->id, "submitted_by_role" => App\\Enums\\PaymentSubmitterRole::Member, "submitted_amount" => "2000.00", "transfer_date" => "2026-09-15", "status" => App\\Enums\\PaymentSubmissionStatus::AwaitingReview]);',
                'App\\Models\\PaymentSubmissionObligation::query()->create(["payment_submission_id" => $sub1->id, "obligation_id" => $regularObl->id]);',
                '$att1 = App\\Models\\PaymentReviewAttempt::query()->create(["payment_submission_id" => $sub1->id, "attempt_number" => 1, "is_current" => true, "submitted_by_user_id" => $regularUser->id, "submitted_by_role" => App\\Enums\\PaymentSubmitterRole::Member, "submitted_amount" => "2000.00", "transfer_date" => "2026-09-15", "claimed_obligations_snapshot" => [["obligationId" => (string) $regularObl->id, "amountOwed" => "2900.00"]], "submitted_at" => now(), "submitted_date_unknown" => false, "proof_disk" => "payment_proofs", "proof_storage_key" => "e2e-p1-t1.pdf", "proof_mime_type" => "application/pdf", "proof_size_bytes" => 128, "proof_sha256" => hash("sha256", "e2e-p1-transfer-1"), "proof_file_missing" => false, "decision" => App\\Enums\\PaymentReviewDecision::Pending]);',
                '$sub2 = App\\Models\\PaymentSubmission::query()->create(["member_id" => $regularMember->id, "created_by_user_id" => $regularUser->id, "submitted_by_role" => App\\Enums\\PaymentSubmitterRole::Member, "submitted_amount" => "900.00", "transfer_date" => "2026-10-05", "status" => App\\Enums\\PaymentSubmissionStatus::AwaitingReview]);',
                'App\\Models\\PaymentSubmissionObligation::query()->create(["payment_submission_id" => $sub2->id, "obligation_id" => $regularObl->id]);',
                '$att2 = App\\Models\\PaymentReviewAttempt::query()->create(["payment_submission_id" => $sub2->id, "attempt_number" => 1, "is_current" => true, "submitted_by_user_id" => $regularUser->id, "submitted_by_role" => App\\Enums\\PaymentSubmitterRole::Member, "submitted_amount" => "900.00", "transfer_date" => "2026-10-05", "claimed_obligations_snapshot" => [["obligationId" => (string) $regularObl->id, "amountOwed" => "2900.00"]], "submitted_at" => now(), "submitted_date_unknown" => false, "proof_disk" => "payment_proofs", "proof_storage_key" => "e2e-p1-t2.pdf", "proof_mime_type" => "application/pdf", "proof_size_bytes" => 128, "proof_sha256" => hash("sha256", "e2e-p1-transfer-2"), "proof_file_missing" => false, "decision" => App\\Enums\\PaymentReviewDecision::Pending]);',
                'app(App\\Actions\\Finance\\ConfirmPaymentSubmission::class)->execute($verifier, $sub1, $att1->id, [["obligation_id" => $regularObl->id, "allocated_amount" => App\\Support\\Money\\Money::fromDecimalString("2900.00")]], "E2E multi-transfer confirmation", [["payment_submission_id" => $sub2->id, "payment_review_attempt_id" => $att2->id]]);',
                '$lifeObl = App\\Models\\Obligation::query()->create([',
                '    "member_id" => $lifeMember->id,',
                '    "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues,',
                '    "fiscal_year_id" => $fy->id,',
                '    "assigned_by_user_id" => $verifier->id,',
                '    "covered_period_label" => "FY 2026-2027",',
                '    "original_amount_owed" => "0.00",',
                '    "amount_owed" => "0.00",',
                '    "status" => App\\Enums\\ObligationStatus::Active,',
                '    "assigned_at" => now(),',
                '    "assigned_date_unknown" => false,',
                '    "component_breakdown" => [["componentType" => "pma_dues", "label" => "PMA Dues", "amount" => "0.00", "isExempt" => true, "sortOrder" => 0]],',
                '    "original_component_breakdown" => [["componentType" => "pma_dues", "label" => "PMA Dues", "amount" => "0.00", "isExempt" => true, "sortOrder" => 0]],',
                '    "exemption_basis" => ["ruleLabel" => "Life Member Exemption", "notes" => "Synthetic Life exemption", "exemptComponents" => ["pma_dues"]],',
                ']);',
                'echo json_encode(["regularObligationId" => (string) $regularObl->id, "lifeObligationId" => (string) $lifeObl->id]);',
            ].join(' '),
        ],
        {
            env: testDbEnv,
            encoding: 'utf-8',
        },
    ).trim();

    const jsonLine = output.split('\n').pop() ?? '{}';

    return JSON.parse(jsonLine) as {
        regularObligationId: string;
        lifeObligationId: string;
    };
}

test.describe('P1 PMA remittance reconciliation, adjustments, and holds', () => {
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

    test('reconciles multi-transfer post-Sept-30 settlement, holds Life 1500 row, rejects unproven amendment, links adjustment and many-to-many COGS requests, and blocks duplicate coverage', async ({
        page,
    }) => {
        const { regularObligationId, lifeObligationId } =
            seedP1OperationalFixtures();

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.filings@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();

        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);
        await expect(
            page.getByText('No PMA remittance filings recorded yet'),
        ).toBeVisible();

        await page
            .getByRole('link', { name: 'Record PMA filing' })
            .first()
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create$/,
        );

        await page
            .getByLabel('Report reference')
            .fill('PMA-REM-2026-10-P1-ORIG');
        await page
            .getByLabel('Remittance date', { exact: true })
            .fill('2026-10-10');
        await page
            .getByLabel('Filing date', { exact: true })
            .fill('2026-10-12');
        await page.getByLabel('Filed report artifact').setInputFiles({
            name: 'pma-oct-2026-orig.pdf',
            mimeType: 'application/pdf',
            buffer: Buffer.from(
                '%PDF-1.4\n%p1-e2e-original-filing\n%%EOF\n',
                'utf-8',
            ),
        });
        await page.getByRole('button', { name: 'Record filing' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);
        const originalFilingUrl = page.url();

        await page
            .getByLabel('Member obligation period')
            .selectOption(regularObligationId);
        await page.getByLabel('Reported line reference').fill('Line 12');
        await page
            .getByLabel('Reported remittance amount (PHP)')
            .fill('1500.00');
        await page
            .getByLabel('Coverage notes (optional)')
            .fill('Post-Sept 30 fully settled remittance line.');
        await page
            .getByRole('button', { name: 'Record coverage trace' })
            .click();

        await expect(page.getByRole('status').first()).toContainText(
            'Covered member period and payment traced to filing.',
        );
        await expect(
            page.getByText('2 distinct transfers preserved'),
        ).toBeVisible();
        await expect(
            page.getByText('Includes post-Sept 30 transfer'),
        ).toBeVisible();
        await expect(page.getByText('Sep 15, 2026')).toBeVisible();
        await expect(page.getByText('Oct 5, 2026')).toBeVisible();

        await page
            .getByLabel('Member obligation period')
            .selectOption(lifeObligationId);
        await page.getByLabel('Reported line reference').fill('Line 88');
        await page
            .getByLabel('Reported remittance amount (PHP)')
            .fill('1500.00');
        await page
            .getByRole('button', { name: 'Record coverage trace' })
            .click();

        await expect(page.getByRole('status').first()).toContainText(
            'Conflicting remittance row recorded and held for PMA/Finance review (GATE-04).',
        );
        await expect(
            page.getByText('Held for PMA/Finance Review (GATE-04)', {
                exact: true,
            }),
        ).toBeVisible();
        await expect(
            page.getByText('Conflicting Life membership remittance row', {
                exact: true,
            }),
        ).toBeVisible();

        await page
            .getByLabel('COGS request reference')
            .fill('COGS-REQ-2026-10-P1-SHARED');
        await page
            .getByLabel('Relationship evidence source')
            .fill('Secretariat COGS Logbook #201');
        await page
            .getByLabel('Relationship evidence basis')
            .fill(
                'Confirmed original filing PMA-REM-2026-10-P1-ORIG serves shared request COGS-REQ-2026-10-P1-SHARED.',
            );
        await page
            .getByLabel(
                /I confirm that supporting evidence establishes this COGS control-number request belongs to filing/,
            )
            .check();
        await page.getByRole('button', { name: 'Link COGS request' }).click();
        await expect(
            page.getByRole('link', { name: 'COGS-REQ-2026-10-P1-SHARED' }),
        ).toBeVisible();

        await page
            .getByLabel('COGS request reference')
            .fill('COGS-REQ-2026-10-P1-SECOND');
        await page
            .getByLabel('Relationship evidence source')
            .fill('Secretariat COGS Logbook #202');
        await page
            .getByLabel('Relationship evidence basis')
            .fill(
                'Confirmed original filing PMA-REM-2026-10-P1-ORIG also serves second request COGS-REQ-2026-10-P1-SECOND.',
            );
        await page
            .getByLabel(
                /I confirm that supporting evidence establishes this COGS control-number request belongs to filing/,
            )
            .check();
        await page.getByRole('button', { name: 'Link COGS request' }).click();
        await expect(page.getByText('2 linked requests')).toBeVisible();

        await page
            .getByRole('link', { name: 'Record external adjustment' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/create\?amends_filing_id=\d+$/,
        );

        await page
            .getByLabel('Report reference')
            .fill('PMA-REM-2026-10-P1-ADJ');
        await page
            .getByLabel('Remittance date', { exact: true })
            .fill('2026-10-18');
        await page
            .getByLabel('Filing date', { exact: true })
            .fill('2026-10-19');
        await page.getByRole('button', { name: 'Record filing' }).click();
        await expect(
            page.getByText(
                'Provide the external authority or PMA acknowledgment reference proving this adjustment.',
            ),
        ).toBeVisible();

        await page
            .getByLabel('Adjustment authority reference')
            .fill('PMA National Audit Notice #2026-10-P1');
        await page
            .getByLabel('Adjustment reason')
            .fill(
                'External adjustment confirming post-cutoff line attribution after PMA National review.',
            );
        await page.getByLabel('Filed report artifact').setInputFiles({
            name: 'pma-oct-2026-adj.pdf',
            mimeType: 'application/pdf',
            buffer: Buffer.from(
                '%PDF-1.4\n%p1-e2e-adjustment-filing\n%%EOF\n',
                'utf-8',
            ),
        });
        await page.getByRole('button', { name: 'Record filing' }).click();

        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);
        await expect(page.getByRole('status').first()).toContainText(
            'External PMA remittance adjustment recorded.',
        );
        await expect(
            page.getByText('External Adjustment Attribution'),
        ).toBeVisible();

        await page
            .getByLabel('Member obligation period')
            .selectOption(regularObligationId);
        await page.getByLabel('Reported line reference').fill('Adj Line 1');
        await page
            .getByLabel('Reported remittance amount (PHP)')
            .fill('1500.00');
        await page
            .getByRole('button', { name: 'Record coverage trace' })
            .click();
        await expect(
            page.getByText(/Adjusts prior coverage Line 12 on/),
        ).toBeVisible();

        await page
            .getByLabel('COGS request reference')
            .fill('COGS-REQ-2026-10-P1-SHARED');
        await page
            .getByLabel('Relationship evidence source')
            .fill('Secretariat COGS Adjustment Log #203');
        await page
            .getByLabel('Relationship evidence basis')
            .fill(
                'Adjustment filing PMA-REM-2026-10-P1-ADJ also supports canonical request COGS-REQ-2026-10-P1-SHARED.',
            );
        await page
            .getByLabel(
                /I confirm that supporting evidence establishes this COGS control-number request belongs to filing/,
            )
            .check();
        await page.getByRole('button', { name: 'Link COGS request' }).click();
        await expect(page.getByText('Spans 2 filings')).toBeVisible();

        await page
            .getByRole('link', { name: 'COGS-REQ-2026-10-P1-SHARED' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/pma\/remittance-filings\/\d+\/cogs-requests\/\d+$/,
        );
        await expect(
            page.getByText('All Filed Reports Linked to This Request'),
        ).toBeVisible();
        await expect(
            page
                .getByRole('list', {
                    name: 'All filings linked to this COGS request',
                })
                .getByRole('link', { name: 'PMA-REM-2026-10-P1-ORIG' }),
        ).toBeVisible();
        await expect(
            page
                .getByRole('list', {
                    name: 'All filings linked to this COGS request',
                })
                .getByRole('link', { name: 'PMA-REM-2026-10-P1-ADJ' }),
        ).toBeVisible();

        await page.goto('/staff/pma/remittance-filings/create');
        await page
            .getByLabel('Report reference')
            .fill('PMA-REM-2026-10-P1-UNRELATED');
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
            .fill('Secretariat Cabinet C');
        await page
            .getByLabel('External evidence reference')
            .fill('Binder 2026-10 Tab 7');
        await page
            .getByLabel('Reference attribution')
            .fill('Chapter Secretary');
        await page.getByRole('button', { name: 'Record filing' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings\/\d+$/);

        await page
            .getByLabel('Member obligation period')
            .selectOption(regularObligationId);
        await page.getByLabel('Reported line reference').fill('Dup Line 9');
        await page
            .getByLabel('Reported remittance amount (PHP)')
            .fill('1500.00');
        await page
            .getByRole('button', { name: 'Record coverage trace' })
            .click();
        await expect(
            page
                .getByRole('alert')
                .filter({ hasText: 'Duplicate coverage held for PMA/Finance' }),
        ).toBeVisible();

        await page.goto('/staff/pma/remittance-filings');
        await page
            .getByLabel('Only show filings with PMA/Finance holds')
            .check();
        await page.getByRole('button', { name: 'Apply filters' }).click();
        await expect(
            page.getByRole('link', { name: 'PMA-REM-2026-10-P1-ORIG' }),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'PMA-REM-2026-10-P1-ADJ' }),
        ).toHaveCount(0);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.pma.reviewer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/pma\/remittance-filings$/);

        await page.goto(originalFilingUrl);
        await expect(
            page.getByText('Subsequent External Adjustments'),
        ).toBeVisible();
        await expect(
            page.getByText('Held for PMA/Finance Review (GATE-04)', {
                exact: true,
            }),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Record coverage trace' }),
        ).toHaveCount(0);
    });
});
