<?php
// Incluimos la conexión apuntando a la carpeta config
require_once 'config/conexion.php';

// Iniciar sesión si no se ha iniciado antes
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Filtro de seguridad: Si no ha iniciado sesión, redirigir al login
if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

function obtenerDatosEmpleadosCamaristas(PDO $pdo, &$error_db, &$error_camaristas_db) {
    $empleados = [];
    $camaristas = [];

    // Consultar todos los empleados/usuarios incluyendo la columna 'foto', 'usuario' y 'contraseña'
    try {
        $stmt = $pdo->query("SELECT id_usuario, identificador, nombre_completo, telefono, correo, rol, usuario, `contraseña`, foto FROM usuarios ORDER BY id_usuario ASC");
        $empleados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error_db = "Error al consultar la tabla de usuarios: " . $e->getMessage();
    }

    // Consultar todos los camaristas incluyendo la columna 'foto'
    try {
        $stmt_cam = $pdo->query("SELECT id_camarista, foto, nombre_completo, telefono, correo, usuario, estatus FROM camaristas ORDER BY id_camarista ASC");
        $camaristas = $stmt_cam->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error_camaristas_db = "Error al consultar la tabla de camaristas: " . $e->getMessage();
    }

    return [$empleados, $camaristas];
}

function renderizarCuerposTablas(array $empleados, array $camaristas) {
    ob_start();
    ?>
    <tbody id="tbodyEmpleados" class="text-[11px] divide-y divide-gray-200">
        <?php if (!empty($empleados)): ?>
            <?php foreach ($empleados as $emp): ?>
                <?php
                    $fotoEmp = (!empty($emp['foto']) && file_exists($emp['foto'])) ? $emp['foto'] : '';
                    $hashPass = $emp['contraseña'] ?? '';
                    $payloadEmp = json_encode([
                        'id_usuario'      => (int)$emp['id_usuario'],
                        'identificador'   => $emp['identificador'] ?? 'N/A',
                        'nombre_completo' => $emp['nombre_completo'],
                        'telefono'        => $emp['telefono'] ?? '',
                        'correo'          => $emp['correo'] ?? '',
                        'rol'             => $emp['rol'],
                        'usuario'         => $emp['usuario'] ?? '',
                        'contrasena_hash' => $hashPass,
                        'foto'            => $fotoEmp
                    ], JSON_HEX_APOS | JSON_HEX_QUOT);
                ?>
                <tr data-emp-id="<?php echo (int)$emp['id_usuario']; ?>" class="hover:bg-gray-50/80 transition-colors">
                    <td class="p-3 font-mono text-gray-600 align-middle"><?php echo htmlspecialchars($emp['id_usuario']); ?></td>
                    <td class="p-3 align-middle">
                        <?php if (!empty($emp['foto']) && file_exists($emp['foto'])): ?>
                            <img src="<?php echo htmlspecialchars($emp['foto']); ?>" alt="Foto" class="w-10 h-10 rounded-full object-cover border border-gray-200">
                        <?php else: ?>
                            <span class="inline-block px-2 py-0.5 bg-gray-100 text-gray-500 rounded text-[10px]">Sin foto</span>
                        <?php endif; ?>
                    </td>
                    <td class="p-3 font-mono text-gray-700 align-middle"><?php echo htmlspecialchars($emp['identificador'] ?? 'N/A'); ?></td>
                    <td class="p-3 font-semibold text-gray-900 align-middle"><?php echo htmlspecialchars($emp['nombre_completo']); ?></td>
                    <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($emp['telefono'] ?? 'N/A'); ?></td>
                    <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($emp['correo'] ?? 'N/A'); ?></td>
                    <td class="p-3 font-mono text-gray-700 align-middle"><?php echo htmlspecialchars($emp['usuario'] ?? 'N/A'); ?></td>
                    <td class="p-3 align-middle whitespace-nowrap">
                        <?php if ($hashPass !== ''): ?>
                            <button type="button" onclick='abrirModalVerPassword(<?php echo $payloadEmp; ?>)'
                                    title="Ver contraseña" aria-label="Ver contraseña"
                                    class="px-2 py-1 rounded-lg text-[11px] font-medium text-gray-700 hover:text-[#014d4e] hover:bg-gray-100 transition-colors cursor-pointer inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <span>Ver</span>
                            </button>
                        <?php else: ?>
                            <span class="text-gray-400">N/A</span>
                        <?php endif; ?>
                    </td>
                    <td class="p-3 align-middle">
                        <span class="inline-block px-2.5 py-0.5 bg-teal-50 text-teal-800 border border-teal-200 font-semibold rounded-md text-[10px]">
                            <?php echo htmlspecialchars($emp['rol']); ?>
                        </span>
                    </td>
                    <td class="p-3 align-middle whitespace-nowrap">
                        <div class="flex items-center gap-2.5">
                            <button type="button" onclick='abrirModalEditarEmpleado(<?php echo $payloadEmp; ?>)' title="Editar empleado"
                                    class="transform hover:scale-125 transition-transform duration-200 ease-in-out cursor-pointer inline-flex items-center justify-center">
                                <img src="icons/editar.png" alt="Editar" class="w-4 h-4 object-contain">
                            </button>

                            <button type="button" onclick='abrirModalEliminarEmpleado(<?php echo $payloadEmp; ?>)' title="Eliminar empleado"
                                    class="transform hover:scale-125 transition-transform duration-200 ease-in-out cursor-pointer inline-flex items-center justify-center">
                                <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                            </button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="10" class="p-5 text-center text-gray-400">No hay usuarios registrados.</td>
            </tr>
        <?php endif; ?>
    </tbody>

    <tbody id="tbodyCamaristas" class="text-[11px] divide-y divide-gray-200">
        <?php if (!empty($camaristas)): ?>
            <?php foreach ($camaristas as $cam): ?>
                <?php
                    $estatus_cam = strtolower(trim($cam['estatus'] ?? ''));
                    $texto_estatus_cam = $cam['estatus'] ?? '';
                    $badge_cam = 'bg-gray-100 text-gray-700 border-gray-200';

                    if ($estatus_cam === 'no_disponible') {
                        $texto_estatus_cam = 'Fuera de turno';
                        $badge_cam = 'bg-red-50 text-red-700 border-red-200';
                    } elseif ($estatus_cam === 'descanso') {
                        $texto_estatus_cam = 'Disponible';
                        $badge_cam = 'bg-emerald-50 text-emerald-800 border-emerald-200';
                    } elseif ($estatus_cam === 'activo') {
                        $texto_estatus_cam = 'Ocupado';
                        $badge_cam = 'bg-orange-50 text-orange-800 border-orange-200';
                    } elseif ($estatus_cam === 'inactivo') {
                        $badge_cam = 'bg-red-50 text-red-700 border-red-200';
                    }

                    $fotoCam = (!empty($cam['foto']) && file_exists($cam['foto'])) ? $cam['foto'] : '';
                    $payloadCam = json_encode([
                        'id_camarista'    => (int)$cam['id_camarista'],
                        'nombre_completo' => $cam['nombre_completo'],
                        'telefono'        => $cam['telefono'] ?? '',
                        'correo'          => $cam['correo'] ?? '',
                        'usuario'         => $cam['usuario'],
                        'estatus'         => $estatus_cam,
                        'foto'            => $fotoCam
                    ], JSON_HEX_APOS | JSON_HEX_QUOT);
                ?>
                <tr data-cam-id="<?php echo (int)$cam['id_camarista']; ?>" class="hover:bg-gray-50/80 transition-colors">
                    <td class="p-3 font-mono text-gray-600 align-middle"><?php echo htmlspecialchars($cam['id_camarista']); ?></td>
                    <td class="p-3 align-middle">
                        <?php if (!empty($cam['foto']) && file_exists($cam['foto'])): ?>
                            <img src="<?php echo htmlspecialchars($cam['foto']); ?>" alt="Foto" class="w-10 h-10 rounded-full object-cover border border-gray-200">
                        <?php else: ?>
                            <span class="inline-block px-2 py-0.5 bg-gray-100 text-gray-500 rounded text-[10px]">Sin foto</span>
                        <?php endif; ?>
                    </td>
                    <td class="p-3 font-semibold text-gray-900 align-middle"><?php echo htmlspecialchars($cam['nombre_completo']); ?></td>
                    <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($cam['telefono'] ?? 'N/A'); ?></td>
                    <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($cam['correo'] ?? 'N/A'); ?></td>
                    <td class="p-3 font-mono text-gray-700 align-middle"><?php echo htmlspecialchars($cam['usuario']); ?></td>
                    <td class="p-3 align-middle">
                        <span class="inline-block px-2.5 py-0.5 border font-semibold rounded-md text-[10px] <?php echo $badge_cam; ?>">
                            <?php echo htmlspecialchars($texto_estatus_cam); ?>
                        </span>
                    </td>
                    <td class="p-3 align-middle whitespace-nowrap">
                        <div class="flex items-center gap-2.5">
                            <button type="button" onclick='abrirModalEditarCamarista(<?php echo $payloadCam; ?>)' title="Editar camarista"
                                    class="transform hover:scale-125 transition-transform duration-200 ease-in-out cursor-pointer inline-flex items-center justify-center">
                                <img src="icons/editar.png" alt="Editar" class="w-4 h-4 object-contain">
                            </button>

                            <button type="button" onclick='abrirModalEliminarCamarista(<?php echo $payloadCam; ?>)' title="Eliminar camarista"
                                    class="transform hover:scale-125 transition-transform duration-200 ease-in-out cursor-pointer inline-flex items-center justify-center">
                                <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                            </button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="8" class="p-5 text-center text-gray-400">No hay camaristas registrados.</td>
            </tr>
        <?php endif; ?>
    </tbody>
    <?php
    return ob_get_clean();
}

$error_db = null;
$error_camaristas_db = null;
list($empleados, $camaristas) = obtenerDatosEmpleadosCamaristas($pdo, $error_db, $error_camaristas_db);

$cuerpos_tablas = renderizarCuerposTablas($empleados, $camaristas);

// Endpoint ligero para refrescar solo las tablas
if (isset($_GET['solo_tablas']) && $_GET['solo_tablas'] === '1') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode([
        'success' => true,
        'html'    => $cuerpos_tablas
    ]);
    exit;
}

include 'includes/header.php';
?>

<style>
    body,
    .ventana-modal,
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

    #txtHashBloqueado {
        -webkit-user-select: none !important;
        -moz-user-select: none !important;
        -ms-user-select: none !important;
        user-select: none !important;
        pointer-events: none !important;
    }

    .ventana-modal {
        will-change: transform, opacity;
        left: var(--pos-x, 12px);
        top: var(--pos-y, 12px);
        max-width: calc(100vw - 24px);
    }

    .ventana-modal .modal-header {
        margin: 0;
        min-height: 44px;
    }

    .ventana-modal form {
        margin: 0;
    }

    @keyframes modalPopIn {
        0% {
            opacity: 0;
            transform: scale(0.94);
        }
        100% {
            opacity: 1;
            transform: scale(1);
        }
    }

    .animate-modal-open {
        animation: modalPopIn 0.2s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    }

    @keyframes fadeInOut {
        0% { opacity: 0; transform: translateY(-20px); }
        5% { opacity: 1; transform: translateY(0); }
        95% { opacity: 1; transform: translateY(0); }
        100% { opacity: 0; transform: translateY(-20px); }
    }

    .animate-toast-8s {
        animation: fadeInOut 8s ease-in-out forwards;
    }

    @keyframes girarIconoActualizar {
        0% { transform: rotate(0deg); }
        35% { transform: rotate(220deg); }
        70% { transform: rotate(175deg); }
        100% { transform: rotate(0deg); }
    }

    .animar-giro-actualizar {
        animation: girarIconoActualizar 0.9s ease-in-out;
    }

    @keyframes parpadeoFilaEditada {
        0% { background-color: #d1fae5; }
        25% { background-color: #ffffff; }
        50% { background-color: #a7f3d0; }
        75% { background-color: #ecfdf5; }
        100% { background-color: transparent; }
    }

    .fila-editada-resaltada {
        animation: parpadeoFilaEditada 1.8s ease-in-out;
    }
</style>

<!-- CONTENEDOR PARA NOTIFICACIONES FLOTANTES (TOASTS) -->
<div id="contenedorNotificaciones" class="fixed top-5 right-5 z-[9999] flex flex-col gap-2 pointer-events-none"></div>

<!-- MODAL FLOTANTE DE REQUISITOS DE CONTRASEÑA -->
<div id="modalRequisitosPass" class="hidden fixed z-[9990] w-72 bg-white border border-gray-200 rounded-xl shadow-2xl p-3.5 text-xs pointer-events-none transition-opacity duration-150">
    <div class="font-semibold text-gray-800 mb-2 pb-1.5 border-b border-gray-100">Requisitos de contraseña</div>
    <ul id="requisitosContrasena" class="space-y-1 text-[11px]">
        <li data-req="length" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos 8 caracteres</span></li>
        <li data-req="upper" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos una mayúscula (A-Z)</span></li>
        <li data-req="lower" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos una minúscula (a-z)</span></li>
        <li data-req="number" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos un número (0-9)</span></li>
        <li data-req="special" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos un carácter especial (ej. - @ # $)</span></li>
    </ul>
</div>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

    <!-- Encabezado izquierdo con título y descripción, y acciones a la derecha -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Gestión de Empleados</h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Administra usuarios y camaristas, consulta accesos y gestiona registros del personal.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto justify-end">
            <div class="relative flex items-center w-full sm:w-64">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                </span>
                <input type="text" id="buscadorGlobal" onkeyup="filtrarTablas()" placeholder="Buscar por nombre, identificador..."
                       class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-600 transition-all shadow-sm">
            </div>

            <button type="button" onclick="abrirModalAgregarUsuario()" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/agregar_usuario.png" alt="Agregar Usuario" class="w-3.5 h-3.5 object-contain">
                <span>Agregar Usuario</span>
            </button>
            <button type="button" onclick="abrirModalAgregarCamarista()" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/agregar_usuario.png" alt="Agregar Camarista" class="w-3.5 h-3.5 object-contain">
                <span>Agregar Camarista</span>
            </button>
            <button type="button" onclick="history.back()" style="background-color: #014d4e; color: #ffffff;" class="px-3 py-1.5 text-xs font-semibold rounded-xl hover:opacity-95 transition-opacity shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                <span>Regresar</span>
            </button>
        </div>
    </div>

    <!-- Tarjeta principal: Tabla de Empleados / Usuarios -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
            <span class="text-xs md:text-sm font-semibold text-gray-800 flex items-center gap-2">
                <img src="icons/usuarios.png" alt="Usuarios" class="w-4 h-4 object-contain">
                <span>Usuarios registrados</span>
            </span>

            <div class="flex items-center gap-2">
                <button type="button" onclick="actualizarTablas(this)" title="Actualizar tabla" aria-label="Actualizar tabla"
                        class="p-2 bg-white text-gray-700 border border-gray-300 rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center justify-center cursor-pointer">
                    <img src="icons/actualizar.png" alt="Actualizar" class="w-3.5 h-3.5 object-contain">
                </button>

                <button type="button" onclick="abrirModalReporteEmpleados()" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                    <img src="icons/pdf.png" alt="Imprimir" class="w-3.5 h-3.5 object-contain">
                    <span>Imprimir</span>
                </button>
            </div>
        </div>

        <?php if ($error_db): ?>
            <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700 font-semibold">
                <?php echo htmlspecialchars($error_db); ?>
            </div>
        <?php endif; ?>

        <div class="overflow-x-auto border border-gray-200 rounded-lg">
            <table id="tablaEmpleados" class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px]">
                    <tr>
                        <th class="p-3 font-semibold">ID</th>
                        <th class="p-3 font-semibold">Foto</th>
                        <th class="p-3 font-semibold">Identificador</th>
                        <th class="p-3 font-semibold">Nombre Completo</th>
                        <th class="p-3 font-semibold">Teléfono</th>
                        <th class="p-3 font-semibold">Correo</th>
                        <th class="p-3 font-semibold">Usuario</th>
                        <th class="p-3 font-semibold">Contraseña</th>
                        <th class="p-3 font-semibold">Rol</th>
                        <th class="p-3 font-semibold">Acciones</th>
                    </tr>
                </thead>
                <?php
                preg_match('/<tbody id="tbodyEmpleados".*?<\/tbody>/s', $cuerpos_tablas, $matchEmp);
                echo $matchEmp[0] ?? '<tbody id="tbodyEmpleados"></tbody>';
                ?>
            </table>
        </div>
    </div>

    <!-- Segunda tarjeta: Tabla de Camaristas -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
            <h2 class="text-xs md:text-sm font-semibold text-gray-800 flex items-center gap-2">
                <img src="icons/escoba.png" alt="Camaristas" class="w-4 h-4 object-contain">
                <span>Lista de Camaristas</span>
            </h2>

            <div class="flex items-center gap-2">
                <button type="button" onclick="actualizarTablas(this)" title="Actualizar tabla" aria-label="Actualizar tabla"
                        class="p-2 bg-white text-gray-700 border border-gray-300 rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center justify-center cursor-pointer">
                    <img src="icons/actualizar.png" alt="Actualizar" class="w-3.5 h-3.5 object-contain">
                </button>

                <button type="button" onclick="abrirModalReporteCamaristas()" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                    <img src="icons/pdf.png" alt="Imprimir" class="w-3.5 h-3.5 object-contain">
                    <span>Imprimir</span>
                </button>
            </div>
        </div>

        <?php if ($error_camaristas_db): ?>
            <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700 font-semibold">
                <?php echo htmlspecialchars($error_camaristas_db); ?>
            </div>
        <?php endif; ?>

        <div class="overflow-x-auto border border-gray-200 rounded-lg">
            <table id="tablaCamaristas" class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px]">
                    <tr>
                        <th class="p-3 font-semibold">ID</th>
                        <th class="p-3 font-semibold">Foto</th>
                        <th class="p-3 font-semibold">Nombre Completo</th>
                        <th class="p-3 font-semibold">Teléfono</th>
                        <th class="p-3 font-semibold">Correo</th>
                        <th class="p-3 font-semibold">Usuario</th>
                        <th class="p-3 font-semibold">Estatus</th>
                        <th class="p-3 font-semibold">Acciones</th>
                    </tr>
                </thead>
                <?php
                preg_match('/<tbody id="tbodyCamaristas".*?<\/tbody>/s', $cuerpos_tablas, $matchCam);
                echo $matchCam[0] ?? '<tbody id="tbodyCamaristas"></tbody>';
                ?>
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
    let ultimoRegistroEditado = null;

    function abrirModalReporteGenerico({ idVentana, idIframe, titulo, urlBase }) {
        const contenedor = document.getElementById('contenedorModales');
        if (!contenedor) {
            window.open(urlBase, '_blank');
            return;
        }

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const anchoModal = Math.min(820, Math.max(340, window.innerWidth - 32));
        const altoIframe = Math.min(540, Math.max(320, window.innerHeight - 190));

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.style.width = anchoModal + 'px';
        ventanaHtml.style.maxWidth = anchoModal + 'px';
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, anchoModal, altoIframe + 115);

        const sep = urlBase.indexOf('?') !== -1 ? '&' : '?';

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between ">
                <div class="flex items-center gap-2">
                    <img src="icons/pdf.png" alt="PDF" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">${escaparHtml(titulo)}</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
            </div>

            <div class="bg-white p-0">
                <iframe id="${idIframe}" src="${urlBase}${sep}modal=1"
                        style="height: ${altoIframe}px;"
                        class="w-full border-0 bg-white block"></iframe>
            </div>

            <div class="px-5 py-3 bg-white border-t border-gray-200 flex items-center justify-between gap-2 text-xs">
                <div>
                    <a href="${urlBase}${sep}descargar=1"
                       class="inline-flex items-center gap-1.5 px-4 py-2 bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 rounded-lg font-semibold transition-colors">
                        <img src="icons/descargar.png" alt="Descargar" class="w-4 h-4 object-contain">
                        Descargar
                    </a>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cerrar</button>
                    <button type="button" class="btn-imprimir-iframe px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg font-semibold transition-colors cursor-pointer">
                        Imprimir
                    </button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('.btn-imprimir-iframe').addEventListener('click', function() {
            const iframe = document.getElementById(idIframe);
            if (iframe && iframe.contentWindow) {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }
        });
    }

    function abrirModalReporteEmpleados() {
        abrirModalReporteGenerico({
            idVentana: 'modal-reporte-empleados',
            idIframe: 'iframeReporteEmpleados',
            titulo: 'Reporte de Empleados',
            urlBase: 'reportes/reporte_tabla_empleados.php'
        });
    }

    function abrirModalReporteCamaristas() {
        abrirModalReporteGenerico({
            idVentana: 'modal-reporte-camaristas',
            idIframe: 'iframeReporteCamaristas',
            titulo: 'Reporte de Camaristas',
            urlBase: 'reportes/tabla_camaristas.php'
        });
    }

    document.addEventListener('selectstart', function(e) {
        const tag = e.target && e.target.tagName ? e.target.tagName.toUpperCase() : '';
        if (e.target && e.target.id === 'txtHashBloqueado') {
            e.preventDefault();
            return;
        }
        const esEditable = e.target && (tag === 'INPUT' || tag === 'TEXTAREA' || e.target.isContentEditable);
        if (!esEditable) {
            e.preventDefault();
        }
    });

    function evaluarRequisitosContrasena(password) {
        return {
            length: password.length >= 8,
            upper: /[A-Z]/.test(password),
            lower: /[a-z]/.test(password),
            number: /[0-9]/.test(password),
            special: /[^A-Za-z0-9]/.test(password)
        };
    }

    function contrasenaCumpleTodo(password, esOpcional = false) {
        if (esOpcional && password === '') return true;
        const estado = evaluarRequisitosContrasena(password);
        return estado.length && estado.upper && estado.lower && estado.number && estado.special;
    }

    function validarContrasenaCliente(password) {
        const estado = evaluarRequisitosContrasena(password);
        if (!estado.length) return 'La contraseña debe tener al menos 8 caracteres.';
        if (!estado.upper) return 'La contraseña debe incluir al menos una letra mayúscula.';
        if (!estado.lower) return 'La contraseña debe incluir al menos una letra minúscula.';
        if (!estado.number) return 'La contraseña debe incluir al menos un número.';
        if (!estado.special) return 'La contraseña debe incluir al menos un carácter especial.';
        return null;
    }

    function vincularReglasContrasenaModal(inputEl, btnSubmitEl, esOpcional = false, onEstadoChange = null) {
        const modalReqPass = document.getElementById('modalRequisitosPass');
        const listaReq = document.getElementById('requisitosContrasena');
        if (!inputEl || !modalReqPass || !listaReq) return;

        const posicionarModalPass = () => {
            const rect = inputEl.getBoundingClientRect();
            const anchoModal = Math.min(288, window.innerWidth - 24);
            modalReqPass.style.width = `${anchoModal}px`;
            let left = rect.left;
            if (left + anchoModal > window.innerWidth - 12) {
                left = Math.max(12, window.innerWidth - anchoModal - 12);
            }
            const top = rect.bottom + 8;
            modalReqPass.style.left = `${left}px`;
            modalReqPass.style.top = `${top}px`;
        };

        const actualizarEstado = () => {
            const val = inputEl.value;
            const cumple = contrasenaCumpleTodo(val, esOpcional);

            if (typeof onEstadoChange === 'function') {
                onEstadoChange(cumple);
            } else if (btnSubmitEl) {
                btnSubmitEl.disabled = !cumple;
                if (cumple) {
                    btnSubmitEl.classList.remove('opacity-50', 'cursor-not-allowed');
                } else {
                    btnSubmitEl.classList.add('opacity-50', 'cursor-not-allowed');
                }
            }

            if (val === '') {
                modalReqPass.classList.add('hidden');
                return;
            }

            const estado = evaluarRequisitosContrasena(val);
            Object.entries(estado).forEach(([clave, cumplido]) => {
                const item = listaReq.querySelector(`[data-req="${clave}"]`);
                if (!item) return;
                const icono = item.querySelector('span:first-child');
                if (cumplido) {
                    item.classList.remove('text-red-600');
                    item.classList.add('text-emerald-600');
                    if (icono) icono.textContent = '✓';
                } else {
                    item.classList.remove('text-emerald-600');
                    item.classList.add('text-red-600');
                    if (icono) icono.textContent = '✗';
                }
            });

            posicionarModalPass();
            modalReqPass.classList.remove('hidden');
        };

        actualizarEstado();

        inputEl.addEventListener('input', actualizarEstado);
        inputEl.addEventListener('change', actualizarEstado);
        inputEl.addEventListener('focus', () => {
            if (inputEl.value !== '') {
                actualizarEstado();
            }
        });
        inputEl.addEventListener('blur', () => {
            modalReqPass.classList.add('hidden');
        });
        window.addEventListener('resize', () => {
            if (!modalReqPass.classList.contains('hidden')) {
                posicionarModalPass();
            }
        });
        window.addEventListener('scroll', () => {
            if (!modalReqPass.classList.contains('hidden')) {
                posicionarModalPass();
            }
        }, true);
    }

    function vincularCambiosEdicionModal(formEl, btnSubmitEl, inputPassEl = null) {
        if (!formEl || !btnSubmitEl) return;

        const campos = Array.from(formEl.querySelectorAll('input, textarea, select')).filter((el) => {
            if (el.type === 'hidden') return false;
            if (el.readOnly || el.disabled) return false;
            return true;
        });

        const valoresIniciales = new Map();
        campos.forEach((el) => {
            if (el.type === 'file') {
                valoresIniciales.set(el, 0);
            } else {
                valoresIniciales.set(el, el.value);
            }
        });

        const evaluar = () => {
            let hayCambios = false;

            for (const el of campos) {
                if (el.type === 'file') {
                    if (el.files && el.files.length > 0) {
                        hayCambios = true;
                        break;
                    }
                } else {
                    if (el.value !== valoresIniciales.get(el)) {
                        hayCambios = true;
                        break;
                    }
                }
            }

            const passValida = inputPassEl ? contrasenaCumpleTodo(inputPassEl.value, true) : true;
            const habilitar = hayCambios && passValida;

            btnSubmitEl.disabled = !habilitar;
            if (habilitar) {
                btnSubmitEl.classList.remove('opacity-50', 'cursor-not-allowed');
            } else {
                btnSubmitEl.classList.add('opacity-50', 'cursor-not-allowed');
            }
        };

        evaluar();

        campos.forEach((el) => {
            el.addEventListener('input', evaluar);
            el.addEventListener('change', evaluar);
        });

        return evaluar;
    }

    function animarIconoBoton(boton) {
        if (!boton) return;
        const icono = boton.querySelector('img');
        if (!icono) return;

        icono.classList.remove('animar-giro-actualizar');
        void icono.offsetWidth;
        icono.classList.add('animar-giro-actualizar');
        icono.addEventListener('animationend', () => {
            icono.classList.remove('animar-giro-actualizar');
        }, { once: true });
    }

    function resaltarFilaEditada() {
        if (!ultimoRegistroEditado) return;

        const { tipo, id } = ultimoRegistroEditado;
        const selector = tipo === 'empleado'
            ? `tr[data-emp-id="${id}"]`
            : `tr[data-cam-id="${id}"]`;

        const fila = document.querySelector(selector);
        ultimoRegistroEditado = null;

        if (!fila) return;

        fila.classList.remove('fila-editada-resaltada');
        void fila.offsetWidth;
        fila.classList.add('fila-editada-resaltada');
        fila.addEventListener('animationend', () => {
            fila.classList.remove('fila-editada-resaltada');
        }, { once: true });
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

        toast.className = `pointer-events-auto px-4 py-3 rounded-xl shadow-xl text-xs font-semibold border flex items-center gap-2 animate-toast-8s ${bgColor}`;
        toast.innerHTML = `<span>${mensaje}</span>`;

        contenedor.appendChild(toast);

        setTimeout(() => {
            toast.remove();
        }, 8000);
    }

    function reemplazarTbodyDesdeHtml(idTbody, htmlFragmento) {
        const actual = document.getElementById(idTbody);
        if (!actual) return;

        const tablaTemp = document.createElement('table');
        tablaTemp.innerHTML = htmlFragmento;
        const nuevo = tablaTemp.querySelector(`#${idTbody}`);

        if (nuevo) {
            actual.replaceWith(nuevo);
        }
    }

    function actualizarTablas(boton = null) {
        if (boton) {
            animarIconoBoton(boton);
        }

        const url = `empleados.php?solo_tablas=1&_=${Date.now()}`;
        return fetch(url, {
            method: 'GET',
            cache: 'no-store',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (!data.success || !data.html) return false;

            reemplazarTbodyDesdeHtml('tbodyEmpleados', data.html);
            reemplazarTbodyDesdeHtml('tbodyCamaristas', data.html);

            filtrarTablas();
            resaltarFilaEditada();
            return true;
        })
        .catch(() => {
            return false;
        });
    }

    function posicionarVentanaFlotante(ventanaHtml, contenedor, anchoEstimado = 448, altoEstimado = 480) {
        const ventanasAbiertas = contenedor.querySelectorAll('.ventana-modal').length;
        const anchoReal = Math.min(anchoEstimado, Math.max(260, window.innerWidth - 24));
        const altoReal = Math.min(altoEstimado, Math.max(180, window.innerHeight - 24));

        const centroBaseX = Math.max(12, (window.innerWidth - anchoReal) / 2);
        const centroBaseY = Math.max(12, (window.innerHeight - altoReal) / 2);

        const esMovil = window.innerWidth < 640;
        const cascadeOffset = esMovil ? 0 : (ventanasAbiertas % 8) * 24;

        const maxX = Math.max(12, window.innerWidth - anchoReal - 12);
        const maxY = Math.max(12, window.innerHeight - altoReal - 12);

        const startXPos = Math.min(maxX, Math.max(12, centroBaseX + cascadeOffset));
        const startYPos = Math.min(maxY, Math.max(12, centroBaseY + cascadeOffset));

        zIndexCounter++;

        ventanaHtml.style.width = `${anchoReal}px`;
        ventanaHtml.style.maxWidth = `${anchoReal}px`;
        ventanaHtml.style.setProperty('--pos-x', startXPos + 'px');
        ventanaHtml.style.setProperty('--pos-y', startYPos + 'px');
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
                const modalReqPass = document.getElementById('modalRequisitosPass');
                if (modalReqPass) modalReqPass.classList.add('hidden');
                ventana.remove();
            });
        });

        let isDragging = false;
        let offsetX = 0, offsetY = 0;

        ventana.addEventListener('mousedown', (e) => {
            if (e.target.tagName === 'BUTTON' || e.target.closest('button') || e.target.tagName === 'A' || e.target.closest('a') || e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'LABEL' || e.target.tagName === 'IFRAME') {
                return;
            }

            e.preventDefault();
            isDragging = true;

            const rect = ventana.getBoundingClientRect();
            offsetX = e.clientX - rect.left;
            offsetY = e.clientY - rect.top;

            function onMouseMove(moveEvent) {
                if (!isDragging) return;
                const anchoVentana = ventana.getBoundingClientRect().width;
                const altoVentana = ventana.getBoundingClientRect().height;
                const maxX = Math.max(12, window.innerWidth - anchoVentana - 12);
                const maxY = Math.max(12, window.innerHeight - altoVentana - 12);
                const nextX = Math.min(maxX, Math.max(12, moveEvent.clientX - offsetX));
                const nextY = Math.min(maxY, Math.max(12, moveEvent.clientY - offsetY));
                ventana.style.left = nextX + 'px';
                ventana.style.top = nextY + 'px';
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

    function escaparHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function abrirModalVerPassword(emp) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-ver-password-' + emp.id_usuario;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-h-[calc(100vh-24px)] overflow-y-auto pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 448, 295);

        const hashTexto = emp.contrasena_hash || '';

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-4 sm:px-5 py-3 border-b border-gray-200 flex items-center justify-between gap-2 ">
                <div class="flex items-center gap-2 min-w-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-[#014d4e] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                    <h3 class="text-sm font-bold text-gray-900 truncate">Contraseña</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-2xl font-bold leading-none w-7 h-7 flex items-center justify-center transition-colors cursor-pointer shrink-0">&times;</button>
            </div>

            <div class="p-4 sm:p-5 space-y-3 text-xs text-gray-600">
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <strong class="text-gray-800">${escaparHtml(emp.nombre_completo)}</strong>
                    <span class="font-mono text-gray-500">${escaparHtml(emp.usuario || 'N/A')}</span>
                </div>

                <div class="space-y-1.5">
                    <label class="font-medium text-gray-700 block">Contraseña segura:</label>
                    <textarea id="txtHashBloqueado" readonly rows="3" aria-readonly="true" tabindex="-1"
                              class="w-full px-3 py-2 bg-gray-200/80 border border-gray-300 rounded-lg font-mono text-[11px] text-gray-600 break-all resize-none select-none pointer-events-none focus:outline-none">${escaparHtml(hashTexto)}</textarea>
                    <p class="text-[11px] leading-relaxed">
                        <span class="text-gray-900 font-semibold">Aviso:</span>
                        <span class="text-gray-500">Por seguridad, no podemos mostrar la contraseña actual. Lo que ves es una versión encriptada.</span>
                    </p>
                </div>

                <div class="pt-2 flex flex-wrap justify-end gap-2 border-t border-gray-100">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-medium transition-colors cursor-pointer">
                        Cerrar
                    </button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const txtHash = ventanaHtml.querySelector('#txtHashBloqueado');
        if (txtHash) {
            txtHash.addEventListener('mousedown', (ev) => ev.preventDefault());
            txtHash.addEventListener('selectstart', (ev) => ev.preventDefault());
            txtHash.addEventListener('beforeinput', (ev) => ev.preventDefault());
            txtHash.addEventListener('paste', (ev) => ev.preventDefault());
            txtHash.addEventListener('cut', (ev) => ev.preventDefault());
        }
    }

    function abrirModalAgregarUsuario() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-agregar-usuario';

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 448, 500);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between ">
                <div class="flex items-center gap-2">
                    <img src="icons/agregar_usuario.png" alt="Agregar Usuario" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Registrar Nuevo Usuario</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-2xl font-bold leading-none w-7 h-7 flex items-center justify-center transition-colors cursor-pointer">&times;</button>
            </div>

            <form id="formAgregarUsuario" action="registrar.php" method="POST" enctype="multipart/form-data" class="px-5 py-4 space-y-3 text-xs text-gray-600">
                <div class="mt-0 space-y-1">
                    <label for="modal_foto" class="font-medium text-gray-700 block">Foto de Perfil:</label>
                    <input type="file" id="modal_foto" name="foto" accept="image/*"
                           class="w-full text-xs text-gray-700 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border file:border-gray-300 file:text-xs file:font-semibold file:bg-gray-50 file:text-gray-700 hover:file:bg-gray-100 cursor-pointer">
                </div>

                <div class="space-y-1">
                    <label for="modal_usuario" class="font-medium text-gray-700 block">Usuario (Obligatorio):</label>
                    <input type="text" id="modal_usuario" name="usuario" placeholder="Crea un nuevo usuario " required autocomplete="off"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="space-y-1">
                    <label for="modal_contrasena" class="font-medium text-gray-700 block">Contraseña (Obligatorio):</label>
                    <input type="text" id="modal_contrasena" name="contrasena" placeholder="Crea una contraseña" minlength="8" required autocomplete="new-password"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="space-y-1">
                    <label for="modal_nombre_completo" class="font-medium text-gray-700 block">Nombre Completo (Obligatorio):</label>
                    <input type="text" id="modal_nombre_completo" name="nombre_completo" placeholder="Ej. Juan Carlos Pérez Gómez" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="modal_telefono" class="font-medium text-gray-700 block">Teléfono:</label>
                        <input type="text" id="modal_telefono" name="telefono" placeholder="9876543210"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                    </div>

                    <div class="space-y-1">
                        <label for="modal_correo" class="font-medium text-gray-700 block">Correo Electrónico:</label>
                        <input type="email" id="modal_correo" name="correo" placeholder="juan@hotel.sys"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                    </div>
                </div>

                <div class="space-y-1">
                    <label for="modal_rol" class="font-medium text-gray-700 block">Rol (Obligatorio):</label>
                    <select id="modal_rol" name="rol" required
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black bg-white">
                        <option value="">-- Selecciona un Rol --</option>
                        <option value="Administrador">Administrador</option>
                        <option value="Recepcionista">Recepcionista</option>
                        <option value="Gobernante">Gobernante</option>
                        <option value="Contador">Contador</option>
                        <option value="Vendedor">Vendedor</option>
                    </select>
                </div>

                <div class="pt-3 flex items-center justify-between gap-2 border-t border-gray-100">
                    <a href="avisoprivacidad.php" class="text-[11px] text-gray-500 hover:text-gray-800 hover:underline transition-colors">Políticas de privacidad</a>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                        <button type="submit" id="btnGuardarUsuarioModal" disabled class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-medium transition-colors cursor-pointer opacity-50">Confirmar</button>
                    </div>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const inputPass = ventanaHtml.querySelector('#modal_contrasena');
        const btnSubmit = ventanaHtml.querySelector('#btnGuardarUsuarioModal');
        vincularReglasContrasenaModal(inputPass, btnSubmit, false);

        const form = ventanaHtml.querySelector('#formAgregarUsuario');
        form.addEventListener('submit', function(e) {
            e.preventDefault();

            const errorPass = validarContrasenaCliente(inputPass.value);
            if (errorPass) {
                mostrarNotificacion(errorPass, 'error');
                inputPass.focus();
                return;
            }

            btnSubmit.disabled = true;
            btnSubmit.textContent = 'Confirmando...';

            const formData = new FormData(this);

            fetch('registrar.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    const modalReqPass = document.getElementById('modalRequisitosPass');
                    if (modalReqPass) modalReqPass.classList.add('hidden');
                    ventanaHtml.remove();
                    const mensajeLimpio = String(result.message || '¡Usuario registrado con éxito!')
                        .replace(/\s*Identificador asignado:.*$/i, '')
                        .trim();
                    mostrarNotificacion(mensajeLimpio, 'success');
                    actualizarTablas();
                } else {
                    mostrarNotificacion(result.message, 'error');
                    btnSubmit.disabled = false;
                    btnSubmit.textContent = 'Confirmar';
                }
            })
            .catch(() => {
                mostrarNotificacion('Ocurrió un error al procesar el registro.', 'error');
                btnSubmit.disabled = false;
                btnSubmit.textContent = 'Confirmar';
            });
        });
    }

    function abrirModalAgregarCamarista() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-agregar-camarista';

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 448, 500);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between ">
                <div class="flex items-center gap-2">
                    <img src="icons/escoba.png" alt="Agregar Camarista" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Registrar Nuevo Camarista</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-2xl font-bold leading-none w-7 h-7 flex items-center justify-center transition-colors cursor-pointer">&times;</button>
            </div>

            <form id="formAgregarCamarista" action="registrar_camarista.php" method="POST" enctype="multipart/form-data" class="px-5 py-4 space-y-3 text-xs text-gray-600">
                <div class="mt-0 space-y-1">
                    <label for="cam_foto" class="font-medium text-gray-700 block">Fotografía:</label>
                    <input type="file" id="cam_foto" name="foto" accept="image/png, image/jpeg, image/webp"
                           class="w-full text-xs text-gray-700 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border file:border-gray-300 file:text-xs file:font-semibold file:bg-gray-50 file:text-gray-700 hover:file:bg-gray-100 cursor-pointer">
                </div>

                <div class="space-y-1">
                    <label for="cam_nombre_completo" class="font-medium text-gray-700 block">Nombre Completo (Obligatorio):</label>
                    <input type="text" id="cam_nombre_completo" name="nombre_completo" placeholder="Ej. Juan Carlos Pérez Gómez" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="cam_telefono" class="font-medium text-gray-700 block">Teléfono:</label>
                        <input type="text" id="cam_telefono" name="telefono" placeholder="9876543210"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                    </div>

                    <div class="space-y-1">
                        <label for="cam_correo" class="font-medium text-gray-700 block">Correo Electrónico:</label>
                        <input type="email" id="cam_correo" name="correo" placeholder="juan@hotel.sys"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                    </div>
                </div>

                <div class="space-y-1">
                    <label for="cam_usuario" class="font-medium text-gray-700 block">Usuario:</label>
                    <input type="text" id="cam_usuario" name="usuario" placeholder="Nombre de usuario" required autocomplete="off"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="space-y-1">
                    <label for="cam_password" class="font-medium text-gray-700 block">Contraseña (Obligatorio):</label>
                    <input type="text" id="cam_password" name="password" placeholder="Crea una contraseña" minlength="8" required autocomplete="new-password"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="pt-3 flex items-center justify-between gap-2 border-t border-gray-100">
                    <a href="avisoprivacidad.php" class="text-[11px] text-gray-500 hover:text-gray-800 hover:underline transition-colors">Políticas de privacidad</a>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                        <button type="submit" id="btnGuardarCamaristaModal" disabled class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-medium transition-colors cursor-pointer opacity-50">Confirmar</button>
                    </div>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const inputPass = ventanaHtml.querySelector('#cam_password');
        const btnSubmit = ventanaHtml.querySelector('#btnGuardarCamaristaModal');
        vincularReglasContrasenaModal(inputPass, btnSubmit, false);

        const form = ventanaHtml.querySelector('#formAgregarCamarista');
        form.addEventListener('submit', function(e) {
            e.preventDefault();

            const errorPass = validarContrasenaCliente(inputPass.value);
            if (errorPass) {
                mostrarNotificacion(errorPass, 'error');
                inputPass.focus();
                return;
            }

            btnSubmit.disabled = true;
            btnSubmit.textContent = 'Confirmando...';

            const formData = new FormData(this);

            fetch('registrar_camarista.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    const modalReqPass = document.getElementById('modalRequisitosPass');
                    if (modalReqPass) modalReqPass.classList.add('hidden');
                    ventanaHtml.remove();
                    mostrarNotificacion(result.message, 'success');
                    actualizarTablas();
                } else {
                    mostrarNotificacion(result.message, 'error');
                    btnSubmit.disabled = false;
                    btnSubmit.textContent = 'Confirmar';
                }
            })
            .catch(() => {
                mostrarNotificacion('Ocurrió un error al registrar el camarista.', 'error');
                btnSubmit.disabled = false;
                btnSubmit.textContent = 'Confirmar';
            });
        });
    }

    function abrirModalEditarEmpleado(emp) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-editar-empleado-' + emp.id_usuario;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const roles = ['Administrador', 'Recepcionista', 'Gobernante', 'Camarista', 'Contador'];
        const opcionesRol = roles.map(r => `<option value="${r}" ${emp.rol === r ? 'selected' : ''}>${r}</option>`).join('');

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 448, 500);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between ">
                <div class="flex items-center gap-2">
                    <img src="icons/editar.png" alt="Editar Empleado" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Editar Empleado</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-2xl font-bold leading-none w-7 h-7 flex items-center justify-center transition-colors cursor-pointer">&times;</button>
            </div>

            <form id="formEditarEmpleadoModal" action="editar_empleado.php?id=${emp.id_usuario}" method="POST" enctype="multipart/form-data" class="px-5 py-4 space-y-3 text-xs text-gray-600">
                <input type="hidden" name="id_usuario" value="${emp.id_usuario}">

                <div class="mt-0 space-y-1">
                    <label class="font-medium text-gray-700 block">Foto de Perfil:</label>
                    <div class="flex items-center gap-3">
                        ${emp.foto ? `<img src="${escaparHtml(emp.foto)}" alt="Foto" class="w-10 h-10 rounded-full object-cover border border-gray-200 shrink-0">` : `<span class="inline-block px-2 py-1 bg-gray-100 text-gray-500 rounded text-[10px] shrink-0">Sin foto</span>`}
                        <input type="file" name="foto" accept="image/*"
                               class="w-full text-xs text-gray-700 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border file:border-gray-300 file:text-xs file:font-semibold file:bg-gray-50 file:text-gray-700 hover:file:bg-gray-100 cursor-pointer">
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700 block">Nombre Completo:</label>
                    <input type="text" name="nombre_completo" value="${escaparHtml(emp.nombre_completo)}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="font-medium text-gray-700 block">Teléfono:</label>
                        <input type="text" name="telefono" value="${escaparHtml(emp.telefono)}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                    </div>

                    <div class="space-y-1">
                        <label class="font-medium text-gray-700 block">Correo Electrónico:</label>
                        <input type="email" name="correo" value="${escaparHtml(emp.correo)}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700 block">Usuario:</label>
                    <input type="text" name="usuario" value="${escaparHtml(emp.usuario)}" required autocomplete="username"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700 block">Nueva Contraseña:</label>
                    <input type="text" id="editar_emp_contrasena" name="contrasena" minlength="8" placeholder="Deja en blanco para conservar la actual" autocomplete="new-password"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700 block">Rol (Obligatorio):</label>
                    <select name="rol" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black bg-white">
                        <option value="">-- Selecciona un Rol --</option>
                        ${opcionesRol}
                    </select>
                </div>

                <div class="pt-3 flex justify-end gap-2 border-t border-gray-100">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="submit" id="btnActualizarEmpleadoModal" disabled class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-medium transition-colors cursor-pointer opacity-50">Guardar</button>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const formEditarEmp = ventanaHtml.querySelector('#formEditarEmpleadoModal');
        const inputPass = ventanaHtml.querySelector('#editar_emp_contrasena');
        const btn = ventanaHtml.querySelector('#btnActualizarEmpleadoModal');
        const evaluarCambiosEmp = vincularCambiosEdicionModal(formEditarEmp, btn, inputPass);
        vincularReglasContrasenaModal(inputPass, btn, true, evaluarCambiosEmp);

        formEditarEmp.addEventListener('submit', function(e) {
            e.preventDefault();

            if (inputPass.value !== '') {
                const errorPass = validarContrasenaCliente(inputPass.value);
                if (errorPass) {
                    mostrarNotificacion(errorPass, 'error');
                    inputPass.focus();
                    return;
                }
            }

            btn.disabled = true;
            btn.textContent = 'Guardando...';

            fetch(`editar_empleado.php?id=${emp.id_usuario}`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(this)
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    const modalReqPass = document.getElementById('modalRequisitosPass');
                    if (modalReqPass) modalReqPass.classList.add('hidden');
                    ultimoRegistroEditado = { tipo: 'empleado', id: emp.id_usuario };
                    ventanaHtml.remove();
                    mostrarNotificacion(res.message, 'success');
                    actualizarTablas();
                } else {
                    mostrarNotificacion(res.message, 'error');
                    btn.disabled = false;
                    btn.textContent = 'Guardar';
                }
            })
            .catch(() => {
                mostrarNotificacion('Error al actualizar empleado.', 'error');
                btn.disabled = false;
                btn.textContent = 'Guardar';
            });
        });
    }

    function abrirModalEliminarEmpleado(emp) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-eliminar-empleado-' + emp.id_usuario;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 180);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between ">
                <div class="flex items-center gap-2">
                    <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-red-600">Eliminar Empleado</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-2xl font-bold leading-none w-7 h-7 flex items-center justify-center transition-colors cursor-pointer">&times;</button>
            </div>

            <div class="p-5 space-y-4 text-xs text-gray-600">
                <p>¿Estás seguro de que deseas eliminar a <strong>${escaparHtml(emp.nombre_completo)}</strong>?</p>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="button" id="btnConfirmarEliminarEmpleado" class="px-4 py-2 bg-red-600 text-white rounded-lg text-xs font-medium hover:bg-red-700 transition-colors cursor-pointer">Sí, eliminar</button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#btnConfirmarEliminarEmpleado').addEventListener('click', function() {
            const btn = this;
            btn.disabled = true;
            btn.textContent = 'Eliminando...';

            const formData = new FormData();
            formData.append('id_usuario', emp.id_usuario);

            fetch('eliminar_empleado.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    ventanaHtml.remove();
                    mostrarNotificacion(res.message, 'success');
                    actualizarTablas();
                } else {
                    mostrarNotificacion(res.message, 'error');
                    btn.disabled = false;
                    btn.textContent = 'Sí, eliminar';
                }
            })
            .catch(() => {
                mostrarNotificacion('Error al eliminar empleado.', 'error');
                btn.disabled = false;
                btn.textContent = 'Sí, eliminar';
            });
        });
    }

    function abrirModalEditarCamarista(cam) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-editar-camarista-' + cam.id_camarista;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 448, 500);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between ">
                <div class="flex items-center gap-2">
                    <img src="icons/editar.png" alt="Editar Camarista" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Editar Camarista</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-2xl font-bold leading-none w-7 h-7 flex items-center justify-center transition-colors cursor-pointer">&times;</button>
            </div>

            <form id="formEditarCamaristaModal" action="editar_camarista.php?id=${cam.id_camarista}" method="POST" enctype="multipart/form-data" class="px-5 py-4 space-y-3 text-xs text-gray-600">
                <input type="hidden" name="id_camarista" value="${cam.id_camarista}">

                <div class="mt-0 space-y-1">
                    <label class="font-medium text-gray-700 block">Fotografía:</label>
                    <div class="flex items-center gap-3">
                        ${cam.foto ? `<img src="${escaparHtml(cam.foto)}" alt="Foto" class="w-10 h-10 rounded-full object-cover border border-gray-200 shrink-0">` : `<span class="inline-block px-2 py-1 bg-gray-100 text-gray-500 rounded text-[10px] shrink-0">Sin foto</span>`}
                        <input type="file" name="foto" accept="image/png, image/jpeg, image/webp"
                               class="w-full text-xs text-gray-700 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border file:border-gray-300 file:text-xs file:font-semibold file:bg-gray-50 file:text-gray-700 hover:file:bg-gray-100 cursor-pointer">
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700 block">Nombre Completo:</label>
                    <input type="text" name="nombre_completo" value="${escaparHtml(cam.nombre_completo)}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="font-medium text-gray-700 block">Teléfono:</label>
                        <input type="text" name="telefono" value="${escaparHtml(cam.telefono)}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                    </div>

                    <div class="space-y-1">
                        <label class="font-medium text-gray-700 block">Correo Electrónico:</label>
                        <input type="email" name="correo" value="${escaparHtml(cam.correo)}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700 block">Usuario:</label>
                    <input type="text" name="usuario" value="${escaparHtml(cam.usuario)}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="space-y-1">
                    <label class="font-medium text-gray-700 block">Nueva Contraseña:</label>
                    <input type="text" id="editar_cam_password" name="password" minlength="8" placeholder=" Deja en blanco para mantener la actual" autocomplete="new-password"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:ring-1 focus:ring-black">
                </div>

                <div class="pt-3 flex justify-end gap-2 border-t border-gray-100">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="submit" id="btnActualizarCamaristaModal" disabled class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-medium transition-colors cursor-pointer opacity-50">Guardar</button>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        const formEditarCam = ventanaHtml.querySelector('#formEditarCamaristaModal');
        const inputPass = ventanaHtml.querySelector('#editar_cam_password');
        const btn = ventanaHtml.querySelector('#btnActualizarCamaristaModal');
        const evaluarCambiosCam = vincularCambiosEdicionModal(formEditarCam, btn, inputPass);
        vincularReglasContrasenaModal(inputPass, btn, true, evaluarCambiosCam);

        formEditarCam.addEventListener('submit', function(e) {
            e.preventDefault();

            if (inputPass.value !== '') {
                const errorPass = validarContrasenaCliente(inputPass.value);
                if (errorPass) {
                    mostrarNotificacion(errorPass, 'error');
                    inputPass.focus();
                    return;
                }
            }

            btn.disabled = true;
            btn.textContent = 'Guardando...';

            fetch(`editar_camarista.php?id=${cam.id_camarista}`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(this)
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    const modalReqPass = document.getElementById('modalRequisitosPass');
                    if (modalReqPass) modalReqPass.classList.add('hidden');
                    ultimoRegistroEditado = { tipo: 'camarista', id: cam.id_camarista };
                    ventanaHtml.remove();
                    mostrarNotificacion(res.message, 'success');
                    actualizarTablas();
                } else {
                    mostrarNotificacion(res.message, 'error');
                    btn.disabled = false;
                    btn.textContent = 'Guardar';
                }
            })
            .catch(() => {
                mostrarNotificacion('Error al actualizar camarista.', 'error');
                btn.disabled = false;
                btn.textContent = 'Guardar';
            });
        });
    }

    function abrirModalEliminarCamarista(cam) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-eliminar-camarista-' + cam.id_camarista;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 180);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between ">
                <div class="flex items-center gap-2">
                    <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-red-600">Eliminar Camarista</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-2xl font-bold leading-none w-7 h-7 flex items-center justify-center transition-colors cursor-pointer">&times;</button>
            </div>

            <div class="p-5 space-y-4 text-xs text-gray-600">
                <p>¿Estás seguro de que deseas eliminar al camarista <strong>${escaparHtml(cam.nombre_completo)}</strong>?</p>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cancelar</button>
                    <button type="button" id="btnConfirmarEliminarCamarista" class="px-4 py-2 bg-red-600 text-white rounded-lg text-xs font-medium hover:bg-red-700 transition-colors cursor-pointer">Sí, eliminar</button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#btnConfirmarEliminarCamarista').addEventListener('click', function() {
            const btn = this;
            btn.disabled = true;
            btn.textContent = 'Eliminando...';

            const formData = new FormData();
            formData.append('id_camarista', cam.id_camarista);

            fetch('eliminar_camarista.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    ventanaHtml.remove();
                    mostrarNotificacion(res.message, 'success');
                    actualizarTablas();
                } else {
                    mostrarNotificacion(res.message, 'error');
                    btn.disabled = false;
                    btn.textContent = 'Sí, eliminar';
                }
            })
            .catch(() => {
                mostrarNotificacion('Error al eliminar camarista.', 'error');
                btn.disabled = false;
                btn.textContent = 'Sí, eliminar';
            });
        });
    }

    function filtrarTablas() {
        let input = document.getElementById('buscadorGlobal');
        let filtro = input ? input.value.toLowerCase() : '';

        // Filtrar Tabla de Empleados
        let tablaEmpleados = document.getElementById('tablaEmpleados');
        if (tablaEmpleados) {
            let filasEmpleados = tablaEmpleados.getElementsByTagName('tr');
            for (let i = 1; i < filasEmpleados.length; i++) {
                let fila = filasEmpleados[i];
                if (fila.cells.length <= 1) continue;

                let textoFila = fila.textContent || fila.innerText;
                if (textoFila.toLowerCase().indexOf(filtro) > -1) {
                    fila.style.display = "";
                } else {
                    fila.style.display = "none";
                }
            }
        }

        // Filtrar Tabla de Camaristas
        let tablaCamaristas = document.getElementById('tablaCamaristas');
        if (tablaCamaristas) {
            let filasCamaristas = tablaCamaristas.getElementsByTagName('tr');
            for (let i = 1; i < filasCamaristas.length; i++) {
                let fila = filasCamaristas[i];
                if (fila.cells.length <= 1) continue;

                let textoFila = fila.textContent || fila.innerText;
                if (textoFila.toLowerCase().indexOf(filtro) > -1) {
                    fila.style.display = "";
                } else {
                    fila.style.display = "none";
                }
            }
        }
    }
</script>

</body>
</html>