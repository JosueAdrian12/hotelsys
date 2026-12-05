<?php
// 1. Iniciar sesión y validar autenticación
session_start();

if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

require_once 'config/conexion.php';

// Si se solicita regresar explícitamente a la vista anterior
if (isset($_GET['volver']) && $_GET['volver'] === '1') {
    $destino = $_SESSION['url_anterior_incidencias'] ?? '';
    unset($_SESSION['url_anterior_incidencias']);
    if (!empty($destino)) {
        header("Location: " . $destino);
        exit;
    }
    header("Location: incidencias.php");
    exit;
}

// Detectar si viene desde otra página interna (ej. habitaciones.php -> incidencias.php)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $hostActual = $_SERVER['HTTP_HOST'] ?? '';
    $esUrlValida = false;
    $rutaDestino = '';

    if (!empty($referer)) {
        $partesUrl = parse_url($referer);
        $hostReferer = $partesUrl['host'] ?? '';
        $rutaReferer = $partesUrl['path'] ?? '';
        $queryReferer = isset($partesUrl['query']) ? ('?' . $partesUrl['query']) : '';

        // Verificar mismo host y que no sea incidencias.php ni index.php
        if (($hostReferer === '' || $hostReferer === $hostActual || strpos($hostActual, $hostReferer) !== false || strpos($hostReferer, explode(':', $hostActual)[0]) !== false)
            && !empty($rutaReferer)
            && basename($rutaReferer) !== 'incidencias.php'
            && basename($rutaReferer) !== 'index.php') {
            $esUrlValida = true;
            $rutaDestino = basename($rutaReferer) . $queryReferer;
        }
    }

    if ($esUrlValida && !empty($rutaDestino)) {
        $_SESSION['url_anterior_incidencias'] = $rutaDestino;
    } else {
        // Si entró directo o desde la misma página, no mostrar botón de regresar
        unset($_SESSION['url_anterior_incidencias']);
    }
}

$mostrar_boton_regresar = !empty($_SESSION['url_anterior_incidencias']);

// RECUPERAR MENSAJE FLASH DE LA SESIÓN (SI EXISTE) Y LIMPIARLO
$mensaje = $_SESSION['mensaje'] ?? '';
$tipo_mensaje = $_SESSION['tipo_mensaje'] ?? '';
unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);

// 2. Procesar formulario si se envía una nueva incidencia o cambio de estatus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';

    if ($accion === 'crear') {
        $id_habitacion = $_POST['id_habitacion'] ?? null;
        $id_camarista  = $_POST['id_camarista'] ?? null;
        $descripcion   = trim($_POST['descripcion'] ?? '');

        if (!empty($id_habitacion) && !empty($descripcion) && !empty($id_camarista)) {
            try {
                $pdo->beginTransaction();

                // VALIDACIÓN DE SEGURIDAD: Verificar estatus y número de tareas activas del camarista (máximo 5)
                $stmt_check_c = $pdo->prepare("SELECT estatus, (SELECT COUNT(*) FROM incidencias i WHERE i.id_camarista = camaristas.id_camarista AND i.estatus != 'Atendido') as tareas_activas FROM camaristas WHERE id_camarista = :id_camarista");
                $stmt_check_c->execute(['id_camarista' => $id_camarista]);
                $datos_camarista = $stmt_check_c->fetch();

                if (!$datos_camarista) {
                    throw new Exception("El camarista seleccionado no existe.");
                }

                $tareas_activas_actuales = intval($datos_camarista['tareas_activas'] ?? 0);

                if ($tareas_activas_actuales >= 5) {
                    throw new Exception("El camarista seleccionado ya ha alcanzado el límite máximo de 5 tareas activas.");
                }

                if (strtolower($datos_camarista['estatus']) === 'no_disponible') {
                    throw new Exception("El camarista seleccionado se encuentra no disponible (fuera de turno).");
                }

                // A. Registrar la incidencia como Pendiente por defecto
                $sql = "INSERT INTO incidencias (id_habitacion, id_camarista, descripcion, estatus, fecha_reporte) 
                        VALUES (:id_habitacion, :id_camarista, :descripcion, 'Pendiente', NOW())";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'id_habitacion' => $id_habitacion,
                    'id_camarista'  => $id_camarista,
                    'descripcion'   => $descripcion
                ]);

                // B. Marcar al camarista como activo (ocupado) si con esta asignación alcanza o supera las 5 tareas
                $nuevo_total_activas = $tareas_activas_actuales + 1;
                if ($nuevo_total_activas >= 5) {
                    $sql_camarista = "UPDATE camaristas SET estatus = 'activo' WHERE id_camarista = :id_camarista";
                    $stmt_camarista = $pdo->prepare($sql_camarista);
                    $stmt_camarista->execute(['id_camarista' => $id_camarista]);
                }

                $pdo->commit();

                $_SESSION['mensaje'] = "Tarea asignada correctamente";
                $_SESSION['tipo_mensaje'] = "exito";

            } catch (Exception $e) {
                $pdo->rollBack();
                $_SESSION['mensaje'] = "Error al registrar la incidencia: " . $e->getMessage();
                $_SESSION['tipo_mensaje'] = "error";
            }
        } else {
            $_SESSION['mensaje'] = "Por favor, selecciona una habitación, completa la descripción y elige un camarista.";
            $_SESSION['tipo_mensaje'] = "error";
        }
    } elseif ($accion === 'actualizar_estatus') {
        $id_incidencia = $_POST['id_incidencia'] ?? null;
        $nuevo_estatus = $_POST['nuevo_estatus'] ?? 'Pendiente';

        if ($id_incidencia) {
            try {
                $pdo->beginTransaction();

                // A. Obtener el id_camarista asignado a esta incidencia
                $stmt_get = $pdo->prepare("SELECT id_camarista FROM incidencias WHERE id_incidencia = :id_incidencia");
                $stmt_get->execute(['id_incidencia' => $id_incidencia]);
                $incidencia_actual = $stmt_get->fetch();
                $id_camarista = $incidencia_actual ? $incidencia_actual['id_camarista'] : null;

                // B. Actualizar el estatus de la incidencia
                $sql_up = "UPDATE incidencias SET estatus = :estatus WHERE id_incidencia = :id_incidencia";
                $stmt_up = $pdo->prepare($sql_up);
                $stmt_up->execute([
                    'estatus'       => $nuevo_estatus,
                    'id_incidencia' => $id_incidencia
                ]);

                // C. Gestionar el estatus del camarista según las tareas activas restantes
                if ($id_camarista) {
                    if ($nuevo_estatus === 'Atendido') {
                        // Contar cuántas tareas activas le quedan al camarista
                        $stmt_act = $pdo->prepare("SELECT COUNT(*) as activas FROM incidencias WHERE id_camarista = :id_camarista AND estatus != 'Atendido'");
                        $stmt_act->execute(['id_camarista' => $id_camarista]);
                        $res_act = $stmt_act->fetch();
                        $activas_restantes = $res_act ? intval($res_act['activas']) : 0;

                        // Si baja de 5 tareas activas, vuelve a estar disponible (descanso)
                        if ($activas_restantes < 5) {
                            $sql_liberar = "UPDATE camaristas SET estatus = 'descanso' WHERE id_camarista = :id_camarista";
                            $stmt_liberar = $pdo->prepare($sql_liberar);
                            $stmt_liberar->execute(['id_camarista' => $id_camarista]);
                        }
                    } else {
                        // Verificar si tiene 5 o más tareas activas para mantenerlo como ocupado (activo)
                        $stmt_act = $pdo->prepare("SELECT COUNT(*) as activas FROM incidencias WHERE id_camarista = :id_camarista AND estatus != 'Atendido'");
                        $stmt_act->execute(['id_camarista' => $id_camarista]);
                        $res_act = $stmt_act->fetch();
                        $activas_total = $res_act ? intval($res_act['activas']) : 0;

                        if ($activas_total >= 5) {
                            $sql_estatus_c = "UPDATE camaristas SET estatus = 'activo' WHERE id_camarista = :id_camarista";
                            $stmt_ec = $pdo->prepare($sql_estatus_c);
                            $stmt_ec->execute(['id_camarista' => $id_camarista]);
                        }
                    }
                }

                $pdo->commit();

                $_SESSION['mensaje'] = "estatus actualizado con éxito";
                $_SESSION['tipo_mensaje'] = "exito";
            } catch (Exception $e) {
                $pdo->rollBack();
                $_SESSION['mensaje'] = "Error al actualizar el estatus";
                $_SESSION['tipo_mensaje'] = "error";
            }
        } else {
            $_SESSION['mensaje'] = "Error al actualizar el estatus";
            $_SESSION['tipo_mensaje'] = "error";
        }
    } elseif ($accion === 'eliminar_lote') {
        $cantidad = intval($_POST['cantidad'] ?? 50);
        if ($cantidad === 50 || $cantidad === 100) {
            try {
                $sql_del = "DELETE FROM incidencias ORDER BY fecha_reporte DESC LIMIT " . $cantidad;
                $pdo->exec($sql_del);

                $_SESSION['mensaje'] = "Se han eliminado los últimos " . $cantidad . " registros correctamente.";
                $_SESSION['tipo_mensaje'] = "exito";
            } catch (Exception $e) {
                $_SESSION['mensaje'] = "Error al eliminar los registros: " . $e->getMessage();
                $_SESSION['tipo_mensaje'] = "error";
            }
        }
    } elseif ($accion === 'eliminar_todo') {
        try {
            $pdo->exec("DELETE FROM incidencias");
            $_SESSION['mensaje'] = "Se ha vaciado toda la tabla de incidencias correctamente.";
            $_SESSION['tipo_mensaje'] = "exito";
        } catch (Exception $e) {
            $_SESSION['mensaje'] = "Error al vaciar la tabla: " . $e->getMessage();
            $_SESSION['tipo_mensaje'] = "error";
        }
    }

    // PRG: Redirección para limpiar el POST
    header("Location: incidencias.php");
    exit;
}

// 3. Obtener habitaciones junto con su estatus, huésped y último comentario de camarista
$habitaciones = [];
try {
    $stmt_hab = $pdo->query("SELECT h.id_habitacion,
                                    h.numero_habitacion,
                                    h.tipo_habitacion,
                                    h.estatus,
                                    (SELECT i.comentario_camarista
                                     FROM incidencias i
                                     WHERE i.id_habitacion = h.id_habitacion
                                       AND i.comentario_camarista IS NOT NULL
                                       AND TRIM(i.comentario_camarista) != ''
                                     ORDER BY i.fecha_reporte DESC, i.id_incidencia DESC
                                     LIMIT 1) AS comentario_camarista,
                                    COALESCE(
                                        (SELECT NULLIF(TRIM(CONCAT_WS(' ', hu.nombre, hu.apellido_p, hu.apellido_m)), '')
                                         FROM estancias e
                                         INNER JOIN huesped hu ON hu.id_huesped = e.id_huesped
                                         WHERE e.id_habitacion = h.id_habitacion
                                           AND LOWER(COALESCE(e.estatus_estancia, '')) NOT IN ('finalizada', 'finalizado', 'cancelada', 'cancelado', 'cerrada')
                                         ORDER BY e.id_estancia DESC
                                         LIMIT 1),
                                        (SELECT NULLIF(TRIM(CONCAT_WS(' ', hu.nombre, hu.apellido_p, hu.apellido_m)), '')
                                         FROM huesped hu
                                         WHERE hu.id_huesped = h.id_huesped
                                         LIMIT 1),
                                        'Sin huésped'
                                    ) AS nombre_huesped
                             FROM habitaciones h
                             ORDER BY h.numero_habitacion ASC");
    $habitaciones = $stmt_hab->fetchAll();
} catch (Exception $e) {
    $stmt_hab = $pdo->query("SELECT h.id_habitacion,
                                    h.numero_habitacion,
                                    h.tipo_habitacion,
                                    h.estatus,
                                    (SELECT i.comentario_camarista
                                     FROM incidencias i
                                     WHERE i.id_habitacion = h.id_habitacion
                                       AND i.comentario_camarista IS NOT NULL
                                       AND TRIM(i.comentario_camarista) != ''
                                     ORDER BY i.fecha_reporte DESC, i.id_incidencia DESC
                                     LIMIT 1) AS comentario_camarista,
                                    COALESCE(
                                        (SELECT NULLIF(TRIM(CONCAT_WS(' ', hu.nombre, hu.apellido_p, hu.apellido_m)), '')
                                         FROM huesped hu
                                         WHERE hu.id_huesped = h.id_huesped
                                         LIMIT 1),
                                        'Sin huésped'
                                    ) AS nombre_huesped
                             FROM habitaciones h
                             ORDER BY h.numero_habitacion ASC");
    $habitaciones = $stmt_hab->fetchAll();
}

// Habitaciones pendientes de limpieza / sucias y de mantenimiento sin tarea activa asignada
$stmt_limpieza = $pdo->query("SELECT h.id_habitacion,
                                      h.numero_habitacion,
                                      h.tipo_habitacion,
                                      h.estatus,
                                      (SELECT i.comentario_camarista
                                       FROM incidencias i
                                       WHERE i.id_habitacion = h.id_habitacion
                                         AND i.comentario_camarista IS NOT NULL
                                         AND TRIM(i.comentario_camarista) != ''
                                       ORDER BY i.fecha_reporte DESC, i.id_incidencia DESC
                                       LIMIT 1) AS comentario_camarista
                              FROM habitaciones h 
                              WHERE LOWER(h.estatus) IN ('limpieza', 'sucia')
                                AND NOT EXISTS (
                                    SELECT 1
                                    FROM incidencias i
                                    WHERE i.id_habitacion = h.id_habitacion
                                      AND LOWER(COALESCE(i.estatus, '')) != 'atendido'
                                )
                              ORDER BY h.numero_habitacion ASC");
$habitaciones_limpieza = $stmt_limpieza->fetchAll();

$stmt_mantenimiento = $pdo->query("SELECT h.id_habitacion,
                                            h.numero_habitacion,
                                            h.tipo_habitacion,
                                            h.estatus,
                                            (SELECT i.comentario_camarista
                                             FROM incidencias i
                                             WHERE i.id_habitacion = h.id_habitacion
                                               AND i.comentario_camarista IS NOT NULL
                                               AND TRIM(i.comentario_camarista) != ''
                                             ORDER BY i.fecha_reporte DESC, i.id_incidencia DESC
                                             LIMIT 1) AS comentario_camarista
                                     FROM habitaciones h 
                                     WHERE LOWER(h.estatus) = 'mantenimiento'
                                       AND NOT EXISTS (
                                           SELECT 1
                                           FROM incidencias i
                                           WHERE i.id_habitacion = h.id_habitacion
                                             AND LOWER(COALESCE(i.estatus, '')) != 'atendido'
                                       )
                                     ORDER BY h.numero_habitacion ASC");
$habitaciones_mantenimiento = $stmt_mantenimiento->fetchAll();

// Obtener camaristas junto con el conteo de sus tareas activas (no atendidas)
$stmt_camaristas = $pdo->query("SELECT c.id_camarista, c.nombre_completo, c.estatus,
                                       (SELECT COUNT(*) FROM incidencias i WHERE i.id_camarista = c.id_camarista AND i.estatus != 'Atendido') as tareas_activas
                                FROM camaristas c 
                                ORDER BY c.nombre_completo ASC");
$lista_camaristas = $stmt_camaristas->fetchAll();

// 4. Listado de incidencias
$stmt_incidencias = $pdo->query("SELECT i.*, 
                               h.numero_habitacion, 
                               c.nombre_completo as camarista_asignado,
                               c.estatus as estatus_camarista
                               FROM incidencias i
                               LEFT JOIN habitaciones h ON i.id_habitacion = h.id_habitacion
                               LEFT JOIN camaristas c ON i.id_camarista = c.id_camarista
                               ORDER BY i.fecha_reporte DESC LIMIT 50");
$lista_incidencias = $stmt_incidencias->fetchAll();

include 'includes/header.php';
?>

<style>
    body,
    body * {
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
        -webkit-touch-callout: none;
    }

    input,
    textarea,
    select,
    [contenteditable="true"] {
        -webkit-user-select: text;
        -moz-user-select: text;
        -ms-user-select: text;
        user-select: text;
    }

    .ventana-modal {
        filter: none !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
        transform: none;
        box-sizing: border-box;
        max-height: calc(100vh - 1.5rem);
        display: flex;
        flex-direction: column;
    }

    .ventana-modal.modal-tamano-sm {
        width: min(24rem, calc(100vw - 1.5rem));
    }

    .ventana-modal.modal-tamano-md {
        width: min(28rem, calc(100vw - 1.5rem));
    }

    .ventana-modal.modal-tamano-xl {
        width: min(36rem, calc(100vw - 1.5rem));
    }

    .ventana-modal.modal-tamano-4xl {
        width: min(56rem, calc(100vw - 1.5rem));
    }

    .btn-esmeralda-modal {
        background-color: #014d4e;
        color: #ffffff;
    }
    .btn-esmeralda-modal:hover:not(:disabled) {
        background-color: #013a3b;
    }
    .btn-esmeralda-modal:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    .grid-asignar-65-35 {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
        align-items: stretch;
    }
    @media (min-width: 768px) {
        .grid-asignar-65-35 {
            grid-template-columns: 65fr 35fr;
            gap: 1.25rem;
            align-items: start;
        }
    }

    .tabla-camaristas-scroll {
        height: 11.5rem;
    }
    @media (min-width: 768px) {
        .tabla-camaristas-scroll {
            height: 18rem;
        }
    }

    .tabla-incidencias-scroll {
        max-height: 33.5rem;
        overflow-y: auto;
        overflow-x: auto;
    }

    .panel-mitad-50-50 {
        display: flex;
        flex-direction: column;
        gap: 0.625rem;
    }
    @media (min-width: 768px) {
        .panel-mitad-50-50 {
            height: 328px;
            gap: 0.5rem;
        }
    }

    .bloque-mitad-50 {
        display: flex;
        flex-direction: column;
        min-height: 0;
    }
    @media (min-width: 768px) {
        .bloque-mitad-50 {
            flex: 1 1 50%;
        }
    }

    .textarea-mitad-50 {
        height: 5.5rem;
    }
    @media (min-width: 768px) {
        .textarea-mitad-50 {
            height: auto;
            flex: 1 1 0%;
            min-height: 0;
        }
    }

    .comentario-camarista-box {
        height: 5.5rem;
        overflow-y: auto;
    }
    @media (min-width: 768px) {
        .comentario-camarista-box {
            height: auto;
            flex: 1 1 0%;
            min-height: 0;
        }
    }

    @keyframes modalFadeIn {
        0% {
            opacity: 0;
        }
        100% {
            opacity: 1;
        }
    }
    .animate-modal-open {
        animation: modalFadeIn 0.16s ease-out forwards;
    }

    @keyframes fadeInOut4s {
        0% { opacity: 0; transform: translateY(-20px); }
        10% { opacity: 1; transform: translateY(0); }
        90% { opacity: 1; transform: translateY(0); }
        100% { opacity: 0; transform: translateY(-20px); }
    }
    .animate-toast-4s {
        animation: fadeInOut4s 4s ease-in-out forwards;
    }
</style>

<!-- CONTENEDOR PARA NOTIFICACIONES FLOTANTES (TOASTS) -->
<div id="contenedorNotificaciones" class="fixed top-5 right-5 z-[9999] flex flex-col gap-2 pointer-events-none"></div>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

    <!-- Encabezado y botones de acción -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Reporta Incidencia y Asigna Tarea a Camaristas</h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Gestiona el registro de incidencias y asigna tareas de limpieza y mantenimiento a camaristas disponibles.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="empleados.php" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                <img src="icons/usuarios.png" alt="Empleados" class="w-3.5 h-3.5 object-contain">
                <span>Empleados</span>
            </a>

            <a href="habitaciones.php" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                <img src="icons/cama.png" alt="Habitaciones" class="w-3.5 h-3.5 object-contain">
                <span>Habitaciones</span>
            </a>

            <?php if ($mostrar_boton_regresar): ?>
                <a href="incidencias.php?volver=1" class="btn-esmeralda-modal px-3 py-1.5 text-xs font-semibold rounded-xl transition-colors shadow-sm flex items-center gap-2">
                    <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                    <span>Regresar</span>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Contenedor dividido 50% y 50%: Reporte de incidencia y Habitaciones Sucias/Mantenimiento -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Mitad izquierda (50%): Reportar incidencia -->
        <div role="button" tabindex="0" onclick="abrirModalReportarIncidencia()"
             onkeydown="if(event.key === 'Enter' || event.key === ' ') { event.preventDefault(); abrirModalReportarIncidencia(); }"
             class="group bg-white border border-gray-200 rounded-xl p-5 shadow-sm flex items-center justify-between gap-4 text-xs text-gray-600 cursor-pointer select-none transition-all duration-200 hover:-translate-y-1 hover:shadow-md hover:border-[#014d4e]/50 hover:bg-emerald-50/20">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <img src="icons/escoba.png" alt="Reportar incidencia" class="w-4 h-4 object-contain transition-transform duration-200 group-hover:scale-110">
                    <h3 class="text-xs md:text-sm font-semibold text-gray-800 group-hover:text-[#014d4e] transition-colors">Reportar nueva incidencia</h3>
                </div>
                <p class="text-[11px] text-gray-500">Haz clic aquí para reportar la incidencia y asignar tareas a camaristas.</p>
            </div>
            <span class="text-gray-400 group-hover:text-[#014d4e] group-hover:translate-x-1 transition-all duration-200 text-base font-bold shrink-0">&rsaquo;</span>
        </div>

        <!-- Mitad derecha (50%): Habitaciones Sucias/Mantenimiento (paso 1 del flujo en modal) -->
        <div role="button" tabindex="0" onclick="abrirModalHabitacionesPendientes()"
             onkeydown="if(event.key === 'Enter' || event.key === ' ') { event.preventDefault(); abrirModalHabitacionesPendientes(); }"
             class="group bg-white border border-gray-200 rounded-xl p-5 shadow-sm flex items-center justify-between gap-4 text-xs text-gray-600 cursor-pointer select-none transition-all duration-200 hover:-translate-y-1 hover:shadow-md hover:border-[#014d4e]/50 hover:bg-emerald-50/20">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <img src="icons/cama.png" alt="Habitaciones Sucias/Mantenimiento" class="w-4 h-4 object-contain transition-transform duration-200 group-hover:scale-110">
                    <h3 class="text-xs md:text-sm font-semibold text-gray-800 group-hover:text-[#014d4e] transition-colors">Habitaciones Sucias/Mantenimiento</h3>
                </div>
                <p class="text-[11px] text-gray-500">Haz clic aquí para ver las habitaciones que requieren limpieza y mantenimiento.</p>
            </div>
            <span class="text-gray-400 group-hover:text-[#014d4e] group-hover:translate-x-1 transition-all duration-200 text-base font-bold shrink-0">&rsaquo;</span>
        </div>
    </div>

    <!-- Tarjeta: Listado de Incidencias -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
            <span class="text-xs md:text-sm font-semibold text-gray-800">Historial y Estado de Incidencias</span>

            <div class="flex flex-wrap items-center gap-2">
                <div class="relative flex items-center">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                    </span>
                    <input type="text" id="buscador_incidencia_id" placeholder="Buscar..."
                           class="w-36 sm:w-44 pl-8 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                </div>

                <form action="incidencias.php" method="POST" class="form-eliminar-masivo inline-flex"
                      data-titulo="Vaciar Toda la Tabla"
                      data-mensaje="¿Estás seguro de que deseas vaciar toda la tabla de incidencias? Esta acción no se puede deshacer.">
                    <input type="hidden" name="accion" value="eliminar_todo">
                    <button type="submit" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                        <span>Vaciar Toda la Tabla</span>
                    </button>
                </form>
            </div>
        </div>

        <div class="tabla-incidencias-scroll border border-gray-200 rounded-lg">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                    <tr>
                        <th class="p-3 font-semibold">ID</th>
                        <th class="p-3 font-semibold">Habitación</th>
                        <th class="p-3 font-semibold">Camarista Asignado</th>
                        <th class="p-3 font-semibold">Descripción</th>
                        <th class="p-3 font-semibold">Estatus Incidencia</th>
                        <th class="p-3 font-semibold">Fecha Reporte</th>
                        <th class="p-3 font-semibold">Acciones</th>
                    </tr>
                </thead>
                <tbody id="cuerpo_tabla_incidencias" class="text-[11px] divide-y divide-gray-200">
                    <?php if (empty($lista_incidencias)): ?>
                        <tr>
                            <td colspan="7" class="p-5 text-center text-gray-400">No hay incidencias registradas.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($lista_incidencias as $inc): ?>
                            <?php 
                                $estatus_c_lower = strtolower($inc['estatus_camarista'] ?? '');
                                $estatus_c_visual = ($estatus_c_lower === 'descanso') ? 'Disponible' : 'Ocupado';

                                $badge_inc = 'bg-amber-50 text-amber-800 border-amber-200';
                                if ($inc['estatus'] === 'Atendido' || $inc['estatus'] === 'atendido') {
                                    $badge_inc = 'bg-emerald-50 text-emerald-800 border-emerald-200';
                                } elseif ($inc['estatus'] === 'en_camino') {
                                    $badge_inc = 'bg-purple-50 text-purple-800 border-purple-200';
                                } elseif ($inc['estatus'] === 'En proceso') {
                                    $badge_inc = 'bg-blue-50 text-blue-800 border-blue-200';
                                }
                            ?>
                            <tr class="fila-incidencia hover:bg-gray-50/80 transition-colors" data-id-incidencia="<?php echo htmlspecialchars((string)$inc['id_incidencia']); ?>">
                                <td class="p-3 font-mono text-gray-600 align-middle">#<?php echo htmlspecialchars($inc['id_incidencia']); ?></td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <span class="inline-block px-2.5 py-0.5 bg-teal-50 text-teal-800 border border-teal-200 font-semibold rounded-md text-[10px]">
                                        Hab. <?php echo htmlspecialchars($inc['numero_habitacion']); ?>
                                    </span>
                                </td>
                                <td class="p-3 align-middle">
                                    <div class="font-semibold text-gray-900"><?php echo htmlspecialchars($inc['camarista_asignado']); ?></div>
                                    <div class="text-[10px] text-gray-500">Estado: <?php echo htmlspecialchars($estatus_c_visual); ?></div>
                                </td>
                                <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($inc['descripcion']); ?></td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <span class="inline-block px-2.5 py-0.5 border font-semibold rounded-md text-[10px] <?php echo $badge_inc; ?>">
                                        <?php echo htmlspecialchars($inc['estatus']); ?>
                                    </span>
                                </td>
                                <td class="p-3 text-gray-700 align-middle whitespace-nowrap"><?php echo htmlspecialchars($inc['fecha_reporte']); ?></td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <div class="flex items-center gap-2.5">
                                        <button type="button" onclick="abrirModalEditarIncidencia(<?php echo (int)$inc['id_incidencia']; ?>)" title="Editar incidencia"
                                                class="transform hover:scale-125 transition-transform duration-200 ease-in-out inline-flex items-center justify-center cursor-pointer">
                                            <img src="icons/editar.png" alt="Editar" class="w-4 h-4 object-contain">
                                        </button>
                                        <button type="button" onclick="abrirModalEliminarIncidencia(<?php echo (int)$inc['id_incidencia']; ?>)" title="Eliminar incidencia"
                                                class="transform hover:scale-125 transition-transform duration-200 ease-in-out inline-flex items-center justify-center cursor-pointer">
                                            <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</main>
</div>

<!-- CONTENEDOR GLOBAL DE MODALES -->
<div id="contenedorModales" class="fixed inset-0 z-50 pointer-events-none overflow-hidden"></div>

<script>
    let zIndexCounter = 100;

    const habitacionesData = <?php echo json_encode($habitaciones); ?>;
    const habitacionesLimpiezaData = <?php echo json_encode($habitaciones_limpieza); ?>;
    const habitacionesMantenimientoData = <?php echo json_encode($habitaciones_mantenimiento); ?>;
    const camaristasData = <?php echo json_encode($lista_camaristas); ?>;

    let incidenciaBorrador = {
        idHabitacion: '',
        textoHabitacion: '',
        comentarioCamarista: '',
        idCamarista: '',
        textoCamarista: '',
        descripcion: ''
    };

    let notificacionHabBorrador = {
        idHabitacion: '',
        textoHabitacion: '',
        tipoTarea: 'limpieza',
        comentarioCamarista: '',
        idCamarista: '',
        textoCamarista: '',
        descripcion: ''
    };

    function escaparHtml(texto) {
        return String(texto ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function capitalizarPrimeraLetra(texto) {
        const limpio = String(texto ?? '').trim();
        if (!limpio) return '';
        return limpio.charAt(0).toUpperCase() + limpio.slice(1);
    }

    function obtenerEtiquetaHabitacionCorta(textoHabitacion) {
        const limpio = String(textoHabitacion ?? '').trim();
        const match = limpio.match(/^Hab\.\s*([^\s(]+)/i);
        if (match) {
            return `Hab. ${match[1]}`;
        }
        return limpio;
    }

    function renderPalomitaCamarista(esSeleccionado) {
        const clases = esSeleccionado
            ? 'marca-camarista w-3.5 h-3.5 rounded border flex items-center justify-center text-[10px] font-bold shrink-0 bg-[#014d4e] border-[#014d4e] text-white'
            : 'marca-camarista w-3.5 h-3.5 rounded border flex items-center justify-center text-[10px] font-bold shrink-0 border-gray-300 bg-white text-transparent';
        return `<span class="${clases}">&#10003;</span>`;
    }

    function actualizarPalomitaUnica(contenedorModal, selectorFilas, filaActiva) {
        if (!contenedorModal) return;
        contenedorModal.querySelectorAll(selectorFilas).forEach(fila => {
            fila.classList.remove('bg-emerald-50');
            const marca = fila.querySelector('.marca-camarista');
            if (marca) {
                marca.className = 'marca-camarista w-3.5 h-3.5 rounded border flex items-center justify-center text-[10px] font-bold shrink-0 border-gray-300 bg-white text-transparent';
            }
        });

        if (filaActiva) {
            filaActiva.classList.add('bg-emerald-50');
            const marcaActiva = filaActiva.querySelector('.marca-camarista');
            if (marcaActiva) {
                marcaActiva.className = 'marca-camarista w-3.5 h-3.5 rounded border flex items-center justify-center text-[10px] font-bold shrink-0 bg-[#014d4e] border-[#014d4e] text-white';
            }
        }
    }

    function construirPanelDerecho5050({ comentario, idTextarea, nombreTextarea, etiquetaTextarea, placeholderTextarea, valorTextarea, requerido = false }) {
        const comentarioLimpio = String(comentario ?? '').trim();
        const contenidoComentario = comentarioLimpio
            ? `<p class="text-[11px] text-gray-700 whitespace-pre-line break-words">${escaparHtml(comentarioLimpio)}</p>`
            : `<p class="text-[11px] italic text-gray-400">Sin comentario registrado por el camarista.</p>`;

        return `
            <div class="panel-mitad-50-50 min-w-0">
                <!-- 50% superior: Comentario del camarista -->
                <div class="bloque-mitad-50 space-y-1 min-w-0">
                    <span class="block font-semibold text-gray-800 shrink-0">Comentario del camarista:</span>
                    <div class="comentario-camarista-box w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl shadow-inner">
                        ${contenidoComentario}
                    </div>
                </div>

                <!-- 50% inferior: Detalles / Descripción de la tarea -->
                <div class="bloque-mitad-50 space-y-1 min-w-0">
                    <label for="${escaparHtml(idTextarea)}" class="block font-semibold text-gray-800 shrink-0">${escaparHtml(etiquetaTextarea)}</label>
                    <textarea id="${escaparHtml(idTextarea)}" name="${escaparHtml(nombreTextarea)}" ${requerido ? 'required' : ''} placeholder="${escaparHtml(placeholderTextarea)}"
                              class="textarea-mitad-50 w-full px-3 py-2 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm resize-none">${escaparHtml(valorTextarea)}</textarea>
                </div>
            </div>
        `;
    }

    function mostrarNotificacion(mensaje, tipo = 'success') {
        const contenedor = document.getElementById('contenedorNotificaciones');
        if (!contenedor) return;

        const toast = document.createElement('div');
        let bgColor = '';
        if (tipo === 'success') {
            bgColor = 'bg-emerald-600 text-white border-emerald-700 shadow-emerald-950/20';
        } else if (tipo === 'error' || tipo === 'danger') {
            bgColor = 'bg-red-600 text-white border-red-700 shadow-red-950/20';
        } else {
            bgColor = 'bg-gray-900 text-white border-gray-800';
        }

        toast.className = `pointer-events-auto px-4 py-3 rounded-xl shadow-xl text-xs font-semibold border flex items-center gap-2 animate-toast-4s ${bgColor}`;
        toast.innerHTML = `<span>${escaparHtml(mensaje)}</span>`;

        contenedor.appendChild(toast);

        setTimeout(() => {
            toast.remove();
        }, 4000);
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.addEventListener('selectstart', function(e) {
            const tag = e.target && e.target.tagName ? e.target.tagName.toUpperCase() : '';
            const editable = e.target && (e.target.isContentEditable || tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT');
            if (!editable) {
                e.preventDefault();
            }
        });


        const mensajePhp = <?php echo json_encode($mensaje); ?>;
        const tipoPhp = <?php echo json_encode($tipo_mensaje); ?>;
        if (mensajePhp) {
            mostrarNotificacion(mensajePhp, tipoPhp === 'error' ? 'error' : 'success');
        }

        const mensajeGuardado = sessionStorage.getItem('mensajeAccionIncidencia');
        if (mensajeGuardado) {
            sessionStorage.removeItem('mensajeAccionIncidencia');
            mostrarNotificacion(mensajeGuardado, 'success');
        }

        const buscadorId = document.getElementById('buscador_incidencia_id');
        if (buscadorId) {
            buscadorId.addEventListener('input', function() {
                const termino = this.value.trim().toLowerCase();
                document.querySelectorAll('#cuerpo_tabla_incidencias tr.fila-incidencia').forEach(fila => {
                    const textoFila = String(fila.textContent || fila.innerText || '').toLowerCase();
                    fila.style.display = (!termino || textoFila.includes(termino)) ? '' : 'none';
                });
            });
        }

        document.querySelectorAll('form.form-eliminar-masivo').forEach(form => {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                const titulo = this.getAttribute('data-titulo') || 'Eliminar Registros';
                const mensaje = this.getAttribute('data-mensaje') || '¿Estás seguro de que deseas eliminar estos registros? Esta acción no se puede deshacer.';
                abrirModalEliminarMasivo(this, titulo, mensaje);
            });
        });

        window.addEventListener('resize', function() {
            const contenedor = document.getElementById('contenedorModales');
            if (!contenedor) return;
            contenedor.querySelectorAll('.ventana-modal').forEach(ventana => {
                const anchoRef = parseInt(ventana.getAttribute('data-ancho-base') || '400', 10);
                const altoRef = parseInt(ventana.getAttribute('data-alto-base') || '300', 10);
                const anchoReal = Math.min(anchoRef, Math.max(280, window.innerWidth - 24));
                const altoReal = Math.min(altoRef, Math.max(200, window.innerHeight - 24));
                const x = Math.max(12, Math.round((window.innerWidth - anchoReal) / 2));
                const y = Math.max(12, Math.round((window.innerHeight - altoReal) / 2));
                ventana.style.left = x + 'px';
                ventana.style.top = y + 'px';
            });
        });
    });

    // FLUJO HABITACIONES SUCIAS/MANTENIMIENTO — PASO 1: Seleccionar habitación pendiente
    function abrirModalHabitacionesPendientes() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-habitaciones-pendientes';

        const modalAsignarPendienteExistente = document.getElementById('modal-asignar-camarista-pendiente');
        if (modalAsignarPendienteExistente) {
            const descActual = modalAsignarPendienteExistente.querySelector('#modal_noti_descripcion');
            if (descActual) {
                notificacionHabBorrador.descripcion = descActual.value;
            }
            modalAsignarPendienteExistente.remove();
        }

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal modal-tamano-xl absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 576, 460);

        const habitacionesPendientes = [
            ...(habitacionesLimpiezaData || []).map(hab => ({
                ...hab,
                tipo_tarea: 'limpieza',
                comentario_camarista: String(hab.comentario_camarista ?? '').trim(),
                categoria_visible: capitalizarPrimeraLetra(hab.estatus || 'Limpieza'),
                badge_clase: 'bg-blue-50 text-blue-800 border-blue-200'
            })),
            ...(habitacionesMantenimientoData || []).map(hab => ({
                ...hab,
                tipo_tarea: 'mantenimiento',
                comentario_camarista: String(hab.comentario_camarista ?? '').trim(),
                categoria_visible: 'Mantenimiento',
                badge_clase: 'bg-amber-50 text-amber-800 border-amber-200'
            }))
        ];

        const filasPendientes = habitacionesPendientes.map(hab => {
            const tipoHabVisible = capitalizarPrimeraLetra(hab.tipo_habitacion);
            const textoHab = `Hab. ${hab.numero_habitacion} (${hab.categoria_visible})`;
            const esSeleccionada = String(notificacionHabBorrador.idHabitacion) === String(hab.id_habitacion)
                && String(notificacionHabBorrador.tipoTarea) === String(hab.tipo_tarea);

            return `
                <tr class="fila-pendiente-hab ${esSeleccionada ? 'bg-emerald-50' : 'hover:bg-gray-50/80'} transition-colors cursor-pointer select-none"
                    data-id="${escaparHtml(hab.id_habitacion)}"
                    data-texto="${escaparHtml(textoHab)}"
                    data-tipo="${escaparHtml(hab.tipo_tarea)}"
                    data-comentario="${escaparHtml(hab.comentario_camarista || '')}">
                    <td class="p-2.5 align-middle">
                        <div class="font-semibold text-gray-900">Hab. ${escaparHtml(hab.numero_habitacion)}</div>
                        <div class="text-[10px] text-gray-500">${escaparHtml(tipoHabVisible)}</div>
                    </td>
                    <td class="p-2.5 text-gray-700 align-middle">${escaparHtml(tipoHabVisible)}</td>
                    <td class="p-2.5 align-middle whitespace-nowrap">
                        <span class="inline-block px-2.5 py-0.5 border font-semibold rounded-md text-[10px] ${hab.badge_clase}">
                            ${escaparHtml(hab.categoria_visible)}
                        </span>
                    </td>
                </tr>
            `;
        }).join('');

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-4 sm:px-6 py-3 border-b border-gray-200 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <img src="icons/cama.png" alt="Habitaciones Sucias/Mantenimiento" class="w-4 h-4 object-contain shrink-0">
                    <h3 class="text-sm font-bold text-gray-900 truncate">Habitaciones Sucias/Mantenimiento</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer shrink-0">&times;</button>
            </div>

            <div class="p-4 sm:p-6 space-y-4 text-xs text-gray-600 overflow-y-auto flex-1">
                <div class="space-y-0.5">
                    <p class="font-semibold text-gray-800">Busca y selecciona la habitación pendiente</p>
                    <p class="text-[11px] text-gray-500">Haz clic sobre cualquier fila para continuar y asignar un camarista disponible.</p>
                </div>

                <div class="relative flex items-center w-full">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                    </span>
                    <input type="text" id="buscador_noti_hab" placeholder="Buscar habitación, tipo, limpieza o mantenimiento..."
                           class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                </div>

                <div class="h-52 sm:h-60 overflow-auto border border-gray-200 rounded-lg">
                    <table class="w-full min-w-[360px] text-left border-collapse">
                        <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0">
                            <tr>
                                <th class="p-2.5 font-semibold">Habitación</th>
                                <th class="p-2.5 font-semibold">Tipo</th>
                                <th class="p-2.5 font-semibold">Motivo</th>
                            </tr>
                        </thead>
                        <tbody id="cuerpo_noti_habitaciones" class="text-[11px] divide-y divide-gray-200">
                            ${filasPendientes || '<tr><td colspan="3" class="p-4 text-center text-gray-400">No hay habitaciones pendientes de limpieza o mantenimiento.</td></tr>'}
                        </tbody>
                    </table>
                </div>

                <div class="pt-1 flex justify-end">
                    <button type="button" class="btn-cerrar btn-esmeralda-modal px-4 py-2 rounded-lg text-xs font-semibold transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                        <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                        <span>Regresar</span>
                    </button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const inputBuscador = ventanaHtml.querySelector('#buscador_noti_hab');
        inputBuscador.addEventListener('keyup', function() {
            const termino = this.value.toLowerCase();
            ventanaHtml.querySelectorAll('.fila-pendiente-hab').forEach(fila => {
                const texto = (fila.textContent || fila.innerText).toLowerCase();
                fila.style.display = texto.indexOf(termino) > -1 ? '' : 'none';
            });
        });

        ventanaHtml.querySelectorAll('.fila-pendiente-hab').forEach(fila => {
            fila.addEventListener('click', function() {
                const idHab = this.getAttribute('data-id');
                const textoHab = this.getAttribute('data-texto');
                const tipoTarea = this.getAttribute('data-tipo') || 'limpieza';
                const comentarioCam = this.getAttribute('data-comentario') || '';

                if (String(notificacionHabBorrador.idHabitacion) !== String(idHab)
                    || String(notificacionHabBorrador.tipoTarea) !== String(tipoTarea)) {
                    notificacionHabBorrador.idCamarista = '';
                    notificacionHabBorrador.textoCamarista = '';
                }
                notificacionHabBorrador.idHabitacion = idHab;
                notificacionHabBorrador.textoHabitacion = textoHab;
                notificacionHabBorrador.tipoTarea = tipoTarea;
                notificacionHabBorrador.comentarioCamarista = comentarioCam;

                ventanaHtml.remove();
                abrirModalAsignarCamaristaPendiente();
            });
        });

        setTimeout(() => inputBuscador.focus(), 50);
    }

    // FLUJO HABITACIONES SUCIAS/MANTENIMIENTO — PASO 2: Asignar camarista y detalles
    function abrirModalAsignarCamaristaPendiente() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-asignar-camarista-pendiente';

        if (!notificacionHabBorrador.idHabitacion) {
            abrirModalHabitacionesPendientes();
            return;
        }

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal modal-tamano-4xl absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 896, 510);

        const camaristasDisponibles = (camaristasData || []).filter(cam => {
            const tareasActivas = parseInt(cam.tareas_activas ?? 0, 10);
            const estatusLower = String(cam.estatus ?? '').toLowerCase();
            return estatusLower !== 'no_disponible' && tareasActivas < 5;
        });

        const filasCamaristas = camaristasDisponibles.map(cam => {
            const tareasActivas = parseInt(cam.tareas_activas ?? 0, 10);
            const totalTareasTexto = `${tareasActivas}/5`;
            const esSeleccionado = String(notificacionHabBorrador.idCamarista) === String(cam.id_camarista);
            const claseFila = esSeleccionado
                ? 'fila-noti-cam bg-emerald-50 cursor-pointer select-none'
                : 'fila-noti-cam hover:bg-gray-50/80 cursor-pointer select-none';
            const textoCamSel = `${cam.nombre_completo} (${totalTareasTexto})`;

            return `
                <tr class="${claseFila} transition-colors"
                    data-id="${escaparHtml(cam.id_camarista)}"
                    data-texto="${escaparHtml(textoCamSel)}">
                    <td class="p-2.5 font-semibold text-gray-900 align-middle">
                        <div class="flex items-center gap-2">
                            ${renderPalomitaCamarista(esSeleccionado)}
                            <span>${escaparHtml(cam.nombre_completo)}</span>
                        </div>
                    </td>
                    <td class="p-2.5 align-middle whitespace-nowrap">
                        <span class="inline-block px-2.5 py-0.5 border font-semibold rounded-md text-[10px] bg-emerald-50 text-emerald-800 border-emerald-200">
                            Disponible
                        </span>
                    </td>
                    <td class="p-2.5 font-semibold text-gray-800 align-middle whitespace-nowrap">${escaparHtml(totalTareasTexto)}</td>
                </tr>
            `;
        }).join('');

        const etiquetaHabCorta = obtenerEtiquetaHabitacionCorta(notificacionHabBorrador.textoHabitacion);
        const esMantenimiento = notificacionHabBorrador.tipoTarea === 'mantenimiento';
        const placeholderDesc = esMantenimiento
            ? 'Ej. Revisar fuga en lavabo o aire acondicionado...'
            : 'Ej. Cambio completo de sabanas y limpieza profunda a la habitación...';

        const panelDerechoHtml = construirPanelDerecho5050({
            comentario: notificacionHabBorrador.comentarioCamarista,
            idTextarea: 'modal_noti_descripcion',
            nombreTextarea: 'descripcion',
            etiquetaTextarea: 'Detalles de la tarea (opcional):',
            placeholderTextarea: placeholderDesc,
            valorTextarea: notificacionHabBorrador.descripcion,
            requerido: false
        });

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-4 sm:px-6 py-3 border-b border-gray-200 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <img src="icons/cama.png" alt="Asignar camarista" class="w-4 h-4 object-contain shrink-0">
                    <h3 class="text-sm font-bold text-gray-900 truncate">Asignar camarista - ${escaparHtml(etiquetaHabCorta)}</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer shrink-0">&times;</button>
            </div>

            <form action="noti_habitacion.php" method="POST" id="formModalNotiHabitacion" class="px-4 sm:px-6 pt-3 pb-5 space-y-2.5 text-xs text-gray-600 overflow-y-auto flex-1">
                <input type="hidden" name="origen" value="incidencias">
                <input type="hidden" name="id_habitacion" id="modal_noti_id_habitacion" value="${escaparHtml(notificacionHabBorrador.idHabitacion)}" required>
                <input type="hidden" name="tipo_tarea" id="modal_noti_tipo_tarea" value="${escaparHtml(notificacionHabBorrador.tipoTarea || 'limpieza')}">
                <input type="hidden" name="id_camarista" id="modal_noti_id_camarista" value="${escaparHtml(notificacionHabBorrador.idCamarista)}" required>

                <div class="flex flex-wrap items-start justify-between gap-2 sm:gap-4">
                    <div class="space-y-0.5 min-w-0">
                        <p class="text-[13px] font-semibold text-gray-800">Busca y selecciona a un camarista disponible</p>
                        <p class="text-[11px] text-gray-500">Haz clic sobre un camarista disponible para asignarle esta tarea de limpieza o mantenimiento.</p>
                    </div>

                    <button type="button" id="btnCambiarHabitacionNotiModal"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#014d4e] hover:underline transition-colors cursor-pointer shrink-0">
                        <img src="icons/actualizar.png" alt="Cambiar habitación" class="w-3.5 h-3.5 object-contain">
                        <span>Cambiar habitación</span>
                    </button>
                </div>

                <div class="grid-asignar-65-35">
                    <!-- Lado izquierdo (65%): barra de búsqueda, tabla de camaristas y nota debajo -->
                    <div class="flex flex-col space-y-2.5 min-w-0">
                        <div class="relative flex items-center w-full">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                            </span>
                            <input type="text" id="buscador_noti_cam" placeholder="Buscar por nombre del camarista..."
                                   class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                        </div>

                        <div class="tabla-camaristas-scroll overflow-auto border border-gray-200 rounded-lg">
                            <table class="w-full min-w-[380px] text-left border-collapse">
                                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0">
                                    <tr>
                                        <th class="p-2.5 font-semibold">Camarista</th>
                                        <th class="p-2.5 font-semibold">Estado</th>
                                        <th class="p-2.5 font-semibold">Total de tareas</th>
                                    </tr>
                                </thead>
                                <tbody id="cuerpo_noti_camaristas" class="text-[11px] divide-y divide-gray-200">
                                    ${filasCamaristas || '<tr><td colspan="3" class="p-4 text-center text-gray-400">No hay camaristas disponibles en este momento.</td></tr>'}
                                </tbody>
                            </table>
                        </div>

                        <p class="text-[11px] text-gray-500">Solo puedes asignar hasta 5 tareas activas por camarista.</p>
                    </div>

                    <!-- Lado derecho (35%): 50% comentario del camarista arriba y 50% detalles debajo -->
                    ${panelDerechoHtml}
                </div>

                <div class="mt-1 pt-3 border-t border-gray-200 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="submit" id="btnEnviarNotiHabitacionModal"
                            class="btn-esmeralda-modal px-4 py-2 rounded-lg text-xs font-semibold transition-colors shadow-sm cursor-pointer">
                        Asignar Tarea
                    </button>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const inputBuscadorCam = ventanaHtml.querySelector('#buscador_noti_cam');
        const inputIdCam = ventanaHtml.querySelector('#modal_noti_id_camarista');
        const textareaDesc = ventanaHtml.querySelector('#modal_noti_descripcion');
        const formNoti = ventanaHtml.querySelector('#formModalNotiHabitacion');

        inputBuscadorCam.addEventListener('keyup', function() {
            const termino = this.value.toLowerCase();
            ventanaHtml.querySelectorAll('.fila-noti-cam').forEach(fila => {
                const texto = (fila.textContent || fila.innerText).toLowerCase();
                fila.style.display = texto.indexOf(termino) > -1 ? '' : 'none';
            });
        });

        ventanaHtml.querySelectorAll('.fila-noti-cam').forEach(fila => {
            fila.addEventListener('click', function() {
                const idCam = this.getAttribute('data-id');
                const textoCam = this.getAttribute('data-texto');

                inputIdCam.value = idCam;
                notificacionHabBorrador.idCamarista = idCam;
                notificacionHabBorrador.textoCamarista = textoCam;

                actualizarPalomitaUnica(ventanaHtml, '.fila-noti-cam', this);
            });
        });

        textareaDesc.addEventListener('input', function() {
            notificacionHabBorrador.descripcion = this.value;
        });

        ventanaHtml.querySelector('#btnCambiarHabitacionNotiModal').addEventListener('click', function() {
            notificacionHabBorrador.descripcion = textareaDesc.value;
            ventanaHtml.remove();
            abrirModalHabitacionesPendientes();
        });

        formNoti.addEventListener('submit', function(e) {
            if (!inputIdCam.value) {
                e.preventDefault();
                mostrarNotificacion('Selecciona un camarista disponible antes de asignar la tarea.', 'error');
                return;
            }
            notificacionHabBorrador = {
                idHabitacion: '',
                textoHabitacion: '',
                tipoTarea: 'limpieza',
                comentarioCamarista: '',
                idCamarista: '',
                textoCamarista: '',
                descripcion: ''
            };
        });
    }

    // PASO 1: Modal para reportar incidencia y seleccionar habitación
    function abrirModalReportarIncidencia() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-reportar-habitacion';

        const modalCamaristaExistente = document.getElementById('modal-asignar-camarista');
        if (modalCamaristaExistente) {
            const descActual = modalCamaristaExistente.querySelector('#modal_descripcion_reporte');
            if (descActual) {
                incidenciaBorrador.descripcion = descActual.value;
            }
            modalCamaristaExistente.remove();
        }

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal modal-tamano-xl absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 576, 440);

        const habitacionesFiltradas = (habitacionesData || []).filter(hab => {
            const est = String(hab.estatus ?? '').trim().toLowerCase();
            return est === 'ocupada' || est === 'disponible';
        });

        const filasHabitaciones = habitacionesFiltradas.map(hab => {
            const tipoVisible = capitalizarPrimeraLetra(hab.tipo_habitacion);
            const textoHab = `Hab. ${hab.numero_habitacion} (${tipoVisible})`;
            const huesped = hab.nombre_huesped || 'Sin huésped';
            const comentarioCam = String(hab.comentario_camarista ?? '').trim();
            const estatusLower = String(hab.estatus ?? '').trim().toLowerCase();
            const estadoVisible = capitalizarPrimeraLetra(hab.estatus);
            const badgeEstado = estatusLower === 'ocupada'
                ? 'bg-red-50 text-red-700 border-red-200'
                : 'bg-emerald-50 text-emerald-800 border-emerald-200';
            const esSeleccionada = String(incidenciaBorrador.idHabitacion) === String(hab.id_habitacion);
            return `
                <tr class="fila-modal-hab ${esSeleccionada ? 'bg-emerald-50' : 'hover:bg-gray-50/80'} transition-colors cursor-pointer select-none"
                    data-id="${escaparHtml(hab.id_habitacion)}"
                    data-texto="${escaparHtml(textoHab)}"
                    data-comentario="${escaparHtml(comentarioCam)}">
                    <td class="p-2.5 align-middle">
                        <div class="font-semibold text-gray-900">Hab. ${escaparHtml(hab.numero_habitacion)}</div>
                        <div class="text-[10px] text-gray-500">${escaparHtml(huesped)}</div>
                    </td>
                    <td class="p-2.5 text-gray-700 align-middle">${escaparHtml(tipoVisible)}</td>
                    <td class="p-2.5 align-middle whitespace-nowrap">
                        <span class="inline-block px-2.5 py-0.5 border font-semibold rounded-md text-[10px] ${badgeEstado}">
                            ${escaparHtml(estadoVisible)}
                        </span>
                    </td>
                </tr>
            `;
        }).join('');

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-4 sm:px-6 py-3 border-b border-gray-200 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <img src="icons/lista.png" alt="Reportar incidencia" class="w-4 h-4 object-contain shrink-0">
                    <h3 class="text-sm font-bold text-gray-900 truncate">Reportar incidencia</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer shrink-0">&times;</button>
            </div>

            <div class="p-4 sm:p-6 space-y-4 text-xs text-gray-600 overflow-y-auto flex-1">
                <div class="space-y-0.5">
                    <p class="font-semibold text-gray-800">Busca y selecciona la habitación afectada</p>
                    <p class="text-[11px] text-gray-500">Haz clic sobre cualquier fila para continuar y asignar a un camarista disponible.</p>
                </div>

                <div class="relative flex items-center w-full">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                    </span>
                    <input type="text" id="buscador_modal_hab" placeholder="Buscar habitacion, huesped..."
                           class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                </div>

                <div class="h-52 sm:h-60 overflow-auto border border-gray-200 rounded-lg">
                    <table class="w-full min-w-[360px] text-left border-collapse">
                        <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0">
                            <tr>
                                <th class="p-2.5 font-semibold">Habitación</th>
                                <th class="p-2.5 font-semibold">Tipo</th>
                                <th class="p-2.5 font-semibold">Estado</th>
                            </tr>
                        </thead>
                        <tbody id="cuerpo_modal_habitaciones" class="text-[11px] divide-y divide-gray-200">
                            ${filasHabitaciones || '<tr><td colspan="3" class="p-4 text-center text-gray-400">No hay habitaciones ocupadas o disponibles.</td></tr>'}
                        </tbody>
                    </table>
                </div>

                <div class="pt-1 flex justify-end">
                    <button type="button" class="btn-cerrar btn-esmeralda-modal px-4 py-2 rounded-lg text-xs font-semibold transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                        <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                        <span>Regresar</span>
                    </button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const inputBuscador = ventanaHtml.querySelector('#buscador_modal_hab');
        inputBuscador.addEventListener('keyup', function() {
            const termino = this.value.toLowerCase();
            ventanaHtml.querySelectorAll('.fila-modal-hab').forEach(fila => {
                const texto = (fila.textContent || fila.innerText).toLowerCase();
                fila.style.display = texto.indexOf(termino) > -1 ? '' : 'none';
            });
        });

        ventanaHtml.querySelectorAll('.fila-modal-hab').forEach(fila => {
            fila.addEventListener('click', function() {
                const idHab = this.getAttribute('data-id');
                const textoHab = this.getAttribute('data-texto');
                const comentarioCam = this.getAttribute('data-comentario') || '';

                if (String(incidenciaBorrador.idHabitacion) !== String(idHab)) {
                    incidenciaBorrador.idCamarista = '';
                    incidenciaBorrador.textoCamarista = '';
                }
                incidenciaBorrador.idHabitacion = idHab;
                incidenciaBorrador.textoHabitacion = textoHab;
                incidenciaBorrador.comentarioCamarista = comentarioCam;

                ventanaHtml.remove();
                abrirModalAsignarCamarista();
            });
        });

        setTimeout(() => inputBuscador.focus(), 50);
    }

    // PASO 2: Modal para asignar camarista y completar el reporte
    function abrirModalAsignarCamarista() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-asignar-camarista';

        if (!incidenciaBorrador.idHabitacion) {
            abrirModalReportarIncidencia();
            return;
        }

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal modal-tamano-4xl absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 896, 510);

        const camaristasDisponibles = (camaristasData || []).filter(cam => {
            const tareasActivas = parseInt(cam.tareas_activas ?? 0, 10);
            const estatusLower = String(cam.estatus ?? '').toLowerCase();
            return estatusLower !== 'no_disponible' && tareasActivas < 5;
        });

        const filasCamaristas = camaristasDisponibles.map(cam => {
            const tareasActivas = parseInt(cam.tareas_activas ?? 0, 10);
            const estadoCamarista = 'Disponible';
            const badgeCamSel = 'bg-emerald-50 text-emerald-800 border-emerald-200';
            const totalTareasTexto = `${tareasActivas}/5`;
            const esSeleccionado = String(incidenciaBorrador.idCamarista) === String(cam.id_camarista);
            const claseFila = esSeleccionado
                ? 'fila-modal-cam bg-emerald-50 cursor-pointer select-none'
                : 'fila-modal-cam hover:bg-gray-50/80 cursor-pointer select-none';
            const textoCamSel = `${cam.nombre_completo} (${totalTareasTexto})`;

            return `
                <tr class="${claseFila} transition-colors"
                    data-bloqueado="0"
                    data-id="${escaparHtml(cam.id_camarista)}"
                    data-texto="${escaparHtml(textoCamSel)}">
                    <td class="p-2.5 font-semibold text-gray-900 align-middle">
                        <div class="flex items-center gap-2">
                            ${renderPalomitaCamarista(esSeleccionado)}
                            <span>${escaparHtml(cam.nombre_completo)}</span>
                        </div>
                    </td>
                    <td class="p-2.5 align-middle whitespace-nowrap">
                        <span class="inline-block px-2.5 py-0.5 border font-semibold rounded-md text-[10px] ${badgeCamSel}">
                            ${escaparHtml(estadoCamarista)}
                        </span>
                    </td>
                    <td class="p-2.5 font-semibold text-gray-800 align-middle whitespace-nowrap">${escaparHtml(totalTareasTexto)}</td>
                </tr>
            `;
        }).join('');

        const etiquetaHabCorta = obtenerEtiquetaHabitacionCorta(incidenciaBorrador.textoHabitacion);
        const panelDerechoHtml = construirPanelDerecho5050({
            comentario: incidenciaBorrador.comentarioCamarista,
            idTextarea: 'modal_descripcion_reporte',
            nombreTextarea: 'descripcion',
            etiquetaTextarea: 'Describe aquí lo que hará el camarista:',
            placeholderTextarea: 'Ej. Faltan 2 toallas y sabanas, favor de llevarlas',
            valorTextarea: incidenciaBorrador.descripcion,
            requerido: true
        });

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-4 sm:px-6 py-3 border-b border-gray-200 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <img src="icons/escoba.png" alt="Asignar camarista" class="w-4 h-4 object-contain shrink-0">
                    <h3 class="text-sm font-bold text-gray-900 truncate">Asignar Camarista — ${escaparHtml(etiquetaHabCorta)}</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer shrink-0">&times;</button>
            </div>

            <form action="incidencias.php" method="POST" id="formModalNuevaIncidencia" class="px-4 sm:px-6 pt-3 pb-5 space-y-2.5 text-xs text-gray-600 overflow-y-auto flex-1">
                <input type="hidden" name="accion" value="crear">
                <input type="hidden" name="id_habitacion" id="modal_id_habitacion_input" value="${escaparHtml(incidenciaBorrador.idHabitacion)}" required>
                <input type="hidden" name="id_camarista" id="modal_id_camarista_input" value="${escaparHtml(incidenciaBorrador.idCamarista)}" required>

                <div class="flex flex-wrap items-start justify-between gap-2 sm:gap-4">
                    <div class="space-y-0.5 min-w-0">
                        <p class="text-[13px] font-semibold text-gray-800">Busca y selecciona a un camarista</p>
                        <p class="text-[11px] text-gray-500">Haz clic sobre un camarista disponible para asignarle esta tarea.</p>
                    </div>

                    <button type="button" id="btnCambiarHabitacionModal"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#014d4e] hover:underline transition-colors cursor-pointer shrink-0">
                        <img src="icons/actualizar.png" alt="Cambiar habitación" class="w-3.5 h-3.5 object-contain">
                        <span>Cambiar habitación</span>
                    </button>
                </div>

                <div class="grid-asignar-65-35">
                    <!-- Lado izquierdo (65%): barra de búsqueda, tabla de camaristas larga y fija, y nota debajo -->
                    <div class="flex flex-col space-y-2.5 min-w-0">
                        <div class="relative flex items-center w-full">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                            </span>
                            <input type="text" id="buscador_modal_cam" placeholder="Buscar por nombre del camarista..."
                                   class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-900 transition-all shadow-sm">
                        </div>

                        <div class="tabla-camaristas-scroll overflow-auto border border-gray-200 rounded-lg">
                            <table class="w-full min-w-[380px] text-left border-collapse">
                                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0">
                                    <tr>
                                        <th class="p-2.5 font-semibold">Camarista</th>
                                        <th class="p-2.5 font-semibold">Estado</th>
                                        <th class="p-2.5 font-semibold">Total de tareas</th>
                                    </tr>
                                </thead>
                                <tbody id="cuerpo_modal_camaristas" class="text-[11px] divide-y divide-gray-200">
                                    ${filasCamaristas || '<tr><td colspan="3" class="p-4 text-center text-gray-400">No hay camaristas disponibles.</td></tr>'}
                                </tbody>
                            </table>
                        </div>

                        <p class="text-[11px] text-gray-500">Solo puedes asignar hasta 5 tareas activas por camarista.</p>
                    </div>

                    <!-- Lado derecho (35%): 50% comentario del camarista arriba y 50% descripción debajo -->
                    ${panelDerechoHtml}
                </div>

                <div class="mt-1 pt-3 border-t border-gray-200 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="submit" id="btnEnviarIncidenciaModal"
                            class="btn-esmeralda-modal px-4 py-2 rounded-lg text-xs font-semibold transition-colors shadow-sm cursor-pointer">
                        Asignar Tarea
                    </button>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const inputBuscadorCam = ventanaHtml.querySelector('#buscador_modal_cam');
        const inputIdCam = ventanaHtml.querySelector('#modal_id_camarista_input');
        const textareaDesc = ventanaHtml.querySelector('#modal_descripcion_reporte');
        const formCrear = ventanaHtml.querySelector('#formModalNuevaIncidencia');

        inputBuscadorCam.addEventListener('keyup', function() {
            const termino = this.value.toLowerCase();
            ventanaHtml.querySelectorAll('.fila-modal-cam').forEach(fila => {
                const texto = (fila.textContent || fila.innerText).toLowerCase();
                fila.style.display = texto.indexOf(termino) > -1 ? '' : 'none';
            });
        });

        ventanaHtml.querySelectorAll('#cuerpo_modal_camaristas tr').forEach(fila => {
            fila.addEventListener('click', function() {
                const bloqueado = this.getAttribute('data-bloqueado') === '1';
                if (bloqueado) {
                    const alerta = this.getAttribute('data-alerta') || 'Camarista no disponible.';
                    mostrarNotificacion(alerta, 'error');
                    return;
                }

                const idCam = this.getAttribute('data-id');
                const textoCam = this.getAttribute('data-texto');

                inputIdCam.value = idCam;
                incidenciaBorrador.idCamarista = idCam;
                incidenciaBorrador.textoCamarista = textoCam;

                actualizarPalomitaUnica(ventanaHtml, '.fila-modal-cam', this);
            });
        });

        textareaDesc.addEventListener('input', function() {
            incidenciaBorrador.descripcion = this.value;
        });

        ventanaHtml.querySelector('#btnCambiarHabitacionModal').addEventListener('click', function() {
            incidenciaBorrador.descripcion = textareaDesc.value;
            ventanaHtml.remove();
            abrirModalReportarIncidencia();
        });

        formCrear.addEventListener('submit', function(e) {
            if (!inputIdCam.value) {
                e.preventDefault();
                mostrarNotificacion('Selecciona un camarista disponible antes de registrar.', 'error');
                return;
            }
            if (!textareaDesc.value.trim()) {
                e.preventDefault();
                mostrarNotificacion('Escribe lo que hará el camarista.', 'error');
                return;
            }
            incidenciaBorrador = {
                idHabitacion: '',
                textoHabitacion: '',
                comentarioCamarista: '',
                idCamarista: '',
                textoCamarista: '',
                descripcion: ''
            };
        });
    }

    function abrirModalEditarIncidencia(idIncidencia) {
        fetch(`editar_incidencia.php?id_incidencia=${encodeURIComponent(idIncidencia)}&ajax=1`, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (!data.success || !data.incidencia) {
                mostrarNotificacion(data.message || 'No se pudo cargar la incidencia.', 'error');
                return;
            }

            const contenedor = document.getElementById('contenedorModales');
            const idVentana = 'modal-editar-incidencia-' + data.incidencia.id_incidencia;

            if (document.getElementById(idVentana)) {
                document.getElementById(idVentana).remove();
            }

            const ventanaHtml = document.createElement('div');
            ventanaHtml.id = idVentana;
            ventanaHtml.className = 'ventana-modal modal-tamano-md absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

            posicionarVentanaFlotante(ventanaHtml, contenedor, 448, 330);

            const opcionesCamaristas = (data.camaristas || []).map(cam => {
                const selected = String(data.incidencia.id_camarista) === String(cam.id_camarista) ? 'selected' : '';
                return `<option value="${escaparHtml(cam.id_camarista)}" ${selected}>${escaparHtml(cam.nombre_completo)}</option>`;
            }).join('');

            ventanaHtml.innerHTML = `
                <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-2">
                        <img src="icons/editar.png" alt="Editar" class="w-4 h-4 object-contain">
                        <h3 class="text-sm font-bold text-gray-900">Editar Incidencia #${escaparHtml(data.incidencia.id_incidencia)}</h3>
                    </div>
                    <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
                </div>

                <form id="formEditarIncidenciaModal" class="p-6 space-y-4 text-xs text-gray-600 overflow-y-auto flex-1">
                    <input type="hidden" name="id_incidencia" value="${escaparHtml(data.incidencia.id_incidencia)}">
                    <input type="hidden" name="estatus" value="${escaparHtml(data.incidencia.estatus || 'Pendiente')}">
                    <input type="hidden" name="ajax" value="1">

                    <div class="space-y-1">
                        <label for="modal_id_camarista" class="font-medium text-gray-700">Camarista Asignado:</label>
                        <select id="modal_id_camarista" name="id_camarista" required
                                class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-[#014d4e] text-gray-800">
                            ${opcionesCamaristas}
                        </select>
                    </div>

                    <div class="space-y-1">
                        <label for="modal_descripcion" class="font-medium text-gray-700">Descripción:</label>
                        <textarea id="modal_descripcion" name="descripcion" rows="4" required
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-[#014d4e] text-gray-800">${escaparHtml(data.incidencia.descripcion)}</textarea>
                    </div>

                    <div class="pt-2 flex justify-end gap-2">
                        <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                        <button type="submit" id="btnGuardarCambiosModal" disabled class="btn-esmeralda-modal px-4 py-2 rounded-lg text-xs font-medium transition-colors cursor-pointer">Guardar Cambios</button>
                    </div>
                </form>
            `;

            contenedor.appendChild(ventanaHtml);
            configurarVentanaFlotante(ventanaHtml);

            const formModal = ventanaHtml.querySelector('#formEditarIncidenciaModal');
            const selectCamarista = formModal.querySelector('#modal_id_camarista');
            const textareaDesc = formModal.querySelector('#modal_descripcion');
            const btnGuardar = formModal.querySelector('#btnGuardarCambiosModal');

            const valorInicialCamarista = selectCamarista.value;
            const valorInicialDescripcion = textareaDesc.value;

            function validarCambiosModal() {
                const hayCambios = (
                    selectCamarista.value !== valorInicialCamarista ||
                    textareaDesc.value !== valorInicialDescripcion
                );
                btnGuardar.disabled = !hayCambios;
            }

            selectCamarista.addEventListener('change', validarCambiosModal);
            textareaDesc.addEventListener('input', validarCambiosModal);

            formModal.addEventListener('submit', function(e) {
                e.preventDefault();
                if (btnGuardar.disabled) return;

                const formData = new FormData(this);

                fetch(`editar_incidencia.php?id_incidencia=${encodeURIComponent(data.incidencia.id_incidencia)}&ajax=1`, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                })
                .then(res => res.json())
                .then(result => {
                    if (result.success) {
                        sessionStorage.setItem('mensajeAccionIncidencia', result.message || 'Incidencia actualizada correctamente.');
                        ventanaHtml.remove();
                        location.reload();
                    } else {
                        mostrarNotificacion(result.message || 'No se pudo actualizar la incidencia.', 'error');
                    }
                })
                .catch(err => console.error(err));
            });
        })
        .catch(err => console.error(err));
    }

    function abrirModalEliminarIncidencia(idIncidencia) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-eliminar-incidencia-' + idIncidencia;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal modal-tamano-sm absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 200);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2">
                    <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-red-600">Eliminar Incidencia #${escaparHtml(idIncidencia)}</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
            </div>

            <div class="p-6 space-y-4 text-xs text-gray-600 overflow-y-auto flex-1">
                <p>¿Estás seguro de que deseas eliminar esta incidencia? Esta acción no se puede deshacer.</p>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="button" id="btnConfirmarEliminarIncidencia" class="px-4 py-2 bg-red-600 text-white rounded-lg text-xs font-medium hover:bg-red-700 transition-colors cursor-pointer">Sí, eliminar</button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#btnConfirmarEliminarIncidencia').addEventListener('click', function() {
            const formData = new FormData();
            formData.append('id_incidencia', idIncidencia);
            formData.append('ajax', '1');

            fetch(`eliminar_incidencia.php?id_incidencia=${encodeURIComponent(idIncidencia)}&ajax=1`, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(result => {
                if (result.success) {
                    sessionStorage.setItem('mensajeAccionIncidencia', result.message || 'Incidencia eliminada correctamente.');
                    ventanaHtml.remove();
                    location.reload();
                } else {
                    mostrarNotificacion(result.message || 'No se pudo eliminar la incidencia.', 'error');
                }
            })
            .catch(err => console.error(err));
        });
    }

    function abrirModalEliminarMasivo(formElement, titulo, mensaje) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-eliminar-masivo';

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal modal-tamano-sm absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 200);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2">
                    <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-red-600">${escaparHtml(titulo)}</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors">&times;</button>
            </div>

            <div class="p-6 space-y-4 text-xs text-gray-600 overflow-y-auto flex-1">
                <p>${escaparHtml(mensaje)}</p>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors">Cancelar</button>
                    <button type="button" id="btnConfirmarEliminarMasivo" class="px-4 py-2 bg-red-600 text-white rounded-lg text-xs font-medium hover:bg-red-700 transition-colors">Sí, eliminar</button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#btnConfirmarEliminarMasivo').addEventListener('click', function() {
            ventanaHtml.remove();
            formElement.submit();
        });
    }

    function posicionarVentanaFlotante(ventanaHtml, contenedor, anchoEstimado = 400, altoEstimado = 300) {
        ventanaHtml.setAttribute('data-ancho-base', String(anchoEstimado));
        ventanaHtml.setAttribute('data-alto-base', String(altoEstimado));

        const ventanasAbiertas = contenedor.querySelectorAll('.ventana-modal').length;
        const margen = 12;
        const anchoEfectivo = Math.min(anchoEstimado, Math.max(280, window.innerWidth - (margen * 2)));
        const altoEfectivo = Math.min(altoEstimado, Math.max(200, window.innerHeight - (margen * 2)));

        const centroBaseX = Math.round((window.innerWidth - anchoEfectivo) / 2);
        const centroBaseY = Math.round((window.innerHeight - altoEfectivo) / 2);

        let startXPos, startYPos;
        if (ventanasAbiertas === 0) {
            startXPos = centroBaseX;
            startYPos = centroBaseY;
        } else {
            const cascadeOffset = (ventanasAbiertas % 12) * 28;
            startXPos = centroBaseX + cascadeOffset;
            startYPos = centroBaseY + cascadeOffset;
        }

        const maxX = Math.max(margen, window.innerWidth - anchoEfectivo - margen);
        const maxY = Math.max(margen, window.innerHeight - altoEfectivo - margen);
        startXPos = Math.min(Math.max(margen, startXPos), maxX);
        startYPos = Math.min(Math.max(margen, startYPos), maxY);

        zIndexCounter++;

        ventanaHtml.style.left = startXPos + 'px';
        ventanaHtml.style.top = startYPos + 'px';
        ventanaHtml.style.zIndex = zIndexCounter;
    }

    function configurarVentanaFlotante(ventana) {
        ventana.addEventListener('mousedown', () => {
            zIndexCounter++;
            ventana.style.zIndex = zIndexCounter;
        });

        const botonesCerrar = ventana.querySelectorAll('.btn-cerrar');
        botonesCerrar.forEach(btn => {
            btn.addEventListener('click', () => {
                ventana.remove();
            });
        });

        let isDragging = false;
        let startX = 0, startY = 0;

        let posX = Math.round(parseFloat(ventana.style.left) || 0);
        let posY = Math.round(parseFloat(ventana.style.top) || 0);

        ventana.addEventListener('mousedown', (e) => {
            if (e.target.tagName === 'BUTTON' || e.target.closest('button') || e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT' || e.target.tagName === 'TEXTAREA') {
                return;
            }

            e.preventDefault();
            isDragging = true;

            startX = e.clientX - posX;
            startY = e.clientY - posY;

            function onMouseMove(moveEvent) {
                if (!isDragging) return;
                const margen = 12;
                const maxX = Math.max(margen, window.innerWidth - ventana.offsetWidth - margen);
                const maxY = Math.max(margen, window.innerHeight - ventana.offsetHeight - margen);
                posX = Math.min(Math.max(margen, Math.round(moveEvent.clientX - startX)), maxX);
                posY = Math.min(Math.max(margen, Math.round(moveEvent.clientY - startY)), maxY);
                ventana.style.left = posX + 'px';
                ventana.style.top = posY + 'px';
            }

            function onMouseUp() {
                isDragging = false;
                document.removeEventListener('mousemove', onMouseMove);
                document.removeEventListener('mouseup', onMouseUp);
            }

            document.addEventListener('mousemove', onMouseMove);
            document.addEventListener('mouseup', onMouseUp);
        });
    }
</script>

</body>
</html>