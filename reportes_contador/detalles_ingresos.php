
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

ini_set('display_errors', '0');

if (!isset($_SESSION['id_usuario'])) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Sesion no iniciada.";
    exit;
}

date_default_timezone_set('America/Mexico_City');

if (!isset($pdo)) {
    $posibles_conexiones = [
        __DIR__ . '/../conexion.php',
        __DIR__ . '/../db.php',
        __DIR__ . '/../config/conexion.php',
        __DIR__ . '/../config/db.php',
        __DIR__ . '/../includes/conexion.php',
        __DIR__ . '/../includes/db.php'
    ];
    foreach ($posibles_conexiones as $ruta_conn) {
        if (file_exists($ruta_conn)) {
            ob_start();
            require_once $ruta_conn;
            ob_end_clean();
            break;
        }
    }
}

if (!isset($pdo)) {
    $pdo = new PDO(
        'mysql:host=localhost;dbname=datasys;charset=utf8mb4',
        'root',
        '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
}

function formatear_nombre_caja($caja_raw) {
    $txt = trim((string)$caja_raw);
    if ($txt === '' || $txt === '-') {
        return '-';
    }
    if (preg_match('/^caja[_\s-]*(\d+)$/i', $txt, $m)) {
        return 'Caja ' . (int)$m[1];
    }
    $limpio = preg_replace('/[_-]+/', ' ', $txt);
    return mb_convert_case(trim($limpio), MB_CASE_TITLE, 'UTF-8');
}

function pdf_limpiar($txt) {
    $s = (string)$txt;
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s);
        if ($converted !== false) {
            $s = $converted;
        } else {
            $s = preg_replace('/[^ -~]/', '', $s);
        }
    } else {
        $s = preg_replace('/[^ -~]/', '', $s);
    }
    $s = str_replace('\\', '\\\\', $s);
    $s = str_replace('(', '\\(', $s);
    $s = str_replace(')', '\\)', $s);
    return $s;
}

class PdfSimpleHorizontal {
    private $w = 792.0;
    private $h = 612.0;
    private $margin = 28.0;
    private $y;
    private $pages = [];
    private $current = '';
    private $images = [];

    public function __construct() {
        $this->addPage();
    }

    public function addPage() {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
        }
        $this->current = '';
        $this->y = $this->h - $this->margin;
    }

    public function ensureSpace($needed) {
        if ($this->y - $needed < $this->margin) {
            $this->addPage();
        }
    }

    public function text($x, $y, $txt, $font = 'F1', $size = 9) {
        $esc = pdf_limpiar($txt);
        $this->current .= "BT /{$font} " . number_format($size, 1, '.', '') . " Tf " . number_format($x, 2, '.', '') . " " . number_format($y, 2, '.', '') . " Td ({$esc}) Tj ET\n";
    }

    public function rectFill($x, $yTop, $w, $h, $gray = 0.93) {
        $yBot = $yTop - $h;
        $this->current .= "q " . number_format($gray, 2, '.', '') . " g " . number_format($x, 2, '.', '') . " " . number_format($yBot, 2, '.', '') . " " . number_format($w, 2, '.', '') . " " . number_format($h, 2, '.', '') . " re f Q\n";
    }

    public function rectStroke($x, $yTop, $w, $h, $gray = 0.35) {
        $yBot = $yTop - $h;
        $this->current .= "q " . number_format($gray, 2, '.', '') . " G 0.6 w " . number_format($x, 2, '.', '') . " " . number_format($yBot, 2, '.', '') . " " . number_format($w, 2, '.', '') . " " . number_format($h, 2, '.', '') . " re S Q\n";
    }

    public function heading($title) {
        $this->ensureSpace(24);
        $this->text($this->margin, $this->y - 12, $title, 'F2', 11);
        $this->y -= 20;
    }

    public function subtitle($line) {
        $this->ensureSpace(16);
        $this->text($this->margin, $this->y - 10, $line, 'F1', 8.5);
        $this->y -= 16;
    }

    public function drawTable($headers, $rows, $aligns, $colWidths = null, $boldRows = [], $mergedRows = [], $rowAligns = []) {
        $n = count($headers);
        if ($n === 0) return;

        $availW = $this->w - ($this->margin * 2);
        if (!$colWidths || count($colWidths) !== $n) {
            $colWidths = array_fill(0, $n, $availW / $n);
        } else {
            $sumW = array_sum($colWidths);
            if ($sumW > 0) {
                $factor = $availW / $sumW;
                foreach ($colWidths as $k => $cw) {
                    $colWidths[$k] = $cw * $factor;
                }
            }
        }

        $baseRowH = 18.0;
        $fontSize = ($n > 8) ? 7.8 : 8.5;
        $lineH = ($n > 8) ? 9.5 : 10.2;

        $wrapCellText = function($txt, $w, $fSize) {
            $raw = (string)$txt;
            if ($raw === '') return [''];
            $maxChars = max(3, (int)floor(($w - 8) / ($fSize * 0.46)));
            $paragraphs = explode("\n", $raw);
            $lines = [];
            foreach ($paragraphs as $para) {
                $para = trim($para);
                if ($para === '') {
                    $lines[] = '';
                    continue;
                }
                if (mb_strlen($para, 'UTF-8') <= $maxChars) {
                    $lines[] = $para;
                    continue;
                }
                $remaining = $para;
                while (mb_strlen($remaining, 'UTF-8') > $maxChars) {
                    $chunk = mb_substr($remaining, 0, $maxChars, 'UTF-8');
                    $lastSpace = mb_strrpos($chunk, ' ', 0, 'UTF-8');
                    if ($lastSpace !== false && $lastSpace >= max(2, (int)floor($maxChars * 0.45))) {
                        $part = mb_substr($remaining, 0, $lastSpace, 'UTF-8');
                        $remaining = ltrim(mb_substr($remaining, $lastSpace + 1, null, 'UTF-8'));
                    } else {
                        $part = $chunk;
                        $remaining = mb_substr($remaining, $maxChars, null, 'UTF-8');
                    }
                    $lines[] = $part;
                }
                if ($remaining !== '') {
                    $lines[] = $remaining;
                }
            }
            return !empty($lines) ? $lines : [''];
        };

        $drawHeader = function() use ($headers, $colWidths, $baseRowH, $fontSize) {
            $this->ensureSpace($baseRowH + 4);
            $x = $this->margin;
            $yTop = $this->y;
            for ($i = 0; $i < count($headers); $i++) {
                $w = $colWidths[$i];
                $this->rectFill($x, $yTop, $w, $baseRowH, 0.90);
                $this->rectStroke($x, $yTop, $w, $baseRowH, 0.45);
                $label = (string)$headers[$i];
                $maxChars = max(4, (int)floor(($w - 5) / ($fontSize * 0.44)));
                if (mb_strlen($label, 'UTF-8') > $maxChars) {
                    $label = mb_substr($label, 0, max(1, $maxChars - 1), 'UTF-8') . '.';
                }
                $tx = $x + 3.5;
                $this->text($tx, $yTop - 11.8, $label, 'F2', $fontSize);
                $x += $w;
            }
            $this->y -= $baseRowH;
        };

        $drawHeader();

        foreach ($rows as $rIdx => $row) {
            $isBold = in_array($rIdx, $boldRows, true);
            $mergedSpan = isset($mergedRows[$rIdx]) ? (int)$mergedRows[$rIdx] : 0;
            $forceRowAlign = $rowAligns[$rIdx] ?? null;

            $cellLinesMap = [];
            $maxLines = 1;

            if ($mergedSpan > 1 && $mergedSpan <= $n) {
                $spanW = 0.0;
                for ($k = 0; $k < $mergedSpan; $k++) {
                    $spanW += $colWidths[$k];
                }
                $spanLines = $wrapCellText(isset($row[0]) ? (string)$row[0] : '', $spanW, $fontSize);
                $cellLinesMap[0] = $spanLines;
                if (count($spanLines) > $maxLines) $maxLines = count($spanLines);

                for ($i = $mergedSpan; $i < $n; $i++) {
                    $w = $colWidths[$i];
                    $cLines = $wrapCellText(isset($row[$i]) ? (string)$row[$i] : '', $w, $fontSize);
                    $cellLinesMap[$i] = $cLines;
                    if (count($cLines) > $maxLines) $maxLines = count($cLines);
                }
            } else {
                for ($i = 0; $i < $n; $i++) {
                    $w = $colWidths[$i];
                    $cLines = $wrapCellText(isset($row[$i]) ? (string)$row[$i] : '', $w, $fontSize);
                    $cellLinesMap[$i] = $cLines;
                    if (count($cLines) > $maxLines) $maxLines = count($cLines);
                }
            }

            $rowH = max($baseRowH, 6.5 + ($maxLines * $lineH));

            if ($this->y - $rowH < $this->margin) {
                $this->addPage();
                $drawHeader();
            }

            $x = $this->margin;
            $yTop = $this->y;

            if ($isBold) {
                $this->rectFill($x, $yTop, array_sum($colWidths), $rowH, 0.96);
            }

            if ($mergedSpan > 1 && $mergedSpan <= $n) {
                $spanW = 0.0;
                for ($k = 0; $k < $mergedSpan; $k++) {
                    $spanW += $colWidths[$k];
                }
                $this->rectStroke($x, $yTop, $spanW, $rowH, 0.50);
                $alSpan = $forceRowAlign ?? 'L';
                $lines0 = $cellLinesMap[0] ?? [''];
                foreach ($lines0 as $lIdx => $lineTxt) {
                    $txSpan = $x + 4;
                    if ($alSpan === 'R') {
                        $charFactor = ($isBold ? 0.56 : 0.50);
                        $approxWSpan = strlen(pdf_limpiar($lineTxt)) * ($fontSize * $charFactor);
                        $txSpan = max($x + 4, $x + $spanW - 6 - $approxWSpan);
                    }
                    $this->text($txSpan, $yTop - 11.8 - ($lIdx * $lineH), $lineTxt, $isBold ? 'F2' : 'F1', $fontSize);
                }

                $curX = $x + $spanW;
                for ($i = $mergedSpan; $i < $n; $i++) {
                    $w = $colWidths[$i];
                    $this->rectStroke($curX, $yTop, $w, $rowH, 0.50);
                    $al = $aligns[$i] ?? 'L';
                    $linesI = $cellLinesMap[$i] ?? [''];
                    foreach ($linesI as $lIdx => $lineTxt) {
                        $tx = $curX + 4;
                        if ($al === 'R') {
                            $charFactorCell = ($isBold ? 0.56 : 0.50);
                            $approxWCell = strlen(pdf_limpiar($lineTxt)) * ($fontSize * $charFactorCell);
                            $tx = max($curX + 4, $curX + $w - 5 - $approxWCell);
                        }
                        $this->text($tx, $yTop - 11.8 - ($lIdx * $lineH), $lineTxt, $isBold ? 'F2' : 'F1', $fontSize);
                    }
                    $curX += $w;
                }
            } else {
                for ($i = 0; $i < $n; $i++) {
                    $w = $colWidths[$i];
                    $this->rectStroke($x, $yTop, $w, $rowH, 0.50);
                    $linesI = $cellLinesMap[$i] ?? [''];
                    foreach ($linesI as $lIdx => $lineTxt) {
                        $tx = $x + 4;
                        $this->text($tx, $yTop - 11.8 - ($lIdx * $lineH), $lineTxt, $isBold ? 'F2' : 'F1', $fontSize);
                    }
                    $x += $w;
                }
            }
            $this->y -= $rowH;
        }
        $this->y -= 10;
    }

    private function decodePngFallback($bin) {
        if (!is_string($bin) || strlen($bin) < 24 || substr($bin, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return null;
        }
        $pos = 8;
        $len = strlen($bin);
        $w = 0; $h = 0; $bitDepth = 0; $colorType = 0;
        $idat = '';
        while ($pos + 12 <= $len) {
            $chunkLen = unpack('N', substr($bin, $pos, 4))[1];
            $chunkType = substr($bin, $pos + 4, 4);
            $chunkData = substr($bin, $pos + 8, $chunkLen);
            $pos += 12 + $chunkLen;
            if ($chunkType === 'IHDR' && $chunkLen >= 13) {
                $ihdr = unpack('Nw/Nh/Cbit/Ccolor/Ccomp/Cfilter/Cinterlace', $chunkData);
                $w = (int)$ihdr['w'];
                $h = (int)$ihdr['h'];
                $bitDepth = (int)$ihdr['bit'];
                $colorType = (int)$ihdr['color'];
                if ((int)$ihdr['interlace'] !== 0 || $bitDepth !== 8) {
                    return null;
                }
            } elseif ($chunkType === 'IDAT') {
                $idat .= $chunkData;
            } elseif ($chunkType === 'IEND') {
                break;
            }
        }
        if ($w <= 0 || $h <= 0 || $idat === '' || !function_exists('gzuncompress')) {
            return null;
        }
        $raw = @gzuncompress($idat);
        if ($raw === false) {
            return null;
        }
        // colorType: 2 = RGB (3 bpp), 6 = RGBA (4 bpp)
        if ($colorType === 2) {
            $bpp = 3;
            $hasAlpha = false;
        } elseif ($colorType === 6) {
            $bpp = 4;
            $hasAlpha = true;
        } else {
            return null;
        }
        $stride = $w * $bpp;
        if (strlen($raw) !== ($stride + 1) * $h) {
            return null;
        }
        $paeth = function($a, $b, $c) {
            $p = $a + $b - $c;
            $pa = abs($p - $a);
            $pb = abs($p - $b);
            $pc = abs($p - $c);
            if ($pa <= $pb && $pa <= $pc) return $a;
            if ($pb <= $pc) return $b;
            return $c;
        };
        $recon = [];
        for ($y = 0; $y < $h; $y++) {
            $filterType = ord($raw[$y * ($stride + 1)]);
            $lineStart = $y * ($stride + 1) + 1;
            $row = [];
            for ($i = 0; $i < $stride; $i++) {
                $x = ord($raw[$lineStart + $i]);
                $a = ($i >= $bpp) ? $row[$i - $bpp] : 0;
                $b = ($y > 0) ? $recon[$y - 1][$i] : 0;
                $c = ($y > 0 && $i >= $bpp) ? $recon[$y - 1][$i - $bpp] : 0;
                if ($filterType === 0) $val = $x;
                elseif ($filterType === 1) $val = ($x + $a) & 0xFF;
                elseif ($filterType === 2) $val = ($x + $b) & 0xFF;
                elseif ($filterType === 3) $val = ($x + (($a + $b) >> 1)) & 0xFF;
                elseif ($filterType === 4) $val = ($x + $paeth($a, $b, $c)) & 0xFF;
                else return null;
                $row[] = $val;
            }
            $recon[] = $row;
        }
        $rgbOut = '';
        $alphaOut = '';
        for ($y = 0; $y < $h; $y++) {
            $row = $recon[$y];
            for ($x = 0; $x < $w; $x++) {
                $idx = $x * $bpp;
                $r = $row[$idx];
                $g = $row[$idx + 1];
                $b = $row[$idx + 2];
                $aByte = $hasAlpha ? $row[$idx + 3] : 255;
                if ($aByte < 255) {
                    $af = $aByte / 255.0;
                    $r = (int)round($r * $af + 255 * (1.0 - $af));
                    $g = (int)round($g * $af + 255 * (1.0 - $af));
                    $b = (int)round($b * $af + 255 * (1.0 - $af));
                }
                $rgbOut .= chr($r) . chr($g) . chr($b);
                if ($hasAlpha) {
                    $alphaOut .= chr($aByte);
                }
            }
        }
        return ['w' => $w, 'h' => $h, 'rgb' => $rgbOut, 'alpha' => $hasAlpha ? $alphaOut : null];
    }

    public function drawSingleRowTable($leftText, $rightText, $colWidths = [606, 130]) {
        $availW = $this->w - ($this->margin * 2);
        $sumW = array_sum($colWidths);
        if ($sumW > 0) {
            $factor = $availW / $sumW;
            foreach ($colWidths as $k => $cw) {
                $colWidths[$k] = $cw * $factor;
            }
        }
        $rowH = 20.0;
        $fontSize = 9.0;
        $this->ensureSpace($rowH + 4);
        $x = $this->margin;
        $yTop = $this->y;

        $this->rectFill($x, $yTop, array_sum($colWidths), $rowH, 0.90);

        // Columna 1 (GRAN TOTAL:)
        $w1 = $colWidths[0];
        $this->rectStroke($x, $yTop, $w1, $rowH, 0.45);
        $this->text($x + 4, $yTop - 13.0, (string)$leftText, 'F2', $fontSize);

        // Columna 2 (Monto total)
        $w2 = $colWidths[1];
        $x2 = $x + $w1;
        $this->rectStroke($x2, $yTop, $w2, $rowH, 0.45);
        $this->text($x2 + 4, $yTop - 13.0, (string)$rightText, 'F2', $fontSize);

        $this->y -= ($rowH + 10);
    }

    public function drawImageRight($paths, $maxW = 150.0, $maxH = 44.0) {
        $allCandidates = (array)$paths;
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $docRoot = rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\');
            $allCandidates[] = $docRoot . '/logotipo/logo.png';
            $scriptDir = trim((string)dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
            if ($scriptDir !== '') {
                $parts = explode('/', $scriptDir);
                $allCandidates[] = $docRoot . '/' . $parts[0] . '/logotipo/logo.png';
            }
        }

        $chosen = null;
        foreach ($allCandidates as $p) {
            if ($p && is_file($p) && is_readable($p)) {
                $chosen = $p;
                break;
            }
        }

        if (!$chosen) {
            $dir = __DIR__;
            for ($up = 0; $up < 4; $up++) {
                $candidate = $dir . '/logotipo/logo.png';
                if (is_file($candidate) && is_readable($candidate)) {
                    $chosen = $candidate;
                    break;
                }
                $parent = dirname($dir);
                if ($parent === $dir) break;
                $dir = $parent;
            }
        }

        $drawW = 110.0;
        $drawH = 34.0;
        $x = $this->w - $this->margin - $drawW;
        $yTop = ($this->h - $this->margin) - 2.0;
        $yBot = $yTop - $drawH;

        if (!$chosen) {
            return;
        }

        $imgInfo = @getimagesize($chosen);
        if (!$imgInfo || empty($imgInfo[0]) || empty($imgInfo[1])) {
            return;
        }

        $origW = (float)$imgInfo[0];
        $origH = (float)$imgInfo[1];
        $mime = $imgInfo['mime'] ?? '';

        $scale = min($maxW / $origW, $maxH / $origH, 1.0);
        $drawW = max(12.0, $origW * $scale);
        $drawH = max(12.0, $origH * $scale);
        $x = $this->w - $this->margin - $drawW;
        $yBot = $yTop - $drawH;

        $rgbRaw = null;
        $alphaRaw = null;
        $wPx = (int)$origW;
        $hPx = (int)$origH;

        $rawImg = @file_get_contents($chosen);
        if ($rawImg !== false && $rawImg !== '' && !function_exists('imagecreatefromstring')) {
            $decoded = $this->decodePngFallback($rawImg);
            if (is_array($decoded)) {
                $wPx = $decoded['w'];
                $hPx = $decoded['h'];
                $rgbRaw = $decoded['rgb'];
                $alphaRaw = $decoded['alpha'];
            }
        }

        if ($rgbRaw === null && function_exists('imagecreatefromstring')) {
            $rawImg = @file_get_contents($chosen);
            $im = $rawImg ? @imagecreatefromstring($rawImg) : false;
            if ($im) {
                $wPx = imagesx($im);
                $hPx = imagesy($im);
                if ($wPx > 320 || $hPx > 140) {
                    $rScale = min(320.0 / $wPx, 140.0 / $hPx);
                    $nw = max(1, (int)round($wPx * $rScale));
                    $nh = max(1, (int)round($hPx * $rScale));
                    $resized = imagecreatetruecolor($nw, $nh);
                    if (function_exists('imagealphablending')) {
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                    }
                    imagecopyresampled($resized, $im, 0, 0, 0, 0, $nw, $nh, $wPx, $hPx);
                    imagedestroy($im);
                    $im = $resized;
                    $wPx = $nw;
                    $hPx = $nh;
                }

                $isTrueColor = function_exists('imageistruecolor') ? imageistruecolor($im) : true;
                $rgb = '';
                $alpha = '';
                $hasAlpha = ($mime === 'image/png');
                for ($py = 0; $py < $hPx; $py++) {
                    for ($px = 0; $px < $wPx; $px++) {
                        $val = imagecolorat($im, $px, $py);
                        if ($isTrueColor) {
                            $r = ($val >> 16) & 0xFF;
                            $g = ($val >> 8) & 0xFF;
                            $b = $val & 0xFF;
                            $aGd = ($val >> 24) & 0x7F;
                        } else {
                            $c = @imagecolorsforindex($im, $val);
                            $r = isset($c['red']) ? (int)$c['red'] : 0;
                            $g = isset($c['green']) ? (int)$c['green'] : 0;
                            $b = isset($c['blue']) ? (int)$c['blue'] : 0;
                            $aGd = isset($c['alpha']) ? (int)$c['alpha'] : 0;
                        }
                        $alphaByte = (int)round(((127 - $aGd) / 127) * 255);
                        if ($alphaByte < 255) {
                            $af = $alphaByte / 255.0;
                            $r = (int)round($r * $af + 255 * (1.0 - $af));
                            $g = (int)round($g * $af + 255 * (1.0 - $af));
                            $b = (int)round($b * $af + 255 * (1.0 - $af));
                        }
                        $rgb .= chr($r) . chr($g) . chr($b);
                        $alpha .= chr($alphaByte);
                    }
                }
                imagedestroy($im);
                $rgbRaw = $rgb;
                $alphaRaw = $hasAlpha ? $alpha : null;
            }
        }

        if ($rgbRaw === null || $rgbRaw === '') {
            return;
        }

        $useFlate = function_exists('gzcompress');
        $rgbStream = $useFlate ? @gzcompress($rgbRaw, 6) : $rgbRaw;
        $alphaStream = ($alphaRaw !== null) ? ($useFlate ? @gzcompress($alphaRaw, 6) : $alphaRaw) : null;
        if ($rgbStream === false) {
            $rgbStream = $rgbRaw;
            $useFlate = false;
        }
        if ($alphaStream === false) {
            $alphaStream = $alphaRaw;
        }

        $imgIndex = count($this->images) + 1;
        $imgAlias = 'Im' . $imgIndex;

        $this->images[] = [
            'alias' => $imgAlias,
            'wPx' => $wPx,
            'hPx' => $hPx,
            'rgbData' => $rgbStream,
            'alphaData' => $alphaStream,
            'flate' => $useFlate
        ];

        $this->current .= "q "
            . number_format($drawW, 2, '.', '') . " 0 0 "
            . number_format($drawH, 2, '.', '') . " "
            . number_format($x, 2, '.', '') . " "
            . number_format($yBot, 2, '.', '') . " cm /{$imgAlias} Do Q
";
    }

    public function outputPdf() {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
        }
        if (empty($this->pages)) {
            $this->pages[] = '';
        }

        $objects = [];
        $catalogId = 1;
        $pagesId = 2;
        $font1Id = 3;
        $font2Id = 4;

        $objects[$catalogId] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";
        $objects[$font1Id] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[$font2Id] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        $nextId = 5;
        $xObjectEntries = [];
        foreach ($this->images as $imgInfo) {
            $filterPart = !empty($imgInfo['flate']) ? " /Filter /FlateDecode" : "";
            $smaskId = null;
            if (!empty($imgInfo['alphaData'])) {
                $smaskId = $nextId++;
                $objects[$smaskId] = "<< /Type /XObject /Subtype /Image /Width {$imgInfo['wPx']} /Height {$imgInfo['hPx']} /ColorSpace /DeviceGray /BitsPerComponent 8{$filterPart} /Length " . strlen($imgInfo['alphaData']) . " >>
stream
" . $imgInfo['alphaData'] . "
endstream";
            }
            $imgObjId = $nextId++;
            $smaskPart = $smaskId ? " /SMask {$smaskId} 0 R" : "";
            $objects[$imgObjId] = "<< /Type /XObject /Subtype /Image /Width {$imgInfo['wPx']} /Height {$imgInfo['hPx']} /ColorSpace /DeviceRGB /BitsPerComponent 8{$filterPart}{$smaskPart} /Length " . strlen($imgInfo['rgbData']) . " >>
stream
" . $imgInfo['rgbData'] . "
endstream";
            $xObjectEntries[] = "/{$imgInfo['alias']} {$imgObjId} 0 R";
        }
        $xObjectStr = !empty($xObjectEntries) ? " /XObject << " . implode(' ', $xObjectEntries) . " >>" : "";

        $pageIds = [];

        foreach ($this->pages as $streamContent) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageIds[] = $pageId;

            $objects[$contentId] = "<< /Length " . strlen($streamContent) . " >>
stream
" . $streamContent . "endstream";
            $objects[$pageId] = "<< /Type /Page /Parent {$pagesId} 0 R /MediaBox [0 0 " . number_format($this->w, 1, '.', '') . " " . number_format($this->h, 1, '.', '') . "] /Resources << /Font << /F1 {$font1Id} 0 R /F2 {$font2Id} 0 R >>{$xObjectStr} >> /Contents {$contentId} 0 R >>";
        }

        $kidsStr = implode(' ', array_map(function($id) { return $id . ' 0 R'; }, $pageIds));
        $objects[$pagesId] = "<< /Type /Pages /Kids [{$kidsStr}] /Count " . count($pageIds) . " >>";

        ksort($objects);
        $pdf = "%PDF-1.4
";
        $offsets = [0];

        foreach ($objects as $objId => $objBody) {
            $offsets[$objId] = strlen($pdf);
            $pdf .= $objId . " 0 obj
" . $objBody . "
endobj
";
        }

        $xrefPos = strlen($pdf);
        $maxObj = max(array_keys($objects));
        $pdf .= "xref
0 " . ($maxObj + 1) . "
";
        $pdf .= "0000000000 65535 f 
";
        for ($i = 1; $i <= $maxObj; $i++) {
            $off = isset($offsets[$i]) ? $offsets[$i] : 0;
            $pdf .= sprintf("%010d 00000 n 
", $off);
        }

        $pdf .= "trailer
<< /Size " . ($maxObj + 1) . " /Root {$catalogId} 0 R >>
startxref
{$xrefPos}
%%EOF";
        return $pdf;
    }
}



try {
    $periodo = isset($_GET['periodo']) ? trim($_GET['periodo']) : 'mes';
    $hoy = date('Y-m-d');

    switch ($periodo) {
        case 'hoy':
            $fecha_inicio = $hoy;
            $fecha_fin = $hoy;
            break;
        case 'semana':
            $fecha_inicio = date('Y-m-d', strtotime('monday this week'));
            $fecha_fin = date('Y-m-d', strtotime('sunday this week'));
            break;
        case 'anio':
            $fecha_inicio = date('Y-01-01');
            $fecha_fin = date('Y-12-31');
            break;
        case 'todo':
            $fecha_inicio = '2000-01-01';
            $fecha_fin = '2099-12-31';
            break;
        case 'personalizado':
            $fecha_inicio = !empty($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-01');
            $fecha_fin = !empty($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-t');
            break;
        case 'mes':
        default:
            $periodo = 'mes';
            $fecha_inicio = date('Y-m-01');
            $fecha_fin = date('Y-m-t');
            break;
    }

    if ($fecha_inicio > $fecha_fin) {
        $tmp = $fecha_inicio;
        $fecha_inicio = $fecha_fin;
        $fecha_fin = $tmp;
    }

    $dt_inicio = $fecha_inicio . ' 00:00:00';
    $dt_fin = $fecha_fin . ' 23:59:59';

    $filtro_tipo_raw = isset($_GET['tipo']) ? trim($_GET['tipo']) : '';
    $filtro_tipo = in_array($filtro_tipo_raw, ['todos', 'estancia', 'servicio'], true) ? $filtro_tipo_raw : 'todos';
    $filtro_metodo = isset($_GET['metodo_pago']) ? trim($_GET['metodo_pago']) : '';
    $filtro_usuario = (isset($_GET['id_usuario']) && $_GET['id_usuario'] !== '') ? (int)$_GET['id_usuario'] : 0;
    $filtro_turno = (isset($_GET['id_turno']) && $_GET['id_turno'] !== '') ? (int)$_GET['id_turno'] : 0;
    $filtro_caja = isset($_GET['caja']) ? trim($_GET['caja']) : '';

    if ($filtro_turno > 0) {
        $stmtTurnoInfo = $pdo->prepare("SELECT fecha_inicio, fecha_fin FROM turnos WHERE id_turno = :id_turno LIMIT 1");
        $stmtTurnoInfo->execute(['id_turno' => $filtro_turno]);
        $trnRow = $stmtTurnoInfo->fetch(PDO::FETCH_ASSOC);
        if ($trnRow) {
            $tIniF = !empty($trnRow['fecha_inicio']) ? date('Y-m-d', strtotime($trnRow['fecha_inicio'])) : '';
            $tFinF = !empty($trnRow['fecha_fin']) ? date('Y-m-d', strtotime($trnRow['fecha_fin'])) : date('Y-m-d');
            if ($tIniF !== '') {
                if ($tIniF < $fecha_inicio) $fecha_inicio = $tIniF;
                if ($tFinF > $fecha_fin) $fecha_fin = $tFinF;
            } else {
                $fecha_inicio = '2000-01-01';
                $fecha_fin = '2099-12-31';
            }
            $dt_inicio = $fecha_inicio . ' 00:00:00';
            $dt_fin = $fecha_fin . ' 23:59:59';
        }
    }

// --- CONSULTA DE COBROS DE ESTANCIAS ---
$sql_estancias = "
    SELECT
        'Estancia' AS origen_tipo,
        pe.id_pago,
        pe.id_estancia,
        NULL AS id_servicio,
        COALESCE(pe.metodo_pago, 'Sin especificar') AS metodo_pago,
        COALESCE(pe.monto, 0) AS monto,
        pe.fecha_pago,
        pe.id_usuario,
        pe.id_turno,
        u.nombre_completo AS vendio_nombre,
        u.usuario AS vendio_usuario,
        u.rol AS vendio_rol,
        t.numero_caja,
        t.estatus AS estatus_turno,
        h.numero_habitacion,
        h.tipo_habitacion,
        CONCAT(COALESCE(hu.nombre,''), ' ', COALESCE(hu.apellido_p,''), ' ', COALESCE(hu.apellido_m,'')) AS huesped_nombre,
        hu.identificador AS huesped_identificador,
        e.estatus_estancia,
        CONCAT('Hab. ', COALESCE(h.numero_habitacion,'?'), ' (', COALESCE(h.tipo_habitacion,''), ') - Estancia #', pe.id_estancia) AS detalle_concepto
    FROM pagos_estancias pe
    LEFT JOIN estancias e ON pe.id_estancia = e.id_estancia
    LEFT JOIN habitaciones h ON e.id_habitacion = h.id_habitacion
    LEFT JOIN huesped hu ON e.id_huesped = hu.id_huesped
    LEFT JOIN usuarios u ON pe.id_usuario = u.id_usuario
    LEFT JOIN turnos t ON pe.id_turno = t.id_turno
    WHERE pe.fecha_pago BETWEEN :dt_inicio AND :dt_fin
";

$params_est = [
    'dt_inicio' => $dt_inicio,
    'dt_fin'    => $dt_fin
];

if ($filtro_metodo !== '') {
    $sql_estancias .= " AND pe.metodo_pago = :metodo_pago";
    $params_est['metodo_pago'] = $filtro_metodo;
}
if ($filtro_usuario > 0) {
    $sql_estancias .= " AND pe.id_usuario = :id_usuario";
    $params_est['id_usuario'] = $filtro_usuario;
}
if ($filtro_turno > 0) {
    $sql_estancias .= " AND pe.id_turno = :id_turno";
    $params_est['id_turno'] = $filtro_turno;
}
if ($filtro_caja !== '' && mb_strtolower($filtro_caja, 'UTF-8') !== 'todas') {
    $sql_estancias .= " AND LOWER(TRIM(t.numero_caja)) = LOWER(TRIM(:numero_caja))";
    $params_est['numero_caja'] = $filtro_caja;
}

// --- CONSULTA DE COBROS DE SERVICIOS ---
$sql_servicios = "
    SELECT
        'Servicio' AS origen_tipo,
        ps.id_pago,
        ps.id_estancia,
        ps.id_servicio,
        COALESCE(ps.metodo_pago, 'Sin especificar') AS metodo_pago,
        COALESCE(ps.monto, 0) AS monto,
        ps.fecha_pago,
        ps.id_usuario,
        ps.id_turno,
        u.nombre_completo AS vendio_nombre,
        u.usuario AS vendio_usuario,
        u.rol AS vendio_rol,
        t.numero_caja,
        t.estatus AS estatus_turno,
        h.numero_habitacion,
        h.tipo_habitacion,
        CONCAT(COALESCE(hu.nombre,''), ' ', COALESCE(hu.apellido_p,''), ' ', COALESCE(hu.apellido_m,'')) AS huesped_nombre,
        hu.identificador AS huesped_identificador,
        ps.estado_pago AS estatus_estancia,
        COALESCE(NULLIF(TRIM(s.tipo_servicio), ''), 'Sin tipo') AS tipo_servicio,
        CONCAT(COALESCE(s.tipo_servicio,'Servicio'), ': ', COALESCE(s.nombre_servicio,''), IF(s.descripcion IS NOT NULL AND s.descripcion <> '', CONCAT(' (', s.descripcion, ')'), '')) AS detalle_concepto
    FROM pagos_servicios ps
    LEFT JOIN servicios s ON ps.id_servicio = s.id_servicio
    LEFT JOIN estancias e ON ps.id_estancia = e.id_estancia
    LEFT JOIN habitaciones h ON e.id_habitacion = h.id_habitacion
    LEFT JOIN huesped hu ON e.id_huesped = hu.id_huesped
    LEFT JOIN usuarios u ON ps.id_usuario = u.id_usuario
    LEFT JOIN turnos t ON ps.id_turno = t.id_turno
    WHERE ps.fecha_pago BETWEEN :dt_inicio AND :dt_fin
";

$params_srv = [
    'dt_inicio' => $dt_inicio,
    'dt_fin'    => $dt_fin
];

if ($filtro_metodo !== '') {
    $sql_servicios .= " AND ps.metodo_pago = :metodo_pago";
    $params_srv['metodo_pago'] = $filtro_metodo;
}
if ($filtro_usuario > 0) {
    $sql_servicios .= " AND ps.id_usuario = :id_usuario";
    $params_srv['id_usuario'] = $filtro_usuario;
}
if ($filtro_turno > 0) {
    $sql_servicios .= " AND ps.id_turno = :id_turno";
    $params_srv['id_turno'] = $filtro_turno;
}
if ($filtro_caja !== '' && mb_strtolower($filtro_caja, 'UTF-8') !== 'todas') {
    $sql_servicios .= " AND LOWER(TRIM(t.numero_caja)) = LOWER(TRIM(:numero_caja))";
    $params_srv['numero_caja'] = $filtro_caja;
}

$movimientos = [];

if ($filtro_tipo === 'todos' || $filtro_tipo === 'estancia') {
    $stmt_est = $pdo->prepare($sql_estancias);
    $stmt_est->execute($params_est);
    $movimientos = array_merge($movimientos, $stmt_est->fetchAll(PDO::FETCH_ASSOC));
}

if ($filtro_tipo === 'todos' || $filtro_tipo === 'servicio') {
    $stmt_srv = $pdo->prepare($sql_servicios);
    $stmt_srv->execute($params_srv);
    $movimientos = array_merge($movimientos, $stmt_srv->fetchAll(PDO::FETCH_ASSOC));
}

// Ordenar movimientos por fecha_pago descendente
usort($movimientos, function ($a, $b) {
    return strcmp($b['fecha_pago'], $a['fecha_pago']);
});

// --- CÁLCULOS Y AGRUPACIONES ---
$total_general = 0.0;
$total_estancias = 0.0;
$total_servicios = 0.0;
$count_estancias = 0;
$count_servicios = 0;

$por_dia = [];
$por_semana = [];
$por_mes = [];
$por_anio = [];
$por_turno = [];
$tipos_servicios_cols = [];
$por_usuario = [];
$por_metodo = [];
$por_servicio_detalle = [];

foreach ($movimientos as $m) {
    $monto = (float)$m['monto'];
    $fecha = $m['fecha_pago'];
    $ts = strtotime($fecha);

    $dia_key = $ts ? date('Y-m-d', $ts) : 'Sin fecha';
    $semana_key = $ts ? date('o-\WW', $ts) : 'Sin semana';
    $mes_key = $ts ? date('Y-m', $ts) : 'Sin mes';
    $anio_key = $ts ? date('Y', $ts) : 'Sin año';

    $turno_id = !empty($m['id_turno']) ? (int)$m['id_turno'] : 0;
    $turno_key = $turno_id > 0 ? 'Turno #' . $turno_id : 'Sin turno';

    $usuario_id = !empty($m['id_usuario']) ? (int)$m['id_usuario'] : 0;
    $usuario_nombre = trim((string)$m['vendio_nombre']) !== '' ? $m['vendio_nombre'] : ('Usuario #' . $usuario_id);

    $metodo = trim((string)$m['metodo_pago']) !== '' ? $m['metodo_pago'] : 'Sin especificar';

    $total_general += $monto;
    if ($m['origen_tipo'] === 'Estancia') {
        $total_estancias += $monto;
        $count_estancias++;
    } else {
        $total_servicios += $monto;
        $count_servicios++;
        $srv_key = $m['detalle_concepto'] ?: ('Servicio #' . $m['id_servicio']);
        if (!isset($por_servicio_detalle[$srv_key])) {
            $por_servicio_detalle[$srv_key] = ['cantidad' => 0, 'total' => 0.0];
        }
        $por_servicio_detalle[$srv_key]['cantidad']++;
        $por_servicio_detalle[$srv_key]['total'] += $monto;
    }

    // Por día
    if (!isset($por_dia[$dia_key])) {
        $por_dia[$dia_key] = ['estancias' => 0.0, 'servicios' => 0.0, 'total' => 0.0, 'movs' => 0];
    }
    if ($m['origen_tipo'] === 'Estancia') $por_dia[$dia_key]['estancias'] += $monto;
    else $por_dia[$dia_key]['servicios'] += $monto;
    $por_dia[$dia_key]['total'] += $monto;
    $por_dia[$dia_key]['movs']++;

    // Por semana
    if (!isset($por_semana[$semana_key])) {
        $lunes_sem = $ts ? date('Y-m-d', strtotime('monday this week', $ts)) : 'Sin fecha';
        $domingo_sem = $ts ? date('Y-m-d', strtotime('sunday this week', $ts)) : 'Sin fecha';
        $por_semana[$semana_key] = [
            'rango_fechas' => ($ts ? ($lunes_sem . ' al ' . $domingo_sem) : 'Sin semana'),
            'estancias' => 0.0,
            'servicios' => 0.0,
            'total' => 0.0,
            'movs' => 0
        ];
    }
    if ($m['origen_tipo'] === 'Estancia') $por_semana[$semana_key]['estancias'] += $monto;
    else $por_semana[$semana_key]['servicios'] += $monto;
    $por_semana[$semana_key]['total'] += $monto;
    $por_semana[$semana_key]['movs']++;

    // Por mes
    if (!isset($por_mes[$mes_key])) {
        $por_mes[$mes_key] = ['estancias' => 0.0, 'servicios' => 0.0, 'total' => 0.0, 'movs' => 0];
    }
    if ($m['origen_tipo'] === 'Estancia') $por_mes[$mes_key]['estancias'] += $monto;
    else $por_mes[$mes_key]['servicios'] += $monto;
    $por_mes[$mes_key]['total'] += $monto;
    $por_mes[$mes_key]['movs']++;

    // Por año
    if (!isset($por_anio[$anio_key])) {
        $por_anio[$anio_key] = ['estancias' => 0.0, 'servicios' => 0.0, 'total' => 0.0, 'movs' => 0];
    }
    if ($m['origen_tipo'] === 'Estancia') $por_anio[$anio_key]['estancias'] += $monto;
    else $por_anio[$anio_key]['servicios'] += $monto;
    $por_anio[$anio_key]['total'] += $monto;
    $por_anio[$anio_key]['movs']++;

    // Por turno
    if (!isset($por_turno[$turno_key])) {
        $por_turno[$turno_key] = [
            'id_turno' => $turno_id,
            'caja' => $m['numero_caja'] ?: '-',
            'estatus' => $m['estatus_turno'] ?: '-',
            'vendio' => $usuario_nombre,
            'estancias' => 0.0,
            'servicios' => 0.0,
            'por_tipo_servicio' => [],
            'total' => 0.0,
            'movs' => 0
        ];
    }
    if ($m['origen_tipo'] === 'Estancia') {
        $por_turno[$turno_key]['estancias'] += $monto;
    } else {
        $tipo_srv = trim((string)($m['tipo_servicio'] ?? ''));
        if ($tipo_srv === '') $tipo_srv = 'Sin tipo';
        $tipos_servicios_cols[$tipo_srv] = true;
        if (!isset($por_turno[$turno_key]['por_tipo_servicio'][$tipo_srv])) {
            $por_turno[$turno_key]['por_tipo_servicio'][$tipo_srv] = ['cantidad' => 0, 'monto' => 0.0];
        }
        $por_turno[$turno_key]['por_tipo_servicio'][$tipo_srv]['cantidad']++;
        $por_turno[$turno_key]['por_tipo_servicio'][$tipo_srv]['monto'] += $monto;
        $por_turno[$turno_key]['servicios'] += $monto;
    }
    $por_turno[$turno_key]['total'] += $monto;
    $por_turno[$turno_key]['movs']++;

    // Por usuario / vendedor
    if (!isset($por_usuario[$usuario_nombre])) {
        $por_usuario[$usuario_nombre] = [
            'rol' => $m['vendio_rol'] ?: '-',
            'estancias' => 0.0,
            'servicios' => 0.0,
            'total' => 0.0,
            'movs' => 0
        ];
    }
    if ($m['origen_tipo'] === 'Estancia') $por_usuario[$usuario_nombre]['estancias'] += $monto;
    else $por_usuario[$usuario_nombre]['servicios'] += $monto;
    $por_usuario[$usuario_nombre]['total'] += $monto;
    $por_usuario[$usuario_nombre]['movs']++;

    // Por método de pago
    if (!isset($por_metodo[$metodo])) {
        $por_metodo[$metodo] = ['estancias' => 0.0, 'servicios' => 0.0, 'total' => 0.0, 'movs' => 0];
    }
    if ($m['origen_tipo'] === 'Estancia') $por_metodo[$metodo]['estancias'] += $monto;
    else $por_metodo[$metodo]['servicios'] += $monto;
    $por_metodo[$metodo]['total'] += $monto;
    $por_metodo[$metodo]['movs']++;
}

krsort($por_dia);
krsort($por_semana);
krsort($por_mes);
krsort($por_anio);
$lista_tipos_servicios = array_keys($tipos_servicios_cols);
sort($lista_tipos_servicios);

uasort($por_servicio_detalle, function ($a, $b) {
    return $b['total'] <=> $a['total'];
});



    // 1. Desglose por Servicio Cobrado
    $rowsServicios = [];
    $boldServicios = [];
    $sumSrvVeces = 0;
    $sumSrvTotal = 0.0;
    if (empty($por_servicio_detalle)) {
        $rowsServicios[] = ['Sin cobros de servicios en este rango.', '', ''];
    } else {
        foreach ($por_servicio_detalle as $srvDesc => $sVal) {
            $veces = (int)($sVal['cantidad'] ?? 0);
            $totSrv = (float)($sVal['total'] ?? 0.0);
            $sumSrvVeces += $veces;
            $sumSrvTotal += $totSrv;
            $rowsServicios[] = [
                (string)$srvDesc,
                (string)$veces,
                '$' . number_format($totSrv, 2)
            ];
        }
        $boldServicios[] = count($rowsServicios);
        $rowsServicios[] = [
            'TOTAL:',
            (string)$sumSrvVeces,
            '$' . number_format($sumSrvTotal, 2)
        ];
    }

    // 2. Detalle de Movimientos
    $rowsMovs = [];
    $boldMovs = [];
    $mergedMovs = [];
    $alignsMovs = [];
    if (empty($movimientos)) {
        $rowsMovs[] = ['No hay cobros registrados con los filtros seleccionados.', '', '', '', '', '', '', '', ''];
    } else {
        foreach ($movimientos as $mov) {
            $hTxt = trim((string)($mov['huesped_nombre'] ?? ''));
            $huespedCol = $hTxt !== '' ? $hTxt : '-';
            $habCol = !empty($mov['numero_habitacion']) ? ('Hab. ' . $mov['numero_habitacion']) : '-';

            $quienBase = !empty($mov['vendio_nombre']) ? (string)$mov['vendio_nombre'] : ('Usuario #' . ($mov['id_usuario'] ?? ''));
            $rolTxt = trim((string)($mov['vendio_rol'] ?? ''));
            $quienCompleto = $rolTxt !== '' ? ($quienBase . "\n" . $rolTxt) : $quienBase;

            $cajaTurnoFmt = !empty($mov['numero_caja']) ? formatear_nombre_caja($mov['numero_caja']) : '';
            $turnoTxt = !empty($mov['id_turno'])
                ? ('#' . (int)$mov['id_turno'] . ($cajaTurnoFmt !== '' && $cajaTurnoFmt !== '-' ? ' - ' . $cajaTurnoFmt : ''))
                : 'Sin turno';

            $rowsMovs[] = [
                (string)($mov['fecha_pago'] ?? ''),
                (string)($mov['origen_tipo'] ?? ''),
                (string)($mov['detalle_concepto'] ?? ''),
                $huespedCol,
                $habCol,
                $quienCompleto,
                $turnoTxt,
                (string)($mov['metodo_pago'] ?? ''),
                '$' . number_format((float)($mov['monto'] ?? 0), 2)
            ];
        }
        $idxTotMovs = count($rowsMovs);
        $boldMovs[] = $idxTotMovs;
        $mergedMovs[$idxTotMovs] = 8;
        $alignsMovs[$idxTotMovs] = 'L';
        $rowsMovs[] = [
            'TOTAL DEL PERIODO:',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '$' . number_format($total_general, 2)
        ];
    }

    $pdf = new PdfSimpleHorizontal();
    $pdf->heading('Desglose de Servicios y Detalle de Movimientos');
    $pdf->subtitle(
        'Periodo: ' . $fecha_inicio . ' al ' . $fecha_fin .
        ' | Movimientos: ' . count($movimientos) .
        ' | Total: $' . number_format($total_general, 2)
    );
    $pdf->drawImageRight([
        __DIR__ . '/../logotipo/logo.png'
    ], 145.0, 42.0);

    $pdf->heading('1. Desglose por Servicio Cobrado');
    $pdf->subtitle('Muestra cada servicio vendido en el rango seleccionado, la cantidad de veces que se cobro y el monto total acumulado por servicio.');
    $pdf->drawTable(
        ['Servicio', 'Veces Cobrado', 'Total Cobrado'],
        $rowsServicios,
        ['L', 'L', 'L'],
        [496, 110, 130],
        $boldServicios
    );

    $pdf->heading('2. Detalle de Movimientos');
    $pdf->subtitle('Registra el historial individual de cada cobro realizado, detallando fecha y hora, tipo, concepto, huesped, habitacion, responsable, turno, metodo de pago y monto.');
    $pdf->drawTable(
        ['Fecha y Hora', 'Tipo', 'Que se cobro', 'Huesped', 'Habitacion', 'Quien Cobro', 'Turno', 'Metodo de Pago', 'Monto'],
        $rowsMovs,
        ['L', 'L', 'L', 'L', 'L', 'L', 'L', 'L', 'R'],
        [82, 42, 134, 92, 46, 112, 66, 68, 94],
        $boldMovs,
        $mergedMovs,
        $alignsMovs
    );

    $pdfBytes = $pdf->outputPdf();
    $nombreArchivo = 'desglose_servicios_y_movimientos_' . $fecha_inicio . '_a_' . $fecha_fin . '.pdf';

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');

    echo $pdfBytes;
    exit;
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Error al generar PDF: " . $e->getMessage();
    exit;
}