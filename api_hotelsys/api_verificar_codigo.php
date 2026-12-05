<?php
// Permitir solicitudes CORS y responder en JSON
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

// Incluir conexión a la base de datos
include_once '../config/conexion.php'; 

$response = array();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $input = json_decode(file_get_contents("php://input"), true);
    
    $correo_raw = isset($input["email"]) ? $input["email"] : (isset($_POST["email"]) ? $_POST["email"] : '');
    $codigo_raw = isset($input["codigo"]) ? $input["codigo"] : (isset($_POST["codigo"]) ? $_POST["codigo"] : '');
    
    $correo = filter_var(trim($correo_raw), FILTER_VALIDATE_EMAIL);
    $codigo_ingresado = trim($codigo_raw);

    if (!$correo || empty($codigo_ingresado)) {
        $response["status"] = "error";
        $response["message"] = "Por favor, ingresa tu correo y el código de verificación.";
        echo json_encode($response);
        exit();
    }

    try {
        // Verificar si el código coincide y si aún está vigente
        $stmt = $pdo->prepare("SELECT id_camarista FROM camaristas WHERE correo = :correo AND codigo_reset = :codigo AND expiracion_codigo >= NOW() LIMIT 1");
        $stmt->execute(['correo' => $correo, 'codigo' => $codigo_ingresado]);
        $camarista = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($camarista) {
            $response["status"] = "success";
            $response["message"] = "Código verificado correctamente.";
        } else {
            // Validar si el correo existe para dar el mensaje exacto
            $stmt_check = $pdo->prepare("SELECT expiracion_codigo FROM camaristas WHERE correo = :correo LIMIT 1");
            $stmt_check->execute(['correo' => $correo]);
            $row = $stmt_check->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                // Comprobar si expiró
                $stmt_exp = $pdo->prepare("SELECT id_camarista FROM camaristas WHERE correo = :correo AND expiracion_codigo >= NOW() LIMIT 1");
                $stmt_exp->execute(['correo' => $correo]);
                
                if (!$stmt_exp->fetch(PDO::FETCH_ASSOC)) {
                    $response["status"] = "expired";
                    $response["message"] = "El código ha expirado. Solicita uno nuevo.";
                } else {
                    $response["status"] = "invalid";
                    $response["message"] = "El código ingresado es incorrecto.";
                }
            } else {
                $response["status"] = "not_found";
                $response["message"] = "El correo no se encuentra registrado.";
            }
        }

    } catch (PDOException $e) {
        $response["status"] = "error";
        $response["message"] = "Error de base de datos en el servidor.";
    }

    echo json_encode($response);
} else {
    $response["status"] = "error";
    $response["message"] = "Método no permitido.";
    echo json_encode($response);
}
?>