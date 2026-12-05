<?php
// Permitir solicitudes desde cualquier origen (CORS) y responder en JSON
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

// Incluir PHPMailer
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Incluir tu conexión a la base de datos (subiendo un nivel desde api_hotelsys hacia config)
include_once '../config/conexion.php'; 

// Configuración del servidor SMTP de Gmail
$host = "smtp.gmail.com";
$port = 587;
$username = "oficial.hotelsys@gmail.com";  
$password = "voejhgxqqrgejrjk";  

$response = array();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Obtener datos (Soporta JSON o formulario POST directo)
    $input = json_decode(file_get_contents("php://input"), true);
    $correo_raw = isset($input["email"]) ? $input["email"] : (isset($_POST["email"]) ? $_POST["email"] : '');
    $correo = filter_var(trim($correo_raw), FILTER_VALIDATE_EMAIL);

    if (!$correo) {
        $response["status"] = "error";
        $response["message"] = "Ingresa un correo electrónico válido.";
        echo json_encode($response);
        exit();
    }

    try {
        // Verificar si el correo existe en la tabla de camaristas
        $stmt = $pdo->prepare("SELECT id_camarista, nombre_completo FROM camaristas WHERE correo = :correo LIMIT 1");
        $stmt->execute(['correo' => $correo]);
        $camarista = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($camarista) {
            // Generar un código aleatorio de 6 dígitos
            $codigo_recuperacion = rand(100000, 999999);

            // Guardar el código y la expiración a 3 minutos en la base de datos
            $update = $pdo->prepare("UPDATE camaristas SET codigo_reset = :codigo, expiracion_codigo = DATE_ADD(NOW(), INTERVAL 3 MINUTE) WHERE correo = :correo");
            $update->execute(['codigo' => $codigo_recuperacion, 'correo' => $correo]);

            // Enviar el correo usando PHPMailer
            $mail = new PHPMailer(true);
            
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
            $mail->SMTPSecure = "tls";
            $mail->Port = $port;
            
            $mail->CharSet = 'UTF-8';

            // Configuración para el correo
            $mail->setFrom($username, "Soporte HotelSys");
            $mail->addAddress($correo, $camarista['nombre_completo']);
            $mail->addReplyTo($username, "Equipo de Soporte HotelSys");
            $mail->Priority = 1;

            // Incrustar el logotipo local usando CID (Ajustado con '../' porque está en api_hotelsys)
            if (file_exists('../logotipo/original.jpg')) {
                $mail->addEmbeddedImage('../logotipo/original.jpg', 'logo_hotel');
            }

            $mail->Subject = "Código de recuperación de contraseña - HotelSys";

            // Plantilla HTML idéntica a la de tu sistema web
            $mail->isHTML(true);
            $mail->Body = '
            <div style="font-family: Arial, sans-serif; background-color: #f4f4f4; padding: 30px; margin: 0;">
              <div style="max-width: 500px; background-color: #ffffff; margin: 0 auto; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 10px rgba(0,0,0,0.1);">
                
                <!-- Encabezado con Fondo Blanco y Logotipo CID -->
                <div style="background-color: #ffffff; padding: 30px 20px 10px 20px; text-align: center;">
                  <img src="cid:logo_hotel" alt="HotelSys Logo" style="max-width: 170px; height: auto; display: block; margin-left: auto; margin-right: auto;">
                </div>

                <!-- Contenido principal y pie unificados en el mismo bloque -->
                <div style="padding: 20px 30px 30px 30px; color: #333333; text-align: left;">
                  <p style="font-size: 16px; margin-top: 0;">Hola, <strong>' . htmlspecialchars($camarista['nombre_completo']) . '</strong>:</p>
                  <p style="font-size: 15px; color: #555555; line-height: 1.5;">Has solicitado restablecer tu contraseña en el sistema. Utiliza el siguiente código de verificación:</p>
                  
                  <!-- Caja del código -->
                  <div style="text-align: center; margin: 25px 0;">
                    <span style="display: inline-block; background-color: #f8f9fa; color: #004D40; font-size: 32px; font-weight: bold; letter-spacing: 6px; padding: 12px 24px; border-radius: 6px; border: 1px solid #dcdcdc;">
                      ' . $codigo_recuperacion . '
                    </span>
                  </div>

                  <!-- Aviso de expiración -->
                  <p style="font-size: 14px; color: #d9534f; font-weight: bold; text-align: center; margin: 15px 0;">
                    Este código expira en 3 minutos.
                  </p>

                  <p style="font-size: 14px; color: #777777; line-height: 1.4; margin-bottom: 25px;">Si tú no solicitaste este cambio, puedes ignorar este mensaje de manera segura.</p>

                  <!-- Pie de página integrado directamente dentro del mismo contenedor blanco -->
                  <div style="text-align: center; font-size: 12px; color: #999999; border-top: 1px solid #eeeeee; padding-top: 20px; margin-top: 20px;">
                    &copy; 2026 HotelSys - Todos los derechos reservados.
                  </div>
                </div>

              </div>
            </div>';

            // Versión alternativa en texto plano
            $mail->AltBody = "Hola " . $camarista['nombre_completo'] . ".\nTu código de verificación es: " . $codigo_recuperacion . "\nEste código expira en 3 minutos.";

            if ($mail->send()) {
                $response["status"] = "success";
                $response["message"] = "Hemos enviado un código de verificación a tu correo.";
            } else {
                $response["status"] = "error";
                $response["message"] = "Error al enviar el correo electrónico.";
            }

        } else {
            $response["status"] = "error";
            $response["message"] = "El correo ingresado no se encuentra registrado en el sistema.";
        }

    } catch (PDOException $e) {
        $response["status"] = "error";
        $response["message"] = "Error de base de datos en el servidor.";
    } catch (Exception $e) {
        $response["status"] = "error";
        $response["message"] = "Error al enviar el correo electrónico.";
    }

    echo json_encode($response);
} else {
    $response["status"] = "error";
    $response["message"] = "Método no permitido.";
    echo json_encode($response);
}
?>