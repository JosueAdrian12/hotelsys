<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Normalizar id de usuario en sesión por si el login usa otra llave
if (!isset($_SESSION['id_usuario'])) {
    foreach (['usuario_id', 'id', 'user_id'] as $kSes) {
        if (isset($_SESSION[$kSes]) && is_numeric($_SESSION[$kSes])) {
            $_SESSION['id_usuario'] = (int) $_SESSION[$kSes];
            break;
        }
    }
}

$idUsuarioSesion = isset($_SESSION['id_usuario']) ? (int) $_SESSION['id_usuario'] : 0;

// Fijar zona horaria de México (Centro de México)
date_default_timezone_set('America/Mexico_City');

require_once __DIR__ . '/config/conexion.php';

// Obtener rol y usuario del usuario actual desde BD (con respaldo a sesión)
$rolUsuarioActual = '';
$usuarioActual = '';
if ($idUsuarioSesion > 0) {
    $stmtUsr = $pdo->prepare("SELECT rol, usuario FROM usuarios WHERE id_usuario = :id_usuario LIMIT 1");
    $stmtUsr->execute([':id_usuario' => $idUsuarioSesion]);
    $filaUsr = $stmtUsr->fetch();
    if ($filaUsr) {
        $rolDb = trim((string) ($filaUsr['rol'] ?? ''));
        if ($rolDb !== '') {
            $rolUsuarioActual = $rolDb;
            $_SESSION['rol'] = $rolUsuarioActual;
        }
        $usuarioDb = trim((string) ($filaUsr['usuario'] ?? ''));
        if ($usuarioDb !== '') {
            $usuarioActual = $usuarioDb;
            $_SESSION['usuario'] = $usuarioActual;
        }
    }
}
if ($rolUsuarioActual === '' && isset($_SESSION['rol'])) {
    $rolUsuarioActual = trim((string) $_SESSION['rol']);
}
if ($usuarioActual === '') {
    foreach (['usuario', 'user'] as $kUsr) {
        if (!empty($_SESSION[$kUsr]) && is_string($_SESSION[$kUsr]) && trim($_SESSION[$kUsr]) !== '') {
            $usuarioActual = trim($_SESSION[$kUsr]);
            break;
        }
    }
}
if ($usuarioActual === '') {
    $usuarioActual = 'Usuario';
}
$mensajeBienvenida = '¡Hola ' . $usuarioActual . ', Bienvenido de Nuevo a HotelSys!';

$rolNormalizado = strtolower(trim($rolUsuarioActual));

// Determinar qué slides (0 = Hab por tipo, 1 = Servicios, 2 = Estatus habitaciones) ve el rol
// Si el rol no coincide con los roles limitados, por defecto se permiten todas las gráficas
$slidesPermitidos = [0, 1, 2];
if ($rolNormalizado === 'recepcionista') {
    $slidesPermitidos = [0];
} elseif ($rolNormalizado === 'vendedor') {
    $slidesPermitidos = [1];
} elseif ($rolNormalizado === 'gobernante') {
    $slidesPermitidos = [2];
} elseif ($rolNormalizado === 'administrador' || $rolNormalizado === 'contador') {
    $slidesPermitidos = [0, 1, 2];
}

$totalGraficasVisibles = count($slidesPermitidos);
$esCarruselMultiple    = $totalGraficasVisibles > 1;

$formatearCaja = static function (?string $cajaRaw): string {
    $limpia = trim((string) $cajaRaw);
    if ($limpia === '') {
        return 'Caja';
    }
    if (preg_match('/^caja[_\-\s]*(\d+)$/i', $limpia, $m)) {
        return 'Caja ' . (int) $m[1];
    }
    $conEspacios = preg_replace('/[_-]+/', ' ', $limpia);
    return ucwords(strtolower(trim((string) $conEspacios)));
};

$formatearTextoAmigable = static function (?string $txt): string {
    $limpio = trim((string) $txt);
    if ($limpio === '') {
        return '';
    }
    $conEspacios = preg_replace('/[_-]+/', ' ', $limpio);
    return ucfirst(strtolower(trim((string) $conEspacios)));
};

$conteos = [
    'disponible'    => 0,
    'ocupada'       => 0,
    'limpieza'      => 0,
    'mantenimiento' => 0,
];

$sqlConteos = "SELECT LOWER(TRIM(estatus)) AS estatus, COUNT(*) AS total
               FROM habitaciones
               GROUP BY LOWER(TRIM(estatus))";
$stmtConteos = $pdo->query($sqlConteos);

while ($fila = $stmtConteos->fetch()) {
    $estado = $fila['estatus'];
    if (isset($conteos[$estado])) {
        $conteos[$estado] = (int) $fila['total'];
    }
}

$estatusHabitacionData = [
    'labels' => ['Disponible', 'Ocupado', 'Limpieza', 'Mantenimiento'],
    'values' => [
        $conteos['disponible'],
        $conteos['ocupada'],
        $conteos['limpieza'],
        $conteos['mantenimiento'],
    ],
];

// Habitaciones en limpieza o mantenimiento para el panel lateral en la 3ra gráfica
$sqlHabAtencion = "SELECT *
                   FROM habitaciones
                   WHERE LOWER(TRIM(estatus)) IN ('limpieza', 'mantenimiento')
                   ORDER BY FIELD(LOWER(TRIM(estatus)), 'limpieza', 'mantenimiento'), id_habitacion ASC";
$habitacionesAtencion = $pdo->query($sqlHabAtencion)->fetchAll();

$tiposHabitacionBase = [
    'individual' => 'Individual',
    'doble'      => 'Doble',
    'triple'     => 'Triple',
    'familiar'   => 'Familiar',
    'estandar'   => 'Estandar',
    'suite'      => 'Suite',
];

$tiposServiciosBase = [
    'restaurant' => 'Restaurant',
    'bar'        => 'Bar',
    'lavanderia' => 'Lavanderia',
    'spa'        => 'Spa',
];

$diasSemanaEs = [
    'Mon' => 'Lun',
    'Tue' => 'Mar',
    'Wed' => 'Mié',
    'Thu' => 'Jue',
    'Fri' => 'Vie',
    'Sat' => 'Sáb',
    'Sun' => 'Dom',
];

$mesesCortosEs = [
    1  => 'Ene', 2  => 'Feb', 3  => 'Mar', 4  => 'Abr',
    5  => 'May', 6  => 'Jun', 7  => 'Jul', 8  => 'Ago',
    9  => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
];

$mesesEs = [
    1  => 'Enero',      2  => 'Febrero',    3  => 'Marzo',     4  => 'Abril',
    5  => 'Mayo',       6  => 'Junio',      7  => 'Julio',     8  => 'Agosto',
    9  => 'Septiembre', 10 => 'Octubre',    11 => 'Noviembre', 12 => 'Diciembre',
];

// Fecha y ventana de hoy en hora de México
$fechaMexico = date('Y-m-d');
$hace24Horas = date('Y-m-d H:i:s', strtotime('-24 hours'));
$anioActual  = (int) date('Y');
$mesActual   = (int) date('m');

$fechaBaseTs = strtotime($fechaMexico);
$diaCortoHoy = $diasSemanaEs[date('D', $fechaBaseTs)] ?? date('D', $fechaBaseTs);
$mesCortoHoy = $mesesCortosEs[(int) date('n', $fechaBaseTs)] ?? '';
$tituloEstatusHabitaciones = sprintf(
    'Habitaciones - %s %02d %s %d',
    $diaCortoHoy,
    (int) date('j', $fechaBaseTs),
    $mesCortoHoy,
    (int) date('Y', $fechaBaseTs)
);

// Rangos de consulta optimizados en una sola pasada por bloque
$diaMinTs    = strtotime('-60 days', $fechaBaseTs);
$diaMaxTs    = strtotime('+15 days', $fechaBaseTs);
$diaMinStr   = date('Y-m-d', $diaMinTs);

$lunesActualTs     = strtotime('monday this week', $fechaBaseTs);
$claveSemanaActual = date('Y-m-d', $lunesActualTs);

$mesMaxTs  = strtotime(sprintf('%04d-%02d-01 +12 months', $anioActual, $mesActual));
$mesMaxStr = date('Y-m-t', $mesMaxTs);

$anioMin = $anioActual - 10;
$anioMax = $anioActual + 5;

$normalizarTipoHab = static function (string $raw): string {
    $k = strtolower(trim($raw));
    return $k === 'estándar' ? 'estandar' : $k;
};

// Base común de días, semanas, meses y años
$diasLista         = [];
$diasHabMapa       = [];
$diasServiciosMapa = [];
$claveDiaActual    = $fechaMexico;

for ($ts = $diaMinTs; $ts <= $diaMaxTs; $ts = strtotime('+1 day', $ts)) {
    $fKey    = date('Y-m-d', $ts);
    $dCort   = $diasSemanaEs[date('D', $ts)] ?? date('D', $ts);
    $etiqDia = sprintf('%s %02d %s %d', $dCort, (int) date('j', $ts), $mesesCortosEs[(int) date('n', $ts)] ?? '', (int) date('Y', $ts));
    $diasLista[] = ['key' => $fKey, 'label' => $etiqDia];

    $diasHabMapa[$fKey] = [
        'titulo' => $etiqDia,
        'mapa'   => array_fill_keys(array_keys($tiposHabitacionBase), 0.0),
        'labels' => $tiposHabitacionBase,
    ];
    $diasServiciosMapa[$fKey] = [
        'titulo' => $etiqDia,
        'mapa'   => array_fill_keys(array_keys($tiposServiciosBase), 0.0),
        'labels' => $tiposServiciosBase,
    ];
}

$semanasLista      = [];
$semanasLabelsDias = [];
for ($wOffset = -12; $wOffset <= 4; $wOffset++) {
    $lunesSemTs   = strtotime(($wOffset >= 0 ? "+{$wOffset} weeks" : "{$wOffset} weeks"), $lunesActualTs);
    $domingoSemTs = strtotime('+6 days', $lunesSemTs);
    $claveSem     = date('Y-m-d', $lunesSemTs);

    $etiqSem = sprintf(
        '%02d %s - %02d %s %d',
        (int) date('j', $lunesSemTs),
        $mesesCortosEs[(int) date('n', $lunesSemTs)] ?? '',
        (int) date('j', $domingoSemTs),
        $mesesCortosEs[(int) date('n', $domingoSemTs)] ?? '',
        (int) date('Y', $domingoSemTs)
    );
    $semanasLista[] = ['key' => $claveSem, 'label' => $etiqSem];

    $labelsDias = [];
    $fechasDias = [];
    for ($iDia = 0; $iDia < 7; $iDia++) {
        $diaTs        = strtotime("+{$iDia} days", $lunesSemTs);
        $dCort        = $diasSemanaEs[date('D', $diaTs)] ?? date('D', $diaTs);
        $labelsDias[] = sprintf('%s %s/%s', $dCort, date('d', $diaTs), date('m', $diaTs));
        $fechasDias[] = date('Y-m-d', $diaTs);
    }
    $semanasLabelsDias[$claveSem] = [
        'titulo' => $etiqSem,
        'labels' => $labelsDias,
        'fechas' => $fechasDias,
    ];
}

$mesesClaves    = [];
$claveMesActual = sprintf('%04d-%02d', $anioActual, $mesActual);
for ($offset = -24; $offset <= 12; $offset++) {
    $tsMes         = strtotime(sprintf('%04d-%02d-01 %s', $anioActual, $mesActual, $offset >= 0 ? "+{$offset} months" : "{$offset} months"));
    $yM            = (int) date('Y', $tsMes);
    $mM            = (int) date('n', $tsMes);
    $clave         = sprintf('%04d-%02d', $yM, $mM);
    $mesesClaves[] = ['key' => $clave, 'label' => ($mesesEs[$mM] ?? '') . ' ' . $yM];
}

$aniosLista      = [];
$claveAnioActual = (string) $anioActual;
for ($yLoop = $anioMin; $yLoop <= $anioMax; $yLoop++) {
    $yKey         = (string) $yLoop;
    $aniosLista[] = ['key' => $yKey, 'label' => $yKey];
}

// =========================================================================
// 1. GRÁFICA 1: Ingreso total de habitaciones por tipo
// =========================================================================
$sqlHabDineroRango = "SELECT DATE(pe.fecha_pago) AS dia,
                             LOWER(TRIM(h.tipo_habitacion)) AS tipo,
                             COALESCE(SUM(pe.monto), 0) AS total_dinero
                      FROM pagos_estancias pe
                      INNER JOIN estancias e ON pe.id_estancia = e.id_estancia
                      INNER JOIN habitaciones h ON e.id_habitacion = h.id_habitacion
                      WHERE DATE(pe.fecha_pago) BETWEEN :f_ini AND :f_fin
                        AND LOWER(TRIM(e.estatus_estancia)) <> 'cancelada'
                      GROUP BY DATE(pe.fecha_pago), LOWER(TRIM(h.tipo_habitacion))";
$stmtHabDinero = $pdo->prepare($sqlHabDineroRango);
$stmtHabDinero->execute([':f_ini' => $diaMinStr, ':f_fin' => $mesMaxStr]);

$acumMesHab  = [];
$acumAnioHab = [];

while ($row = $stmtHabDinero->fetch()) {
    $diaStr = (string) $row['dia'];
    $tipo   = $normalizarTipoHab((string) $row['tipo']);
    $monto  = round((float) $row['total_dinero'], 2);
    if ($tipo === '') {
        continue;
    }

    if (isset($diasHabMapa[$diaStr])) {
        if (!isset($diasHabMapa[$diaStr]['mapa'][$tipo])) {
            $diasHabMapa[$diaStr]['mapa'][$tipo]   = 0.0;
            $diasHabMapa[$diaStr]['labels'][$tipo] = ucfirst($tipo);
        }
        $diasHabMapa[$diaStr]['mapa'][$tipo] = round($diasHabMapa[$diaStr]['mapa'][$tipo] + $monto, 2);
    }

    if (strlen($diaStr) >= 10) {
        $mKey = substr($diaStr, 0, 7);
        $aKey = substr($diaStr, 0, 4);
        $acumMesHab[$mKey][$tipo]  = round(($acumMesHab[$mKey][$tipo] ?? 0.0) + $monto, 2);
        $acumAnioHab[$aKey][$tipo] = round(($acumAnioHab[$aKey][$tipo] ?? 0.0) + $monto, 2);
    }
}

$diasHabData = [];
foreach ($diasHabMapa as $k => $item) {
    $diasHabData[$k] = [
        'titulo' => $item['titulo'],
        'labels' => array_values($item['labels']),
        'values' => array_values($item['mapa']),
    ];
}

$semanasHabData = [];
foreach ($semanasLabelsDias as $claveSem => $sInfo) {
    $mapaS   = array_fill_keys(array_keys($tiposHabitacionBase), 0.0);
    $labelsS = $tiposHabitacionBase;
    foreach ($sInfo['fechas'] as $fLoop) {
        if (isset($diasHabMapa[$fLoop])) {
            foreach ($diasHabMapa[$fLoop]['mapa'] as $tKey => $val) {
                if (!isset($mapaS[$tKey])) {
                    $mapaS[$tKey]   = 0.0;
                    $labelsS[$tKey] = $diasHabMapa[$fLoop]['labels'][$tKey] ?? ucfirst($tKey);
                }
                $mapaS[$tKey] = round($mapaS[$tKey] + (float) $val, 2);
            }
        }
    }
    $semanasHabData[$claveSem] = [
        'titulo' => $sInfo['titulo'],
        'labels' => array_values($labelsS),
        'values' => array_values($mapaS),
    ];
}

$mesesHabData = [];
foreach ($mesesClaves as $mItem) {
    $clave   = $mItem['key'];
    $mapaM   = array_fill_keys(array_keys($tiposHabitacionBase), 0.0);
    $labelsM = $tiposHabitacionBase;
    if (!empty($acumMesHab[$clave])) {
        foreach ($acumMesHab[$clave] as $tKey => $val) {
            if (!isset($mapaM[$tKey])) {
                $mapaM[$tKey]   = 0.0;
                $labelsM[$tKey] = ucfirst($tKey);
            }
            $mapaM[$tKey] = round($mapaM[$tKey] + (float) $val, 2);
        }
    }
    $mesesHabData[$clave] = [
        'titulo' => $mItem['label'],
        'labels' => array_values($labelsM),
        'values' => array_values($mapaM),
    ];
}

$aniosHabData = [];
foreach ($aniosLista as $aItem) {
    $yKey    = $aItem['key'];
    $mapaA   = array_fill_keys(array_keys($tiposHabitacionBase), 0.0);
    $labelsA = $tiposHabitacionBase;
    if (!empty($acumAnioHab[$yKey])) {
        foreach ($acumAnioHab[$yKey] as $tKey => $val) {
            if (!isset($mapaA[$tKey])) {
                $mapaA[$tKey]   = 0.0;
                $labelsA[$tKey] = ucfirst($tKey);
            }
            $mapaA[$tKey] = round($mapaA[$tKey] + (float) $val, 2);
        }
    }
    $aniosHabData[$yKey] = [
        'titulo' => $yKey,
        'labels' => array_values($labelsA),
        'values' => array_values($mapaA),
    ];
}

$datosPorPeriodo = [
    'dia'     => $diasHabData[$claveDiaActual]     ?? ['labels' => array_values($tiposHabitacionBase), 'values' => array_fill(0, count($tiposHabitacionBase), 0.0)],
    'semanal' => $semanasHabData[$claveSemanaActual] ?? ['labels' => array_values($tiposHabitacionBase), 'values' => array_fill(0, count($tiposHabitacionBase), 0.0)],
    'mensual' => $mesesHabData[$claveMesActual]     ?? ['labels' => array_values($tiposHabitacionBase), 'values' => array_fill(0, count($tiposHabitacionBase), 0.0)],
    'anual'   => $aniosHabData[$claveAnioActual]   ?? ['labels' => array_values($tiposHabitacionBase), 'values' => array_fill(0, count($tiposHabitacionBase), 0.0)],
];

// =========================================================================
// 2. GRÁFICA 2: Ingreso total de servicios (Diario, Semanal, Mensual, Anual)
// =========================================================================
$sqlSrvRango = "SELECT DATE(ps.fecha_pago) AS dia,
                       LOWER(TRIM(s.tipo_servicio)) AS clave_tipo,
                       TRIM(s.tipo_servicio) AS etiqueta_tipo,
                       COALESCE(SUM(ps.monto), 0) AS total_tipo
                FROM pagos_servicios ps
                INNER JOIN servicios s ON ps.id_servicio = s.id_servicio
                WHERE DATE(ps.fecha_pago) BETWEEN :f_ini AND :f_fin
                  AND LOWER(TRIM(ps.estado_pago)) = 'pagado'
                GROUP BY DATE(ps.fecha_pago), LOWER(TRIM(s.tipo_servicio)), TRIM(s.tipo_servicio)";
$stmtSrvRango = $pdo->prepare($sqlSrvRango);
$stmtSrvRango->execute([':f_ini' => $diaMinStr, ':f_fin' => $mesMaxStr]);

$acumMesSrv   = [];
$acumAnioSrv  = [];
$etiqExtraSrv = [];

while ($rowS = $stmtSrvRango->fetch()) {
    $diaStr = (string) $rowS['dia'];
    $clave  = strtolower(trim((string) $rowS['clave_tipo']));
    $monto  = round((float) $rowS['total_tipo'], 2);
    if ($clave === '') {
        continue;
    }

    if (!isset($tiposServiciosBase[$clave]) && !isset($etiqExtraSrv[$clave])) {
        $etiqExtraSrv[$clave] = (string) $rowS['etiqueta_tipo'];
    }

    if (isset($diasServiciosMapa[$diaStr])) {
        if (!isset($diasServiciosMapa[$diaStr]['mapa'][$clave])) {
            $diasServiciosMapa[$diaStr]['mapa'][$clave]   = 0.0;
            $diasServiciosMapa[$diaStr]['labels'][$clave] = $etiqExtraSrv[$clave] ?? ucfirst($clave);
        }
        $diasServiciosMapa[$diaStr]['mapa'][$clave] = round($diasServiciosMapa[$diaStr]['mapa'][$clave] + $monto, 2);
    }

    if (strlen($diaStr) >= 10) {
        $mKey = substr($diaStr, 0, 7);
        $aKey = substr($diaStr, 0, 4);
        $acumMesSrv[$mKey][$clave]  = round(($acumMesSrv[$mKey][$clave] ?? 0.0) + $monto, 2);
        $acumAnioSrv[$aKey][$clave] = round(($acumAnioSrv[$aKey][$clave] ?? 0.0) + $monto, 2);
    }
}

$cerosSrvBase = array_fill_keys(array_keys($tiposServiciosBase), 0.0);

$diasServiciosData = [];
$diasServiciosTotales = [];
foreach ($diasServiciosMapa as $k => $item) {
    $diasServiciosData[$k] = [
        'titulo' => $item['titulo'],
        'labels' => array_values($item['labels']),
        'values' => array_values($item['mapa']),
    ];
    $totDia = $cerosSrvBase;
    foreach ($item['mapa'] as $tKey => $val) {
        $totDia[$tKey] = round(($totDia[$tKey] ?? 0.0) + (float) $val, 2);
    }
    $diasServiciosTotales[$k] = $totDia;
}

$semanasServiciosData = [];
$semanasServiciosTotales = [];
foreach ($semanasLabelsDias as $claveSem => $sInfo) {
    $mapaS  = $cerosSrvBase;
    $totSem = $cerosSrvBase;
    foreach ($sInfo['fechas'] as $fLoop) {
        if (isset($diasServiciosMapa[$fLoop]['mapa'])) {
            foreach ($diasServiciosMapa[$fLoop]['mapa'] as $tKey => $val) {
                $mapaS[$tKey]  = round(($mapaS[$tKey] ?? 0.0) + (float) $val, 2);
                $totSem[$tKey] = round(($totSem[$tKey] ?? 0.0) + (float) $val, 2);
            }
        }
    }
    $semanasServiciosData[$claveSem] = [
        'titulo' => $sInfo['titulo'],
        'labels' => array_values($tiposServiciosBase),
        'values' => array_values($mapaS),
    ];
    $semanasServiciosTotales[$claveSem] = $totSem;
}

$mesesServiciosData = [];
$mesesServiciosTotales = [];
foreach ($mesesClaves as $mItem) {
    $clave   = $mItem['key'];
    $mapaM   = $cerosSrvBase;
    $labelsM = $tiposServiciosBase;
    if (!empty($acumMesSrv[$clave])) {
        foreach ($acumMesSrv[$clave] as $cSrv => $val) {
            if (!isset($mapaM[$cSrv])) {
                $mapaM[$cSrv]   = 0.0;
                $labelsM[$cSrv] = $etiqExtraSrv[$cSrv] ?? ucfirst($cSrv);
            }
            $mapaM[$cSrv] = round($mapaM[$cSrv] + (float) $val, 2);
        }
    }
    $mesesServiciosData[$clave] = [
        'titulo' => $mItem['label'],
        'labels' => array_values($labelsM),
        'values' => array_values($mapaM),
    ];
    $totMes = $cerosSrvBase;
    foreach ($mapaM as $cSrv => $val) {
        $totMes[$cSrv] = round((float) $val, 2);
    }
    $mesesServiciosTotales[$clave] = $totMes;
}

$aniosServiciosData = [];
$aniosServiciosTotales = [];
foreach ($aniosLista as $aItem) {
    $yKey    = $aItem['key'];
    $mapaA   = $cerosSrvBase;
    $labelsA = $tiposServiciosBase;
    if (!empty($acumAnioSrv[$yKey])) {
        foreach ($acumAnioSrv[$yKey] as $cSrv => $val) {
            if (!isset($mapaA[$cSrv])) {
                $mapaA[$cSrv]   = 0.0;
                $labelsA[$cSrv] = $etiqExtraSrv[$cSrv] ?? ucfirst($cSrv);
            }
            $mapaA[$cSrv] = round($mapaA[$cSrv] + (float) $val, 2);
        }
    }
    $aniosServiciosData[$yKey] = [
        'titulo' => $yKey,
        'labels' => array_values($labelsA),
        'values' => array_values($mapaA),
    ];
    $totAnio = $cerosSrvBase;
    foreach ($mapaA as $cSrv => $val) {
        $totAnio[$cSrv] = round((float) $val, 2);
    }
    $aniosServiciosTotales[$yKey] = $totAnio;
}

$serviciosPorPeriodo = [
    'dia'     => $diasServiciosData[$claveDiaActual]     ?? ['labels' => array_values($tiposServiciosBase), 'values' => array_fill(0, count($tiposServiciosBase), 0.0)],
    'semanal' => $semanasServiciosData[$claveSemanaActual] ?? ['labels' => array_values($tiposServiciosBase), 'values' => array_fill(0, count($tiposServiciosBase), 0.0)],
    'mensual' => $mesesServiciosData[$claveMesActual]     ?? ['labels' => array_values($tiposServiciosBase), 'values' => array_fill(0, count($tiposServiciosBase), 0.0)],
    'anual'   => $aniosServiciosData[$claveAnioActual]   ?? ['labels' => array_values($tiposServiciosBase), 'values' => array_fill(0, count($tiposServiciosBase), 0.0)],
];

// =========================================================================
// 3. KPIs correspondientes a cada gráfica
// =========================================================================
$sqlActivos = "SELECT COUNT(*)
               FROM estancias
               WHERE LOWER(TRIM(estatus_estancia)) NOT IN ('finalizada', 'cancelada')";
$totalHuespedesActivos = (int) $pdo->query($sqlActivos)->fetchColumn();

// Salidas pendientes vencidas: estancias cuya fecha/hora de salida ya pasó y siguen activas
$ahoraMexico = date('Y-m-d H:i:s');
$sqlSalidasHoy = "SELECT COUNT(DISTINCT id_habitacion)
                  FROM estancias
                  WHERE fecha_salida <= :ahora
                    AND LOWER(TRIM(estatus_estancia)) NOT IN ('finalizada', 'cancelada')";
$stmtSalidas = $pdo->prepare($sqlSalidasHoy);
$stmtSalidas->execute([':ahora' => $ahoraMexico]);
$salidasHoy = (int) $stmtSalidas->fetchColumn();

// Check-In en las últimas 24 hrs
$sqlPickup = "SELECT COUNT(*)
              FROM estancias
              WHERE fecha_entrada >= :hace24h
                AND LOWER(TRIM(estatus_estancia)) <> 'cancelada'";
$stmtPickup = $pdo->prepare($sqlPickup);
$stmtPickup->execute([':hace24h' => $hace24Horas]);
$pickupReservas = (int) $stmtPickup->fetchColumn();

// Detectar turno abierto actualmente: solo si el último turno registrado está abierto
// y no tiene fecha_fin asignada
$sqlTurnoAbierto = "SELECT id_turno, numero_caja
                    FROM turnos
                    WHERE LOWER(TRIM(estatus)) = 'abierto'
                      AND (fecha_fin IS NULL OR fecha_fin = '0000-00-00 00:00:00')
                      AND id_turno = (SELECT MAX(id_turno) FROM turnos)
                    LIMIT 1";
$turnoAbierto = $pdo->query($sqlTurnoAbierto)->fetch();

$ingresosTotalTurno = 0.0;
$textoSubtituloTurno = 'Sin turno abierto actualmente';

if ($turnoAbierto) {
    $idTurnoAbierto = (int) $turnoAbierto['id_turno'];
    $cajaTexto = !empty($turnoAbierto['numero_caja']) ? ' (' . $turnoAbierto['numero_caja'] . ')' : '';
    $textoSubtituloTurno = "Turno #{$idTurnoAbierto}{$cajaTexto} abierto";

    $sqlIngEstTurno = "SELECT COALESCE(SUM(monto), 0)
                       FROM pagos_estancias
                       WHERE id_turno = :id_turno";
    $stmtIngEstT = $pdo->prepare($sqlIngEstTurno);
    $stmtIngEstT->execute([':id_turno' => $idTurnoAbierto]);
    $ingEstTurno = (float) $stmtIngEstT->fetchColumn();

    $sqlIngSrvTurno = "SELECT COALESCE(SUM(monto), 0)
                       FROM pagos_servicios
                       WHERE id_turno = :id_turno
                         AND LOWER(TRIM(estado_pago)) = 'pagado'";
    $stmtIngSrvT = $pdo->prepare($sqlIngSrvTurno);
    $stmtIngSrvT->execute([':id_turno' => $idTurnoAbierto]);
    $ingSrvTurno = (float) $stmtIngSrvT->fetchColumn();

    $ingresosTotalTurno = round($ingEstTurno + $ingSrvTurno, 2);
}

$tiposServicios = $diasServiciosTotales[$claveDiaActual] ?? $cerosSrvBase;

// =========================================================================
// 4. Actividad reciente (últimas 30 más nuevas) y solo pagos de servicios
// =========================================================================
$sqlActividad = "SELECT act.fecha,
                       act.id_turno,
                       act.id_pago,
                       act.id_estancia,
                       t.numero_caja,
                       act.titulo_movimiento,
                       act.concepto,
                       act.monto,
                       COALESCE(u.nombre_completo, u.usuario, 'Usuario') AS responsable
                FROM (
                    SELECT e.fecha_entrada AS fecha,
                           e.id_turno,
                           NULL AS id_pago,
                           e.id_estancia,
                           e.id_usuario_checkin AS id_usuario,
                           'Check-In Estancia' AS titulo_movimiento,
                           'Estancia' AS concepto,
                           COALESCE(pe_in.total_pagado, 0) AS monto
                    FROM estancias e
                    LEFT JOIN (
                        SELECT id_estancia,
                               SUM(monto) AS total_pagado
                        FROM pagos_estancias
                        GROUP BY id_estancia
                    ) pe_in ON e.id_estancia = pe_in.id_estancia
                    WHERE e.id_turno IS NOT NULL
                      AND e.fecha_entrada IS NOT NULL

                    UNION ALL

                    SELECT e.fecha_salida AS fecha,
                           e.id_turno,
                           NULL AS id_pago,
                           e.id_estancia,
                           e.id_usuario_checkout AS id_usuario,
                           'Check-Out Estancia' AS titulo_movimiento,
                           'Estancia' AS concepto,
                           CASE
                               WHEN COALESCE(pe_out.total_pagado, 0) > 0 THEN 0
                               ELSE 0
                           END AS monto
                    FROM estancias e
                    LEFT JOIN (
                        SELECT id_estancia,
                               SUM(monto) AS total_pagado
                        FROM pagos_estancias
                        GROUP BY id_estancia
                    ) pe_out ON e.id_estancia = pe_out.id_estancia
                    WHERE e.id_turno IS NOT NULL
                      AND e.fecha_salida IS NOT NULL
                      AND LOWER(TRIM(e.estatus_estancia)) = 'finalizada'

                    UNION ALL

                    SELECT ps.fecha_pago AS fecha,
                           ps.id_turno,
                           ps.id_pago,
                           ps.id_estancia,
                           ps.id_usuario,
                           'Pago de Servicio' AS titulo_movimiento,
                           COALESCE(NULLIF(TRIM(s.tipo_servicio), ''), 'Servicio') AS concepto,
                           COALESCE(ps.monto, 0) AS monto
                    FROM pagos_servicios ps
                    LEFT JOIN servicios s ON ps.id_servicio = s.id_servicio
                    WHERE ps.id_turno IS NOT NULL
                ) AS act
                LEFT JOIN turnos t ON act.id_turno = t.id_turno
                LEFT JOIN usuarios u ON act.id_usuario = u.id_usuario
                ORDER BY act.fecha DESC
                LIMIT 30";

$actividadesRecientes = $pdo->query($sqlActividad)->fetchAll();

// Únicamente pagos de servicios para el panel lateral de la 2da gráfica
$sqlPagosServiciosRecientes = "SELECT ps.fecha_pago AS fecha,
                                     ps.id_turno,
                                     ps.id_pago,
                                     ps.id_estancia,
                                     t.numero_caja,
                                     'Pago de Servicio' AS titulo_movimiento,
                                     COALESCE(NULLIF(TRIM(s.tipo_servicio), ''), 'Servicio') AS tipo_servicio,
                                     COALESCE(ps.monto, 0) AS monto,
                                     COALESCE(u.nombre_completo, u.usuario, 'Usuario') AS responsable
                              FROM pagos_servicios ps
                              LEFT JOIN servicios s ON ps.id_servicio = s.id_servicio
                              LEFT JOIN turnos t ON ps.id_turno = t.id_turno
                              LEFT JOIN usuarios u ON ps.id_usuario = u.id_usuario
                              WHERE ps.id_turno IS NOT NULL
                              ORDER BY ps.fecha_pago DESC
                              LIMIT 30";

$actividadesServiciosRecientes = $pdo->query($sqlPagosServiciosRecientes)->fetchAll();

$slideInicialIdx = $slidesPermitidos[0] ?? 0;

$tituloLateralInicial = 'Actividades realizadas recientemente';
$descLateralInicial   = 'Aquí veras las ultimas 30 actividades realizadas en el sistema.';
$iconoLateralInicial  = 'icons/horario.png';
if ($slideInicialIdx === 1) {
    $tituloLateralInicial = 'Pagos de servicios recientes';
    $descLateralInicial   = 'Aquí puedes ver el pago de los últimos servicios registrados por ti ';
    $iconoLateralInicial  = 'icons/pago_pendiente.png';
} elseif ($slideInicialIdx === 2) {
    $tituloLateralInicial = 'Habitaciones Sucias/Mantenimiento';
    $descLateralInicial   = 'Aquí puedes ver todas las habitaciones que requieren limpieza o mantenimiento ';
    $iconoLateralInicial  = 'icons/escoba.png';
}

// Llamamos al header (se encarga automáticamente de la seguridad, sesión y estructura visual)
include 'includes/header.php';
?>

<style>
    .btn-esmeralda-panel {
        background-color: #014d4e;
        color: #ffffff;
    }
    .btn-esmeralda-panel:hover {
        background-color: #013a3b;
    }
    .slide-grafica {
        display: none;
    }
    .slide-grafica.activo {
        display: block;
    }
    .fecha-referencia-oculta {
        display: none;
    }
    .subtitulo-turno-oculto {
        display: none !important;
    }
    .contenido-lateral {
        display: none;
        flex: 1 1 0%;
        min-height: 0;
        max-height: 22rem;
        overflow-y: auto;
        overflow-x: hidden;
        padding: 0.25rem 0.35rem 0.5rem 0.1rem;
        -webkit-overflow-scrolling: touch;
        scrollbar-gutter: stable;
    }
    @media (min-width: 1024px) {
        .contenido-lateral {
            max-height: none;
        }
    }
    .contenido-lateral.activo {
        display: block;
    }
    .canvas-grafica-responsiva {
        width: 100% !important;
        max-height: 260px;
    }
    @media (min-width: 640px) {
        .canvas-grafica-responsiva {
            max-height: 310px;
        }
    }
    @media (min-width: 1024px) {
        .canvas-grafica-responsiva {
            max-height: none;
        }
    }
    .filtros-dia,
    .filtros-semanas,
    .filtros-mes,
    .filtros-anio {
        display: none;
        align-items: center;
    }
    .filtros-dia.activo-por-defecto,
    .filtros-dia.activo-selector,
    .filtros-semanas.activo-selector,
    .filtros-mes.activo-selector,
    .filtros-anio.activo-selector {
        display: inline-flex;
        align-items: center;
    }

    /* Tarjeta limpia + elevación y tinte verde al pasar el cursor */
    .tarjeta-accion-kpi,
    .tarjeta-lateral-animada,
    .tarjeta-lateral-verde {
        position: relative;
        border-radius: 0.75rem;
        box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
    }
    .tarjeta-accion-kpi {
        background-color: #ffffff;
        border: 1px solid #e5e7eb;
        padding: 1rem;
    }
    .tarjeta-lateral-verde {
        display: block;
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        padding: 0.625rem;
        color: #374151;
    }
    .tarjeta-lateral-verde:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08), 0 4px 6px -2px rgba(0, 0, 0, 0.04);
        border-color: rgba(1, 77, 78, 0.5);
        background-color: rgba(236, 253, 245, 0.35);
    }
    .tarjeta-lateral-animada {
        display: block;
        background-color: #ffffff;
        border: 1px solid #e5e7eb;
        padding: 0.625rem;
        color: #374151;
    }
    .tarjeta-lateral-animada:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08), 0 4px 6px -2px rgba(0, 0, 0, 0.04);
    }
    .tarjeta-lateral-animada.tarjeta-hab-limpieza:hover {
        background-color: rgba(219, 234, 254, 0.9);
        border-color: #3b82f6;
        box-shadow: 0 10px 15px -3px rgba(59, 130, 246, 0.16), 0 4px 6px -2px rgba(59, 130, 246, 0.08);
    }
    .tarjeta-lateral-animada.tarjeta-hab-limpieza:hover .titulo-lateral-item {
        color: #1d4ed8;
    }
    .tarjeta-lateral-animada.tarjeta-hab-mantenimiento:hover {
        background-color: rgba(255, 237, 213, 0.92);
        border-color: #f97316;
        box-shadow: 0 10px 15px -3px rgba(249, 115, 22, 0.16), 0 4px 6px -2px rgba(249, 115, 22, 0.08);
    }
    .tarjeta-lateral-animada.tarjeta-hab-mantenimiento:hover .titulo-lateral-item {
        color: #c2410c;
    }
    .tarjeta-accion-kpi:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08), 0 4px 6px -2px rgba(0, 0, 0, 0.04);
        border-color: rgba(1, 77, 78, 0.5);
        background-color: rgba(236, 253, 245, 0.35);
    }
    .tarjeta-accion-kpi .titulo-kpi,
    .tarjeta-lateral-animada .titulo-lateral-item,
    .tarjeta-lateral-verde .titulo-lateral-item {
        transition: color 0.2s ease;
    }
    .tarjeta-accion-kpi:hover .titulo-kpi,
    .tarjeta-lateral-verde:hover .titulo-lateral-item {
        color: #014d4e;
    }
    .tarjeta-accion-kpi .flecha-kpi {
        transition: transform 0.2s ease, color 0.2s ease;
    }
    .tarjeta-accion-kpi:hover .flecha-kpi {
        transform: translateX(4px);
        color: #014d4e;
    }

    /* Tooltip flotante oscuro estilo gráfica al pasar el cursor encima */
    .tooltip-hover-kpi {
        position: absolute;
        bottom: calc(100% + 10px);
        left: 50%;
        transform: translateX(-50%) translateY(4px);
        width: max-content;
        max-width: 240px;
        background-color: #2b2b2b;
        color: #ffffff;
        border-radius: 0.5rem;
        padding: 0.5rem 0.65rem;
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.22);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        z-index: 40;
        transition: opacity 0.16s ease, transform 0.16s ease, visibility 0.16s ease;
    }
    .tooltip-hover-kpi::after {
        content: '';
        position: absolute;
        top: 100%;
        left: 50%;
        transform: translateX(-50%);
        border-width: 6px 6px 0 6px;
        border-style: solid;
        border-color: #2b2b2b transparent transparent transparent;
    }
    .tarjeta-accion-kpi:hover .tooltip-hover-kpi {
        opacity: 1;
        visibility: visible;
        transform: translateX(-50%) translateY(0);
    }
    .tooltip-hover-titulo {
        display: block;
        font-size: 11px;
        font-weight: 700;
        color: #ffffff;
        margin-bottom: 0.2rem;
    }
    .tooltip-hover-cuerpo {
        display: flex;
        align-items: flex-start;
        gap: 0.35rem;
        font-size: 10.5px;
        line-height: 1.3;
        color: #f3f4f6;
    }
    .tooltip-hover-swatch {
        width: 10px;
        height: 10px;
        border-radius: 2px;
        border: 1.5px solid #ffffff;
        flex-shrink: 0;
        margin-top: 2px;
    }

    /* Bloquear selección de texto en toda la vista del dashboard */
    body, main, #columnaIzquierda, #contenedorLateral,
    h1, h2, h3, h4, p, span, div, a, button, strong, small {
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
    }
</style>

<!-- CUERPO PRINCIPAL DE INICIO / HOME -->
<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700 select-none">
    <!-- Encabezado con bienvenida y texto de estado del turno y caja -->
    <?php
    $esContadorTurno = ($rolNormalizado === 'contador');
    $turnoEstaAbierto = (bool) $turnoAbierto;
    if ($esContadorTurno) {
        $textoEstadoTurno = 'No Disponible';
        $claseColorEstadoTurno = 'text-gray-500';
    } else {
        $textoEstadoTurno = $turnoEstaAbierto ? 'Abierto' : 'Cerrado';
        $claseColorEstadoTurno = $turnoEstaAbierto ? 'text-emerald-700' : 'text-red-700';
    }
    $cajaTextoEncabezado = ($turnoEstaAbierto && !empty($turnoAbierto['numero_caja']))
        ? $formatearCaja((string) $turnoAbierto['numero_caja'])
        : 'No disponible';
    $claseColorCajaEncabezado = ($turnoEstaAbierto && !empty($turnoAbierto['numero_caja']))
        ? 'text-gray-900'
        : 'text-gray-500';
    ?>
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal"><?= htmlspecialchars($mensajeBienvenida) ?></h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Este es el panel principal, puedes consultar gráficas, indicadores clave, actividades recientes y accesos directos.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs text-gray-900 bg-white border border-gray-300 rounded-none px-3 py-1.5 select-none">
            <span>
                <span class="font-semibold">Turno:</span>
                <span class="font-semibold <?= $claseColorEstadoTurno ?>"><?= htmlspecialchars($textoEstadoTurno) ?></span>
            </span>
            <span class="font-semibold text-gray-700">-</span>
            <span>
                <span class="font-semibold">Numero de caja:</span>
                <span class="font-semibold <?= ($turnoEstaAbierto && !empty($turnoAbierto['numero_caja'])) ? 'text-amber-800' : 'text-gray-500' ?>"><?= htmlspecialchars($cajaTextoEncabezado) ?></span>
            </span>
        </div>
    </div>

    <!-- CONTENEDOR LARGO DIVIDIDO (25% IZQUIERDA / 75% DERECHA) -->
    <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm flex flex-col lg:flex-row items-stretch gap-4">
        <div class="w-full lg:w-[25%] flex items-center justify-between gap-2 lg:border-r lg:border-gray-200 lg:pr-4">
            <div class="flex flex-col justify-center min-w-0">
                <div class="flex items-center gap-1.5"><img src="icons/alerta.png" alt="Recordatorio" class="w-3.5 h-3.5 object-contain shrink-0"><h3 class="text-xs md:text-sm font-semibold text-gray-800">Recordatorio</h3></div>
                <p class="text-[11px] text-gray-500 mt-0.5">Inicia y cierra tu turno antes de operar.</p>
            </div>
            <?php if ($rolNormalizado !== 'contador'): ?>
            <a href="turnos.php"
               class="px-3 py-1.5 bg-[#014d4e] text-white text-xs font-semibold rounded-xl hover:bg-[#013b3c] transition-colors shadow-sm shrink-0">Ir</a>
            <?php endif; ?>
        </div>

        <div class="w-full lg:w-[75%] flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-col">
                <h3 class="text-xs md:text-sm font-semibold text-gray-800">Acciones rápidas</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">Atajos directos para las tareas frecuentes.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <?php if ($rolNormalizado === 'administrador'): ?>
                    <a href="empleados.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/usuarios.png" alt="Empleados" class="w-3.5 h-3.5 object-contain">
                        <span>Empleados</span>
                    </a>
                    <a href="incidencias.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/acerca.png" alt="Incidencias" class="w-3.5 h-3.5 object-contain">
                        <span>Incidencias</span>
                    </a>
                    <a href="habitaciones.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/cama.png" alt="Habitaciones" class="w-3.5 h-3.5 object-contain">
                        <span>Habitaciones</span>
                    </a>
                    <a href="check_in.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/check-in.png" alt="Check-In" class="w-3.5 h-3.5 object-contain">
                        <span>Check-In</span>
                    </a>
                    <a href="check_out.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/check-out.png" alt="Check-Out" class="w-3.5 h-3.5 object-contain">
                        <span>Check-Out</span>
                    </a>
                <?php elseif ($rolNormalizado === 'recepcionista'): ?>
                    <a href="check_in.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/check-in.png" alt="Check-In" class="w-3.5 h-3.5 object-contain">
                        <span>Check-In</span>
                    </a>
                    <a href="check_out.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/check-out.png" alt="Check-Out" class="w-3.5 h-3.5 object-contain">
                        <span>Check-Out</span>
                    </a>
                    <a href="habitaciones.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/cama.png" alt="Habitaciones" class="w-3.5 h-3.5 object-contain">
                        <span>Habitaciones</span>
                    </a>
                    <a href="huespedes.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/usuarios.png" alt="Huespedes" class="w-3.5 h-3.5 object-contain">
                        <span>Huespedes</span>
                    </a>
                <?php elseif ($rolNormalizado === 'gobernante'): ?>
                    <a href="incidencias.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/acerca.png" alt="Incidencias" class="w-3.5 h-3.5 object-contain">
                        <span>Incidencias</span>
                    </a>
                    <a href="habitaciones.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/cama.png" alt="Habitaciones" class="w-3.5 h-3.5 object-contain">
                        <span>Habitaciones</span>
                    </a>
                    <a href="configuracion.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/ajustes.png" alt="Configuración" class="w-3.5 h-3.5 object-contain">
                        <span>Configuración</span>
                    </a>
                <?php elseif ($rolNormalizado === 'vendedor'): ?>
                    <a href="servicios.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/servicio.png" alt="Servicios" class="w-3.5 h-3.5 object-contain">
                        <span>Servicios</span>
                    </a>
                    <a href="huespedes.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/usuarios.png" alt="Huespedes" class="w-3.5 h-3.5 object-contain">
                        <span>Huespedes</span>
                    </a>
                    <a href="habitaciones.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/cama.png" alt="Habitaciones" class="w-3.5 h-3.5 object-contain">
                        <span>Habitaciones</span>
                    </a>
                    <a href="configuracion.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/ajustes.png" alt="Configuración" class="w-3.5 h-3.5 object-contain">
                        <span>Configuración</span>
                    </a>
                <?php elseif ($rolNormalizado === 'contador'): ?>
                    <a href="empleados.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/usuarios.png" alt="Empleados" class="w-3.5 h-3.5 object-contain">
                        <span>Empleados</span>
                    </a>
                    <a href="habitaciones.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/cama.png" alt="Habitaciones" class="w-3.5 h-3.5 object-contain">
                        <span>Habitaciones</span>
                    </a>
                    <a href="calendario_estancias.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/calendario.png" alt="Calentario de estancias" class="w-3.5 h-3.5 object-contain">
                        <span>Calentario de estancias</span>
                    </a>
                    <a href="soporte.php"
                       class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                        <img src="icons/lista.png" alt="Reportes" class="w-3.5 h-3.5 object-contain">
                        <span>Reportes</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- SECCIÓN DE GRÁFICAS, KPIs Y ACTIVIDAD LATERAL -->
    <div class="flex flex-col lg:flex-row items-stretch lg:items-start gap-4">
        <div class="flex-1 min-w-0" id="columnaIzquierda">
            <?php if (in_array(0, $slidesPermitidos, true)): ?>
            <!-- Slide 1: Ingreso total de habitaciones por tipo + 4 KPIs generales -->
            <div data-slide-index="0" class="slide-grafica <?= $slideInicialIdx === 0 ? 'activo' : '' ?> space-y-3.5">
                <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm text-xs text-gray-600">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs md:text-sm font-semibold text-gray-800">Ingreso total de habitaciones por tipo</h3>

                        <div class="flex items-center gap-2 ml-auto">
                            <?php if ($esCarruselMultiple): ?>
                            <button type="button" onclick="moverCarruselGraficas(-1)"
                                    class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                            <?php endif; ?>
                            <span class="indicador-carrusel text-xs font-semibold text-gray-800">Gráfica 1 de <?= $totalGraficasVisibles ?></span>
                            <?php if ($esCarruselMultiple): ?>
                            <button type="button" onclick="moverCarruselGraficas(1)"
                                    class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <p class="text-[11px] text-gray-500 mt-0.5 mb-3.5">Utiliza las fechas para cambiar el periodo y fecha.</p>
                    <p class="fecha-referencia-oculta">Fecha de referencia (México): <strong><?= htmlspecialchars($fechaMexico) ?></strong></p>

                    <div class="flex flex-col items-start gap-2.5 mb-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 w-full">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <img src="icons/filtrar.png" alt="Filtrar" class="w-4 h-4 object-contain mr-1">
                                <button type="button" id="filtro-periodo-hab-dia" onclick="cambiarPeriodo('dia')"
                                        class="px-3 py-1 rounded-lg text-xs font-semibold bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm transition-all cursor-pointer">Diario</button>
                                <button type="button" id="filtro-periodo-hab-semanal" onclick="cambiarPeriodo('semanal')"
                                        class="px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer">Semanal</button>
                                <button type="button" id="filtro-periodo-hab-mensual" onclick="cambiarPeriodo('mensual')"
                                        class="px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer">Mensual</button>
                                <button type="button" id="filtro-periodo-hab-anual" onclick="cambiarPeriodo('anual')"
                                        class="px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer">Anual</button>
                            </div>

                            <span id="subtituloGraficaTipos" class="text-xs font-semibold text-gray-800 ml-auto"></span>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 w-full">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <div id="diaTipos" class="filtros-dia activo-por-defecto gap-1">
                                    <button type="button" onclick="moverDiaTipos(-1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                                    <span id="labelDiaTipos" class="mx-2 text-xs font-semibold text-gray-800"></span>
                                    <button type="button" onclick="moverDiaTipos(1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                                </div>

                                <div id="semanasTipos" class="filtros-semanas gap-1">
                                    <button type="button" onclick="moverSemanaTipos(-1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                                    <span id="labelSemanaTipos" class="mx-2 text-xs font-semibold text-gray-800"></span>
                                    <button type="button" onclick="moverSemanaTipos(1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                                </div>

                                <div id="mesTipos" class="filtros-mes gap-1">
                                    <button type="button" onclick="moverMesTipos(-1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                                    <span id="labelMesTipos" class="mx-2 text-xs font-semibold text-gray-800"></span>
                                    <button type="button" onclick="moverMesTipos(1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                                </div>

                                <div id="anioTipos" class="filtros-anio gap-1">
                                    <button type="button" onclick="moverAnioTipos(-1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                                    <span id="labelAnioTipos" class="mx-2 text-xs font-semibold text-gray-800"></span>
                                    <button type="button" onclick="moverAnioTipos(1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                                </div>

                                <button type="button" onclick="irAHoyTipos()" title="Limpiar" aria-label="Limpiar"
                                        class="p-1.5 rounded-lg bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer inline-flex items-center justify-center">
                                    <img src="icons/actualizar.png" alt="Limpiar" class="w-3.5 h-3.5 object-contain">
                                </button>
                            </div>

                            <div id="leyendaColoresTipos" class="flex flex-wrap items-center gap-2.5 text-[11px] text-gray-700 ml-auto">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #f43f5e;"></span>
                                    <span>Individual</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #f59e0b;"></span>
                                    <span>Doble</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #3b82f6;"></span>
                                    <span>Triple</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #a855f7;"></span>
                                    <span>Familiar</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #f97316;"></span>
                                    <span>Estandar</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #10b981;"></span>
                                    <span>Suite</span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <canvas id="graficaTipos" class="canvas-grafica-responsiva"></canvas>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                    <a href="huespedes.php" class="tarjeta-accion-kpi flex items-center justify-between gap-2 text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Huéspedes activos</span>
                            <span class="tooltip-hover-cuerpo">
                                <span class="tooltip-hover-swatch" style="background-color: #10b981;"></span>
                                <span>Haz clic aquí para ver la lista de huéspedes activos.</span>
                            </span>
                        </div>
                        <div class="min-w-0">
                            <div class="titulo-kpi text-xs font-semibold text-gray-800">Huéspedes activos:</div>
                            <strong class="block mt-1 text-sm font-bold text-gray-900"><?= $totalHuespedesActivos ?></strong>
                        </div>
                        <span class="flecha-kpi text-gray-400 text-base font-bold shrink-0">&rsaquo;</span>
                    </a>

                    <a href="check_out.php" class="tarjeta-accion-kpi flex items-center justify-between gap-2 text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Salidas Pendientes</span>
                            <span class="tooltip-hover-cuerpo">
                                <span class="tooltip-hover-swatch" style="background-color: #f59e0b;"></span>
                                <span>Haz clic aquí para ver todos los Check-Out pendientes.</span>
                            </span>
                        </div>
                        <div class="min-w-0">
                            <div class="titulo-kpi text-xs font-semibold text-gray-800">Salidas Pendientes:</div>
                            <strong class="block mt-1 text-sm font-bold text-gray-900"><?= $salidasHoy ?></strong>
                        </div>
                        <span class="flecha-kpi text-gray-400 text-base font-bold shrink-0">&rsaquo;</span>
                    </a>

                    <a href="historial_estancias.php" class="tarjeta-accion-kpi flex items-center justify-between gap-2 text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Últimas entradas</span>
                            <span class="tooltip-hover-cuerpo">
                                <span class="tooltip-hover-swatch" style="background-color: #3b82f6;"></span>
                                <span>Registro total de entradas durante las proximas 24 hrs.</span>
                            </span>
                        </div>
                        <div class="min-w-0">
                            <div class="titulo-kpi text-xs font-semibold text-gray-800">Últimas entradas:</div>
                            <strong class="block mt-1 text-sm font-bold text-gray-900"><?= $pickupReservas ?></strong>
                        </div>
                        <span class="flecha-kpi text-gray-400 text-base font-bold shrink-0">&rsaquo;</span>
                    </a>

                    <a href="turnos.php" class="tarjeta-accion-kpi flex items-center justify-between gap-2 text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Ingreso total diario</span>
                            <span class="tooltip-hover-cuerpo">
                                <span class="tooltip-hover-swatch" style="background-color: #a855f7;"></span>
                                <span>Suma total de ingresos durante tu turno.</span>
                            </span>
                        </div>
                        <div class="min-w-0">
                            <div class="titulo-kpi text-xs font-semibold text-gray-800">Ingreso total:</div>
                            <strong class="block mt-1 text-sm font-bold text-gray-900">$<?= number_format($ingresosTotalTurno, 2) ?> MXN</strong>
                            <small class="subtitulo-turno-oculto"><?= htmlspecialchars($textoSubtituloTurno) ?></small>
                        </div>
                        <span class="flecha-kpi text-gray-400 text-base font-bold shrink-0">&rsaquo;</span>
                    </a>
                </div>
            </div>
            <?php endif; ?>

            <?php if (in_array(1, $slidesPermitidos, true)): ?>
            <!-- Slide 2: Ingreso total de servicios + 4 tarjetas de servicios -->
            <div data-slide-index="1" class="slide-grafica <?= $slideInicialIdx === 1 ? 'activo' : '' ?> space-y-3.5">
                <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm text-xs text-gray-600">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs md:text-sm font-semibold text-gray-800">Ingreso total de servicios</h3>

                        <div class="flex items-center gap-2 ml-auto">
                            <?php if ($esCarruselMultiple): ?>
                            <button type="button" onclick="moverCarruselGraficas(-1)"
                                    class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                            <?php endif; ?>
                            <span class="indicador-carrusel text-xs font-semibold text-gray-800">Gráfica <?= $esCarruselMultiple ? '2' : '1' ?> de <?= $totalGraficasVisibles ?></span>
                            <?php if ($esCarruselMultiple): ?>
                            <button type="button" onclick="moverCarruselGraficas(1)"
                                    class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <p class="text-[11px] text-gray-500 mt-0.5 mb-3.5">Selecciona un periodo y usa las flechas para cambiar la fecha.</p>
                    <p class="fecha-referencia-oculta">Fecha de referencia (México): <strong><?= htmlspecialchars($fechaMexico) ?></strong></p>

                    <div class="flex flex-col items-start gap-2.5 mb-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 w-full">
                            <div class="flex flex-wrap items-center gap-1">
                                <img src="icons/filtrar.png" alt="Filtrar" class="w-4 h-4 object-contain mr-1">
                                <button type="button" id="filtro-periodo-srv-dia" onclick="cambiarPeriodoServicios('dia')"
                                        class="px-3 py-1 rounded-lg text-xs font-semibold bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm transition-all cursor-pointer">Diario</button>
                                <button type="button" id="filtro-periodo-srv-semanal" onclick="cambiarPeriodoServicios('semanal')"
                                        class="px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer">Semanal</button>
                                <button type="button" id="filtro-periodo-srv-mensual" onclick="cambiarPeriodoServicios('mensual')"
                                        class="px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer">Mensual</button>
                                <button type="button" id="filtro-periodo-srv-anual" onclick="cambiarPeriodoServicios('anual')"
                                        class="px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer">Anual</button>
                            </div>

                            <span id="subtituloGraficaServicios" class="text-xs font-semibold text-gray-800 ml-auto"></span>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 w-full">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <div id="diaServicios" class="filtros-dia activo-por-defecto gap-1">
                                    <button type="button" onclick="moverDiaServicios(-1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                                    <span id="labelDiaServicios" class="mx-2 text-xs font-semibold text-gray-800"></span>
                                    <button type="button" onclick="moverDiaServicios(1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                                </div>

                                <div id="semanasServicios" class="filtros-semanas gap-1">
                                    <button type="button" onclick="moverSemanaServicios(-1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                                    <span id="labelSemanaServicios" class="mx-2 text-xs font-semibold text-gray-800"></span>
                                    <button type="button" onclick="moverSemanaServicios(1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                                </div>

                                <div id="mesServicios" class="filtros-mes gap-1">
                                    <button type="button" onclick="moverMesServicios(-1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                                    <span id="labelMesServicios" class="mx-2 text-xs font-semibold text-gray-800"></span>
                                    <button type="button" onclick="moverMesServicios(1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                                </div>

                                <div id="anioServicios" class="filtros-anio gap-1">
                                    <button type="button" onclick="moverAnioServicios(-1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                                    <span id="labelAnioServicios" class="mx-2 text-xs font-semibold text-gray-800"></span>
                                    <button type="button" onclick="moverAnioServicios(1)"
                                            class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                                </div>

                                <button type="button" onclick="irAHoyServicios()" title="Limpiar" aria-label="Limpiar"
                                        class="p-1.5 rounded-lg bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer inline-flex items-center justify-center">
                                    <img src="icons/actualizar.png" alt="Limpiar" class="w-3.5 h-3.5 object-contain">
                                </button>
                            </div>

                            <div id="leyendaColoresServicios" class="flex flex-wrap items-center gap-2.5 text-[11px] text-gray-700 ml-auto">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #a855f7;"></span>
                                    <span>Restaurant</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #eab308;"></span>
                                    <span>Bar</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #3b82f6;"></span>
                                    <span>Lavanderia</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #84cc16;"></span>
                                    <span>Spa</span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <canvas id="graficaServicios" class="canvas-grafica-responsiva"></canvas>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3" id="kpisServicios">
                    <div class="tarjeta-accion-kpi text-center text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Restaurant</span>
                            <span class="tooltip-hover-cuerpo">
                                <span class="tooltip-hover-swatch" style="background-color: #a855f7;"></span>
                                <span>Suma total del servcio.</span>
                            </span>
                        </div>
                        <div class="titulo-kpi text-xs font-semibold text-gray-800">Restaurant:</div>
                        <strong id="valorSrvRestaurant" class="block mt-1.5 text-sm font-bold text-gray-900">$<?= number_format($tiposServicios['restaurant'], 2) ?> MXN</strong>
                    </div>
                    <div class="tarjeta-accion-kpi text-center text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Bar</span>
                            <span class="tooltip-hover-cuerpo">
                                <span class="tooltip-hover-swatch" style="background-color: #eab308;"></span>
                                <span>Suma total del servcio.</span>
                            </span>
                        </div>
                        <div class="titulo-kpi text-xs font-semibold text-gray-800">Bar:</div>
                        <strong id="valorSrvBar" class="block mt-1.5 text-sm font-bold text-gray-900">$<?= number_format($tiposServicios['bar'], 2) ?> MXN</strong>
                    </div>
                    <div class="tarjeta-accion-kpi text-center text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Lavanderia</span>
                            <span class="tooltip-hover-cuerpo">
                                <span class="tooltip-hover-swatch" style="background-color: #3b82f6;"></span>
                                <span>Suma total del servcio.</span>
                            </span>
                        </div>
                        <div class="titulo-kpi text-xs font-semibold text-gray-800">Lavanderia:</div>
                        <strong id="valorSrvLavanderia" class="block mt-1.5 text-sm font-bold text-gray-900">$<?= number_format($tiposServicios['lavanderia'], 2) ?> MXN</strong>
                    </div>
                    <div class="tarjeta-accion-kpi text-center text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Spa</span>
                            <span class="tooltip-hover-cuerpo">
                                <span class="tooltip-hover-swatch" style="background-color: #84cc16;"></span>
                                <span>Suma total del servicio</span>
                            </span>
                        </div>
                        <div class="titulo-kpi text-xs font-semibold text-gray-800">Spa:</div>
                        <strong id="valorSrvSpa" class="block mt-1.5 text-sm font-bold text-gray-900">$<?= number_format($tiposServicios['spa'], 2) ?> MXN</strong>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (in_array(2, $slidesPermitidos, true)): ?>
            <!-- Slide 3: Estatus de las habitaciones + 4 tarjetas de estatus -->
            <div data-slide-index="2" class="slide-grafica <?= $slideInicialIdx === 2 ? 'activo' : '' ?> space-y-3.5">
                <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm text-xs text-gray-600">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs md:text-sm font-semibold text-gray-800">Estatus de las habitaciones</h3>

                        <div class="flex items-center gap-2 ml-auto">
                            <?php if ($esCarruselMultiple): ?>
                            <button type="button" onclick="moverCarruselGraficas(-1)"
                                    class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&lt;</button>
                            <?php endif; ?>
                            <span class="indicador-carrusel text-xs font-semibold text-gray-800">Gráfica <?= $esCarruselMultiple ? '3' : '1' ?> de <?= $totalGraficasVisibles ?></span>
                            <?php if ($esCarruselMultiple): ?>
                            <button type="button" onclick="moverCarruselGraficas(1)"
                                    class="px-2.5 py-1 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">&gt;</button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <p class="text-[11px] text-gray-500 mt-0.5 mb-3.5">Haz clic en una habitación de la derecha para revisar su incidencia.</p>

                    <div class="flex flex-wrap items-center justify-between gap-2 w-full mb-4">
                        <span id="subtituloGraficaHabitaciones" class="text-xs font-semibold text-gray-800"><?= htmlspecialchars($tituloEstatusHabitaciones) ?></span>

                        <div id="leyendaColoresEstatus" class="flex flex-wrap items-center gap-2.5 text-[11px] text-gray-700 ml-auto">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #10b981;"></span>
                                <span>Disponible</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #f43f5e;"></span>
                                <span>Ocupado</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #3b82f6;"></span>
                                <span>Limpieza</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-sm border border-gray-300" style="background-color: #f59e0b;"></span>
                                <span>Mantenimiento</span>
                            </span>
                        </div>
                    </div>
                    <canvas id="graficaEstatusHabitaciones" class="canvas-grafica-responsiva"></canvas>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                    <div class="tarjeta-accion-kpi text-center text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Disponibles</span>
                            <span class="tooltip-hover-cuerpo">
                                <span>Total de habitaciones disponibles y listas para recibir huéspedes.</span>
                            </span>
                        </div>
                        <div class="titulo-kpi text-xs font-semibold text-gray-800">Habitaciones disponibles:</div>
                        <strong class="block mt-1.5 text-sm font-bold text-gray-900"><?= $conteos['disponible'] ?></strong>
                    </div>
                    <div class="tarjeta-accion-kpi text-center text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Ocupadas</span>
                            <span class="tooltip-hover-cuerpo">
                                <span>Total de habitaciones ocupadas.</span>
                            </span>
                        </div>
                        <div class="titulo-kpi text-xs font-semibold text-gray-800">Habitaciones ocupadas:</div>
                        <strong class="block mt-1.5 text-sm font-bold text-gray-900"><?= $conteos['ocupada'] ?></strong>
                    </div>
                    <div class="tarjeta-accion-kpi text-center text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Limpieza</span>
                            <span class="tooltip-hover-cuerpo">
                                <span>Total de habitaciones en proceso de limpieza.</span>
                            </span>
                        </div>
                        <div class="titulo-kpi text-xs font-semibold text-gray-800">Habitaciones en limpieza:</div>
                        <strong class="block mt-1.5 text-sm font-bold text-gray-900"><?= $conteos['limpieza'] ?></strong>
                    </div>
                    <div class="tarjeta-accion-kpi text-center text-xs text-gray-600 select-none">
                        <div class="tooltip-hover-kpi">
                            <span class="tooltip-hover-titulo">Mantenimiento</span>
                            <span class="tooltip-hover-cuerpo">
                                <span>Total de habitaciones que estan en mantenimiento.</span>
                            </span>
                        </div>
                        <div class="titulo-kpi text-xs font-semibold text-gray-800">En mantenimiento:</div>
                        <strong class="block mt-1.5 text-sm font-bold text-gray-900"><?= $conteos['mantenimiento'] ?></strong>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="bg-white border border-gray-200 rounded-xl p-4 sm:p-5 shadow-sm w-full lg:w-[24rem] lg:shrink-0 max-h-[30rem] lg:max-h-none flex flex-col overflow-hidden text-xs text-gray-600" id="contenedorLateral">
            <div class="flex items-center gap-2 shrink-0">
                <img id="iconoContenedorLateral" src="<?= htmlspecialchars($iconoLateralInicial) ?>" alt="Icono sección" class="w-4 h-4 object-contain shrink-0">
                <h3 id="tituloContenedorLateral" class="text-xs md:text-sm font-semibold text-gray-800"><?= htmlspecialchars($tituloLateralInicial) ?></h3>
            </div>
            <p id="descripcionContenedorLateral" class="text-[11px] text-gray-500 mt-0.5 mb-3.5 shrink-0"><?= htmlspecialchars($descLateralInicial) ?></p>

            <?php if (in_array(0, $slidesPermitidos, true)): ?>
            <div id="lateralActividadReciente" class="contenido-lateral <?= $slideInicialIdx === 0 ? 'activo' : '' ?>">
                <?php if (empty($actividadesRecientes)): ?>
                    <p class="text-[11px] text-gray-400">No hay actividades registradas en turnos.</p>
                <?php else: ?>
                    <div class="flex flex-col gap-2">
                        <?php foreach ($actividadesRecientes as $act): ?>
                            <?php
                            $paramsTurno = ['id_turno' => (int) ($act['id_turno'] ?? 0)];
                            if (!empty($act['id_pago'])) {
                                $paramsTurno['id_pago'] = (int) $act['id_pago'];
                            }
                            if (!empty($act['id_estancia'])) {
                                $paramsTurno['id_estancia'] = (int) $act['id_estancia'];
                            }
                            $urlTurno = ($rolNormalizado === 'contador')
                                ? 'javascript:void(0)'
                                : ('turnos.php?' . http_build_query($paramsTurno) . '#actividad-turno-actual');
                            $tituloMovimiento = trim((string) ($act['titulo_movimiento'] ?? ''));
                            $cajaTexto = $formatearCaja((string) ($act['numero_caja'] ?? ''));
                            $responsableTexto = trim((string) ($act['responsable'] ?? ''));
                            $conceptoTexto = $formatearTextoAmigable((string) ($act['concepto'] ?? ''));
                            $precioTexto = '$' . number_format((float) ($act['monto'] ?? 0), 2) . ' MXN';
                            ?>
                            <a class="tarjeta-lateral-verde text-[11px] select-none" href="<?= htmlspecialchars($urlTurno) ?>"<?= $rolNormalizado === 'contador' ? ' onclick="return false;"' : '' ?>>
                                <strong class="titulo-lateral-item font-semibold text-gray-900"><?= htmlspecialchars($tituloMovimiento) ?></strong>
                                <div class="text-[#374151] mt-0.5"><?= htmlspecialchars($cajaTexto) ?><?= $responsableTexto !== '' ? ' | ' . htmlspecialchars($responsableTexto) : '' ?></div>
                                <div class="text-[#374151] font-medium"><?= htmlspecialchars($conceptoTexto) ?> | <?= htmlspecialchars($precioTexto) ?></div>
                                <div class="text-[#4b5563] text-[10px] mt-0.5"><?= htmlspecialchars((string) $act['fecha']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (in_array(1, $slidesPermitidos, true)): ?>
            <div id="lateralServiciosRecientes" class="contenido-lateral <?= $slideInicialIdx === 1 ? 'activo' : '' ?>">
                <?php if (empty($actividadesServiciosRecientes)): ?>
                    <p class="text-[11px] text-gray-400">No hay pagos de servicios registrados en turnos.</p>
                <?php else: ?>
                    <div class="flex flex-col gap-2">
                        <?php foreach ($actividadesServiciosRecientes as $srvAct): ?>
                            <?php
                            $paramsTurnoSrv = ['id_turno' => (int) ($srvAct['id_turno'] ?? 0)];
                            if (!empty($srvAct['id_pago'])) {
                                $paramsTurnoSrv['id_pago'] = (int) $srvAct['id_pago'];
                            }
                            if (!empty($srvAct['id_estancia'])) {
                                $paramsTurnoSrv['id_estancia'] = (int) $srvAct['id_estancia'];
                            }
                            $urlTurnoSrv = ($rolNormalizado === 'contador')
                                ? 'javascript:void(0)'
                                : ('turnos.php?' . http_build_query($paramsTurnoSrv) . '#actividad-turno-actual');
                            $tituloMovimientoSrv = trim((string) ($srvAct['titulo_movimiento'] ?? 'Pago de Servicio'));
                            $cajaTextoSrv = $formatearCaja((string) ($srvAct['numero_caja'] ?? ''));
                            $responsableTextoSrv = trim((string) ($srvAct['responsable'] ?? ''));
                            $tipoServicioTexto = $formatearTextoAmigable((string) ($srvAct['tipo_servicio'] ?? ''));
                            $precioTextoSrv = '$' . number_format((float) ($srvAct['monto'] ?? 0), 2) . ' MXN';
                            ?>
                            <a class="tarjeta-lateral-verde text-[11px] select-none" href="<?= htmlspecialchars($urlTurnoSrv) ?>"<?= $rolNormalizado === 'contador' ? ' onclick="return false;"' : '' ?>>
                                <strong class="titulo-lateral-item font-semibold text-gray-900"><?= htmlspecialchars($tituloMovimientoSrv) ?></strong>
                                <div class="text-[#374151] mt-0.5"><?= htmlspecialchars($cajaTextoSrv) ?><?= $responsableTextoSrv !== '' ? ' | ' . htmlspecialchars($responsableTextoSrv) : '' ?></div>
                                <div class="text-[#374151] font-medium"><?= htmlspecialchars($tipoServicioTexto) ?> | <?= htmlspecialchars($precioTextoSrv) ?></div>
                                <div class="text-[#4b5563] text-[10px] mt-0.5"><?= htmlspecialchars((string) $srvAct['fecha']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (in_array(2, $slidesPermitidos, true)): ?>
            <div id="lateralHabitacionesAtencion" class="contenido-lateral <?= $slideInicialIdx === 2 ? 'activo' : '' ?>">
                <?php if (empty($habitacionesAtencion)): ?>
                    <p class="text-[11px] text-gray-400">No hay habitaciones en limpieza o mantenimiento.</p>
                <?php else: ?>
                    <div class="flex flex-col gap-2">
                        <?php foreach ($habitacionesAtencion as $hab): ?>
                            <?php
                            $idHab = (int) ($hab['id_habitacion'] ?? 0);
                            $numHab = $hab['numero_habitacion'] ?? $idHab;
                            $tipoHab = $hab['tipo_habitacion'] ?? '';
                            $estRaw = strtolower(trim((string) ($hab['estatus'] ?? '')));
                            $estHab = ucfirst($estRaw);
                            $obsHab = $hab['observaciones'] ?? $hab['notas'] ?? $hab['motivo'] ?? '';
                            $puedeClickHab = in_array($rolNormalizado, ['administrador', 'gobernante'], true);
                            $urlIncidencia = $puedeClickHab
                                ? ('incidencias.php?' . http_build_query([
                                    'id_habitacion' => $idHab,
                                    'estatus'       => $estRaw,
                                ]))
                                : 'javascript:void(0)';
                            $esMant = $estRaw === 'mantenimiento';
                            $claseHoverHab = $esMant ? 'tarjeta-hab-mantenimiento' : 'tarjeta-hab-limpieza';
                            $badgeEst = $esMant
                                ? 'bg-orange-50 text-orange-800 border-orange-200'
                                : 'bg-blue-50 text-blue-800 border-blue-200';
                            ?>
                            <a class="tarjeta-lateral-animada <?= $claseHoverHab ?> text-[11px] select-none" href="<?= htmlspecialchars($urlIncidencia) ?>"<?= !$puedeClickHab ? ' onclick="return false;"' : '' ?>>
                                <strong class="titulo-lateral-item font-semibold text-gray-900">Habitación <?= htmlspecialchars((string) $numHab) ?></strong>
                                <?php if ($tipoHab !== ''): ?>
                                    <span class="text-gray-500">(<?= htmlspecialchars((string) $tipoHab) ?>)</span>
                                <?php endif; ?>
                                <div class="mt-1">
                                    <span class="inline-block px-2 py-0.5 border font-semibold rounded-md text-[10px] <?= $badgeEst ?>">
                                        <?= htmlspecialchars($estHab) ?>
                                    </span>
                                </div>
                                <?php if (trim((string) $obsHab) !== ''): ?>
                                    <div class="text-[10px] text-gray-500 mt-1"><?= htmlspecialchars((string) $obsHab) ?></div>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</main>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const CLASE_BOTON_FILTRO_ACTIVO = 'px-3 py-1 rounded-lg text-xs font-semibold bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm transition-all cursor-pointer';
    const CLASE_BOTON_FILTRO_INACTIVO = 'px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer';

    function marcarBotonPeriodoActivo(prefijo, periodoActivo) {
        ['dia', 'semanal', 'mensual', 'anual'].forEach(p => {
            const btn = document.getElementById(`filtro-periodo-${prefijo}-${p}`);
            if (btn) {
                btn.className = (p === periodoActivo) ? CLASE_BOTON_FILTRO_ACTIVO : CLASE_BOTON_FILTRO_INACTIVO;
            }
        });
    }

    // Barra: tono suave con borde fijo sin cambio al hacer hover | Cuadrito: color fuerte
    const paletasBarras = {
        // Tipos de habitación
        individual: { bg: 'rgba(255, 241, 242, 0.92)', border: '#fda4af', fuerte: '#f43f5e' },
        doble:      { bg: 'rgba(255, 251, 235, 0.95)', border: '#fcd34d', fuerte: '#f59e0b' },
        triple:     { bg: 'rgba(239, 246, 255, 0.95)', border: '#93c5fd', fuerte: '#3b82f6' },
        familiar:   { bg: 'rgba(250, 245, 255, 0.95)', border: '#d8b4fe', fuerte: '#a855f7' },
        estandar:   { bg: 'rgba(255, 247, 237, 0.95)', border: '#fdba74', fuerte: '#f97316' },
        suite:      { bg: 'rgba(236, 253, 245, 0.95)', border: '#6ee7b7', fuerte: '#10b981' },

        // Servicios
        restaurant: { bg: 'rgba(250, 245, 255, 0.95)', border: '#c084fc', fuerte: '#a855f7' },
        bar:        { bg: 'rgba(254, 252, 232, 0.95)', border: '#facc15', fuerte: '#eab308' },
        lavanderia: { bg: 'rgba(239, 246, 255, 0.95)', border: '#60a5fa', fuerte: '#3b82f6' },
        spa:        { bg: 'rgba(247, 254, 231, 0.95)', border: '#a3e635', fuerte: '#84cc16' },

        // Estatus de habitaciones
        disponible:    { bg: 'rgba(236, 253, 245, 0.95)', border: '#34d399', fuerte: '#10b981' },
        ocupado:       { bg: 'rgba(255, 241, 242, 0.95)', border: '#fb7185', fuerte: '#f43f5e' },
        ocupada:       { bg: 'rgba(255, 241, 242, 0.95)', border: '#fb7185', fuerte: '#f43f5e' },
        limpieza:      { bg: 'rgba(239, 246, 255, 0.95)', border: '#60a5fa', fuerte: '#3b82f6' },
        mantenimiento: { bg: 'rgba(255, 251, 235, 0.95)', border: '#f59e0b', fuerte: '#f59e0b' }
    };

    const paletaFallback = { bg: 'rgba(240, 253, 250, 0.95)', border: '#014d4e', fuerte: '#014d4e' };

    function normalizarClaveColor(lbl) {
        return String(lbl || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .trim();
    }

    function construirColoresBarra(labels) {
        const list = labels || [];
        const bg = list.map(lbl => (paletasBarras[normalizarClaveColor(lbl)] || paletaFallback).bg);
        const border = list.map(lbl => (paletasBarras[normalizarClaveColor(lbl)] || paletaFallback).border);
        return {
            backgroundColor: bg,
            borderColor: border,
            hoverBackgroundColor: bg,
            hoverBorderColor: border
        };
    }

    const etiquetasEncimaBarra = {
        id: 'etiquetasEncimaBarra',
        afterDatasetsDraw(chartInstance) {
            const { ctx: c, chartArea } = chartInstance;
            const dataset = chartInstance.data.datasets[0];
            const meta = chartInstance.getDatasetMeta(0);
            if (!dataset || !meta || !meta.data) return;

            c.save();
            c.font = 'bold 11px sans-serif';
            c.textAlign = 'center';
            c.textBaseline = 'bottom';
            c.fillStyle = '#1f2937';

            meta.data.forEach((bar, index) => {
                const valor = Number(dataset.data[index] ?? 0);
                const texto = '$' + valor.toLocaleString('es-MX', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }) + ' MXN';

                const topY = bar.y;
                const yTexto = chartArea ? Math.max(chartArea.top + 12, topY - 6) : (topY - 6);
                c.fillText(texto, bar.x, yTexto);
            });

            c.restore();
        }
    };

    function crearOpcionesMoneda(conMargenSuperiorEtiqueta = false) {
        return {
            responsive: true,
            maintainAspectRatio: window.innerWidth >= 1024,
            animation: false,
            transitions: {
                active: {
                    animation: {
                        duration: 0
                    }
                }
            },
            layout: conMargenSuperiorEtiqueta ? {
                padding: {
                    top: 18
                }
            } : undefined,
            scales: {
                y: {
                    beginAtZero: true,
                    grace: conMargenSuperiorEtiqueta ? '10%' : undefined,
                    ticks: {
                        callback: (value) => '$' + Number(value).toLocaleString('es-MX')
                    }
                }
            },
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: (context) => {
                            const val = Number(context.parsed.y ?? 0);
                            return context.dataset.label + ': $' + val.toLocaleString('es-MX', {
                                minimumFractionDigits: 2,
                                maximumFractionDigits: 2
                            }) + ' MXN';
                        }
                    }
                }
            }
        };
    }

    const datosPorPeriodo   = <?= json_encode($datosPorPeriodo, JSON_UNESCAPED_UNICODE) ?>;
    const diasLista         = <?= json_encode($diasLista, JSON_UNESCAPED_UNICODE) ?>;
    const diasHabData       = <?= json_encode($diasHabData, JSON_UNESCAPED_UNICODE) ?>;
    const semanasLista      = <?= json_encode($semanasLista, JSON_UNESCAPED_UNICODE) ?>;
    const semanasHabData    = <?= json_encode($semanasHabData, JSON_UNESCAPED_UNICODE) ?>;
    const mesesClaves       = <?= json_encode($mesesClaves, JSON_UNESCAPED_UNICODE) ?>;
    const mesesHabData      = <?= json_encode($mesesHabData, JSON_UNESCAPED_UNICODE) ?>;
    const aniosLista        = <?= json_encode($aniosLista, JSON_UNESCAPED_UNICODE) ?>;
    const aniosHabData      = <?= json_encode($aniosHabData, JSON_UNESCAPED_UNICODE) ?>;
    const claveDiaActual    = <?= json_encode($claveDiaActual, JSON_UNESCAPED_UNICODE) ?>;
    const claveSemanaActual = <?= json_encode($claveSemanaActual, JSON_UNESCAPED_UNICODE) ?>;
    const claveMesActual    = <?= json_encode($claveMesActual, JSON_UNESCAPED_UNICODE) ?>;
    const claveAnioActual   = <?= json_encode($claveAnioActual, JSON_UNESCAPED_UNICODE) ?>;

    const indiceDiaInicial    = Math.max(0, diasLista.findIndex(d => d.key === claveDiaActual));
    const indiceSemanaInicial = Math.max(0, semanasLista.findIndex(s => s.key === claveSemanaActual));
    const indiceMesInicial    = Math.max(0, mesesClaves.findIndex(m => m.key === claveMesActual));
    const indiceAnioInicial   = Math.max(0, aniosLista.findIndex(a => a.key === claveAnioActual));

    let indiceDiaTipos    = indiceDiaInicial;
    let indiceSemanaTipos = indiceSemanaInicial;
    let indiceMesTipos    = indiceMesInicial;
    let indiceAnioTipos   = indiceAnioInicial;

    const elDiaTipos              = document.getElementById('diaTipos');
    const elSemanasTipos          = document.getElementById('semanasTipos');
    const elMesTipos              = document.getElementById('mesTipos');
    const elAnioTipos             = document.getElementById('anioTipos');
    const elSubtituloGraficaTipos = document.getElementById('subtituloGraficaTipos');
    const elLeyendaColoresTipos   = document.getElementById('leyendaColoresTipos');
    const canvasGraficaTipos      = document.getElementById('graficaTipos');

    let chart = null;
    if (canvasGraficaTipos) {
        const coloresHabInicial = construirColoresBarra(datosPorPeriodo.dia.labels);
        chart = new Chart(canvasGraficaTipos, {
            type: 'bar',
            data: {
                labels: datosPorPeriodo.dia.labels,
                datasets: [{
                    label: 'Ingresos por habitación',
                    data: datosPorPeriodo.dia.values,
                    backgroundColor: coloresHabInicial.backgroundColor,
                    borderColor: coloresHabInicial.borderColor,
                    hoverBackgroundColor: coloresHabInicial.hoverBackgroundColor,
                    hoverBorderColor: coloresHabInicial.hoverBorderColor,
                    borderWidth: 1.5,
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: crearOpcionesMoneda(true),
            plugins: [etiquetasEncimaBarra]
        });
    }

    function actualizarGraficaTipos(labels, values, labelTexto, esPorTipo = true) {
        if (!chart) return;
        const colores = esPorTipo
            ? construirColoresBarra(labels)
            : {
                backgroundColor: paletaFallback.bg,
                borderColor: paletaFallback.border,
                hoverBackgroundColor: paletaFallback.bg,
                hoverBorderColor: paletaFallback.border
            };
        chart.data.labels = labels;
        chart.data.datasets[0].data = values;
        chart.data.datasets[0].label = labelTexto;
        chart.data.datasets[0].backgroundColor = colores.backgroundColor;
        chart.data.datasets[0].borderColor = colores.borderColor;
        chart.data.datasets[0].hoverBackgroundColor = colores.hoverBackgroundColor;
        chart.data.datasets[0].hoverBorderColor = colores.hoverBorderColor;
        if (elSubtituloGraficaTipos) {
            elSubtituloGraficaTipos.textContent = labelTexto;
        }
        if (elLeyendaColoresTipos) {
            elLeyendaColoresTipos.style.display = esPorTipo ? 'flex' : 'none';
        }
        chart.update('none');
    }

    function ocultarControlesTipos() {
        [elDiaTipos, elSemanasTipos, elMesTipos, elAnioTipos].forEach(el => {
            if (!el) return;
            el.classList.remove('activo-por-defecto', 'activo-selector');
            el.style.display = '';
        });
    }

    function cambiarPeriodo(periodo) {
        if (!datosPorPeriodo[periodo]) return;
        ocultarControlesTipos();
        marcarBotonPeriodoActivo('hab', periodo);

        if (periodo === 'dia') {
            if (elDiaTipos) elDiaTipos.classList.add('activo-selector');
            indiceDiaTipos = indiceDiaInicial;
            renderDiaTipos();
        } else if (periodo === 'semanal') {
            if (elSemanasTipos) elSemanasTipos.classList.add('activo-selector');
            indiceSemanaTipos = indiceSemanaInicial;
            renderSemanaTipos();
        } else if (periodo === 'mensual') {
            if (elMesTipos) elMesTipos.classList.add('activo-selector');
            indiceMesTipos = indiceMesInicial;
            renderMesTipos();
        } else if (periodo === 'anual') {
            if (elAnioTipos) elAnioTipos.classList.add('activo-selector');
            indiceAnioTipos = indiceAnioInicial;
            renderAnioTipos();
        }
    }

    function irAHoyTipos() {
        if (elSemanasTipos && elSemanasTipos.classList.contains('activo-selector')) {
            indiceSemanaTipos = indiceSemanaInicial;
            renderSemanaTipos();
            return;
        }
        if (elMesTipos && elMesTipos.classList.contains('activo-selector')) {
            indiceMesTipos = indiceMesInicial;
            renderMesTipos();
            return;
        }
        if (elAnioTipos && elAnioTipos.classList.contains('activo-selector')) {
            indiceAnioTipos = indiceAnioInicial;
            renderAnioTipos();
            return;
        }
        ocultarControlesTipos();
        marcarBotonPeriodoActivo('hab', 'dia');
        if (elDiaTipos) elDiaTipos.classList.add('activo-selector');
        indiceDiaTipos = indiceDiaInicial;
        renderDiaTipos();
    }

    function moverDiaTipos(delta) {
        const idx = indiceDiaTipos + delta;
        if (idx < 0 || idx >= diasLista.length) return;
        indiceDiaTipos = idx;
        renderDiaTipos();
    }

    function renderDiaTipos() {
        const item = diasLista[indiceDiaTipos];
        const d = item && diasHabData[item.key];
        if (!d) return;
        const lbl = document.getElementById('labelDiaTipos');
        if (lbl) lbl.textContent = item.label;
        actualizarGraficaTipos(d.labels, d.values, 'Ingresos por habitación - ' + d.titulo, true);
    }

    function moverSemanaTipos(delta) {
        const idx = indiceSemanaTipos + delta;
        if (idx < 0 || idx >= semanasLista.length) return;
        indiceSemanaTipos = idx;
        renderSemanaTipos();
    }

    function renderSemanaTipos() {
        const item = semanasLista[indiceSemanaTipos];
        const s = item && semanasHabData[item.key];
        if (!s) return;
        const lbl = document.getElementById('labelSemanaTipos');
        if (lbl) lbl.textContent = item.label;
        actualizarGraficaTipos(s.labels, s.values, 'Ingresos por habitación - Semana ' + s.titulo, true);
    }

    function moverMesTipos(delta) {
        const idx = indiceMesTipos + delta;
        if (idx < 0 || idx >= mesesClaves.length) return;
        indiceMesTipos = idx;
        renderMesTipos();
    }

    function renderMesTipos() {
        const item = mesesClaves[indiceMesTipos];
        const m = item && mesesHabData[item.key];
        if (!m) return;
        const lbl = document.getElementById('labelMesTipos');
        if (lbl) lbl.textContent = item.label;
        actualizarGraficaTipos(m.labels, m.values, 'Ingresos por habitación - ' + m.titulo, true);
    }

    function moverAnioTipos(delta) {
        const idx = indiceAnioTipos + delta;
        if (idx < 0 || idx >= aniosLista.length) return;
        indiceAnioTipos = idx;
        renderAnioTipos();
    }

    function renderAnioTipos() {
        const item = aniosLista[indiceAnioTipos];
        const a = item && aniosHabData[item.key];
        if (!a) return;
        const lbl = document.getElementById('labelAnioTipos');
        if (lbl) lbl.textContent = item.label;
        actualizarGraficaTipos(a.labels, a.values, 'Ingresos por habitación - Año ' + a.titulo, true);
    }

    // Segunda gráfica: Ingreso total de servicios
    const serviciosPorPeriodo     = <?= json_encode($serviciosPorPeriodo, JSON_UNESCAPED_UNICODE) ?>;
    const diasServiciosData       = <?= json_encode($diasServiciosData, JSON_UNESCAPED_UNICODE) ?>;
    const semanasServiciosData    = <?= json_encode($semanasServiciosData, JSON_UNESCAPED_UNICODE) ?>;
    const mesesServiciosData      = <?= json_encode($mesesServiciosData, JSON_UNESCAPED_UNICODE) ?>;
    const aniosServiciosData      = <?= json_encode($aniosServiciosData, JSON_UNESCAPED_UNICODE) ?>;
    const diasServiciosTotales    = <?= json_encode($diasServiciosTotales, JSON_UNESCAPED_UNICODE) ?>;
    const semanasServiciosTotales = <?= json_encode($semanasServiciosTotales, JSON_UNESCAPED_UNICODE) ?>;
    const mesesServiciosTotales   = <?= json_encode($mesesServiciosTotales, JSON_UNESCAPED_UNICODE) ?>;
    const aniosServiciosTotales   = <?= json_encode($aniosServiciosTotales, JSON_UNESCAPED_UNICODE) ?>;

    let indiceDiaServicios    = indiceDiaInicial;
    let indiceSemanaServicios = indiceSemanaInicial;
    let indiceMesServicios    = indiceMesInicial;
    let indiceAnioServicios   = indiceAnioInicial;

    const elDiaSrv              = document.getElementById('diaServicios');
    const elSemanasSrv          = document.getElementById('semanasServicios');
    const elMesSrv              = document.getElementById('mesServicios');
    const elAnioSrv             = document.getElementById('anioServicios');
    const elSubtituloGraficaSrv = document.getElementById('subtituloGraficaServicios');
    const canvasGraficaSrv      = document.getElementById('graficaServicios');

    const elSrvRestaurant = document.getElementById('valorSrvRestaurant');
    const elSrvBar        = document.getElementById('valorSrvBar');
    const elSrvLavanderia = document.getElementById('valorSrvLavanderia');
    const elSrvSpa        = document.getElementById('valorSrvSpa');

    function formatearImporte(num) {
        return '$' + Number(num || 0).toLocaleString('es-MX', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' MXN';
    }

    function actualizarTarjetasServicios(totalesMapa) {
        const mapa = totalesMapa || {};
        if (elSrvRestaurant) elSrvRestaurant.textContent = formatearImporte(mapa.restaurant);
        if (elSrvBar)        elSrvBar.textContent        = formatearImporte(mapa.bar);
        if (elSrvLavanderia) elSrvLavanderia.textContent = formatearImporte(mapa.lavanderia);
        if (elSrvSpa)        elSrvSpa.textContent        = formatearImporte(mapa.spa);
    }

    let chartServicios = null;
    if (canvasGraficaSrv) {
        const coloresSrvInicial = construirColoresBarra(serviciosPorPeriodo.dia.labels);
        chartServicios = new Chart(canvasGraficaSrv, {
            type: 'bar',
            data: {
                labels: serviciosPorPeriodo.dia.labels,
                datasets: [{
                    label: 'Servicios pagados',
                    data: serviciosPorPeriodo.dia.values,
                    backgroundColor: coloresSrvInicial.backgroundColor,
                    borderColor: coloresSrvInicial.borderColor,
                    hoverBackgroundColor: coloresSrvInicial.hoverBackgroundColor,
                    hoverBorderColor: coloresSrvInicial.hoverBorderColor,
                    borderWidth: 1.5,
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: crearOpcionesMoneda(false)
        });
    }

    function actualizarGraficaServicios(labels, values, labelTexto) {
        if (!chartServicios) return;
        const colores = construirColoresBarra(labels);
        chartServicios.data.labels = labels;
        chartServicios.data.datasets[0].data = values;
        chartServicios.data.datasets[0].label = labelTexto;
        chartServicios.data.datasets[0].backgroundColor = colores.backgroundColor;
        chartServicios.data.datasets[0].borderColor = colores.borderColor;
        chartServicios.data.datasets[0].hoverBackgroundColor = colores.hoverBackgroundColor;
        chartServicios.data.datasets[0].hoverBorderColor = colores.hoverBorderColor;
        if (elSubtituloGraficaSrv) {
            elSubtituloGraficaSrv.textContent = labelTexto;
        }
        chartServicios.update('none');
    }

    function ocultarControlesServicios() {
        [elDiaSrv, elSemanasSrv, elMesSrv, elAnioSrv].forEach(el => {
            if (!el) return;
            el.classList.remove('activo-por-defecto', 'activo-selector');
            el.style.display = '';
        });
    }

    function cambiarPeriodoServicios(periodo) {
        if (!serviciosPorPeriodo[periodo]) return;
        ocultarControlesServicios();
        marcarBotonPeriodoActivo('srv', periodo);

        if (periodo === 'dia') {
            if (elDiaSrv) elDiaSrv.classList.add('activo-selector');
            indiceDiaServicios = indiceDiaInicial;
            renderDiaServicios();
        } else if (periodo === 'semanal') {
            if (elSemanasSrv) elSemanasSrv.classList.add('activo-selector');
            indiceSemanaServicios = indiceSemanaInicial;
            renderSemanaServicios();
        } else if (periodo === 'mensual') {
            if (elMesSrv) elMesSrv.classList.add('activo-selector');
            indiceMesServicios = indiceMesInicial;
            renderMesServicios();
        } else if (periodo === 'anual') {
            if (elAnioSrv) elAnioSrv.classList.add('activo-selector');
            indiceAnioServicios = indiceAnioInicial;
            renderAnioServicios();
        }
    }

    function irAHoyServicios() {
        if (elSemanasSrv && elSemanasSrv.classList.contains('activo-selector')) {
            indiceSemanaServicios = indiceSemanaInicial;
            renderSemanaServicios();
            return;
        }
        if (elMesSrv && elMesSrv.classList.contains('activo-selector')) {
            indiceMesServicios = indiceMesInicial;
            renderMesServicios();
            return;
        }
        if (elAnioSrv && elAnioSrv.classList.contains('activo-selector')) {
            indiceAnioServicios = indiceAnioInicial;
            renderAnioServicios();
            return;
        }
        ocultarControlesServicios();
        marcarBotonPeriodoActivo('srv', 'dia');
        if (elDiaSrv) elDiaSrv.classList.add('activo-selector');
        indiceDiaServicios = indiceDiaInicial;
        renderDiaServicios();
    }

    function moverDiaServicios(delta) {
        const idx = indiceDiaServicios + delta;
        if (idx < 0 || idx >= diasLista.length) return;
        indiceDiaServicios = idx;
        renderDiaServicios();
    }

    function renderDiaServicios() {
        const item = diasLista[indiceDiaServicios];
        const d = item && diasServiciosData[item.key];
        if (!d) return;
        const lbl = document.getElementById('labelDiaServicios');
        if (lbl) lbl.textContent = item.label;
        actualizarGraficaServicios(d.labels, d.values, 'Servicios pagados - ' + d.titulo);
        actualizarTarjetasServicios(diasServiciosTotales[item.key]);
    }

    function moverSemanaServicios(delta) {
        const idx = indiceSemanaServicios + delta;
        if (idx < 0 || idx >= semanasLista.length) return;
        indiceSemanaServicios = idx;
        renderSemanaServicios();
    }

    function renderSemanaServicios() {
        const item = semanasLista[indiceSemanaServicios];
        const s = item && semanasServiciosData[item.key];
        if (!s) return;
        const lbl = document.getElementById('labelSemanaServicios');
        if (lbl) lbl.textContent = item.label;
        actualizarGraficaServicios(s.labels, s.values, 'Servicios pagados - Semana ' + s.titulo);
        actualizarTarjetasServicios(semanasServiciosTotales[item.key]);
    }

    function moverMesServicios(delta) {
        const idx = indiceMesServicios + delta;
        if (idx < 0 || idx >= mesesClaves.length) return;
        indiceMesServicios = idx;
        renderMesServicios();
    }

    function renderMesServicios() {
        const item = mesesClaves[indiceMesServicios];
        const m = item && mesesServiciosData[item.key];
        if (!m) return;
        const lbl = document.getElementById('labelMesServicios');
        if (lbl) lbl.textContent = item.label;
        actualizarGraficaServicios(m.labels, m.values, 'Servicios pagados - ' + m.titulo);
        actualizarTarjetasServicios(mesesServiciosTotales[item.key]);
    }

    function moverAnioServicios(delta) {
        const idx = indiceAnioServicios + delta;
        if (idx < 0 || idx >= aniosLista.length) return;
        indiceAnioServicios = idx;
        renderAnioServicios();
    }

    function renderAnioServicios() {
        const item = aniosLista[indiceAnioServicios];
        const a = item && aniosServiciosData[item.key];
        if (!a) return;
        const lbl = document.getElementById('labelAnioServicios');
        if (lbl) lbl.textContent = item.label;
        actualizarGraficaServicios(a.labels, a.values, 'Servicios pagados - Año ' + a.titulo);
        actualizarTarjetasServicios(aniosServiciosTotales[item.key]);
    }

    // Tercera gráfica: Estatus de las habitaciones
    const estatusHabitacionData = <?= json_encode($estatusHabitacionData, JSON_UNESCAPED_UNICODE) ?>;
    const canvasGraficaEst      = document.getElementById('graficaEstatusHabitaciones');

    let chartEstatus = null;
    if (canvasGraficaEst) {
        const coloresEstInicial = construirColoresBarra(estatusHabitacionData.labels);
        chartEstatus = new Chart(canvasGraficaEst, {
            type: 'bar',
            data: {
                labels: estatusHabitacionData.labels,
                datasets: [{
                    label: 'Habitaciones',
                    data: estatusHabitacionData.values,
                    backgroundColor: coloresEstInicial.backgroundColor,
                    borderColor: coloresEstInicial.borderColor,
                    hoverBackgroundColor: coloresEstInicial.hoverBackgroundColor,
                    hoverBorderColor: coloresEstInicial.hoverBorderColor,
                    borderWidth: 1.5,
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: window.innerWidth >= 1024,
                animation: false,
                transitions: {
                    active: {
                        animation: {
                            duration: 0
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1 }
                    }
                }
            }
        });
    }

    // Carrusel de gráficas (muestra solo 1 gráfica + sus 4 contenedores a la vez)
    const slidesCarrusel = Array.from(document.querySelectorAll('.slide-grafica'));
    const indicadoresCarrusel = Array.from(document.querySelectorAll('.indicador-carrusel'));
    const mapaChartsPorSlide = {
        0: chart,
        1: chartServicios,
        2: chartEstatus
    };
    const columnaIzquierda = document.getElementById('columnaIzquierda');
    const contenedorLateral = document.getElementById('contenedorLateral');
    const iconoLateral = document.getElementById('iconoContenedorLateral');
    const tituloLateral = document.getElementById('tituloContenedorLateral');
    const descripcionLateral = document.getElementById('descripcionContenedorLateral');
    const lateralActividad = document.getElementById('lateralActividadReciente');
    const lateralServicios = document.getElementById('lateralServiciosRecientes');
    const lateralHabitaciones = document.getElementById('lateralHabitacionesAtencion');
    let indiceCarrusel = 0;

    function sincronizarAlturaLateral() {
        if (!columnaIzquierda || !contenedorLateral) return;
        const laterales = [lateralActividad, lateralServicios, lateralHabitaciones].filter(Boolean);
        if (window.innerWidth < 1024) {
            contenedorLateral.style.height = 'auto';
            laterales.forEach(el => {
                el.style.maxHeight = '21rem';
            });
            return;
        }
        laterales.forEach(el => {
            el.style.maxHeight = 'none';
        });
        const slideActivo = slidesCarrusel[indiceCarrusel];
        const kpisActivos = slideActivo ? slideActivo.querySelector('.grid') : null;

        const topIzq = columnaIzquierda.getBoundingClientRect().top;
        const bottomKpis = kpisActivos
            ? kpisActivos.getBoundingClientRect().bottom
            : columnaIzquierda.getBoundingClientRect().bottom;

        const alturaDeseada = Math.round(bottomKpis - topIzq);
        if (alturaDeseada > 120) {
            contenedorLateral.style.height = alturaDeseada + 'px';
        }
    }

    function actualizarContenedorLateral(slideRealIdx) {
        const esServicios = slideRealIdx === 1;
        const esEstatusHabitaciones = slideRealIdx === 2;

        if (iconoLateral) {
            if (esEstatusHabitaciones) {
                iconoLateral.src = 'icons/escoba.png';
            } else if (esServicios) {
                iconoLateral.src = 'icons/pago_pendiente.png';
            } else {
                iconoLateral.src = 'icons/horario.png';
            }
        }

        if (tituloLateral) {
            if (esEstatusHabitaciones) {
                tituloLateral.textContent = 'Habitaciones Sucias/Mantenimiento';
            } else if (esServicios) {
                tituloLateral.textContent = 'Pagos de servicios recientes';
            } else {
                tituloLateral.textContent = 'Actividades realizadas recientemente';
            }
        }

        if (descripcionLateral) {
            if (esEstatusHabitaciones) {
                descripcionLateral.textContent = 'Aquí puedes ver todas las habitaciones que requieren limpieza o mantenimiento ';
            } else if (esServicios) {
                descripcionLateral.textContent = 'Aquí puedes ver el pago de los últimos servicios registrados por ti ';
            } else {
                descripcionLateral.textContent = 'Aquí veras las ultimas 30 actividades realizadas en el sistema.';
            }
        }

        if (lateralActividad) {
            const mostrarActividad = !esServicios && !esEstatusHabitaciones;
            lateralActividad.classList.toggle('activo', mostrarActividad);
            if (mostrarActividad) lateralActividad.scrollTop = 0;
        }
        if (lateralServicios) {
            lateralServicios.classList.toggle('activo', esServicios);
            if (esServicios) lateralServicios.scrollTop = 0;
        }
        if (lateralHabitaciones) {
            lateralHabitaciones.classList.toggle('activo', esEstatusHabitaciones);
            if (esEstatusHabitaciones) lateralHabitaciones.scrollTop = 0;
        }
    }

    function mostrarSlideCarrusel(nuevoIndice) {
        const total = slidesCarrusel.length;
        if (total === 0) return;
        indiceCarrusel = ((nuevoIndice % total) + total) % total;

        slidesCarrusel.forEach((slide, idx) => {
            slide.classList.toggle('activo', idx === indiceCarrusel);
        });

        indicadoresCarrusel.forEach(ind => {
            ind.textContent = `Gráfica ${indiceCarrusel + 1} de ${total}`;
        });

        const slideActual = slidesCarrusel[indiceCarrusel];
        const slideRealIdx = slideActual ? Number(slideActual.getAttribute('data-slide-index')) : 0;

        actualizarContenedorLateral(slideRealIdx);

        const chartActivo = mapaChartsPorSlide[slideRealIdx];
        if (chartActivo) {
            chartActivo.resize();
            chartActivo.update('none');
        }

        requestAnimationFrame(sincronizarAlturaLateral);
    }

    function moverCarruselGraficas(delta) {
        mostrarSlideCarrusel(indiceCarrusel + delta);
    }

    function toggleDropdown(menuId, iconId) {
        const menu = document.getElementById(menuId);
        const icon = document.getElementById(iconId ? iconId : null);
        if (menu) menu.classList.toggle('hidden');
        if (icon) icon.classList.toggle('rotate-180');
    }

    window.addEventListener('click', function(e) {
        const dropdown = document.getElementById('profile-dropdown');
        const button = dropdown ? dropdown.previousElementSibling : null;
        if (button && dropdown && !button.contains(e.target) && !dropdown.contains(e.target)) {
            dropdown.classList.add('hidden');
            const icon = document.getElementById('profile-chevron');
            if (icon) icon.classList.remove('rotate-180');
        }
    });

    window.addEventListener('resize', () => {
        requestAnimationFrame(sincronizarAlturaLateral);
    });

    // Inicializar etiquetas y títulos del día actual por defecto al cargar
    renderDiaTipos();
    renderDiaServicios();
    requestAnimationFrame(sincronizarAlturaLateral);
</script>
</body>
</html>