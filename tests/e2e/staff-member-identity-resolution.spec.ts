import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('M5 Competing Member Identities resolution, dual-role distinction, GATE-05 hold, and independent change review', () => {
    test.beforeEach(() => {
        execFileSync(
            'php',
            ['artisan', 'acms:stage-legacy-dataset', '--synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );

        execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute',
                [
                    '$reyes = App\\Models\\User::where("email", "member.reyes@synthetic.acms.test")->firstOrFail();',
                    '$reyes->grantPermission(App\\Enums\\Permission::BrowseRoster);',
                    '$reconciler = App\\Models\\User::where("email", "staff.reconciliation@synthetic.acms.test")->firstOrFail();',
                    '$reconciler->grantPermission(App\\Enums\\Permission::ManageMembers);',
                    '$reconciler->grantPermission(App\\Enums\\Permission::BrowseRoster);',
                    '$reviewer2 = App\\Models\\User::updateOrCreate(["email" => "staff.reconciliation.reviewer2@synthetic.acms.test"], ["password" => "AcmsSynthetic!2026", "email_verified_at" => now(), "activated_at" => now(), "member_id" => null]);',
                    '$reviewer2->grantPermission(App\\Enums\\Permission::ViewMigrationReconciliation);',
                    '$reviewer2->grantPermission(App\\Enums\\Permission::RecordMigrationDispositions);',
                    'App\\Models\\LegacyIdentityCandidate::updateOrCreate(["legacy_source_dataset" => "synthetic-m5-e2e", "legacy_source_collection" => "users", "legacy_source_record_ref" => "m5-e2e-placeholder-1"], ["first_name" => "Sample", "middle_name" => null, "last_name" => "Placeholder", "pma_number" => "000000", "prc_number" => "N/A", "recorded_classification" => "Regular Member", "resolved_member_id" => null]);',
                    'App\\Models\\LegacyIdentityCandidate::updateOrCreate(["legacy_source_dataset" => "synthetic-m5-e2e", "legacy_source_collection" => "users", "legacy_source_record_ref" => "m5-e2e-dualrole-1"], ["first_name" => "Marco", "middle_name" => "Dizon", "last_name" => "Reyes", "pma_number" => "PMA-SYN-1002", "prc_number" => "0091002", "recorded_classification" => "Regular Member / Officer", "resolved_member_id" => null]);',
                    'App\\Models\\LegacyIdentityCandidate::updateOrCreate(["legacy_source_dataset" => "synthetic-m5-e2e", "legacy_source_collection" => "users", "legacy_source_record_ref" => "m5-e2e-corrected-1"], ["first_name" => "Elena", "middle_name" => "Cruz", "last_name" => "Santos", "pma_number" => "SYN-PMA-OLD-ERR", "prc_number" => "0091001", "recorded_classification" => "Life Member - Past President", "resolved_member_id" => null]);',
                ].join(' '),
            ],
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

    test('distinguishes placeholders, dual roles, and competing identifiers, applies nonconflicting mapping, enforces GATE-05 hold, requires independent review on decision change, and denies unauthorized access', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        const deniedResponse = await page.request.get(
            '/staff/migration/reconciliation/identities',
        );
        expect(deniedResponse.status()).toBe(403);

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation.viewer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        await page
            .getByRole('link', { name: 'Competing Member Identities' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/identities$/,
        );

        await expect(
            page.getByTestId('gate-05-merge-hold-banner'),
        ).toContainText('Existing-Account Merges Held Until GATE-05');
        await expect(
            page.getByRole('button', {
                name: 'Merge existing Member accounts (Held until GATE-05)',
            }),
        ).toBeDisabled();
        await expect(
            page.getByText('Read-only reconciliation access:'),
        ).toBeVisible();

        const dualRoleSection = page.getByTestId('dual-role-accounts-section');
        await expect(dualRoleSection).toContainText('Marco Dizon Reyes');
        await expect(dualRoleSection).toContainText(
            'member.reyes@synthetic.acms.test',
        );
        await expect(dualRoleSection).toContainText(
            'Dual-role · Single person',
        );

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/members$/);

        await page.goto('/staff/migration/reconciliation/identities');
        await expect(
            page.getByRole('heading', {
                name: 'Competing Member Identities',
                level: 1,
            }),
        ).toBeVisible();

        const deltaRow = page.locator('tbody tr', {
            hasText: 'Sample Delta',
        });
        await deltaRow.getByRole('link', { name: 'Inspect & resolve' }).click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/identities\/\d+$/,
        );

        await expect(page.getByText('Sample E Epsilon')).toBeVisible();
        await page
            .getByLabel('Identity classification')
            .selectOption('competing_identifier');
        await page
            .getByLabel('Decision outcome')
            .selectOption('keep_separate_identities');
        await page
            .getByLabel(/Evidence \/ authority reference/)
            .fill('SYN-E2E-SEP-2026-01');
        await page
            .getByLabel('Rationale')
            .fill(
                'Verified Sample Delta and Sample E Epsilon are distinct people with separate PRC numbers.',
            );
        await page
            .getByRole('button', { name: 'Record identity decision' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Identity resolution decision recorded in immutable audit history.',
        );
        await expect(
            page.getByTestId('identity-decision-entry-1'),
        ).toContainText('SYN-E2E-SEP-2026-01');

        await page.goto('/staff/migration/reconciliation/identities');
        const placeholderRow = page.locator('tbody tr', {
            hasText: 'Sample Placeholder',
        });
        await placeholderRow
            .getByRole('link', { name: 'Inspect & resolve' })
            .click();

        await expect(
            page.getByText('Suggested: Placeholder').first(),
        ).toBeVisible();
        await page
            .getByLabel('Identity classification')
            .selectOption('placeholder');
        await page
            .getByLabel('Decision outcome')
            .selectOption('confirm_placeholder');
        await page
            .getByLabel('Rationale')
            .fill(
                'Legacy sentinel 000000 and N/A placeholder record held cleanly without mapping.',
            );
        await page
            .getByRole('button', { name: 'Record identity decision' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Identity resolution decision recorded in immutable audit history.',
        );
        await expect(
            page.getByText('Confirmed placeholder', { exact: true }).first(),
        ).toBeVisible();

        await page.goto('/staff/migration/reconciliation/identities');
        const dualRoleRow = page.locator('tbody tr', {
            hasText: 'm5-e2e-dualrole-1',
        });
        await dualRoleRow
            .getByRole('link', { name: 'Inspect & resolve' })
            .click();

        await expect(
            page.getByText('Suggested: Dual role (single person)').first(),
        ).toBeVisible();
        await page
            .getByLabel('Identity classification')
            .selectOption('dual_role');
        await page
            .getByLabel('Decision outcome')
            .selectOption('confirm_dual_role');
        await page
            .getByLabel('Target operational Member')
            .selectOption({ index: 1 });
        await page
            .getByLabel(/Evidence \/ authority reference/)
            .fill('SYN-E2E-DUAL-2026-01');
        await page
            .getByLabel('Rationale')
            .fill(
                'Confirmed single stable person with both Member profile and BrowseRoster permission; not a competing identity.',
            );
        await page
            .getByRole('button', { name: 'Record identity decision' })
            .click();

        await expect(
            page.getByText('Confirmed dual role', { exact: true }).first(),
        ).toBeVisible();

        await page.goto('/staff/migration/reconciliation/identities');
        const correctedRow = page.locator('tbody tr', {
            hasText: 'm5-e2e-corrected-1',
        });
        await correctedRow
            .getByRole('link', { name: 'Inspect & resolve' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/migration\/reconciliation\/identities\/\d+$/,
        );
        const correctedCandidateUrl = page.url();

        await page
            .getByLabel('Identity classification')
            .selectOption('competing_identifier');
        await page
            .getByLabel('Decision outcome')
            .selectOption('authorize_nonconflicting_mapping');
        const elenaOptionValue = await page
            .locator('#target-member-id option', {
                hasText: 'Elena Cruz Santos',
            })
            .getAttribute('value');
        expect(elenaOptionValue).not.toBeNull();
        await page
            .getByLabel('Target operational Member')
            .selectOption(elenaOptionValue!);
        await page.getByLabel('Corrected PMA number').fill('PMA-SYN-1001-CORR');
        await page
            .getByLabel(/Evidence \/ authority reference/)
            .fill('SYN-E2E-CORR-2026-01');
        await page
            .getByLabel('Rationale')
            .fill(
                'Verified clerical PMA typo in legacy extract; corrected nonconflicting PMA applies to Elena Cruz Santos.',
            );
        await page
            .getByRole('button', { name: 'Record identity decision' })
            .click();

        await expect(
            page.getByTestId('operational-mapping-apply-card'),
        ).toContainText('PMA-SYN-1001-CORR');

        await page
            .getByRole('button', {
                name: 'Apply approved nonconflicting mapping',
            })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Approved nonconflicting identity mapping applied cleanly',
        );
        await expect(page.getByTestId('applied-mapping-summary')).toContainText(
            'PMA-SYN-1001-CORR',
        );

        await page
            .getByLabel('Identity classification')
            .selectOption('competing_identifier');
        await page
            .getByLabel('Decision outcome')
            .selectOption('keep_separate_identities');
        await page
            .getByLabel(/Evidence \/ authority reference/)
            .fill('SYN-E2E-REV-2026-02');
        await page
            .getByLabel('Rationale')
            .fill(
                'New evidence requires changing previous mapping to separate identities pending independent review.',
            );
        await page
            .getByRole('button', {
                name: 'Submit changed decision for review',
            })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Changed identity decision recorded and held pending independent review.',
        );
        await expect(
            page.getByTestId('pending-decision-review-card'),
        ).toContainText('Independent Reviewer Required');

        await page.getByRole('button', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation.reviewer2@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        await page.goto(correctedCandidateUrl);
        await expect(
            page.getByTestId('pending-decision-review-card'),
        ).toBeVisible();

        await page
            .getByLabel('Review authority reference')
            .fill('SYN-E2E-REVIEW-2026-02');
        await page
            .getByLabel('Independent review notes')
            .fill(
                'Independently verified reversal evidence and approved separating the legacy record.',
            );
        await page
            .getByRole('button', { name: 'Record independent review' })
            .click();

        await expect(page.getByRole('status')).toContainText(
            'Changed identity decision approved after independent review.',
        );
        await expect(
            page.getByTestId('identity-decision-entry-2'),
        ).toContainText('SYN-E2E-REVIEW-2026-02');
        await expect(
            page.getByTestId('identity-decision-entry-1'),
        ).toBeVisible();
    });
});
