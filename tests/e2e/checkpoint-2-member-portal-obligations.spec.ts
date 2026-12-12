import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { expect, test } from '@playwright/test';
import { buildTestDatabaseEnv } from './support/test-db-env';

const testDbEnv: NodeJS.ProcessEnv = {
    ...process.env,
    ...buildTestDatabaseEnv(),
};

const proofStorageDir = path.resolve(
    process.cwd(),
    'storage/app/private/payment-proofs',
);

function runTinker(code: string): string {
    return execFileSync('php', ['artisan', 'tinker', '--execute', code], {
        env: testDbEnv,
        encoding: 'utf-8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

function snapshotProofFiles(): Set<string> {
    if (!fs.existsSync(proofStorageDir)) {
        return new Set();
    }

    return new Set(fs.readdirSync(proofStorageDir));
}

function cleanupNewProofFiles(before: Set<string>): void {
    if (!fs.existsSync(proofStorageDir)) {
        return;
    }

    for (const file of fs.readdirSync(proofStorageDir)) {
        if (!before.has(file)) {
            fs.rmSync(path.join(proofStorageDir, file), { force: true });
        }
    }
}

test.describe('Checkpoint 2 Member Portal shell and ledger-first Member Obligations', () => {
    let existingProofFiles = new Set<string>();

    test.beforeEach(() => {
        existingProofFiles = snapshotProofFiles();
    });

    test.afterEach(() => {
        cleanupNewProofFiles(existingProofFiles);
        execFileSync(
            'php',
            ['artisan', 'acms:prepare-test-database', '--seed-synthetic'],
            {
                env: testDbEnv,
                stdio: 'pipe',
            },
        );
    });

    test('renders responsive Member Portal shell across desktop, laptop, and mobile with dual-role Staff Workspace link', async ({
        page,
    }) => {
        runTinker(
            'App\\Models\\User::query()->where("email", "member.santos@synthetic.acms.test")->firstOrFail()->grantPermission(App\\Enums\\Permission::VerifyPayments);',
        );

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.santos@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.goto('/obligations');
        await expect(page).toHaveURL(/\/obligations$/);

        for (const viewport of [
            { width: 1920, height: 1080 },
            { width: 1440, height: 900 },
            { width: 1280, height: 800 },
        ]) {
            await page.setViewportSize(viewport);
            const overflow = await page.evaluate(
                () => document.documentElement.scrollWidth > window.innerWidth,
            );
            expect(overflow).toBe(false);

            const desktopNav = page.getByRole('navigation', {
                name: 'Primary navigation',
            });
            await expect(
                desktopNav.getByRole('link', { name: 'My Obligations' }),
            ).toHaveAttribute('aria-current', 'page');

            const staffWorkspaceLink = page.getByRole('link', {
                name: 'Staff Workspace',
            });
            await expect(staffWorkspaceLink).toBeVisible();
            await expect(staffWorkspaceLink).toHaveAttribute(
                'href',
                '/staff/finance/verifications',
            );
        }

        await page.setViewportSize({ width: 390, height: 844 });
        const mobileOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(mobileOverflow).toBe(false);

        const menuButton = page.getByRole('button', {
            name: 'Open navigation menu',
        });
        await expect(menuButton).toBeVisible();
        const menuBox = await menuButton.boundingBox();
        expect(menuBox).not.toBeNull();
        expect(menuBox!.height).toBeGreaterThanOrEqual(44);
        expect(menuBox!.width).toBeGreaterThanOrEqual(44);

        await menuButton.click();
        const drawerNav = page.getByRole('navigation', {
            name: 'Primary navigation',
        });
        const profileDrawerLink = drawerNav.getByRole('link', {
            name: 'My Profile',
        });
        const obligationsDrawerLink = drawerNav.getByRole('link', {
            name: 'My Obligations',
        });
        const staffDrawerLink = drawerNav.getByRole('link', {
            name: 'Staff Workspace',
        });

        for (const link of [
            profileDrawerLink,
            obligationsDrawerLink,
            staffDrawerLink,
        ]) {
            await expect(link).toBeVisible();
            const box = await link.boundingBox();
            expect(box).not.toBeNull();
            expect(box!.height).toBeGreaterThanOrEqual(44);
        }

        await page.keyboard.press('Escape');
        await expect(drawerNav).toBeHidden();
        await expect(menuButton).toBeFocused();

        await page.setViewportSize({ width: 1280, height: 800 });
        await page.getByRole('link', { name: 'Staff Workspace' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        const forbiddenRoster = await page.goto('/staff/members');
        expect(forbiddenRoster?.status()).toBe(403);
    });

    test('orders ledger before submission form, supports multiple concurrent declined submissions with URL sync and dirty/focus guards, and enforces validation ergonomics', async ({
        page,
    }) => {
        const seededIdsRaw = runTinker(
            [
                '$user = App\\Models\\User::query()->where("email", "member.reyes@synthetic.acms.test")->firstOrFail();',
                '$member = $user->member;',
                '$fy2023 = App\\Models\\FiscalYear::factory()->forStartYear(2023)->create(["label" => "FY 2023-2024"]);',
                '$fy2024 = App\\Models\\FiscalYear::factory()->forStartYear(2024)->create(["label" => "FY 2024-2025"]);',
                '$fy2025 = App\\Models\\FiscalYear::query()->where("label", "FY 2025-2026")->firstOrFail();',
                '$sched23 = App\\Models\\FeeSchedule::factory()->create(["name" => "Annual Dues FY 2023-2024", "fiscal_year_id" => $fy2023->id, "nominal_total" => "2200.00"]);',
                '$sched24 = App\\Models\\FeeSchedule::factory()->create(["name" => "Annual Dues FY 2024-2025", "fiscal_year_id" => $fy2024->id, "nominal_total" => "2500.00"]);',
                '$sched25 = App\\Models\\FeeSchedule::query()->where("fiscal_year_id", $fy2025->id)->firstOrFail();',
                '$paidOb = App\\Models\\Obligation::factory()->create(["member_id" => $member->id, "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues, "fiscal_year_id" => $fy2023->id, "fee_schedule_id" => $sched23->id, "original_amount_owed" => "2200.00", "amount_owed" => "2200.00", "original_schedule_snapshot" => ["feeScheduleId" => (string) $sched23->id, "name" => "Annual Dues FY 2023-2024", "description" => null, "kind" => "annual_dues", "fiscalYearId" => (string) $fy2023->id, "fiscalYearLabel" => "FY 2023-2024", "membershipClassificationId" => null, "membershipClassificationName" => null, "nominalTotal" => "2200.00"], "status" => App\\Enums\\ObligationStatus::Active]);',
                '$paidSub = App\\Models\\PaymentSubmission::factory()->confirmed()->create(["member_id" => $member->id, "created_by_user_id" => $user->id, "submitted_amount" => "2200.00"]);',
                'App\\Models\\PaymentSubmissionObligation::create(["payment_submission_id" => $paidSub->id, "obligation_id" => $paidOb->id]);',
                'App\\Models\\PaymentReviewAttempt::factory()->approved()->create(["payment_submission_id" => $paidSub->id, "submitted_by_user_id" => $user->id, "submitted_amount" => "2200.00", "claimed_obligations_snapshot" => [["obligationId" => (string) $paidOb->id, "title" => "Annual Dues FY 2023-2024", "obligationKind" => "annual_dues", "fiscalYearLabel" => "FY 2023-2024", "coveredPeriodLabel" => null, "amountOwed" => "2200.00"]]]);',
                '$confirmedPayment = App\\Models\\ConfirmedPayment::create(["member_id" => $member->id, "payment_submission_id" => $paidSub->id, "confirmed_amount" => "2200.00", "approved_by_user_id" => $user->id, "approved_at" => now()->utc()]);',
                'App\\Models\\PaymentAllocation::create(["confirmed_payment_id" => $confirmedPayment->id, "obligation_id" => $paidOb->id, "allocated_amount" => "2200.00"]);',
                '$decOb1 = App\\Models\\Obligation::factory()->create(["member_id" => $member->id, "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues, "fiscal_year_id" => $fy2024->id, "fee_schedule_id" => $sched24->id, "original_amount_owed" => "2500.00", "amount_owed" => "2500.00", "original_schedule_snapshot" => ["feeScheduleId" => (string) $sched24->id, "name" => "Annual Dues FY 2024-2025", "description" => null, "kind" => "annual_dues", "fiscalYearId" => (string) $fy2024->id, "fiscalYearLabel" => "FY 2024-2025", "membershipClassificationId" => null, "membershipClassificationName" => null, "nominalTotal" => "2500.00"], "status" => App\\Enums\\ObligationStatus::Active]);',
                '$decSub1 = App\\Models\\PaymentSubmission::factory()->declined()->create(["member_id" => $member->id, "created_by_user_id" => $user->id, "submitted_amount" => "2400.00"]);',
                'App\\Models\\PaymentSubmissionObligation::create(["payment_submission_id" => $decSub1->id, "obligation_id" => $decOb1->id]);',
                'App\\Models\\PaymentReviewAttempt::factory()->declined(App\\Enums\\PaymentDeclineReason::InsufficientAmount, "Short by PHP 100.00 for FY 2024-2025.")->create(["payment_submission_id" => $decSub1->id, "submitted_by_user_id" => $user->id, "submitted_amount" => "2400.00", "claimed_obligations_snapshot" => [["obligationId" => (string) $decOb1->id, "title" => "Annual Dues FY 2024-2025", "obligationKind" => "annual_dues", "fiscalYearLabel" => "FY 2024-2025", "coveredPeriodLabel" => null, "amountOwed" => "2500.00"]]]);',
                '$decOb2 = App\\Models\\Obligation::factory()->create(["member_id" => $member->id, "obligation_kind" => App\\Enums\\ObligationKind::AnnualDues, "fiscal_year_id" => $fy2025->id, "fee_schedule_id" => $sched25->id, "original_amount_owed" => "2900.00", "amount_owed" => "2900.00", "original_schedule_snapshot" => ["feeScheduleId" => (string) $sched25->id, "name" => "Annual Dues FY 2025-2026", "description" => null, "kind" => "annual_dues", "fiscalYearId" => (string) $fy2025->id, "fiscalYearLabel" => "FY 2025-2026", "membershipClassificationId" => null, "membershipClassificationName" => null, "nominalTotal" => "2900.00"], "status" => App\\Enums\\ObligationStatus::Active]);',
                '$decSub2 = App\\Models\\PaymentSubmission::factory()->declined()->create(["member_id" => $member->id, "created_by_user_id" => $user->id, "submitted_amount" => "2900.00"]);',
                'App\\Models\\PaymentSubmissionObligation::create(["payment_submission_id" => $decSub2->id, "obligation_id" => $decOb2->id]);',
                'App\\Models\\PaymentReviewAttempt::factory()->declined(App\\Enums\\PaymentDeclineReason::UnreadableOrWrongProof, "Cropped bank slip for FY 2025-2026.")->create(["payment_submission_id" => $decSub2->id, "submitted_by_user_id" => $user->id, "submitted_amount" => "2900.00", "claimed_obligations_snapshot" => [["obligationId" => (string) $decOb2->id, "title" => "Annual Dues FY 2025-2026", "obligationKind" => "annual_dues", "fiscalYearLabel" => "FY 2025-2026", "coveredPeriodLabel" => null, "amountOwed" => "2900.00"]]]);',
                '$balDef = App\\Models\\BalanceDefinition::factory()->create(["title" => "Pre-2023 Archive Balance"]);',
                '$awaitOb = App\\Models\\Obligation::factory()->historicalBalance($balDef)->create(["member_id" => $member->id, "original_amount_owed" => "800.00", "amount_owed" => "800.00", "covered_period_label" => "Pre-2023 Paper Ledger", "status" => App\\Enums\\ObligationStatus::Active]);',
                '$awaitSub = App\\Models\\PaymentSubmission::factory()->create(["member_id" => $member->id, "created_by_user_id" => $user->id, "submitted_amount" => "800.00", "status" => App\\Enums\\PaymentSubmissionStatus::AwaitingReview]);',
                'App\\Models\\PaymentSubmissionObligation::create(["payment_submission_id" => $awaitSub->id, "obligation_id" => $awaitOb->id]);',
                'App\\Models\\PaymentReviewAttempt::factory()->create(["payment_submission_id" => $awaitSub->id, "submitted_by_user_id" => $user->id, "submitted_amount" => "800.00", "decision" => App\\Enums\\PaymentReviewDecision::Pending, "claimed_obligations_snapshot" => [["obligationId" => (string) $awaitOb->id, "title" => "Pre-2023 Archive Balance", "obligationKind" => "historical_balance", "fiscalYearLabel" => null, "coveredPeriodLabel" => "Pre-2023 Paper Ledger", "amountOwed" => "800.00"]]]);',
                'echo json_encode(["dec1" => (string) $decSub1->id, "dec2" => (string) $decSub2->id, "await" => (string) $awaitSub->id]);',
            ].join(' '),
        );

        const jsonMatch = seededIdsRaw.match(
            /\{"dec1":"[^"]+","dec2":"[^"]+","await":"[^"]+"\}/,
        );
        expect(jsonMatch).not.toBeNull();
        const seededIds = JSON.parse(jsonMatch![0]) as {
            dec1: string;
            dec2: string;
            await: string;
        };

        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('member.reyes@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/profile$/);

        await page.goto('/obligations');
        await expect(page).toHaveURL(/\/obligations$/);

        const headingLevels = await page.evaluate(() =>
            Array.from(document.querySelectorAll('h1, h2, h3, h4, h5, h6')).map(
                (el) => Number(el.tagName.slice(1)),
            ),
        );
        expect(headingLevels[0]).toBe(1);
        for (let i = 1; i < headingLevels.length; i++) {
            expect(headingLevels[i] - headingLevels[i - 1]).toBeLessThanOrEqual(
                1,
            );
        }

        const ledgerHeading = page.getByRole('heading', {
            name: 'Active Dues & Balances',
            level: 2,
        });
        const submitHeading = page.getByRole('heading', {
            name: 'Submit Payment Proof',
            level: 2,
        });
        const ledgerBox = await ledgerHeading.boundingBox();
        const submitBox = await submitHeading.boundingBox();
        expect(ledgerBox).not.toBeNull();
        expect(submitBox).not.toBeNull();
        expect(ledgerBox!.y).toBeLessThan(submitBox!.y);

        await expect(
            page.getByText('Period total (assessed):').first(),
        ).toBeVisible();
        await expect(page.getByText('Group total:')).toHaveCount(0);
        await expect(
            page.getByText('All obligations in this period settled'),
        ).toBeVisible();

        const amountInput = page.getByLabel('Submitted amount (PHP)');
        await expect(amountInput).not.toHaveAttribute('placeholder', '2900.00');
        await expect(
            page.getByText(/Creates a linked replacement attempt/),
        ).toHaveCount(0);

        await expect(
            page.getByRole('heading', {
                name: 'Action Required: 2 Declined Payment Submissions',
                level: 2,
            }),
        ).toBeVisible();

        const guidanceItem1 = page.locator(
            `[data-declined-guidance-item="${seededIds.dec1}"]`,
        );
        const guidanceItem2 = page.locator(
            `[data-declined-guidance-item="${seededIds.dec2}"]`,
        );
        await expect(guidanceItem1).toContainText(
            `Submission Ref #${seededIds.dec1}`,
        );
        await expect(guidanceItem1).toContainText('Insufficient amount');
        await expect(guidanceItem1).toContainText(
            'Short by PHP 100.00 for FY 2024-2025.',
        );
        await expect(guidanceItem1).toContainText('FY 2024-2025');

        await expect(guidanceItem2).toContainText(
            `Submission Ref #${seededIds.dec2}`,
        );
        await expect(guidanceItem2).toContainText('Unreadable or wrong proof');
        await expect(guidanceItem2).toContainText(
            'Cropped bank slip for FY 2025-2026.',
        );
        await expect(guidanceItem2).toContainText('FY 2025-2026');

        await expect(
            page.locator(`[data-replace-trigger="${seededIds.await}"]`),
        ).toHaveCount(0);

        const trigger1 = page.locator(
            `[data-replace-trigger="${seededIds.dec1}"]`,
        );
        await trigger1.click();
        await expect(page).toHaveURL(
            new RegExp(`\\?replace=${seededIds.dec1}$`),
        );

        const replaceForm1 = guidanceItem1.locator(
            `[data-replacement-form="${seededIds.dec1}"]`,
        );
        await expect(replaceForm1).toBeVisible();
        await expect(
            page
                .locator(`#submission-card-${seededIds.dec1}`)
                .locator(`[data-replacement-form="${seededIds.dec1}"]`),
        ).toHaveCount(0);
        const focusInsideReplaceForm = await replaceForm1.evaluate((el) =>
            el.contains(document.activeElement),
        );
        expect(focusInsideReplaceForm).toBe(true);

        await replaceForm1.getByRole('button', { name: 'Cancel' }).click();
        await expect(replaceForm1).toBeHidden();
        await expect(page).toHaveURL(/\/obligations$/);
        await expect(trigger1).toBeFocused();

        const historyCard1 = page.locator(`#submission-card-${seededIds.dec1}`);
        const historyTrigger1 = historyCard1.locator(
            `[data-replace-history-trigger="${seededIds.dec1}"]`,
        );
        await historyTrigger1.click();
        await expect(page).toHaveURL(
            new RegExp(`\\?replace=${seededIds.dec1}$`),
        );
        const historyReplaceForm1 = historyCard1.locator(
            `[data-replacement-form="${seededIds.dec1}"]`,
        );
        await expect(historyReplaceForm1).toBeVisible();
        await expect(
            guidanceItem1.locator(
                `[data-replacement-form="${seededIds.dec1}"]`,
            ),
        ).toHaveCount(0);
        await historyReplaceForm1
            .getByRole('button', { name: 'Cancel' })
            .click();
        await expect(historyReplaceForm1).toBeHidden();
        await expect(historyTrigger1).toBeFocused();

        await trigger1.click();
        await expect(replaceForm1).toBeVisible();
        await replaceForm1
            .getByLabel('Replacement amount (PHP)')
            .fill('2500.00');

        page.once('dialog', (dialog) => dialog.dismiss());
        await replaceForm1.getByRole('button', { name: 'Cancel' }).click();
        await expect(replaceForm1).toBeVisible();

        page.once('dialog', (dialog) => dialog.accept());
        await replaceForm1.getByRole('button', { name: 'Cancel' }).click();
        await expect(replaceForm1).toBeHidden();
        await expect(trigger1).toBeFocused();

        const trigger2 = page.locator(
            `[data-replace-trigger="${seededIds.dec2}"]`,
        );
        await trigger2.click();
        await expect(page).toHaveURL(
            new RegExp(`\\?replace=${seededIds.dec2}$`),
        );
        const replaceForm2 = page.locator(
            `[data-replacement-form="${seededIds.dec2}"]`,
        );
        await expect(replaceForm2).toBeVisible();

        await page.reload();
        await expect(replaceForm2).toBeVisible();

        await replaceForm2.getByRole('button', { name: 'Cancel' }).click();
        await expect(replaceForm2).toBeHidden();

        const submitCheckboxes = page
            .locator('form')
            .filter({ hasText: 'Obligations covered by this transfer' })
            .locator('input[name="obligation_ids[]"]');
        await expect(submitCheckboxes).toHaveCount(2);

        await page
            .getByRole('button', { name: 'Submit payment proof' })
            .click();
        await expect(page.getByRole('alert').first()).toBeVisible();
        await expect(submitCheckboxes.first()).toBeFocused();
        await expect(submitCheckboxes.first()).toHaveAttribute(
            'aria-invalid',
            'true',
        );
        await expect(submitCheckboxes.first()).toHaveAttribute(
            'aria-describedby',
            'obligation_ids-error',
        );
        await expect(page.locator('#obligation_ids-error')).toBeVisible();
        await expect(amountInput).toHaveAttribute('aria-invalid', 'true');
        await expect(amountInput).toHaveAttribute(
            'aria-describedby',
            'submitted_amount-hint submitted_amount-error',
        );

        await submitCheckboxes.first().check();
        const liveRegion = page.locator('[aria-live="polite"]').first();
        await expect(liveRegion).toContainText('Selected obligations total:');
        await page.getByRole('button', { name: 'Use selected total' }).click();

        await amountInput.focus();
        await page.keyboard.press('Control+Enter');
        await expect(page).toHaveURL(/\/obligations$/);

        const pdfBuffer = Buffer.from(
            '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n',
            'utf-8',
        );
        const fileInput = page.getByLabel('Bank transfer or deposit slip file');
        await fileInput.setInputFiles({
            name: 'test-receipt.pdf',
            mimeType: 'application/pdf',
            buffer: pdfBuffer,
        });
        await expect(page.getByText('test-receipt.pdf')).toBeVisible();
        await page.getByRole('button', { name: /Remove file/i }).click();
        await expect(page.getByText('test-receipt.pdf')).toHaveCount(0);
        await expect(fileInput).toBeFocused();

        page.once('dialog', (dialog) => dialog.dismiss());
        await page
            .getByRole('navigation', { name: 'Primary navigation' })
            .getByRole('link', { name: 'My Profile' })
            .click();
        await expect(page).toHaveURL(/\/obligations$/);
    });
});
