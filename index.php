<?php
// 1. Iniciar la sesión (Imprescindible para guardar la sesión del usuario)
session_start();

// 2. Si el usuario ya tiene sesión activa, redirigir directamente a home.php
if (isset($_SESSION['id_usuario'])) {
    header("Location: home.php");
    exit;
}

// 3. Incluir el archivo de conexión PDO
require_once 'config/conexion.php';

// Configuración de bloqueo por intentos fallidos
$max_intentos = 5;
$tiempo_bloqueo = 30; // segundos

if (!isset($_SESSION['login_intentos'])) {
    $_SESSION['login_intentos'] = 0;
}
if (!isset($_SESSION['login_bloqueado_hasta'])) {
    $_SESSION['login_bloqueado_hasta'] = 0;
}

// Revisar si el bloqueo ya expiró para limpiar contador
$ahora = time();
if ($_SESSION['login_bloqueado_hasta'] > 0 && $ahora >= $_SESSION['login_bloqueado_hasta']) {
    $_SESSION['login_intentos'] = 0;
    $_SESSION['login_bloqueado_hasta'] = 0;
}

$login_exitoso = false;

// 4. Procesar la información cuando el usuario envía el formulario (Patrón PRG para evitar reenvío al recargar)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ahora_post = time();

    if ($_SESSION['login_bloqueado_hasta'] > $ahora_post) {
        header("Location: index.php");
        exit;
    }

    if ($_SESSION['login_bloqueado_hasta'] > 0 && $ahora_post >= $_SESSION['login_bloqueado_hasta']) {
        $_SESSION['login_intentos'] = 0;
        $_SESSION['login_bloqueado_hasta'] = 0;
    }

    $usuario    = isset($_POST['usuario']) ? trim($_POST['usuario']) : '';
    $contrasena = isset($_POST['contrasena']) ? trim($_POST['contrasena']) : '';

    if (!empty($usuario) && !empty($contrasena)) {
        try {
            // Sentencia preparada con PDO: El uso de :usuario protege 100% contra Inyecciones SQL
            $stmt = $pdo->prepare("SELECT id_usuario, identificador, usuario, contraseña, nombre_completo, rol, foto 
                                   FROM usuarios 
                                   WHERE usuario = :usuario 
                                   LIMIT 1");
            $stmt->execute(['usuario' => $usuario]);
            $user_data = $stmt->fetch();

            // Verificación comparando el hash SHA-256
            if ($user_data && hash('sha256', $contrasena) === $user_data['contraseña']) {
                // Reiniciar contadores de bloqueo al iniciar sesión correctamente
                $_SESSION['login_intentos'] = 0;
                $_SESSION['login_bloqueado_hasta'] = 0;
                unset($_SESSION['flash_login_error']);

                // Guardar los datos del usuario en la sesión global
                $_SESSION['id_usuario']      = $user_data['id_usuario'];
                $_SESSION['identificador']   = $user_data['identificador'];
                $_SESSION['usuario']         = $user_data['usuario'];
                $_SESSION['nombre_completo'] = $user_data['nombre_completo'];
                $_SESSION['rol']             = $user_data['rol'];
                $_SESSION['foto']            = $user_data['foto'];

                $_SESSION['flash_login_exitoso'] = true;
                header("Location: index.php");
                exit;
            } else {
                $_SESSION['login_intentos']++;

                if ($_SESSION['login_intentos'] >= $max_intentos) {
                    $_SESSION['login_bloqueado_hasta'] = time() + $tiempo_bloqueo;
                    $_SESSION['login_intentos'] = 0;
                    unset($_SESSION['flash_login_error']);
                } else {
                    $_SESSION['flash_login_error'] = "Contraseña o usuario incorrecto";
                }

                header("Location: index.php");
                exit;
            }
        } catch (PDOException $e) {
            $_SESSION['flash_login_error'] = "Hubo un problema en el servidor.";
            header("Location: index.php");
            exit;
        }
    } else {
        $_SESSION['login_intentos']++;

        if ($_SESSION['login_intentos'] >= $max_intentos) {
            $_SESSION['login_bloqueado_hasta'] = time() + $tiempo_bloqueo;
            $_SESSION['login_intentos'] = 0;
            unset($_SESSION['flash_login_error']);
        } else {
            $_SESSION['flash_login_error'] = "Contraseña o usuario incorrecto";
        }

        header("Location: index.php");
        exit;
    }
}

// 5. Recuperar mensajes flash de un solo uso y borrarlos para que al actualizar la página no se repitan
$error = "";
if (!empty($_SESSION['flash_login_error'])) {
    $error = $_SESSION['flash_login_error'];
    unset($_SESSION['flash_login_error']);
}

if (!empty($_SESSION['flash_login_exitoso'])) {
    $login_exitoso = true;
    unset($_SESSION['flash_login_exitoso']);
}

$ahora_vista = time();
$segundos_restantes = ($_SESSION['login_bloqueado_hasta'] > $ahora_vista)
    ? ($_SESSION['login_bloqueado_hasta'] - $ahora_vista)
    : 0;
$bloqueado_actualmente = ($segundos_restantes > 0);

// 6. Cargar la configuración dinámica desde la tabla config_login
try {
    $stmt_conf = $pdo->query("SELECT * FROM config_login LIMIT 1");
    $conf = $stmt_conf->fetch();
} catch (PDOException $e) {
    $conf = [];
}

// Definir valores por defecto si la tabla aún está vacía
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
    <title>Inicio de Sesión - HotelSys</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes alertaSuaveEntrada {
            0% {
                opacity: 0;
                transform: translateY(-8px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .animate-alerta-suave {
            animation: alertaSuaveEntrada 0.35s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
    </style>
</head>
<body class="bg-gray-50 h-screen overflow-hidden flex select-none relative">

    <!-- Lado Izquierdo: Imagen / Panel Ilustrativo (60%) -->
    <div class="hidden lg:flex lg:w-[60%] relative overflow-hidden select-none">
        <!-- Imagen de fondo dinámica -->
        <img src="<?php echo htmlspecialchars($bg_login); ?>" alt="Ilustración Login" class="absolute inset-0 w-full h-full object-cover">
        
        <!-- Gradiente superpuesto para asegurar la legibilidad del texto abajo -->
        <div class="absolute inset-0 bg-gradient-to-t from-[#014d4e]/90 via-[#014d4e]/40 to-transparent"></div>

        <!-- Contenido de texto posicionado de manera absoluta en la esquina inferior izquierda -->
        <div class="absolute bottom-10 left-10 right-10 z-10 max-w-lg space-y-2 text-left">
            <h1 class="text-3xl font-bold tracking-tight text-white"><?php echo htmlspecialchars($titulo_left); ?></h1>
            <p class="text-xs text-gray-200 leading-relaxed">
                <?php echo htmlspecialchars($desc_left); ?>
            </p>
        </div>
    </div>

    <!-- Lado Derecho: Contenedor del Formulario de Login (40%) -->
    <div class="w-full lg:w-[40%] flex items-center justify-center p-8 sm:p-12 bg-white shadow-xl z-25 relative">
        
        <!-- Versión del Sistema en la esquina inferior derecha -->
        <div class="absolute bottom-4 right-6 text-[11px] text-gray-400 font-medium tracking-wider select-none">
            v2.0
        </div>

        <div class="w-full max-w-xs space-y-6">
            
            <!-- Logotipo y Títulos Centrados -->
            <div class="space-y-4 text-center select-none mt-2">
                <div class="flex justify-center mb-6">
                    <!-- Logotipo (Tamaño h-32, acercado con mb-6) -->
                    <img src="<?php echo htmlspecialchars($logo_login); ?>" alt="Logotipo Datasys" class="h-32 w-auto object-contain pointer-events-none">
                </div>
                <div class="space-y-1">
                    <h2 class="text-2xl font-bold tracking-tight text-gray-900">Inicio de Sesión</h2>
                    <p class="text-xs text-gray-500">Ingresa tus credenciales para acceder al sistema.</p>
                </div>
            </div>
            
            <!-- Texto de bloqueo sin caja con entrada animada -->
            <div id="alerta-bloqueo" class="<?php echo $bloqueado_actualmente ? 'animate-alerta-suave' : 'hidden'; ?> text-center text-xs font-semibold text-gray-900 transition-all duration-300">
                Haz fallado <span class="text-red-600">5</span> veces, intenta de nuevo mas tarde
            </div>

            <!-- Alerta de credenciales incorrectas (solo una vez por intento fallido) -->
            <?php if (!empty($error) && !$bloqueado_actualmente): ?>
                <div id="alerta-error-php" class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-600 font-medium animate-alerta-suave">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <!-- Formulario de ingreso -->
            <form id="form-login" action="index.php" method="POST" class="space-y-4 text-sm">
                <div>
                    <label for="usuario" class="block font-semibold text-gray-700 mb-1 select-none">Usuario</label>
                    <div class="relative flex items-center">
                        <span class="absolute left-3 text-gray-400 flex items-center pointer-events-none">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd" />
                            </svg>
                        </span>
                        <input type="text" id="usuario" name="usuario" required autocomplete="username" placeholder="Tu usuario"
                               <?php echo $bloqueado_actualmente ? 'disabled' : ''; ?>
                               class="w-full pl-9 pr-3 py-2.5 bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-transparent transition-all disabled:opacity-60 disabled:cursor-not-allowed">
                    </div>
                </div>
                
                <div>
                    <label for="contrasena" class="block font-semibold text-gray-700 mb-1 select-none">Contraseña</label>
                    <div class="relative flex items-center">
                        <span class="absolute left-3 text-gray-400 flex items-center pointer-events-none">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                            </svg>
                        </span>
                        <input type="password" id="contrasena" name="contrasena" required autocomplete="current-password" placeholder="••••••••"
                               <?php echo $bloqueado_actualmente ? 'disabled' : ''; ?>
                               class="w-full pl-9 pr-10 py-2.5 bg-gray-50 border border-gray-300 rounded-xl text-gray-900 tracking-widest placeholder:tracking-normal focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-transparent transition-all disabled:opacity-60 disabled:cursor-not-allowed">
                        
                        <button type="button" onclick="togglePassword()" aria-label="Mostrar u ocultar contraseña" class="absolute right-3 h-5 w-5 flex items-center justify-center text-gray-400 hover:text-gray-600 focus:outline-none cursor-pointer shrink-0">
                            <svg id="eye-off-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 shrink-0 block">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                            <svg id="eye-on-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 shrink-0 hidden">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                    <div class="flex justify-end mt-1.5">
                        <a href="recuperar.php" class="text-xs text-gray-500 hover:text-[#014d4e] font-medium transition-colors select-none">
                            Olvidé mi contraseña
                        </a>
                    </div>
                </div>
                
                <button id="btn-submit" type="submit"
                        <?php echo $bloqueado_actualmente ? 'disabled' : ''; ?>
                        class="w-full py-2.5 px-4 bg-[#014d4e] hover:bg-[#013b3c] text-white font-semibold rounded-xl shadow-sm transition-colors cursor-pointer text-sm disabled:opacity-75 disabled:cursor-not-allowed">
                    <?php if ($bloqueado_actualmente): ?>
                        Intentar de nuevo en: <span id="contador-segundos" class="font-bold"><?php echo (int)$segundos_restantes; ?></span>s
                    <?php else: ?>
                        Iniciar Sesión
                    <?php endif; ?>
                </button>
            </form>

            <!-- Enlace de camaristas con un margen superior aún más negativo (-mt-2.5) para acercarlo más -->
            <div class="text-center -mt-2.5 text-xs select-none">
                <a href="aviso_camarista.php" class="text-gray-600 hover:text-[#014d4e] font-medium transition-colors">
                    ¿Eres camarista? Haz clic aquí
                </a>
            </div>

        </div>
    </div>

    <!-- CAPA DE ANIMACIÓN -->
    <div id="transition-overlay" class="absolute inset-0 bg-white/30 backdrop-blur-[2px] z-50 flex flex-col items-center justify-center transition-opacity duration-200 <?php echo $login_exitoso ? 'flex' : 'hidden'; ?>">
        <div class="flex items-center space-x-3">
            <svg class="w-6 h-6 text-[#014d4e] animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <span class="text-base font-bold tracking-wide text-gray-900 animate-pulse"></span>
        </div>
    </div>

    <!-- Script JavaScript -->
    <script>
        function togglePassword() {
            const input = document.getElementById('contrasena');
            const eyeOffIcon = document.getElementById('eye-off-icon');
            const eyeOnIcon = document.getElementById('eye-on-icon');
            if (!input || !eyeOffIcon || !eyeOnIcon) return;

            if (input.type === 'password') {
                input.type = 'text';
                eyeOffIcon.classList.add('hidden');
                eyeOnIcon.classList.remove('hidden');
            } else {
                input.type = 'password';
                eyeOnIcon.classList.add('hidden');
                eyeOffIcon.classList.remove('hidden');
            }
        }

        let segundosRestantes = <?php echo (int)$segundos_restantes; ?>;
        if (segundosRestantes > 0) {
            const inputUsuario = document.getElementById('usuario');
            const inputContrasena = document.getElementById('contrasena');
            const btnSubmit = document.getElementById('btn-submit');
            const alertaBloqueo = document.getElementById('alerta-bloqueo');
            const spanSegundos = document.getElementById('contador-segundos');

            if (alertaBloqueo) {
                alertaBloqueo.classList.remove('hidden');
                alertaBloqueo.classList.add('animate-alerta-suave');
            }

            const intervaloBloqueo = setInterval(() => {
                segundosRestantes--;
                if (segundosRestantes > 0) {
                    const contadorActual = document.getElementById('contador-segundos');
                    if (contadorActual) {
                        contadorActual.textContent = segundosRestantes;
                    } else if (btnSubmit) {
                        btnSubmit.innerHTML = `Intentar de nuevo en: <span id="contador-segundos" class="font-bold">${segundosRestantes}</span>s`;
                    }
                } else {
                    clearInterval(intervaloBloqueo);
                    if (inputUsuario) inputUsuario.disabled = false;
                    if (inputContrasena) inputContrasena.disabled = false;
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.textContent = 'Iniciar Sesión';
                    }
                    if (alertaBloqueo) alertaBloqueo.classList.add('hidden');
                }
            }, 1000);
        }

<?php if ($login_exitoso): ?>
        setTimeout(function() {
            window.location.href = "home.php";
        }, 600);
        <?php endif; ?>
    </script>

</body>
</html>