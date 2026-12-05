<?php
// 1. Iniciar sesión y validar autenticación
session_start();

if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

require_once 'config/conexion.php';

// Helper para formato en pesos mexicanos
function formatoPesos($monto, $con_decimales = true) {
    if ($monto === null || $monto === '') return '$0.00';
    $decimales = $con_decimales ? 2 : 0;
    return '$' . number_format((float)$monto, $decimales, '.', ',');
}

// RECUPERAR MENSAJES DE LA SESIÓN
$mensaje = $_SESSION['mensaje'] ?? "";
$tipo_mensaje = $_SESSION['tipo_mensaje'] ?? "";

unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);

$id_usuario_actual = $_SESSION['id_usuario'];

// 2. Validar Turno Abierto
$stmt_turno = $pdo->prepare("SELECT id_turno FROM turnos WHERE id_usuario = :id_usuario AND estatus = 'abierto' LIMIT 1");
$stmt_turno->execute(['id_usuario' => $id_usuario_actual]);
$turno_activo = $stmt_turno->fetch();

$id_turno_actual = $turno_activo ? $turno_activo['id_turno'] : null;

// 3. Procesar Liquidación de Pago Pendiente (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'liquidar_pendiente') {
        if (!$id_turno_actual) {
            $_SESSION['mensaje'] = "Error: Debes abrir un turno para liquidar servicios.";
            $_SESSION['tipo_mensaje'] = "error";
        } else {
            $id_pago     = $_POST['id_pago'] ?? null;
            $metodo_pago = $_POST['metodo_pago_liquidar'] ?? 'Efectivo';

            if ($id_pago) {
                try {
                    $sql_upd = "UPDATE pagos_servicios 
                                SET estado_pago = 'Pagado',
                                    metodo_pago = :metodo_pago, 
                                    id_turno = :id_turno, 
                                    id_usuario = :id_usuario, 
                                    fecha_pago = NOW() 
                                WHERE id_pago = :id_pago";
                    $stmt_u = $pdo->prepare($sql_upd);
                    $stmt_u->execute([
                        'metodo_pago' => $metodo_pago,
                        'id_turno'    => $id_turno_actual,
                        'id_usuario'  => $id_usuario_actual,
                        'id_pago'     => $id_pago
                    ]);

                    $_SESSION['mensaje'] = "¡El servicio #" . $id_pago . " fue liquidado correctamente (" . $metodo_pago . ")!";
                    $_SESSION['tipo_mensaje'] = "exito";
                } catch (Exception $e) {
                    $_SESSION['mensaje'] = "Error al actualizar pago: " . $e->getMessage();
                    $_SESSION['tipo_mensaje'] = "error";
                }
            }
        }
        header("Location: historial_ventas.php");
        exit;
    }
}

// 4. Obtener Historial Completo de Servicios
$sql_pagos = "SELECT ps.*, s.nombre_servicio, s.tipo_servicio, u.nombre_completo AS atendido_por,
                     h.numero_habitacion, hu.nombre AS nombre_huesped, hu.apellido_p AS apellido_huesped
              FROM pagos_servicios ps
              INNER JOIN servicios s ON ps.id_servicio = s.id_servicio
              LEFT JOIN estancias e ON ps.id_estancia = e.id_estancia
              LEFT JOIN habitaciones h ON e.id_habitacion = h.id_habitacion
              LEFT JOIN huesped hu ON e.id_huesped = hu.id_huesped
              LEFT JOIN usuarios u ON ps.id_usuario = u.id_usuario
              ORDER BY ps.id_pago DESC";
$stmt_pagos = $pdo->query($sql_pagos);
$historial_pagos = $stmt_pagos->fetchAll();

include 'includes/header.php';
?>

<style>
    body {
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
    }

    input,
    textarea {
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
        backface-visibility: hidden;
        -webkit-backface-visibility: hidden;
    }

    .scroll-visible {
        scrollbar-width: thin;
        scrollbar-color: #9ca3af #f3f4f6;
    }
    .scroll-visible::-webkit-scrollbar {
        width: 8px;
        height: 8px;
    }
    .scroll-visible::-webkit-scrollbar-track {
        background: #f3f4f6;
        border-radius: 6px;
    }
    .scroll-visible::-webkit-scrollbar-thumb {
        background: #9ca3af;
        border-radius: 6px;
    }
    .scroll-visible::-webkit-scrollbar-thumb:hover {
        background: #6b7280;
    }

    @keyframes modalPopIn {
        0% {
            opacity: 0;
            transform: translate3d(var(--pos-x), var(--pos-y), 0) scale(0.95);
        }
        100% {
            opacity: 1;
            transform: translate3d(var(--pos-x), var(--pos-y), 0) scale(1);
        }
    }
    .animate-modal-open {
        animation: modalPopIn 0.2s cubic-bezier(0.16, 1, 0.3, 1) forwards;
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

    <!-- Encabezado, barra de búsqueda y botones de acción -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Historial de Ventas y Consumos de Servicios</h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Consulta cargos a habitación o ventas directas y revisa el estatus de cada consumo.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto justify-end">
            <div class="relative flex items-center w-full sm:w-64">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                </span>
                <input type="text" id="buscarHistorial" onkeyup="filtrarHistorial()" placeholder="Buscar habitación, huésped, servicio..."
                       class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-600 transition-all shadow-sm">
            </div>

            <a href="servicios.php" class="px-3 py-1.5 bg-[#014d4e] hover:bg-[#013b3c] text-white text-xs font-semibold rounded-xl transition-colors shadow-sm flex items-center gap-2">
                <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                <span>Regresar</span>
            </a>
        </div>
    </div>

    <!-- Tarjeta principal con filtros y tabla -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-3">
            <div>
                <span class="text-xs md:text-sm font-semibold text-gray-800">Registro de Consumos y Cobros</span>
                <p class="text-[11px] text-gray-400">Consulta cargos a habitación o ventas directas y revisa el estatus de cada consumo.</p>
            </div>

            <div class="flex flex-wrap items-center gap-1">
                <span class="inline-flex items-center mr-1.5">
                    <img src="icons/filtrar.png" alt="Filtrar estatus" class="w-4 h-4 object-contain">
                </span>
                <button type="button" class="btn-filtro-estatus px-3 py-1 rounded-lg text-xs font-semibold bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm transition-all cursor-pointer" onclick="seleccionarEstatus('todos', this)">Todos</button>
                <button type="button" class="btn-filtro-estatus px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer" onclick="seleccionarEstatus('pendiente', this)">Pendientes</button>
                <button type="button" class="btn-filtro-estatus px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer" onclick="seleccionarEstatus('pagado', this)">Pagados</button>
            </div>
        </div>

        <div class="overflow-x-auto overflow-y-scroll max-h-[520px] scroll-visible border border-gray-200 rounded-lg">
            <table id="tablaHistorialVentas" class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                    <tr>
                        <th class="p-3 font-semibold">#Id</th>
                        <th class="p-3 font-semibold">Habitación / Huésped</th>
                        <th class="p-3 font-semibold">Servicio</th>
                        <th class="p-3 font-semibold">Total Registrado</th>
                        <th class="p-3 font-semibold">Estatus</th>
                        <th class="p-3 font-semibold">Método Pago</th>
                        <th class="p-3 font-semibold">Turno / Vendedor</th>
                        <th class="p-3 font-semibold">Fecha de Venta</th>
                    </tr>
                </thead>
                <tbody class="text-[11px] divide-y divide-gray-200">
                    <?php if (count($historial_pagos) > 0): ?>
                        <?php foreach ($historial_pagos as $p): ?>
                            <?php $es_pagado = ($p['estado_pago'] === 'Pagado'); ?>
                            <tr data-estatus="<?php echo strtolower(trim($p['estado_pago'])); ?>" class="hover:bg-gray-50/80 transition-colors">
                                <td class="p-3 font-mono font-semibold text-gray-800 align-middle whitespace-nowrap">#<?php echo (int)$p['id_pago']; ?></td>
                                <td class="p-3 align-middle">
                                    <?php if ($p['numero_habitacion']): ?>
                                        <span class="font-mono font-bold text-gray-900">Hab. <?php echo htmlspecialchars($p['numero_habitacion']); ?></span><br>
                                        <span class="text-[10px] text-gray-500"><?php echo htmlspecialchars($p['nombre_huesped'] . ' ' . $p['apellido_huesped']); ?></span>
                                    <?php else: ?>
                                        <span class="inline-block px-2 py-0.5 bg-gray-100 text-gray-500 border border-gray-200 rounded-md text-[10px]">Venta Directa</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3 font-semibold text-gray-900 align-middle"><?php echo htmlspecialchars($p['nombre_servicio']); ?></td>
                                <td class="p-3 font-mono font-bold text-gray-900 align-middle whitespace-nowrap"><?php echo formatoPesos($p['monto']); ?></td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <?php if ($es_pagado): ?>
                                        <span class="font-semibold text-emerald-600">Pagado</span>
                                    <?php else: ?>
                                        <span class="font-semibold text-red-600">Pendiente</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3 text-gray-700 align-middle whitespace-nowrap"><?php echo htmlspecialchars($p['metodo_pago']); ?></td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <span class="font-mono font-semibold text-gray-800">Turno #<?php echo htmlspecialchars($p['id_turno'] ?? 'N/A'); ?></span><br>
                                    <span class="text-[10px] text-gray-500">(<?php echo htmlspecialchars($p['atendido_por'] ?? 'N/A'); ?>)</span>
                                </td>
                                <td class="p-3 font-mono text-[10px] text-gray-500 align-middle whitespace-nowrap"><?php echo htmlspecialchars($p['fecha_pago']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="p-6 text-center text-gray-400">No hay registros de ventas.</td>
                        </tr>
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
    let estatusSeleccionado = 'todos';
    const turnoAbierto = <?php echo $id_turno_actual ? 'true' : 'false'; ?>;

    function normalizarTexto(texto) {
        return String(texto ?? '')
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase()
            .trim();
    }

    function escaparHtml(texto) {
        return String(texto ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function mostrarNotificacion(mensaje, tipo = 'success') {
        const contenedor = document.getElementById('contenedorNotificaciones');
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
        <?php if (!empty($mensaje)): ?>
            mostrarNotificacion(
                <?php echo json_encode($mensaje, JSON_UNESCAPED_UNICODE); ?>,
                <?php echo json_encode($tipo_mensaje === 'exito' ? 'success' : 'error'); ?>
            );
        <?php elseif (!$id_turno_actual): ?>
            mostrarNotificacion('ATENCIÓN: No tienes un turno abierto. Abre un turno para liquidar cobros pendientes.', 'error');
        <?php endif; ?>
    });

    function posicionarVentanaFlotante(ventanaHtml, contenedor, anchoEstimado = 400, altoEstimado = 300) {
        const ventanasAbiertas = contenedor.querySelectorAll('.ventana-modal').length;
        const centroBaseX = Math.round((window.innerWidth / 2) - (anchoEstimado / 2));
        const centroBaseY = Math.round((window.innerHeight / 2) - (altoEstimado / 2));

        let startXPos, startYPos;
        if (ventanasAbiertas === 0) {
            startXPos = centroBaseX;
            startYPos = centroBaseY;
        } else {
            const cascadeOffset = (ventanasAbiertas % 12) * 35;
            startXPos = centroBaseX + cascadeOffset;
            startYPos = centroBaseY + cascadeOffset;
        }

        zIndexCounter++;

        ventanaHtml.style.setProperty('--pos-x', startXPos + 'px');
        ventanaHtml.style.setProperty('--pos-y', startYPos + 'px');
        ventanaHtml.style.zIndex = zIndexCounter;

        ventanaHtml.addEventListener('animationend', () => {
            ventanaHtml.classList.remove('animate-modal-open');
            ventanaHtml.style.opacity = '1';
            ventanaHtml.style.transform = `translate3d(${startXPos}px, ${startYPos}px, 0px)`;
        }, { once: true });
    }

    function configurarVentanaFlotante(ventana) {
        ventana.addEventListener('mousedown', () => {
            zIndexCounter++;
            ventana.style.zIndex = zIndexCounter;
        });

        ventana.querySelectorAll('.btn-cerrar').forEach(btn => {
            btn.addEventListener('click', () => {
                ventana.remove();
            });
        });

        let isDragging = false;
        let startX = 0, startY = 0;
        let posX = Math.round(parseFloat(ventana.style.getPropertyValue('--pos-x')) || 0);
        let posY = Math.round(parseFloat(ventana.style.getPropertyValue('--pos-y')) || 0);

        ventana.addEventListener('mousedown', (e) => {
            if (e.target.tagName === 'BUTTON' || e.target.closest('button') || e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT' || e.target.tagName === 'TEXTAREA') {
                return;
            }

            e.preventDefault();
            isDragging = true;

            if (ventana.classList.contains('animate-modal-open')) {
                ventana.classList.remove('animate-modal-open');
                ventana.style.opacity = '1';
                ventana.style.transform = `translate3d(${posX}px, ${posY}px, 0px)`;
            }

            startX = e.clientX - posX;
            startY = e.clientY - posY;

            function onMouseMove(moveEvent) {
                if (!isDragging) return;
                posX = Math.round(moveEvent.clientX - startX);
                posY = Math.round(moveEvent.clientY - startY);
                ventana.style.transform = `translate3d(${posX}px, ${posY}px, 0px)`;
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

    function seleccionarEstatus(estatus, btnElement) {
        estatusSeleccionado = normalizarTexto(estatus);

        document.querySelectorAll('.btn-filtro-estatus').forEach(btn => {
            btn.className = 'btn-filtro-estatus px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer';
        });

        if (btnElement) {
            btnElement.className = 'btn-filtro-estatus px-3 py-1 rounded-lg text-xs font-semibold bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm transition-all cursor-pointer';
        }

        filtrarHistorial();
    }

    function filtrarHistorial() {
        const input = document.getElementById('buscarHistorial');
        const termino = normalizarTexto(input ? input.value : '');
        const filas = document.querySelectorAll('#tablaHistorialVentas tbody tr[data-estatus]');

        filas.forEach(fila => {
            const textoFila = normalizarTexto(fila.textContent || fila.innerText);
            const estatusFila = normalizarTexto(fila.getAttribute('data-estatus'));

            const coincideTexto = termino === '' ? true : textoFila.includes(termino);
            const coincideEstatus = (estatusSeleccionado === '' || estatusSeleccionado === 'todos')
                ? true
                : estatusFila === estatusSeleccionado;

            fila.style.display = (coincideTexto && coincideEstatus) ? '' : 'none';
        });
    }
</script>

</body>
</html>