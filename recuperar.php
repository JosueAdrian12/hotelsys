<?php
session_start();
date_default_timezone_set('America/Mexico_City');

if (isset($_SESSION['id_usuario'])) {
    header("Location: home.php");
    exit;
}

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once 'config/conexion.php';

$host     = "smtp.gmail.com";
$username = "oficial.hotelsys@gmail.com";
$password = "voejhgxqqrgejrjk";

$feedback = "";
$correo_previo = isset($_GET['email']) ? trim($_GET['email']) : '';

if (isset($_GET['status'])) {
    if ($_GET['status'] === 'not_found') {
        $feedback = "El correo ingresado no se encuentra registrado en el sistema.";
    } elseif ($_GET['status'] === 'invalid') {
        $feedback = "Ingresa un correo electrónico válido.";
    } elseif ($_GET['status'] === 'db_error') {
        $feedback = "Error de base de datos en el servidor.";
    } elseif ($_GET['status'] === 'mail_error') {
        $detalle = isset($_GET['msg']) ? trim(urldecode($_GET['msg'])) : '';
        $feedback = "Error al enviar el correo electrónico." . ($detalle !== '' ? " (" . $detalle . ")" : "");
    }
}

function enviarCorreoGmail(string $host, string $username, string $password, string $destCorreo, string $destNombre, string $asunto, string $cuerpoHtml, string $cuerpoTexto, string $logoCidPath = ''): array
{
    $variantes = [
        ['port' => 587, 'secure' => PHPMailer::ENCRYPTION_STARTTLS],
        ['port' => 465, 'secure' => PHPMailer::ENCRYPTION_SMTPS],
    ];

    $ultimoError = "";

    foreach ($variantes as $cfg) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = $host;
            $mail->SMTPAuth   = true;
            $mail->Username   = $username;
            $mail->Password   = $password;
            $mail->SMTPSecure = $cfg['secure'];
            $mail->Port       = $cfg['port'];
            $mail->Timeout    = 15;
            $mail->CharSet    = 'UTF-8';

            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ],
            ];

            if ($logoCidPath !== '' && is_file($logoCidPath)) {
                $mail->addEmbeddedImage($logoCidPath, 'logo_hotelsys', 'logo.png');
            }

            $mail->setFrom($username, "HotelSys Soporte Oficial");
            $mail->addAddress($destCorreo, $destNombre);
            $mail->addReplyTo($username, "Soporte HotelSys");
            $mail->Priority = 1;

            $mail->Subject = $asunto;
            $mail->isHTML(true);
            $mail->Body    = $cuerpoHtml;
            $mail->AltBody = $cuerpoTexto;

            if ($mail->send()) {
                return ['ok' => true, 'error' => ''];
            }
            $ultimoError = $mail->ErrorInfo;
        } catch (Exception $e) {
            $ultimoError = !empty($mail->ErrorInfo) ? $mail->ErrorInfo : $e->getMessage();
        }
    }

    return ['ok' => false, 'error' => $ultimoError];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $correoRaw = trim($_POST["email"] ?? '');
    $correo    = filter_var($correoRaw, FILTER_VALIDATE_EMAIL);

    if (!$correo) {
        header("Location: recuperar.php?status=invalid&email=" . urlencode($correoRaw));
        exit();
    }

    try {
        $stmt = $pdo->prepare("SELECT id_usuario, nombre_completo, correo FROM usuarios WHERE LOWER(correo) = LOWER(:correo) LIMIT 1");
        $stmt->execute(['correo' => $correo]);
        $usuarioData = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuarioData) {
            header("Location: recuperar.php?status=not_found&email=" . urlencode($correo));
            exit();
        }

        $codigo_recuperacion = (string)random_int(100000, 999999);
        $expiracion_codigo   = date('Y-m-d H:i:s', strtotime('+15 minutes'));

        $update = $pdo->prepare("UPDATE usuarios SET codigo_reset = :codigo, expiracion_codigo = :expiracion WHERE id_usuario = :id");
        $update->execute([
            'codigo'     => $codigo_recuperacion,
            'expiracion' => $expiracion_codigo,
            'id'         => $usuarioData['id_usuario']
        ]);

        $_SESSION['recuperar_usuario_id']     = $usuarioData['id_usuario'];
        $_SESSION['recuperar_usuario_correo'] = $usuarioData['correo'];
        unset($_SESSION['codigo_verificado_login']);

        $nombreDestinatario = !empty($usuarioData['nombre_completo']) ? $usuarioData['nombre_completo'] : 'Usuario';
        $asunto = "Código de recuperación de contraseña - HotelSys";

        $cuerpoHtml = '
        <div style="font-family: Arial, sans-serif; background-color: #f4f4f4; padding: 30px; margin: 0;">
          <div style="max-width: 500px; background-color: #ffffff; margin: 0 auto; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 10px rgba(0,0,0,0.1);">
            <div style="background-color: #ffffff; padding: 30px 20px 10px 20px; text-align: center;">
              <img src="cid:logo_hotelsys" alt="HotelSys Logo" style="max-width: 130px; height: auto; display: block; margin-left: auto; margin-right: auto;">
            </div>
            <div style="padding: 20px 30px 30px 30px; color: #333333; text-align: left;">
              <p style="font-size: 16px; margin-top: 0;">Hola, <strong>' . htmlspecialchars($nombreDestinatario, ENT_QUOTES, 'UTF-8') . '</strong>:</p>
              <p style="font-size: 15px; color: #555555; line-height: 1.5;">Has solicitado restablecer tu contraseña en el sistema. Utiliza el siguiente código de verificación:</p>
              <div style="text-align: center; margin: 25px 0;">
                <span style="display: inline-block; background-color: #f8f9fa; color: #014d4e; font-size: 32px; font-weight: bold; letter-spacing: 6px; padding: 12px 24px; border-radius: 6px; border: 1px solid #dcdcdc;">
                  ' . $codigo_recuperacion . '
                </span>
              </div>
              <p style="font-size: 14px; color: #777777; line-height: 1.4;">Este código vence en 15 minutos. Si tú no solicitaste este cambio, puedes ignorar este mensaje de manera segura.</p>
            </div>
            <div style="background-color: #f9f9f9; padding: 15px; text-align: center; font-size: 12px; color: #999999; border-top: 1px solid #eeeeee;">
              &copy; 2026 HotelSys - Todos los derechos reservados.
            </div>
          </div>
        </div>';

        $cuerpoTexto = "Hola " . $nombreDestinatario . ".\nTu código de verificación es: " . $codigo_recuperacion;

        $rutaLogoLocal = __DIR__ . '/logotipo/logo.png';
        $resultadoEnvio = enviarCorreoGmail(
            $host,
            $username,
            $password,
            $usuarioData['correo'],
            $nombreDestinatario,
            $asunto,
            $cuerpoHtml,
            $cuerpoTexto,
            $rutaLogoLocal
        );

        if ($resultadoEnvio['ok']) {
            header("Location: verificar_codigo_login.php?email=" . urlencode($usuarioData['correo']));
            exit();
        }

        error_log("PHPMailer error en recuperar.php: " . $resultadoEnvio['error']);
        $msgParam = urlencode(substr($resultadoEnvio['error'], 0, 140));
        header("Location: recuperar.php?status=mail_error&email=" . urlencode($usuarioData['correo']) . "&msg=" . $msgParam);
        exit();

    } catch (PDOException $e) {
        error_log("PDO error en recuperar.php: " . $e->getMessage());
        header("Location: recuperar.php?status=db_error&email=" . urlencode($correo));
        exit();
    } catch (Throwable $e) {
        error_log("Error general en recuperar.php: " . $e->getMessage());
        header("Location: recuperar.php?status=mail_error&email=" . urlencode($correo));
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
    <title>Recuperar Contraseña - HotelSys</title>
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

    <!-- Lado Derecho: Formulario de Recuperación (40%) -->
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
                    <h2 class="text-2xl font-bold tracking-tight text-gray-900">Recuperar Contraseña</h2>
                    <p class="text-xs text-gray-500">Ingresa tu correo registrado para enviarte un código.</p>
                </div>
            </div>

            <?php if (!empty($feedback)): ?>
                <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-600 font-medium animate-alerta-suave">
                    <?php echo htmlspecialchars($feedback); ?>
                </div>
            <?php endif; ?>

            <form action="recuperar.php" method="POST" class="space-y-4 text-sm">
                <div>
                    <label for="email" class="block font-semibold text-gray-700 mb-1 select-none">Correo electrónico</label>
                    <div class="relative flex items-center">
                        <span class="absolute left-3 text-gray-400 flex items-center pointer-events-none">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z" />
                                <path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z" />
                            </svg>
                        </span>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($correo_previo); ?>" required autocomplete="email" placeholder="correo@ejemplo.com"
                               class="w-full pl-9 pr-3 py-2.5 bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-transparent transition-all">
                    </div>
                </div>

                <button type="submit" id="btnEnviarCodigo"
                        class="w-full py-2.5 px-4 bg-[#014d4e] hover:bg-[#013b3c] disabled:opacity-80 disabled:cursor-not-allowed text-white font-semibold rounded-xl shadow-sm transition-colors cursor-pointer text-sm flex items-center justify-center gap-2">
                    <svg id="spinnerEnviarCodigo" class="hidden animate-spin h-4 w-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span id="textoEnviarCodigo">Enviar código</span>
                </button>
            </form>

            <div class="text-center -mt-2.5 text-xs select-none">
                <a href="index.php" class="text-gray-600 hover:text-[#014d4e] font-medium transition-colors">
                    Volver a inicio de sesión
                </a>
            </div>

        </div>
    </div>

    <script>
        (function () {
            const form = document.querySelector('form[action="recuperar.php"]');
            const btn = document.getElementById('btnEnviarCodigo');
            const spinner = document.getElementById('spinnerEnviarCodigo');
            const texto = document.getElementById('textoEnviarCodigo');

            if (!form || !btn || !spinner || !texto) return;

            form.addEventListener('submit', function () {
                if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                    return;
                }
                spinner.classList.remove('hidden');
                texto.textContent = 'Enviando...';
                btn.disabled = true;
            });
        })();
    </script>

</body>
</html>