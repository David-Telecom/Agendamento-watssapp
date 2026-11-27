<?php
declare(strict_types=1);

header('Content-Type: image/png');
header('Cache-Control: no-cache, must-revalidate');

require_once __DIR__ . '/config/db.php';

$customLogo = __DIR__ . '/uploads/logo_custom.png';
if (is_file($customLogo) && is_readable($customLogo) && class_exists('finfo')) {
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo->file($customLogo);
    if (in_array($mimeType, ['image/png', 'image/jpeg'], true)) {
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . (string) filesize($customLogo));
        readfile($customLogo);
        exit;
    }
}

$statement = $pdo->prepare('SELECT nome_empresa, cor_primaria FROM config_loja ORDER BY id LIMIT 1');
$statement->execute();
$store = $statement->fetch() ?: ['nome_empresa' => 'Studio Bella', 'cor_primaria' => '#c026d3'];
$brandHex = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $store['cor_primaria'])
    ? substr((string) $store['cor_primaria'], 1)
    : 'c026d3';
$brandRed = hexdec(substr($brandHex, 0, 2));
$brandGreen = hexdec(substr($brandHex, 2, 2));
$brandBlue = hexdec(substr($brandHex, 4, 2));

if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor')) {
    if (!function_exists('gzcompress')) {
        echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/pN8AAAAASUVORK5CYII=', true);
        exit;
    }

    $width = 560;
    $height = 160;
    $pixels = str_repeat("\0", $width * $height * 4);
    $setPixel = static function (int $x, int $y, array $color) use (&$pixels, $width, $height): void {
        if ($x < 0 || $x >= $width || $y < 0 || $y >= $height) {
            return;
        }
        $offset = ($y * $width + $x) * 4;
        $pixels[$offset] = chr($color[0]);
        $pixels[$offset + 1] = chr($color[1]);
        $pixels[$offset + 2] = chr($color[2]);
        $pixels[$offset + 3] = chr($color[3]);
    };
    $drawLine = static function (int $x0, int $y0, int $x1, int $y1, array $color) use ($setPixel): void {
        $dx = abs($x1 - $x0);
        $sx = $x0 < $x1 ? 1 : -1;
        $dy = -abs($y1 - $y0);
        $sy = $y0 < $y1 ? 1 : -1;
        $error = $dx + $dy;
        while (true) {
            for ($offsetY = -1; $offsetY <= 1; $offsetY++) {
                for ($offsetX = -1; $offsetX <= 1; $offsetX++) {
                    $setPixel($x0 + $offsetX, $y0 + $offsetY, $color);
                }
            }
            if ($x0 === $x1 && $y0 === $y1) {
                break;
            }
            $doubleError = 2 * $error;
            if ($doubleError >= $dy) {
                $error += $dy;
                $x0 += $sx;
            }
            if ($doubleError <= $dx) {
                $error += $dx;
                $y0 += $sy;
            }
        }
    };
    $drawRing = static function (int $centerX, int $centerY, int $radiusX, int $radiusY, array $color) use ($setPixel): void {
        for ($degree = 0; $degree < 360; $degree++) {
            $radians = deg2rad($degree);
            $x = (int) round($centerX + cos($radians) * $radiusX);
            $y = (int) round($centerY + sin($radians) * $radiusY);
            for ($offsetY = -1; $offsetY <= 1; $offsetY++) {
                for ($offsetX = -1; $offsetX <= 1; $offsetX++) {
                    $setPixel($x + $offsetX, $y + $offsetY, $color);
                }
            }
        }
    };

    $gold = [201, 151, 105, 255];
    $rose = [191, 102, 125, 255];
    $brand = [$brandRed, $brandGreen, $brandBlue, 255];
    $ink = [75, 55, 63, 255];
    $muted = [125, 108, 113, 255];
    $drawRing(54, 72, 24, 24, $gold);
    $drawRing(98, 72, 24, 24, $rose);
    $drawLine(75, 64, 148, 22, $gold);
    $drawLine(77, 80, 148, 122, $rose);
    for ($y = 68; $y <= 76; $y++) {
        for ($x = 72; $x <= 80; $x++) {
            $setPixel($x, $y, $brand);
        }
    }
    for ($y = 70; $y <= 74; $y++) {
        for ($x = 74; $x <= 78; $x++) {
            $setPixel($x, $y, $gold);
        }
    }

    $glyphs = [
        'A' => ['01110', '10001', '10001', '11111', '10001', '10001', '10001'],
        'B' => ['11110', '10001', '10001', '11110', '10001', '10001', '11110'],
        'C' => ['01111', '10000', '10000', '10000', '10000', '10000', '01111'],
        'D' => ['11110', '10001', '10001', '10001', '10001', '10001', '11110'],
        'E' => ['11111', '10000', '10000', '11110', '10000', '10000', '11111'],
        'F' => ['11111', '10000', '10000', '11110', '10000', '10000', '10000'],
        'G' => ['01111', '10000', '10000', '10111', '10001', '10001', '01111'],
        'H' => ['10001', '10001', '10001', '11111', '10001', '10001', '10001'],
        'I' => ['11111', '00100', '00100', '00100', '00100', '00100', '11111'],
        'J' => ['00111', '00010', '00010', '00010', '10010', '10010', '01100'],
        'K' => ['10001', '10010', '10100', '11000', '10100', '10010', '10001'],
        'L' => ['10000', '10000', '10000', '10000', '10000', '10000', '11111'],
        'M' => ['10001', '11011', '10101', '10101', '10001', '10001', '10001'],
        'N' => ['10001', '11001', '10101', '10011', '10001', '10001', '10001'],
        'O' => ['01110', '10001', '10001', '10001', '10001', '10001', '01110'],
        'P' => ['11110', '10001', '10001', '11110', '10000', '10000', '10000'],
        'Q' => ['01110', '10001', '10001', '10001', '10101', '10010', '01101'],
        'R' => ['11110', '10001', '10001', '11110', '10100', '10010', '10001'],
        'S' => ['01111', '10000', '10000', '01110', '00001', '00001', '11110'],
        'T' => ['11111', '00100', '00100', '00100', '00100', '00100', '00100'],
        'U' => ['10001', '10001', '10001', '10001', '10001', '10001', '01110'],
        'V' => ['10001', '10001', '10001', '10001', '10001', '01010', '00100'],
        'W' => ['10001', '10001', '10001', '10101', '10101', '10101', '01010'],
        'X' => ['10001', '10001', '01010', '00100', '01010', '10001', '10001'],
        'Y' => ['10001', '10001', '01010', '00100', '00100', '00100', '00100'],
        'Z' => ['11111', '00001', '00010', '00100', '01000', '10000', '11111'],
        '0' => ['01110', '10001', '10011', '10101', '11001', '10001', '01110'],
        '1' => ['00100', '01100', '00100', '00100', '00100', '00100', '01110'],
        '2' => ['01110', '10001', '00001', '00010', '00100', '01000', '11111'],
        '3' => ['11110', '00001', '00001', '01110', '00001', '00001', '11110'],
        '4' => ['00010', '00110', '01010', '10010', '11111', '00010', '00010'],
        '5' => ['11111', '10000', '10000', '11110', '00001', '00001', '11110'],
        '6' => ['01110', '10000', '10000', '11110', '10001', '10001', '01110'],
        '7' => ['11111', '00001', '00010', '00100', '01000', '01000', '01000'],
        '8' => ['01110', '10001', '10001', '01110', '10001', '10001', '01110'],
        '9' => ['01110', '10001', '10001', '01111', '00001', '00001', '01110'],
        '-' => ['00000', '00000', '00000', '11111', '00000', '00000', '00000'],
        '.' => ['00000', '00000', '00000', '00000', '00000', '00110', '00110'],
        '&' => ['01100', '10010', '10100', '01000', '10101', '10010', '01101'],
        ' ' => ['00000', '00000', '00000', '00000', '00000', '00000', '00000'],
    ];
    $drawText = static function (string $text, int $startX, int $startY, int $scale, array $color) use ($glyphs, $setPixel): void {
        $cursorX = $startX;
        foreach (str_split($text) as $character) {
            foreach ($glyphs[$character] ?? $glyphs[' '] as $rowIndex => $row) {
                for ($column = 0; $column < 5; $column++) {
                    if ($row[$column] !== '1') {
                        continue;
                    }
                    for ($offsetY = 0; $offsetY < $scale; $offsetY++) {
                        for ($offsetX = 0; $offsetX < $scale; $offsetX++) {
                            $setPixel(
                                $cursorX + $column * $scale + $offsetX,
                                $startY + $rowIndex * $scale + $offsetY,
                                $color
                            );
                        }
                    }
                }
            }
            $cursorX += 6 * $scale;
        }
    };

    $businessName = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $store['nome_empresa']) ?: 'Studio Bella';
    $businessName = strtoupper(preg_replace('/[^A-Za-z0-9 .&-]/', ' ', $businessName) ?? 'STUDIO BELLA');
    $businessName = trim(substr($businessName, 0, 30));
    $drawText($businessName === '' ? 'STUDIO BELLA' : $businessName, 174, 53, 2, $ink);
    $drawText('BELEZA - CUIDADO - BEM-ESTAR', 176, 99, 1, $muted);

    $rawImage = '';
    for ($row = 0; $row < $height; $row++) {
        $rawImage .= "\0" . substr($pixels, $row * $width * 4, $width * 4);
    }
    $pngChunk = static function (string $type, string $data): string {
        $chunk = $type . $data;
        return pack('N', strlen($data)) . $chunk . pack('H*', hash('crc32b', $chunk));
    };
    echo "\x89PNG\r\n\x1a\n"
        . $pngChunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0))
        . $pngChunk('IDAT', gzcompress($rawImage, 9))
        . $pngChunk('IEND', '');
    exit;
}

$image = imagecreatetruecolor(560, 160);
imagesavealpha($image, true);
imagealphablending($image, false);
$transparent = imagecolorallocatealpha($image, 255, 255, 255, 127);
imagefill($image, 0, 0, $transparent);
imagealphablending($image, true);

$gold = imagecolorallocate($image, 201, 151, 105);
$rose = imagecolorallocate($image, 191, 102, 125);
$brand = imagecolorallocate($image, $brandRed, $brandGreen, $brandBlue);
$ink = imagecolorallocate($image, 75, 55, 63);
$muted = imagecolorallocate($image, 125, 108, 113);

imagearc($image, 54, 72, 48, 48, 0, 360, $gold);
imagearc($image, 98, 72, 48, 48, 0, 360, $rose);
imagearc($image, 54, 72, 42, 42, 0, 360, $gold);
imagearc($image, 98, 72, 42, 42, 0, 360, $rose);
imageline($image, 75, 64, 148, 22, $gold);
imageline($image, 77, 80, 148, 122, $rose);
imagefilledellipse($image, 76, 72, 9, 9, $brand);
imagefilledellipse($image, 76, 72, 4, 4, $gold);

$fontPaths = [
    '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
    '/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf',
    '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
];
$fontPath = null;
foreach ($fontPaths as $candidate) {
    if (is_file($candidate) && is_readable($candidate)) {
        $fontPath = $candidate;
        break;
    }
}

$businessName = trim((string) $store['nome_empresa']);
if ($fontPath !== null && function_exists('imagettftext')) {
    $businessName = mb_substr($businessName, 0, 34, 'UTF-8');
    imagettftext($image, 23, 0, 177, 76, $ink, $fontPath, $businessName);
    imagettftext($image, 11, 0, 179, 104, $muted, $fontPath, 'BELEZA  ·  CUIDADO  ·  BEM-ESTAR');
} else {
    $businessName = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $businessName) ?: 'Studio Bella';
    imagestring($image, 5, 176, 55, substr($businessName, 0, 40), $ink);
    imagestring($image, 2, 178, 83, 'BELEZA  -  CUIDADO  -  BEM-ESTAR', $muted);
}

imagepng($image);
imagedestroy($image);
