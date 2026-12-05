<?php
// reportes/tabla_camaristas.php
session_start();

if (!isset($_SESSION['id_usuario'])) {
    header("Location: ../index.php");
    exit;
}

require_once '../config/conexion.php';

try {
    $stmt_cam = $pdo->query("SELECT id_camarista, nombre_completo, telefono, correo, usuario, estatus FROM camaristas ORDER BY id_camarista ASC");
    $camaristas = $stmt_cam->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Error al consultar camaristas: " . $e->getMessage());
}

function formatearEstatusCamarista($estatusRaw) {
    $estatus = strtolower(trim((string)$estatusRaw));
    if ($estatus === 'no_disponible') return 'Fuera de turno';
    if ($estatus === 'descanso') return 'Disponible';
    if ($estatus === 'activo') return 'Ocupado';
    if ($estatus === 'inactivo') return 'Inactivo';
    return (string)$estatusRaw;
}

function pdfEsc($txt) {
    $s = (string)$txt;
    $s = preg_replace('/\s+/u', ' ', trim($s));
    if (function_exists('iconv')) {
        $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        if ($conv !== false) {
            $s = $conv;
        }
    }
    $s = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    return $s;
}

function construirXObjectLogoPng($rutaLogo) {
    if (!is_file($rutaLogo) || !is_readable($rutaLogo)) {
        return null;
    }
    $bytes = @file_get_contents($rutaLogo);
    if ($bytes === false || strlen($bytes) < 24) {
        return null;
    }
    if (substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        return null;
    }

    $pos = 8;
    $len = strlen($bytes);
    $width = 0;
    $height = 0;
    $bitDepth = 0;
    $colorType = 0;
    $idatChunks = [];

    while ($pos + 12 <= $len) {
        $unpacked = unpack('Nlen', substr($bytes, $pos, 4));
        $chunkLen = $unpacked['len'];
        $chunkType = substr($bytes, $pos + 4, 4);
        $dataStart = $pos + 8;
        if ($dataStart + $chunkLen + 4 > $len) {
            break;
        }
        $chunkData = substr($bytes, $dataStart, $chunkLen);
        $pos = $dataStart + $chunkLen + 4;

        if ($chunkType === 'IHDR' && $chunkLen >= 13) {
            $ihdr = unpack('Nwidth/Nheight/CbitDepth/CcolorType/Ccompression/Cfilter/Cinterlace', $chunkData);
            $width = (int)$ihdr['width'];
            $height = (int)$ihdr['height'];
            $bitDepth = (int)$ihdr['bitDepth'];
            $colorType = (int)$ihdr['colorType'];
            if ((int)$ihdr['interlace'] !== 0 || $bitDepth !== 8) {
                return null;
            }
        } elseif ($chunkType === 'IDAT') {
            $idatChunks[] = $chunkData;
        } elseif ($chunkType === 'IEND') {
            break;
        }
    }

    if ($width <= 0 || $height <= 0 || empty($idatChunks) || !function_exists('gzuncompress') || !function_exists('gzcompress')) {
        return null;
    }
    if (!in_array($colorType, [2, 6], true)) {
        return null;
    }

    $rawZlib = @gzuncompress(implode('', $idatChunks));
    if ($rawZlib === false) {
        return null;
    }

    $channels = ($colorType === 6) ? 4 : 3;
    $stride = $width * $channels;
    if (strlen($rawZlib) < ($stride + 1) * $height) {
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

    $prevRow = str_repeat("\x00", $stride);
    $rgbData = '';
    $alphaData = '';
    $offset = 0;

    for ($y = 0; $y < $height; $y++) {
        $filterType = ord($rawZlib[$offset]);
        $offset++;
        $row = substr($rawZlib, $offset, $stride);
        $offset += $stride;

        $recon = '';
        for ($x = 0; $x < $stride; $x++) {
            $rawByte = ord($row[$x]);
            $a = ($x >= $channels) ? ord($recon[$x - $channels]) : 0;
            $b = ord($prevRow[$x]);
            $c = ($x >= $channels) ? ord($prevRow[$x - $channels]) : 0;

            switch ($filterType) {
                case 0: $val = $rawByte; break;
                case 1: $val = ($rawByte + $a) & 0xFF; break;
                case 2: $val = ($rawByte + $b) & 0xFF; break;
                case 3: $val = ($rawByte + intdiv($a + $b, 2)) & 0xFF; break;
                case 4: $val = ($rawByte + $paeth($a, $b, $c)) & 0xFF; break;
                default: return null;
            }
            $recon .= chr($val);
        }

        $prevRow = $recon;

        if ($colorType === 6) {
            for ($x = 0; $x < $stride; $x += 4) {
                $rgbData .= $recon[$x] . $recon[$x + 1] . $recon[$x + 2];
                $alphaData .= $recon[$x + 3];
            }
        } else {
            $rgbData .= $recon;
        }
    }

    $rgbZlib = @gzcompress($rgbData, 6);
    if ($rgbZlib === false) {
        return null;
    }

    $smaskZlib = ($colorType === 6 && $alphaData !== '') ? @gzcompress($alphaData, 6) : null;

    return [
        'width' => $width,
        'height' => $height,
        'rgb_zlib' => $rgbZlib,
        'smask_zlib' => $smaskZlib
    ];
}

function construirPdfReporteHuespedes(array $huespedes) {
    // Hoja horizontal (landscape) para acomodar todas las columnas con claridad
    $pageW = 792;
    $pageH = 612;
    $marginX = 28;
    $contentW = $pageW - ($marginX * 2); // 736 pt
    $topY = 572;
    $bottomY = 42;

    $bloques = [];

    $rutaLogo = __DIR__ . '/../logotipo/logo.png';
    $logoImg = construirXObjectLogoPng($rutaLogo);
    $logoAlto = 0;
    $logoAncho = 0;
    if ($logoImg !== null) {
        $maxH = 44;
        $maxW = 140;
        $escala = min($maxW / $logoImg['width'], $maxH / $logoImg['height']);
        $logoAncho = round($logoImg['width'] * $escala, 2);
        $logoAlto = round($logoImg['height'] * $escala, 2);
    }

    $bloques[] = [
        'tipo' => 'encabezado',
        'titulo' => 'REPORTE DE HUÉSPEDES CON ESTANCIA ACTIVA',
        'subtitulo' => 'Sistema de Gestión Hotelero',
        'logo_ancho' => $logoAncho,
        'logo_alto' => $logoAlto,
        'alto' => ($logoAlto > 0 ? ($logoAlto + 44) : 52)
    ];

    $bloques[] = [
        'tipo' => 'seccion',
        'texto' => 'Listado de Huéspedes Registrados (' . count($huespedes) . ')',
        'alto' => 26
    ];

    $bloques[] = ['tipo' => 'tabla_header', 'alto' => 20];

    if (!empty($huespedes)) {
        foreach ($huespedes as $idx => $h) {
            $nombreCompleto = trim(($h['nombre'] ?? '') . ' ' . ($h['apellido_p'] ?? '') . ' ' . ($h['apellido_m'] ?? ''));
            $bloques[] = [
                'tipo' => 'tabla_fila',
                'zebra' => ($idx % 2 === 1),
                'id' => (string)($h['id_huesped'] ?? ''),
                'hab' => (string)($h['numero_habitacion'] ?? ''),
                'entrada' => (string)($h['fecha_entrada'] ?? ''),
                'salida' => (string)($h['fecha_salida'] ?? ''),
                'identificador' => (string)($h['identificador'] ?? 'N/A'),
                'nombre' => $nombreCompleto,
                'telefono' => (string)($h['telefono'] ?? 'N/A'),
                'correo' => (string)($h['correo'] ?? 'N/A'),
                'nacionalidad' => (string)($h['nacionalidad'] ?? 'N/A'),
                'alto' => 19
            ];
        }
    } else {
        $bloques[] = [
            'tipo' => 'tabla_vacia',
            'texto' => 'No hay huéspedes con estancia activa actualmente.',
            'alto' => 28
        ];
    }

    $paginas = [[]];
    $pIdx = 0;
    $curY = $topY;

    foreach ($bloques as $b) {
        if (($curY - $b['alto']) < $bottomY && count($paginas[$pIdx]) > 0) {
            $pIdx++;
            $paginas[$pIdx] = [];
            $curY = $topY;
            if ($b['tipo'] === 'tabla_fila') {
                $hdr = ['tipo' => 'tabla_header', 'alto' => 20];
                $paginas[$pIdx][] = ['bloque' => $hdr, 'y' => $curY];
                $curY -= $hdr['alto'];
            }
        }
        $paginas[$pIdx][] = ['bloque' => $b, 'y' => $curY];
        $curY -= $b['alto'];
    }

    $objects = [];
    $addObj = function($body) use (&$objects) {
        $objects[] = $body;
        return count($objects);
    };

    $catalogId = $addObj('');
    $pagesId = $addObj('');
    $fontReg = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    $fontBold = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

    $logoXObjId = null;
    if ($logoImg !== null) {
        $smaskId = null;
        if (!empty($logoImg['smask_zlib'])) {
            $smaskStream = $logoImg['smask_zlib'];
            $smaskId = $addObj(
                "<< /Type /XObject /Subtype /Image /Width {$logoImg['width']} /Height {$logoImg['height']} " .
                "/ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen($smaskStream) . " >>\nstream\n" .
                $smaskStream . "\nendstream"
            );
        }
        $rgbStream = $logoImg['rgb_zlib'];
        $smaskPart = $smaskId ? " /SMask {$smaskId} 0 R" : "";
        $logoXObjId = $addObj(
            "<< /Type /XObject /Subtype /Image /Width {$logoImg['width']} /Height {$logoImg['height']} " .
            "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode{$smaskPart} /Length " . strlen($rgbStream) . " >>\nstream\n" .
            $rgbStream . "\nendstream"
        );
    }

    $pageIds = [];
    // Suma = 736 pt
    $colsW = [34, 56, 76, 76, 86, 152, 82, 114, 66];

    foreach ($paginas as $items) {
        $ops = [];

        foreach ($items as $entry) {
            $b = $entry['bloque'];
            $yTop = $entry['y'];
            $h = $b['alto'];
            $yBot = $yTop - $h;

            switch ($b['tipo']) {
                case 'encabezado':
                    $curEncY = $yTop;
                    if (!empty($logoXObjId) && !empty($b['logo_ancho']) && !empty($b['logo_alto'])) {
                        $lw = $b['logo_ancho'];
                        $lh = $b['logo_alto'];
                        $lx = round($marginX + (($contentW - $lw) / 2), 2);
                        $ly = round($curEncY - $lh, 2);
                        $ops[] = "q {$lw} 0 0 {$lh} {$lx} {$ly} cm /ImLogo Do Q";
                        $curEncY -= ($lh + 5);
                    }
                    $t1 = pdfEsc($b['titulo']);
                    $t2 = pdfEsc($b['subtitulo']);
                    $xTit = $marginX + max(0, ($contentW - (strlen($t1) * 7.2)) / 2);
                    $xSub = $marginX + max(0, ($contentW - (strlen($t2) * 4.8)) / 2);
                    $ops[] = "0.2 0.2 0.2 rg BT /F2 12.5 Tf {$xTit} " . ($curEncY - 13) . " Td ({$t1}) Tj ET";
                    $ops[] = "0.4 0.4 0.4 rg BT /F1 8.8 Tf {$xSub} " . ($curEncY - 26) . " Td ({$t2}) Tj ET";
                    $lineY = round($curEncY - 35, 2);
                    $ops[] = "0.004 0.302 0.306 RG 1.5 w {$marginX} {$lineY} m " . ($marginX + $contentW) . " {$lineY} l S";
                    break;

                case 'seccion':
                    $boxY = $yTop - 20;
                    $ops[] = "0.957 0.957 0.957 rg {$marginX} {$boxY} {$contentW} 18 re f";
                    $ops[] = "0.004 0.302 0.306 rg {$marginX} {$boxY} 3.5 18 re f";
                    $secTxt = pdfEsc($b['texto']);
                    $ops[] = "0.004 0.302 0.306 rg BT /F2 9 Tf " . ($marginX + 10) . " " . ($boxY + 5) . " Td ({$secTxt}) Tj ET";
                    break;

                case 'tabla_header':
                    $ops[] = "0.004 0.302 0.306 rg {$marginX} {$yBot} {$contentW} {$h} re f";
                    $ops[] = "0.004 0.302 0.306 RG 0.6 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $headers = ['ID', 'Hab.', 'Entrada', 'Salida', 'Identificador', 'Nombre Completo', 'Teléfono', 'Correo', 'Nacionalidad'];
                    $xCur = $marginX;
                    $yTxt = $yBot + 6.5;
                    foreach ($headers as $i => $hTxt) {
                        $wCol = $colsW[$i];
                        if ($i > 0) {
                            $ops[] = "0.78 0.84 0.84 RG 0.5 w {$xCur} {$yBot} m {$xCur} " . ($yBot + $h) . " l S";
                        }
                        $sTxt = pdfEsc($hTxt);
                        $ops[] = "1 1 1 rg BT /F2 7.8 Tf " . ($xCur + 4) . " {$yTxt} Td ({$sTxt}) Tj ET";
                        $xCur += $wCol;
                    }
                    break;

                case 'tabla_fila':
                    if (!empty($b['zebra'])) {
                        $ops[] = "0.976 0.976 0.976 rg {$marginX} {$yBot} {$contentW} {$h} re f";
                    }
                    $ops[] = "0.72 0.72 0.72 RG 0.55 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $celdas = [
                        ['txt' => $b['id'], 'align' => 'center', 'max' => 6],
                        ['txt' => $b['hab'], 'align' => 'center', 'max' => 10],
                        ['txt' => $b['entrada'], 'align' => 'center', 'max' => 18],
                        ['txt' => $b['salida'], 'align' => 'center', 'max' => 18],
                        ['txt' => $b['identificador'], 'align' => 'left', 'max' => 16],
                        ['txt' => $b['nombre'], 'align' => 'left', 'max' => 32],
                        ['txt' => $b['telefono'], 'align' => 'left', 'max' => 16],
                        ['txt' => $b['correo'], 'align' => 'left', 'max' => 24],
                        ['txt' => $b['nacionalidad'], 'align' => 'left', 'max' => 14],
                    ];
                    $xCur = $marginX;
                    $yTxt = $yBot + 6;
                    foreach ($celdas as $i => $c) {
                        $wCol = $colsW[$i];
                        if ($i > 0) {
                            $ops[] = "0.72 0.72 0.72 RG 0.55 w {$xCur} {$yBot} m {$xCur} " . ($yBot + $h) . " l S";
                        }
                        $sTxt = pdfEsc(mb_substr($c['txt'], 0, $c['max']));
                        $estW = strlen($sTxt) * 3.8;
                        if ($c['align'] === 'center') {
                            $xCell = max($xCur + 3, $xCur + (($wCol - $estW) / 2));
                        } else {
                            $xCell = $xCur + 4;
                        }
                        $ops[] = "0.2 0.2 0.2 rg BT /F1 7.6 Tf {$xCell} {$yTxt} Td ({$sTxt}) Tj ET";
                        $xCur += $wCol;
                    }
                    break;

                case 'tabla_vacia':
                    $ops[] = "0.72 0.72 0.72 RG 0.55 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $msg = pdfEsc($b['texto']);
                    $xMsg = $marginX + max(10, ($contentW - (strlen($msg) * 4.5)) / 2);
                    $ops[] = "0.48 0.48 0.48 rg BT /F1 8.5 Tf {$xMsg} " . ($yBot + 10) . " Td ({$msg}) Tj ET";
                    break;
            }
        }

        $footerTxt = pdfEsc('© 2026 HotelSys. Todos los derechos reservados.');
        $xFooter = $marginX + max(0, ($contentW - (strlen($footerTxt) * 4.3)) / 2);
        $ops[] = "0.55 0.55 0.55 rg BT /F1 8.2 Tf {$xFooter} 22 Td ({$footerTxt}) Tj ET";

        $stream = implode("\n", $ops);
        $contentId = $addObj("<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream");
        $pageId = $addObj("<< /Type /Page /Parent {$pagesId} 0 R /MediaBox [0 0 {$pageW} {$pageH}] /Resources << /Font << /F1 {$fontReg} 0 R /F2 {$fontBold} 0 R >>" . ($logoXObjId ? " /XObject << /ImLogo {$logoXObjId} 0 R >>" : "") . " >> /Contents {$contentId} 0 R >>");
        $pageIds[] = $pageId;
    }

    $kidsStr = implode(' ', array_map(fn($id) => "{$id} 0 R", $pageIds));
    $objects[$pagesId - 1] = "<< /Type /Pages /Kids [{$kidsStr}] /Count " . count($pageIds) . " >>";
    $objects[$catalogId - 1] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    for ($i = 0; $i < count($objects); $i++) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $objects[$i] . "\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root {$catalogId} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

    return $pdf;
}



function construirPdfReporteCamaristas(array $camaristas) {
    $pageW = 792;
    $pageH = 612;
    $marginX = 28;
    $contentW = $pageW - ($marginX * 2); // 736 pt
    $topY = 572;
    $bottomY = 42;

    $bloques = [];

    $rutaLogo = __DIR__ . '/../logotipo/logo.png';
    $logoImg = construirXObjectLogoPng($rutaLogo);
    $logoAlto = 0;
    $logoAncho = 0;
    if ($logoImg !== null) {
        $maxH = 44;
        $maxW = 140;
        $escala = min($maxW / $logoImg['width'], $maxH / $logoImg['height']);
        $logoAncho = round($logoImg['width'] * $escala, 2);
        $logoAlto = round($logoImg['height'] * $escala, 2);
    }

    $bloques[] = [
        'tipo' => 'encabezado',
        'titulo' => 'REPORTE DE CAMARISTAS',
        'subtitulo' => 'Sistema de Gestión Hotelero',
        'logo_ancho' => $logoAncho,
        'logo_alto' => $logoAlto,
        'alto' => ($logoAlto > 0 ? ($logoAlto + 44) : 52)
    ];

    $bloques[] = [
        'tipo' => 'seccion',
        'texto' => 'Listado de Camaristas Registrados (' . count($camaristas) . ')',
        'alto' => 26
    ];

    $bloques[] = ['tipo' => 'tabla_header', 'alto' => 20];

    if (!empty($camaristas)) {
        foreach ($camaristas as $idx => $cam) {
            $bloques[] = [
                'tipo' => 'tabla_fila',
                'zebra' => ($idx % 2 === 1),
                'id' => (string)($cam['id_camarista'] ?? ''),
                'nombre' => (string)($cam['nombre_completo'] ?? ''),
                'telefono' => (string)($cam['telefono'] ?? 'N/A'),
                'correo' => (string)($cam['correo'] ?? 'N/A'),
                'usuario' => (string)($cam['usuario'] ?? ''),
                'estatus' => formatearEstatusCamarista($cam['estatus'] ?? ''),
                'alto' => 19
            ];
        }
    } else {
        $bloques[] = [
            'tipo' => 'tabla_vacia',
            'texto' => 'No hay camaristas registrados.',
            'alto' => 28
        ];
    }

    $paginas = [[]];
    $pIdx = 0;
    $curY = $topY;

    foreach ($bloques as $b) {
        if (($curY - $b['alto']) < $bottomY && count($paginas[$pIdx]) > 0) {
            $pIdx++;
            $paginas[$pIdx] = [];
            $curY = $topY;
            if ($b['tipo'] === 'tabla_fila') {
                $hdr = ['tipo' => 'tabla_header', 'alto' => 20];
                $paginas[$pIdx][] = ['bloque' => $hdr, 'y' => $curY];
                $curY -= $hdr['alto'];
            }
        }
        $paginas[$pIdx][] = ['bloque' => $b, 'y' => $curY];
        $curY -= $b['alto'];
    }

    $objects = [];
    $addObj = function($body) use (&$objects) {
        $objects[] = $body;
        return count($objects);
    };

    $catalogId = $addObj('');
    $pagesId = $addObj('');
    $fontReg = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    $fontBold = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

    $logoXObjId = null;
    if ($logoImg !== null) {
        $smaskId = null;
        if (!empty($logoImg['smask_zlib'])) {
            $smaskStream = $logoImg['smask_zlib'];
            $smaskId = $addObj(
                "<< /Type /XObject /Subtype /Image /Width {$logoImg['width']} /Height {$logoImg['height']} " .
                "/ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen($smaskStream) . " >>\nstream\n" .
                $smaskStream . "\nendstream"
            );
        }
        $rgbStream = $logoImg['rgb_zlib'];
        $smaskPart = $smaskId ? " /SMask {$smaskId} 0 R" : "";
        $logoXObjId = $addObj(
            "<< /Type /XObject /Subtype /Image /Width {$logoImg['width']} /Height {$logoImg['height']} " .
            "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode{$smaskPart} /Length " . strlen($rgbStream) . " >>\nstream\n" .
            $rgbStream . "\nendstream"
        );
    }

    $pageIds = [];
    // Suma = 736 pt
    $colsW = [52, 232, 114, 158, 114, 100];
    // Reajustar exactamente a 736 pt: 52 + 220 + 110 + 150 + 114 + 100 = 736
    $colsW = [52, 220, 110, 150, 114, 100];

    foreach ($paginas as $items) {
        $ops = [];

        foreach ($items as $entry) {
            $b = $entry['bloque'];
            $yTop = $entry['y'];
            $h = $b['alto'];
            $yBot = $yTop - $h;

            switch ($b['tipo']) {
                case 'encabezado':
                    $curEncY = $yTop;
                    if (!empty($logoXObjId) && !empty($b['logo_ancho']) && !empty($b['logo_alto'])) {
                        $lw = $b['logo_ancho'];
                        $lh = $b['logo_alto'];
                        $lx = round($marginX + (($contentW - $lw) / 2), 2);
                        $ly = round($curEncY - $lh, 2);
                        $ops[] = "q {$lw} 0 0 {$lh} {$lx} {$ly} cm /ImLogo Do Q";
                        $curEncY -= ($lh + 5);
                    }
                    $t1 = pdfEsc($b['titulo']);
                    $t2 = pdfEsc($b['subtitulo']);
                    $xTit = $marginX + max(0, ($contentW - (strlen($t1) * 7.2)) / 2);
                    $xSub = $marginX + max(0, ($contentW - (strlen($t2) * 4.8)) / 2);
                    $ops[] = "0.2 0.2 0.2 rg BT /F2 12.5 Tf {$xTit} " . ($curEncY - 13) . " Td ({$t1}) Tj ET";
                    $ops[] = "0.4 0.4 0.4 rg BT /F1 8.8 Tf {$xSub} " . ($curEncY - 26) . " Td ({$t2}) Tj ET";
                    $lineY = round($curEncY - 35, 2);
                    $ops[] = "0.004 0.302 0.306 RG 1.5 w {$marginX} {$lineY} m " . ($marginX + $contentW) . " {$lineY} l S";
                    break;

                case 'seccion':
                    $boxY = $yTop - 20;
                    $ops[] = "0.957 0.957 0.957 rg {$marginX} {$boxY} {$contentW} 18 re f";
                    $ops[] = "0.004 0.302 0.306 rg {$marginX} {$boxY} 3.5 18 re f";
                    $secTxt = pdfEsc($b['texto']);
                    $ops[] = "0.004 0.302 0.306 rg BT /F2 9 Tf " . ($marginX + 10) . " " . ($boxY + 5) . " Td ({$secTxt}) Tj ET";
                    break;

                case 'tabla_header':
                    $ops[] = "0.004 0.302 0.306 rg {$marginX} {$yBot} {$contentW} {$h} re f";
                    $ops[] = "0.004 0.302 0.306 RG 0.6 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $headers = ['ID', 'Nombre Completo', 'Teléfono', 'Correo', 'Usuario', 'Estatus'];
                    $xCur = $marginX;
                    $yTxt = $yBot + 6.5;
                    foreach ($headers as $i => $hTxt) {
                        $wCol = $colsW[$i];
                        if ($i > 0) {
                            $ops[] = "0.78 0.84 0.84 RG 0.5 w {$xCur} {$yBot} m {$xCur} " . ($yBot + $h) . " l S";
                        }
                        $sTxt = pdfEsc($hTxt);
                        $ops[] = "1 1 1 rg BT /F2 8 Tf " . ($xCur + 4) . " {$yTxt} Td ({$sTxt}) Tj ET";
                        $xCur += $wCol;
                    }
                    break;

                case 'tabla_fila':
                    if (!empty($b['zebra'])) {
                        $ops[] = "0.976 0.976 0.976 rg {$marginX} {$yBot} {$contentW} {$h} re f";
                    }
                    $ops[] = "0.72 0.72 0.72 RG 0.55 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $celdas = [
                        ['txt' => $b['id'], 'align' => 'center', 'max' => 8],
                        ['txt' => $b['nombre'], 'align' => 'left', 'max' => 44],
                        ['txt' => $b['telefono'], 'align' => 'left', 'max' => 20],
                        ['txt' => $b['correo'], 'align' => 'left', 'max' => 30],
                        ['txt' => $b['usuario'], 'align' => 'left', 'max' => 22],
                        ['txt' => $b['estatus'], 'align' => 'left', 'max' => 20],
                    ];
                    $xCur = $marginX;
                    $yTxt = $yBot + 6;
                    foreach ($celdas as $i => $c) {
                        $wCol = $colsW[$i];
                        if ($i > 0) {
                            $ops[] = "0.72 0.72 0.72 RG 0.55 w {$xCur} {$yBot} m {$xCur} " . ($yBot + $h) . " l S";
                        }
                        $sTxt = pdfEsc(mb_substr($c['txt'], 0, $c['max']));
                        $estW = strlen($sTxt) * 3.9;
                        if ($c['align'] === 'center') {
                            $xCell = max($xCur + 3, $xCur + (($wCol - $estW) / 2));
                        } else {
                            $xCell = $xCur + 4;
                        }
                        $ops[] = "0.2 0.2 0.2 rg BT /F1 8 Tf {$xCell} {$yTxt} Td ({$sTxt}) Tj ET";
                        $xCur += $wCol;
                    }
                    break;

                case 'tabla_vacia':
                    $ops[] = "0.72 0.72 0.72 RG 0.55 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $msg = pdfEsc($b['texto']);
                    $xMsg = $marginX + max(10, ($contentW - (strlen($msg) * 4.5)) / 2);
                    $ops[] = "0.48 0.48 0.48 rg BT /F1 8.5 Tf {$xMsg} " . ($yBot + 10) . " Td ({$msg}) Tj ET";
                    break;
            }
        }

        $footerTxt = pdfEsc('© 2026 HotelSys. Todos los derechos reservados.');
        $xFooter = $marginX + max(0, ($contentW - (strlen($footerTxt) * 4.3)) / 2);
        $ops[] = "0.55 0.55 0.55 rg BT /F1 8.2 Tf {$xFooter} 22 Td ({$footerTxt}) Tj ET";

        $stream = implode("\n", $ops);
        $contentId = $addObj("<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream");
        $pageId = $addObj("<< /Type /Page /Parent {$pagesId} 0 R /MediaBox [0 0 {$pageW} {$pageH}] /Resources << /Font << /F1 {$fontReg} 0 R /F2 {$fontBold} 0 R >>" . ($logoXObjId ? " /XObject << /ImLogo {$logoXObjId} 0 R >>" : "") . " >> /Contents {$contentId} 0 R >>");
        $pageIds[] = $pageId;
    }

    $kidsStr = implode(' ', array_map(fn($id) => "{$id} 0 R", $pageIds));
    $objects[$pagesId - 1] = "<< /Type /Pages /Kids [{$kidsStr}] /Count " . count($pageIds) . " >>";
    $objects[$catalogId - 1] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    for ($i = 0; $i < count($objects); $i++) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $objects[$i] . "\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root {$catalogId} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

    return $pdf;
}

if (isset($_GET['descargar']) && $_GET['descargar'] === '1') {
    if (ob_get_level()) {
        ob_end_clean();
    }
    $pdfBytes = construirPdfReporteCamaristas($camaristas);
    $filename = 'Reporte de Camaristas - ' . date('Y-m-d') . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    echo $pdfBytes;
    exit;
}

$esModal = (isset($_GET['modal']) && $_GET['modal'] === '1');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Camaristas</title>
    <style>
        * { box-sizing: border-box; }
        html, body {
            background-color: #ffffff !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            font-family: Helvetica, Arial, sans-serif;
            font-size: 11px;
            color: #333333;
            margin: 0;
            padding: <?php echo $esModal ? '16px 20px 20px' : '22px'; ?>;
        }
        .container {
            width: 100%;
            max-width: 100%;
            margin: 0 auto;
            background-color: #ffffff;
        }
        .table-wrap {
            width: 100%;
            overflow-x: hidden;
        }
        .header {
            text-align: center;
            margin-bottom: 14px;
            border-bottom: 2px solid #014d4e;
            padding-bottom: 10px;
        }
        .header-logo {
            max-height: 60px;
            max-width: 190px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
            margin: 0 auto 6px;
        }
        .header h1 {
            margin: 0;
            font-size: 16px;
            font-weight: bold;
            color: #333333;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .header p {
            margin: 3px 0 0;
            color: #666666;
            font-size: 11px;
        }
        .section-title {
            background-color: #f4f4f4;
            color: #014d4e;
            padding: 5px 10px;
            font-size: 11.5px;
            font-weight: bold;
            margin-top: 10px;
            margin-bottom: 8px;
            border-left: 4px solid #014d4e;
        }
        table.data-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-top: 4px;
        }
        table.data-table th, table.data-table td {
            border: 1px solid #b8b8b8;
            padding: 5px 6px;
            font-size: 9px;
            line-height: 1.25;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        table.data-table th {
            background-color: #014d4e !important;
            color: #ffffff !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            border-color: #014d4e;
            border-right-color: rgba(255, 255, 255, 0.28);
            text-align: left;
            font-weight: bold;
        }
        table.data-table th:last-child {
            border-right-color: #014d4e;
        }
        table.data-table tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        .text-center { text-align: center; }
        .doc-footer {
            text-align: center;
            color: #8c8c8c;
            font-size: 10.5px;
            margin-top: 22px;
            padding-top: 6px;
        }
        @media print {
            @page {
                size: landscape;
                margin: 8mm;
            }
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            .table-wrap {
                overflow: visible !important;
            }
            html, body {
                padding: 0;
                background: #ffffff !important;
            }
            table.data-table th {
                background-color: #014d4e !important;
                color: #ffffff !important;
                border-color: #014d4e !important;
            }
            table.data-table tr:nth-child(even) td {
                background-color: #f9f9f9 !important;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <img src="../logotipo/logo.png" alt="Logotipo del Hotel" class="header-logo">
        <div>
            <h1>Reporte de Camaristas</h1>
            <p>Sistema de Gestión Hotelero</p>
        </div>
    </div>

    <div class="section-title">Listado de Camaristas Registrados (<?php echo count($camaristas); ?>)</div>

    <div class="table-wrap">
        <table class="data-table">
            <colgroup>
                <col style="width: 7%;">
                <col style="width: 30%;">
                <col style="width: 15%;">
                <col style="width: 21%;">
                <col style="width: 14%;">
                <col style="width: 13%;">
            </colgroup>
            <thead>
                <tr>
                    <th class="text-center">ID</th>
                    <th>Nombre Completo</th>
                    <th>Teléfono</th>
                    <th>Correo</th>
                    <th>Usuario</th>
                    <th>Estatus</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($camaristas)): ?>
                    <?php foreach ($camaristas as $cam): ?>
                        <tr>
                            <td class="text-center"><?php echo htmlspecialchars((string)$cam['id_camarista']); ?></td>
                            <td><?php echo htmlspecialchars((string)$cam['nombre_completo']); ?></td>
                            <td><?php echo htmlspecialchars((string)($cam['telefono'] ?? 'N/A')); ?></td>
                            <td><?php echo htmlspecialchars((string)($cam['correo'] ?? 'N/A')); ?></td>
                            <td><?php echo htmlspecialchars((string)$cam['usuario']); ?></td>
                            <td><?php echo htmlspecialchars(formatearEstatusCamarista($cam['estatus'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center" style="padding: 18px; color: #777;">No hay camaristas registrados.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="doc-footer">&copy; 2026 HotelSys. Todos los derechos reservados.</div>
</div>
</body>
</html>