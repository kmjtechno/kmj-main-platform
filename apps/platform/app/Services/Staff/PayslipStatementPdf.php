<?php

declare(strict_types=1);

namespace App\Services\Staff;

/** A dependency-free, private PDF of the recorded amounts only. */
final class PayslipStatementPdf
{
    /** @param array{id:int,period:string,currency:string,gross_minor:int,deduction_minor:int,net_minor:int} $statement */
    public function render(array $statement): string
    {
        $period = substr($statement['period'], 5, 2).'/'.substr($statement['period'], 0, 4);
        $lines = [
            'KMJ TECHNO | Staff pay statement',
            'Statement '.$statement['id'].' | Period '.$period,
            'Currency INR - amounts in minor units (paise)',
            'Gross recorded: '.$statement['gross_minor'],
            'Deductions recorded: '.$statement['deduction_minor'],
            'Net recorded: '.$statement['net_minor'],
            'Private statement only; not evidence of payment.',
        ];
        $stream = "BT /F1 12 Tf 48 782 Td\n";
        foreach ($lines as $line) {
            $safe = preg_replace('/[^a-zA-Z0-9 .|_:\\/-]/', '?', $line);
            $stream .= "0 -24 Td ({$safe}) Tj\n";
        }
        $stream .= "ET\n";
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [4 0 R] /Count 1 >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            4 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents 5 0 R >>',
            5 => '<< /Length '.strlen($stream).">>\nstream\n".$stream.'endstream',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = "0000000000 65535 f \n";
        foreach ($objects as $id => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $start = strlen($pdf);

        return $pdf."xref\n0 6\n".$offsets."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$start}\n%%EOF\n";
    }
}
