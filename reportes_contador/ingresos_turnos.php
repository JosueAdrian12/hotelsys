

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

function normalizar_clave_caja($caja_raw) {
    $txt = trim((string)$caja_raw);
    if ($txt === '' || $txt === '-') {
        return '';
    }
    if (preg_match('/^caja[_\s-]*(\d+)$/i', $txt, $m)) {
        return 'caja_' . (int)$m[1];
    }
    return mb_strtolower($txt, 'UTF-8');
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

        $rowH = 18.0;
        $fontSize = ($n > 8) ? 7.8 : 8.5;

        $drawHeader = function() use ($headers, $aligns, $colWidths, $rowH, $fontSize) {
            $this->ensureSpace($rowH + 4);
            $x = $this->margin;
            $yTop = $this->y;
            for ($i = 0; $i < count($headers); $i++) {
                $w = $colWidths[$i];
                $this->rectFill($x, $yTop, $w, $rowH, 0.90);
                $this->rectStroke($x, $yTop, $w, $rowH, 0.45);
                $label = (string)$headers[$i];
                $maxChars = max(4, (int)floor(($w - 5) / ($fontSize * 0.44)));
                if (mb_strlen($label, 'UTF-8') > $maxChars) {
                    $label = mb_substr($label, 0, max(1, $maxChars - 1), 'UTF-8') . '.';
                }
                $tx = $x + 3.5;
                $this->text($tx, $yTop - 11.8, $label, 'F2', $fontSize);
                $x += $w;
            }
            $this->y -= $rowH;
        };

        $drawHeader();

        foreach ($rows as $rIdx => $row) {
            if ($this->y - $rowH < $this->margin) {
                $this->addPage();
                $drawHeader();
            }
            $isBold = in_array($rIdx, $boldRows, true);
            $x = $this->margin;
            $yTop = $this->y;

            if ($isBold) {
                $this->rectFill($x, $yTop, array_sum($colWidths), $rowH, 0.96);
            }

            $mergedSpan = isset($mergedRows[$rIdx]) ? (int)$mergedRows[$rIdx] : 0;
            $forceRowAlign = $rowAligns[$rIdx] ?? null;

            if ($mergedSpan > 1 && $mergedSpan <= $n) {
                $spanW = 0.0;
                for ($k = 0; $k < $mergedSpan; $k++) {
                    $spanW += $colWidths[$k];
                }
                $this->rectStroke($x, $yTop, $spanW, $rowH, 0.50);
                $cellSpan = isset($row[0]) ? (string)$row[0] : '';
                $maxCharsSpan = max(3, (int)floor(($spanW - 8) / ($fontSize * 0.46)));
                if (mb_strlen($cellSpan, 'UTF-8') > $maxCharsSpan) {
                    $cellSpan = mb_substr($cellSpan, 0, max(1, $maxCharsSpan - 1), 'UTF-8') . '.';
                }
                $alSpan = $forceRowAlign ?? 'L';
                $txSpan = $x + 4;
                if ($alSpan === 'R') {
                    $approxWSpan = strlen(pdf_limpiar($cellSpan)) * ($fontSize * 0.46);
                    $txSpan = max($x + 3, $x + $spanW - 4 - $approxWSpan);
                }
                $this->text($txSpan, $yTop - 11.8, $cellSpan, $isBold ? 'F2' : 'F1', $fontSize);

                $curX = $x + $spanW;
                for ($i = $mergedSpan; $i < $n; $i++) {
                    $w = $colWidths[$i];
                    $this->rectStroke($curX, $yTop, $w, $rowH, 0.50);
                    $cell = isset($row[$i]) ? (string)$row[$i] : '';
                    $maxChars = max(3, (int)floor(($w - 6) / ($fontSize * 0.46)));
                    if (mb_strlen($cell, 'UTF-8') > $maxChars) {
                        $cell = mb_substr($cell, 0, max(1, $maxChars - 1), 'UTF-8') . '.';
                    }
                    $al = 'L';
                    $tx = $curX + 4;
                    $this->text($tx, $yTop - 11.8, $cell, $isBold ? 'F2' : 'F1', $fontSize);
                    $curX += $w;
                }
            } else {
                for ($i = 0; $i < $n; $i++) {
                    $w = $colWidths[$i];
                    $this->rectStroke($x, $yTop, $w, $rowH, 0.50);
                    $cell = isset($row[$i]) ? (string)$row[$i] : '';
                    $maxChars = max(3, (int)floor(($w - 6) / ($fontSize * 0.46)));
                    if (mb_strlen($cell, 'UTF-8') > $maxChars) {
                        $cell = mb_substr($cell, 0, max(1, $maxChars - 1), 'UTF-8') . '.';
                    }
                    $al = 'L';
                    $tx = $x + 4;
                    $this->text($tx, $yTop - 11.8, $cell, $isBold ? 'F2' : 'F1', $fontSize);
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

    $filtro_tipo = isset($_GET['tipo']) ? trim($_GET['tipo']) : 'todos';
    $filtro_metodo = isset($_GET['metodo_pago']) ? trim($_GET['metodo_pago']) : '';
    $filtro_usuario = isset($_GET['id_usuario']) ? (int)$_GET['id_usuario'] : 0;
    $filtro_turno = isset($_GET['id_turno']) ? (int)$_GET['id_turno'] : 0;
    $filtro_caja = isset($_GET['caja']) ? trim($_GET['caja']) : '';
    $clave_caja_filtro = normalizar_clave_caja($filtro_caja);

    $sql_estancias = "
        SELECT
            'Estancia' AS origen_tipo,
            COALESCE(pe.monto, 0) AS monto,
            pe.fecha_pago,
            pe.id_usuario,
            pe.id_turno,
            u.nombre_completo AS vendio_nombre,
            t.numero_caja
        FROM pagos_estancias pe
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
    if ($filtro_caja !== '') {
        $sql_estancias .= " AND LOWER(TRIM(t.numero_caja)) = LOWER(TRIM(:numero_caja))";
        $params_est['numero_caja'] = $filtro_caja;
    }

    $sql_servicios = "
        SELECT
            'Servicio' AS origen_tipo,
            COALESCE(ps.monto, 0) AS monto,
            ps.fecha_pago,
            ps.id_usuario,
            ps.id_turno,
            u.nombre_completo AS vendio_nombre,
            t.numero_caja,
            COALESCE(NULLIF(TRIM(s.tipo_servicio), ''), 'Sin tipo') AS tipo_servicio
        FROM pagos_servicios ps
        LEFT JOIN servicios s ON ps.id_servicio = s.id_servicio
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
    if ($filtro_caja !== '') {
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

    usort($movimientos, function ($a, $b) {
        return strcmp($b['fecha_pago'], $a['fecha_pago']);
    });

    $por_turno = [];
    $tipos_servicios_cols = [];

    foreach ($movimientos as $m) {
        $monto = (float)$m['monto'];
        $turno_id = !empty($m['id_turno']) ? (int)$m['id_turno'] : 0;
        $turno_key = $turno_id > 0 ? 'Turno #' . $turno_id : 'Sin turno';
        $usuario_id = !empty($m['id_usuario']) ? (int)$m['id_usuario'] : 0;
        $usuario_nombre = trim((string)$m['vendio_nombre']) !== '' ? $m['vendio_nombre'] : ('Usuario #' . $usuario_id);

        if (!isset($por_turno[$turno_key])) {
            $por_turno[$turno_key] = [
                'id_turno' => $turno_id,
                'caja' => $m['numero_caja'] ?: '-',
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
                $por_turno[$turno_key]['por_tipo_servicio'][$tipo_srv] = 0.0;
            }
            $por_turno[$turno_key]['por_tipo_servicio'][$tipo_srv] += $monto;
            $por_turno[$turno_key]['servicios'] += $monto;
        }

        $por_turno[$turno_key]['total'] += $monto;
        $por_turno[$turno_key]['movs']++;
    }

    $lista_tipos_servicios = array_keys($tipos_servicios_cols);
    sort($lista_tipos_servicios);

    $resumen_5_cajas = [];
    for ($c_i = 1; $c_i <= 5; $c_i++) {
        $c_clave = 'caja_' . $c_i;
        $resumen_5_cajas[$c_clave] = [
            'nombre' => 'Caja ' . $c_i,
            'turnos' => 0,
            'cobros' => 0,
            'servicios' => 0.0,
            'estancias' => 0.0,
            'total' => 0.0
        ];
    }

    foreach ($por_turno as $t_d) {
        $c_norm = normalizar_clave_caja($t_d['caja']);
        if (isset($resumen_5_cajas[$c_norm])) {
            $resumen_5_cajas[$c_norm]['turnos']++;
            $resumen_5_cajas[$c_norm]['cobros'] += (int)$t_d['movs'];
            $resumen_5_cajas[$c_norm]['servicios'] += (float)$t_d['servicios'];
            $resumen_5_cajas[$c_norm]['estancias'] += (float)$t_d['estancias'];
            $resumen_5_cajas[$c_norm]['total'] += (float)$t_d['total'];
        }
    }

    $cajas_a_mostrar = $resumen_5_cajas;
    if ($clave_caja_filtro !== '' && isset($resumen_5_cajas[$clave_caja_filtro])) {
        $cajas_a_mostrar = [$clave_caja_filtro => $resumen_5_cajas[$clave_caja_filtro]];
    }

    $totales_5_cajas = ['turnos' => 0, 'cobros' => 0, 'servicios' => 0.0, 'estancias' => 0.0, 'total' => 0.0];
    $rows_cajas = [];
    foreach ($cajas_a_mostrar as $rc) {
        $totales_5_cajas['turnos'] += (int)$rc['turnos'];
        $totales_5_cajas['cobros'] += (int)$rc['cobros'];
        $totales_5_cajas['servicios'] += (float)$rc['servicios'];
        $totales_5_cajas['estancias'] += (float)$rc['estancias'];
        $totales_5_cajas['total'] += (float)$rc['total'];
        $rows_cajas[] = [
            $rc['nombre'],
            (string)(int)$rc['turnos'],
            (string)(int)$rc['cobros'],
            '$' . number_format((float)$rc['servicios'], 2),
            '$' . number_format((float)$rc['estancias'], 2),
            '$' . number_format((float)$rc['total'], 2)
        ];
    }
    $rows_cajas[] = [
        'TOTAL:',
        (string)(int)$totales_5_cajas['turnos'],
        (string)(int)$totales_5_cajas['cobros'],
        '$' . number_format((float)$totales_5_cajas['servicios'], 2),
        '$' . number_format((float)$totales_5_cajas['estancias'], 2),
        '$' . number_format((float)$totales_5_cajas['total'], 2)
    ];

    $totales_turno = [
        'cobros' => 0,
        'por_tipo_servicio' => [],
        'servicios' => 0.0,
        'estancias' => 0.0,
        'total' => 0.0
    ];
    foreach ($lista_tipos_servicios as $ts_i) {
        $totales_turno['por_tipo_servicio'][$ts_i] = 0.0;
    }

    $headers_turno = ['Turno', 'Caja', 'Responsable', 'Cobros'];
    $aligns_turno = ['L', 'L', 'L', 'R'];
    foreach ($lista_tipos_servicios as $ts_col) {
        $headers_turno[] = $ts_col;
        $aligns_turno[] = 'R';
    }
    $headers_turno[] = 'Total servicios';
    $headers_turno[] = 'Total Estancias';
    $headers_turno[] = 'Subtotal';
    $aligns_turno[] = 'R';
    $aligns_turno[] = 'R';
    $aligns_turno[] = 'R';

    $rows_turno = [];
    $bold_rows_turno = [];
    $merged_rows_turno = [];

    if (empty($por_turno)) {
        $vacio = array_fill(0, count($headers_turno), '');
        $vacio[0] = 'Sin movimientos en este rango.';
        $rows_turno[] = $vacio;
    } else {
        foreach ($por_turno as $t_label => $t_data) {
            $turno_visual = ($t_data['id_turno'] > 0)
                ? ('#' . (int)$t_data['id_turno'])
                : preg_replace('/^Turno\s+/i', '', (string)$t_label);
            $fila = [
                $turno_visual,
                formatear_nombre_caja($t_data['caja']),
                $t_data['vendio'],
                (string)(int)$t_data['movs']
            ];
            foreach ($lista_tipos_servicios as $ts_col) {
                $m_ts = isset($t_data['por_tipo_servicio'][$ts_col]) ? (float)$t_data['por_tipo_servicio'][$ts_col] : 0.0;
                $totales_turno['por_tipo_servicio'][$ts_col] += $m_ts;
                $fila[] = '$' . number_format($m_ts, 2);
            }
            $fila[] = '$' . number_format((float)$t_data['servicios'], 2);
            $fila[] = '$' . number_format((float)$t_data['estancias'], 2);
            $fila[] = '$' . number_format((float)$t_data['total'], 2);
            $rows_turno[] = $fila;

            $totales_turno['cobros'] += (int)$t_data['movs'];
            $totales_turno['servicios'] += (float)$t_data['servicios'];
            $totales_turno['estancias'] += (float)$t_data['estancias'];
            $totales_turno['total'] += (float)$t_data['total'];
        }

        $row_aligns_turno = [];

        $fila_sub = ['SUBTOTAL:', '', '', (string)(int)$totales_turno['cobros']];
        foreach ($lista_tipos_servicios as $ts_col_t) {
            $fila_sub[] = '$' . number_format((float)$totales_turno['por_tipo_servicio'][$ts_col_t], 2);
        }
        $fila_sub[] = '$' . number_format((float)$totales_turno['servicios'], 2);
        $fila_sub[] = '$' . number_format((float)$totales_turno['estancias'], 2);
        $fila_sub[] = '$' . number_format((float)$totales_turno['total'], 2);
        $idx_sub = count($rows_turno);
        $bold_rows_turno[] = $idx_sub;
        $merged_rows_turno[$idx_sub] = 3;
        $row_aligns_turno[$idx_sub] = 'L';
        $rows_turno[] = $fila_sub;

        $fila_tot = array_fill(0, count($headers_turno), '');
        $fila_tot[0] = 'TOTAL:';
        $fila_tot[count($headers_turno) - 1] = '$' . number_format((float)$totales_turno['total'], 2);
        $idx_tot = count($rows_turno);
        $bold_rows_turno[] = $idx_tot;
        $merged_rows_turno[$idx_tot] = max(1, count($headers_turno) - 1);
        $row_aligns_turno[$idx_tot] = 'L';
        $rows_turno[] = $fila_tot;
    }

    $col_widths_turno = [52, 58, 138, 48];
    foreach ($lista_tipos_servicios as $_ts_w) {
        $col_widths_turno[] = 66;
    }
    $col_widths_turno[] = 74;
    $col_widths_turno[] = 74;
    $col_widths_turno[] = 74;

    $pdf = new PdfSimpleHorizontal();
    $pdf->heading('Ingresos por Turno');
    $pdf->subtitle(
        'Periodo: ' . $fecha_inicio . ' al ' . $fecha_fin .
        ' | Caja: ' . ($clave_caja_filtro !== '' ? formatear_nombre_caja($clave_caja_filtro) : 'Todas las cajas')
    );
    $pdf->drawImageRight([
        __DIR__ . '/../logotipo/logo.png'
    ], 145.0, 42.0);

    $pdf->heading('Resumen de Cajas');
    $row_aligns_cajas = [];
    $row_aligns_cajas[count($rows_cajas) - 1] = 'L';
    $pdf->drawTable(
        ['Caja', 'Turnos', 'Cobros', 'Total servicios', 'Total Estancias', 'Total Caja'],
        $rows_cajas,
        ['L', 'R', 'R', 'R', 'R', 'R'],
        [160, 90, 90, 130, 130, 136],
        [count($rows_cajas) - 1],
        [],
        $row_aligns_cajas
    );

    $pdf->heading('Detalle por Turno');
    $pdf->drawTable($headers_turno, $rows_turno, $aligns_turno, $col_widths_turno, $bold_rows_turno, $merged_rows_turno, $row_aligns_turno ?? []);

    $pdfBytes = $pdf->outputPdf();
    $nombreArchivo = 'ingresos_turnos_' . $fecha_inicio . '_a_' . $fecha_fin . '.pdf';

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
