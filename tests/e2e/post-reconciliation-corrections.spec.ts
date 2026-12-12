import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

test.describe('Post-reconciliation interaction and dashboard safeguards', () => {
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

    test('protects dirty staff replacement edits and selected proof files across top/history switch and logout, and protects member portal logout', async ({
        page,
    }) => {
        const samplePdf = Buffer.from(
            '%PDF-1.4\n%dirty-guard-test\n%%EOF\n',
            'utf-8',
        );

        const memberId = execFileSync(
            'php',
            [
                '-r',
                `
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                $member = App\\Models\\Member::query()->where('last_name', 'Reyes')->firstOrFail();
                $memberUser = App\\Models\\User::query()->where('member_id', $member->id)->firstOrFail();
                $fy = App\\Models\\FiscalYear::query()->firstOrFail();
                $obligation = App\\Models\\Obligation::factory()->create([
                    'member_id' => $member->id,
                    'fiscal_year_id' => $fy->id,
                    'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
                    'original_amount_owed' => '2900.00',
                    'amount_owed' => '2900.00',
                    'status' => App\\Enums\\ObligationStatus::Active,
                ]);
                $submission = App\\Models\\PaymentSubmission::factory()->create([
                    'member_id' => $member->id,
                    'created_by_user_id' => $memberUser->id,
                    'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                    'submitted_amount' => '2500.00',
                    'status' => App\\Enums\\PaymentSubmissionStatus::Declined,
                ]);
                App\\Models\\PaymentSubmissionObligation::query()->create([
                    'payment_submission_id' => $submission->id,
                    'obligation_id' => $obligation->id,
                ]);
                $verifier = App\\Models\\User::query()->where('email', 'staff.verifier@synthetic.acms.test')->firstOrFail();
                App\\Models\\PaymentReviewAttempt::factory()->declined()->create([
                    'payment_submission_id' => $submission->id,
                    'attempt_number' => 1,
                    'is_current' => true,
                    'submitted_by_user_id' => $memberUser->id,
                    'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                    'submitted_amount' => '2500.00',
                    'decided_by_user_id' => $verifier->id,
                    'decline_reason' => App\\Enums\\PaymentDeclineReason::InsufficientAmount,
                    'decision_notes' => 'Short by PHP 400.00.',
                ]);
                echo $member->id;
                `,
            ],
            { env: testDbEnv, stdio: ['ignore', 'pipe', 'pipe'] },
        )
            .toString('utf-8')
            .trim();

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.onbehalf@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/payment-submissions$/);

        await page.goto(
            `/staff/finance/payment-submissions?member=${memberId}`,
        );

        const replaceButtons = page.getByRole('button', {
            name: 'Upload replacement proof on behalf',
        });
        await expect(replaceButtons).toHaveCount(2);

        await replaceButtons.nth(0).click();

        const replacementAmountInput = page.getByLabel(
            'Replacement amount (PHP)',
        );
        await expect(replacementAmountInput).toBeVisible();
        await replacementAmountInput.fill('2900.00');
        await page
            .getByLabel('Replacement bank transfer or deposit slip file')
            .setInputFiles({
                name: 'replacement-slip.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });
        await expect(page.getByText('replacement-slip.pdf')).toBeVisible();

        let dialogCount = 0;
        const dismissOnce = (dialog: { dismiss: () => Promise<void> }) => {
            dialogCount++;
            void dialog.dismiss();
        };
        page.once('dialog', dismissOnce);

        await page
            .getByRole('button', { name: 'Upload replacement proof on behalf' })
            .click();

        expect(dialogCount).toBe(1);
        await expect(replacementAmountInput).toHaveValue('2900.00');
        await expect(page.getByText('replacement-slip.pdf')).toBeVisible();

        page.once('dialog', dismissOnce);
        await page.getByRole('button', { name: 'Sign out' }).click();

        expect(dialogCount).toBe(2);
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/finance/payment-submissions\\?member=${memberId}`,
            ),
        );
        await expect(replacementAmountInput).toHaveValue('2900.00');
        await expect(page.getByText('replacement-slip.pdf')).toBeVisible();

        page.once('dialog', (dialog) => {
            dialogCount++;
            void dialog.accept();
        });
        const signOutButton = page.getByRole('button', { name: 'Sign out' });
        await signOutButton.focus();
        await page.keyboard.press('Enter');

        expect(dialogCount).toBe(3);
        await expect(page).toHaveURL(/\/login$/);

        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.goto('/obligations');
        await page.getByLabel('Submitted amount (PHP)').fill('2900.00');
        await page
            .getByLabel('Bank transfer or deposit slip file')
            .setInputFiles({
                name: 'member-dirty-slip.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });
        await expect(page.getByText('member-dirty-slip.pdf')).toBeVisible();

        let memberDialogs = 0;
        page.once('dialog', (dialog) => {
            memberDialogs++;
            void dialog.dismiss();
        });
        await page.getByRole('button', { name: 'Sign out' }).click();

        expect(memberDialogs).toBe(1);
        await expect(page).toHaveURL(/\/obligations$/);
        await expect(page.getByLabel('Submitted amount (PHP)')).toHaveValue(
            '2900.00',
        );
        await expect(page.getByText('member-dirty-slip.pdf')).toBeVisible();

        page.once('dialog', (dialog) => {
            memberDialogs++;
            void dialog.accept();
        });
        await page.getByRole('button', { name: 'Sign out' }).click();

        expect(memberDialogs).toBe(2);
        await expect(page).toHaveURL(/\/login$/);
    });

    test('keeps keyboard-navigated active option visible inside MemberCombobox scroll viewport on long roster', async ({
        page,
    }) => {
        execFileSync(
            'php',
            [
                '-r',
                `
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                $regular = App\\Models\\MembershipClassification::activeDefault();
                for ($i = 1; $i <= 55; $i++) {
                    App\\Models\\Member::factory()->forClassification($regular)->create([
                        'first_name' => sprintf('Synthetic%02d', $i),
                        'last_name' => sprintf('ZetaRoster%02d', $i),
                        'pma_number' => sprintf('PMA-LONG-%04d', $i),
                    ]);
                }
                `,
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.onbehalf@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/payment-submissions$/);

        const trigger = page.getByRole('combobox', { name: 'Member' });
        await trigger.click();

        const searchInput = page.getByPlaceholder(
            'Search by name, PMA number, or PRC number…',
        );
        await expect(searchInput).toBeFocused();

        const checkActiveOptionVisibleInListbox = async () => {
            return await page.evaluate(() => {
                const input = document.activeElement as HTMLInputElement | null;
                const activeId = input?.getAttribute('aria-activedescendant');
                const listboxId = input?.getAttribute('aria-controls');
                if (!activeId || !listboxId) {
                    return { visible: false, activeId, text: '' };
                }

                const listbox = document.getElementById(listboxId);
                const option = document.getElementById(activeId);
                if (!listbox || !option) {
                    return { visible: false, activeId, text: '' };
                }

                const listRect = listbox.getBoundingClientRect();
                const optionRect = option.getBoundingClientRect();

                return {
                    visible:
                        optionRect.top >= listRect.top - 1 &&
                        optionRect.bottom <= listRect.bottom + 1,
                    activeId,
                    text: option.textContent ?? '',
                    scrollTop: listbox.scrollTop,
                    optionTop: optionRect.top,
                    optionBottom: optionRect.bottom,
                    listTop: listRect.top,
                    listBottom: listRect.bottom,
                };
            });
        };

        await page.keyboard.press('End');
        const endState = await checkActiveOptionVisibleInListbox();
        expect(endState.visible).toBe(true);
        expect(endState.text).toContain('ZetaRoster55');

        await page.keyboard.press('Home');
        const homeState = await checkActiveOptionVisibleInListbox();
        expect(homeState.visible).toBe(true);

        for (let i = 0; i < 12; i++) {
            await page.keyboard.press('ArrowDown');
        }
        const arrowDownState = await checkActiveOptionVisibleInListbox();
        expect(arrowDownState.visible).toBe(true);

        await page.keyboard.press('End');
        const finalEndState = await checkActiveOptionVisibleInListbox();
        expect(finalEndState.visible).toBe(true);
        await page.keyboard.press('Enter');

        await expect(page).toHaveURL(/member=\d+/);
        await expect(trigger).toContainText('ZetaRoster55');
    });

    test('does not display verified conversion success badge for partial operational provenance matches on legacy reconciliation detail', async ({
        page,
    }) => {
        const batchId = execFileSync(
            'php',
            [
                '-r',
                `
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                Illuminate\\Support\\Facades\\Artisan::call('acms:stage-legacy-dataset', ['--synthetic' => true]);
                $batch = App\\Models\\LegacyImportBatch::query()->sole();
                $firstUser = App\\Models\\LegacyStagedRecord::query()
                    ->where('batch_id', $batch->id)
                    ->where('legacy_source_collection', App\\Enums\\LegacySourceCollection::Users->value)
                    ->orderBy('id')
                    ->firstOrFail();
                App\\Models\\Member::factory()->create([
                    'legacy_source_dataset' => $batch->dataset_id,
                    'legacy_source_collection' => App\\Enums\\LegacySourceCollection::Users->value,
                    'legacy_source_record_ref' => $firstUser->legacy_source_record_ref,
                ]);
                echo $batch->id;
                `,
            ],
            { env: testDbEnv, stdio: ['ignore', 'pipe', 'pipe'] },
        )
            .toString('utf-8')
            .trim();

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.reconciliation.viewer@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/migration\/reconciliation$/);

        await page.goto(`/staff/migration/reconciliation/${batchId}`);

        const stage2 = page.getByTestId('stage-2-conversion-completeness');
        await expect(stage2).not.toContainText(
            'Operational provenance verified',
        );
        await expect(
            stage2.locator(
                '[data-slot="status-badge"][data-status-role="success"]',
            ),
        ).toHaveCount(0);
        await expect(stage2).toContainText('Partial provenance match');
    });
});
