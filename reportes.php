
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

date_default_timezone_set('America/Mexico_City');

$pagina_actual_base = basename($_SERVER['PHP_SELF']);
if (isset($_GET['volver']) && $_GET['volver'] === '1') {
    $destino_volver = $_SESSION['url_anterior_reportes'] ?? '';
    unset($_SESSION['url_anterior_reportes']);
    if (!empty($destino_volver)) {
        header("Location: " . $destino_volver);
        exit;
    }
    header("Location: dashboard.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $referer_rep = $_SERVER['HTTP_REFERER'] ?? '';
    $host_actual_rep = $_SERVER['HTTP_HOST'] ?? '';
    $es_url_valida_rep = false;
    $ruta_destino_rep = '';

    if (!empty($referer_rep)) {
        $partes_url_rep = parse_url($referer_rep);
        $host_referer_rep = $partes_url_rep['host'] ?? '';
        $ruta_referer_rep = $partes_url_rep['path'] ?? '';
        $query_referer_rep = isset($partes_url_rep['query']) ? ('?' . $partes_url_rep['query']) : '';
        $base_referer_rep = !empty($ruta_referer_rep) ? basename($ruta_referer_rep) : '';

        $mismo_host_rep = ($host_referer_rep === '' || $host_referer_rep === $host_actual_rep
            || strpos($host_actual_rep, $host_referer_rep) !== false
            || strpos($host_referer_rep, explode(':', $host_actual_rep)[0]) !== false);

        if ($mismo_host_rep && $base_referer_rep !== '' && $base_referer_rep !== $pagina_actual_base && $base_referer_rep !== 'index.php') {
            $es_url_valida_rep = true;
            $ruta_destino_rep = $base_referer_rep . $query_referer_rep;
        }
    }

    if ($es_url_valida_rep && !empty($ruta_destino_rep)) {
        $_SESSION['url_anterior_reportes'] = $ruta_destino_rep;
    }
}

$url_regresar_reportes = !empty($_SESSION['url_anterior_reportes']) ? ($pagina_actual_base . '?volver=1') : 'dashboard.php';

$pagina_actual = basename($_SERVER['PHP_SELF']);
$subtitulo_dinamico = 'Reportes';
$fecha_formateada = date('Y-m-d');

$posibles_headers = [
    __DIR__ . '/header.php',
    __DIR__ . '/header-v12.php',
    __DIR__ . '/header-v11.php',
    __DIR__ . '/header-v10.php',
    __DIR__ . '/header-v9.php',
    __DIR__ . '/header-v8.php',
    __DIR__ . '/header-v7.php'
];
$header_cargado = false;
foreach ($posibles_headers as $ruta_hdr) {
    if (file_exists($ruta_hdr)) {
        include $ruta_hdr;
        $header_cargado = true;
        break;
    }
}
if (!$header_cargado) {
    $rol_actual = isset($_SESSION['rol']) ? mb_strtolower(trim($_SESSION['rol']), 'UTF-8') : '';
    $es_camarista = ($rol_actual === 'camarista') || isset($_SESSION['id_camarista']);
    $es_admin = in_array($rol_actual, ['administrador', 'admin'], true);
    $puede_inicio = true;
    $puede_turnos = !$es_camarista;
    $puede_calendario_estancias = $es_admin || in_array($rol_actual, ['recepcionista', 'contador'], true);
    $puede_check_in = $es_admin || ($rol_actual === 'recepcionista');
    $puede_check_out = $es_admin || ($rol_actual === 'recepcionista');
    $puede_estancias = $puede_calendario_estancias || $puede_check_in || $puede_check_out;
    $puede_habitaciones = $es_admin || in_array($rol_actual, ['recepcionista', 'gobernante', 'contador'], true);
    $puede_lista_huespedes = $es_admin || in_array($rol_actual, ['recepcionista', 'contador'], true);
    $puede_historial_huespedes = $es_admin || in_array($rol_actual, ['gobernante', 'contador'], true);
    $puede_huespedes = $puede_lista_huespedes || $puede_historial_huespedes;
    $puede_empleados = $es_admin || ($rol_actual === 'gobernante');
    $puede_incidencias = $es_admin || ($rol_actual === 'gobernante');
    $puede_servicios = $es_admin || ($rol_actual === 'vendedor');
    $puede_turno_camarista = $es_admin || $es_camarista;
    $puede_configuracion = $es_admin || in_array($rol_actual, ['recepcionista', 'gobernante', 'vendedor', 'contador'], true);
    $puede_reportes = $es_admin || ($rol_actual === 'contador');
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>HotelSys - Reportes</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    </head>
    <body class="bg-gray-50 text-gray-800 font-sans antialiased">
    <div class="flex h-screen overflow-hidden relative">
    <main class="flex-1 flex flex-col overflow-y-auto w-full">
    <?php
}

// Si $pdo no viene incluido desde header.php, buscamos el archivo de conexión disponible
if (!isset($pdo)) {
    $posibles_conexiones = [
        __DIR__ . '/conexion.php',
        __DIR__ . '/db.php',
        __DIR__ . '/config/conexion.php',
        __DIR__ . '/config/db.php',
        __DIR__ . '/includes/conexion.php',
        __DIR__ . '/includes/db.php'
    ];
    foreach ($posibles_conexiones as $ruta_conn) {
        if (file_exists($ruta_conn)) {
            require_once $ruta_conn;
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

// --- FILTROS DE PERIODO Y BÚSQUEDA ---
$periodo = isset($_GET['periodo']) ? trim($_GET['periodo']) : 'hoy';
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
        $periodo = 'mes';
        $fecha_inicio = date('Y-m-01');
        $fecha_fin = date('Y-m-t');
        break;
    case 'hoy':
    default:
        $periodo = 'hoy';
        $fecha_inicio = $hoy;
        $fecha_fin = $hoy;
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

// --- CATÁLOGOS PARA SELECTS ---
$usuarios = $pdo->query("SELECT id_usuario, nombre_completo, usuario, rol FROM usuarios ORDER BY nombre_completo ASC")->fetchAll(PDO::FETCH_ASSOC);
$turnos_lista = $pdo->query("
    SELECT t.id_turno, t.numero_caja, t.fecha_inicio, t.fecha_fin, t.estatus, u.nombre_completo
    FROM turnos t
    LEFT JOIN usuarios u ON t.id_usuario = u.id_usuario
    ORDER BY t.id_turno DESC
")->fetchAll(PDO::FETCH_ASSOC);

$turno_seleccionado_info = null;
if ($filtro_turno > 0) {
    foreach ($turnos_lista as $trn_item) {
        if ((int)$trn_item['id_turno'] === $filtro_turno) {
            $turno_seleccionado_info = $trn_item;
            break;
        }
    }
    if ($turno_seleccionado_info) {
        $t_ini_fecha = !empty($turno_seleccionado_info['fecha_inicio']) ? date('Y-m-d', strtotime($turno_seleccionado_info['fecha_inicio'])) : '';
        $t_fin_fecha = !empty($turno_seleccionado_info['fecha_fin']) ? date('Y-m-d', strtotime($turno_seleccionado_info['fecha_fin'])) : date('Y-m-d');
        if ($t_ini_fecha !== '') {
            if ($t_ini_fecha < $fecha_inicio) {
                $fecha_inicio = $t_ini_fecha;
            }
            if ($t_fin_fecha > $fecha_fin) {
                $fecha_fin = $t_fin_fecha;
            }
        } else {
            $fecha_inicio = '2000-01-01';
            $fecha_fin = '2099-12-31';
        }
        $dt_inicio = $fecha_inicio . ' 00:00:00';
        $dt_fin = $fecha_fin . ' 23:59:59';
    }
}

$metodos_est = $pdo->query("SELECT DISTINCT metodo_pago FROM pagos_estancias WHERE metodo_pago IS NOT NULL AND metodo_pago <> ''")->fetchAll(PDO::FETCH_COLUMN);
$metodos_srv = $pdo->query("SELECT DISTINCT metodo_pago FROM pagos_servicios WHERE metodo_pago IS NOT NULL AND metodo_pago <> ''")->fetchAll(PDO::FETCH_COLUMN);
$metodos_pago = array_values(array_unique(array_merge($metodos_est, $metodos_srv)));
sort($metodos_pago);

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
?>

<?php include 'includes/header.php'; ?>

<style>
    html, body, main, .sin-seleccion, .sin-seleccion * {
        -webkit-user-select: none !important;
        -moz-user-select: none !important;
        -ms-user-select: none !important;
        user-select: none !important;
        -webkit-user-drag: none !important;
    }
    input, select, textarea, [contenteditable="true"] {
        -webkit-user-select: text !important;
        -moz-user-select: text !important;
        -ms-user-select: text !important;
        user-select: text !important;
    }
    .sin-seleccion,
    .sin-seleccion * {
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
    }
    .btn-esmeralda-reporte {
        background-color: #014d4e;
        color: #ffffff;
    }
    .btn-esmeralda-reporte:hover {
        background-color: #013a3b;
    }
    .tabla-reporte-scroll {
        max-height: 24rem;
        overflow-y: auto;
        overflow-x: auto;
    }
    @media print {
        .no-print {
            display: none !important;
        }
        body {
            background: #ffffff !important;
        }
    }
</style>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700 sin-seleccion" ondragstart="return false;">

    <!-- ENCABEZADO -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Reportes de Ingresos y Movimientos</h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Consulta el desglose de cobros por periodo, caja, turno, responsable, método de pago y servicios.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 no-print">
            <a href="habitaciones.php"
               class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                <img src="icons/cama.png" alt="Habitaciones" class="w-3.5 h-3.5 object-contain" onerror="this.style.display='none'">
                <span>Habitaciones</span>
            </a>
            <a href="calendario_estancias.php"
               class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                <img src="icons/calendario.png" alt="Estancias" class="w-3.5 h-3.5 object-contain" onerror="this.style.display='none'">
                <span>Estancias</span>
            </a>
            <a href="<?php echo htmlspecialchars($url_regresar_reportes); ?>"
               class="btn-esmeralda-reporte px-3 py-1.5 text-xs font-semibold rounded-xl transition-colors shadow-sm flex items-center gap-2">
                <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert" onerror="this.style.display='none'">
                <span>Regresar</span>
            </a>
        </div>
    </div>

    <!-- FILTROS -->
    <form method="GET" action="" class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600 no-print">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
            <div class="flex flex-wrap gap-1.5 items-center">
                <img src="icons/filtrar.png" alt="Filtrar" class="w-4 h-4 object-contain" onerror="this.style.display='none'">
                <span class="text-xs font-semibold text-gray-700 mr-1">Filtrar:</span>
                <button type="submit" name="periodo" value="hoy"
                        class="px-3 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer <?php echo $periodo === 'hoy' ? 'bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'; ?>">
                    Hoy
                </button>
                <button type="submit" name="periodo" value="semana"
                        class="px-3 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer <?php echo $periodo === 'semana' ? 'bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'; ?>">
                    Esta Semana
                </button>
                <button type="submit" name="periodo" value="mes"
                        class="px-3 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer <?php echo $periodo === 'mes' ? 'bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'; ?>">
                    Este Mes
                </button>
                <button type="submit" name="periodo" value="anio"
                        class="px-3 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer <?php echo $periodo === 'anio' ? 'bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'; ?>">
                    Este Año
                </button>
            </div>
            <span class="px-2.5 py-1 text-[11px] text-gray-500">
                Rango consultado: <strong class="text-gray-800"><?php echo htmlspecialchars($fecha_inicio); ?></strong> al <strong class="text-gray-800"><?php echo htmlspecialchars($fecha_fin); ?></strong>
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="space-y-1">
                <label class="block text-[11px] font-semibold text-gray-700">Desde</label>
                <input type="date" name="fecha_inicio" value="<?php echo htmlspecialchars($fecha_inicio); ?>"
                       class="w-full px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
            </div>
            <div class="space-y-1">
                <label class="block text-[11px] font-semibold text-gray-700">Hasta</label>
                <input type="date" name="fecha_fin" value="<?php echo htmlspecialchars($fecha_fin); ?>"
                       class="w-full px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
            </div>
            <div class="space-y-1">
                <label class="block text-[11px] font-semibold text-gray-700">Concepto</label>
                <select name="tipo"
                        class="w-full px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                    <option value="" <?php echo $filtro_tipo_raw === '' ? 'selected' : ''; ?>>Ninguno</option>
                    <option value="todos" <?php echo $filtro_tipo_raw === 'todos' ? 'selected' : ''; ?>>Todos (Estancias + Servicios)</option>
                    <option value="estancia" <?php echo $filtro_tipo_raw === 'estancia' ? 'selected' : ''; ?>>Solo Estancias</option>
                    <option value="servicio" <?php echo $filtro_tipo_raw === 'servicio' ? 'selected' : ''; ?>>Solo Servicios</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="block text-[11px] font-semibold text-gray-700">Caja</label>
                <select name="caja"
                        class="w-full px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                    <option value="" <?php echo $filtro_caja === '' ? 'selected' : ''; ?>>Ninguno</option>
                    <option value="todas" <?php echo mb_strtolower($filtro_caja, 'UTF-8') === 'todas' ? 'selected' : ''; ?>>Todas (5 Cajas)</option>
                    <?php for ($c_num = 1; $c_num <= 5; $c_num++): $val_c = 'caja_' . $c_num; ?>
                        <option value="<?php echo htmlspecialchars($val_c); ?>" <?php echo mb_strtolower($filtro_caja, 'UTF-8') === $val_c ? 'selected' : ''; ?>>
                            Caja <?php echo $c_num; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="space-y-1">
                <label class="block text-[11px] font-semibold text-gray-700">Quién Cobró / Vendió</label>
                <select name="id_usuario"
                        class="w-full px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                    <option value="0">Todos</option>
                    <?php foreach ($usuarios as $usr): ?>
                        <option value="<?php echo (int)$usr['id_usuario']; ?>" <?php echo $filtro_usuario === (int)$usr['id_usuario'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($usr['nombre_completo'] . ' (' . $usr['rol'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="space-y-1">
                <label class="block text-[11px] font-semibold text-gray-700">Turno</label>
                <select name="id_turno"
                        class="w-full px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                    <option value="0">Todos</option>
                    <?php foreach ($turnos_lista as $trn): ?>
                        <option value="<?php echo (int)$trn['id_turno']; ?>" <?php echo $filtro_turno === (int)$trn['id_turno'] ? 'selected' : ''; ?>>
                            #<?php echo (int)$trn['id_turno']; ?> - <?php echo htmlspecialchars(formatear_nombre_caja($trn['numero_caja'])); ?> (<?php echo htmlspecialchars($trn['nombre_completo'] ?? 'N/A'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </form>

    <script>
    (function() {
        const formFiltros = document.querySelector('form[method="GET"]');
        if (!formFiltros) return;

        let hiddenPeriodo = formFiltros.querySelector('input[type="hidden"][name="periodo"]');
        if (!hiddenPeriodo) {
            hiddenPeriodo = document.createElement('input');
            hiddenPeriodo.type = 'hidden';
            hiddenPeriodo.name = 'periodo';
            hiddenPeriodo.value = <?php echo json_encode($periodo); ?>;
            formFiltros.appendChild(hiddenPeriodo);
        }

        formFiltros.querySelectorAll('button[type="submit"][name="periodo"]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                hiddenPeriodo.value = btn.value || 'mes';
                if (typeof formFiltros.requestSubmit === 'function') {
                    formFiltros.requestSubmit();
                } else {
                    formFiltros.submit();
                }
            });
        });

        const submitAuto = () => {
            if (typeof formFiltros.requestSubmit === 'function') {
                formFiltros.requestSubmit();
            } else {
                formFiltros.submit();
            }
        };

        formFiltros.querySelectorAll('select').forEach((sel) => {
            sel.addEventListener('change', submitAuto);
        });

        formFiltros.querySelectorAll('input[type="date"]').forEach((inp) => {
            inp.addEventListener('change', () => {
                hiddenPeriodo.value = 'personalizado';
                submitAuto();
            });
        });
    })();
    </script>

    <?php if ($filtro_turno > 0): ?>
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="space-y-1">
            <div class="text-[10px] uppercase tracking-wide text-[#014d4e] font-semibold">Turno Seleccionado</div>
            <div class="text-sm font-semibold text-gray-800">
                Turno #<?php echo (int)$filtro_turno; ?>
                <?php if ($turno_seleccionado_info): ?>
                    — <?php echo htmlspecialchars(formatear_nombre_caja($turno_seleccionado_info['numero_caja'])); ?>
                    <span class="font-normal text-gray-600">(<?php echo htmlspecialchars($turno_seleccionado_info['nombre_completo'] ?? 'Sin responsable'); ?>)</span>
                <?php endif; ?>
            </div>
            <?php if ($turno_seleccionado_info): ?>
            <div class="text-[11px] text-gray-500">
                Inicio: <strong class="text-gray-700"><?php echo htmlspecialchars($turno_seleccionado_info['fecha_inicio'] ?? '-'); ?></strong>
                | Fin: <strong class="text-gray-700"><?php echo htmlspecialchars($turno_seleccionado_info['fecha_fin'] ?? 'En curso'); ?></strong>
                | Estatus: <strong class="text-gray-700"><?php echo htmlspecialchars($turno_seleccionado_info['estatus'] ?? '-'); ?></strong>
            </div>
            <?php endif; ?>
        </div>
        <div class="text-right">
            <div class="text-[11px] font-semibold text-gray-500">Total del Turno</div>
            <div class="text-lg font-bold text-gray-900">$<?php echo number_format($total_general, 2); ?></div>
            <div class="text-[11px] text-gray-500"><?php echo count($movimientos); ?> cobros</div>
        </div>
    </div>
    <?php endif; ?>

    <!-- RESUMEN NUMÉRICO -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md hover:border-[#014d4e]/50">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-gray-500">Ingreso Total</span>
                <img src="icons/ingresos.png" alt="Ingreso Total" class="w-4 h-4 object-contain opacity-75" onerror="this.style.display='none'">
            </div>
            <div class="mt-2 text-lg font-bold text-gray-900">$<?php echo number_format($total_general, 2); ?></div>
            <p class="text-[11px] text-gray-500 mt-1"><?php echo count($movimientos); ?> cobros registrados</p>
        </div>

        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md hover:border-[#014d4e]/50">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-gray-500">Ingreso por Estancias</span>
                <img src="icons/cama.png" alt="Estancias" class="w-4 h-4 object-contain opacity-75" onerror="this.style.display='none'">
            </div>
            <div class="mt-2 text-lg font-bold text-gray-900">$<?php echo number_format($total_estancias, 2); ?></div>
            <p class="text-[11px] text-gray-500 mt-1"><?php echo $count_estancias; ?> cobros de habitación/estancia</p>
        </div>

        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md hover:border-[#014d4e]/50">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-gray-500">Ingreso por Servicios</span>
                <img src="icons/escoba.png" alt="Servicios" class="w-4 h-4 object-contain opacity-75" onerror="this.style.display='none'">
            </div>
            <div class="mt-2 text-lg font-bold text-gray-900">$<?php echo number_format($total_servicios, 2); ?></div>
            <p class="text-[11px] text-gray-500 mt-1"><?php echo $count_servicios; ?> cobros de servicios</p>
        </div>

        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md hover:border-[#014d4e]/50">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-gray-500">Promedio por Cobro</span>
                <img src="icons/usuarios.png" alt="Promedio" class="w-4 h-4 object-contain opacity-75" onerror="this.style.display='none'">
            </div>
            <?php $promedio = count($movimientos) > 0 ? ($total_general / count($movimientos)) : 0; ?>
            <div class="mt-2 text-lg font-bold text-gray-900">$<?php echo number_format($promedio, 2); ?></div>
            <p class="text-[11px] text-gray-500 mt-1">Turnos con cobros: <?php echo count($por_turno); ?></p>
        </div>
    </div>

    <!-- INGRESOS POR TURNO + SUBMENU / FILTRO POR CAJA -->
    <?php
    $resumen_cajas_fijas = [];
    for ($c_i = 1; $c_i <= 5; $c_i++) {
        $c_clave = 'caja_' . $c_i;
        $resumen_cajas_fijas[$c_clave] = [
            'clave' => $c_clave,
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
        if (isset($resumen_cajas_fijas[$c_norm])) {
            $resumen_cajas_fijas[$c_norm]['turnos']++;
            $resumen_cajas_fijas[$c_norm]['cobros'] += (int)$t_d['movs'];
            $resumen_cajas_fijas[$c_norm]['servicios'] += (float)$t_d['servicios'];
            $resumen_cajas_fijas[$c_norm]['estancias'] += (float)$t_d['estancias'];
            $resumen_cajas_fijas[$c_norm]['total'] += (float)$t_d['total'];
        }
    }
    $colspan_turno_vacio = 7 + count($lista_tipos_servicios);
    ?>
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-3">
            <div>
                <h3 class="text-xs md:text-sm font-semibold text-gray-800">1.- Ingresos por Turno</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">Submenú rápido por caja (5 cajas disponibles) y vista consolidada de cada caja.</p>
            </div>
            <!-- Menú desplegable simple en la tabla -->
            <div class="flex flex-wrap items-center gap-2 no-print" id="submenu-cajas-turnos">
                <label for="select-caja-tabla" class="text-[11px] font-semibold text-gray-700">Filtrar caja:</label>
                <select id="select-caja-tabla"
                        class="px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                    <option value="">Todas las cajas</option>
                    <?php for ($c_btn = 1; $c_btn <= 5; $c_btn++): $c_val = 'caja_' . $c_btn; ?>
                        <option value="<?php echo htmlspecialchars($c_val); ?>">Caja <?php echo $c_btn; ?></option>
                    <?php endfor; ?>
                </select>
                <button type="button" id="btn-toggle-resumen-5-cajas" aria-pressed="false"
                        class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm cursor-pointer">
                    Ver las 5 cajas
                </button>
                <button type="button" id="btn-descargar-tabla-turnos"
                        class="btn-esmeralda-reporte px-3 py-1.5 text-xs font-semibold rounded-xl transition-colors shadow-sm cursor-pointer">
                    Descargar
                </button>
            </div>
        </div>

        <!-- Desglose de las 5 cajas -->
        <div id="panel-5-cajas" class="hidden border border-gray-200 rounded-xl bg-gray-50 p-4 space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-gray-800">Resumen de las 5 Cajas</span>
                <span class="text-[11px] text-gray-500">Totales consolidados de Caja 1 a Caja 5</span>
            </div>
            <div class="overflow-x-auto border border-gray-200 rounded-lg bg-white">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px]">
                        <tr>
                            <th class="p-2.5 font-semibold">Caja</th>
                            <th class="p-2.5 font-semibold text-right">Turnos</th>
                            <th class="p-2.5 font-semibold text-right">Cobros</th>
                            <th class="p-2.5 font-semibold text-right">Total servicios</th>
                            <th class="p-2.5 font-semibold text-right">Total Estancias</th>
                            <th class="p-2.5 font-semibold text-right">Total Caja</th>
                        </tr>
                    </thead>
                    <tbody class="text-[11px] divide-y divide-gray-200">
                        <?php foreach ($resumen_cajas_fijas as $rc): ?>
                            <tr class="hover:bg-gray-50/80 transition-colors">
                                <td class="p-2.5 font-semibold text-gray-900"><?php echo htmlspecialchars($rc['nombre']); ?></td>
                                <td class="p-2.5 text-right text-gray-700"><?php echo (int)$rc['turnos']; ?></td>
                                <td class="p-2.5 text-right text-gray-700"><?php echo (int)$rc['cobros']; ?></td>
                                <td class="p-2.5 text-right text-gray-700">$<?php echo number_format($rc['servicios'], 2); ?></td>
                                <td class="p-2.5 text-right text-gray-700">$<?php echo number_format($rc['estancias'], 2); ?></td>
                                <td class="p-2.5 text-right font-semibold text-gray-900">$<?php echo number_format($rc['total'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
            <table id="tabla-ingresos-turno" class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                    <tr>
                        <th class="p-3 font-semibold">Turno</th>
                        <th class="p-3 font-semibold">Caja</th>
                        <th class="p-3 font-semibold">Responsable</th>
                        <th class="p-3 font-semibold text-right">Cobros</th>
                        <?php foreach ($lista_tipos_servicios as $ts_col): ?>
                            <th class="p-3 font-semibold text-right"><?php echo htmlspecialchars($ts_col); ?></th>
                        <?php endforeach; ?>
                        <th class="p-3 font-semibold text-right">Total servicios</th>
                        <th class="p-3 font-semibold text-right">Total Estancias</th>
                        <th class="p-3 font-semibold text-right">Subtotal</th>
                    </tr>
                </thead>
                <?php
                $totales_columna_turno = [
                    'cobros' => 0,
                    'por_tipo_servicio' => [],
                    'servicios' => 0.0,
                    'estancias' => 0.0,
                    'total' => 0.0
                ];
                foreach ($lista_tipos_servicios as $ts_init) {
                    $totales_columna_turno['por_tipo_servicio'][$ts_init] = 0.0;
                }
                foreach ($por_turno as $t_sum) {
                    $totales_columna_turno['cobros'] += (int)$t_sum['movs'];
                    foreach ($lista_tipos_servicios as $ts_c) {
                        $m_ts = isset($t_sum['por_tipo_servicio'][$ts_c]) ? (float)$t_sum['por_tipo_servicio'][$ts_c]['monto'] : 0.0;
                        $totales_columna_turno['por_tipo_servicio'][$ts_c] += $m_ts;
                    }
                    $totales_columna_turno['servicios'] += (float)$t_sum['servicios'];
                    $totales_columna_turno['estancias'] += (float)$t_sum['estancias'];
                    $totales_columna_turno['total'] += (float)$t_sum['total'];
                }
                ?>
                <tbody class="text-[11px] divide-y divide-gray-200">
                    <?php if (empty($por_turno)): ?>
                        <tr><td colspan="<?php echo $colspan_turno_vacio; ?>" class="p-5 text-center text-gray-400">Sin movimientos en este rango.</td></tr>
                    <?php else: ?>
                        <?php foreach ($por_turno as $t_label => $t_data): ?>
                            <?php
                            $turno_visual = ($t_data['id_turno'] > 0)
                                ? ('#' . (int)$t_data['id_turno'])
                                : preg_replace('/^Turno\s+/i', '', (string)$t_label);
                            $caja_visual = formatear_nombre_caja($t_data['caja']);
                            $caja_clave_fila = normalizar_clave_caja($t_data['caja']);
                            ?>
                            <tr class="fila-turno hover:bg-gray-50/80 transition-colors" data-caja="<?php echo htmlspecialchars($caja_clave_fila); ?>">
                                <td class="p-3 font-mono font-semibold text-gray-900"><?php echo htmlspecialchars($turno_visual); ?></td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <span class="inline-block px-2.5 py-0.5 bg-teal-50 text-teal-800 border border-teal-200 font-semibold rounded-md text-[10px]">
                                        <?php echo htmlspecialchars($caja_visual); ?>
                                    </span>
                                </td>
                                <td class="p-3 font-semibold text-gray-800"><?php echo htmlspecialchars($t_data['vendio']); ?></td>
                                <td class="p-3 text-right text-gray-700" data-col-cobros="<?php echo (int)$t_data['movs']; ?>"><?php echo (int)$t_data['movs']; ?></td>
                                <?php foreach ($lista_tipos_servicios as $idx_ts => $ts_col): ?>
                                    <?php
                                    $monto_ts = isset($t_data['por_tipo_servicio'][$ts_col]) ? (float)$t_data['por_tipo_servicio'][$ts_col]['monto'] : 0.0;
                                    ?>
                                    <td class="p-3 text-right text-gray-700 whitespace-nowrap" data-col-ts="<?php echo $idx_ts; ?>" data-monto="<?php echo htmlspecialchars((string)$monto_ts); ?>">$<?php echo number_format($monto_ts, 2); ?></td>
                                <?php endforeach; ?>
                                <td class="p-3 text-right text-gray-700" data-col-servicios="<?php echo htmlspecialchars((string)(float)$t_data['servicios']); ?>">$<?php echo number_format($t_data['servicios'], 2); ?></td>
                                <td class="p-3 text-right text-gray-700" data-col-estancias="<?php echo htmlspecialchars((string)(float)$t_data['estancias']); ?>">$<?php echo number_format($t_data['estancias'], 2); ?></td>
                                <td class="p-3 text-right font-semibold text-gray-900" data-col-total="<?php echo htmlspecialchars((string)(float)$t_data['total']); ?>">$<?php echo number_format($t_data['total'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="fila-subtotal-turnos" class="bg-gray-50 font-semibold text-gray-800">
                            <td colspan="3" class="p-3 text-right">SUBTOTAL:</td>
                            <td id="total-turno-cobros" class="p-3 text-right"><?php echo (int)$totales_columna_turno['cobros']; ?></td>
                            <?php foreach ($lista_tipos_servicios as $idx_ts_tot => $ts_col_tot): ?>
                                <td class="p-3 text-right whitespace-nowrap total-turno-ts" data-ts-index="<?php echo $idx_ts_tot; ?>">
                                    $<?php echo number_format((float)$totales_columna_turno['por_tipo_servicio'][$ts_col_tot], 2); ?>
                                </td>
                            <?php endforeach; ?>
                            <td id="total-turno-servicios" class="p-3 text-right">$<?php echo number_format((float)$totales_columna_turno['servicios'], 2); ?></td>
                            <td id="total-turno-estancias" class="p-3 text-right">$<?php echo number_format((float)$totales_columna_turno['estancias'], 2); ?></td>
                            <td id="total-turno-general" class="p-3 text-right">$<?php echo number_format((float)$totales_columna_turno['total'], 2); ?></td>
                        </tr>
                        <tr id="fila-total-final-turnos" class="bg-gray-100 font-bold text-gray-900">
                            <td colspan="<?php echo max(1, $colspan_turno_vacio - 1); ?>" class="p-3 text-right">TOTAL:</td>
                            <td id="total-final-turnos-valor" class="p-3 text-right">$<?php echo number_format((float)$totales_columna_turno['total'], 2); ?></td>
                        </tr>
                        <tr id="fila-sin-coincidencia-caja" class="hidden">
                            <td colspan="<?php echo $colspan_turno_vacio; ?>" class="p-5 text-center text-gray-400">No hay turnos para la caja seleccionada en este rango.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
    (function() {
        const selectCaja = document.getElementById('select-caja-tabla');
        const filasTurno = document.querySelectorAll('#tabla-ingresos-turno tbody tr.fila-turno');
        const filaSubtotal = document.getElementById('fila-subtotal-turnos');
        const filaTotalFinal = document.getElementById('fila-total-final-turnos');
        const filaVaciaFiltro = document.getElementById('fila-sin-coincidencia-caja');
        const btnToggle5Cajas = document.getElementById('btn-toggle-resumen-5-cajas');
        const panel5Cajas = document.getElementById('panel-5-cajas');

        function formatearMoneda(num) {
            return '$' + Number(num || 0).toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function recalcularFilaTotal(visibles) {
            if (!filaSubtotal) return;
            if (visibles <= 0) {
                filaSubtotal.classList.add('hidden');
                if (filaTotalFinal) filaTotalFinal.classList.add('hidden');
                return;
            }
            filaSubtotal.classList.remove('hidden');
            if (filaTotalFinal) filaTotalFinal.classList.remove('hidden');

            let sumCobros = 0;
            let sumServicios = 0;
            let sumEstancias = 0;
            let sumTotal = 0;
            const sumPorTs = {};

            filasTurno.forEach((fila) => {
                if (fila.classList.contains('hidden')) return;

                const celCobros = fila.querySelector('[data-col-cobros]');
                if (celCobros) sumCobros += parseInt(celCobros.getAttribute('data-col-cobros') || '0', 10) || 0;

                fila.querySelectorAll('[data-col-ts]').forEach((celTs) => {
                    const idx = celTs.getAttribute('data-col-ts');
                    const val = parseFloat(celTs.getAttribute('data-monto') || '0') || 0;
                    sumPorTs[idx] = (sumPorTs[idx] || 0) + val;
                });

                const celSrv = fila.querySelector('[data-col-servicios]');
                if (celSrv) sumServicios += parseFloat(celSrv.getAttribute('data-col-servicios') || '0') || 0;

                const celEst = fila.querySelector('[data-col-estancias]');
                if (celEst) sumEstancias += parseFloat(celEst.getAttribute('data-col-estancias') || '0') || 0;

                const celTot = fila.querySelector('[data-col-total]');
                if (celTot) sumTotal += parseFloat(celTot.getAttribute('data-col-total') || '0') || 0;
            });

            const outCobros = document.getElementById('total-turno-cobros');
            if (outCobros) outCobros.textContent = String(sumCobros);

            document.querySelectorAll('#fila-subtotal-turnos .total-turno-ts').forEach((celOutTs) => {
                const idx = celOutTs.getAttribute('data-ts-index');
                celOutTs.textContent = formatearMoneda(sumPorTs[idx] || 0);
            });

            const outSrv = document.getElementById('total-turno-servicios');
            if (outSrv) outSrv.textContent = formatearMoneda(sumServicios);

            const outEst = document.getElementById('total-turno-estancias');
            if (outEst) outEst.textContent = formatearMoneda(sumEstancias);

            const outTot = document.getElementById('total-turno-general');
            if (outTot) outTot.textContent = formatearMoneda(sumTotal);

            const outTotFinal = document.getElementById('total-final-turnos-valor');
            if (outTotFinal) outTotFinal.textContent = formatearMoneda(sumTotal);
        }

        function aplicarFiltroTablaCaja(cajaSeleccionada) {
            let visibles = 0;
            filasTurno.forEach((fila) => {
                const cajaFila = fila.getAttribute('data-caja') || '';
                if (cajaSeleccionada === '' || cajaFila === cajaSeleccionada) {
                    fila.classList.remove('hidden');
                    visibles++;
                } else {
                    fila.classList.add('hidden');
                }
            });
            recalcularFilaTotal(visibles);
            if (filaVaciaFiltro) {
                filaVaciaFiltro.classList.toggle('hidden', visibles > 0);
            }
        }

        if (selectCaja) {
            selectCaja.addEventListener('change', () => {
                aplicarFiltroTablaCaja(selectCaja.value || '');
            });
        }

        function actualizarEstadoBoton5Cajas(abierto) {
            if (!btnToggle5Cajas) return;
            btnToggle5Cajas.setAttribute('aria-pressed', abierto ? 'true' : 'false');
            btnToggle5Cajas.classList.toggle('bg-emerald-50', abierto);
            btnToggle5Cajas.classList.toggle('text-[#014d4e]', abierto);
            btnToggle5Cajas.classList.toggle('border-[#014d4e]/50', abierto);
            btnToggle5Cajas.classList.toggle('bg-white', !abierto);
            btnToggle5Cajas.classList.toggle('text-gray-700', !abierto);
            btnToggle5Cajas.classList.toggle('border-gray-300', !abierto);
        }

        if (btnToggle5Cajas && panel5Cajas) {
            actualizarEstadoBoton5Cajas(!panel5Cajas.classList.contains('hidden'));
            btnToggle5Cajas.addEventListener('click', () => {
                const seraVisible = panel5Cajas.classList.contains('hidden');
                panel5Cajas.classList.toggle('hidden', !seraVisible);
                actualizarEstadoBoton5Cajas(seraVisible);
            });
        }

        const btnDescargarTabla = document.getElementById('btn-descargar-tabla-turnos');
        if (btnDescargarTabla) {
            btnDescargarTabla.addEventListener('click', () => {
                const params = new URLSearchParams(window.location.search);
                params.set('periodo', <?php echo json_encode($periodo); ?>);
                params.set('fecha_inicio', <?php echo json_encode($fecha_inicio); ?>);
                params.set('fecha_fin', <?php echo json_encode($fecha_fin); ?>);
                params.set('tipo', <?php echo json_encode($filtro_tipo); ?>);
                params.set('metodo_pago', <?php echo json_encode($filtro_metodo); ?>);
                params.set('id_usuario', <?php echo json_encode((string)$filtro_usuario); ?>);
                params.set('id_turno', <?php echo json_encode((string)$filtro_turno); ?>);

                const cajaSelectVal = selectCaja ? (selectCaja.value || '') : '';
                const cajaFormVal = <?php echo json_encode($filtro_caja); ?>;
                const cajaEfectiva = cajaSelectVal !== '' ? cajaSelectVal : cajaFormVal;
                if (cajaEfectiva !== '') {
                    params.set('caja', cajaEfectiva);
                } else {
                    params.delete('caja');
                }

                const urlExport = 'reportes_contador/ingresos_turnos.php?' + params.toString();
                fetch(urlExport, { credentials: 'same-origin' })
                    .then(async (resp) => {
                        const ct = (resp.headers.get('content-type') || '').toLowerCase();
                        const blob = await resp.blob();
                        if (!resp.ok || !ct.includes('application/pdf')) {
                            const txt = await blob.text();
                            throw new Error(txt.trim() || 'No se pudo generar el PDF.');
                        }
                        const disp = resp.headers.get('content-disposition') || '';
                        const matchFn = disp.match(/filename="?([^";]+)"?/i);
                        const fileName = matchFn ? matchFn[1] : 'ingresos_turnos.pdf';
                        const blobUrl = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = blobUrl;
                        a.download = fileName;
                        document.body.appendChild(a);
                        a.click();
                        document.body.removeChild(a);
                        setTimeout(() => URL.revokeObjectURL(blobUrl), 1500);
                    })
                    .catch((err) => {
                        alert('Error al descargar el PDF:\n' + (err && err.message ? err.message : err));
                    });
            });
        }
    })();
    </script>

    <!-- INDICACIONES DE VISTA Y DESCARGA DE 6 TABLAS -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm flex flex-wrap items-center justify-between gap-3 text-xs text-gray-600">
        <div class="space-y-0.5">
            <h3 class="text-xs md:text-sm font-semibold text-gray-800">2.- Resumen General de Ingresos</h3>
            <p class="text-[11px] text-gray-500">Incluye 6 tablas: Ingresos Diarios, Ingresos Semanales, Ingresos Mensuales, Ingresos Anuales, Ingresos de quién Cobró y Ingresos por Método de Pago</p>
        </div>
        <div class="flex items-center gap-2 no-print">
            <button type="button" id="btn-descargar-6-tablas"
                    class="btn-esmeralda-reporte px-3 py-1.5 text-xs font-semibold rounded-xl transition-colors shadow-sm cursor-pointer">
                Descargar
            </button>
        </div>
    </div>

    <script>
    (function() {
        const btnDescargar6 = document.getElementById('btn-descargar-6-tablas');
        if (!btnDescargar6) return;

        btnDescargar6.addEventListener('click', () => {
            const params = new URLSearchParams(window.location.search);
            params.set('periodo', <?php echo json_encode($periodo); ?>);
            params.set('fecha_inicio', <?php echo json_encode($fecha_inicio); ?>);
            params.set('fecha_fin', <?php echo json_encode($fecha_fin); ?>);
            params.set('tipo', <?php echo json_encode($filtro_tipo); ?>);
            params.set('metodo_pago', <?php echo json_encode($filtro_metodo); ?>);
            params.set('id_usuario', <?php echo json_encode((string)$filtro_usuario); ?>);
            params.set('id_turno', <?php echo json_encode((string)$filtro_turno); ?>);

            const cajaFormVal = <?php echo json_encode($filtro_caja); ?>;
            if (cajaFormVal !== '') {
                params.set('caja', cajaFormVal);
            } else {
                params.delete('caja');
            }

            const urlExport = 'reportes_contador/ingresos_generales.php?' + params.toString();
            fetch(urlExport, { credentials: 'same-origin' })
                .then(async (resp) => {
                    const ct = (resp.headers.get('content-type') || '').toLowerCase();
                    const blob = await resp.blob();
                    if (!resp.ok || !ct.includes('application/pdf')) {
                        const txt = await blob.text();
                        throw new Error(txt.trim() || 'No se pudo generar el PDF.');
                    }
                    const disp = resp.headers.get('content-disposition') || '';
                    const matchFn = disp.match(/filename="?([^";]+)"?/i);
                    const fileName = matchFn ? matchFn[1] : 'ingresos_generales.pdf';
                    const blobUrl = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = blobUrl;
                    a.download = fileName;
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    setTimeout(() => URL.revokeObjectURL(blobUrl), 1500);
                })
                .catch((err) => {
                    alert('Error al descargar el PDF:\n' + (err && err.message ? err.message : err));
                });
        });
    })();
    </script>

    <!-- INGRESOS DIARIOS, SEMANALES, MENSUALES Y ANUALES -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Diario -->
        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 text-xs text-gray-600">
            <div class="border-b border-gray-100 pb-3">
                <h3 class="text-xs md:text-sm font-semibold text-gray-800">Ingresos Diarios</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">Muestra el desglose de cobros, estancias, servicios y total acumulado por cada día dentro del rango consultado.</p>
            </div>
            <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                        <tr>
                            <th class="p-3 font-semibold">Día</th>
                            <th class="p-3 font-semibold text-right">Cobros</th>
                            <th class="p-3 font-semibold text-right">Estancias</th>
                            <th class="p-3 font-semibold text-right">Servicios</th>
                            <th class="p-3 font-semibold text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="text-[11px] divide-y divide-gray-200">
                        <?php if (empty($por_dia)): ?>
                            <tr><td colspan="5" class="p-5 text-center text-gray-400">Sin datos.</td></tr>
                        <?php else: ?>
                            <?php foreach ($por_dia as $d => $val): ?>
                                <tr class="hover:bg-gray-50/80 transition-colors">
                                    <td class="p-3 text-gray-800"><?php echo htmlspecialchars($d); ?></td>
                                    <td class="p-3 text-right text-gray-700"><?php echo (int)$val['movs']; ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['estancias'], 2); ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['servicios'], 2); ?></td>
                                    <td class="p-3 text-right font-semibold text-gray-900">$<?php echo number_format($val['total'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Semanal -->
        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 text-xs text-gray-600">
            <div class="border-b border-gray-100 pb-3">
                <h3 class="text-xs md:text-sm font-semibold text-gray-800">Ingresos Semanales</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">Agrupa los cobros, ingresos por estancias, servicios y totales por semana del año.</p>
            </div>
            <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                        <tr>
                            <th class="p-3 font-semibold">Semana</th>
                            <th class="p-3 font-semibold text-right">Cobros</th>
                            <th class="p-3 font-semibold text-right">Estancias</th>
                            <th class="p-3 font-semibold text-right">Servicios</th>
                            <th class="p-3 font-semibold text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="text-[11px] divide-y divide-gray-200">
                        <?php if (empty($por_semana)): ?>
                            <tr><td colspan="5" class="p-5 text-center text-gray-400">Sin datos.</td></tr>
                        <?php else: ?>
                            <?php foreach ($por_semana as $s => $val): ?>
                                <tr class="hover:bg-gray-50/80 transition-colors">
                                    <td class="p-3 text-gray-800 whitespace-nowrap"><?php echo htmlspecialchars($val['rango_fechas'] ?? $s); ?></td>
                                    <td class="p-3 text-right text-gray-700"><?php echo (int)$val['movs']; ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['estancias'], 2); ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['servicios'], 2); ?></td>
                                    <td class="p-3 text-right font-semibold text-gray-900">$<?php echo number_format($val['total'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Mensual -->
        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 text-xs text-gray-600">
            <div class="border-b border-gray-100 pb-3">
                <h3 class="text-xs md:text-sm font-semibold text-gray-800">Ingresos Mensuales</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">Resume la cantidad de cobros, montos de estancias, servicios y total general por cada mes.</p>
            </div>
            <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                        <tr>
                            <th class="p-3 font-semibold">Mes</th>
                            <th class="p-3 font-semibold text-right">Cobros</th>
                            <th class="p-3 font-semibold text-right">Estancias</th>
                            <th class="p-3 font-semibold text-right">Servicios</th>
                            <th class="p-3 font-semibold text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="text-[11px] divide-y divide-gray-200">
                        <?php if (empty($por_mes)): ?>
                            <tr><td colspan="5" class="p-5 text-center text-gray-400">Sin datos.</td></tr>
                        <?php else: ?>
                            <?php foreach ($por_mes as $m_key => $val): ?>
                                <tr class="hover:bg-gray-50/80 transition-colors">
                                    <td class="p-3 text-gray-800"><?php echo htmlspecialchars($m_key); ?></td>
                                    <td class="p-3 text-right text-gray-700"><?php echo (int)$val['movs']; ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['estancias'], 2); ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['servicios'], 2); ?></td>
                                    <td class="p-3 text-right font-semibold text-gray-900">$<?php echo number_format($val['total'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Anual -->
        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 text-xs text-gray-600">
            <div class="border-b border-gray-100 pb-3">
                <h3 class="text-xs md:text-sm font-semibold text-gray-800">Ingresos Anuales</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">Consolida el número de cobros, ingresos de estancias, servicios y total acumulado por cada año registrado.</p>
            </div>
            <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                        <tr>
                            <th class="p-3 font-semibold">Año</th>
                            <th class="p-3 font-semibold text-right">Cobros</th>
                            <th class="p-3 font-semibold text-right">Estancias</th>
                            <th class="p-3 font-semibold text-right">Servicios</th>
                            <th class="p-3 font-semibold text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="text-[11px] divide-y divide-gray-200">
                        <?php if (empty($por_anio)): ?>
                            <tr><td colspan="5" class="p-5 text-center text-gray-400">Sin datos.</td></tr>
                        <?php else: ?>
                            <?php foreach ($por_anio as $a_key => $val): ?>
                                <tr class="hover:bg-gray-50/80 transition-colors">
                                    <td class="p-3 text-gray-800"><?php echo htmlspecialchars($a_key); ?></td>
                                    <td class="p-3 text-right text-gray-700"><?php echo (int)$val['movs']; ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['estancias'], 2); ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['servicios'], 2); ?></td>
                                    <td class="p-3 text-right font-semibold text-gray-900">$<?php echo number_format($val['total'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- DESGLOSE POR QUIÉN COBRÓ / VENDIÓ Y POR MÉTODO DE PAGO -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Por quién cobró -->
        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 text-xs text-gray-600">
            <div class="border-b border-gray-100 pb-3">
                <h3 class="text-xs md:text-sm font-semibold text-gray-800">Ingresos de quién Cobró</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">Detalla cuántas operaciones, estancias, servicios y monto total registró cada responsable según su rol.</p>
            </div>
            <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                        <tr>
                            <th class="p-3 font-semibold">Usuario</th>
                            <th class="p-3 font-semibold">Rol</th>
                            <th class="p-3 font-semibold text-right">Cobros</th>
                            <th class="p-3 font-semibold text-right">Estancias</th>
                            <th class="p-3 font-semibold text-right">Servicios</th>
                            <th class="p-3 font-semibold text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="text-[11px] divide-y divide-gray-200">
                        <?php if (empty($por_usuario)): ?>
                            <tr><td colspan="6" class="p-5 text-center text-gray-400">Sin datos.</td></tr>
                        <?php else: ?>
                            <?php foreach ($por_usuario as $u_nombre => $val): ?>
                                <tr class="hover:bg-gray-50/80 transition-colors">
                                    <td class="p-3 font-semibold text-gray-900"><?php echo htmlspecialchars($u_nombre); ?></td>
                                    <td class="p-3 text-gray-700"><?php echo htmlspecialchars($val['rol']); ?></td>
                                    <td class="p-3 text-right text-gray-700"><?php echo (int)$val['movs']; ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['estancias'], 2); ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['servicios'], 2); ?></td>
                                    <td class="p-3 text-right font-semibold text-gray-900">$<?php echo number_format($val['total'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Por método de pago -->
        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 text-xs text-gray-600">
            <div class="border-b border-gray-100 pb-3">
                <h3 class="text-xs md:text-sm font-semibold text-gray-800">Ingresos por Método de Pago</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">Indica cómo se realizaron los cobros, estancias, servicios y total.</p>
            </div>
            <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                        <tr>
                            <th class="p-3 font-semibold">Método de Pago</th>
                            <th class="p-3 font-semibold text-right">Cobros</th>
                            <th class="p-3 font-semibold text-right">Estancias</th>
                            <th class="p-3 font-semibold text-right">Servicios</th>
                            <th class="p-3 font-semibold text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="text-[11px] divide-y divide-gray-200">
                        <?php if (empty($por_metodo)): ?>
                            <tr><td colspan="5" class="p-5 text-center text-gray-400">Sin datos.</td></tr>
                        <?php else: ?>
                            <?php foreach ($por_metodo as $mp_nombre => $val): ?>
                                <tr class="hover:bg-gray-50/80 transition-colors">
                                    <td class="p-3 font-semibold text-gray-900"><?php echo htmlspecialchars($mp_nombre); ?></td>
                                    <td class="p-3 text-right text-gray-700"><?php echo (int)$val['movs']; ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['estancias'], 2); ?></td>
                                    <td class="p-3 text-right text-gray-700">$<?php echo number_format($val['servicios'], 2); ?></td>
                                    <td class="p-3 text-right font-semibold text-gray-900">$<?php echo number_format($val['total'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- INDICACIONES DE VISTA Y DESCARGA DE SERVICIOS Y DETALLE DE MOVIMIENTOS -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm flex flex-wrap items-center justify-between gap-3 text-xs text-gray-600">
        <div class="space-y-0.5">
            <h3 class="text-xs md:text-sm font-semibold text-gray-800">3.- Desglose de Servicios y Detalle de Movimientos</h3>
            <p class="text-[11px] text-gray-500">Incluye 2 tablas: Desglose por Servicio Cobrado y Detalle de Movimientos</p>
        </div>
        <div class="flex items-center gap-2 no-print">
            <button type="button" id="btn-descargar-servicios-movimientos"
                    class="btn-esmeralda-reporte px-3 py-1.5 text-xs font-semibold rounded-xl transition-colors shadow-sm cursor-pointer">
                Descargar
            </button>
        </div>
    </div>

    <script>
    (function() {
        const btnDescargarSrvMov = document.getElementById('btn-descargar-servicios-movimientos');
        if (!btnDescargarSrvMov) return;

        btnDescargarSrvMov.addEventListener('click', () => {
            const params = new URLSearchParams(window.location.search);
            params.set('periodo', <?php echo json_encode($periodo); ?>);
            params.set('fecha_inicio', <?php echo json_encode($fecha_inicio); ?>);
            params.set('fecha_fin', <?php echo json_encode($fecha_fin); ?>);
            params.set('tipo', <?php echo json_encode($filtro_tipo); ?>);
            params.set('metodo_pago', <?php echo json_encode($filtro_metodo); ?>);
            params.set('id_usuario', <?php echo json_encode((string)$filtro_usuario); ?>);
            params.set('id_turno', <?php echo json_encode((string)$filtro_turno); ?>);

            const cajaFormVal = <?php echo json_encode($filtro_caja); ?>;
            if (cajaFormVal !== '') {
                params.set('caja', cajaFormVal);
            } else {
                params.delete('caja');
            }

            const urlExport = 'reportes_contador/detalles_ingresos.php?' + params.toString();
            fetch(urlExport, { credentials: 'same-origin' })
                .then(async (resp) => {
                    const ct = (resp.headers.get('content-type') || '').toLowerCase();
                    const blob = await resp.blob();
                    if (!resp.ok || !ct.includes('application/pdf')) {
                        const txt = await blob.text();
                        throw new Error(txt.trim() || 'No se pudo generar el PDF.');
                    }
                    const disp = resp.headers.get('content-disposition') || '';
                    const matchFn = disp.match(/filename="?([^";]+)"?/i);
                    const fileName = matchFn ? matchFn[1] : 'desglose_servicios_y_movimientos.pdf';
                    const blobUrl = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = blobUrl;
                    a.download = fileName;
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    setTimeout(() => URL.revokeObjectURL(blobUrl), 1500);
                })
                .catch((err) => {
                    alert('Error al descargar el PDF:\n' + (err && err.message ? err.message : err));
                });
        });
    })();
    </script>

    <!-- SERVICIOS MÁS COBRADOS -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 text-xs text-gray-600">
        <div class="border-b border-gray-100 pb-3">
            <h3 class="text-xs md:text-sm font-semibold text-gray-800">Desglose por Servicio Cobrado</h3>
            <p class="text-[11px] text-gray-500 mt-0.5">Muestra cada servicio vendido en el rango seleccionado, la cantidad de veces que se cobró y el monto total acumulado por servicio.</p>
        </div>
        <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                    <tr>
                        <th class="p-3 font-semibold">Servicio</th>
                        <th class="p-3 font-semibold text-right">Veces Cobrado</th>
                        <th class="p-3 font-semibold text-right">Total Cobrado</th>
                    </tr>
                </thead>
                <tbody class="text-[11px] divide-y divide-gray-200">
                    <?php if (empty($por_servicio_detalle)): ?>
                        <tr><td colspan="3" class="p-5 text-center text-gray-400">Sin cobros de servicios en este rango.</td></tr>
                    <?php else: ?>
                        <?php foreach ($por_servicio_detalle as $srv_desc => $s_val): ?>
                            <tr class="hover:bg-gray-50/80 transition-colors">
                                <td class="p-3 text-gray-800"><?php echo htmlspecialchars($srv_desc); ?></td>
                                <td class="p-3 text-right text-gray-700"><?php echo (int)$s_val['cantidad']; ?></td>
                                <td class="p-3 text-right font-semibold text-gray-900">$<?php echo number_format($s_val['total'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- DETALLE COMPLETO DE MOVIMIENTOS -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 text-xs text-gray-600">
        <div class="border-b border-gray-100 pb-3">
            <h3 class="text-xs md:text-sm font-semibold text-gray-800">Detalle de Movimientos</h3>
            <p class="text-[11px] text-gray-500 mt-0.5">Registra el historial individual de cada cobro realizado, detallando fecha y hora, tipo, concepto, huésped, habitación, responsable, turno, método de pago y monto.</p>
        </div>
        <div class="tabla-reporte-scroll border border-gray-200 rounded-lg">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                    <tr>
                        <th class="p-3 font-semibold">Fecha y Hora</th>
                        <th class="p-3 font-semibold">Tipo</th>
                        <th class="p-3 font-semibold">Qué se cobró</th>
                        <th class="p-3 font-semibold">Huésped</th>
                        <th class="p-3 font-semibold">Habitación</th>
                        <th class="p-3 font-semibold">Quién Cobró</th>
                        <th class="p-3 font-semibold">Turno</th>
                        <th class="p-3 font-semibold">Método de Pago</th>
                        <th class="p-3 font-semibold text-right">Monto</th>
                    </tr>
                </thead>
                <tbody class="text-[11px] divide-y divide-gray-200">
                    <?php if (empty($movimientos)): ?>
                        <tr><td colspan="9" class="p-5 text-center text-gray-400">No hay cobros registrados con los filtros seleccionados.</td></tr>
                    <?php else: ?>
                        <?php foreach ($movimientos as $mov): ?>
                            <?php
                                $badge_tipo = ($mov['origen_tipo'] === 'Estancia')
                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                    : 'bg-blue-50 text-blue-800 border-blue-200';
                            ?>
                            <tr class="hover:bg-gray-50/80 transition-colors">
                                <td class="p-3 text-gray-700 whitespace-nowrap"><?php echo htmlspecialchars($mov['fecha_pago']); ?></td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <span class="inline-block px-2.5 py-0.5 border font-semibold rounded-md text-[10px] <?php echo $badge_tipo; ?>">
                                        <?php echo htmlspecialchars($mov['origen_tipo']); ?>
                                    </span>
                                </td>
                                <td class="p-3 text-gray-800"><?php echo htmlspecialchars($mov['detalle_concepto']); ?></td>
                                <td class="p-3 text-gray-800">
                                    <?php
                                    $h_txt = trim((string)$mov['huesped_nombre']);
                                    echo htmlspecialchars($h_txt !== '' ? $h_txt : '-');
                                    ?>
                                </td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <?php if (!empty($mov['numero_habitacion'])): ?>
                                        <span class="inline-block px-2.5 py-0.5 bg-teal-50 text-teal-800 border border-teal-200 font-semibold rounded-md text-[10px]">
                                            Hab. <?php echo htmlspecialchars((string)$mov['numero_habitacion']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-gray-400">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3 text-gray-800">
                                    <?php echo htmlspecialchars($mov['vendio_nombre'] ?: ('Usuario #' . $mov['id_usuario'])); ?>
                                    <?php if (!empty($mov['vendio_rol'])): ?>
                                        <span class="text-[10px] text-gray-500">(<?php echo htmlspecialchars($mov['vendio_rol']); ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3 text-gray-700 whitespace-nowrap">
                                    <?php
                                    $caja_turno_fmt = !empty($mov['numero_caja']) ? formatear_nombre_caja($mov['numero_caja']) : '';
                                    echo !empty($mov['id_turno'])
                                        ? ('#' . (int)$mov['id_turno'] . ($caja_turno_fmt !== '' && $caja_turno_fmt !== '-' ? ' - ' . $caja_turno_fmt : ''))
                                        : 'Sin turno';
                                    ?>
                                </td>
                                <td class="p-3 text-gray-700"><?php echo htmlspecialchars($mov['metodo_pago']); ?></td>
                                <td class="p-3 text-right font-semibold text-gray-900 whitespace-nowrap">$<?php echo number_format((float)$mov['monto'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="bg-gray-100 font-bold text-gray-900">
                            <td colspan="8" class="p-3 text-right">TOTAL DEL PERIODO:</td>
                            <td class="p-3 text-right whitespace-nowrap">$<?php echo number_format($total_general, 2); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

</main>
</div>


<script>
(function() {
    function esCampoEditable(el) {
        if (!el || !el.closest) return false;
        return Boolean(el.closest('input, select, textarea, [contenteditable="true"]'));
    }

    document.addEventListener('selectstart', function(e) {
        if (!esCampoEditable(e.target)) {
            e.preventDefault();
        }
    }, true);

    document.addEventListener('dragstart', function(e) {
        if (!esCampoEditable(e.target)) {
            e.preventDefault();
        }
    }, true);

    document.addEventListener('mousedown', function(e) {
        if (e.button === 0 && e.detail > 1 && !esCampoEditable(e.target)) {
            e.preventDefault();
        }
    }, true);
})();
</script>
</body>
</html>