<?php
session_start();
date_default_timezone_set('America/Mexico_City');

if (!isset($_SESSION['id_usuario'])) {
    header("Location: ../index.php");
    exit;
}

require_once __DIR__ . '/../config/conexion.php';

function formatoPesosTicketSrv($monto) {
    if ($monto === null || $monto === '') return '$0.00';
    return '$' . number_format((float)$monto, 2, '.', ',');
}

$es_modal = isset($_GET['modal']) && $_GET['modal'] === '1';
$datos = $_SESSION['ticket_checkout_servicio_datos'] ?? ($_SESSION['ticket_servicio_datos'] ?? null);

$id_estancia       = $datos['id_estancia'] ?? null;
$numero_habitacion = $datos['numero_habitacion'] ?? '';
$huesped_texto     = $datos['huesped'] ?? 'Huésped';
$codigo_huesped    = $datos['codigo_huesped'] ?? '';
$estado_pago       = strtoupper((string)($datos['estado_pago'] ?? 'PAGADO'));
$metodo_pago       = strtoupper((string)($datos['metodo_pago'] ?? 'EFECTIVO'));
$fecha_ticket      = $datos['fecha'] ?? date('Y-m-d H:i:s');
$items             = (isset($datos['items']) && is_array($datos['items'])) ? $datos['items'] : [];

if (($numero_habitacion === '' || $huesped_texto === 'Huésped' || $codigo_huesped === '') && !empty($id_estancia)) {
    $sql_hab = "SELECT h.numero_habitacion, hu.nombre, hu.apellido_p, hu.apellido_m, hu.identificador
                FROM estancias e
                INNER JOIN habitaciones h ON e.id_habitacion = h.id_habitacion
                INNER JOIN huesped hu ON e.id_huesped = hu.id_huesped
                WHERE e.id_estancia = :id_estancia
                LIMIT 1";
    $stmt_hab = $pdo->prepare($sql_hab);
    $stmt_hab->execute(['id_estancia' => $id_estancia]);
    $hab_info = $stmt_hab->fetch();

    if ($hab_info) {
        if ($numero_habitacion === '') {
            $numero_habitacion = $hab_info['numero_habitacion'] ?? '';
        }
        $nombre_completo = trim(($hab_info['nombre'] ?? '') . ' ' . ($hab_info['apellido_p'] ?? '') . ' ' . ($hab_info['apellido_m'] ?? ''));
        if ($nombre_completo !== '' && $huesped_texto === 'Huésped') {
            $huesped_texto = $nombre_completo;
        }
        if ($codigo_huesped === '') {
            $codigo_huesped = $hab_info['identificador'] ?? '';
        }
    }
}

$habitacion_texto = $numero_habitacion !== '' ? ('Hab. ' . $numero_habitacion) : 'Estancia';

$total_general = 0.0;
$cantidad_total = 0;
foreach ($items as $it) {
    $cant = max(1, (int)($it['cantidad'] ?? 1));
    $prec = (float)($it['precio'] ?? 0);
    $total_general += ($cant * $prec);
    $cantidad_total += $cant;
}

$hash_base = $fecha_ticket . ($id_estancia ?? '0') . $total_general . count($items);
$folio_ticket = 'SRV-' . date('ymd', strtotime($fecha_ticket)) . '-' . strtoupper(substr(md5($hash_base), 0, 5));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket <?php echo htmlspecialchars($folio_ticket); ?></title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "Courier New", Courier, ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            background-color: <?php echo $es_modal ? '#f9fafb' : '#e5e7eb'; ?>;
            color: #111827;
            margin: 0;
            padding: <?php echo $es_modal ? '18px 12px' : '28px 12px'; ?>;
            font-size: 12px;
            line-height: 1.35;
        }
        .escena-ticket {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .ticket-papel {
            width: 300px;
            background-color: #fffef9;
            position: relative;
            padding: 18px 14px 20px 14px;
            box-shadow: 0 10px 22px rgba(0, 0, 0, 0.12);
        }
        .ticket-papel::before,
        .ticket-papel::after {
            content: "";
            position: absolute;
            left: 0;
            width: 100%;
            height: 8px;
            background-repeat: repeat-x;
        }
        .ticket-papel::before {
            top: -8px;
            background-image: linear-gradient(135deg, transparent 50%, #fffef9 50%), linear-gradient(225deg, transparent 50%, #fffef9 50%);
            background-size: 12px 8px;
        }
        .ticket-papel::after {
            bottom: -8px;
            background-image: linear-gradient(45deg, transparent 50%, #fffef9 50%), linear-gradient(315deg, transparent 50%, #fffef9 50%);
            background-size: 12px 8px;
        }
        .centro {
            text-align: center;
        }
        .hotel-nombre {
            font-size: 16px;
            font-weight: 900;
            letter-spacing: 1px;
            margin: 0;
            text-transform: uppercase;
        }
        .hotel-sub {
            font-size: 10px;
            color: #4b5563;
            margin: 2px 0 0 0;
        }
        .guion-punteado {
            border: 0;
            border-top: 1px dashed #374151;
            margin: 10px 0;
        }
        .guion-doble {
            border: 0;
            border-top: 1px solid #111827;
            border-bottom: 1px solid #111827;
            height: 3px;
            margin: 10px 0;
        }
        .folio-badge {
            display: inline-block;
            margin-top: 6px;
            padding: 2px 8px;
            border: 1px solid #111827;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }
        .dato-linea {
            display: flex;
            justify-content: space-between;
            gap: 6px;
            font-size: 11px;
            margin-bottom: 3px;
        }
        .dato-lbl {
            color: #4b5563;
            flex-shrink: 0;
        }
        .dato-val {
            font-weight: 700;
            text-align: right;
            word-break: break-word;
        }
        table.tabla-ticket {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }
        table.tabla-ticket th {
            text-align: left;
            font-weight: 800;
            padding-bottom: 5px;
            border-bottom: 1px dashed #374151;
        }
        table.tabla-ticket th.der,
        table.tabla-ticket td.der {
            text-align: right;
        }
        table.tabla-ticket td {
            padding: 6px 0 4px 0;
            vertical-align: top;
        }
        .srv-titulo {
            font-weight: 700;
            color: #111827;
        }
        .srv-detalle {
            font-size: 10px;
            color: #4b5563;
        }
        .totales-area {
            margin-top: 6px;
        }
        .total-final {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
            font-weight: 900;
            padding: 6px 0;
        }
        .firma-box {
            margin-top: 18px;
            text-align: center;
            font-size: 10px;
            color: #4b5563;
        }
        .linea-firma {
            width: 80%;
            margin: 18px auto 4px auto;
            border-top: 1px solid #374151;
        }
        .pie-ticket {
            margin-top: 10px;
            text-align: center;
            font-size: 10px;
            color: #374151;
        }
        .barra-botones {
            width: 300px;
            margin-top: 16px;
            display: flex;
            gap: 8px;
        }
        .btn-acc {
            flex: 1;
            padding: 8px 10px;
            border: 1px solid #111827;
            border-radius: 6px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-imp {
            background-color: #014d4e;
            border-color: #014d4e;
            color: #ffffff;
        }
        .btn-cer {
            background-color: #ffffff;
            color: #111827;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
                margin: 0;
            }
            .ticket-papel {
                width: 100%;
                max-width: 80mm;
                box-shadow: none;
                background: #ffffff;
                padding: 6px 4px;
            }
            .ticket-papel::before,
            .ticket-papel::after,
            .barra-botones {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="escena-ticket">
        <div class="ticket-papel">
            <div class="centro">
                <h1 class="hotel-nombre">HotelSys</h1>
                <p class="hotel-sub">COMPROBANTE DE SERVICIOS</p>
                <div class="folio-badge">FOLIO: <?php echo htmlspecialchars($folio_ticket); ?></div>
            </div>

            <hr class="guion-punteado">

            <div class="dato-linea">
                <span class="dato-lbl">FECHA:</span>
                <span class="dato-val"><?php echo htmlspecialchars($fecha_ticket); ?></span>
            </div>
            <div class="dato-linea">
                <span class="dato-lbl">HABITACIÓN:</span>
                <span class="dato-val"><?php echo htmlspecialchars($habitacion_texto); ?></span>
            </div>
            <div class="dato-linea">
                <span class="dato-lbl">HUÉSPED:</span>
                <span class="dato-val"><?php echo htmlspecialchars($huesped_texto); ?></span>
            </div>
            <?php if ($codigo_huesped !== ''): ?>
            <div class="dato-linea">
                <span class="dato-lbl">CÓDIGO:</span>
                <span class="dato-val"><?php echo htmlspecialchars($codigo_huesped); ?></span>
            </div>
            <?php endif; ?>
            <div class="dato-linea">
                <span class="dato-lbl">ESTATUS:</span>
                <span class="dato-val"><?php echo htmlspecialchars($estado_pago); ?></span>
            </div>
            <div class="dato-linea">
                <span class="dato-lbl">MÉTODO:</span>
                <span class="dato-val"><?php echo htmlspecialchars($metodo_pago); ?></span>
            </div>

            <hr class="guion-punteado">

            <table class="tabla-ticket">
                <thead>
                    <tr>
                        <th style="width: 16%;">CANT</th>
                        <th style="width: 54%;">CONCEPTO</th>
                        <th class="der" style="width: 30%;">IMPORTE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($items) > 0): ?>
                        <?php foreach ($items as $it): ?>
                            <?php
                                $cant = max(1, (int)($it['cantidad'] ?? 1));
                                $prec = (float)($it['precio'] ?? 0);
                                $imp  = $cant * $prec;
                                $nom  = $it['nombre'] ?? 'Servicio';
                                $desc = $it['descripcion'] ?? '';
                            ?>
                            <tr>
                                <td><?php echo $cant; ?>x</td>
                                <td>
                                    <div class="srv-titulo"><?php echo htmlspecialchars($nom); ?></div>
                                    <?php if ($desc !== ''): ?>
                                        <div class="srv-detalle"><?php echo htmlspecialchars($desc); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="der"><strong><?php echo formatoPesosTicketSrv($imp); ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" style="text-align: center; color: #4b5563;">Servicios / Consumos liquidados</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <div class="totales-area">
                <hr class="guion-punteado">
                <div class="dato-linea">
                    <span class="dato-lbl">CONCEPTOS:</span>
                    <span class="dato-val"><?php echo $cantidad_total; ?></span>
                </div>
                <hr class="guion-doble">
                <div class="total-final">
                    <span>TOTAL:</span>
                    <span><?php echo formatoPesosTicketSrv($total_general); ?></span>
                </div>
                <hr class="guion-doble">
            </div>

            <div class="firma-box">
                <div class="linea-firma"></div>
                <div>FIRMA DE CONFORMIDAD</div>
            </div>

            <div class="pie-ticket">
                *** GRACIAS POR SU PREFERENCIA ***<br>
                CONSERVE ESTE TICKET PARA ACLARACIONES
            </div>
        </div>

        <?php if (!$es_modal): ?>
            <div class="barra-botones">
                <button type="button" class="btn-acc btn-imp" onclick="window.print()">Imprimir</button>
                <button type="button" class="btn-acc btn-cer" onclick="window.close()">Cerrar</button>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>