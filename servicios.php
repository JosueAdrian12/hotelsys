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
$abrir_ticket = !empty($_SESSION['abrir_ticket_servicio']);

unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje'], $_SESSION['abrir_ticket_servicio']);

$id_usuario_actual = $_SESSION['id_usuario'];
$rol_usuario = isset($_SESSION['rol']) ? strtolower(trim($_SESSION['rol'])) : '';
$es_administrador = ($rol_usuario === 'administrador');

// 2. Validar Turno Abierto
$stmt_turno = $pdo->prepare("SELECT id_turno FROM turnos WHERE id_usuario = :id_usuario AND estatus = 'abierto' LIMIT 1");
$stmt_turno->execute(['id_usuario' => $id_usuario_actual]);
$turno_activo = $stmt_turno->fetch();

$id_turno_actual = $turno_activo ? $turno_activo['id_turno'] : null;

// 3. Procesar Registro de Venta, Edición o Eliminación de Servicio (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'editar_servicio') {
        header('Content-Type: application/json');
        if (!$es_administrador) {
            echo json_encode(['success' => false, 'message' => 'No tienes permisos para editar servicios.']);
            exit;
        }
        try {
            $id_servicio     = (int)($_POST['id_servicio'] ?? 0);
            $tipo_servicio   = trim($_POST['tipo_servicio'] ?? '');
            $nombre_servicio = trim($_POST['nombre_servicio'] ?? '');
            $descripcion     = trim($_POST['descripcion'] ?? '');
            $precio          = (float)($_POST['precio'] ?? 0.00);

            if ($id_servicio <= 0 || $nombre_servicio === '') {
                echo json_encode(['success' => false, 'message' => 'Ingresa un nombre de servicio válido.']);
                exit;
            }

            if ($precio < 0 || $precio > 9999.99) {
                echo json_encode(['success' => false, 'message' => 'Ingresa un precio válido (entre $0.00 y $9,999.99).']);
                exit;
            }

            $stmt = $pdo->prepare("UPDATE servicios SET tipo_servicio = ?, nombre_servicio = ?, descripcion = ?, precio = ? WHERE id_servicio = ?");
            $stmt->execute([$tipo_servicio, $nombre_servicio, $descripcion, $precio, $id_servicio]);

            echo json_encode(['success' => true, 'message' => 'El servicio se actualizó con éxito.']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Error al actualizar el servicio: ' . $e->getMessage()]);
        }
        exit;
    }

    if ($accion === 'eliminar_servicio') {
        header('Content-Type: application/json');
        if (!$es_administrador) {
            echo json_encode(['success' => false, 'message' => 'No tienes permisos para eliminar servicios.']);
            exit;
        }
        try {
            $id_servicio = (int)($_POST['id_servicio'] ?? 0);

            if ($id_servicio <= 0) {
                echo json_encode(['success' => false, 'message' => 'Servicio no válido.']);
                exit;
            }

            $stmt = $pdo->prepare("DELETE FROM servicios WHERE id_servicio = ?");
            $stmt->execute([$id_servicio]);

            echo json_encode(['success' => true, 'message' => 'El servicio se eliminó correctamente.']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'No se puede eliminar el servicio porque tiene ventas registradas.']);
        }
        exit;
    }

    if (!$id_turno_actual) {
        $_SESSION['mensaje'] = "Error: Debes abrir un turno para realizar o cobrar servicios.";
        $_SESSION['tipo_mensaje'] = "error";
        header("Location: servicios.php");
        exit;
    } else {

        if ($accion === 'registrar_venta_servicios') {
            $id_estancia = !empty($_POST['id_estancia']) ? $_POST['id_estancia'] : null;
            $estado_pago = $_POST['estado_pago'] ?? 'Pagado';
            $metodo_pago = $_POST['metodo_pago'] ?? 'Efectivo';
            $items_json  = $_POST['items_json'] ?? '[]';
            $items       = json_decode($items_json, true);

            if (!is_array($items) || count($items) === 0) {
                $_SESSION['mensaje'] = "Selecciona al menos un servicio para registrar la venta.";
                $_SESSION['tipo_mensaje'] = "error";
                header("Location: servicios.php");
                exit;
            }

            try {
                $pdo->beginTransaction();
                $total_general = 0.00;
                $total_unidades = 0;
                $items_registrados = [];

                $sql_p = "INSERT INTO pagos_servicios (id_servicio, id_estancia, estado_pago, metodo_pago, monto, fecha_pago, id_usuario, id_turno)
                          VALUES (:id_servicio, :id_estancia, :estado_pago, :metodo_pago, :monto, NOW(), :id_usuario, :id_turno)";
                $stmt_p = $pdo->prepare($sql_p);

                $sql_info_srv = $pdo->prepare("SELECT nombre_servicio, descripcion FROM servicios WHERE id_servicio = ? LIMIT 1");

                foreach ($items as $item) {
                    $id_servicio     = isset($item['id_servicio']) ? (int)$item['id_servicio'] : 0;
                    $precio_unitario = isset($item['precio']) ? (float)$item['precio'] : 0.00;
                    $cantidad        = isset($item['cantidad']) ? (int)$item['cantidad'] : 1;

                    if ($id_servicio <= 0 || $cantidad < 1 || $precio_unitario < 0) {
                        continue;
                    }

                    $monto_item = $precio_unitario * $cantidad;
                    $stmt_p->execute([
                        'id_servicio' => $id_servicio,
                        'id_estancia' => $id_estancia,
                        'estado_pago' => $estado_pago,
                        'metodo_pago' => $metodo_pago,
                        'monto'       => $monto_item,
                        'id_usuario'  => $id_usuario_actual,
                        'id_turno'    => $id_turno_actual
                    ]);

                    $sql_info_srv->execute([$id_servicio]);
                    $srv_db = $sql_info_srv->fetch();

                    $items_registrados[] = [
                        'id_servicio' => $id_servicio,
                        'nombre'      => $srv_db['nombre_servicio'] ?? ($item['nombre'] ?? 'Servicio'),
                        'descripcion' => $srv_db['descripcion'] ?? ($item['descripcion'] ?? ''),
                        'precio'      => $precio_unitario,
                        'cantidad'    => $cantidad
                    ];

                    $total_general += $monto_item;
                    $total_unidades += $cantidad;
                }

                if ($total_unidades < 1) {
                    $pdo->rollBack();
                    $_SESSION['mensaje'] = "No se encontraron servicios válidos en la selección.";
                    $_SESSION['tipo_mensaje'] = "error";
                    header("Location: servicios.php");
                    exit;
                }

                $pdo->commit();
                $_SESSION['ticket_servicio_datos'] = [
                    'id_estancia' => $id_estancia,
                    'estado_pago' => $estado_pago,
                    'metodo_pago' => $metodo_pago,
                    'fecha'       => date('Y-m-d H:i:s'),
                    'items'       => $items_registrados
                ];
                $_SESSION['abrir_ticket_servicio'] = true;
                $_SESSION['mensaje'] = "Servicio registrado con éxito";
                $_SESSION['tipo_mensaje'] = "exito";
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $_SESSION['mensaje'] = "Error al registrar la venta: " . $e->getMessage();
                $_SESSION['tipo_mensaje'] = "error";
            }

            header("Location: servicios.php");
            exit;
        }
    }
}

// 4. Obtener catálogo de servicios
$stmt_servicios = $pdo->query("SELECT * FROM servicios ORDER BY id_servicio DESC");
$servicios = $stmt_servicios->fetchAll();

// 5. Obtener Estancias Activas (Habitaciones Ocupadas)
$sql_estancias = "SELECT e.id_estancia, h.numero_habitacion, hu.nombre, hu.apellido_p 
                  FROM estancias e
                  INNER JOIN habitaciones h ON e.id_habitacion = h.id_habitacion
                  INNER JOIN huesped hu ON e.id_huesped = hu.id_huesped
                  WHERE e.estatus_estancia = 'Activa'
                  ORDER BY h.numero_habitacion ASC";
$stmt_est = $pdo->query($sql_estancias);
$estancias_activas = $stmt_est->fetchAll();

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

    @keyframes parpadeoFilaNueva {
        0%, 100% { background-color: transparent; }
        20%, 60% { background-color: rgba(16, 185, 129, 0.28); }
        40%, 80% { background-color: rgba(16, 185, 129, 0.08); }
    }
    .animate-fila-nueva {
        animation: parpadeoFilaNueva 2.4s ease-in-out 2;
    }
</style>

<!-- CONTENEDOR PARA NOTIFICACIONES FLOTANTES (TOASTS) -->
<div id="contenedorNotificaciones" class="fixed top-5 right-5 z-[9999] flex flex-col gap-2 pointer-events-none"></div>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

    <!-- Encabezado izquierdo (título + subtítulo), barra de búsqueda y botones de acción -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Gestión y Venta de Servicios</h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Registra cobros o cargos a habitación de servicios adicionales y consulta el catálogo disponible.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto justify-end">
            <div class="relative flex items-center w-full sm:w-32">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                </span>
                <input type="text" id="buscarServicio" onkeyup="filtrarServicios()" placeholder="Buscar..."
                       class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-600 transition-all shadow-sm">
            </div>

            <button type="button" onclick="abrirModalNuevoServicio()" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                <span>+ Nuevo Servicio</span>
            </button>

            <a href="historial_ventas.php" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                <img src="icons/lista.png" alt="Historial de Ventas" class="w-3.5 h-3.5 object-contain">
                <span>Historial de Ventas</span>
            </a>

            <button type="button" onclick="history.back()" style="background-color: #014d4e; color: #ffffff;" class="px-3 py-1.5 text-xs font-semibold rounded-xl hover:opacity-95 transition-opacity shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                <span>Regresar</span>
            </button>
        </div>
    </div>

    <!-- DISPOSICIÓN 70% CATÁLOGO / 30% RESUMEN DE SELECCIÓN -->
    <div class="flex flex-col lg:flex-row gap-4 lg:items-stretch">

        <!-- 70% ANCHO: Filtros por categoría y Catálogo de Servicios -->
        <div class="w-full lg:w-[70%] lg:min-h-[540px] bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-3">
                <div>
                    <span class="text-xs md:text-sm font-semibold text-gray-800">Catálogo de Servicios</span>
                    <p class="text-[11px] text-gray-400">Haz clic en un servicio para sumarlo al resumen de venta.</p>
                </div>

                <!-- Botones de filtro por categoría -->
                <div class="flex flex-wrap items-center gap-1">
                    <span class="inline-flex items-center mr-1.5">
                        <img src="icons/filtrar.png" alt="Filtrar" class="w-4 h-4 object-contain">
                    </span>
                    <button type="button" data-categoria="todos" class="btn-filtro-cat px-3 py-1 rounded-lg text-xs font-semibold bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm transition-all cursor-pointer" onclick="seleccionarCategoria('todos', this)">Todos</button>
                    <button type="button" data-categoria="restaurante" class="btn-filtro-cat px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer" onclick="seleccionarCategoria('restaurante', this)">Restaurante</button>
                    <button type="button" data-categoria="bar" class="btn-filtro-cat px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer" onclick="seleccionarCategoria('bar', this)">Bar</button>
                    <button type="button" data-categoria="lavanderia" class="btn-filtro-cat px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer" onclick="seleccionarCategoria('lavanderia', this)">Lavandería</button>
                    <button type="button" data-categoria="spa" class="btn-filtro-cat px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer" onclick="seleccionarCategoria('spa', this)">Spa</button>
                </div>
            </div>

            <div id="contenedorScrollTablaServicios" class="overflow-x-auto overflow-y-scroll max-h-[450px] scroll-visible border border-gray-200 rounded-lg">
                <table id="tablaCatServicios" class="w-full text-left border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                        <tr>
                            <th class="p-3 font-semibold">Categoría</th>
                            <th class="p-3 font-semibold">Servicio</th>
                            <th class="p-3 font-semibold">Descripción</th>
                            <th class="p-3 font-semibold">Precio Unit.</th>
                            <?php if ($es_administrador): ?>
                                <th class="p-3 font-semibold text-center w-28">Acciones</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="text-[11px] divide-y divide-gray-200">
                        <?php if (count($servicios) > 0): ?>
                            <?php foreach ($servicios as $idx => $s): ?>
                                <tr data-nombre-servicio="<?php echo htmlspecialchars(mb_strtolower(trim($s['nombre_servicio']), 'UTF-8'), ENT_QUOTES); ?>"
                                    data-indice-fila="<?php echo $idx; ?>"
                                    onclick="agregarServicioAlCarrito(<?php echo $s['id_servicio']; ?>, <?php echo htmlspecialchars(json_encode($s['nombre_servicio']), ENT_QUOTES); ?>, <?php echo htmlspecialchars(json_encode($s['tipo_servicio']), ENT_QUOTES); ?>, <?php echo (float)$s['precio']; ?>, <?php echo htmlspecialchars(json_encode($s['descripcion'] ?? ''), ENT_QUOTES); ?>)"
                                    class="<?php echo $id_turno_actual ? 'hover:bg-emerald-50/50 cursor-pointer' : 'opacity-70 cursor-not-allowed'; ?> transition-colors">
                                    <td class="p-3 align-middle">
                                        <span class="inline-block px-2.5 py-0.5 bg-gray-100 text-gray-700 border border-gray-200 font-semibold rounded-md text-[10px]">
                                            <?php echo htmlspecialchars($s['tipo_servicio']); ?>
                                        </span>
                                    </td>
                                    <td class="p-3 font-semibold text-gray-900 align-middle"><?php echo htmlspecialchars($s['nombre_servicio']); ?></td>
                                    <td class="p-3 text-gray-600 align-middle max-w-xs"><?php echo htmlspecialchars($s['descripcion'] ?? ''); ?></td>
                                    <td class="p-3 font-mono font-semibold text-gray-800 align-middle"><?php echo formatoPesos($s['precio']); ?></td>
                                    <?php if ($es_administrador): ?>
                                        <td class="p-3 text-center align-middle whitespace-nowrap" onclick="event.stopPropagation();">
                                            <div class="inline-flex items-center justify-center gap-3">
                                                <button type="button"
                                                        onclick='abrirModalEditarServicio({
                                                            id: "<?php echo $s['id_servicio']; ?>",
                                                            tipo: <?php echo json_encode($s['tipo_servicio']); ?>,
                                                            nombre: <?php echo json_encode($s['nombre_servicio']); ?>,
                                                            descripcion: <?php echo json_encode($s['descripcion'] ?? ''); ?>,
                                                            precio: "<?php echo $s['precio']; ?>"
                                                        })'
                                                        title="Editar servicio"
                                                        class="transform hover:scale-125 transition-transform duration-200 ease-in-out cursor-pointer">
                                                    <img src="icons/editar.png" alt="Editar" class="w-4 h-4 object-contain">
                                                </button>
                                                <button type="button"
                                                        onclick='abrirModalEliminarServicio({
                                                            id: "<?php echo $s['id_servicio']; ?>",
                                                            nombre: <?php echo json_encode($s['nombre_servicio']); ?>
                                                        })'
                                                        title="Eliminar servicio"
                                                        class="transform hover:scale-125 transition-transform duration-200 ease-in-out cursor-pointer">
                                                    <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                                                </button>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo $es_administrador ? '5' : '4'; ?>" class="p-5 text-center text-gray-400">No hay servicios registrados en el catálogo.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 30% ANCHO: Contenedor nuevo para sumar servicios seleccionados -->
        <div class="w-full lg:w-[30%] lg:min-h-[540px] bg-white border border-gray-200 rounded-xl p-5 shadow-sm flex flex-col justify-between space-y-4 text-xs text-gray-600 lg:sticky lg:top-4">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <div class="flex items-center gap-2">
                    <img src="icons/lista.png" alt="Servicios Seleccionados" class="w-4 h-4 object-contain">
                    <h3 class="text-xs md:text-sm font-semibold text-gray-800">Servicios Seleccionados</h3>
                </div>
                <button type="button" onclick="limpiarCarritoServicios()" id="btnLimpiarCarrito"
                        class="text-[11px] font-semibold text-gray-400 hover:text-red-600 transition-colors cursor-pointer hidden">
                    Limpiar
                </button>
            </div>

            <form action="servicios.php" method="POST" id="formVentaSeleccionados" class="flex-1 flex flex-col justify-between space-y-4">
                <input type="hidden" name="accion" value="registrar_venta_servicios">
                <input type="hidden" name="items_json" id="inputItemsJson" value="[]">
                <input type="hidden" name="id_estancia" id="id_estancia">

                <!-- Lista dinámica de servicios sumados -->
                <div id="listaServiciosSeleccionados" class="space-y-2 min-h-[210px] max-h-52 overflow-y-auto scroll-visible pr-1 flex flex-col">
                    <div id="carritoVacioEstado" class="flex-1 py-8 px-4 text-center border border-dashed border-gray-200 rounded-xl text-gray-400 text-[11px] flex items-center justify-center">
                        Aún no has agregado servicios. Haz clic en alguno de la tabla para sumarlo aquí.
                    </div>
                </div>

                <div class="space-y-4">
                    <!-- Total acumulado -->
                    <div class="flex items-center justify-between pt-2.5 border-t border-gray-100 text-gray-800">
                        <span class="text-sm font-bold">Total a pagar:</span>
                        <strong id="totalCarritoDisplay" class="font-mono font-bold text-gray-900 text-lg">$0.00</strong>
                    </div>

                    <!-- Estatus de Pago -->
                    <div class="space-y-1">
                        <label for="estado_pago" class="block font-semibold text-gray-700">Estatus de Pago:</label>
                        <select id="estado_pago" name="estado_pago" onchange="actualizarEstadoMetodoPago()"
                                class="w-full px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-600 transition-all shadow-sm">
                            <option value="" selected disabled>Seleccionar</option>
                            <option value="Pagado">Pagar ahora</option>
                            <option value="Pendiente">Pendiente (Cargo a la cuenta)</option>
                        </select>
                    </div>

                    <!-- Método de Pago -->
                    <div class="space-y-1">
                        <label for="metodo_pago" class="block font-semibold text-gray-700">Método de Pago:</label>
                        <select id="metodo_pago" name="metodo_pago" disabled onchange="actualizarEstadoBotonSiguiente()"
                                class="w-full px-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-600 transition-all shadow-sm disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed">
                            <option value="" selected disabled>Seleccionar</option>
                            <option value="Efectivo">Efectivo</option>
                            <option value="Trasferencia">Transferencia</option>
                        </select>
                    </div>

                    <!-- Botón Siguiente (abre modal de habitaciones para cargar el servicio) -->
                    <div class="pt-1">
                        <button type="button" id="btnSiguienteVentaCarrito" onclick="abrirModalSeleccionarHabitacion()" disabled
                                class="w-full px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white text-xs font-semibold rounded-xl transition-colors shadow-sm disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                            Siguiente
                        </button>
                    </div>
                </div>
            </form>
        </div>

    </div>

</div>
</main>
</div>

<!-- CONTENEDOR GLOBAL DE MODALES -->
<div id="contenedorModales" class="fixed inset-0 z-50 pointer-events-none overflow-hidden"></div>

<script>
    let zIndexCounter = 100;
    let categoriaSeleccionada = '';
    let carritoServicios = [];
    const turnoAbierto = <?php echo $id_turno_actual ? 'true' : 'false'; ?>;
    const estanciasActivas = <?php echo json_encode($estancias_activas, JSON_UNESCAPED_UNICODE); ?>;

    function normalizarTexto(texto) {
        return String(texto ?? '')
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase()
            .trim();
    }

    function actualizarEstadoBotonSiguiente() {
        const btnSiguiente = document.getElementById('btnSiguienteVentaCarrito');
        const selectEstatus = document.getElementById('estado_pago');
        const selectMetodo = document.getElementById('metodo_pago');
        if (!btnSiguiente || !selectEstatus || !selectMetodo) return;

        const tieneServicios = turnoAbierto && carritoServicios.length > 0;
        const estatusVal = selectEstatus.value;
        const metodoVal = selectMetodo.value;

        let pagoValido = false;
        if (estatusVal === 'Pagado') {
            pagoValido = metodoVal !== '';
        } else if (estatusVal === 'Pendiente') {
            pagoValido = true;
        }

        btnSiguiente.disabled = !(tieneServicios && pagoValido);
    }

    function actualizarEstadoMetodoPago() {
        const selectEstatus = document.getElementById('estado_pago');
        const selectMetodo = document.getElementById('metodo_pago');
        if (!selectEstatus || !selectMetodo) return;

        if (selectEstatus.value === 'Pagado') {
            selectMetodo.disabled = false;
        } else {
            selectMetodo.disabled = true;
            selectMetodo.value = '';
        }

        actualizarEstadoBotonSiguiente();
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
        toast.innerHTML = `<span>${mensaje}</span>`;

        contenedor.appendChild(toast);

        setTimeout(() => {
            toast.remove();
        }, 4000);
    }

    function restaurarFiltroCategoriaGuardado() {
        const categoriaGuardada = sessionStorage.getItem('filtroCategoriaServicioActivo');
        if (!categoriaGuardada) {
            filtrarServicios();
            return;
        }
        sessionStorage.removeItem('filtroCategoriaServicioActivo');

        const btnCoincidente = document.querySelector(`.btn-filtro-cat[data-categoria="${categoriaGuardada}"]`);
        if (btnCoincidente) {
            seleccionarCategoria(categoriaGuardada, btnCoincidente);
        } else {
            filtrarServicios();
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        actualizarEstadoMetodoPago();
        actualizarEstadoBotonSiguiente();

        <?php if ($abrir_ticket): ?>
            abrirModalTicketServicio();
        <?php endif; ?>

        <?php if (!empty($mensaje)): ?>
            mostrarNotificacion(
                <?php echo json_encode($mensaje, JSON_UNESCAPED_UNICODE); ?>,
                <?php echo json_encode($tipo_mensaje === 'exito' ? 'success' : 'error'); ?>
            );
        <?php elseif (!$id_turno_actual): ?>
            mostrarNotificacion('ATENCIÓN: No tienes un turno abierto. Abre un turno para procesar cobros o registrar atenciones.', 'error');
        <?php endif; ?>

        restaurarFiltroCategoriaGuardado();

        const servicioResaltar = sessionStorage.getItem('nuevoServicioAgregado') || sessionStorage.getItem('servicioEditadoRecientemente');
        if (servicioResaltar) {
            sessionStorage.removeItem('nuevoServicioAgregado');
            sessionStorage.removeItem('servicioEditadoRecientemente');
            const filas = document.querySelectorAll('#tablaCatServicios tbody tr[data-nombre-servicio]');
            const filaCoincidente = Array.from(filas).find(
                fila => fila.getAttribute('data-nombre-servicio') === normalizarTexto(servicioResaltar)
            );
            if (filaCoincidente) {
                filaCoincidente.classList.add('animate-fila-nueva');
                filaCoincidente.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                setTimeout(() => {
                    filaCoincidente.classList.remove('animate-fila-nueva');
                }, 4800);
            }
        }
    });

    function formatearPesosJs(monto) {
        const num = Number(monto) || 0;
        return '$' + num.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
    }

    function escaparHtml(texto) {
        return String(texto ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // --- VENTANA FLOTANTE PARA VISUALIZAR E IMPRIMIR EL TICKET ---
    function abrirModalTicketServicio() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-ticket-servicio';
        const idIframe = 'iframeTicketServicio';

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-sm w-full overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 540);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/lista.png" alt="Ticket" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Ticket de Servicio</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
            </div>

            <div class="bg-gray-50 p-2">
                <iframe id="${idIframe}" src="reportes/ticket_servicio.php?modal=1"
                        class="w-full h-[410px] border border-gray-200 rounded-xl bg-white"></iframe>
            </div>

            <div class="px-5 py-3 bg-white border-t border-gray-200 flex justify-end gap-2 text-xs">
                <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cerrar</button>
                <button type="button" id="btnImprimirTicketModal"
                        class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg font-semibold transition-colors cursor-pointer">
                    Imprimir
                </button>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#btnImprimirTicketModal').addEventListener('click', function() {
            const iframe = document.getElementById(idIframe);
            if (iframe && iframe.contentWindow) {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }
        });
    }

    // --- VENTANA FLOTANTE PARA SELECCIONAR HABITACIÓN AL PRESIONAR SIGUIENTE ---
    function abrirModalSeleccionarHabitacion() {
        if (!turnoAbierto) {
            mostrarNotificacion('No tienes un turno abierto.', 'error');
            return;
        }
        if (carritoServicios.length === 0) {
            mostrarNotificacion('Selecciona al menos un servicio antes de continuar.', 'error');
            return;
        }

        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-seleccionar-habitacion';

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-md w-full overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 448, 460);

        let filasHtml = '';
        if (estanciasActivas.length > 0) {
            estanciasActivas.forEach(est => {
                const nombreCompleto = `${est.nombre ?? ''} ${est.apellido_p ?? ''}`.trim();
                filasHtml += `
                    <tr class="fila-hab hover:bg-emerald-50/70 transition-colors cursor-pointer"
                        onclick='abrirModalConfirmarCargoHabitacion("${est.id_estancia}", ${JSON.stringify(String(est.numero_habitacion))})'>
                        <td class="p-2.5 font-mono font-bold text-gray-900 whitespace-nowrap">Hab. ${escaparHtml(est.numero_habitacion)}</td>
                        <td class="p-2.5 text-gray-700">${escaparHtml(nombreCompleto)}</td>
                    </tr>
                `;
            });
        } else {
            filasHtml = `
                <tr>
                    <td colspan="2" class="p-5 text-center text-gray-400">No hay habitaciones ocupadas con estancia activa.</td>
                </tr>
            `;
        }

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/cama.png" alt="Habitaciones" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Seleccionar Habitación para Cargo</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
            </div>

            <div class="p-5 space-y-3 text-xs text-gray-600">
                <input type="text" id="buscarHabModal" placeholder="Buscar habitación o huésped..."
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black text-gray-800">

                <div id="contenedorScrollHabModal" class="overflow-y-scroll max-h-[340px] scroll-visible border border-gray-200 rounded-lg">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                            <tr>
                                <th class="p-2.5 font-semibold">Habitación</th>
                                <th class="p-2.5 font-semibold">Huésped</th>
                            </tr>
                        </thead>
                        <tbody id="cuerpoTablaHabModal" class="text-[11px] divide-y divide-gray-200">
                            ${filasHtml}
                        </tbody>
                    </table>
                </div>

                <div class="pt-1 flex justify-end">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const inputBuscarHab = ventanaHtml.querySelector('#buscarHabModal');
        if (inputBuscarHab) {
            inputBuscarHab.addEventListener('input', function() {
                const termino = this.value.toLowerCase();
                const filas = ventanaHtml.querySelectorAll('#cuerpoTablaHabModal tr.fila-hab');
                filas.forEach(fila => {
                    const texto = (fila.textContent || fila.innerText).toLowerCase();
                    fila.style.display = texto.includes(termino) ? '' : 'none';
                });
            });
        }
    }

    // --- SEGUNDO MODAL: PREGUNTAR SI ESTÁ SEGURO DE CARGAR EL SERVICIO A LA HABITACIÓN ---
    function abrirModalConfirmarCargoHabitacion(idEstancia, numeroHabitacion) {
        if (!turnoAbierto || carritoServicios.length === 0) {
            mostrarNotificacion('Selecciona al menos un servicio antes de continuar.', 'error');
            return;
        }

        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-confirmar-cargo-hab';

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-sm w-full overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 180);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/cama.png" alt="Confirmar cargo" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Confirmar Cargo</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
            </div>

            <div class="p-6 space-y-4 text-xs text-gray-600">
                <p class="leading-relaxed text-gray-700">
                    ¿Estás seguro de cargar este servicio a la <strong>hab. ${escaparHtml(numeroHabitacion)}</strong>?
                </p>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="button" id="btnConfirmarCargoHabitacion"
                            class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                        Sí, cargar
                    </button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#btnConfirmarCargoHabitacion').addEventListener('click', function() {
            confirmarVentaEnHabitacion(idEstancia);
        });
    }

    function confirmarVentaEnHabitacion(idEstancia) {
        const inputEstancia = document.getElementById('id_estancia');
        const inputJson = document.getElementById('inputItemsJson');
        const form = document.getElementById('formVentaSeleccionados');

        if (inputEstancia) inputEstancia.value = idEstancia;
        if (inputJson) inputJson.value = JSON.stringify(carritoServicios);
        if (form) form.submit();
    }

    function agregarServicioAlCarrito(idServicio, nombreServicio, tipoServicio, precioUnitario, descripcionServicio = '') {
        if (!turnoAbierto) {
            mostrarNotificacion('Abre un turno para agregar servicios a la venta.', 'error');
            return;
        }

        const existente = carritoServicios.find(item => item.id_servicio === idServicio);
        if (existente) {
            return;
        }

        carritoServicios.push({
            id_servicio: idServicio,
            nombre: nombreServicio,
            tipo: tipoServicio,
            descripcion: descripcionServicio,
            precio: parseFloat(precioUnitario) || 0,
            cantidad: 1
        });

        renderizarCarritoServicios();
    }

    function cambiarCantidadCarrito(index, delta) {
        if (!carritoServicios[index]) return;
        const nuevaCant = carritoServicios[index].cantidad + delta;
        if (nuevaCant <= 0) {
            carritoServicios.splice(index, 1);
        } else {
            carritoServicios[index].cantidad = nuevaCant;
        }
        renderizarCarritoServicios();
    }

    function eliminarItemCarrito(index) {
        if (!carritoServicios[index]) return;
        carritoServicios.splice(index, 1);
        renderizarCarritoServicios();
    }

    function limpiarCarritoServicios() {
        carritoServicios = [];
        renderizarCarritoServicios();
    }

    function renderizarCarritoServicios() {
        const listaEl = document.getElementById('listaServiciosSeleccionados');
        const totalEl = document.getElementById('totalCarritoDisplay');
        const btnLimpiar = document.getElementById('btnLimpiarCarrito');
        const inputJson = document.getElementById('inputItemsJson');

        inputJson.value = JSON.stringify(carritoServicios);
        actualizarEstadoBotonSiguiente();

        if (carritoServicios.length === 0) {
            btnLimpiar.classList.add('hidden');
            totalEl.textContent = '$0.00';
            listaEl.innerHTML = `
                <div id="carritoVacioEstado" class="flex-1 py-8 px-4 text-center border border-dashed border-gray-200 rounded-xl text-gray-400 text-[11px] flex items-center justify-center">
                    Aún no has agregado servicios. Haz clic en alguno de la tabla para sumarlo aquí.
                </div>
            `;
            return;
        }

        btnLimpiar.classList.remove('hidden');

        let totalGeneral = 0;
        let html = '';

        carritoServicios.forEach((item, idx) => {
            const subtotal = item.precio * item.cantidad;
            totalGeneral += subtotal;

            html += `
                <div class="p-2.5 bg-gray-50 border border-gray-200 rounded-xl space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-gray-900 text-xs truncate">${escaparHtml(item.nombre)}</p>
                            <p class="text-[10px] text-gray-500 truncate">${escaparHtml(item.descripcion || 'Sin descripción')}</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <span class="text-[10px] text-gray-500 font-mono whitespace-nowrap">${formatearPesosJs(item.precio)} c/u</span>
                            <button type="button" onclick="eliminarItemCarrito(${idx})" title="Quitar"
                                    class="text-gray-400 hover:text-red-600 font-bold text-sm leading-none px-1 cursor-pointer">&times;</button>
                        </div>
                    </div>
                    <div class="flex items-center justify-between pt-1 border-t border-gray-200/70">
                        <div class="inline-flex items-center gap-1.5">
                            <button type="button" onclick="cambiarCantidadCarrito(${idx}, -1)"
                                    class="w-6 h-6 rounded-lg bg-white border border-gray-300 text-gray-700 font-bold hover:bg-gray-100 flex items-center justify-center cursor-pointer">-</button>
                            <span class="px-1.5 font-mono font-semibold text-gray-800 text-xs">${item.cantidad}</span>
                            <button type="button" onclick="cambiarCantidadCarrito(${idx}, 1)"
                                    class="w-6 h-6 rounded-lg bg-white border border-gray-300 text-gray-700 font-bold hover:bg-gray-100 flex items-center justify-center cursor-pointer">+</button>
                        </div>
                        <span class="font-mono font-bold text-gray-900 text-xs">${formatearPesosJs(subtotal)}</span>
                    </div>
                </div>
            `;
        });

        listaEl.innerHTML = html;
        totalEl.textContent = formatearPesosJs(totalGeneral);
    }

    // --- VENTANA FLOTANTE NUEVO SERVICIO ---
    function abrirModalNuevoServicio() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-nuevo-servicio';

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-sm w-full overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 410);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/lista.png" alt="Nuevo Servicio" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Registrar Nuevo Servicio</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
            </div>

            <form id="formNuevoServicio" action="agregar_servicio.php" method="POST" class="p-6 space-y-4 text-xs text-gray-600">
                <div class="space-y-1">
                    <label for="srv_tipo" class="font-medium text-gray-700">Tipo de servicio:</label>
                    <select id="srv_tipo" name="tipo_servicio" required
                            class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black text-gray-800">
                        <option value="Restaurant">Restaurant</option>
                        <option value="Bar">Bar</option>
                        <option value="Lavanderia">Lavanderia</option>
                        <option value="Spa">Spa</option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label for="srv_nombre" class="font-medium text-gray-700">Nombre del Servicio:</label>
                    <input type="text" id="srv_nombre" name="nombre_servicio" required placeholder="Ej. Botella de Agua, Desayuno..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="space-y-1">
                    <label for="srv_descripcion" class="font-medium text-gray-700">Descripción:</label>
                    <textarea id="srv_descripcion" name="descripcion" rows="3" placeholder="Detalles del servicio..."
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black"></textarea>
                </div>

                <div class="space-y-1">
                    <label for="srv_precio" class="font-medium text-gray-700">Precio Unitario ($):</label>
                    <input type="number" id="srv_precio" name="precio" step="0.01" min="0" max="9999.99" required placeholder="0.00"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="submit" ${!turnoAbierto ? 'disabled' : ''}
                            class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-semibold transition-colors disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                        Guardar Servicio
                    </button>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#formNuevoServicio').addEventListener('submit', function(e) {
            e.preventDefault();

            const precioVal = parseFloat(this.querySelector('[name="precio"]').value);
            if (isNaN(precioVal) || precioVal < 0 || precioVal > 9999.99) {
                mostrarNotificacion('Ingresa un precio válido (entre $0.00 y $9,999.99).', 'error');
                return;
            }

            const nombreServicioNuevo = this.querySelector('[name="nombre_servicio"]').value.trim();
            const formData = new FormData(this);

            fetch('agregar_servicio.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    sessionStorage.setItem('nuevoServicioAgregado', nombreServicioNuevo);
                    ventanaHtml.remove();
                    mostrarNotificacion('Nuevo servico agregado', 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    mostrarNotificacion(result.message, 'error');
                }
            })
            .catch(err => console.error(err));
        });
    }

    // --- VENTANA FLOTANTE EDITAR SERVICIO ---
    function abrirModalEditarServicio(data) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-editar-servicio-' + data.id;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-sm w-full overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 410);

        const opcionesTipo = ['Restaurant', 'Bar', 'Lavanderia', 'Spa'];
        const tipoNorm = normalizarTexto(data.tipo);
        const opcionesHtml = opcionesTipo.map(op => {
            const opNorm = normalizarTexto(op);
            const coincide = opNorm === tipoNorm || (opNorm === 'restaurant' && tipoNorm === 'restaurante');
            return `<option value="${escaparHtml(op)}" ${coincide ? 'selected' : ''}>${escaparHtml(op)}</option>`;
        }).join('');

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/editar.png" alt="Editar" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Editar Servicio</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
            </div>

            <form id="formEditarServicio" class="p-6 space-y-4 text-xs text-gray-600">
                <input type="hidden" name="accion" value="editar_servicio">
                <input type="hidden" name="id_servicio" value="${data.id}">

                <div class="space-y-1">
                    <label for="edit_srv_tipo_${data.id}" class="font-medium text-gray-700">Tipo de servicio:</label>
                    <select id="edit_srv_tipo_${data.id}" name="tipo_servicio" required
                            class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black text-gray-800">
                        ${opcionesHtml}
                    </select>
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700">Nombre del Servicio:</label>
                    <input type="text" name="nombre_servicio" value="${escaparHtml(data.nombre)}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black text-gray-800">
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700">Descripción:</label>
                    <textarea name="descripcion" rows="3"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black text-gray-800">${escaparHtml(data.descripcion)}</textarea>
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700">Precio Unitario ($):</label>
                    <input type="number" name="precio" step="0.01" min="0" max="9999.99" value="${data.precio}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black text-gray-800">
                </div>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="submit" class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer">Guardar Cambios</button>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#formEditarServicio').addEventListener('submit', function(e) {
            e.preventDefault();

            const precioVal = parseFloat(this.querySelector('[name="precio"]').value);
            if (isNaN(precioVal) || precioVal < 0 || precioVal > 9999.99) {
                mostrarNotificacion('Ingresa un precio válido (entre $0.00 y $9,999.99).', 'error');
                return;
            }

            const nombreServicioEditado = this.querySelector('[name="nombre_servicio"]').value.trim();
            const formData = new FormData(this);

            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    sessionStorage.setItem('servicioEditadoRecientemente', nombreServicioEditado);
                    if (categoriaSeleccionada) {
                        sessionStorage.setItem('filtroCategoriaServicioActivo', categoriaSeleccionada);
                    }
                    ventanaHtml.remove();
                    mostrarNotificacion(result.message, 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    mostrarNotificacion(result.message, 'error');
                }
            })
            .catch(err => console.error(err));
        });
    }

    // --- VENTANA FLOTANTE ELIMINAR SERVICIO ---
    function abrirModalEliminarServicio(data) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-eliminar-servicio-' + data.id;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-sm w-full overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 200);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-red-600">Eliminar Servicio</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
            </div>

            <div class="p-6 space-y-4 text-xs text-gray-600">
                <p>¿Estás seguro de que deseas eliminar el servicio <strong>${escaparHtml(data.nombre)}</strong>? Esta acción no se puede deshacer.</p>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="button" id="btnConfirmarEliminarServicio" class="px-4 py-2 bg-red-600 text-white rounded-lg text-xs font-medium hover:bg-red-700 transition-colors cursor-pointer">Sí, eliminar</button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#btnConfirmarEliminarServicio').addEventListener('click', function() {
            const formData = new FormData();
            formData.append('accion', 'eliminar_servicio');
            formData.append('id_servicio', data.id);

            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    ventanaHtml.remove();
                    mostrarNotificacion(result.message, 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    mostrarNotificacion(result.message, 'error');
                }
            })
            .catch(err => console.error(err));
        });
    }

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

        const botonesCerrar = ventana.querySelectorAll('.btn-cerrar');
        botonesCerrar.forEach(btn => {
            btn.addEventListener('click', () => {
                ventana.remove();
            });
        });

        let isDragging = false;
        let startX = 0, startY = 0;

        let posX = Math.round(parseFloat(ventana.style.getPropertyValue('--pos-x')) || 0);
        let posY = Math.round(parseFloat(ventana.style.getPropertyValue('--pos-y')) || 0);

        ventana.addEventListener('mousedown', (e) => {
            if (e.target.tagName === 'BUTTON' || e.target.closest('button') || e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'IFRAME') {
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

    // SELECCIONAR CATEGORÍA DESDE LOS BOTONES
    function seleccionarCategoria(categoria, btnElement) {
        categoriaSeleccionada = normalizarTexto(categoria);

        let botones = document.querySelectorAll('.btn-filtro-cat');
        botones.forEach(btn => {
            btn.className = 'btn-filtro-cat px-3 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 transition-all cursor-pointer';
        });

        if (btnElement) {
            btnElement.className = 'btn-filtro-cat px-3 py-1 rounded-lg text-xs font-semibold bg-[#014d4e] hover:bg-[#013b3c] text-white shadow-sm transition-all cursor-pointer';
        }

        filtrarServicios();
    }

    // FILTRAR TABLA (COMBINA TEXTO DE BÚSQUEDA Y BOTÓN DE CATEGORÍA)
    function filtrarServicios() {
        let input = document.getElementById("buscarServicio");
        let filter = normalizarTexto(input ? input.value : '');
        let table = document.getElementById("tablaCatServicios");
        let trs = table.getElementsByTagName("tbody")[0].getElementsByTagName("tr");

        for (let i = 0; i < trs.length; i++) {
            let row = trs[i];
            let colCategoria = row.getElementsByTagName("td")[0];

            if (!colCategoria) continue;

            let textoFila = normalizarTexto(row.textContent || row.innerText);
            let textoCategoria = normalizarTexto(colCategoria.textContent || colCategoria.innerText);

            let coincideTexto = filter === '' ? true : textoFila.indexOf(filter) > -1;
            let coincideCategoria = true;

            if (categoriaSeleccionada !== '' && categoriaSeleccionada !== 'todos') {
                if (categoriaSeleccionada === 'restaurante' || categoriaSeleccionada === 'restaurant') {
                    coincideCategoria = textoCategoria.includes('restaurante') || textoCategoria.includes('restaurant');
                } else {
                    coincideCategoria = textoCategoria.includes(categoriaSeleccionada);
                }
            }

            row.style.display = (coincideTexto && coincideCategoria) ? "" : "none";
        }
    }
</script>

</body>
</html>