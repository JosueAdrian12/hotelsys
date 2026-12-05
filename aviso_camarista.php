<?php
session_start();

if (isset($_SESSION['id_usuario'])) {
    header("Location: home.php");
    exit;
}

require_once 'config/conexion.php';

try {
    $stmt_conf = $pdo->query("SELECT * FROM config_login LIMIT 1");
    $conf = $stmt_conf ? $stmt_conf->fetch() : [];
} catch (PDOException $e) {
    $conf = [];
}

$bg_login    = !empty($conf['img_login']) ? $conf['img_login'] : 'icons/img_login.png';
$logo_login  = !empty($conf['img_logotipo']) ? $conf['img_logotipo'] : 'logotipo/logo.png';
$titulo_left = !empty($conf['texto']) ? $conf['texto'] : 'Sistema de administración hotelero';
$desc_left   = !empty($conf['descripcion']) ? $conf['descripcion'] : 'Sistema integral de gestión de estancias y administración hotelera. Optimiza el control de tus habitaciones y accesos de manera rápida y segura.';

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Descargar App - HotelSys</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes entradaSuave {
            0% {
                opacity: 0;
                transform: translateY(-8px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .animate-entrada-suave {
            animation: entradaSuave 0.35s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
    </style>
</head>
<body class="bg-gray-50 h-screen overflow-hidden flex select-none relative">

    <!-- Lado Izquierdo: Panel Ilustrativo (60%) -->
    <div class="hidden lg:flex lg:w-[60%] relative overflow-hidden select-none">
        <img src="<?php echo htmlspecialchars($bg_login); ?>" alt="Ilustración HotelSys" class="absolute inset-0 w-full h-full object-cover">
        <div class="absolute inset-0 bg-gradient-to-t from-[#014d4e]/90 via-[#014d4e]/40 to-transparent"></div>
        <div class="absolute bottom-10 left-10 right-10 z-10 max-w-lg space-y-2 text-left">
            <h1 class="text-3xl font-bold tracking-tight text-white"><?php echo htmlspecialchars($titulo_left); ?></h1>
            <p class="text-xs text-gray-200 leading-relaxed">
                <?php echo htmlspecialchars($desc_left); ?>
            </p>
        </div>
    </div>

    <!-- Lado Derecho: Aviso y Descarga para Camaristas (40%) -->
    <div class="w-full lg:w-[40%] flex items-center justify-center p-8 sm:p-12 bg-white shadow-xl z-20 relative">

        <div class="absolute bottom-4 right-6 text-[11px] text-gray-400 font-medium tracking-wider select-none">
            v2.0
        </div>

        <div class="w-full max-w-xs space-y-6 animate-entrada-suave">

            <div class="space-y-4 text-center select-none mt-2">
                <div class="flex justify-center mb-6">
                    <img src="<?php echo htmlspecialchars($logo_login); ?>" alt="Logotipo HotelSys" class="h-32 w-auto object-contain pointer-events-none">
                </div>

                <div class="space-y-2">
                    <h2 class="text-2xl font-bold tracking-tight text-gray-900">¿Eres camarista?</h2>
                    <p class="text-xs text-gray-600 leading-relaxed">
                        Descargar nuestra app para camaristas aquí.
                    </p>
                </div>
            </div>

            <div class="space-y-3 pt-1">
                <a href="descarga_apk/hotelsys.apk" download="hotelsys.apk"
                   class="w-full py-2.5 px-4 bg-[#014d4e] hover:bg-[#013b3c] text-white font-semibold rounded-xl shadow-sm transition-colors cursor-pointer text-sm flex items-center justify-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="7 10 12 15 17 10"></polyline>
                        <line x1="12" y1="15" x2="12" y2="3"></line>
                    </svg>
                    <span>Descargar</span>
                </a>

            </div>

            <div class="text-center -mt-2.5 text-xs select-none">
                <a href="index.php" class="text-gray-600 hover:text-[#014d4e] font-medium transition-colors">
                    Volver a inicio de sesión
                </a>
            </div>

        </div>
    </div>

</body>
</html>