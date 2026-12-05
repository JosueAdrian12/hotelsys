<?php
session_start();
date_default_timezone_set('America/Mexico_City');

if (isset($_SESSION['id_usuario'])) {
    header("Location: home.php");
    exit;
}

$correoSesion = trim((string)($_SESSION['recuperar_usuario_correo'] ?? ''));
$idSesion     = (int)($_SESSION['recuperar_usuario_id'] ?? 0);
$correoQuery  = trim((string)($_GET['email'] ?? ''));

if ($idSesion <= 0 || $correoSesion === '') {
    header("Location: index.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST" && $correoQuery !== '' && strtolower($correoQuery) !== strtolower($correoSesion)) {
    header("Location: index.php");
    exit;
}

require_once 'config/conexion.php';

$feedback = "";
$correo_precargado = $correoSesion;

// Obtener la marca de expiración actual en BD para vincular el temporizador a cada código generado
$expiracion_actual = '';
if ($correo_precargado !== '') {
    try {
        $stmtExp = $pdo->prepare("SELECT expiracion_codigo FROM usuarios WHERE LOWER(correo) = LOWER(:correo) LIMIT 1");
        $stmtExp->execute(['correo' => $correo_precargado]);
        $rowExp = $stmtExp->fetch(PDO::FETCH_ASSOC);
        if ($rowExp && !empty($rowExp['expiracion_codigo'])) {
            $expiracion_actual = (string)$rowExp['expiracion_codigo'];
        }
    } catch (PDOException $e) {
        $expiracion_actual = '';
    }
}

$codigo_incorrecto = false;
$limpiar_status_url = false;

if (isset($_GET['status'])) {
    if ($_GET['status'] === 'expired') {
        $feedback = "El código ha expirado. Solicita uno nuevo.";
    } elseif ($_GET['status'] === 'invalid' || $_GET['status'] === 'missing') {
        $codigo_incorrecto = true;
        $limpiar_status_url = true;
    } elseif ($_GET['status'] === 'db_error') {
        $feedback = "Error de base de datos en el servidor.";
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $correo           = filter_var(trim($_POST["email"] ?? ''), FILTER_VALIDATE_EMAIL);
    $codigo_ingresado = trim($_POST["codigo"] ?? '');

    if (!$correo || strtolower((string)$correo) !== strtolower($correoSesion)) {
        header("Location: index.php");
        exit();
    }

    if ($codigo_ingresado === '') {
        $qEmail = urlencode($correoSesion);
        header("Location: verificar_codigo_login.php?email=" . $qEmail . "&status=missing");
        exit();
    }

    try {
        $stmt = $pdo->prepare("SELECT id_usuario, correo, codigo_reset, expiracion_codigo 
                               FROM usuarios 
                               WHERE LOWER(correo) = LOWER(:correo) 
                               LIMIT 1");
        $stmt->execute(['correo' => $correo]);
        $usuarioData = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($usuarioData) {
            $codigoGuardado = trim((string)($usuarioData['codigo_reset'] ?? ''));
            $expiracion     = $usuarioData['expiracion_codigo'] ?? null;
            $vigente        = (!empty($expiracion) && strtotime($expiracion) >= time());

            if ($codigoGuardado !== '' && hash_equals($codigoGuardado, $codigo_ingresado) && $vigente) {
                $_SESSION['recuperar_usuario_id']     = $usuarioData['id_usuario'];
                $_SESSION['recuperar_usuario_correo'] = $usuarioData['correo'];
                $_SESSION['codigo_verificado_login']  = true;

                header("Location: cambiar_pass_login.php?email=" . urlencode($usuarioData['correo']));
                exit();
            }

            $estado = !$vigente ? 'expired' : 'invalid';
            header("Location: verificar_codigo_login.php?email=" . urlencode($usuarioData['correo']) . "&status=" . $estado);
            exit();
        } else {
            header("Location: verificar_codigo_login.php?email=" . urlencode($correo) . "&status=invalid");
            exit();
        }
    } catch (PDOException $e) {
        error_log("PDO error en verificar_codigo_login.php: " . $e->getMessage());
        header("Location: verificar_codigo_login.php?email=" . urlencode($correo) . "&status=db_error");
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
    <title>Verificar Código - HotelSys</title>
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

    <!-- Lado Derecho: Verificación de Código (40%) -->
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
                    <h2 class="text-2xl font-bold tracking-tight text-gray-900">Verificar Código</h2>
                    <p class="text-xs text-gray-500">Ingresa el código de 6 dígitos que enviamos a tu correo.</p>
                </div>
            </div>

            <div class="text-center text-xs font-semibold text-gray-700 select-none space-y-1">
                <div>Tiempo restante: <span id="contador" class="text-red-600 font-bold">03:00</span></div>
                <div id="avisoExpiradoNegro" class="hidden text-xs font-medium text-gray-900">Solicita un código nuevo</div>
                <div id="textoCodigoIncorrecto" class="hidden text-xs font-semibold text-red-600 transition-opacity duration-300">Código Incorrecto</div>
            </div>

            <?php if (!empty($feedback)): ?>
                <div id="alertaFeedback" class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-600 font-medium animate-alerta-suave transition-opacity duration-300">
                    <?php echo htmlspecialchars($feedback); ?>
                </div>
            <?php endif; ?>

            <form action="verificar_codigo_login.php" method="POST" class="space-y-4 text-sm">
                <div>
                    <label for="email" class="block font-semibold text-gray-700 mb-1 select-none">Correo electrónico</label>
                    <div class="relative flex items-center">
                        <span class="absolute left-3 text-gray-400 flex items-center pointer-events-none">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z" />
                                <path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z" />
                            </svg>
                        </span>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($correo_precargado); ?>" required readonly
                               class="w-full pl-9 pr-3 py-2.5 bg-gray-100 border border-gray-300 rounded-xl text-gray-700 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-gray-700 mb-2 select-none">Código de verificación</label>
                    <div id="otp-boxes" class="grid grid-cols-6 gap-1.5" role="group" aria-label="Código de verificación de 6 dígitos">
                        <input type="text" maxlength="1" pattern="[0-9]" inputmode="numeric" autocomplete="one-time-code" required autofocus
                               class="otp-digit w-full h-11 text-center text-base font-bold bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-[#014d4e] focus:bg-white transition-all">
                        <input type="text" maxlength="1" pattern="[0-9]" inputmode="numeric" required
                               class="otp-digit w-full h-11 text-center text-base font-bold bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-[#014d4e] focus:bg-white transition-all">
                        <input type="text" maxlength="1" pattern="[0-9]" inputmode="numeric" required
                               class="otp-digit w-full h-11 text-center text-base font-bold bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-[#014d4e] focus:bg-white transition-all">
                        <input type="text" maxlength="1" pattern="[0-9]" inputmode="numeric" required
                               class="otp-digit w-full h-11 text-center text-base font-bold bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-[#014d4e] focus:bg-white transition-all">
                        <input type="text" maxlength="1" pattern="[0-9]" inputmode="numeric" required
                               class="otp-digit w-full h-11 text-center text-base font-bold bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-[#014d4e] focus:bg-white transition-all">
                        <input type="text" maxlength="1" pattern="[0-9]" inputmode="numeric" required
                               class="otp-digit w-full h-11 text-center text-base font-bold bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-[#014d4e] focus:bg-white transition-all">
                    </div>
                    <input type="hidden" id="codigo" name="codigo" value="">
                </div>

                <button type="submit" id="btnVerificarCodigo"
                        class="w-full py-2.5 px-4 bg-[#014d4e] hover:bg-[#013b3c] disabled:opacity-50 disabled:cursor-not-allowed text-white font-semibold rounded-xl shadow-sm transition-colors cursor-pointer text-sm flex items-center justify-center gap-2">
                    <svg id="spinnerVerificarCodigo" class="hidden animate-spin h-4 w-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span id="textoBtnVerificar">Verificar código</span>
                </button>
            </form>

            <div class="text-center -mt-2.5 text-xs select-none space-x-3">
                <a href="recuperar.php?email=<?php echo urlencode($correo_precargado); ?>" class="text-gray-600 hover:text-[#014d4e] font-medium transition-colors">
                    Solicitar nuevo código
                </a>
                <span class="text-gray-300">|</span>
                <a href="index.php" class="text-gray-600 hover:text-[#014d4e] font-medium transition-colors">
                    Volver al login
                </a>
            </div>

        </div>
    </div>

    <script>
        (function () {
            const elementoContador = document.getElementById('contador');
            const emailInput = document.getElementById('email');
            const avisoNegro = document.getElementById('avisoExpiradoNegro');
            const otpInputs = Array.from(document.querySelectorAll('.otp-digit'));
            const btnVerificar = document.getElementById('btnVerificarCodigo');

            const correoClave = (emailInput && emailInput.value ? emailInput.value.trim().toLowerCase() : 'default');
            const expiracionId = <?php echo json_encode($expiracion_actual); ?> || 'sin_expiracion';
            const storageKey = 'hotelsys_timer_login_' + correoClave + '_' + expiracionId;

            Object.keys(sessionStorage).forEach((k) => {
                if (k.startsWith('hotelsys_timer_login_' + correoClave + '_') && k !== storageKey) {
                    sessionStorage.removeItem(k);
                }
            });

            let tiempoRestante = 180;
            const guardado = sessionStorage.getItem(storageKey);
            if (guardado !== null && !isNaN(parseInt(guardado, 10))) {
                tiempoRestante = Math.max(0, parseInt(guardado, 10));
            }

            function renderTiempo(seg) {
                const minutos = Math.floor(seg / 60);
                const segundos = seg % 60;
                const mm = minutos < 10 ? '0' + minutos : String(minutos);
                const ss = segundos < 10 ? '0' + segundos : String(segundos);
                if (elementoContador) {
                    elementoContador.textContent = seg > 0 ? `${mm}:${ss}` : "00:00 (Expirado)";
                }
            }

            function bloquearCamposPorExpiracion() {
                otpInputs.forEach(input => {
                    input.disabled = true;
                    input.classList.add('opacity-50', 'cursor-not-allowed', 'bg-gray-100');
                });
                if (btnVerificar) {
                    btnVerificar.disabled = true;
                }
                if (avisoNegro) {
                    avisoNegro.classList.remove('hidden');
                }
            }

            renderTiempo(tiempoRestante);
            sessionStorage.setItem(storageKey, String(tiempoRestante));

            if (tiempoRestante <= 0) {
                bloquearCamposPorExpiracion();
                return;
            }

            const cuentaRegresiva = setInterval(() => {
                tiempoRestante--;
                if (tiempoRestante < 0) tiempoRestante = 0;

                sessionStorage.setItem(storageKey, String(tiempoRestante));
                renderTiempo(tiempoRestante);

                if (tiempoRestante <= 0) {
                    clearInterval(cuentaRegresiva);
                    bloquearCamposPorExpiracion();
                }
            }, 1000);
        })();
    </script>

    <script>
        (function () {
            const inputs = Array.from(document.querySelectorAll('.otp-digit'));
            const hiddenInput = document.getElementById('codigo');
            const form = document.querySelector('form[action="verificar_codigo_login.php"]');

            if (!inputs.length || !hiddenInput) return;

            function syncCodigo() {
                hiddenInput.value = inputs.map(i => i.value).join('');
            }

            inputs.forEach((input, idx) => {
                input.addEventListener('input', function (e) {
                    const clean = this.value.replace(/[^0-9]/g, '');
                    this.value = clean.slice(0, 1);
                    syncCodigo();

                    if (this.value !== '' && idx < inputs.length - 1) {
                        inputs[idx + 1].focus();
                    }
                });

                input.addEventListener('keydown', function (e) {
                    if (e.key === 'Backspace' && this.value === '' && idx > 0) {
                        inputs[idx - 1].focus();
                        inputs[idx - 1].value = '';
                        syncCodigo();
                    } else if (e.key === 'ArrowLeft' && idx > 0) {
                        inputs[idx - 1].focus();
                    } else if (e.key === 'ArrowRight' && idx < inputs.length - 1) {
                        inputs[idx + 1].focus();
                    }
                });

                input.addEventListener('paste', function (e) {
                    e.preventDefault();
                    const clipboard = (e.clipboardData || window.clipboardData).getData('text') || '';
                    const digits = clipboard.replace(/[^0-9]/g, '').slice(0, inputs.length).split('');
                    if (!digits.length) return;

                    inputs.forEach((box, i) => {
                        box.value = digits[i] || '';
                    });
                    syncCodigo();

                    const nextIndex = Math.min(digits.length, inputs.length - 1);
                    inputs[nextIndex].focus();
                });
            });

            if (form) {
                form.addEventListener('submit', function (e) {
                    syncCodigo();
                    if (hiddenInput.value.length !== 6) {
                        e.preventDefault();
                        const firstEmpty = inputs.find(i => i.value === '') || inputs[0];
                        if (firstEmpty) firstEmpty.focus();
                    }
                });
            }
        })();
    </script>

    <script>
        (function () {
            const alerta = document.getElementById('alertaFeedback');
            if (!alerta || alerta.classList.contains('hidden')) return;

            setTimeout(() => {
                alerta.style.opacity = '0';
                setTimeout(() => {
                    alerta.classList.add('hidden');
                    alerta.textContent = '';
                    alerta.style.opacity = '';
                }, 300);
            }, 2000);
        })();
    </script>

    <script>
        (function () {
            const esIncorrecto = <?php echo json_encode($codigo_incorrecto); ?>;
            const form = document.querySelector('form[action="verificar_codigo_login.php"]');
            const btn = document.getElementById('btnVerificarCodigo');
            const spinner = document.getElementById('spinnerVerificarCodigo');
            const btnTexto = document.getElementById('textoBtnVerificar');
            const textoIncorrecto = document.getElementById('textoCodigoIncorrecto');
            const hiddenInput = document.getElementById('codigo');
            const otpInputs = Array.from(document.querySelectorAll('.otp-digit'));

            if (!btn || !btnTexto) return;

            function mostrarVerificando() {
                if (spinner) spinner.classList.remove('hidden');
                btnTexto.textContent = 'Verificando...';
                btn.disabled = true;
            }

            const debeLimpiarUrl = <?php echo json_encode($limpiar_status_url); ?>;
            if (debeLimpiarUrl && window.history && window.history.replaceState) {
                try {
                    const urlObj = new URL(window.location.href);
                    urlObj.searchParams.delete('status');
                    window.history.replaceState({}, document.title, urlObj.toString());
                } catch (err) {}
            }

            if (esIncorrecto && textoIncorrecto && !btn.disabled) {
                if (spinner) spinner.classList.add('hidden');
                btnTexto.textContent = 'Verificar código';

                textoIncorrecto.textContent = 'Código Incorrecto';
                textoIncorrecto.style.opacity = '1';
                textoIncorrecto.classList.remove('hidden');

                setTimeout(() => {
                    textoIncorrecto.style.opacity = '0';
                    setTimeout(() => {
                        textoIncorrecto.classList.add('hidden');
                        textoIncorrecto.style.opacity = '';
                    }, 300);
                }, 2000);
            }

            if (form) {
                form.addEventListener('submit', function (e) {
                    const codigoActual = hiddenInput
                        ? hiddenInput.value
                        : otpInputs.map(i => i.value).join('');

                    if (codigoActual.length !== 6) {
                        e.preventDefault();
                        const firstEmpty = otpInputs.find(i => i.value === '') || otpInputs[0];
                        if (firstEmpty) firstEmpty.focus();
                        return;
                    }

                    mostrarVerificando();
                });
            }
        })();
    </script>

</body>
</html>