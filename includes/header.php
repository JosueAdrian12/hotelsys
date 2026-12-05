
<?php
// Si no hay una sesión activa, la iniciamos de forma segura
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// FILTRO DE SEGURIDAD: Si no existe la sesión del usuario, lo mandamos al Login
if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

// Normalizar rol actual para control de visibilidad
$rol_actual = isset($_SESSION['rol']) ? mb_strtolower(trim($_SESSION['rol']), 'UTF-8') : '';
$es_camarista = ($rol_actual === 'camarista') || isset($_SESSION['id_camarista']);
$es_admin = in_array($rol_actual, ['administrador', 'admin'], true);
$es_contador = ($rol_actual === 'contador');

// Permisos por sección/botón según rol
$puede_inicio                 = $es_admin || in_array($rol_actual, ['recepcionista', 'gobernante', 'vendedor', 'contador'], true) || $es_camarista;
$puede_turnos                 = !$es_camarista && !$es_contador && ($es_admin || in_array($rol_actual, ['recepcionista', 'gobernante', 'vendedor'], true));

$puede_calendario_estancias   = $es_admin || in_array($rol_actual, ['recepcionista', 'contador'], true);
$puede_check_in               = $es_admin || ($rol_actual === 'recepcionista');
$puede_check_out              = $es_admin || ($rol_actual === 'recepcionista');
$puede_estancias              = $puede_calendario_estancias || $puede_check_in || $puede_check_out;

$puede_habitaciones           = $es_admin || in_array($rol_actual, ['recepcionista', 'gobernante', 'contador'], true);

$puede_lista_huespedes        = $es_admin || in_array($rol_actual, ['recepcionista', 'contador'], true);
$puede_historial_huespedes    = $es_admin || in_array($rol_actual, ['gobernante', 'contador'], true);
$puede_huespedes              = $puede_lista_huespedes || $puede_historial_huespedes;

$puede_empleados              = $es_admin || ($rol_actual === 'gobernante');
$puede_incidencias            = $es_admin || ($rol_actual === 'gobernante');
$puede_servicios              = $es_admin || ($rol_actual === 'vendedor');
$puede_turno_camarista        = $es_admin || $es_camarista;
$puede_configuracion          = $es_admin || in_array($rol_actual, ['recepcionista', 'gobernante', 'vendedor', 'contador'], true);
$puede_reportes               = $es_admin || ($rol_actual === 'contador');

// Configurar zona horaria local
date_default_timezone_set('America/Mexico_City');

// Arrays para traducir los días y meses al español de forma nativa
$dias_semana = [
    'Sunday' => 'Domingo', 'Monday' => 'Lunes', 'Tuesday' => 'Martes', 
    'Wednesday' => 'Miércoles', 'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado'
];
$meses_anio = [
    'January' => 'Enero', 'February' => 'Febrero', 'March' => 'Marzo', 'April' => 'Abril', 
    'May' => 'Mayo', 'June' => 'Junio', 'July' => 'Julio', 'August' => 'Agosto', 
    'September' => 'Septiembre', 'October' => 'Octubre', 'November' => 'Noviembre', 'December' => 'Diciembre'
];

$dia_ingles = date('l');
$mes_ingles = date('F');
$fecha_formateada = "Hoy es " . $dias_semana[$dia_ingles] . ", " . date('d') . " de " . $meses_anio[$mes_ingles] . " de " . date('Y');

// --- DETECCIÓN AUTOMÁTICA DE LA SECCIÓN PARA EL TÍTULO ---
$pagina_actual = basename($_SERVER['PHP_SELF']);

$paginas_estancias = ['calendario_estancias.php', 'check_in.php', 'check_out.php'];
$paginas_huespedes = ['huespedes.php', 'historial_estancias.php'];

$en_estancias = in_array($pagina_actual, $paginas_estancias, true);
$en_huespedes = in_array($pagina_actual, $paginas_huespedes, true);

$titulos_secciones = [
    'home.php'                  => 'Dashboard',
    'turnos.php'                => 'Control de Turnos',
    'calendario_estancias.php'  => 'Calendario de Estancias',
    'check_in.php'              => 'Check-in',
    'check_out.php'             => 'Check-out',
    'habitaciones.php'          => 'Habitaciones',
    'huespedes.php'             => 'Lista de Huéspedes',
    'historial_estancias.php'   => 'Historial de Huéspedes',
    'empleados.php'             => 'Empleados',
    'incidencias.php'           => 'Incidencias',
    'servicios.php'             => 'Servicios',
    'camaristas.php'            => 'Turno Camarista',
    'configuracion.php'         => 'Configuración',
    'reportes.php'              => 'Reportes',
    'perfil.php'                => 'Perfil de Usuario'
];

$subtitulo_dinamico = isset($titulos_secciones[$pagina_actual]) ? $titulos_secciones[$pagina_actual] : 'Dashboard';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HotelSys - <?php echo $subtitulo_dinamico; ?></title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- FontAwesome para iconos -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 text-gray-800 font-sans antialiased">

    <div class="flex h-screen overflow-hidden relative">

        <!-- OVERLAY OSCURO PARA MÓVIL -->
        <div id="sidebar-backdrop" onclick="toggleSidebar()" class="fixed inset-0 bg-black/40 z-30 hidden md:hidden transition-opacity"></div>

        <!-- SIDEBAR / HUB DE NAVEGACIÓN (ESCRITORIO + DRAWER MÓVIL) -->
        <aside id="sidebar-menu" class="fixed md:static inset-y-0 left-0 z-40 w-64 bg-white border-r border-gray-200 flex flex-col justify-between shadow-lg md:shadow-sm transform -translate-x-full md:translate-x-0 transition-transform duration-200 ease-in-out">
            <div>
                <div class="h-24 flex items-center justify-between md:justify-center px-4 border-b border-gray-100 md:border-b-0">
                    <img src="logotipo/principal.png" alt="HotelSys Logo" class="h-16 w-full object-contain">
                    <button type="button" onclick="toggleSidebar()" aria-label="Cerrar menú" class="md:hidden p-2 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-800 transition-colors">
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <!-- Enlaces del Menú -->
                <nav class="p-4 space-y-1 overflow-y-auto max-h-[calc(100vh-11rem)] md:max-h-[calc(100vh-12rem)]">
                    
                    <!-- 1. Inicio -->
                    <?php if ($puede_inicio): ?>
                    <a href="home.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg <?php echo ($pagina_actual == 'home.php') ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                        <i class="fa-solid fa-house w-5 text-center <?php echo ($pagina_actual == 'home.php') ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                        <span>Inicio</span>
                    </a>
                    <?php endif; ?>

                    <!-- 2. Control de Turnos -->
                    <?php if ($puede_turnos): ?>
                    <a href="turnos.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg <?php echo ($pagina_actual == 'turnos.php') ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                        <i class="fa-solid fa-clock w-5 text-center <?php echo ($pagina_actual == 'turnos.php') ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                        <span>Control de Turnos</span>
                    </a>
                    <?php endif; ?>

                    <!-- 3. Estancias (Desplegable) -->
                    <?php if ($puede_estancias): ?>
                    <div>
                        <button type="button" onclick="toggleDropdown('estancias-menu', 'estancias-icon')" class="w-full flex items-center justify-between px-4 py-2.5 rounded-lg <?php echo $en_estancias ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                            <div class="flex items-center gap-3">
                                <i class="fa-solid fa-bed w-5 text-center <?php echo $en_estancias ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                                <span>Estancias</span>
                            </div>
                            <i id="estancias-icon" class="fa-solid fa-chevron-down text-xs <?php echo $en_estancias ? 'text-teal-700 rotate-180' : 'text-gray-400'; ?> transition-transform duration-200"></i>
                        </button>
                        <div id="estancias-menu" class="<?php echo $en_estancias ? '' : 'hidden '; ?>pl-7 pr-1 py-1 space-y-1">
                            <?php if ($puede_calendario_estancias): ?>
                            <a href="calendario_estancias.php" class="flex items-center gap-2 py-2 px-2.5 rounded-md text-sm <?php echo ($pagina_actual == 'calendario_estancias.php') ? 'bg-gray-100 text-teal-800 font-semibold' : 'text-gray-600 hover:text-teal-800 hover:bg-gray-50 font-medium'; ?> transition-colors">
                                <span class="text-xs <?php echo ($pagina_actual == 'calendario_estancias.php') ? 'text-teal-700' : 'text-gray-400'; ?>">&gt;</span>
                                <span>Calendario de Estancias</span>
                            </a>
                            <?php endif; ?>
                            <?php if ($puede_check_in): ?>
                            <a href="check_in.php" class="flex items-center gap-2 py-2 px-2.5 rounded-md text-sm <?php echo ($pagina_actual == 'check_in.php') ? 'bg-gray-100 text-teal-800 font-semibold' : 'text-gray-600 hover:text-teal-800 hover:bg-gray-50 font-medium'; ?> transition-colors">
                                <span class="text-xs <?php echo ($pagina_actual == 'check_in.php') ? 'text-teal-700' : 'text-gray-400'; ?>">&gt;</span>
                                <span>Check-in</span>
                            </a>
                            <?php endif; ?>
                            <?php if ($puede_check_out): ?>
                            <a href="check_out.php" class="flex items-center gap-2 py-2 px-2.5 rounded-md text-sm <?php echo ($pagina_actual == 'check_out.php') ? 'bg-gray-100 text-teal-800 font-semibold' : 'text-gray-600 hover:text-teal-800 hover:bg-gray-50 font-medium'; ?> transition-colors">
                                <span class="text-xs <?php echo ($pagina_actual == 'check_out.php') ? 'text-teal-700' : 'text-gray-400'; ?>">&gt;</span>
                                <span>Check-out</span>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- 4. Habitaciones -->
                    <?php if ($puede_habitaciones): ?>
                    <a href="habitaciones.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg <?php echo ($pagina_actual == 'habitaciones.php') ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                        <i class="fa-solid fa-door-open w-5 text-center <?php echo ($pagina_actual == 'habitaciones.php') ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                        <span>Habitaciones</span>
                    </a>
                    <?php endif; ?>

                    <!-- 5. Huéspedes (Desplegable) -->
                    <?php if ($puede_huespedes): ?>
                    <div>
                        <button type="button" onclick="toggleDropdown('huespedes-menu', 'huespedes-icon')" class="w-full flex items-center justify-between px-4 py-2.5 rounded-lg <?php echo $en_huespedes ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                            <div class="flex items-center gap-3">
                                <i class="fa-solid fa-users w-5 text-center <?php echo $en_huespedes ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                                <span>Huéspedes</span>
                            </div>
                            <i id="huespedes-icon" class="fa-solid fa-chevron-down text-xs <?php echo $en_huespedes ? 'text-teal-700 rotate-180' : 'text-gray-400'; ?> transition-transform duration-200"></i>
                        </button>
                        <div id="huespedes-menu" class="<?php echo $en_huespedes ? '' : 'hidden '; ?>pl-7 pr-1 py-1 space-y-1">
                            <?php if ($puede_lista_huespedes): ?>
                            <a href="huespedes.php" class="flex items-center gap-2 py-2 px-2.5 rounded-md text-sm <?php echo ($pagina_actual == 'huespedes.php') ? 'bg-gray-100 text-teal-800 font-semibold' : 'text-gray-600 hover:text-teal-800 hover:bg-gray-50 font-medium'; ?> transition-colors">
                                <span class="text-xs <?php echo ($pagina_actual == 'huespedes.php') ? 'text-teal-700' : 'text-gray-400'; ?>">&gt;</span>
                                <span>Lista de Huéspedes</span>
                            </a>
                            <?php endif; ?>
                            <?php if ($puede_historial_huespedes): ?>
                            <a href="historial_estancias.php" class="flex items-center gap-2 py-2 px-2.5 rounded-md text-sm <?php echo ($pagina_actual == 'historial_estancias.php') ? 'bg-gray-100 text-teal-800 font-semibold' : 'text-gray-600 hover:text-teal-800 hover:bg-gray-50 font-medium'; ?> transition-colors">
                                <span class="text-xs <?php echo ($pagina_actual == 'historial_estancias.php') ? 'text-teal-700' : 'text-gray-400'; ?>">&gt;</span>
                                <span>Historial</span>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- 6. Empleados -->
                    <?php if ($puede_empleados): ?>
                    <a href="empleados.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg <?php echo ($pagina_actual == 'empleados.php') ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                        <i class="fa-solid fa-user-tie w-5 text-center <?php echo ($pagina_actual == 'empleados.php') ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                        <span>Empleados</span>
                    </a>
                    <?php endif; ?>

                    <!-- 7. Incidencias -->
                    <?php if ($puede_incidencias): ?>
                    <a href="incidencias.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg <?php echo ($pagina_actual == 'incidencias.php') ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                        <i class="fa-solid fa-triangle-exclamation w-5 text-center <?php echo ($pagina_actual == 'incidencias.php') ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                        <span>Incidencias</span>
                    </a>
                    <?php endif; ?>

                    <!-- 8. Servicios -->
                    <?php if ($puede_servicios): ?>
                    <a href="servicios.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg <?php echo ($pagina_actual == 'servicios.php') ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                        <i class="fa-solid fa-concierge-bell w-5 text-center <?php echo ($pagina_actual == 'servicios.php') ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                        <span>Servicios</span>
                    </a>
                    <?php endif; ?>

                    <!-- 10. Configuración -->
                    <?php if ($puede_configuracion): ?>
                    <a href="configuracion.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg <?php echo ($pagina_actual == 'configuracion.php') ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                        <i class="fa-solid fa-gear w-5 text-center <?php echo ($pagina_actual == 'configuracion.php') ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                        <span>Configuración</span>
                    </a>
                    <?php endif; ?>

                    <!-- 11. Reportes -->
                    <?php if ($puede_reportes): ?>
                    <a href="reportes.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg <?php echo ($pagina_actual == 'reportes.php') ? 'bg-teal-100/70 text-teal-900 font-semibold' : 'text-gray-700 hover:bg-gray-100 font-medium'; ?> transition-colors">
                        <i class="fa-solid fa-chart-line w-5 text-center <?php echo ($pagina_actual == 'reportes.php') ? 'text-teal-700' : 'text-gray-500'; ?>"></i>
                        <span>Reportes</span>
                    </a>
                    <?php endif; ?>
                </nav>
            </div>

            <!-- Cerrar Sesión -->
            <div class="p-4 border-t border-gray-100">
                <a href="logout.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-red-600 hover:bg-red-50 transition-colors font-medium">
                    <i class="fa-solid fa-right-from-bracket w-5 text-center"></i>
                    <span>Cerrar Sesión</span>
                </a>
            </div>
        </aside>

        <!-- CONTENIDO PRINCIPAL -->
        <main class="flex-1 flex flex-col overflow-y-auto w-full">
            <!-- Barra superior -->
            <header class="bg-white border-b border-gray-200 flex flex-row items-center justify-between px-4 sm:px-8 py-3.5 shadow-sm">
                <div class="flex items-center justify-between md:justify-start gap-3 flex-1 md:flex-initial">
                    <button type="button" onclick="toggleSidebar()" aria-label="Abrir menú" class="md:hidden p-2 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-100 transition-colors shrink-0">
                        <i class="fa-solid fa-bars text-base"></i>
                    </button>

                    <!-- Logo centrado en el medio solo en pantallas pequeñas -->
                    <div class="md:hidden flex-1 flex justify-center">
                        <img src="logotipo/principal.png" alt="HotelSys Logo" class="h-10 w-auto object-contain">
                    </div>

                    <!-- Título y subtítulo visibles desde md en adelante -->
                    <div class="hidden md:block">
                        <h1 class="text-xl font-bold tracking-tight text-gray-950">
                            Panel de Control / <span class="text-teal-800 font-extrabold"><?php echo $subtitulo_dinamico; ?></span>
                        </h1>
                        <p class="text-sm text-gray-500 mt-1">Resumen general de operaciones, indicadores y acceso rápido al sistema.</p>
                    </div>
                </div>
                
                <div class="flex flex-col items-end w-auto shrink-0">
                    <div class="flex items-center gap-2.5">
                        <!-- Nombre y rol visibles solo desde md en adelante -->
                        <div class="hidden md:block text-right">
                            <div class="text-sm text-gray-800 font-semibold leading-tight">
                                <?php echo htmlspecialchars($_SESSION['nombre_completo']); ?>
                            </div>
                            <div class="text-xs text-teal-700 font-medium">
                                <?php echo htmlspecialchars($_SESSION['rol']); ?>
                            </div>
                        </div>
                        
                        <?php 
                            $en_turno = false;
                            if (!$es_camarista) {
                                $stmt_check_turno = $pdo->prepare("SELECT id_turno FROM turnos WHERE id_usuario = :id_usuario AND estatus = 'abierto' LIMIT 1");
                                $stmt_check_turno->execute(['id_usuario' => $_SESSION['id_usuario']]);
                                $en_turno = $stmt_check_turno->fetch();
                            } else {
                                $stmt_camarista_estatus = $pdo->prepare("SELECT estatus FROM camaristas WHERE id_camarista = :id_camarista LIMIT 1");
                                $stmt_camarista_estatus->execute(['id_camarista' => $_SESSION['id_camarista']]);
                                $camarista_db = $stmt_camarista_estatus->fetch();
                                
                                if ($camarista_db) {
                                    $estatus_actual = strtolower(trim($camarista_db['estatus']));
                                    $en_turno = ($estatus_actual === 'activo' || $estatus_actual === 'descanso');
                                }
                            }

                            $ruta_imagen = isset($_SESSION['foto']) ? trim($_SESSION['foto']) : '';
                            $icono_default = "icons/usuario.png";
                        ?>

                        <div class="relative">
                            <button type="button" onclick="toggleDropdown('profile-dropdown', 'profile-chevron')" class="flex items-center gap-2.5 focus:outline-none py-1 px-1 rounded-lg hover:bg-gray-50 transition-colors">
                                <div class="relative inline-block -mt-1.5">
                                    <?php if (!empty($ruta_imagen) && file_exists($ruta_imagen)): ?>
                                        <img src="<?php echo htmlspecialchars($ruta_imagen); ?>" alt="Foto de Perfil" class="w-10 h-10 object-cover rounded-full border border-gray-300">
                                    <?php else: ?>
                                        <img src="<?php echo htmlspecialchars($icono_default); ?>" alt="Icono Usuario" class="w-9 h-9 object-contain">
                                    <?php endif; ?>

                                    <?php if ($en_turno): ?>
                                        <span class="absolute top-0 right-0 w-3 h-3 bg-green-500 border-2 border-white rounded-full shadow-sm"></span>
                                    <?php else: ?>
                                        <span class="absolute top-0 right-0 w-3 h-3 bg-gray-400 border-2 border-white rounded-full shadow-sm"></span>
                                    <?php endif; ?>
                                </div>
                                <i id="profile-chevron" class="fa-solid fa-chevron-down text-xs text-gray-500 transition-transform duration-200"></i>
                            </button>

                            <div id="profile-dropdown" class="hidden absolute right-0 mt-2 w-56 bg-white border border-gray-200 rounded-lg shadow-lg py-1 z-50">
                                <!-- Nombre y rol dentro del menú en pantallas pequeñas -->
                                <div class="md:hidden px-4 py-2.5 border-b border-gray-100">
                                    <div class="text-sm text-gray-800 font-semibold leading-tight">
                                        <?php echo htmlspecialchars($_SESSION['nombre_completo']); ?>
                                    </div>
                                    <div class="text-xs text-teal-700 font-medium mt-0.5">
                                        <?php echo htmlspecialchars($_SESSION['rol']); ?>
                                    </div>
                                </div>

                                <a href="configuracion.php" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-100 transition-colors">
                                    <i class="fa-solid fa-user text-gray-400 w-4"></i>
                                    <span>Perfil</span>
                                </a>
                                <?php if ($es_camarista): ?>
                                    <a href="camaristas.php" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-100 transition-colors">
                                        <i class="fa-solid fa-broom text-gray-400 w-4"></i>
                                        <span>Gestionar mi Estatus</span>
                                    </a>
                                <?php elseif (!$es_contador): ?>
                                    <a href="turnos.php" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-100 transition-colors">
                                        <i class="fa-solid fa-clock text-gray-400 w-4"></i>
                                        <span>Iniciar Turno</span>
                                    </a>
                                <?php endif; ?>
                                <div class="border-t border-gray-100 my-1"></div>
                                <a href="logout.php" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 transition-colors font-medium">
                                    <i class="fa-solid fa-right-from-bracket w-4"></i>
                                    <span>Cerrar Sesión</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Fecha visible solo desde md en adelante -->
                    <div class="hidden md:block text-xs text-gray-500 font-medium mt-2.5 pr-1">
                        <?php echo $fecha_formateada; ?>
                    </div>
                </div>
            </header>

<!-- SCRIPT NECESARIO PARA ABRIR LOS MENÚS DESPLEGABLES Y EL MENÚ MÓVIL -->
<script>
    function toggleSidebar() {
        const sidebar = document.getElementById('sidebar-menu');
        const backdrop = document.getElementById('sidebar-backdrop');

        if (sidebar && backdrop) {
            sidebar.classList.toggle('-translate-x-full');
            backdrop.classList.toggle('hidden');
        }
    }

    function toggleDropdown(menuId, iconId) {
        const menu = document.getElementById(menuId);
        const icon = document.getElementById(iconId);
        
        if (menu) {
            menu.classList.toggle('hidden');
        }
        if (icon) {
            icon.classList.toggle('rotate-180');
        }
    }
</script>