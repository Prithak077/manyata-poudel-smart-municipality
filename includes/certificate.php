<?php
/**
 * Draws the certificate PDF for an approved application.
 */
require_once __DIR__ . '/pdf.php';

function build_certificate_pdf(array $app, array $d): string
{
    $blue  = [11, 61, 145];
    $dark  = [28, 36, 52];
    $muted = [91, 101, 119];
    $red   = [220, 20, 60];
    $W = SimplePdf::W;

    $pdf = new SimplePdf();
    $pdf->addPage();

    // borders
    $pdf->rect(22, 22, $W - 44, SimplePdf::H - 44, 'S', $blue, [255, 255, 255], 3);
    $pdf->rect(30, 30, $W - 60, SimplePdf::H - 60, 'S', $blue, [255, 255, 255], 0.7);

    // emblem
    $pdf->circle($W / 2, 82, 27, 'B', $blue, $blue, 1);
    $pdf->circle($W / 2, 82, 22, 'S', [255, 255, 255], $blue, 0.8);
    $pdf->text($W / 2, 89, 'SM', 'bold', 18, [255, 255, 255], 'C');

    // heading
    $pdf->text($W / 2, 132, MUNICIPALITY_NAME, 'bold', 20, $blue, 'C');
    $pdf->text($W / 2, 150, MUNICIPALITY_OFFICE, 'regular', 11.5, $dark, 'C');
    $pdf->text($W / 2, 165, MUNICIPALITY_ADDRESS, 'regular', 10, $muted, 'C');
    $pdf->line(60, 178, $W - 60, 178, 1.2, $red);

    $titles = ['BIRTH' => 'BIRTH REGISTRATION CERTIFICATE', 'DEATH' => 'DEATH REGISTRATION CERTIFICATE', 'RECOMMEND' => 'RECOMMENDATION LETTER'];
    $title = $titles[$app['service_code']] ?? strtoupper($app['service_name']);
    $pdf->rect(110, 192, $W - 220, 30, 'F', $blue, $blue);
    $pdf->text($W / 2, 212, $title, 'bold', 14, [255, 255, 255], 'C');

    // numbers
    $pdf->text(60, 248, 'Certificate No.: ', 'bold', 10, $dark);
    $pdf->text(60 + $pdf->textWidth('Certificate No.: ', 'bold', 10), 248, $app['certificate_no'], 'regular', 10, $dark);
    $pdf->text($W - 60, 248, 'Date of issue: ' . date('d F Y', strtotime($app['decided_at'])), 'regular', 10, $dark, 'R');
    $pdf->text(60, 263, 'Reference No.: ' . $app['reference_no'], 'regular', 10, $muted);

    $y = 296;
    $left = 60;
    $width = $W - 120;

    if ($app['service_code'] === 'RECOMMEND') {
        $pdf->text($left, $y, 'To,', 'regular', 11, $dark);
        $y = $pdf->paragraph($left, $y + 16, 260, $d['addressed_to'], 'bold', 11, 15, $dark);
        $y += 14;
        $pdf->text($left, $y, 'Subject: Recommendation for ' . $d['recommendation_type'], 'bold', 11.5, $dark);
        $y += 28;
        $address = 'Ward No. ' . $app['citizen_ward'] . ', ' . $app['municipality'] . ', ' . $app['district'] . ' District';
        $body = 'This is to certify that ' . $app['citizen_name'] . ', holder of citizenship certificate no. ' . $app['citizen_ctz']
              . ', a resident of ' . $address . ', has applied to this office for a recommendation for the purpose of: '
              . $d['purpose'] . '.';
        $y = $pdf->paragraph($left, $y, $width, $body, 'regular', 11, 17, $dark);
        $y += 10;
        $y = $pdf->paragraph($left, $y, $width, 'Details provided by the applicant: ' . $d['details'], 'regular', 11, 17, $dark);
        $y += 10;
        $y = $pdf->paragraph($left, $y, $width, 'Based on the documents submitted and the records of this office, this recommendation is issued for the purpose stated above.', 'regular', 11, 17, $dark);
    } else {
        $intro = $app['service_code'] === 'BIRTH'
            ? 'This is to certify that the following birth has been registered in the birth register of this municipality, as per the Act Relating to National Identity Card and Vital Event Registration, 2076.'
            : 'This is to certify that the following death has been registered in the death register of this municipality, as per the Act Relating to National Identity Card and Vital Event Registration, 2076.';
        $y = $pdf->paragraph($left, $y, $width, $intro, 'regular', 11, 17, $dark);
        $y += 14;

        $rows = details_for_display($app, $d);
        $rows['Registered by (informant)'] = $app['citizen_name'];
        $rowH = 26;
        $labelW = 170;
        foreach ($rows as $label => $value) {
            $lines = $pdf->wrap((string) $value, 'bold', 10.5, $width - $labelW - 20);
            $h = max($rowH, 10 + 15 * count($lines));
            $pdf->rect($left, $y, $labelW, $h, 'B', [221, 227, 238], [240, 244, 251], 0.6);
            $pdf->rect($left + $labelW, $y, $width - $labelW, $h, 'S', [221, 227, 238], [255, 255, 255], 0.6);
            $pdf->text($left + 10, $y + 17, $label, 'regular', 10, $muted);
            $ly = $y + 17;
            foreach ($lines as $line) {
                $pdf->text($left + $labelW + 10, $ly, $line, 'bold', 10.5, $dark);
                $ly += 15;
            }
            $y += $h;
        }
    }

    if (!empty($app['admin_remarks'])) {
        $y += 18;
        $y = $pdf->paragraph($left, $y, $width, 'Remarks: ' . $app['admin_remarks'], 'italic', 10, 15, $muted);
    }

    // signature block
    $sy = max($y + 70, 660);
    $pdf->line($W - 240, $sy, $W - 60, $sy, 0.8, $dark);
    $pdf->text($W - 150, $sy + 15, $app['officer_name'] ?? 'Authorised Officer', 'bold', 10.5, $dark, 'C');
    $pdf->text($W - 150, $sy + 29, $app['officer_designation'] ?? '', 'regular', 9.5, $muted, 'C');
    $pdf->text($W - 150, $sy + 43, MUNICIPALITY_NAME, 'regular', 9.5, $muted, 'C');

    $pdf->rect(60, $sy - 30, 90, 90, 'S', [185, 198, 221], [255, 255, 255], 0.8);
    $pdf->text(105, $sy + 12, 'Office seal', 'italic', 9, [160, 170, 190], 'C');

    // footer
    $pdf->line(60, 770, $W - 60, 770, 0.6, [221, 227, 238]);
    $pdf->text($W / 2, 786, 'This certificate was issued online. Check that it is genuine at:', 'regular', 8.5, $muted, 'C');
    $pdf->text($W / 2, 799, absolute_url('verify.php?no=' . $app['certificate_no']), 'bold', 8.5, $blue, 'C');

    return $pdf->output($title . ' ' . $app['certificate_no']);
}
