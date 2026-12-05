
<?php
session_start();
date_default_timezone_set('America/Mexico_City');

if (isset($_SESSION['id_usuario'])) {
    header("Location: home.php");
    exit;
}

$correoSesion = trim((string)($_SESSION['recuperar_usuario_correo'] ?? ''));
$correoQuery  = trim((string)($_GET['email'] ?? ''));
$esActualizadoGet = (($_GET['status'] ?? '') === 'updated');
$tokenGet     = trim((string)($_GET['done'] ?? ''));
$tokenSesion  = trim((string)($_SESSION['pass_actualizada_token'] ?? ''));

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    if ($esActualizadoGet) {
        if ($tokenSesion === '' || $tokenGet === '' || !hash_equals($tokenSesion, $tokenGet)) {
            header("Location: index.php");
            exit;
        }
        if ($correoSesion !== '' && $correoQuery !== '' && strtolower($correoQuery) !== strtolower($correoSesion)) {
            header("Location: index.php");
            exit;
        }
    } else {
        if (empty($_SESSION['codigo_verificado_login']) || $_SESSION['codigo_verificado_login'] !== true || $correoSesion === '') {
            header("Location: index.php");
            exit;
        }
        if ($correoQuery !== '' && strtolower($correoQuery) !== strtolower($correoSesion)) {
            header("Location: index.php");
            exit;
        }
    }
}

require_once 'config/conexion.php';

$feedback = "";
$mensaje_exito = "";
$actualizado = false;

function validarContrasenaSegura(string $password): ?string
{
    if (mb_strlen($password) < 8) {
        return "La nueva contraseña debe tener al menos 8 caracteres.";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return "La nueva contraseña debe incluir al menos una letra mayúscula.";
    }
    if (!preg_match('/[a-z]/', $password)) {
        return "La nueva contraseña debe incluir al menos una letra minúscula.";
    }
    if (!preg_match('/[0-9]/', $password)) {
        return "La nueva contraseña debe incluir al menos un número.";
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return "La nueva contraseña debe incluir al menos un carácter especial.";
    }
    return null;
}

$correo = '';
if (!empty($_GET['email'])) {
    $correo = trim($_GET['email']);
} elseif (!empty($_SESSION['recuperar_usuario_correo'])) {
    $correo = $_SESSION['recuperar_usuario_correo'];
}

if (isset($_SESSION['flash_pass_error']) && $_SESSION['flash_pass_error'] !== '') {
    $feedback = (string)$_SESSION['flash_pass_error'];
    unset($_SESSION['flash_pass_error']);
}

if (isset($_GET['status'])) {
    if ($_GET['status'] === 'mismatch') {
        $feedback = "Las contraseñas no coinciden.";
    } elseif ($_GET['status'] === 'weak' && $feedback === "") {
        $feedback = "La contraseña no cumple con los requisitos de seguridad.";
    } elseif ($_GET['status'] === 'short') {
        $feedback = "La contraseña debe tener al menos 6 caracteres.";
    } elseif ($_GET['status'] === 'invalid_session') {
        $feedback = "Verifica primero tu código de recuperación.";
    } elseif ($_GET['status'] === 'db_error') {
        $feedback = "Error de base de datos en el servidor.";
    } elseif ($_GET['status'] === 'updated') {
        $actualizado = true;
        $mensaje_exito = "¡Ya puedes iniciar sesión!";
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $correoPost = filter_var(trim($_POST["email"] ?? $correo), FILTER_VALIDATE_EMAIL);
    $pass1      = $_POST["password"] ?? '';
    $pass2      = $_POST["password_confirm"] ?? '';

    $qEmail = $correoPost ? urlencode($correoPost) : urlencode($correo);

    if (empty($_SESSION['codigo_verificado_login']) || $correoSesion === '' || !$correoPost || strtolower((string)$correoPost) !== strtolower($correoSesion)) {
        header("Location: index.php");
        exit();
    }

    if ($pass1 !== $pass2) {
        header("Location: cambiar_pass_login.php?email=" . $qEmail . "&status=mismatch");
        exit();
    }

    $errorPass = validarContrasenaSegura($pass1);
    if ($errorPass !== null) {
        $_SESSION['flash_pass_error'] = $errorPass;
        header("Location: cambiar_pass_login.php?email=" . $qEmail . "&status=weak");
        exit();
    }

    try {
        $hashPassword = hash('sha256', $pass1);

        $stmt = $pdo->prepare("UPDATE usuarios 
                               SET `contraseña` = :pass, codigo_reset = '', expiracion_codigo = NULL 
                               WHERE LOWER(correo) = LOWER(:correo)");
        $stmt->execute([
            'pass'   => $hashPassword,
            'correo' => $correoPost
        ]);

        $doneToken = bin2hex(random_bytes(16));
        $_SESSION['pass_actualizada_token'] = $doneToken;
        unset($_SESSION['codigo_verificado_login'], $_SESSION['recuperar_usuario_id']);

        header("Location: cambiar_pass_login.php?email=" . $qEmail . "&status=updated&done=" . urlencode($doneToken));
        exit();
    } catch (PDOException $e) {
        error_log("PDO error en cambiar_pass_login.php: " . $e->getMessage());
        header("Location: cambiar_pass_login.php?email=" . $qEmail . "&status=db_error");
        exit();
    }
}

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
    <title>Nueva Contraseña - HotelSys</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes alertaSuaveEntrada {
            0% { opacity: 0; transform: translateY(-8px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .animate-alerta-suave {
            animation: alertaSuaveEntrada 0.35s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
    </style>
</head>
<body class="bg-gray-50 h-screen overflow-hidden flex select-none relative">

    <!-- Lado Izquierdo: Imagen / Panel Ilustrativo (60%) -->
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

    <!-- Lado Derecho: Restablecer Contraseña (40%) -->
    <div class="w-full lg:w-[40%] flex items-center justify-center p-8 sm:p-12 bg-white shadow-xl z-20 relative">

        <div class="absolute bottom-4 right-6 text-[11px] text-gray-400 font-medium tracking-wider select-none">
            v2.0
        </div>

        <div class="w-full max-w-xs space-y-6">

            <div class="space-y-4 text-center select-none mt-2">
                <div class="flex justify-center mb-6">
                    <img src="<?php echo htmlspecialchars($logo_login); ?>" alt="Logotipo HotelSys" class="h-32 w-auto object-contain pointer-events-none">
                </div>
                <div class="space-y-1">
                    <h2 class="text-2xl font-bold tracking-tight text-gray-900"><?php echo $actualizado ? 'Contraseña Actualizada' : 'Nueva Contraseña'; ?></h2>
                    <?php if (!$actualizado): ?><p class="text-xs text-gray-500">Crea tu nueva contraseña para acceder al sistema</p><?php endif; ?>
                </div>
            </div>

            <?php if (!empty($feedback)): ?>
                <div class="p-3 bg-red-50 border border-red-200 text-red-600 rounded-xl text-xs font-medium animate-alerta-suave">
                    <?php echo htmlspecialchars($feedback); ?>
                </div>
            <?php endif; ?>

            <?php if ($actualizado && !empty($mensaje_exito)): ?>
                <div class="text-center text-xs font-semibold text-emerald-600 animate-alerta-suave">
                    <?php echo htmlspecialchars($mensaje_exito); ?>
                </div>
            <?php endif; ?>

            <?php if (!$actualizado): ?>
                <form action="cambiar_pass_login.php" method="POST" class="space-y-4 text-sm">
                    <input type="hidden" id="email" name="email" value="<?php echo htmlspecialchars($correo); ?>">

                    <div>
                        <label for="password" class="block font-semibold text-gray-700 mb-1 select-none">Nueva contraseña</label>
                        <div class="relative flex items-center">
                            <span class="absolute left-3 text-gray-400 flex items-center pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <input type="password" id="password" name="password" required autocomplete="new-password" placeholder="••••••••"
                                   class="w-full pl-9 pr-10 py-2.5 bg-gray-50 border border-gray-300 rounded-xl text-gray-900 tracking-widest placeholder:tracking-normal focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-transparent transition-all">
                            <button type="button" onclick="togglePassField('password', 'eye-off-1', 'eye-on-1')" aria-label="Mostrar u ocultar contraseña" class="absolute right-3 h-5 w-5 flex items-center justify-center text-gray-400 hover:text-gray-600 focus:outline-none cursor-pointer shrink-0">
                                <svg id="eye-off-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 shrink-0 block">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 10.07 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                                <svg id="eye-on-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 shrink-0 hidden">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="password_confirm" class="block font-semibold text-gray-700 mb-1 select-none">Confirmar contraseña</label>
                        <div class="relative flex items-center">
                            <span class="absolute left-3 text-gray-400 flex items-center pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password" placeholder="••••••••"
                                   class="w-full pl-9 pr-10 py-2.5 bg-gray-50 border border-gray-300 rounded-xl text-gray-900 tracking-widest placeholder:tracking-normal focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-transparent transition-all">
                            <button type="button" onclick="togglePassField('password_confirm', 'eye-off-2', 'eye-on-2')" aria-label="Mostrar u ocultar contraseña" class="absolute right-3 h-5 w-5 flex items-center justify-center text-gray-400 hover:text-gray-600 focus:outline-none cursor-pointer shrink-0">
                                <svg id="eye-off-2" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 shrink-0 block">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 10.07 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                                <svg id="eye-on-2" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 shrink-0 hidden">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit"
                            class="w-full py-2.5 px-4 bg-[#014d4e] hover:bg-[#013b3c] text-white font-semibold rounded-xl shadow-sm transition-colors cursor-pointer text-sm">
                        Guardar contraseña
                    </button>
                </form>
            <?php else: ?>
                <a href="index.php"
                   class="block w-full text-center py-2.5 px-4 bg-[#014d4e] hover:bg-[#013b3c] text-white font-semibold rounded-xl shadow-sm transition-colors text-sm">
                    Ir a iniciar sesión
                </a>
            <?php endif; ?>

            <?php if (!$actualizado): ?>
                <div class="text-center -mt-2.5 text-xs select-none">
                    <a href="index.php" class="text-gray-600 hover:text-[#014d4e] font-medium transition-colors">
                        Volver a inicio de sesión
                    </a>
                </div>
            <?php endif; ?>

        </div>
    </div>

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

    <script>
        function togglePassField(inputId, offId, onId) {
            const input = document.getElementById(inputId);
            const eyeOff = document.getElementById(offId);
            const eyeOn = document.getElementById(onId);
            if (!input || !eyeOff || !eyeOn) return;

            if (input.type === 'password') {
                input.type = 'text';
                eyeOff.classList.add('hidden');
                eyeOn.classList.remove('hidden');
            } else {
                input.type = 'password';
                eyeOn.classList.add('hidden');
                eyeOff.classList.remove('hidden');
            }
        }

        (function () {
            const inputPass = document.getElementById('password');
            const inputConfirm = document.getElementById('password_confirm');
            const modalReqPass = document.getElementById('modalRequisitosPass');
            const listaReq = document.getElementById('requisitosContrasena');
            const form = document.querySelector('form[action="cambiar_pass_login.php"]');

            if (!inputPass || !modalReqPass || !listaReq) return;

            function evaluarRequisitosContrasena(password) {
                return {
                    length: password.length >= 8,
                    upper: /[A-Z]/.test(password),
                    lower: /[a-z]/.test(password),
                    number: /[0-9]/.test(password),
                    special: /[^A-Za-z0-9]/.test(password)
                };
            }

            function validarContrasenaCliente(password) {
                const estado = evaluarRequisitosContrasena(password);
                if (!estado.length) return 'La nueva contraseña debe tener al menos 8 caracteres.';
                if (!estado.upper) return 'La nueva contraseña debe incluir al menos una letra mayúscula.';
                if (!estado.lower) return 'La nueva contraseña debe incluir al menos una letra minúscula.';
                if (!estado.number) return 'La nueva contraseña debe incluir al menos un número.';
                if (!estado.special) return 'La nueva contraseña debe incluir al menos un carácter especial.';
                return null;
            }

            function mostrarAlertaFeedback(mensaje) {
                let alerta = document.getElementById('alertaValidacionPass');
                if (!alerta) {
                    alerta = document.createElement('div');
                    alerta.id = 'alertaValidacionPass';
                    alerta.className = 'p-3 bg-red-50 border border-red-200 text-red-600 rounded-xl text-xs font-medium animate-alerta-suave';
                    if (form && form.parentNode) {
                        form.parentNode.insertBefore(alerta, form);
                    }
                }
                alerta.textContent = mensaje;
                alerta.classList.remove('hidden');
            }

            const posicionarModalPass = () => {
                const rect = inputPass.getBoundingClientRect();
                const anchoModal = 288;
                let left = rect.left;
                if (left + anchoModal > window.innerWidth - 12) {
                    left = Math.max(12, window.innerWidth - anchoModal - 12);
                }
                const top = rect.bottom + 8;
                modalReqPass.style.left = `${left}px`;
                modalReqPass.style.top = `${top}px`;
            };

            const actualizarModalPass = () => {
                const val = inputPass.value;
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

            inputPass.addEventListener('input', actualizarModalPass);
            inputPass.addEventListener('focus', () => {
                if (inputPass.value !== '') {
                    actualizarModalPass();
                }
            });
            inputPass.addEventListener('blur', () => {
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

            if (form) {
                form.addEventListener('submit', (e) => {
                    const errorPass = validarContrasenaCliente(inputPass.value);
                    if (errorPass) {
                        e.preventDefault();
                        mostrarAlertaFeedback(errorPass);
                        inputPass.focus();
                        return;
                    }
                    if (inputConfirm && inputPass.value !== inputConfirm.value) {
                        e.preventDefault();
                        mostrarAlertaFeedback('Las contraseñas no coinciden.');
                        inputConfirm.focus();
                    }
                });
            }
        })();
    </script>

</body>
</html>