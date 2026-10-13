<?php

declare(strict_types=1);

/**
 * Generates temporary Model Competition & Expo 2026 hero artwork.
 * Output: ovs-shopify-theme/assets/ovs-competition-2026-hero-wip.jpg (3421×340)
 */
$root = realpath(__DIR__.'/../../ovs-shopify-theme');
$sourceMecha = realpath(__DIR__.'/../storage/tmp-mock-crops/bannerImage02_long.jpg');
$output = $root.'/assets/ovs-competition-2026-hero-wip.jpg';
$fontDir = realpath(__DIR__.'/../storage/tmp-mock-crops/fonts');
$fontBold = $fontDir.'/ArialBold.ttf';
$fontCondensed = $fontDir.'/Impact.ttf';

if (! is_string($sourceMecha) || ! is_readable($sourceMecha)) {
    fwrite(STDERR, "Missing source mecha image: {$sourceMecha}\n");
    exit(1);
}

foreach ([$fontBold, $fontCondensed] as $fontPath) {
    if (! is_readable($fontPath)) {
        fwrite(STDERR, "Missing font: {$fontPath}\n");
        exit(1);
    }
}

$width = 3421;
$height = 340;

$canvas = imagecreatetruecolor($width, $height);
imagealphablending($canvas, true);
imagesavealpha($canvas, true);

$black = imagecolorallocate($canvas, 6, 8, 14);
imagefilledrectangle($canvas, 0, 0, $width, $height, $black);

// Subtle space gradient + stars
for ($y = 0; $y < $height; $y++) {
    $ratio = $y / max(1, $height - 1);
    $r = (int) (8 + (18 - 8) * $ratio);
    $g = (int) (10 + (22 - 10) * $ratio);
    $b = (int) (18 + (36 - 18) * $ratio);
    $line = imagecolorallocate($canvas, $r, $g, $b);
    imageline($canvas, 0, $y, $width, $y, $line);
}

mt_srand(2026);
for ($i = 0; $i < 180; $i++) {
    $sx = random_int(0, $width - 1);
    $sy = random_int(0, $height - 1);
    $alpha = random_int(40, 110);
    $star = imagecolorallocatealpha($canvas, 220, 230, 255, 127 - (int) ($alpha / 2));
    imagesetpixel($canvas, $sx, $sy, $star);
}

// OPV accent stripe (restrained)
$blue = imagecolorallocate($canvas, 0, 102, 204);
$yellow = imagecolorallocate($canvas, 255, 193, 7);
$red = imagecolorallocate($canvas, 230, 57, 70);
$stripeH = 3;
imagefilledrectangle($canvas, 0, 0, $width, $stripeH - 1, $blue);
imagefilledrectangle($canvas, 0, $stripeH, $width, ($stripeH * 2) - 1, $yellow);
imagefilledrectangle($canvas, 0, $stripeH * 2, $width, ($stripeH * 3) - 1, $red);

// Mecha photo — right side, using existing approved banner asset
$mecha = imagecreatefromjpeg($sourceMecha);
$srcW = imagesx($mecha);
$srcH = imagesy($mecha);

$targetH = (int) ($height * 1.35);
$targetW = (int) ($srcW * ($targetH / $srcH));
$scaled = imagecreatetruecolor($targetW, $targetH);
imagecopyresampled($scaled, $mecha, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

// Compose within the center-crop safe band (~1100–2300px at 1400px viewport).
$destX = 1380;
$destY = (int) (($height - $targetH) / 2) + 8;
imagecopy($canvas, $scaled, $destX, $destY, 0, 0, $targetW, $targetH);

// Localized darken behind title block (inside safe band)
$textBandLeft = 1100;
$textBandRight = 1880;
for ($x = $textBandLeft; $x < $textBandRight; $x++) {
    for ($y = 0; $y < $height; $y++) {
        $fade = 1.0 - (($x - $textBandLeft) / max(1, $textBandRight - $textBandLeft)) * 0.35;
        $overlay = imagecolorallocatealpha($canvas, 0, 0, 0, (int) (72 * $fade));
        imagefilledrectangle($canvas, $x, $y, $x, $y, $overlay);
    }
}

$white = imagecolorallocate($canvas, 255, 255, 255);
$muted = imagecolorallocate($canvas, 190, 198, 210);

$leftX = 1200;
$topY = 72;

$lines = [
    ['text' => 'MODEL', 'size' => 54, 'font' => $fontCondensed, 'color' => $white, 'y' => $topY],
    ['text' => 'COMPETITION', 'size' => 54, 'font' => $fontCondensed, 'color' => $white, 'y' => $topY + 58],
    ['text' => '& EXPO', 'size' => 54, 'font' => $fontCondensed, 'color' => $white, 'y' => $topY + 116],
    ['text' => '2026', 'size' => 34, 'font' => $fontBold, 'color' => $muted, 'y' => $topY + 182],
];

foreach ($lines as $line) {
    imagettftext(
        $canvas,
        $line['size'],
        0,
        $leftX,
        $line['y'],
        $line['color'],
        $line['font'],
        $line['text']
    );
}

// Huge diagonal WORK IN PROGRESS watermark — spans the full banner
$wipText = 'WORK IN PROGRESS';
$wipSize = 152;
$wipAngle = -22;
$wipBox = imagettfbbox($wipSize, $wipAngle, $fontCondensed, $wipText);
$wipW = abs($wipBox[2] - $wipBox[0]);
$wipH = abs($wipBox[7] - $wipBox[1]);
$wipX = (int) (($width - $wipW) / 2) - 60;
$wipY = (int) (($height + $wipH) / 2) + 28;
$wipShadow = imagecolorallocatealpha($canvas, 0, 0, 0, 115);
$wipColor = imagecolorallocatealpha($canvas, 255, 255, 255, 95);
imagettftext($canvas, $wipSize, $wipAngle, $wipX + 2, $wipY + 2, $wipShadow, $fontCondensed, $wipText);
imagettftext($canvas, $wipSize, $wipAngle, $wipX, $wipY, $wipColor, $fontCondensed, $wipText);

if (! is_dir(dirname($output))) {
    mkdir(dirname($output), 0775, true);
}

imagejpeg($canvas, $output, 92);

imagedestroy($canvas);
imagedestroy($mecha);
imagedestroy($scaled);

$info = getimagesize($output);
if ($info === false) {
    fwrite(STDERR, "Failed to write hero artwork\n");
    exit(1);
}

echo "Wrote {$output} ({$info[0]}x{$info[1]})\n";
