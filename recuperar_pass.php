
<?php
session_start();

// Incluir PHPMailer sin Composer
require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Incluir tu conexión a la base de datos
include_once 'config/conexion.php';

// Configuración del servidor SMTP de Gmail
$host     = "smtp.gmail.com";
$username = "oficial.hotelsys@gmail.com";
$password = "voejhgxqqrgejrjk";

$feedback = "";

// Capturar mensajes enviados mediante redirección (Evita reenvío por F5)
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'success') {
        $feedback = "✅ Hemos enviado un código de verificación a tu correo.";
    } elseif ($_GET['status'] == 'not_found') {
        $feedback = "❌ El correo ingresado no se encuentra registrado en el sistema.";
    } elseif ($_GET['status'] == 'invalid') {
        $feedback = "⚠️ Ingresa un correo electrónico válido.";
    } elseif ($_GET['status'] == 'db_error') {
        $feedback = "❌ Error de base de datos en el servidor.";
    } elseif ($_GET['status'] == 'mail_error') {
        $detalle = isset($_GET['msg']) ? htmlspecialchars(urldecode($_GET['msg']), ENT_QUOTES, 'UTF-8') : '';
        $feedback = "❌ Error al enviar el correo electrónico." . ($detalle ? " ($detalle)" : "");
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
        header("Location: recuperar_pass.php?status=invalid");
        exit();
    }

    try {
        // Buscar camarista por correo (normalizado en minúsculas)
        $stmt = $pdo->prepare("SELECT id_camarista, nombre_completo, correo FROM camaristas WHERE LOWER(correo) = LOWER(:correo) LIMIT 1");
        $stmt->execute(['correo' => $correo]);
        $camarista = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$camarista) {
            header("Location: recuperar_pass.php?status=not_found");
            exit();
        }

        // Generar código de 6 dígitos y guardarlo por id_camarista para evitar problemas de mayúsculas/espacios
        $codigo_recuperacion = random_int(100000, 999999);
        $update = $pdo->prepare("UPDATE camaristas SET codigo_reset = :codigo WHERE id_camarista = :id");
        $update->execute([
            'codigo' => (string)$codigo_recuperacion,
            'id'     => $camarista['id_camarista']
        ]);

        $_SESSION['recuperar_camarista_id']     = $camarista['id_camarista'];
        $_SESSION['recuperar_camarista_correo'] = $camarista['correo'];

        $nombreDestinatario = !empty($camarista['nombre_completo']) ? $camarista['nombre_completo'] : 'Camarista';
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
                <span style="display: inline-block; background-color: #f8f9fa; color: #004D40; font-size: 32px; font-weight: bold; letter-spacing: 6px; padding: 12px 24px; border-radius: 6px; border: 1px solid #dcdcdc;">
                  ' . $codigo_recuperacion . '
                </span>
              </div>
              <p style="font-size: 14px; color: #777777; line-height: 1.4;">Si tú no solicitaste este cambio, puedes ignorar este mensaje de manera segura.</p>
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
            $camarista['correo'],
            $nombreDestinatario,
            $asunto,
            $cuerpoHtml,
            $cuerpoTexto,
            $rutaLogoLocal
        );

        if ($resultadoEnvio['ok']) {
            header("Location: recuperar_pass.php?status=success");
            exit();
        }

        error_log("PHPMailer error en recuperar_pass.php: " . $resultadoEnvio['error']);
        $msgParam = urlencode(substr($resultadoEnvio['error'], 0, 140));
        header("Location: recuperar_pass.php?status=mail_error&msg=" . $msgParam);
        exit();

    } catch (PDOException $e) {
        error_log("PDO error en recuperar_pass.php: " . $e->getMessage());
        header("Location: recuperar_pass.php?status=db_error");
        exit();
    } catch (Throwable $e) {
        error_log("Error general en recuperar_pass.php: " . $e->getMessage());
        header("Location: recuperar_pass.php?status=mail_error");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Recuperar Contraseña - HotelSys</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 0; padding: 0; background-color: #f4f4f4; text-align: center; }
    .barra-superior { background-color: #004D40; color: white; padding: 20px; font-size: 24px; }
    .form-container { width: 90%; max-width: 500px; margin: 40px auto; background-color: white; padding: 20px; box-shadow: 0 0 10px rgba(0,0,0,0.1); border-radius: 8px; text-align: left; }
    h2 { text-align: center; color: #333; }
    p.subtitle { text-align: center; color: #555; margin-bottom: 20px; }
    label { display: block; margin: 10px 0 5px; color: #333; }
    input[type="email"] { width: 100%; padding: 10px; margin: 10px 0; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; font-size: 16px; }
    .btn-container { display: flex; justify-content: space-between; margin-top: 10px; }
    button { flex: 1; padding: 12px; background-color: #004D40; color: white; border: none; border-radius: 5px; font-size: 18px; cursor: pointer; margin: 5px; }
    button:hover { background-color: #00332c; }
    .btn-volver { flex: 1; text-align: center; padding: 12px; background-color: #555; color: white; text-decoration: none; border-radius: 5px; font-size: 18px; margin: 5px; display: flex; align-items: center; justify-content: center; }
    .feedback { text-align: center; padding: 10px; margin-top: 10px; font-size: 15px; word-break: break-word; }
    .success { background-color: #e8f5e9; color: #2e7d32; border: 1px solid #a5d6a7; border-radius: 5px; }
    .error { background-color: #ffebee; color: #c62828; border: 1px solid #ef9a9a; border-radius: 5px; }
  </style>
</head>
<body>

  <div class="barra-superior">
    HotelSys - Recuperación de Acceso
  </div>

  <div class="form-container">
    <h2>¿Olvidaste tu contraseña?</h2>
    <p class="subtitle">Ingresa tu correo electrónico registrado para enviarte un código de verificación.</p>
    
    <form action="recuperar_pass.php" method="post">
      <label for="email">Correo electrónico:</label>
      <input type="email" name="email" id="email" placeholder="ejemplo@correo.com" required>

      <div class="btn-container">
        <button type="submit">Enviar código</button>
        <a href="login_camaristas.php" class="btn-volver">Regresar</a>
      </div>

      <?php if (!empty($feedback)) : ?>
        <div class="feedback <?= (strpos($feedback, '✅') !== false) ? 'success' : 'error'; ?>">
          <?= $feedback; ?>
        </div>
      <?php endif; ?>
    </form>
  </div>

</body>
</html>