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

try {
    // Consultamos los huéspedes con estancia activa, uniendo habitaciones y seleccionando fechas de entrada/salida
    $sql = "SELECT 
                h.id_huesped, 
                h.identificador, 
                h.nombre, 
                h.apellido_p, 
                h.apellido_m, 
                h.telefono, 
                h.correo, 
                h.nacionalidad,
                r.numero_habitacion,
                e.fecha_entrada,
                e.fecha_salida
            FROM huesped h
            JOIN estancias e ON h.id_huesped = e.id_huesped
            JOIN habitaciones r ON e.id_habitacion = r.id_habitacion
            WHERE LOWER(e.estatus_estancia) = 'activa'
            ORDER BY h.id_huesped DESC";
            
    $stmt = $pdo->query($sql);
    $huespedes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_db = "Error al consultar la lista de huéspedes con estancia activa: " . $e->getMessage();
}

include 'includes/header.php';
?>

<style>
    /* Desactivar selección de texto exclusivamente en el contenido principal, liberando header y menú lateral */
    body > div > main, 
    body > div > main * {
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
    }

    /* Permitir selección y clics libres en inputs, formularios, header, aside y nav */
    input, textarea, select, header, aside, nav {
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
        transform: translate3d(var(--pos-x), var(--pos-y), 0);
        backface-visibility: hidden;
    }
    
    @keyframes modalPopIn {
        0% {
            opacity: 0;
        }
        100% {
            opacity: 1;
        }
    }
    .animate-modal-open {
        animation: modalPopIn 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    }

    @keyframes fadeInOut {
        0% { opacity: 0; transform: translateY(-20px); }
        8% { opacity: 1; transform: translateY(0); }
        92% { opacity: 1; transform: translateY(0); }
        100% { opacity: 0; transform: translateY(-20px); }
    }
    .animate-toast-5s {
        animation: fadeInOut 5s ease-in-out forwards;
    }
</style>

<!-- CONTENEDOR PARA NOTIFICACIONES FLOTANTES (TOASTS) -->
<div id="contenedorNotificaciones" class="fixed top-5 right-5 z-[9999] flex flex-col gap-2 pointer-events-none"></div>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

    <!-- Encabezado y barra de búsqueda -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Huéspedes con Estancia Activa</h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Consulta y administra los huéspedes con estancia activa y su habitación asignada.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto justify-end">
            <div class="relative flex items-center w-full sm:w-64">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <img src="icons/lupa.png" alt="Buscar" class="w-3.5 h-3.5 object-contain opacity-50">
                </span>
                <input type="text" id="inputBusqueda" onkeyup="filtrarTabla()" placeholder="Buscar por nombre, habitación..."
                       class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-300 rounded-xl text-xs text-gray-800 focus:outline-none focus:ring-0 focus:border-gray-600 transition-all shadow-sm">
            </div>

            <button type="button" onclick="window.location.href='check_in.php'" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/cama.png" alt="Check-In" class="w-3.5 h-3.5 object-contain">
                <span>Check-In</span>
            </button>

            <button type="button" onclick="history.back()" style="background-color: #014d4e; color: #ffffff;" class="px-3 py-1.5 text-xs font-semibold rounded-xl hover:opacity-95 transition-opacity shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                <span>Regresar</span>
            </button>
        </div>
    </div>

    <!-- Tarjeta principal: Huéspedes registrados y Tabla -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4 text-xs text-gray-600">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
            <span class="text-xs md:text-sm font-semibold text-gray-800 flex items-center gap-2">
                <img src="icons/usuarios.png" alt="Huéspedes" class="w-4 h-4 object-contain">
                <span>Huéspedes registrados</span>
            </span>

            <button type="button" onclick="abrirModalReporteHuespedes()" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
                <img src="icons/pdf.png" alt="Imprimir" class="w-3.5 h-3.5 object-contain">
                <span>Imprimir</span>
            </button>
        </div>

        <?php if (isset($error_db)): ?>
            <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700 font-semibold">
                <?php echo htmlspecialchars($error_db); ?>
            </div>
        <?php endif; ?>

        <div class="overflow-x-auto border border-gray-200 rounded-lg">
            <table id="tablaHuespedes" class="w-full text-left border-collapse">
                <thead class="bg-gray-100 text-gray-700 border-b border-gray-200 text-[11px]">
                    <tr>
                        <th class="p-3 font-semibold">ID</th>
                        <th class="p-3 font-semibold">Habitación</th>
                        <th class="p-3 font-semibold">Entrada</th>
                        <th class="p-3 font-semibold">Salida</th>
                        <th class="p-3 font-semibold">Identificador</th>
                        <th class="p-3 font-semibold">Nombre</th>
                        <th class="p-3 font-semibold">Apellido Paterno</th>
                        <th class="p-3 font-semibold">Apellido Materno</th>
                        <th class="p-3 font-semibold">Teléfono</th>
                        <th class="p-3 font-semibold">Correo</th>
                        <th class="p-3 font-semibold">Nacionalidad</th>
                        <th class="p-3 font-semibold">Acciones</th>
                    </tr>
                </thead>
                <tbody class="text-[11px] divide-y divide-gray-200">
                    <?php if (!empty($huespedes)): ?>
                        <?php foreach ($huespedes as $h): ?>
                            <tr class="hover:bg-gray-50/80 transition-colors">
                                <td class="p-3 font-mono text-gray-600 align-middle"><?php echo htmlspecialchars($h['id_huesped']); ?></td>
                                <td class="p-3 align-middle">
                                    <span class="inline-block px-2.5 py-0.5 bg-teal-50 text-teal-800 border border-teal-200 font-semibold rounded-md text-[10px]">
                                        <?php echo htmlspecialchars($h['numero_habitacion']); ?>
                                    </span>
                                </td>
                                <td class="p-3 text-gray-700 align-middle whitespace-nowrap"><?php echo htmlspecialchars($h['fecha_entrada']); ?></td>
                                <td class="p-3 text-gray-700 align-middle whitespace-nowrap"><?php echo htmlspecialchars($h['fecha_salida']); ?></td>
                                <td class="p-3 font-mono text-gray-700 align-middle"><?php echo htmlspecialchars($h['identificador'] ?? 'N/A'); ?></td>
                                <td class="p-3 font-semibold text-gray-900 align-middle"><?php echo htmlspecialchars($h['nombre']); ?></td>
                                <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($h['apellido_p']); ?></td>
                                <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($h['apellido_m'] ?? ''); ?></td>
                                <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($h['telefono'] ?? 'N/A'); ?></td>
                                <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($h['correo'] ?? 'N/A'); ?></td>
                                <td class="p-3 text-gray-700 align-middle"><?php echo htmlspecialchars($h['nacionalidad'] ?? 'N/A'); ?></td>
                                <td class="p-3 align-middle whitespace-nowrap">
                                    <div class="flex items-center gap-2.5">
                                        <button type="button"
                                                title="Editar huésped"
                                                onclick='abrirModalEditarHuesped(<?php echo json_encode([
                                                    "id" => $h["id_huesped"],
                                                    "identificador" => $h["identificador"] ?? "",
                                                    "nombre" => $h["nombre"] ?? "",
                                                    "apellido_p" => $h["apellido_p"] ?? "",
                                                    "apellido_m" => $h["apellido_m"] ?? "",
                                                    "telefono" => $h["telefono"] ?? "",
                                                    "correo" => $h["correo"] ?? "",
                                                    "nacionalidad" => $h["nacionalidad"] ?? ""
                                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'
                                                class="transform hover:scale-125 transition-transform duration-200 ease-in-out inline-flex items-center justify-center">
                                            <img src="icons/editar.png" alt="Editar" class="w-4 h-4 object-contain">
                                        </button>

                                        <button type="button"
                                                title="Eliminar huésped"
                                                onclick='abrirModalEliminarHuesped(<?php echo json_encode([
                                                    "id" => $h["id_huesped"],
                                                    "nombre_completo" => trim(($h["nombre"] ?? "") . " " . ($h["apellido_p"] ?? "") . " " . ($h["apellido_m"] ?? "")),
                                                    "habitacion" => $h["numero_habitacion"] ?? ""
                                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'
                                                class="transform hover:scale-125 transition-transform duration-200 ease-in-out inline-flex items-center justify-center">
                                            <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr id="filaSinResultados">
                            <td colspan="12" class="p-5 text-center text-gray-400">No hay huéspedes con estancia activa actualmente.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</main>
</div>

<!-- CONTENEDOR GLOBAL DE MODALES FLOTANTES -->
<div id="contenedorModales" class="fixed inset-0 z-50 pointer-events-none overflow-hidden"></div>

<!-- SCRIPT DE BÚSQUEDA Y VENTANAS FLOTANTES ARRASTRABLES -->
<script>
    let zIndexCounter = 100;

    function filtrarTabla() {
        let input = document.getElementById("inputBusqueda");
        let filtro = input.value.toLowerCase();
        let tabla = document.getElementById("tablaHuespedes");
        let filas = tabla.getElementsByTagName("tr");

        for (let i = 1; i < filas.length; i++) {
            let fila = filas[i];
            if (fila.id === "filaSinResultados") continue;

            let textoFila = fila.textContent || fila.innerText;

            if (textoFila.toLowerCase().indexOf(filtro) > -1) {
                fila.style.display = "";
            } else {
                fila.style.display = "none";
            }
        }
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
        
        toast.className = `pointer-events-auto px-4 py-3 rounded-xl shadow-xl text-xs font-semibold border flex items-center gap-2 animate-toast-5s ${bgColor}`;
        toast.innerHTML = `<span>${mensaje}</span>`;
        
        contenedor.appendChild(toast);
        
        setTimeout(() => {
            toast.remove();
        }, 5000);
    }

    function escaparHtml(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }


    // --- VENTANA FLOTANTE REPORTE PDF HUÉSPEDES ---
    function abrirModalReporteHuespedes() {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-reporte-huespedes';
        const idIframe = 'iframeReporteHuespedes';

        if (!contenedor) {
            window.open('reportes/reporte_tabla_huespedes.php', '_blank');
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
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-[calc(100vw-2rem)] overflow-hidden pointer-events-auto animate-modal-open';

        posicionarVentanaFlotante(ventanaHtml, contenedor, anchoModal, altoIframe + 115);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/pdf.png" alt="PDF" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Reporte de Huéspedes con Estancia Activa</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors">&times;</button>
            </div>

            <div class="bg-white p-0">
                <iframe id="${idIframe}" src="reportes/reporte_tabla_huespedes.php?modal=1"
                        style="height: ${altoIframe}px;"
                        class="w-full border-0 bg-white block"></iframe>
            </div>

            <div class="px-5 py-3 bg-white border-t border-gray-200 flex items-center justify-between gap-2 text-xs">
                <div>
                    <a href="reportes/reporte_tabla_huespedes.php?descargar=1"
                       id="btnDescargarReporteHuespedesModal"
                       class="inline-flex items-center gap-1.5 px-4 py-2 bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 rounded-lg font-semibold transition-colors">
                        <img src="icons/descargar.png" alt="Descargar" class="w-4 h-4 object-contain">
                        Descargar
                    </a>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg font-medium hover:bg-gray-300 transition-colors">Cerrar</button>
                    <button type="button" id="btnImprimirReporteHuespedesModal"
                            class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg font-semibold transition-colors cursor-pointer">
                        Imprimir
                    </button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('#btnImprimirReporteHuespedesModal').addEventListener('click', function() {
            const iframe = document.getElementById(idIframe);
            if (iframe && iframe.contentWindow) {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }
        });
    }

    // --- VENTANA FLOTANTE EDITAR HUÉSPED ---
    function abrirModalEditarHuesped(data) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-editar-huesped-' + data.id;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-md w-full overflow-hidden pointer-events-auto animate-modal-open';
        
        posicionarVentanaFlotante(ventanaHtml, contenedor, 448, 450);

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/editar.png" alt="Editar" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-gray-900">Editar Huésped #${escaparHtml(data.id)}</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors">&times;</button>
            </div>
            
            <form class="form-editar-huesped p-6 space-y-3.5 text-xs text-gray-600">
                <input type="hidden" name="id_huesped" value="${escaparHtml(data.id)}">
                
                <div class="space-y-1">
                    <label class="font-medium text-gray-700">Identificador:</label>
                    <input type="text" name="identificador" value="${escaparHtml(data.identificador)}" readonly class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-500 cursor-not-allowed focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="font-medium text-gray-700">Nombre:</label>
                        <input type="text" name="nombre" value="${escaparHtml(data.nombre)}" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black">
                    </div>

                    <div class="space-y-1">
                        <label class="font-medium text-gray-700">Apellido Paterno:</label>
                        <input type="text" name="apellido_p" value="${escaparHtml(data.apellido_p)}" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="font-medium text-gray-700">Apellido Materno:</label>
                        <input type="text" name="apellido_m" value="${escaparHtml(data.apellido_m)}" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black">
                    </div>

                    <div class="space-y-1">
                        <label class="font-medium text-gray-700">Teléfono:</label>
                        <input type="text" name="telefono" value="${escaparHtml(data.telefono)}" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="font-medium text-gray-700">Correo Electrónico:</label>
                        <input type="email" name="correo" value="${escaparHtml(data.correo)}" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black">
                    </div>

                    <div class="space-y-1">
                        <label class="font-medium text-gray-700">Nacionalidad:</label>
                        <input type="text" name="nacionalidad" value="${escaparHtml(data.nacionalidad)}" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-black">
                    </div>
                </div>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors">Cancelar</button>
                    <button type="submit" style="background-color: #014d4e; color: #ffffff;" class="px-4 py-2 rounded-lg text-xs font-semibold hover:opacity-95 transition-opacity cursor-pointer">Guardar Cambios</button>
                </div>
            </form>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('.form-editar-huesped').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('ajax', '1');

            fetch('editar_huesped.php', {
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
            .catch(err => {
                console.error(err);
                mostrarNotificacion('Error al comunicarse con el servidor.', 'error');
            });
        });
    }

    // --- VENTANA FLOTANTE ELIMINAR HUÉSPED ---
    function abrirModalEliminarHuesped(data) {
        const contenedor = document.getElementById('contenedorModales');
        const idVentana = 'modal-eliminar-huesped-' + data.id;

        if (document.getElementById(idVentana)) {
            document.getElementById(idVentana).remove();
        }

        const ventanaHtml = document.createElement('div');
        ventanaHtml.id = idVentana;
        ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-sm w-full overflow-hidden pointer-events-auto animate-modal-open';
        
        posicionarVentanaFlotante(ventanaHtml, contenedor, 384, 210);

        const infoHab = data.habitacion ? ` (Habitación <strong>${escaparHtml(data.habitacion)}</strong>)` : '';

        ventanaHtml.innerHTML = `
            <div class="modal-header bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="icons/eliminar.png" alt="Eliminar" class="w-4 h-4 object-contain">
                    <h3 class="text-sm font-bold text-red-600">Eliminar Huésped</h3>
                </div>
                <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors">&times;</button>
            </div>
            
            <div class="p-6 space-y-4 text-xs text-gray-600">
                <p>¿Estás seguro de que deseas eliminar al huésped <strong>${escaparHtml(data.nombre_completo)}</strong>${infoHab}? Esta acción no se puede deshacer.</p>
                
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-300 transition-colors">Cancelar</button>
                    <button type="button" class="btn-confirmar-eliminar px-4 py-2 bg-red-600 text-white rounded-lg text-xs font-medium hover:bg-red-700 transition-colors">Sí, eliminar</button>
                </div>
            </div>
        `;

        contenedor.appendChild(ventanaHtml);
        configurarVentanaFlotante(ventanaHtml);

        ventanaHtml.querySelector('.btn-confirmar-eliminar').addEventListener('click', function() {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('id_huesped', data.id);

            fetch('eliminar_huesped.php', {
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
            .catch(err => {
                console.error(err);
                mostrarNotificacion('Error al comunicarse con el servidor.', 'error');
            });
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
            startXPos = Math.round(centroBaseX + cascadeOffset);
            startYPos = Math.round(centroBaseY + cascadeOffset);
        }
        
        zIndexCounter++;
        
        ventanaHtml.style.setProperty('--pos-x', startXPos + 'px');
        ventanaHtml.style.setProperty('--pos-y', startYPos + 'px');
        ventanaHtml.style.transform = `translate3d(${startXPos}px, ${startYPos}px, 0px)`;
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
        
        let posX = parseFloat(ventana.style.getPropertyValue('--pos-x')) || 0;
        let posY = parseFloat(ventana.style.getPropertyValue('--pos-y')) || 0;

        ventana.addEventListener('mousedown', (e) => {
            if (e.target.tagName === 'BUTTON' || e.target.closest('button') || e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT') {
                return;
            }

            e.preventDefault();
            isDragging = true;
            
            if (ventana.classList.contains('animate-modal-open')) {
                ventana.classList.remove('animate-modal-open');
                ventana.style.transform = `translate3d(${posX}px, ${posY}px, 0px)`;
            }

            startX = e.clientX - posX;
            startY = e.clientY - posY;

            function onMouseMove(moveEvent) {
                if (!isDragging) return;
                posX = Math.round(moveEvent.clientX - startX);
                posY = Math.round(moveEvent.clientY - startY);
                ventana.style.setProperty('--pos-x', posX + 'px');
                ventana.style.setProperty('--pos-y', posY + 'px');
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
</script>

</body>
</html>