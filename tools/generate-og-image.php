<?php
// Usage: php generate-og-image.php <out.png>. Needs the GD extension.
$out = $argv[1] ?? 'og-superglobals.png';
$w = 1200; $h = 630;
$im = imagecreatetruecolor($w, $h);
imageantialias($im, true);
$bg = imagecolorallocate($im, 13, 15, 18);
imagefilledrectangle($im, 0, 0, $w, $h, $bg);
// soft diagonal glow from the green/blue theme accents
for ($y = 0; $y < $h; $y++) {
	for ($x = 0; $x < $w; $x += 4) {
		$t = max(0, 1 - hypot($x - 1100, $y - 60) / 700);
		$u = max(0, 1 - hypot($x - 100, $y - 600) / 600);
		$c = imagecolorallocate($im, (int) (13 + 21 * $t * 0.5 + 37 * $u * 0.3), (int) (15 + 182 * $t * 0.25 + 20 * $u), (int) (18 + 20 * $t + 235 * $u * 0.3));
		imagefilledrectangle($im, $x, $y, $x + 3, $y, $c);
	}
}
$green = imagecolorallocate($im, 34, 197, 94);
$white = imagecolorallocate($im, 248, 250, 252);
$muted = imagecolorallocate($im, 148, 163, 184);
imagefilledrectangle($im, 80, 120, 140, 126, $green);
$bold = '/System/Library/Fonts/Supplemental/Arial Bold.ttf';
$reg  = '/System/Library/Fonts/Supplemental/Arial.ttf';
imagettftext($im, 22, 0, 80, 175, $green, $bold, 'SUPERGLOBALS DEVELOPMENT');
imagettftext($im, 58, 0, 80, 275, $white, $bold, 'Web, AI & Backend');
imagettftext($im, 58, 0, 80, 350, $white, $bold, 'Engineering');
imagettftext($im, 26, 0, 80, 425, $muted, $reg, 'Complex backend systems, AI automation, security audits,');
imagettftext($im, 26, 0, 80, 465, $muted, $reg, 'migration and the Juslintek WordPress plugin suite.');
imagettftext($im, 22, 0, 80, 560, $white, $bold, 'superglobalsdevelopment.com');
imagepng($im, $out, 9);
