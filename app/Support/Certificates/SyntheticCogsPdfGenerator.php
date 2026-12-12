<?php

namespace App\Support\Certificates;

class SyntheticCogsPdfGenerator
{
    public function render(CogsRenderedInputs $inputs): string
    {
        $contentStream = $this->buildPageStream($inputs);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
            6 => sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($contentStream), $contentStream),
            7 => sprintf(
                '<< /Title (%s) /Producer (ACMS Synthetic Specimen PDF Generator) /Subject (%s) >>',
                $this->escapePdfText('ACMS COGS Synthetic Specimen - '.$inputs->controlNumberLiteral),
                $this->escapePdfText('SYNTHETIC SPECIMEN - NOT FOR OFFICIAL ISSUE (ART-03 / GATE-03)'),
            ),
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= sprintf("%d 0 obj\n%s\nendobj\n", $number, $body);
        }

        $xrefOffset = strlen($pdf);
        $pdf .= sprintf("xref\n0 %d\n", count($objects) + 1);
        $pdf .= "0000000000 65535 f \n";

        foreach (array_keys($objects) as $number) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }

        $pdf .= sprintf(
            "trailer\n<< /Size %d /Root 1 0 R /Info 7 0 R >>\nstartxref\n%d\n%%%%EOF\n",
            count($objects) + 1,
            $xrefOffset,
        );

        return $pdf;
    }

    private function buildPageStream(CogsRenderedInputs $inputs): string
    {
        $commands = [];

        $commands[] = '0.96 0.90 0.90 rg 42 710 528 38 re f';
        $commands[] = '0.68 0.14 0.14 RG 1.2 w 42 710 528 38 re S';
        $commands[] = '0.68 0.14 0.14 rg';
        $commands[] = $this->textCommand('F2', 11, 56, 725, 'SYNTHETIC SPECIMEN - NOT FOR OFFICIAL ISSUE (ART-03 / GATE-03)');

        $commands[] = '0.18 0.24 0.34 RG 1.5 w 42 54 528 642 re S';
        $commands[] = '0.10 0.14 0.20 rg';
        $commands[] = $this->textCommand('F2', 17, 64, 658, 'ANGELES CITY MEDICAL SOCIETY (ACMS)');
        $commands[] = $this->textCommand('F2', 14, 64, 634, 'CERTIFICATE OF GOOD STANDING');
        $commands[] = '0.42 0.46 0.52 rg';
        $commands[] = $this->textCommand('F1', 10, 64, 616, 'Preserved Synthetic Specimen Artifact - Pending ART-03 / GATE-03 Approval');

        $commands[] = '0.82 0.85 0.89 RG 0.8 w 64 600 m 548 600 l S';

        $rows = [
            ['PMA Control Number', $inputs->controlNumberLiteral],
            ['Member Full Name', $inputs->memberFullName],
            ['Membership Classification', $inputs->membershipClassification],
            ['Membership Standing', $inputs->standingLabel],
            ['PMA Number', $inputs->pmaNumber ?? 'Not recorded'],
            ['PRC Licence Number', $inputs->prcNumber ?? 'Not recorded'],
            ['Verified PRC Expiry Date', $inputs->prcVerifiedExpiryDate ?? 'Not recorded'],
            ['Covered Fiscal Year', $inputs->fiscalYearLabel],
            ['Certificate Date (Local Default)', $inputs->certificateDate],
            ['Valid Until (Expiry Date)', $inputs->expiresOn.' (May 31)'],
            ['Specimen Classification', 'SYNTHETIC SPECIMEN (ART-03 / GATE-03)'],
        ];

        if ($inputs->versionNumber > 1) {
            $rows[] = [
                'Version Attribution',
                sprintf(
                    'Replacement Version v%d (Replaces %s)',
                    $inputs->versionNumber,
                    $inputs->replacesControlNumberLiteral ?? '#'.(string) $inputs->replacesCertificateId,
                ),
            ];
        }

        $y = 566;
        $rowSpacing = count($rows) > 11 ? 27 : 30;

        foreach ($rows as [$label, $value]) {
            $commands[] = '0.35 0.40 0.48 rg';
            $commands[] = $this->textCommand('F1', 10, 64, $y, $label.':');
            $commands[] = '0.08 0.11 0.16 rg';
            $commands[] = $this->textCommand('F2', 11, 240, $y, $value);
            $y -= $rowSpacing;
        }

        $commands[] = '0.82 0.85 0.89 RG 0.8 w 64 218 m 548 218 l S';
        $commands[] = '0.55 0.15 0.15 rg';
        $commands[] = $this->textCommand('F2', 10, 64, 194, 'SYNTHETIC SPECIMEN WATERMARK');
        $commands[] = '0.28 0.32 0.38 rg';
        $commands[] = $this->textCommand('F1', 9, 64, 176, 'This document is a preserved synthetic specimen generated for ACMS verification.');
        $commands[] = $this->textCommand('F1', 9, 64, 162, 'Official wording, signatories, and live issuance remain held pending ART-03 and GATE-03.');
        $commands[] = $this->textCommand('F1', 9, 64, 148, 'Preserved artifact digest basis: '.$inputs->digest());

        return implode("\n", $commands);
    }

    private function textCommand(string $font, int $size, int $x, int $y, string $text): string
    {
        return sprintf(
            'BT /%s %d Tf 1 0 0 1 %d %d Tm (%s) Tj ET',
            $font,
            $size,
            $x,
            $y,
            $this->escapePdfText($text),
        );
    }

    private function escapePdfText(string $value): string
    {
        $normalized = str_replace(
            ['—', '–', '‘', '’', '“', '”', '·'],
            ['-', '-', "'", "'", '"', '"', '-'],
            $value,
        );
        $ascii = preg_replace('/[^\x20-\x7E]/', '?', $normalized);
        $safe = is_string($ascii) ? $ascii : '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $safe);
    }
}
