<?php
// reportes/generar_reporte_turno.php
session_start();

// 1. Validar autenticación
if (!isset($_SESSION['id_usuario'])) {
    header("Location: ../index.php");
    exit;
}

require_once '../config/conexion.php';

// Validar que venga el ID del turno por GET
if (!isset($_GET['id_turno']) || empty($_GET['id_turno'])) {
    die("ID de turno no especificado.");
}

$id_turno = intval($_GET['id_turno']);

// 2. Obtener la información general del turno y del usuario
$stmt_turno = $pdo->prepare("
    SELECT t.*, u.nombre_completo, u.rol 
    FROM turnos t
    JOIN usuarios u ON t.id_usuario = u.id_usuario
    WHERE t.id_turno = :id_turno
    LIMIT 1
");
$stmt_turno->execute(['id_turno' => $id_turno]);
$turno = $stmt_turno->fetch();

if (!$turno) {
    die("El turno especificado no existe.");
}

// Determinar el texto del rol según las reglas solicitadas
$rol_original = trim($turno['rol']);
$texto_rol = 'Caja'; // Valor por defecto si hubiera otro
if ($rol_original === 'Administrador') {
    $texto_rol = 'Administrador';
} elseif ($rol_original === 'Recepcionista') {
    $texto_rol = 'Recepción';
} elseif ($rol_original === 'Vendedor') {
    $texto_rol = 'Servicio';
}

// 3. Calcular los totales de cobros de este turno específico
$total_efectivo = 0.00;
$total_transferencia = 0.00;

$sql_est = $pdo->prepare("SELECT metodo_pago, SUM(monto) AS total FROM pagos_estancias WHERE id_turno = :id_turno GROUP BY metodo_pago");
$sql_est->execute(['id_turno' => $id_turno]);
foreach ($sql_est->fetchAll() as $c) {
    if ($c['metodo_pago'] === 'Efectivo') $total_efectivo += $c['total'];
    if ($c['metodo_pago'] === 'Trasferencia' || $c['metodo_pago'] === 'Transferencia') $total_transferencia += $c['total'];
}

$sql_ser = $pdo->prepare("SELECT metodo_pago, SUM(monto) AS total FROM pagos_servicios WHERE id_turno = :id_turno AND (estado_pago = 'Pagado' OR estado_pago IS NULL) GROUP BY metodo_pago");
$sql_ser->execute(['id_turno' => $id_turno]);
foreach ($sql_ser->fetchAll() as $c) {
    if ($c['metodo_pago'] === 'Efectivo') $total_efectivo += $c['total'];
    if ($c['metodo_pago'] === 'Trasferencia' || $c['metodo_pago'] === 'Transferencia') $total_transferencia += $c['total'];
}

$total_cobrado = $total_efectivo + $total_transferencia;
$efectivo_esperado = floatval($turno['monto_inicial']) + $total_efectivo;
$monto_final_caja = ($turno['estatus'] === 'cerrado') ? floatval($turno['monto_final']) : $efectivo_esperado;

// 4. Obtener la lista detallada de los cobros realizados en el turno
$sql_historial = "
    SELECT 
        'Estancia' AS tipo_cobro,
        p.id_pago,
        p.id_estancia,
        NULL AS tipo_servicio,
        NULL AS nombre_servicio,
        p.metodo_pago,
        p.monto,
        p.fecha_pago
    FROM pagos_estancias p
    WHERE p.id_turno = :id_turno1

    UNION ALL

    SELECT 
        'Servicio' AS tipo_cobro,
        p.id_pago,
        p.id_estancia,
        s.tipo_servicio,
        s.nombre_servicio,
        p.metodo_pago,
        p.monto,
        p.fecha_pago
    FROM pagos_servicios p
    LEFT JOIN servicios s ON p.id_servicio = s.id_servicio
    WHERE p.id_turno = :id_turno2 AND (p.estado_pago = 'Pagado' OR p.estado_pago IS NULL)

    ORDER BY fecha_pago DESC
";
$stmt_h = $pdo->prepare($sql_historial);
$stmt_h->execute(['id_turno1' => $id_turno, 'id_turno2' => $id_turno]);
$lista_cobros = $stmt_h->fetchAll();

// --- GENERADOR DE PDF NATIVO EN PHP CON LA MISMA PLANTILLA Y ESTILO DEL REPORTE ---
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

function construirPdfReporteTurno(array $turno, $texto_rol, $total_efectivo, $total_transferencia, $total_cobrado, $efectivo_esperado, $monto_final_caja, array $lista_cobros) {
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
        $ratioW = $maxW / $logoImg['width'];
        $ratioH = $maxH / $logoImg['height'];
        $escala = min($ratioW, $ratioH);
        $logoAncho = round($logoImg['width'] * $escala, 2);
        $logoAlto = round($logoImg['height'] * $escala, 2);
    }

    $bloques[] = [
        'tipo' => 'encabezado',
        'titulo' => 'REPORTE DE TURNO DE CAJA',
        'subtitulo' => 'Sistema de Gestión Hotelero',
        'logo_ancho' => $logoAncho,
        'logo_alto' => $logoAlto,
        'alto' => ($logoAlto > 0 ? ($logoAlto + 48) : 56)
    ];

    $bloques[] = ['tipo' => 'seccion', 'texto' => 'Información General', 'alto' => 28];

    $infoFilas = [
        ['No. Turno:', '#' . $turno['id_turno'], 'Estatus:', ucfirst((string)$turno['estatus']), true],
        ['Caja Operada:', ucwords(str_replace('_', ' ', (string)$turno['numero_caja'])), 'Fecha Inicio:', (string)$turno['fecha_inicio'], false],
        ['Nombre:', (string)$turno['nombre_completo'], 'Fecha Cierre:', ($turno['fecha_fin'] ? (string)$turno['fecha_fin'] : 'En curso'), false],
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

    $bloques[] = ['tipo' => 'seccion', 'texto' => 'Arqueo y Resumen Financiero', 'alto' => 28];

    $resumenFilas = [
        ['Fondo Inicial:', '$' . number_format((float)$turno['monto_inicial'], 2, '.', ','), false, false],
        ['Cobros en Efectivo:', '$' . number_format((float)$total_efectivo, 2, '.', ','), false, false],
        ['Cobros por Transferencia:', '$' . number_format((float)$total_transferencia, 2, '.', ','), false, true],
        ['Efectivo Total Generado Durante el Turno:', '$' . number_format((float)$total_cobrado, 2, '.', ','), true, false],
        ['Monto Total + Fondo Inicial:', '$' . number_format((float)$efectivo_esperado, 2, '.', ','), true, false],
        ['TOTAL:', '$' . number_format((float)$monto_final_caja, 2, '.', ','), true, false],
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

    $bloques[] = ['tipo' => 'seccion', 'texto' => 'Detalle de Actividad y Cobros del Turno', 'alto' => 28];
    $bloques[] = ['tipo' => 'tabla_header', 'alto' => 22];

    if (count($lista_cobros) > 0) {
        foreach ($lista_cobros as $idx => $cobro) {
            $ref = ($cobro['tipo_cobro'] === 'Estancia')
                ? 'Estancia #' . $cobro['id_estancia']
                : ($cobro['tipo_servicio'] . ': ' . $cobro['nombre_servicio']);
            $bloques[] = [
                'tipo' => 'tabla_fila',
                'zebra' => ($idx % 2 === 1),
                'id_pago' => '#' . $cobro['id_pago'],
                'referencia' => $ref,
                'tipo_cobro' => (string)$cobro['tipo_cobro'],
                'fecha' => (string)$cobro['fecha_pago'],
                'metodo' => (string)$cobro['metodo_pago'],
                'monto' => '$' . number_format((float)$cobro['monto'], 2, '.', ','),
                'alto' => 20
            ];
        }
    } else {
        $bloques[] = [
            'tipo' => 'tabla_vacia',
            'texto' => 'No se registraron cobros en este turno.',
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
                    $ops[] = "0.2 0.2 0.2 rg BT /F1 9 Tf " . ($marginX + 78) . " {$yTxt} Td (" . pdfEsc(substr($b['v1'], 0, 28)) . ") Tj ET";
                    $ops[] = "0.33 0.33 0.33 rg BT /F2 9 Tf {$col2X} {$yTxt} Td (" . pdfEsc($b['l2']) . ") Tj ET";
                    $fVal2 = !empty($b['v2_bold']) ? '/F2' : '/F1';
                    $ops[] = "0.2 0.2 0.2 rg BT {$fVal2} 9 Tf " . ($col2X + 76) . " {$yTxt} Td (" . pdfEsc(substr($b['v2'], 0, 26)) . ") Tj ET";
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
    $pdfBytes = construirPdfReporteTurno(
        $turno,
        $texto_rol,
        $total_efectivo,
        $total_transferencia,
        $total_cobrado,
        $efectivo_esperado,
        $monto_final_caja,
        $lista_cobros
    );
    $filename = 'Reporte de Turno - #' . (int)$turno['id_turno'] . '.pdf';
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
    <title>Reporte de Turno #<?php echo $turno['id_turno']; ?></title>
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
            width: 16%;
            color: #555555;
            white-space: nowrap;
        }
        .grid-info td.val {
            width: 34%;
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
        .summary-table tr.divider-after-transfer td {
            border-bottom: 1.2px solid #014d4e;
            padding-bottom: 8px;
        }
        .summary-table tr.divider-after-transfer + tr td {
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
            background: #2563eb;
            color: white;
            border: none;
            padding: 10px 20px;
            font-size: 14px;
            cursor: pointer;
            border-radius: 5px;
            font-weight: bold;
        }
        .btn:hover {
            background: #1d4ed8;
        }
        .doc-footer {
            text-align: center;
            color: #8c8c8c;
            font-size: 11px;
            margin-top: 26px;
            padding-top: 6px;
        }
        @media print {
            .no-print {
                display: none;
            }
            html, body {
                padding: 0;
                background: #ffffff !important;
            }
        }
    </style>
</head>
<body>

<div class="container">
    <?php if (!isset($_GET['modal']) || $_GET['modal'] !== '1'): ?>
    <!-- Botón de acción para imprimir / guardar como PDF -->
    <div class="no-print">
        <button class="btn" onclick="window.print()">🖨️ Imprimir / Guardar como PDF</button>
    </div>
    <?php endif; ?>

    <div class="header">
        <img src="../logotipo/logo.png" alt="Logotipo del Hotel" class="header-logo">
        <div class="header-titles">
            <h1>Reporte de Turno de Caja</h1>
            <p>Sistema de Gestión Hotelero</p>
        </div>
    </div>

    <div class="section-title">Información General</div>
    <table class="grid-info">
        <tr>
            <td class="label">No. Turno:</td>
            <td class="val">#<?php echo $turno['id_turno']; ?></td>
            <td class="label">Estatus:</td>
            <td class="val"><strong><?php echo ucfirst($turno['estatus']); ?></strong></td>
        </tr>
        <tr>
            <td class="label">Caja Operada:</td>
            <td class="val"><?php echo ucwords(str_replace('_', ' ', $turno['numero_caja'])); ?></td>
            <td class="label">Fecha Inicio:</td>
            <td class="val"><?php echo $turno['fecha_inicio']; ?></td>
        </tr>
        <tr>
            <td class="label">Nombre:</td>
            <td class="val"><?php echo htmlspecialchars($turno['nombre_completo']); ?></td>
            <td class="label">Fecha Cierre:</td>
            <td class="val"><?php echo ($turno['fecha_fin'] ? $turno['fecha_fin'] : 'En curso'); ?></td>
        </tr>
    </table>

    <div class="section-title">Arqueo y Resumen Financiero</div>
    <table class="summary-table">
        <tr>
            <td class="s-label">Fondo Inicial:</td>
            <td class="text-right">$<?php echo number_format($turno['monto_inicial'], 2, '.', ','); ?></td>
        </tr>
        <tr>
            <td class="s-label">Cobros en Efectivo:</td>
            <td class="text-right">$<?php echo number_format($total_efectivo, 2, '.', ','); ?></td>
        </tr>
        <tr class="divider-after-transfer">
            <td class="s-label">Cobros por Transferencia:</td>
            <td class="text-right">$<?php echo number_format($total_transferencia, 2, '.', ','); ?></td>
        </tr>
        <tr>
            <td class="s-label-strong">Efectivo Total Generado Durante el Turno:</td>
            <td class="text-right"><strong>$<?php echo number_format($total_cobrado, 2, '.', ','); ?></strong></td>
        </tr>
        <tr>
            <td class="s-label-strong">Monto Total + Fondo Inicial:</td>
            <td class="text-right"><strong>$<?php echo number_format($efectivo_esperado, 2, '.', ','); ?></strong></td>
        </tr>
        <tr>
            <td class="s-label-strong">TOTAL:</td>
            <td class="text-right"><strong>$<?php echo number_format($monto_final_caja, 2, '.', ','); ?></strong></td>
        </tr>
    </table>

    <div class="section-title">Detalle de Actividad y Cobros del Turno</div>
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
            <?php if (count($lista_cobros) > 0): ?>
                <?php foreach ($lista_cobros as $cobro): ?>
                    <?php 
                        $ref = ($cobro['tipo_cobro'] === 'Estancia') 
                            ? 'Estancia #' . $cobro['id_estancia'] 
                            : $cobro['tipo_servicio'] . ': ' . $cobro['nombre_servicio'];
                    ?>
                    <tr>
                        <td class="text-center">#<?php echo $cobro['id_pago']; ?></td>
                        <td class="text-left"><?php echo htmlspecialchars($ref); ?></td>
                        <td class="text-center"><?php echo $cobro['tipo_cobro']; ?></td>
                        <td class="text-center"><?php echo $cobro['fecha_pago']; ?></td>
                        <td class="text-center"><?php echo htmlspecialchars($cobro['metodo_pago']); ?></td>
                        <td class="text-right">$<?php echo number_format($cobro['monto'], 2, '.', ','); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="text-center" style="padding: 20px; color: #777;">No se registraron cobros en este turno.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="doc-footer">&copy; 2026 HotelSys. Todos los derechos reservados.</div>
</div>

</body>
</html>