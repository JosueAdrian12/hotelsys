<?php
// reportes/pdf_check_in.php
session_start();
date_default_timezone_set('America/Mexico_City');

if (!isset($_SESSION['id_usuario'])) {
    header("Location: ../index.php");
    exit;
}

require_once '../config/conexion.php';

function formatoPesos($monto, $con_decimales = true) {
    if ($monto === null || $monto === '') return '$0.00';
    $decimales = $con_decimales ? 2 : 0;
    return '$' . number_format((float)$monto, $decimales, '.', ',');
}

$id_estancia = isset($_GET['id_estancia']) ? intval($_GET['id_estancia']) : 0;
if ($id_estancia <= 0) {
    die("Error: No se especificó la estancia para generar el comprobante.");
}

// 1. Obtener datos de la estancia, habitación, huésped y recepcionista
$sql = "SELECT 
            e.id_estancia,
            e.id_huesped,
            e.fecha_entrada,
            e.fecha_salida,
            e.estatus_estancia,
            h.numero_habitacion,
            h.tipo_habitacion,
            h.precio AS precio_noche,
            hu.identificador AS id_huesped_codigo,
            hu.nombre,
            hu.apellido_p,
            hu.apellido_m,
            hu.telefono,
            hu.correo,
            hu.nacionalidad,
            u.nombre_completo AS recepcionista_nombre
        FROM estancias e
        INNER JOIN habitaciones h ON e.id_habitacion = h.id_habitacion
        INNER JOIN huesped hu ON e.id_huesped = hu.id_huesped
        LEFT JOIN usuarios u ON e.id_usuario_checkin = u.id_usuario
        WHERE e.id_estancia = :id_estancia
        LIMIT 1";

$stmt = $pdo->prepare($sql);
$stmt->execute(['id_estancia' => $id_estancia]);
$estancia = $stmt->fetch();

if (!$estancia) {
    die("Error: Estancia no encontrada.");
}

// 2. Obtener pagos de la estancia
$sql_pagos = "SELECT * FROM pagos_estancias WHERE id_estancia = :id_estancia ORDER BY fecha_pago ASC";
$stmt_p = $pdo->prepare($sql_pagos);
$stmt_p->execute(['id_estancia' => $id_estancia]);
$pagos = $stmt_p->fetchAll();

// Cálculos
$fecha_in  = new DateTime($estancia['fecha_entrada']);
$fecha_out = new DateTime($estancia['fecha_salida']);
$diferencia = $fecha_in->diff($fecha_out);
$noches = $diferencia->days > 0 ? $diferencia->days : 1;

$total_hospedaje = $noches * (float)$estancia['precio_noche'];

$total_pagado = 0.0;
foreach ($pagos as $p) {
    $total_pagado += (float)$p['monto'];
}
$saldo_pendiente = $total_hospedaje - $total_pagado;
if ($saldo_pendiente < 0) $saldo_pendiente = 0.0;

$nombre_recepcionista = !empty($estancia['recepcionista_nombre'])
    ? $estancia['recepcionista_nombre']
    : ($_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Sistema');

$nombre_completo_huesped = trim($estancia['nombre'] . ' ' . $estancia['apellido_p'] . ' ' . $estancia['apellido_m']);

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

    // Validar firma PNG
    $sig = substr($bytes, 0, 8);
    if ($sig !== "\x89PNG\r\n\x1a\n") {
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

    if ($width <= 0 || $height <= 0 || empty($idatChunks)) {
        return null;
    }

    if (!function_exists('gzuncompress') || !function_exists('gzcompress')) {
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
    $expectedLen = ($stride + 1) * $height;
    if (strlen($rawZlib) < $expectedLen) {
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
                case 0:
                    $val = $rawByte;
                    break;
                case 1:
                    $val = ($rawByte + $a) & 0xFF;
                    break;
                case 2:
                    $val = ($rawByte + $b) & 0xFF;
                    break;
                case 3:
                    $val = ($rawByte + intdiv($a + $b, 2)) & 0xFF;
                    break;
                case 4:
                    $val = ($rawByte + $paeth($a, $b, $c)) & 0xFF;
                    break;
                default:
                    return null;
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

    $smaskZlib = null;
    if ($colorType === 6 && $alphaData !== '') {
        $smaskZlib = @gzcompress($alphaData, 6);
    }

    return [
        'width' => $width,
        'height' => $height,
        'rgb_zlib' => $rgbZlib,
        'smask_zlib' => $smaskZlib
    ];
}

function construirPdfComprobanteCheckIn(
    array $estancia,
    array $pagos,
    $noches,
    $total_hospedaje,
    $total_pagado,
    $saldo_pendiente,
    $nombre_recepcionista,
    $nombre_completo_huesped
) {
    $pageW = 612;
    $pageH = 792;
    $marginX = 36;
    $contentW = $pageW - ($marginX * 2); // 540 pt
    $topY = 748;
    $bottomY = 44;

    $bloques = [];

    $rutaLogo = __DIR__ . '/../logotipo/logo.png';
    $logoImg = construirXObjectLogoPng($rutaLogo);
    $logoAlto = 0;
    $logoAncho = 0;
    if ($logoImg !== null) {
        $maxH = 54;
        $maxW = 165;
        $escala = min($maxW / $logoImg['width'], $maxH / $logoImg['height']);
        $logoAncho = round($logoImg['width'] * $escala, 2);
        $logoAlto = round($logoImg['height'] * $escala, 2);
    }

    $bloques[] = [
        'tipo' => 'encabezado',
        'titulo' => 'COMPROBANTE DE CHECK-IN',
        'subtitulo' => 'Sistema de Gestión Hotelero',
        'logo_ancho' => $logoAncho,
        'logo_alto' => $logoAlto,
        'alto' => ($logoAlto > 0 ? ($logoAlto + 48) : 56)
    ];

    $bloques[] = ['tipo' => 'seccion', 'texto' => 'Información General y del Huésped', 'alto' => 28];

    $infoFilas = [
        ['Folio Estancia:', '#' . $estancia['id_estancia'], 'Estatus:', (string)$estancia['estatus_estancia'], true],
        ['Huésped:', $nombre_completo_huesped, 'ID Huésped:', (string)($estancia['id_huesped_codigo'] ?: 'N/D'), false],
        ['Habitación:', 'Núm. ' . $estancia['numero_habitacion'] . ' (' . $estancia['tipo_habitacion'] . ')', 'Duración:', $noches . ' noche(s)', false],
        ['Fecha Entrada:', (string)$estancia['fecha_entrada'], 'Fecha Salida:', (string)$estancia['fecha_salida'], false],
        ['Teléfono:', (string)($estancia['telefono'] ?: 'No registrado'), 'Nacionalidad:', (string)($estancia['nacionalidad'] ?: 'No registrada'), false],
        ['Atendido por:', $nombre_recepcionista, 'Precio/Noche:', '$' . number_format((float)$estancia['precio_noche'], 2, '.', ','), false],
    ];
    foreach ($infoFilas as $f) {
        $bloques[] = [
            'tipo' => 'info_fila',
            'l1' => $f[0], 'v1' => $f[1],
            'l2' => $f[2], 'v2' => $f[3],
            'v2_bold' => $f[4],
            'alto' => 20
        ];
    }

    $bloques[] = ['tipo' => 'seccion', 'texto' => 'Resumen Financiero del Check-In', 'alto' => 28];

    $resumenFilas = [
        ['Precio por Noche:', '$' . number_format((float)$estancia['precio_noche'], 2, '.', ','), false, false],
        ['Número de Noches:', (string)$noches, false, false],
        ['Costo Total de Estancia:', '$' . number_format((float)$total_hospedaje, 2, '.', ','), true, true],
        ['Total Pagado / Anticipo:', '$' . number_format((float)$total_pagado, 2, '.', ','), true, false],
        ['SALDO PENDIENTE:', '$' . number_format((float)$saldo_pendiente, 2, '.', ','), true, false],
    ];
    foreach ($resumenFilas as $r) {
        $bloques[] = [
            'tipo' => 'resumen_fila',
            'etiqueta' => $r[0],
            'monto' => $r[1],
            'bold' => $r[2],
            'divisor' => $r[3],
            'alto' => ($r[3] ? 25 : 19)
        ];
    }

    $bloques[] = ['tipo' => 'seccion', 'texto' => 'Detalle de Pagos Registrados', 'alto' => 28];
    $bloques[] = ['tipo' => 'tabla_header', 'alto' => 22];

    if (count($pagos) > 0) {
        foreach ($pagos as $idx => $p) {
            $bloques[] = [
                'tipo' => 'tabla_fila',
                'zebra' => ($idx % 2 === 1),
                'id_pago' => '#' . $p['id_pago'],
                'referencia' => 'Estancia #' . $estancia['id_estancia'] . ' - Hab. ' . $estancia['numero_habitacion'],
                'tipo_cobro' => 'Estancia',
                'fecha' => (string)$p['fecha_pago'],
                'metodo' => (string)$p['metodo_pago'],
                'monto' => '$' . number_format((float)$p['monto'], 2, '.', ','),
                'alto' => 20
            ];
        }
    } else {
        $bloques[] = [
            'tipo' => 'tabla_vacia',
            'texto' => 'No se registraron pagos o anticipos en esta estancia.',
            'alto' => 30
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
                $hdr = ['tipo' => 'tabla_header', 'alto' => 22];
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
    $colsW = [50, 174, 62, 94, 88, 72];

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
                        $curEncY -= ($lh + 6);
                    }
                    $t1 = pdfEsc($b['titulo']);
                    $t2 = pdfEsc($b['subtitulo']);
                    $xTit = $marginX + max(0, ($contentW - (strlen($t1) * 7.4)) / 2);
                    $xSub = $marginX + max(0, ($contentW - (strlen($t2) * 4.8)) / 2);
                    $ops[] = "0.2 0.2 0.2 rg BT /F2 13 Tf {$xTit} " . ($curEncY - 14) . " Td ({$t1}) Tj ET";
                    $ops[] = "0.4 0.4 0.4 rg BT /F1 9 Tf {$xSub} " . ($curEncY - 28) . " Td ({$t2}) Tj ET";
                    $lineY = round($curEncY - 38, 2);
                    $ops[] = "0.004 0.302 0.306 RG 1.5 w {$marginX} {$lineY} m " . ($marginX + $contentW) . " {$lineY} l S";
                    break;

                case 'seccion':
                    $boxY = $yTop - 22;
                    $ops[] = "0.957 0.957 0.957 rg {$marginX} {$boxY} {$contentW} 19 re f";
                    $ops[] = "0.004 0.302 0.306 rg {$marginX} {$boxY} 3.5 19 re f";
                    $secTxt = pdfEsc($b['texto']);
                    $ops[] = "0.004 0.302 0.306 rg BT /F2 9.5 Tf " . ($marginX + 10) . " " . ($boxY + 5.5) . " Td ({$secTxt}) Tj ET";
                    break;

                case 'info_fila':
                    $yTxt = $yTop - 13;
                    $col2X = $marginX + 270;
                    $ops[] = "0.33 0.33 0.33 rg BT /F2 9 Tf {$marginX} {$yTxt} Td (" . pdfEsc($b['l1']) . ") Tj ET";
                    $ops[] = "0.2 0.2 0.2 rg BT /F1 9 Tf " . ($marginX + 78) . " {$yTxt} Td (" . pdfEsc(mb_substr($b['v1'], 0, 28)) . ") Tj ET";
                    $ops[] = "0.33 0.33 0.33 rg BT /F2 9 Tf {$col2X} {$yTxt} Td (" . pdfEsc($b['l2']) . ") Tj ET";
                    $fVal2 = !empty($b['v2_bold']) ? '/F2' : '/F1';
                    $ops[] = "0.2 0.2 0.2 rg BT {$fVal2} 9 Tf " . ($col2X + 76) . " {$yTxt} Td (" . pdfEsc(mb_substr($b['v2'], 0, 26)) . ") Tj ET";
                    break;

                case 'resumen_fila':
                    $yTxt = $yTop - 13;
                    $fRes = !empty($b['bold']) ? '/F2' : '/F1';
                    $cLbl = !empty($b['bold']) ? '0.2 0.2 0.2 rg' : '0.33 0.33 0.33 rg';
                    $montoStr = pdfEsc($b['monto']);
                    $xRight = $marginX + $contentW - 6 - (strlen($montoStr) * 4.8);
                    $ops[] = "{$cLbl} BT /F2 9 Tf " . ($marginX + 6) . " {$yTxt} Td (" . pdfEsc($b['etiqueta']) . ") Tj ET";
                    $ops[] = "0.2 0.2 0.2 rg BT {$fRes} 9 Tf {$xRight} {$yTxt} Td ({$montoStr}) Tj ET";
                    if (!empty($b['divisor'])) {
                        $divY = round($yBot + 3, 2);
                        $ops[] = "0.004 0.302 0.306 RG 0.75 w {$marginX} {$divY} m " . ($marginX + $contentW) . " {$divY} l S";
                    } else {
                        $ops[] = "0.92 0.92 0.92 RG 0.4 w {$marginX} {$yBot} m " . ($marginX + $contentW) . " {$yBot} l S";
                    }
                    break;

                case 'tabla_header':
                    $ops[] = "0.004 0.302 0.306 rg {$marginX} {$yBot} {$contentW} {$h} re f";
                    $ops[] = "0.004 0.302 0.306 RG 0.6 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $headers = ['# Pago', 'Referencia', 'Tipo', 'Fecha / Hora', 'Método de Pago', 'Monto'];
                    $xCur = $marginX;
                    $yTxt = $yBot + 7;
                    foreach ($headers as $i => $hTxt) {
                        $wCol = $colsW[$i];
                        if ($i > 0) {
                            $ops[] = "0.78 0.84 0.84 RG 0.5 w {$xCur} {$yBot} m {$xCur} " . ($yBot + $h) . " l S";
                        }
                        $sTxt = pdfEsc($hTxt);
                        $xCell = $xCur + 6;
                        $ops[] = "1 1 1 rg BT /F2 8.3 Tf {$xCell} {$yTxt} Td ({$sTxt}) Tj ET";
                        $xCur += $wCol;
                    }
                    break;

                case 'tabla_fila':
                    if (!empty($b['zebra'])) {
                        $ops[] = "0.976 0.976 0.976 rg {$marginX} {$yBot} {$contentW} {$h} re f";
                    }
                    $ops[] = "0.72 0.72 0.72 RG 0.55 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $celdas = [
                        ['txt' => $b['id_pago'], 'align' => 'center', 'max' => 9],
                        ['txt' => $b['referencia'], 'align' => 'left', 'max' => 38],
                        ['txt' => $b['tipo_cobro'], 'align' => 'center', 'max' => 13],
                        ['txt' => $b['fecha'], 'align' => 'center', 'max' => 20],
                        ['txt' => $b['metodo'], 'align' => 'center', 'max' => 18],
                        ['txt' => $b['monto'], 'align' => 'right', 'max' => 15],
                    ];
                    $xCur = $marginX;
                    $yTxt = $yBot + 6.5;
                    foreach ($celdas as $i => $c) {
                        $wCol = $colsW[$i];
                        if ($i > 0) {
                            $ops[] = "0.72 0.72 0.72 RG 0.55 w {$xCur} {$yBot} m {$xCur} " . ($yBot + $h) . " l S";
                        }
                        $sTxt = pdfEsc(mb_substr($c['txt'], 0, $c['max']));
                        $estW = strlen($sTxt) * 4.1;
                        if ($c['align'] === 'right') {
                            $xCell = max($xCur + 4, $xCur + $wCol - 6 - $estW);
                        } elseif ($c['align'] === 'center') {
                            $xCell = max($xCur + 4, $xCur + (($wCol - $estW) / 2));
                        } else {
                            $xCell = $xCur + 6;
                        }
                        $ops[] = "0.2 0.2 0.2 rg BT /F1 8.2 Tf {$xCell} {$yTxt} Td ({$sTxt}) Tj ET";
                        $xCur += $wCol;
                    }
                    break;

                case 'tabla_vacia':
                    $ops[] = "0.72 0.72 0.72 RG 0.55 w {$marginX} {$yBot} {$contentW} {$h} re S";
                    $msg = pdfEsc($b['texto']);
                    $xMsg = $marginX + max(10, ($contentW - (strlen($msg) * 4.5)) / 2);
                    $ops[] = "0.48 0.48 0.48 rg BT /F1 9 Tf {$xMsg} " . ($yBot + 11) . " Td ({$msg}) Tj ET";
                    break;
            }
        }

        $footerTxt = pdfEsc('© 2026 HotelSys. Todos los derechos reservados.');
        $xFooter = $marginX + max(0, ($contentW - (strlen($footerTxt) * 4.4)) / 2);
        $ops[] = "0.55 0.55 0.55 rg BT /F1 8.5 Tf {$xFooter} 24 Td ({$footerTxt}) Tj ET";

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

if ((isset($_GET['descargar']) && $_GET['descargar'] === '1') || (isset($_GET['ver_pdf']) && $_GET['ver_pdf'] === '1')) {
    if (ob_get_level()) {
        ob_end_clean();
    }
    $pdfBytes = construirPdfComprobanteCheckIn(
        $estancia,
        $pagos,
        $noches,
        $total_hospedaje,
        $total_pagado,
        $saldo_pendiente,
        $nombre_recepcionista,
        $nombre_completo_huesped
    );
    $filename = 'Comprobante de Check-In - #' . (int)$estancia['id_estancia'] . '.pdf';
    $disposition = (isset($_GET['descargar']) && $_GET['descargar'] === '1') ? 'attachment' : 'inline';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    echo $pdfBytes;
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Comprobante de Check-In #<?php echo (int)$estancia['id_estancia']; ?></title>
    <style>
        * {
            box-sizing: border-box;
        }
        html, body {
            background-color: #ffffff !important;
            font-family: Helvetica, Arial, sans-serif;
            font-size: 12px;
            color: #333333;
            margin: 0;
            padding: <?php echo (isset($_GET['modal']) && $_GET['modal'] === '1') ? '18px 24px 22px' : '24px'; ?>;
            -webkit-user-select: none;
            user-select: none;
        }
        .container {
            max-width: 720px;
            margin: 0 auto;
            background-color: #ffffff;
        }
        .header {
            text-align: center;
            margin-bottom: 16px;
            border-bottom: 2px solid #014d4e;
            padding-bottom: 10px;
        }
        .header-logo {
            max-height: 70px;
            max-width: 210px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
            margin: 0 auto 6px;
        }
        .header-titles {
            text-align: center;
        }
        .header h1 {
            margin: 0;
            font-size: 17px;
            font-weight: bold;
            color: #333333;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .header p {
            margin: 3px 0 0;
            color: #666666;
            font-size: 11.5px;
        }
        .section-title {
            background-color: #f4f4f4;
            color: #014d4e;
            padding: 5px 10px;
            font-size: 12px;
            font-weight: bold;
            margin-top: 14px;
            margin-bottom: 8px;
            border-left: 4px solid #014d4e;
        }
        .grid-info {
            width: 100%;
            margin-bottom: 10px;
            border-collapse: collapse;
        }
        .grid-info td {
            padding: 4px 6px;
            vertical-align: middle;
            font-size: 11.5px;
            color: #333333;
        }
        .grid-info td.label {
            font-weight: bold;
            width: 18%;
            color: #555555;
            white-space: nowrap;
        }
        .grid-info td.val {
            width: 32%;
        }
        .summary-table {
            width: 100%;
            margin-bottom: 10px;
            border-collapse: collapse;
        }
        .summary-table td {
            padding: 5px 6px;
            font-size: 11.5px;
            border-bottom: 1px solid #ebebeb;
        }
        .summary-table td.s-label {
            font-weight: bold;
            color: #555555;
        }
        .summary-table td.s-label-strong {
            font-weight: bold;
            color: #333333;
        }
        .summary-table tr.divider-after-total td {
            border-bottom: 1.2px solid #014d4e;
            padding-bottom: 8px;
        }
        .summary-table tr.divider-after-total + tr td {
            padding-top: 8px;
        }
        .summary-table tr:last-child td {
            border-bottom: none;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 6px;
        }
        table.data-table th, table.data-table td {
            border: 1px solid #b8b8b8;
            padding: 6px 7px;
            font-size: 11px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        table.data-table th {
            background-color: #014d4e;
            color: #ffffff;
            border-color: #014d4e;
            border-right-color: rgba(255, 255, 255, 0.28);
            text-align: left !important;
            font-weight: bold;
        }
        table.data-table th:last-child {
            border-right-color: #014d4e;
        }
        table.data-table tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        .text-left {
            text-align: left;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .no-print {
            text-align: center;
            margin: 0 0 18px;
        }
        .btn {
            background: #014d4e;
            color: white;
            border: none;
            padding: 10px 20px;
            font-size: 13px;
            cursor: pointer;
            border-radius: 8px;
            font-weight: bold;
        }
        .btn:hover {
            opacity: 0.95;
        }
        .doc-footer {
            text-align: center;
            color: #8c8c8c;
            font-size: 11px;
            margin-top: 26px;
            padding-top: 6px;
        }
        @page {
            size: letter portrait;
            margin: 12mm;
        }
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
                box-shadow: none !important;
                text-shadow: none !important;
            }
            .no-print {
                display: none !important;
            }
            html, body {
                width: 100% !important;
                height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                font-size: 11.5px !important;
                overflow: visible !important;
            }
            .container {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
            }
            .header {
                margin-bottom: 12px !important;
                padding-bottom: 8px !important;
                border-bottom: 2px solid #014d4e !important;
            }
            .header-logo {
                max-height: 60px !important;
                max-width: 185px !important;
                margin: 0 auto 5px !important;
            }
            .header h1 {
                font-size: 16px !important;
            }
            .header p {
                font-size: 11px !important;
            }
            .section-title {
                background-color: #f4f4f4 !important;
                color: #014d4e !important;
                border-left: 4px solid #014d4e !important;
                padding: 5px 10px !important;
                margin-top: 12px !important;
                margin-bottom: 6px !important;
                font-size: 11.5px !important;
                break-after: avoid;
                page-break-after: avoid;
            }
            .grid-info td {
                padding: 3.5px 6px !important;
                font-size: 11px !important;
            }
            .summary-table td {
                padding: 4.5px 6px !important;
                font-size: 11px !important;
            }
            .summary-table tr.divider-after-total td {
                border-bottom: 1.2px solid #014d4e !important;
                padding-bottom: 7px !important;
            }
            .summary-table tr.divider-after-total + tr td {
                padding-top: 7px !important;
            }
            table.data-table {
                width: 100% !important;
                margin-top: 5px !important;
            }
            table.data-table th, table.data-table td {
                padding: 5px 6px !important;
                font-size: 10.5px !important;
                border: 1px solid #b8b8b8 !important;
            }
            table.data-table th {
                background-color: #014d4e !important;
                color: #ffffff !important;
                border-color: #014d4e !important;
                border-right-color: rgba(255, 255, 255, 0.28) !important;
            }
            table.data-table th:last-child {
                border-right-color: #014d4e !important;
            }
            table.data-table tr:nth-child(even) {
                background-color: #f9f9f9 !important;
            }
            table.data-table tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }
            .doc-footer {
                margin-top: 20px !important;
                font-size: 10.5px !important;
                color: #8c8c8c !important;
            }
        }
    </style>
</head>
<body>

<div class="container">
    <?php if (!isset($_GET['modal']) || $_GET['modal'] !== '1'): ?>
    <div class="no-print">
        <button class="btn" onclick="window.print()">Imprimir / Guardar como PDF</button>
    </div>
    <?php endif; ?>

    <div class="header">
        <img src="../logotipo/logo.png" alt="Logotipo del Hotel" class="header-logo">
        <div class="header-titles">
            <h1>Comprobante de Check-In</h1>
            <p>Sistema de Gestión Hotelero</p>
        </div>
    </div>

    <div class="section-title">Información General y del Huésped</div>
    <table class="grid-info">
        <tr>
            <td class="label">Folio Estancia:</td>
            <td class="val">#<?php echo (int)$estancia['id_estancia']; ?></td>
            <td class="label">Estatus:</td>
            <td class="val"><strong><?php echo htmlspecialchars($estancia['estatus_estancia']); ?></strong></td>
        </tr>
        <tr>
            <td class="label">Huésped:</td>
            <td class="val"><?php echo htmlspecialchars($nombre_completo_huesped); ?></td>
            <td class="label">ID Huésped:</td>
            <td class="val"><?php echo htmlspecialchars($estancia['id_huesped_codigo'] ?: 'N/D'); ?></td>
        </tr>
        <tr>
            <td class="label">Habitación:</td>
            <td class="val">Núm. <?php echo htmlspecialchars($estancia['numero_habitacion']); ?> (<?php echo htmlspecialchars($estancia['tipo_habitacion']); ?>)</td>
            <td class="label">Duración:</td>
            <td class="val"><?php echo (int)$noches; ?> noche(s)</td>
        </tr>
        <tr>
            <td class="label">Fecha Entrada:</td>
            <td class="val"><?php echo htmlspecialchars($estancia['fecha_entrada']); ?></td>
            <td class="label">Fecha Salida:</td>
            <td class="val"><?php echo htmlspecialchars($estancia['fecha_salida']); ?></td>
        </tr>
        <tr>
            <td class="label">Teléfono:</td>
            <td class="val"><?php echo htmlspecialchars($estancia['telefono'] ?: 'No registrado'); ?></td>
            <td class="label">Nacionalidad:</td>
            <td class="val"><?php echo htmlspecialchars($estancia['nacionalidad'] ?: 'No registrada'); ?></td>
        </tr>
        <tr>
            <td class="label">Atendido por:</td>
            <td class="val"><?php echo htmlspecialchars($nombre_recepcionista); ?></td>
            <td class="label">Precio/Noche:</td>
            <td class="val"><?php echo formatoPesos($estancia['precio_noche']); ?></td>
        </tr>
    </table>

    <div class="section-title">Resumen Financiero del Check-In</div>
    <table class="summary-table">
        <tr>
            <td class="s-label">Precio por Noche:</td>
            <td class="text-right"><?php echo formatoPesos($estancia['precio_noche']); ?></td>
        </tr>
        <tr>
            <td class="s-label">Número de Noches:</td>
            <td class="text-right"><?php echo (int)$noches; ?> noche(s)</td>
        </tr>
        <tr class="divider-after-total">
            <td class="s-label-strong">Costo Total de Estancia:</td>
            <td class="text-right"><strong><?php echo formatoPesos($total_hospedaje); ?></strong></td>
        </tr>
        <tr>
            <td class="s-label-strong">Total Pagado / Anticipo:</td>
            <td class="text-right"><strong><?php echo formatoPesos($total_pagado); ?></strong></td>
        </tr>
        <tr>
            <td class="s-label-strong">SALDO PENDIENTE:</td>
            <td class="text-right"><strong><?php echo formatoPesos($saldo_pendiente); ?></strong></td>
        </tr>
    </table>

    <div class="section-title">Detalle de Pagos Registrados</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 9%;"># Pago</th>
                <th style="width: 32%;">Referencia</th>
                <th style="width: 12%;">Tipo</th>
                <th style="width: 18%;">Fecha / Hora</th>
                <th style="width: 16%;">Método de Pago</th>
                <th style="width: 13%;">Monto</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($pagos) > 0): ?>
                <?php foreach ($pagos as $p): ?>
                    <tr>
                        <td class="text-center">#<?php echo (int)$p['id_pago']; ?></td>
                        <td class="text-left"><?php echo htmlspecialchars('Estancia #' . $estancia['id_estancia'] . ' - Hab. ' . $estancia['numero_habitacion']); ?></td>
                        <td class="text-center">Estancia</td>
                        <td class="text-center"><?php echo htmlspecialchars($p['fecha_pago']); ?></td>
                        <td class="text-center"><?php echo htmlspecialchars($p['metodo_pago']); ?></td>
                        <td class="text-right"><?php echo formatoPesos($p['monto']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="text-center" style="padding: 18px; color: #777;">No se registraron pagos o anticipos en esta estancia.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="doc-footer">&copy; 2026 HotelSys. Todos los derechos reservados.</div>
</div>

<script>
(function() {
    function prepararImpresionExacta() {
        try {
            if (window.parent && window.parent !== window) {
                var modal = window.frameElement ? window.frameElement.closest('.ventana-modal') : null;
                if (modal) {
                    modal.dataset.prevWidth = modal.style.width || '';
                    modal.dataset.prevMaxWidth = modal.style.maxWidth || '';
                    modal.dataset.prevLeft = modal.style.left || '';
                    modal.dataset.prevTop = modal.style.top || '';
                    modal.style.width = '100vw';
                    modal.style.maxWidth = '100vw';
                    modal.style.left = '0px';
                    modal.style.top = '0px';
                }
            }
        } catch (e) {}
    }

    function restaurarTrasImpresion() {
        try {
            if (window.parent && window.parent !== window) {
                var modal = window.frameElement ? window.frameElement.closest('.ventana-modal') : null;
                if (modal) {
                    if (modal.dataset.prevWidth !== undefined) modal.style.width = modal.dataset.prevWidth;
                    if (modal.dataset.prevMaxWidth !== undefined) modal.style.maxWidth = modal.dataset.prevMaxWidth;
                    if (modal.dataset.prevLeft !== undefined) modal.style.left = modal.dataset.prevLeft;
                    if (modal.dataset.prevTop !== undefined) modal.style.top = modal.dataset.prevTop;
                }
            }
        } catch (e) {}
    }

    window.addEventListener('beforeprint', prepararImpresionExacta);
    window.addEventListener('afterprint', restaurarTrasImpresion);
})();
</script>
</body>
</html>