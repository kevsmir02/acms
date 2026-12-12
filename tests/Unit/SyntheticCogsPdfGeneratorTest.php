<?php

namespace Tests\Unit;

use App\Support\Certificates\CogsRenderedInputs;
use App\Support\Certificates\SyntheticCogsPdfGenerator;
use finfo;
use PHPUnit\Framework\TestCase;

class SyntheticCogsPdfGeneratorTest extends TestCase
{
    public function test_renders_deterministic_valid_synthetic_specimen_pdf_with_required_fields(): void
    {
        $inputs = new CogsRenderedInputs(
            memberId: 101,
            memberFullName: 'Elena Cruz Santos',
            pmaNumber: 'PMA-SYN-1001',
            prcNumber: '0091001',
            membershipClassification: 'Life Member - Past President',
            standing: 'active',
            standingLabel: 'Active',
            fiscalYearId: 5,
            fiscalYearLabel: 'FY 2025-2026',
            controlNumberLiteral: 'PMA-CN-2026-0001',
            controlNumberNormalized: 'PMA-CN-2026-0001',
            certificateDate: '2026-07-20',
            expiresOn: '2026-05-31',
            prcLicenceVerificationId: 12,
            prcVerifiedNumber: '0091001',
            prcVerifiedExpiryDate: '2028-04-12',
        );

        $generator = new SyntheticCogsPdfGenerator;
        $firstBytes = $generator->render($inputs);
        $secondBytes = $generator->render($inputs);

        $this->assertSame($firstBytes, $secondBytes);
        $this->assertTrue(str_starts_with($firstBytes, '%PDF-1.4'));
        $this->assertTrue(str_contains($firstBytes, '%%EOF'));
        $this->assertStringContainsString('SYNTHETIC SPECIMEN', $firstBytes);
        $this->assertStringContainsString('ART-03 / GATE-03', $firstBytes);
        $this->assertStringContainsString('Elena Cruz Santos', $firstBytes);
        $this->assertStringContainsString('PMA-SYN-1001', $firstBytes);
        $this->assertStringContainsString('0091001', $firstBytes);
        $this->assertStringContainsString('FY 2025-2026', $firstBytes);
        $this->assertStringContainsString('PMA-CN-2026-0001', $firstBytes);
        $this->assertStringContainsString('2026-07-20', $firstBytes);
        $this->assertStringContainsString('2026-05-31', $firstBytes);

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $this->assertSame('application/pdf', $finfo->buffer($firstBytes));
    }

    public function test_escapes_pdf_special_characters_and_changes_digest_when_inputs_change(): void
    {
        $baseInputs = new CogsRenderedInputs(
            memberId: 102,
            memberFullName: 'Marco (Jr.) \\ Reyes',
            pmaNumber: 'PMA-SYN-1002',
            prcNumber: '0091002',
            membershipClassification: 'Regular Member',
            standing: 'active',
            standingLabel: 'Active',
            fiscalYearId: 5,
            fiscalYearLabel: 'FY 2025-2026',
            controlNumberLiteral: 'PMA-CN-2026-0002',
            controlNumberNormalized: 'PMA-CN-2026-0002',
            certificateDate: '2026-07-20',
            expiresOn: '2026-05-31',
            prcLicenceVerificationId: 14,
            prcVerifiedNumber: '0091002',
            prcVerifiedExpiryDate: '2028-09-25',
        );

        $editedInputs = new CogsRenderedInputs(
            memberId: 102,
            memberFullName: 'Marco Senior Reyes',
            pmaNumber: 'PMA-SYN-1002',
            prcNumber: '0091002',
            membershipClassification: 'Regular Member',
            standing: 'active',
            standingLabel: 'Active',
            fiscalYearId: 5,
            fiscalYearLabel: 'FY 2025-2026',
            controlNumberLiteral: 'PMA-CN-2026-0002',
            controlNumberNormalized: 'PMA-CN-2026-0002',
            certificateDate: '2026-07-20',
            expiresOn: '2026-05-31',
            prcLicenceVerificationId: 14,
            prcVerifiedNumber: '0091002',
            prcVerifiedExpiryDate: '2028-09-25',
        );

        $generator = new SyntheticCogsPdfGenerator;
        $pdfBytes = $generator->render($baseInputs);

        $this->assertTrue(str_starts_with($pdfBytes, '%PDF-1.4'));
        $this->assertStringContainsString('Marco \\(Jr.\\) \\\\ Reyes', $pdfBytes);
        $this->assertNotSame($baseInputs->digest(), $editedInputs->digest());
    }
}
