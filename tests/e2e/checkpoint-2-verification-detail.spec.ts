import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';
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

const PNG_1X1_BASE64 =
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

function buildSolidPng(width: number, height: number): Buffer {
    const crcTable = new Uint32Array(256);
    for (let i = 0; i < 256; i++) {
        let c = i;
        for (let k = 0; k < 8; k++) {
            c = (c & 1) !== 0 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
        }
        crcTable[i] = c >>> 0;
    }

    const crc32 = (data: Buffer): number => {
        let crc = 0xffffffff;
        for (const byte of data) {
            crc = crcTable[(crc ^ byte) & 0xff] ^ (crc >>> 8);
        }
        return (crc ^ 0xffffffff) >>> 0;
    };

    const makeChunk = (type: string, data: Buffer): Buffer => {
        const tag = Buffer.from(type, 'ascii');
        const length = Buffer.alloc(4);
        length.writeUInt32BE(data.length, 0);
        const crc = Buffer.alloc(4);
        crc.writeUInt32BE(crc32(Buffer.concat([tag, data])), 0);
        return Buffer.concat([length, tag, data, crc]);
    };

    const rowSize = 1 + width * 3;
    const raw = Buffer.alloc(rowSize * height);
    for (let y = 0; y < height; y++) {
        const offset = y * rowSize;
        raw[offset] = 0;
        for (let x = 0; x < width; x++) {
            const px = offset + 1 + x * 3;
            raw[px] = 0x25;
            raw[px + 1] = 0x63;
            raw[px + 2] = 0xeb;
        }
    }

    const ihdr = Buffer.alloc(13);
    ihdr.writeUInt32BE(width, 0);
    ihdr.writeUInt32BE(height, 4);
    ihdr[8] = 8;
    ihdr[9] = 2;

    return Buffer.concat([
        Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
        makeChunk('IHDR', ihdr),
        makeChunk('IDAT', zlib.deflateSync(raw)),
        makeChunk('IEND', Buffer.alloc(0)),
    ]);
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

function runTinker(code: string): string {
    return execFileSync('php', ['artisan', 'tinker', '--execute', code], {
        env: testDbEnv,
        stdio: 'pipe',
        encoding: 'utf-8',
    });
}

test.describe('Checkpoint 2 Verification Detail split-pane ProofViewer and sequential review', () => {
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

    test('supports desktop split-pane image/PDF proof viewing, validation focus, dirty guard, decline dialog, and sequential review with status filter', async ({
        page,
    }) => {
        const pngBuffer = buildSolidPng(800, 600);
        const pngBase64 = pngBuffer.toString('base64');
        const expectedPngSha256 = crypto
            .createHash('sha256')
            .update(pngBuffer)
            .digest('hex');

        const seededOutput = runTinker(
            [
                '$santosUser = App\\Models\\User::query()->where("email", "member.santos@synthetic.acms.test")->firstOrFail();',
                '$reyesUser = App\\Models\\User::query()->where("email", "member.reyes@synthetic.acms.test")->firstOrFail();',
                '$fy2024 = App\\Models\\FiscalYear::factory()->forStartYear(2024)->create(["label" => "FY 2024-2025"]);',
                '$fy2025 = App\\Models\\FiscalYear::query()->where("label", "FY 2025-2026")->firstOrFail();',
                '$santosObl = App\\Models\\Obligation::factory()->create(["member_id" => $santosUser->member_id, "fiscal_year_id" => $fy2025->id, "original_amount_owed" => "2900.00", "amount_owed" => "2900.00"]);',
                '$reyesUnpaid2024 = App\\Models\\Obligation::factory()->create(["member_id" => $reyesUser->member_id, "fiscal_year_id" => $fy2024->id, "original_amount_owed" => "2500.00", "amount_owed" => "2500.00"]);',
                '$reyesClaimed2025 = App\\Models\\Obligation::factory()->create(["member_id" => $reyesUser->member_id, "fiscal_year_id" => $fy2025->id, "original_amount_owed" => "2900.00", "amount_owed" => "2900.00"]);',
                '$pngBytes = base64_decode("' + pngBase64 + '");',
                '$pngKey = Illuminate\\Support\\Str::uuid()->toString() . ".png";',
                'Illuminate\\Support\\Facades\\Storage::disk("payment_proofs")->put($pngKey, $pngBytes);',
                '$pdfBytes = "%PDF-1.4\\n1 0 obj<<>>endobj\\ntrailer<<>>\\n%%EOF\\n";',
                '$pdfKey = Illuminate\\Support\\Str::uuid()->toString() . ".pdf";',
                'Illuminate\\Support\\Facades\\Storage::disk("payment_proofs")->put($pdfKey, $pdfBytes);',
                '$sub1 = App\\Models\\PaymentSubmission::factory()->create(["member_id" => $santosUser->member_id, "created_by_user_id" => $santosUser->id, "submitted_amount" => "2500.00", "status" => App\\Enums\\PaymentSubmissionStatus::AwaitingReview, "created_at" => now()->subMinutes(10)]);',
                'App\\Models\\PaymentSubmissionObligation::query()->create(["payment_submission_id" => $sub1->id, "obligation_id" => $santosObl->id]);',
                'App\\Models\\PaymentReviewAttempt::factory()->create(["payment_submission_id" => $sub1->id, "attempt_number" => 1, "submitted_by_user_id" => $santosUser->id, "submitted_amount" => "2500.00", "proof_storage_key" => $pngKey, "proof_mime_type" => "image/png", "proof_size_bytes" => strlen($pngBytes), "proof_sha256" => hash("sha256", $pngBytes), "decision" => App\\Enums\\PaymentReviewDecision::Pending]);',
                '$sub2 = App\\Models\\PaymentSubmission::factory()->create(["member_id" => $reyesUser->member_id, "created_by_user_id" => $reyesUser->id, "submitted_amount" => "2900.00", "status" => App\\Enums\\PaymentSubmissionStatus::AwaitingReview, "created_at" => now()->subMinutes(5)]);',
                'App\\Models\\PaymentSubmissionObligation::query()->create(["payment_submission_id" => $sub2->id, "obligation_id" => $reyesClaimed2025->id]);',
                'App\\Models\\PaymentReviewAttempt::factory()->create(["payment_submission_id" => $sub2->id, "attempt_number" => 1, "submitted_by_user_id" => $reyesUser->id, "submitted_amount" => "2900.00", "proof_storage_key" => $pdfKey, "proof_mime_type" => "application/pdf", "proof_size_bytes" => strlen($pdfBytes), "proof_sha256" => hash("sha256", $pdfBytes), "decision" => App\\Enums\\PaymentReviewDecision::Pending]);',
                'echo json_encode(["sub1" => $sub1->id, "sub2" => $sub2->id]);',
            ].join(' '),
        );

        const match = /\{.*\}/.exec(seededOutput);
        expect(match).not.toBeNull();
        const seededIds = JSON.parse(match![0]) as {
            sub1: number;
            sub2: number;
        };

        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.getByRole('link', { name: /All Submissions/i }).click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/verifications\?status=all$/,
        );

        await page
            .locator(
                `a[href="/staff/finance/verifications/${seededIds.sub1}?status=all"]`,
            )
            .first()
            .click();
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/finance/verifications/${seededIds.sub1}\\?status=all$`,
            ),
        );

        const inlineImage = page.getByAltText(
            `Payment proof for submission #${seededIds.sub1} attempt #1`,
        );
        await expect(inlineImage).toBeVisible();

        const proofPane = inlineImage.locator(
            'xpath=ancestor::div[contains(@class,"lg:sticky")]',
        );
        await expect(proofPane).toHaveCSS('position', 'sticky');

        await expect(page.getByTestId('proof-zoom-readout')).toHaveText('100%');
        await expect(page.getByTestId('proof-rotation-readout')).toHaveText(
            '0°',
        );

        await page.getByRole('button', { name: 'Zoom in' }).click();
        await expect(page.getByTestId('proof-zoom-readout')).toHaveText('125%');

        await page.getByRole('button', { name: 'Actual size' }).click();
        for (let step = 0; step < 3; step++) {
            await page.getByRole('button', { name: 'Zoom in' }).click();
        }
        await expect(page.getByTestId('proof-zoom-readout')).toHaveText('200%');

        const stage = page.getByTestId('proof-stage');
        const scrollBounds = await stage.evaluate((el) => ({
            scrollLeft: el.scrollLeft,
            scrollTop: el.scrollTop,
            scrollWidth: el.scrollWidth,
            clientWidth: el.clientWidth,
            scrollHeight: el.scrollHeight,
            clientHeight: el.clientHeight,
        }));
        expect(scrollBounds.scrollLeft).toBe(0);
        expect(scrollBounds.scrollTop).toBe(0);
        expect(scrollBounds.scrollWidth).toBeGreaterThan(
            scrollBounds.clientWidth,
        );
        expect(scrollBounds.scrollHeight).toBeGreaterThan(
            scrollBounds.clientHeight,
        );

        const stageBox = await stage.boundingBox();
        const imgBox = await inlineImage.boundingBox();
        expect(stageBox).not.toBeNull();
        expect(imgBox).not.toBeNull();
        expect(imgBox!.y).toBeGreaterThanOrEqual(stageBox!.y);
        expect(imgBox!.x).toBeGreaterThanOrEqual(stageBox!.x);

        await page.getByRole('button', { name: 'Reset' }).click();
        await expect(page.getByTestId('proof-zoom-readout')).toHaveText('100%');

        await page.getByRole('button', { name: 'Rotate 90°' }).click();
        await expect(page.getByTestId('proof-rotation-readout')).toHaveText(
            '90°',
        );

        const openProofLink = page.getByRole('link', {
            name: 'Open proof file',
        });
        await expect(openProofLink).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'Download', exact: true }),
        ).toBeVisible();

        const proofHref = await openProofLink.getAttribute('href');
        expect(proofHref).toBeTruthy();

        const proofResponse = await page.request.get(proofHref ?? '');
        expect(proofResponse.status()).toBe(200);
        expect(proofResponse.headers()['content-disposition']).toContain(
            `payment-proof-sub-${seededIds.sub1}-attempt-1.png`,
        );
        const fetchedBody = await proofResponse.body();
        const fetchedSha256 = crypto
            .createHash('sha256')
            .update(fetchedBody)
            .digest('hex');
        expect(fetchedSha256).toBe(expectedPngSha256);

        const expandButton = page.getByRole('button', { name: 'Expand' });
        await expandButton.click();
        const previewDialog = page.getByRole('dialog');
        await expect(previewDialog).toBeVisible();
        await expect(
            previewDialog.getByText(
                `Payment Proof — Submission #${seededIds.sub1}, Attempt #1`,
            ),
        ).toBeVisible();
        await previewDialog.getByRole('button', { name: 'Close' }).click();
        await expect(previewDialog).toBeHidden();
        await expect(expandButton).toBeFocused();

        await expect(
            page.getByText('Submitted amount is below claimed obligations'),
        ).toBeVisible();

        const firstAllocationCheckbox = page
            .locator('input[name="allocations[]"]')
            .first();
        await expect(firstAllocationCheckbox).not.toBeChecked();

        const confirmNotes = page.getByLabel('Verification notes (optional)');
        await confirmNotes.click();
        await page.keyboard.press('Control+Enter');
        await page.keyboard.press('Meta+Enter');
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/finance/verifications/${seededIds.sub1}\\?status=all$`,
            ),
        );

        await page.getByRole('button', { name: 'Confirm payment' }).click();
        await expect(page.getByRole('alert').first()).toContainText(
            'confirmed obligations',
        );
        await expect(firstAllocationCheckbox).toBeFocused();

        await confirmNotes.fill('Draft note to trigger dirty guard');
        page.once('dialog', async (dialog) => {
            expect(dialog.type()).toBe('confirm');
            await dialog.dismiss();
        });
        await page
            .getByRole('link', { name: 'Back to Verification Queue' })
            .click();
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/finance/verifications/${seededIds.sub1}\\?status=all$`,
            ),
        );
        await confirmNotes.fill('');

        await page
            .getByLabel('Decline reason')
            .selectOption('insufficient_amount');
        await page
            .getByLabel('Decline notes (optional)')
            .fill('Short by PHP 400.00.');
        await page.getByRole('button', { name: 'Decline submission' }).click();

        const declineDialog = page.getByRole('alertdialog');
        await expect(declineDialog).toBeVisible();
        await expect(
            declineDialog.getByText('Confirm decline of payment submission'),
        ).toBeVisible();
        await declineDialog
            .getByRole('button', { name: 'Confirm decline' })
            .click();

        await expect(page).toHaveURL(
            new RegExp(
                `/staff/finance/verifications/${seededIds.sub1}\\?status=all$`,
            ),
        );
        await expect(page.getByRole('status')).toContainText(
            'Payment submission has been declined',
        );

        const nextLink = page.getByRole('link', {
            name: /Next awaiting review \(1 remaining\)/i,
        });
        await expect(nextLink).toBeVisible();
        await nextLink.click();

        await expect(page).toHaveURL(
            new RegExp(
                `/staff/finance/verifications/${seededIds.sub2}\\?status=all$`,
            ),
        );

        const pdfObject = page.locator('object[type="application/pdf"]');
        await expect(pdfObject).toBeVisible();
        const pdfHref = await page
            .getByRole('link', { name: 'Open proof file' })
            .getAttribute('href');
        expect(pdfHref).toBeTruthy();
        const pdfResponse = await page.request.get(pdfHref ?? '');
        expect(pdfResponse.status()).toBe(200);
        expect(pdfResponse.headers()['content-disposition']).toContain(
            `payment-proof-sub-${seededIds.sub2}-attempt-1.pdf`,
        );

        await expect(
            page.getByText(
                'Multi-Year Arrears Notice — Single-Period Settlement',
            ),
        ).toBeVisible();
        await expect(
            page.getByRole('heading', {
                name: 'Multi-Year Obligation Review Aid',
            }),
        ).toBeVisible();
        await expect(page.locator('body')).not.toContainText('Q13');
        await expect(
            page.getByText('No other submissions awaiting review'),
        ).toBeVisible();

        await page.locator('input[name="allocations[]"]').first().check();
        await page.getByRole('button', { name: 'Confirm payment' }).click();
        await expect(page).toHaveURL(
            new RegExp(
                `/staff/finance/verifications/${seededIds.sub2}\\?status=all$`,
            ),
        );
        await expect(page.getByRole('status')).toContainText(
            'Payment submission confirmed and allocations recorded.',
        );

        await page
            .getByRole('link', { name: 'Back to Verification Queue' })
            .click();
        await expect(page).toHaveURL(
            /\/staff\/finance\/verifications\?status=all$/,
        );
    });

    test('renders stacked mobile workbench at 390x844 with zero overflow, scrollable review aid, and valid checkbox markup', async ({
        page,
    }) => {
        const seededOutput = runTinker(
            [
                '$reyesUser = App\\Models\\User::query()->where("email", "member.reyes@synthetic.acms.test")->firstOrFail();',
                '$fy2024 = App\\Models\\FiscalYear::factory()->forStartYear(2024)->create(["label" => "FY 2024-2025"]);',
                '$fy2025 = App\\Models\\FiscalYear::query()->where("label", "FY 2025-2026")->firstOrFail();',
                'App\\Models\\Obligation::factory()->create(["member_id" => $reyesUser->member_id, "fiscal_year_id" => $fy2024->id, "original_amount_owed" => "2500.00", "amount_owed" => "2500.00"]);',
                '$claimed = App\\Models\\Obligation::factory()->create(["member_id" => $reyesUser->member_id, "fiscal_year_id" => $fy2025->id, "original_amount_owed" => "2900.00", "amount_owed" => "2900.00"]);',
                '$pngBytes = base64_decode("' + PNG_1X1_BASE64 + '");',
                '$pngKey = Illuminate\\Support\\Str::uuid()->toString() . ".png";',
                'Illuminate\\Support\\Facades\\Storage::disk("payment_proofs")->put($pngKey, $pngBytes);',
                '$sub = App\\Models\\PaymentSubmission::factory()->create(["member_id" => $reyesUser->member_id, "created_by_user_id" => $reyesUser->id, "submitted_amount" => "2900.00", "status" => App\\Enums\\PaymentSubmissionStatus::AwaitingReview]);',
                'App\\Models\\PaymentSubmissionObligation::query()->create(["payment_submission_id" => $sub->id, "obligation_id" => $claimed->id]);',
                'App\\Models\\PaymentReviewAttempt::factory()->create(["payment_submission_id" => $sub->id, "attempt_number" => 1, "submitted_by_user_id" => $reyesUser->id, "submitted_amount" => "2900.00", "proof_storage_key" => $pngKey, "proof_mime_type" => "image/png", "proof_size_bytes" => strlen($pngBytes), "proof_sha256" => hash("sha256", $pngBytes), "decision" => App\\Enums\\PaymentReviewDecision::Pending]);',
                'echo (string) $sub->id;',
            ].join(' '),
        );

        const submissionId = seededOutput.trim().split(/\s+/).pop();
        expect(submissionId).toMatch(/^\d+$/);

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/login');
        await page
            .getByLabel('Sign-in email')
            .fill('staff.verifier@synthetic.acms.test');
        await page.getByLabel('Password').fill('AcmsSynthetic!2026');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/staff\/finance\/verifications$/);

        await page.goto(`/staff/finance/verifications/${submissionId}`);
        await expect(
            page.getByRole('heading', {
                name: `Review Payment Submission #${submissionId}`,
                level: 1,
            }),
        ).toBeVisible();

        const hasHorizontalOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > window.innerWidth,
        );
        expect(hasHorizontalOverflow).toBe(false);

        await expect(page.locator('label div')).toHaveCount(0);

        const tableContainer = page
            .locator('[data-slot="table-container"]')
            .first();
        await expect(tableContainer).toHaveCSS('overflow-x', 'auto');

        for (const buttonName of ['Zoom in', 'Rotate 90°', 'Expand']) {
            const box = await page
                .getByRole('button', { name: buttonName })
                .boundingBox();
            expect(box).not.toBeNull();
            expect(box!.height).toBeGreaterThanOrEqual(44);
        }
    });
});
