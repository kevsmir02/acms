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

    test('protects in-flight member payment upload across link navigation, browser Back, logout, validation failure, success, and independently dirty replacement forms', async ({
        page,
    }) => {
        const samplePdf = Buffer.from(
            '%PDF-1.4\n%inflight-guard-test\n%%EOF\n',
            'utf-8',
        );

        execFileSync(
            'php',
            [
                '-r',
                `
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                $member = App\\Models\\Member::query()->where('last_name', 'Reyes')->firstOrFail();
                $memberUser = App\\Models\\User::query()->where('member_id', $member->id)->firstOrFail();
                $verifier = App\\Models\\User::query()->where('email', 'staff.verifier@synthetic.acms.test')->firstOrFail();
                $fy = App\\Models\\FiscalYear::query()->firstOrFail();
                $balanceDef = App\\Models\\BalanceDefinition::factory()->create(['title' => 'Synthetic Historical Arrears']);

                App\\Models\\Obligation::factory()->create([
                    'member_id' => $member->id,
                    'fiscal_year_id' => $fy->id,
                    'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
                    'original_amount_owed' => '2900.00',
                    'amount_owed' => '2900.00',
                    'status' => App\\Enums\\ObligationStatus::Active,
                ]);

                $declinedObligation = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                    'member_id' => $member->id,
                    'original_amount_owed' => '1250.00',
                    'amount_owed' => '1250.00',
                    'covered_period_label' => 'FY 2023-2024',
                    'status' => App\\Enums\\ObligationStatus::Active,
                ]);

                $declinedSubmission = App\\Models\\PaymentSubmission::factory()->declined()->create([
                    'member_id' => $member->id,
                    'created_by_user_id' => $memberUser->id,
                    'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                    'submitted_amount' => '1000.00',
                ]);
                App\\Models\\PaymentSubmissionObligation::query()->create([
                    'payment_submission_id' => $declinedSubmission->id,
                    'obligation_id' => $declinedObligation->id,
                ]);
                App\\Models\\PaymentReviewAttempt::factory()->declined()->create([
                    'payment_submission_id' => $declinedSubmission->id,
                    'attempt_number' => 1,
                    'is_current' => true,
                    'submitted_by_user_id' => $memberUser->id,
                    'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                    'submitted_amount' => '1000.00',
                    'decided_by_user_id' => $verifier->id,
                    'decline_reason' => App\\Enums\\PaymentDeclineReason::InsufficientAmount,
                    'decision_notes' => 'Short by PHP 250.00.',
                ]);

                $zeroRevisedObligation = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                    'member_id' => $member->id,
                    'original_amount_owed' => '750.00',
                    'amount_owed' => '0.00',
                    'covered_period_label' => 'FY 2022-2023',
                    'status' => App\\Enums\\ObligationStatus::Active,
                ]);
                $zeroDeclinedSubmission = App\\Models\\PaymentSubmission::factory()->declined()->create([
                    'member_id' => $member->id,
                    'created_by_user_id' => $memberUser->id,
                    'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                    'submitted_amount' => '750.00',
                ]);
                App\\Models\\PaymentSubmissionObligation::query()->create([
                    'payment_submission_id' => $zeroDeclinedSubmission->id,
                    'obligation_id' => $zeroRevisedObligation->id,
                ]);
                App\\Models\\PaymentReviewAttempt::factory()->declined()->create([
                    'payment_submission_id' => $zeroDeclinedSubmission->id,
                    'attempt_number' => 1,
                    'is_current' => true,
                    'submitted_by_user_id' => $memberUser->id,
                    'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                    'submitted_amount' => '750.00',
                    'decided_by_user_id' => $verifier->id,
                    'decline_reason' => App\\Enums\\PaymentDeclineReason::UnreadableOrWrongProof,
                    'decision_notes' => 'Legacy zero-revised declined submission.',
                ]);
                `,
            ],
            { env: testDbEnv, stdio: 'pipe' },
        );

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.getByRole('link', { name: 'My Obligations' }).click();
        await expect(page).toHaveURL(/\/obligations$/);

        await expect(page.getByText('No Payment Due')).toBeVisible();
        await expect(
            page.getByText('Legacy zero-revised declined submission.'),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Upload replacement proof' }),
        ).toHaveCount(1);
        await expect(
            page.getByRole('button', { name: 'Replace proof' }),
        ).toHaveCount(1);

        let releaseUpload: (() => void) | null = null;
        let uploadStartedResolve: (() => void) | null = null;
        let uploadStarted = new Promise<void>((resolve) => {
            uploadStartedResolve = resolve;
        });

        const armDelayedUpload = () => {
            uploadStarted = new Promise<void>((resolve) => {
                uploadStartedResolve = resolve;
            });
            releaseUpload = null;
        };

        await page.route('**/obligations/submissions', async (route) => {
            if (route.request().method() !== 'POST') {
                await route.continue();

                return;
            }

            const gate = new Promise<void>((resolve) => {
                releaseUpload = resolve;
            });
            uploadStartedResolve?.();
            await gate;

            try {
                await route.continue();
            } catch {
                return;
            }
        });

        try {
            armDelayedUpload();
            await page.getByLabel('Submitted amount (PHP)').fill('0.00');
            await page
                .getByLabel('Bank transfer date (optional)')
                .fill('2026-06-21');
            await page
                .getByLabel('Bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'delayed-invalid-slip.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });
            await expect(
                page.getByText('delayed-invalid-slip.pdf'),
            ).toBeVisible();

            await page
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await uploadStarted;

            let dialogs = 0;
            page.once('dialog', (dialog) => {
                dialogs++;
                void dialog.dismiss();
            });
            await page.getByRole('link', { name: 'My Profile' }).click();
            expect(dialogs).toBe(1);
            await expect(page).toHaveURL(/\/obligations$/);
            await expect(page.getByLabel('Submitted amount (PHP)')).toHaveValue(
                '0.00',
            );
            await expect(
                page.getByLabel('Bank transfer date (optional)'),
            ).toHaveValue('2026-06-21');
            await expect(
                page.getByText('delayed-invalid-slip.pdf'),
            ).toBeVisible();

            page.once('dialog', (dialog) => {
                dialogs++;
                void dialog.dismiss();
            });
            await page.goBack();
            await expect.poll(() => dialogs).toBe(2);
            await expect(page).toHaveURL(/\/obligations$/);
            await expect(page.getByLabel('Submitted amount (PHP)')).toHaveValue(
                '0.00',
            );
            await expect(
                page.getByText('delayed-invalid-slip.pdf'),
            ).toBeVisible();

            page.once('dialog', (dialog) => {
                dialogs++;
                void dialog.dismiss();
            });
            await page.getByRole('button', { name: 'Sign out' }).click();
            expect(dialogs).toBe(3);
            await expect(page).toHaveURL(/\/obligations$/);
            await expect(
                page.getByText('delayed-invalid-slip.pdf'),
            ).toBeVisible();

            releaseUpload?.();
            await expect(
                page.getByText(
                    'Select at least one unpaid obligation that this payment covers.',
                ),
            ).toBeVisible();

            page.once('dialog', (dialog) => {
                dialogs++;
                void dialog.dismiss();
            });
            await page.getByRole('link', { name: 'My Profile' }).click();
            expect(dialogs).toBe(4);
            await expect(page).toHaveURL(/\/obligations$/);
            await expect(page.getByLabel('Submitted amount (PHP)')).toHaveValue(
                '0.00',
            );
            await expect(
                page.getByText('delayed-invalid-slip.pdf'),
            ).toBeVisible();

            armDelayedUpload();
            await page
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await uploadStarted;

            let backDialogs = 0;
            const onBackDialog = (dialog: { accept: () => Promise<void> }) => {
                backDialogs++;
                void dialog.accept();
            };
            page.on('dialog', onBackDialog);
            await page.goBack();
            await expect.poll(() => backDialogs).toBe(1);
            await expect(page).toHaveURL(/\/profile$/);
            page.off('dialog', onBackDialog);
            releaseUpload?.();
            expect(backDialogs).toBe(1);

            await page.getByRole('link', { name: 'My Obligations' }).click();
            await expect(page).toHaveURL(/\/obligations$/);

            armDelayedUpload();
            await page.getByLabel('Submitted amount (PHP)').fill('2900.00');
            await page
                .getByLabel('Bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'delayed-cancel-nav.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });
            await page
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await uploadStarted;

            let linkDialogs = 0;
            const onLinkDialog = (dialog: { accept: () => Promise<void> }) => {
                linkDialogs++;
                void dialog.accept();
            };
            page.on('dialog', onLinkDialog);
            await page.getByRole('link', { name: 'My Profile' }).click();
            await expect(page).toHaveURL(/\/profile$/);
            page.off('dialog', onLinkDialog);
            releaseUpload?.();
            expect(linkDialogs).toBe(1);

            await page.getByRole('link', { name: 'My Obligations' }).click();
            await expect(page).toHaveURL(/\/obligations$/);

            await page
                .getByRole('button', { name: 'Upload replacement proof' })
                .first()
                .click();
            await page.getByLabel('Replacement amount (PHP)').fill('1250.00');
            await page
                .getByLabel('Replacement bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'independent-replacement-draft.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });
            await expect(
                page.getByText('independent-replacement-draft.pdf'),
            ).toBeVisible();

            armDelayedUpload();
            await page
                .locator(
                    'form:not([data-replacement-form]) input[name="obligation_ids[]"]',
                )
                .first()
                .check();
            await page.getByLabel('Submitted amount (PHP)').fill('2900.00');
            await page
                .getByLabel('Bank transfer or deposit slip file', {
                    exact: true,
                })
                .setInputFiles({
                    name: 'main-valid-slip.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });

            let mainSubmitDialogs = 0;
            const onUnexpectedDialog = (dialog: {
                dismiss: () => Promise<void>;
            }) => {
                mainSubmitDialogs++;
                void dialog.dismiss();
            };
            page.on('dialog', onUnexpectedDialog);

            await page
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await uploadStarted;

            await page.getByRole('link', { name: 'My Profile' }).click();
            expect(mainSubmitDialogs).toBe(1);
            await expect(page).toHaveURL(/\/obligations\?replace=\d+$/);

            releaseUpload?.();
            await expect(page.getByRole('status')).toContainText(
                'Your payment proof has been submitted for review.',
            );
            expect(mainSubmitDialogs).toBe(1);

            await expect(
                page.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('1250.00');
            await expect(
                page.getByText('independent-replacement-draft.pdf'),
            ).toBeVisible();

            await page.getByRole('link', { name: 'My Profile' }).click();
            expect(mainSubmitDialogs).toBe(2);
            await expect(page).toHaveURL(/\/obligations(?:\?replace=\d+)?$/);

            page.off('dialog', onUnexpectedDialog);

            let releaseReplacementUpload: (() => void) | null = null;
            let replacementUploadStartedResolve: (() => void) | null = null;
            const replacementUploadStarted = new Promise<void>((resolve) => {
                replacementUploadStartedResolve = resolve;
            });

            await page.route(
                '**/obligations/submissions/*/replace',
                async (route) => {
                    if (route.request().method() !== 'POST') {
                        await route.continue();

                        return;
                    }

                    const gate = new Promise<void>((resolve) => {
                        releaseReplacementUpload = resolve;
                    });
                    replacementUploadStartedResolve?.();
                    await gate;

                    try {
                        await route.continue();
                    } catch {
                        return;
                    }
                },
            );

            try {
                let replacementInFlightDialogs = 0;
                const onReplacementInFlightDialog = (dialog: {
                    dismiss: () => Promise<void>;
                }) => {
                    replacementInFlightDialogs++;
                    void dialog.dismiss();
                };
                page.on('dialog', onReplacementInFlightDialog);

                await page
                    .getByRole('button', { name: 'Submit replacement proof' })
                    .click();
                await replacementUploadStarted;

                await page.getByRole('link', { name: 'My Profile' }).click();
                expect(replacementInFlightDialogs).toBe(1);
                await expect(page).toHaveURL(
                    /\/obligations(?:\?replace=\d+)?$/,
                );

                releaseReplacementUpload?.();
                await expect(page.getByRole('status')).toContainText(
                    'Your replacement payment proof has been submitted for review.',
                );
                expect(replacementInFlightDialogs).toBe(1);

                page.off('dialog', onReplacementInFlightDialog);

                let postSuccessDialogs = 0;
                const trackPostSuccessDialog = (dialog: {
                    accept: () => Promise<void>;
                }) => {
                    postSuccessDialogs++;
                    void dialog.accept();
                };
                page.on('dialog', trackPostSuccessDialog);

                await page.getByRole('link', { name: 'My Profile' }).click();
                await expect(page).toHaveURL(/\/profile$/);
                expect(postSuccessDialogs).toBe(0);

                await page.getByRole('button', { name: 'Sign out' }).click();
                await expect(page).toHaveURL(/\/login$/);
                expect(postSuccessDialogs).toBe(0);
                page.off('dialog', trackPostSuccessDialog);
            } finally {
                releaseReplacementUpload?.();
                await page.unroute('**/obligations/submissions/*/replace');
            }

            await page
                .getByLabel('Sign-in email')
                .fill('member.reyes@synthetic.acms.test');
            await page.getByLabel('Password').fill('AcmsSynthetic!2026');
            await page.getByRole('button', { name: 'Sign in' }).click();
            await expect(page).toHaveURL(/\/profile$/);

            execFileSync(
                'php',
                [
                    '-r',
                    `
                    require 'vendor/autoload.php';
                    $app = require 'bootstrap/app.php';
                    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                    $member = App\\Models\\Member::query()->where('last_name', 'Reyes')->firstOrFail();
                    $balanceDef = App\\Models\\BalanceDefinition::query()->firstOrFail();
                    App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $member->id,
                        'original_amount_owed' => '450.00',
                        'amount_owed' => '450.00',
                        'covered_period_label' => 'FY 2021-2022',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);
                    `,
                ],
                { env: testDbEnv, stdio: 'pipe' },
            );

            await page.getByRole('link', { name: 'My Obligations' }).click();
            await expect(page).toHaveURL(/\/obligations$/);

            armDelayedUpload();
            await page
                .locator(
                    'form:not([data-replacement-form]) input[name="obligation_ids[]"]',
                )
                .first()
                .check();
            await page.getByLabel('Submitted amount (PHP)').fill('450.00');
            await page
                .getByLabel('Bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'delayed-logout-slip.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });
            await page
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await uploadStarted;

            let logoutDialogs = 0;
            const onLogoutDialog = (dialog: {
                accept: () => Promise<void>;
            }) => {
                logoutDialogs++;
                void dialog.accept();
            };
            page.on('dialog', onLogoutDialog);
            await page.getByRole('button', { name: 'Sign out' }).click();
            await expect(page).toHaveURL(/\/login$/);
            page.off('dialog', onLogoutDialog);
            releaseUpload?.();
            expect(logoutDialogs).toBe(1);
        } finally {
            releaseUpload?.();
            await page.unroute('**/obligations/submissions');
        }
    });

    test('preserves independently edited sibling form across delayed member submissions in both directions without losing values or selected files', async ({
        page,
    }) => {
        const samplePdf = Buffer.from(
            '%PDF-1.4\n%member-sibling-isolation-test\n%%EOF\n',
            'utf-8',
        );

        const fixture = JSON.parse(
            execFileSync(
                'php',
                [
                    '-r',
                    `
                    require 'vendor/autoload.php';
                    $app = require 'bootstrap/app.php';
                    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                    $member = App\\Models\\Member::query()->where('last_name', 'Reyes')->firstOrFail();
                    $memberUser = App\\Models\\User::query()->where('member_id', $member->id)->firstOrFail();
                    $verifier = App\\Models\\User::query()->where('email', 'staff.verifier@synthetic.acms.test')->firstOrFail();
                    $fy = App\\Models\\FiscalYear::query()->firstOrFail();
                    $balanceDef = App\\Models\\BalanceDefinition::factory()->create(['title' => 'Synthetic Sibling Isolation Balance']);

                    $obA = App\\Models\\Obligation::factory()->create([
                        'member_id' => $member->id,
                        'fiscal_year_id' => $fy->id,
                        'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
                        'original_amount_owed' => '2900.00',
                        'amount_owed' => '2900.00',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);
                    $obC = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $member->id,
                        'original_amount_owed' => '600.00',
                        'amount_owed' => '600.00',
                        'covered_period_label' => 'FY 2021-2022',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);
                    $obE = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $member->id,
                        'original_amount_owed' => '500.00',
                        'amount_owed' => '500.00',
                        'covered_period_label' => 'FY 2020-2021',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);
                    $obF = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $member->id,
                        'original_amount_owed' => '450.00',
                        'amount_owed' => '450.00',
                        'covered_period_label' => 'FY 2018-2019',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);

                    $makeDeclined = function (string $owed, string $submitted, string $period) use ($member, $memberUser, $verifier, $balanceDef): int {
                        $ob = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                            'member_id' => $member->id,
                            'original_amount_owed' => $owed,
                            'amount_owed' => $owed,
                            'covered_period_label' => $period,
                            'status' => App\\Enums\\ObligationStatus::Active,
                        ]);
                        $sub = App\\Models\\PaymentSubmission::factory()->declined()->create([
                            'member_id' => $member->id,
                            'created_by_user_id' => $memberUser->id,
                            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                            'submitted_amount' => $submitted,
                        ]);
                        App\\Models\\PaymentSubmissionObligation::query()->create([
                            'payment_submission_id' => $sub->id,
                            'obligation_id' => $ob->id,
                        ]);
                        App\\Models\\PaymentReviewAttempt::factory()->declined()->create([
                            'payment_submission_id' => $sub->id,
                            'attempt_number' => 1,
                            'is_current' => true,
                            'submitted_by_user_id' => $memberUser->id,
                            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                            'submitted_amount' => $submitted,
                            'decided_by_user_id' => $verifier->id,
                            'decline_reason' => App\\Enums\\PaymentDeclineReason::InsufficientAmount,
                            'decision_notes' => 'Needs replacement.',
                        ]);

                        return $sub->id;
                    };

                    $sub1 = $makeDeclined('1250.00', '1000.00', 'FY 2023-2024');
                    $sub2 = $makeDeclined('800.00', '700.00', 'FY 2022-2023');
                    $sub3 = $makeDeclined('950.00', '900.00', 'FY 2019-2020');

                    echo json_encode([
                        'obA' => (string) $obA->id,
                        'obC' => (string) $obC->id,
                        'obE' => (string) $obE->id,
                        'sub1' => (string) $sub1,
                        'sub2' => (string) $sub2,
                        'sub3' => (string) $sub3,
                    ]);
                    `,
                ],
                { env: testDbEnv, stdio: ['ignore', 'pipe', 'pipe'] },
            )
                .toString('utf-8')
                .trim(),
        ) as {
            obA: string;
            obC: string;
            obE: string;
            sub1: string;
            sub2: string;
            sub3: string;
        };

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.getByRole('link', { name: 'My Obligations' }).click();
        await expect(page).toHaveURL(/\/obligations$/);

        let releaseMain: (() => void) | null = null;
        let mainStartedResolve: (() => void) | null = null;
        let mainStarted = new Promise<void>((resolve) => {
            mainStartedResolve = resolve;
        });
        const armMainDelay = () => {
            releaseMain = null;
            mainStarted = new Promise<void>((resolve) => {
                mainStartedResolve = resolve;
            });
        };

        let releaseReplace: (() => void) | null = null;
        let replaceStartedResolve: (() => void) | null = null;
        let replaceStarted = new Promise<void>((resolve) => {
            replaceStartedResolve = resolve;
        });
        const armReplaceDelay = () => {
            releaseReplace = null;
            replaceStarted = new Promise<void>((resolve) => {
                replaceStartedResolve = resolve;
            });
        };

        await page.route('**/obligations/submissions', async (route) => {
            if (route.request().method() !== 'POST') {
                await route.continue();

                return;
            }

            const gate = new Promise<void>((resolve) => {
                releaseMain = resolve;
            });
            mainStartedResolve?.();
            await gate;

            try {
                await route.continue();
            } catch {
                return;
            }
        });

        await page.route(
            '**/obligations/submissions/*/replace',
            async (route) => {
                if (route.request().method() !== 'POST') {
                    await route.continue();

                    return;
                }

                const gate = new Promise<void>((resolve) => {
                    releaseReplace = resolve;
                });
                replaceStartedResolve?.();
                await gate;

                try {
                    await route.continue();
                } catch {
                    return;
                }
            },
        );

        const mainForm = page.locator('form:not([data-replacement-form])');
        const mainAmount = mainForm.getByLabel('Submitted amount (PHP)');
        const mainDate = mainForm.getByLabel('Bank transfer date (optional)');
        const mainFile = mainForm.getByLabel(
            'Bank transfer or deposit slip file',
            { exact: true },
        );

        try {
            armMainDelay();
            await mainForm
                .locator(
                    `input[name="obligation_ids[]"][value="${fixture.obA}"]`,
                )
                .check();
            await mainAmount.fill('2900.00');
            await mainDate.fill('2026-07-01');
            await mainFile.setInputFiles({
                name: 'member-main-1.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });
            await expect(mainForm.getByText('member-main-1.pdf')).toBeVisible();

            await mainForm
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await mainStarted;

            await page
                .locator(`[data-replace-trigger="${fixture.sub1}"]`)
                .click();
            const repForm1 = page.locator(`#replacement-form-${fixture.sub1}`);
            await expect(repForm1).toBeVisible();
            await repForm1
                .getByLabel('Replacement amount (PHP)')
                .fill('1250.00');
            await repForm1
                .getByLabel('Replacement transfer date (optional)')
                .fill('2026-07-02');
            await repForm1
                .getByLabel('Replacement bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'member-rep-pending-dirty.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });
            await expect(
                repForm1.getByText('member-rep-pending-dirty.pdf'),
            ).toBeVisible();

            releaseMain?.();
            await expect(page.getByRole('status')).toContainText(
                'Your payment proof has been submitted for review.',
            );

            await expect(mainAmount).toHaveValue('');
            await expect(mainDate).toHaveValue('');
            await expect(mainForm.getByText('member-main-1.pdf')).toHaveCount(
                0,
            );
            await expect(mainForm.getByText('No file selected')).toBeVisible();
            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obA}"]`,
                ),
            ).toHaveCount(0);

            await expect(repForm1).toBeVisible();
            await expect(
                repForm1.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('1250.00');
            await expect(
                repForm1.getByLabel('Replacement transfer date (optional)'),
            ).toHaveValue('2026-07-02');
            await expect(
                repForm1.getByText('member-rep-pending-dirty.pdf'),
            ).toBeVisible();

            let guardDialogs = 0;
            page.once('dialog', (dialog) => {
                guardDialogs++;
                void dialog.dismiss();
            });
            await page.getByRole('link', { name: 'My Profile' }).click();
            expect(guardDialogs).toBe(1);
            await expect(page).toHaveURL(/\/obligations(?:\?replace=\d+)?$/);
            await expect(
                repForm1.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('1250.00');
            await expect(
                repForm1.getByText('member-rep-pending-dirty.pdf'),
            ).toBeVisible();

            armReplaceDelay();
            await repForm1
                .getByRole('button', { name: 'Submit replacement proof' })
                .click();
            await replaceStarted;

            await mainForm
                .locator(
                    `input[name="obligation_ids[]"][value="${fixture.obC}"]`,
                )
                .check();
            await mainAmount.fill('600.00');
            await mainDate.fill('2026-07-03');
            await mainFile.setInputFiles({
                name: 'member-main-pending-dirty.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });
            await expect(
                mainForm.getByText('member-main-pending-dirty.pdf'),
            ).toBeVisible();

            releaseReplace?.();
            await expect(page.getByRole('status')).toContainText(
                'Your replacement payment proof has been submitted for review.',
            );

            await expect(repForm1).toHaveCount(0);
            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obC}"]`,
                ),
            ).toBeChecked();
            await expect(mainAmount).toHaveValue('600.00');
            await expect(mainDate).toHaveValue('2026-07-03');
            await expect(
                mainForm.getByText('member-main-pending-dirty.pdf'),
            ).toBeVisible();

            page.once('dialog', (dialog) => {
                guardDialogs++;
                void dialog.dismiss();
            });
            await page.getByRole('link', { name: 'My Profile' }).click();
            expect(guardDialogs).toBe(2);
            await expect(mainAmount).toHaveValue('600.00');
            await expect(
                mainForm.getByText('member-main-pending-dirty.pdf'),
            ).toBeVisible();

            await page
                .locator(`[data-replace-trigger="${fixture.sub2}"]`)
                .click();
            const repForm2 = page.locator(`#replacement-form-${fixture.sub2}`);
            await expect(repForm2).toBeVisible();

            armReplaceDelay();
            await repForm2.getByLabel('Replacement amount (PHP)').fill('0.00');
            await repForm2
                .getByLabel('Replacement bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'member-rep-fail.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });
            await repForm2
                .getByRole('button', { name: 'Submit replacement proof' })
                .click();
            await replaceStarted;
            releaseReplace?.();

            await expect(
                repForm2.getByText(
                    'Please review and correct the highlighted replacement proof fields.',
                ),
            ).toBeVisible();
            await expect(
                repForm2.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('0.00');
            await expect(
                repForm2.getByText('member-rep-fail.pdf'),
            ).toBeVisible();
            await expect(mainAmount).toHaveValue('600.00');
            await expect(
                mainForm.getByText('member-main-pending-dirty.pdf'),
            ).toBeVisible();

            armReplaceDelay();
            await repForm2
                .getByLabel('Replacement amount (PHP)')
                .fill('800.00');
            await repForm2
                .getByLabel('Replacement transfer date (optional)')
                .fill('2026-07-04');
            await repForm2
                .getByRole('button', { name: 'Submit replacement proof' })
                .click();
            await replaceStarted;
            releaseReplace?.();

            await expect(repForm2).toHaveCount(0);
            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obC}"]`,
                ),
            ).toBeChecked();
            await expect(mainAmount).toHaveValue('600.00');
            await expect(mainDate).toHaveValue('2026-07-03');
            await expect(
                mainForm.getByText('member-main-pending-dirty.pdf'),
            ).toBeVisible();

            armMainDelay();
            await mainAmount.fill('0.00');
            await mainForm
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await mainStarted;
            releaseMain?.();

            await expect(
                mainForm.getByText(
                    'Please review and correct the highlighted payment submission fields.',
                ),
            ).toBeVisible();
            await expect(mainAmount).toHaveValue('0.00');
            await expect(mainDate).toHaveValue('2026-07-03');
            await expect(
                mainForm.getByText('member-main-pending-dirty.pdf'),
            ).toBeVisible();

            await page
                .locator(`[data-replace-trigger="${fixture.sub3}"]`)
                .click();
            const repForm3 = page.locator(`#replacement-form-${fixture.sub3}`);
            await expect(repForm3).toBeVisible();
            await repForm3
                .getByLabel('Replacement amount (PHP)')
                .fill('950.00');
            await repForm3
                .getByLabel('Replacement transfer date (optional)')
                .fill('2026-07-05');
            await repForm3
                .getByLabel('Replacement bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'member-rep-pre-dirty.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });

            armMainDelay();
            await mainAmount.fill('600.00');
            await mainForm
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await mainStarted;
            releaseMain?.();

            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obC}"]`,
                ),
            ).toHaveCount(0);
            await expect(mainAmount).toHaveValue('');
            await expect(mainDate).toHaveValue('');
            await expect(mainForm.getByText('No file selected')).toBeVisible();

            await expect(repForm3).toBeVisible();
            await expect(
                repForm3.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('950.00');
            await expect(
                repForm3.getByLabel('Replacement transfer date (optional)'),
            ).toHaveValue('2026-07-05');
            await expect(
                repForm3.getByText('member-rep-pre-dirty.pdf'),
            ).toBeVisible();

            armReplaceDelay();
            await repForm3
                .getByRole('button', { name: 'Submit replacement proof' })
                .click();
            await replaceStarted;
            releaseReplace?.();

            await expect(repForm3).toHaveCount(0);

            let cleanDialogs = 0;
            const onCleanDialog = (dialog: { accept: () => Promise<void> }) => {
                cleanDialogs++;
                void dialog.accept();
            };
            page.on('dialog', onCleanDialog);
            await page.getByRole('link', { name: 'My Profile' }).click();
            await expect(page).toHaveURL(/\/profile$/);
            expect(cleanDialogs).toBe(0);

            await page.getByRole('link', { name: 'My Obligations' }).click();
            await expect(page).toHaveURL(/\/obligations$/);

            armMainDelay();
            await mainForm
                .locator(
                    `input[name="obligation_ids[]"][value="${fixture.obE}"]`,
                )
                .check();
            await mainAmount.fill('500.00');
            await mainDate.fill('2026-07-06');
            await mainFile.setInputFiles({
                name: 'member-main-clean-sibling.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });
            await mainForm
                .getByRole('button', { name: 'Submit payment proof' })
                .click();
            await mainStarted;
            releaseMain?.();

            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obE}"]`,
                ),
            ).toHaveCount(0);
            await expect(mainAmount).toHaveValue('');
            await expect(mainDate).toHaveValue('');
            await expect(mainForm.getByText('No file selected')).toBeVisible();
            await page.getByRole('link', { name: 'My Profile' }).click();
            await expect(page).toHaveURL(/\/profile$/);
            expect(cleanDialogs).toBe(0);
            page.off('dialog', onCleanDialog);
        } finally {
            releaseMain?.();
            releaseReplace?.();
            await page.unroute('**/obligations/submissions');
            await page.unroute('**/obligations/submissions/*/replace');
        }
    });

    test('preserves independently edited sibling form across delayed staff submissions in both directions and resets drafts on member change', async ({
        page,
    }) => {
        const samplePdf = Buffer.from(
            '%PDF-1.4\n%staff-sibling-isolation-test\n%%EOF\n',
            'utf-8',
        );

        const fixture = JSON.parse(
            execFileSync(
                'php',
                [
                    '-r',
                    `
                    require 'vendor/autoload.php';
                    $app = require 'bootstrap/app.php';
                    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
                    $member = App\\Models\\Member::query()->where('last_name', 'Reyes')->firstOrFail();
                    $otherMember = App\\Models\\Member::query()->where('id', '!=', $member->id)->orderBy('id')->firstOrFail();
                    $memberUser = App\\Models\\User::query()->where('member_id', $member->id)->firstOrFail();
                    $verifier = App\\Models\\User::query()->where('email', 'staff.verifier@synthetic.acms.test')->firstOrFail();
                    $fy = App\\Models\\FiscalYear::query()->firstOrFail();
                    $balanceDef = App\\Models\\BalanceDefinition::factory()->create(['title' => 'Synthetic Staff Sibling Isolation Balance']);

                    App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $otherMember->id,
                        'original_amount_owed' => '300.00',
                        'amount_owed' => '300.00',
                        'covered_period_label' => 'FY 2024-2025',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);

                    $obA = App\\Models\\Obligation::factory()->create([
                        'member_id' => $member->id,
                        'fiscal_year_id' => $fy->id,
                        'obligation_kind' => App\\Enums\\ObligationKind::AnnualDues,
                        'original_amount_owed' => '2900.00',
                        'amount_owed' => '2900.00',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);
                    $obC = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $member->id,
                        'original_amount_owed' => '600.00',
                        'amount_owed' => '600.00',
                        'covered_period_label' => 'FY 2021-2022',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);
                    $obE = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $member->id,
                        'original_amount_owed' => '500.00',
                        'amount_owed' => '500.00',
                        'covered_period_label' => 'FY 2020-2021',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);
                    $obF = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                        'member_id' => $member->id,
                        'original_amount_owed' => '450.00',
                        'amount_owed' => '450.00',
                        'covered_period_label' => 'FY 2018-2019',
                        'status' => App\\Enums\\ObligationStatus::Active,
                    ]);

                    $makeDeclined = function (string $owed, string $submitted, string $period) use ($member, $memberUser, $verifier, $balanceDef): int {
                        $ob = App\\Models\\Obligation::factory()->historicalBalance($balanceDef)->create([
                            'member_id' => $member->id,
                            'original_amount_owed' => $owed,
                            'amount_owed' => $owed,
                            'covered_period_label' => $period,
                            'status' => App\\Enums\\ObligationStatus::Active,
                        ]);
                        $sub = App\\Models\\PaymentSubmission::factory()->declined()->create([
                            'member_id' => $member->id,
                            'created_by_user_id' => $memberUser->id,
                            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                            'submitted_amount' => $submitted,
                        ]);
                        App\\Models\\PaymentSubmissionObligation::query()->create([
                            'payment_submission_id' => $sub->id,
                            'obligation_id' => $ob->id,
                        ]);
                        App\\Models\\PaymentReviewAttempt::factory()->declined()->create([
                            'payment_submission_id' => $sub->id,
                            'attempt_number' => 1,
                            'is_current' => true,
                            'submitted_by_user_id' => $memberUser->id,
                            'submitted_by_role' => App\\Enums\\PaymentSubmitterRole::Member,
                            'submitted_amount' => $submitted,
                            'decided_by_user_id' => $verifier->id,
                            'decline_reason' => App\\Enums\\PaymentDeclineReason::InsufficientAmount,
                            'decision_notes' => 'Staff replacement required.',
                        ]);

                        return $sub->id;
                    };

                    $sub1 = $makeDeclined('1250.00', '1000.00', 'FY 2023-2024');
                    $sub2 = $makeDeclined('800.00', '700.00', 'FY 2022-2023');
                    $sub3 = $makeDeclined('950.00', '900.00', 'FY 2019-2020');

                    echo json_encode([
                        'memberId' => (string) $member->id,
                        'otherMemberId' => (string) $otherMember->id,
                        'otherMemberLastName' => $otherMember->last_name,
                        'obA' => (string) $obA->id,
                        'obC' => (string) $obC->id,
                        'obE' => (string) $obE->id,
                        'obF' => (string) $obF->id,
                        'sub1' => (string) $sub1,
                        'sub2' => (string) $sub2,
                        'sub3' => (string) $sub3,
                    ]);
                    `,
                ],
                { env: testDbEnv, stdio: ['ignore', 'pipe', 'pipe'] },
            )
                .toString('utf-8')
                .trim(),
        ) as {
            memberId: string;
            otherMemberId: string;
            otherMemberLastName: string;
            obA: string;
            obC: string;
            obE: string;
            obF: string;
            sub1: string;
            sub2: string;
            sub3: string;
        };

        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.onbehalf@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/payment-submissions$/);

        await page.goto(
            `/staff/finance/payment-submissions?member=${fixture.memberId}`,
        );

        let releaseMain: (() => void) | null = null;
        let mainStartedResolve: (() => void) | null = null;
        let mainStarted = new Promise<void>((resolve) => {
            mainStartedResolve = resolve;
        });
        const armMainDelay = () => {
            releaseMain = null;
            mainStarted = new Promise<void>((resolve) => {
                mainStartedResolve = resolve;
            });
        };

        let releaseReplace: (() => void) | null = null;
        let replaceStartedResolve: (() => void) | null = null;
        let replaceStarted = new Promise<void>((resolve) => {
            replaceStartedResolve = resolve;
        });
        const armReplaceDelay = () => {
            releaseReplace = null;
            replaceStarted = new Promise<void>((resolve) => {
                replaceStartedResolve = resolve;
            });
        };

        await page.route(
            '**/staff/finance/members/*/payment-submissions',
            async (route) => {
                if (route.request().method() !== 'POST') {
                    await route.continue();

                    return;
                }

                const gate = new Promise<void>((resolve) => {
                    releaseMain = resolve;
                });
                mainStartedResolve?.();
                await gate;

                try {
                    await route.continue();
                } catch {
                    return;
                }
            },
        );

        await page.route(
            '**/staff/finance/payment-submissions/*/replace',
            async (route) => {
                if (route.request().method() !== 'POST') {
                    await route.continue();

                    return;
                }

                const gate = new Promise<void>((resolve) => {
                    releaseReplace = resolve;
                });
                replaceStartedResolve?.();
                await gate;

                try {
                    await route.continue();
                } catch {
                    return;
                }
            },
        );

        const mainForm = page.locator('form:not([data-replacement-form])');
        const mainAmount = mainForm.getByLabel('Submitted amount (PHP)');
        const mainDate = mainForm.getByLabel('Bank transfer date (optional)');
        const mainFile = mainForm.getByLabel(
            'Bank transfer or deposit slip file',
            { exact: true },
        );

        try {
            armMainDelay();
            await mainForm
                .locator(
                    `input[name="obligation_ids[]"][value="${fixture.obA}"]`,
                )
                .check();
            await mainAmount.fill('2900.00');
            await mainDate.fill('2026-07-11');
            await mainFile.setInputFiles({
                name: 'staff-main-1.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });

            await mainForm
                .getByRole('button', { name: 'Submit payment proof on behalf' })
                .click();
            await mainStarted;

            await page
                .locator(`[data-declined-guidance-item="${fixture.sub1}"]`)
                .getByRole('button', {
                    name: 'Upload replacement proof on behalf',
                })
                .click();
            const repForm1 = page.locator(`#replacement-form-${fixture.sub1}`);
            await expect(repForm1).toBeVisible();
            await repForm1
                .getByLabel('Replacement amount (PHP)')
                .fill('1250.00');
            await repForm1
                .getByLabel('Replacement transfer date (optional)')
                .fill('2026-07-12');
            await repForm1
                .getByLabel('Replacement bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'staff-rep-pending-dirty.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });

            releaseMain?.();
            await expect(page.getByRole('status')).toContainText(
                'Payment proof has been submitted on behalf of the member for review.',
            );

            await expect(mainAmount).toHaveValue('');
            await expect(mainDate).toHaveValue('');
            await expect(mainForm.getByText('staff-main-1.pdf')).toHaveCount(0);
            await expect(mainForm.getByText('No file selected')).toBeVisible();
            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obA}"]`,
                ),
            ).toHaveCount(0);

            await expect(repForm1).toBeVisible();
            await expect(
                repForm1.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('1250.00');
            await expect(
                repForm1.getByLabel('Replacement transfer date (optional)'),
            ).toHaveValue('2026-07-12');
            await expect(
                repForm1.getByText('staff-rep-pending-dirty.pdf'),
            ).toBeVisible();

            let guardDialogs = 0;
            page.once('dialog', (dialog) => {
                guardDialogs++;
                void dialog.dismiss();
            });
            await page.getByRole('button', { name: 'Sign out' }).click();
            expect(guardDialogs).toBe(1);
            await expect(
                repForm1.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('1250.00');
            await expect(
                repForm1.getByText('staff-rep-pending-dirty.pdf'),
            ).toBeVisible();

            armReplaceDelay();
            await repForm1
                .getByRole('button', {
                    name: 'Submit replacement proof on behalf',
                })
                .click();
            await replaceStarted;

            await mainForm
                .locator(
                    `input[name="obligation_ids[]"][value="${fixture.obC}"]`,
                )
                .check();
            await mainAmount.fill('600.00');
            await mainDate.fill('2026-07-13');
            await mainFile.setInputFiles({
                name: 'staff-main-pending-dirty.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });

            releaseReplace?.();
            await expect(page.getByRole('status')).toContainText(
                'Replacement payment proof has been submitted on behalf of the member for review.',
            );

            await expect(repForm1).toHaveCount(0);
            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obC}"]`,
                ),
            ).toBeChecked();
            await expect(mainAmount).toHaveValue('600.00');
            await expect(mainDate).toHaveValue('2026-07-13');
            await expect(
                mainForm.getByText('staff-main-pending-dirty.pdf'),
            ).toBeVisible();

            page.once('dialog', (dialog) => {
                guardDialogs++;
                void dialog.dismiss();
            });
            await page.getByRole('button', { name: 'Sign out' }).click();
            expect(guardDialogs).toBe(2);
            await expect(mainAmount).toHaveValue('600.00');
            await expect(
                mainForm.getByText('staff-main-pending-dirty.pdf'),
            ).toBeVisible();

            await page
                .locator(`[data-declined-guidance-item="${fixture.sub2}"]`)
                .getByRole('button', {
                    name: 'Upload replacement proof on behalf',
                })
                .click();
            const repForm2 = page.locator(`#replacement-form-${fixture.sub2}`);
            await expect(repForm2).toBeVisible();

            armReplaceDelay();
            await repForm2.getByLabel('Replacement amount (PHP)').fill('0.00');
            await repForm2
                .getByLabel('Replacement bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'staff-rep-fail.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });
            await repForm2
                .getByRole('button', {
                    name: 'Submit replacement proof on behalf',
                })
                .click();
            await replaceStarted;
            releaseReplace?.();

            await expect(
                repForm2.getByText(
                    'Please review and correct the highlighted replacement proof fields.',
                ),
            ).toBeVisible();
            await expect(
                repForm2.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('0.00');
            await expect(
                repForm2.getByText('staff-rep-fail.pdf'),
            ).toBeVisible();
            await expect(mainAmount).toHaveValue('600.00');
            await expect(
                mainForm.getByText('staff-main-pending-dirty.pdf'),
            ).toBeVisible();

            armReplaceDelay();
            await repForm2
                .getByLabel('Replacement amount (PHP)')
                .fill('800.00');
            await repForm2
                .getByLabel('Replacement transfer date (optional)')
                .fill('2026-07-14');
            await repForm2
                .getByRole('button', {
                    name: 'Submit replacement proof on behalf',
                })
                .click();
            await replaceStarted;
            releaseReplace?.();

            await expect(repForm2).toHaveCount(0);
            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obC}"]`,
                ),
            ).toBeChecked();
            await expect(mainAmount).toHaveValue('600.00');
            await expect(mainDate).toHaveValue('2026-07-13');
            await expect(
                mainForm.getByText('staff-main-pending-dirty.pdf'),
            ).toBeVisible();

            armMainDelay();
            await mainAmount.fill('0.00');
            await mainForm
                .getByRole('button', { name: 'Submit payment proof on behalf' })
                .click();
            await mainStarted;
            releaseMain?.();

            await expect(
                mainForm.getByText(
                    'Please review and correct the highlighted payment submission fields.',
                ),
            ).toBeVisible();
            await expect(mainAmount).toHaveValue('0.00');
            await expect(mainDate).toHaveValue('2026-07-13');
            await expect(
                mainForm.getByText('staff-main-pending-dirty.pdf'),
            ).toBeVisible();

            await page
                .locator(`[data-declined-guidance-item="${fixture.sub3}"]`)
                .getByRole('button', {
                    name: 'Upload replacement proof on behalf',
                })
                .click();
            const repForm3 = page.locator(`#replacement-form-${fixture.sub3}`);
            await expect(repForm3).toBeVisible();
            await repForm3
                .getByLabel('Replacement amount (PHP)')
                .fill('950.00');
            await repForm3
                .getByLabel('Replacement transfer date (optional)')
                .fill('2026-07-15');
            await repForm3
                .getByLabel('Replacement bank transfer or deposit slip file')
                .setInputFiles({
                    name: 'staff-rep-pre-dirty.pdf',
                    mimeType: 'application/pdf',
                    buffer: samplePdf,
                });

            armMainDelay();
            await mainAmount.fill('600.00');
            await mainForm
                .getByRole('button', { name: 'Submit payment proof on behalf' })
                .click();
            await mainStarted;
            releaseMain?.();

            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obC}"]`,
                ),
            ).toHaveCount(0);
            await expect(mainAmount).toHaveValue('');
            await expect(mainDate).toHaveValue('');
            await expect(mainForm.getByText('No file selected')).toBeVisible();

            await expect(repForm3).toBeVisible();
            await expect(
                repForm3.getByLabel('Replacement amount (PHP)'),
            ).toHaveValue('950.00');
            await expect(
                repForm3.getByLabel('Replacement transfer date (optional)'),
            ).toHaveValue('2026-07-15');
            await expect(
                repForm3.getByText('staff-rep-pre-dirty.pdf'),
            ).toBeVisible();

            armReplaceDelay();
            await repForm3
                .getByRole('button', {
                    name: 'Submit replacement proof on behalf',
                })
                .click();
            await replaceStarted;
            releaseReplace?.();

            await expect(repForm3).toHaveCount(0);

            armMainDelay();
            await mainForm
                .locator(
                    `input[name="obligation_ids[]"][value="${fixture.obE}"]`,
                )
                .check();
            await mainAmount.fill('500.00');
            await mainFile.setInputFiles({
                name: 'staff-main-clean-sibling.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });
            await mainForm
                .getByRole('button', { name: 'Submit payment proof on behalf' })
                .click();
            await mainStarted;
            releaseMain?.();

            await expect(
                mainForm.locator(
                    `input[name="obligation_ids[]"][value="${fixture.obE}"]`,
                ),
            ).toHaveCount(0);
            await expect(mainAmount).toHaveValue('');
            await expect(mainForm.getByText('No file selected')).toBeVisible();

            await mainForm
                .locator(
                    `input[name="obligation_ids[]"][value="${fixture.obF}"]`,
                )
                .check();
            await mainAmount.fill('450.00');
            await mainDate.fill('2026-07-20');
            await mainFile.setInputFiles({
                name: 'stale-member-draft.pdf',
                mimeType: 'application/pdf',
                buffer: samplePdf,
            });
            await expect(
                mainForm.getByText('stale-member-draft.pdf'),
            ).toBeVisible();

            let switchDialogs = 0;
            page.once('dialog', (dialog) => {
                switchDialogs++;
                void dialog.accept();
            });
            await page.getByRole('combobox', { name: 'Member' }).click();
            await page
                .getByPlaceholder('Search by name, PMA number, or PRC number…')
                .fill(fixture.otherMemberLastName);
            await page.keyboard.press('Enter');

            expect(switchDialogs).toBe(1);
            await expect(page).toHaveURL(
                new RegExp(
                    `/staff/finance/payment-submissions\\?member=${fixture.otherMemberId}$`,
                ),
            );
            await expect(mainAmount).toHaveValue('');
            await expect(mainDate).toHaveValue('');
            await expect(
                mainForm.getByText('stale-member-draft.pdf'),
            ).toHaveCount(0);
            await expect(mainForm.getByText('No file selected')).toBeVisible();

            let cleanSignOutDialogs = 0;
            const onCleanSignOut = (dialog: {
                accept: () => Promise<void>;
            }) => {
                cleanSignOutDialogs++;
                void dialog.accept();
            };
            page.on('dialog', onCleanSignOut);
            await page.getByRole('button', { name: 'Sign out' }).click();
            await expect(page).toHaveURL(/\/login$/);
            expect(cleanSignOutDialogs).toBe(0);
            page.off('dialog', onCleanSignOut);
        } finally {
            releaseMain?.();
            releaseReplace?.();
            await page.unroute(
                '**/staff/finance/members/*/payment-submissions',
            );
            await page.unroute(
                '**/staff/finance/payment-submissions/*/replace',
            );
        }
    });
});
