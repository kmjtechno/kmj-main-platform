<?php

declare(strict_types=1);

namespace App\Services\Commerce;

/** ASCII-only preview. Keep payment references and operator notes out of the file. */
final class InvoicePreviewPdf
{
    /** @param array{reference:string,product:string,currency:string,quantity:int,unit_minor:int,line_minor:int,credits:list<array{reference:string,amount_minor:int}>,credited_minor:int,net_minor:int} $statement */
    public function render(array $statement): string
    {
        $lines = [
            'Product '.$statement['product'],
            'Quantity '.$statement['quantity'].'    Unit '.$statement['unit_minor'].'    Line total '.$statement['line_minor'],
            'Credit notes',
        ];
        foreach ($statement['credits'] as $credit) {
            $lines[] = $credit['reference'].'    -'.$credit['amount_minor'];
        }
        $lines[] = 'Total credited '.$statement['credited_minor'];
        $lines[] = 'Net recorded '.$statement['net_minor'];

        $pages = array_chunk($lines, 32);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $kids = [];
        foreach ($pages as $index => $page) {
            $id = 4 + 2 * $index;
            $kids[] = $id.' 0 R';
            $stream = "BT /F1 17 Tf 48 782 Td (KMJ TECHNO   |   Invoice preview) Tj\n";
            $stream .= "/F1 11 Tf 0 -28 Td (Preview only - not a tax invoice or payment request) Tj\n";
            array_unshift($page, $statement['reference'].'   |   '.$statement['currency'].' minor units   |   Page '.($index + 1).' of '.count($pages));
            foreach ($page as $line) {
                $safe = preg_replace('/[^a-zA-Z0-9 .|_-]/', '?', $line);
                $stream .= "0 -20 Td ({$safe}) Tj\n";
            }
            $stream .= "ET\n";
            $objects[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($id + 1).' 0 R >>';
            $objects[$id + 1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';

        $pdf = "%PDF-1.4\n";
        $offsets = "0000000000 65535 f \n";
        foreach ($objects as $id => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $start = strlen($pdf);
        $size = count($objects) + 1;

        return $pdf."xref\n0 {$size}\n".$offsets."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$start}\n%%EOF\n";
    }
}
