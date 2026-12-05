<?php
// Incluimos la conexión
require_once 'config/conexion.php';

// Iniciar sesión si no se ha iniciado antes
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Filtro de seguridad: Redirigir si no hay sesión activa
if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

// Normalizar rol del usuario en sesión para validar permisos de botones operativos
$rol_sesion = strtolower(trim((string)($_SESSION['rol'] ?? $_SESSION['tipo_usuario'] ?? $_SESSION['puesto'] ?? '')));
if ($rol_sesion === '' && isset($pdo)) {
    try {
        $stmtRol = $pdo->prepare("SELECT rol FROM usuarios WHERE id_usuario = :id LIMIT 1");
        $stmtRol->execute([':id' => $_SESSION['id_usuario']]);
        $rolDb = $stmtRol->fetchColumn();
        if ($rolDb !== false) {
            $rol_sesion = strtolower(trim((string)$rolDb));
            $_SESSION['rol'] = $rolDb;
        }
    } catch (PDOException $e) {
        // Si no se puede consultar el rol, se mantiene vacío por precaución
    }
}

// Soporta tanto "administrador" como "administador" por si así viene registrado
$roles_permitidos_botones = ['administrador', 'administador', 'contador', 'recepcionista'];
$puede_ver_botones_operativos = in_array($rol_sesion, $roles_permitidos_botones, true);

try {
    // Consultar el historial de estancias sin la columna estatus
    $sql = "SELECT 
                e.id_estancia, 
                h.nombre, 
                h.apellido_p, 
                h.apellido_m, 
                hab.numero_habitacion, 
                hab.tipo_habitacion, 
                e.fecha_entrada, 
                e.fecha_salida 
            FROM estancias e
            INNER JOIN huesped h ON e.id_huesped = h.id_huesped
            INNER JOIN habitaciones hab ON e.id_habitacion = hab.id_habitacion
            ORDER BY e.id_estancia DESC";
            
    $stmt = $pdo->query($sql);
    $estancias = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_db = "Error al consultar el historial de estancias: " . $e->getMessage();
}

include 'includes/header.php';
?>

<style>
    body,
    table,
    th,
    td,
    button,
    a {
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
    }

    input,
    textarea,
    [contenteditable="true"] {
        -webkit-user-select: text;
        -moz-user-select: text;
        -ms-user-select: text;
        user-select: text;
    }
</style>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

    <!-- Encabezado izquierdo (título + subtítulo), buscador y botón Regresar -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Historial de Estancias</h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Consulta el registro de entradas, salidas, habitaciones asignadas y estado de cada estancia.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto justify-end">
            <div class="relative flex items-center w-full sm:w-64">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                </span>
                <input type="text" id="inputBusqueda" onkeyup="filtrarTabla()" placeholder="Buscar huésped, habitación..."
                       class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-600 transition-all shadow-sm">
            </div>

            <?php if ($puede_ver_botones_operativos): ?>
            <button type="button" onclick="window.location.href='habitaciones.php'" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/cama.png" alt="Habitaciones" class="w-3.5 h-3.5 object-contain">
                <span>Habitaciones</span>
            </button>

            <button type="button" onclick="window.location.href='check_out.php'" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/check-out.png" alt="Check-Out" class="w-3.5 h-3.5 object-contain">
                <span>Check-Out</span>
            </button>
            <?php endif; ?>

            <button type="button" onclick="history.back()" style="background-color: #014d4e; color: #ffffff;" class="px-3 py-1.5 text-xs font-semibold rounded-xl hover:opacity-95 transition-opacity shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                <span>Regresar</span>
            </button>
        </div>
    </div>

    <!-- Tarjeta principal: Registro de estancias y Tabla -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
            <span class="text-xs md:text-sm font-semibold text-gray-800 flex items-center gap-2">
                <img src="icons/lista.png" alt="Registro de estancias" class="w-4 h-4 object-contain">
                <span>Historial de huéspedes y estancias:</span>
            </span>
        </div>

        <?php if (isset($error_db)): ?>
            <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700 font-semibold">
                <?php echo htmlspecialchars($error_db); ?>
            </div>
        <?php endif; ?>

        <div class="overflow-x-auto overflow-y-auto max-h-[600px] border border-gray-200 rounded-lg">
            <table id="tablaEstancias" class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px] sticky top-0 z-10">
                    <tr>
                        <th class="p-3 font-semibold">ID Estancia</th>
                        <th class="p-3 font-semibold">Huésped</th>
                        <th class="p-3 font-semibold">Habitación</th>
                        <th class="p-3 font-semibold">Tipo de Habitación</th>
                        <th class="p-3 font-semibold">Fecha de Entrada</th>
                        <th class="p-3 font-semibold">Fecha de Salida</th>
                        <th class="p-3 font-semibold">Estado</th>
                    </tr>
                </thead>
                <tbody class="text-[11px] divide-y divide-gray-200">
                    <?php if (!empty($estancias)): ?>
                        <?php foreach ($estancias as $est): ?>
                            <?php 
                                // Determinamos el estado dinámicamente según la fecha de salida
                                $es_activa = (empty($est['fecha_salida']) || $est['fecha_salida'] == '0000-00-00 00:00:00');
                                $estado = $es_activa ? 'Activa' : 'Finalizada';
                                $badge_estado = $es_activa
                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                    : 'bg-gray-100 text-gray-700 border-gray-200';
                            ?>
                            <tr class="hover:bg-gray-50/80 transition-colors">
                                <td class="p-3 font-mono text-gray-600 align-middle">#<?php echo htmlspecialchars($est['id_estancia']); ?></td>
                                <td class="p-3 font-semibold text-gray-900 align-middle"><?php echo htmlspecialchars($est['nombre'] . ' ' . $est['apellido_p'] . ' ' . ($est['apellido_m'] ?? '')); ?></td>
                                <td class="p-3 align-middle">
                                    <span class="inline-block px-2.5 py-0.5 bg-teal-50 text-teal-800 border border-teal-200 font-semibold rounded-md text-[10px]">
                                        Hab. <?php echo htmlspecialchars($est['numero_habitacion']); ?>
                                    </span>
                                </td>
                                <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($est['tipo_habitacion']); ?></td>
                                <td class="p-3 text-gray-700 align-middle whitespace-nowrap"><?php echo htmlspecialchars($est['fecha_entrada']); ?></td>
                                <td class="p-3 text-gray-700 align-middle whitespace-nowrap"><?php echo htmlspecialchars($est['fecha_salida'] ?? 'En curso'); ?></td>
                                <td class="p-3 align-middle">
                                    <span class="inline-block px-2.5 py-0.5 border font-semibold rounded-md text-[10px] <?php echo $badge_estado; ?>">
                                        <?php echo htmlspecialchars($estado); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="p-5 text-center text-gray-400">No hay registros de estancias en la base de datos.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</main>
</div>

<!-- SCRIPT DE JAVASCRIPT PARA BÚSQUEDA INSTÁNTANEA -->
<script>
    document.addEventListener('selectstart', function(e) {
        const tag = e.target && e.target.tagName ? e.target.tagName.toUpperCase() : '';
        const esEditable = e.target && (tag === 'INPUT' || tag === 'TEXTAREA' || e.target.isContentEditable);
        if (!esEditable) {
            e.preventDefault();
        }
    });

    function filtrarTabla() {
        let input = document.getElementById("inputBusqueda");
        let filtro = input.value.toLowerCase();
        let tabla = document.getElementById("tablaEstancias");
        let filas = tabla.getElementsByTagName("tr");

        for (let i = 1; i < filas.length; i++) {
            let fila = filas[i];
            if (fila.cells.length <= 1) continue;

            let textoFila = fila.textContent || fila.innerText;

            if (textoFila.toLowerCase().indexOf(filtro) > -1) {
                fila.style.display = "";
            } else {
                fila.style.display = "none";
            }
        }
    }
</script>

</body>
</html>