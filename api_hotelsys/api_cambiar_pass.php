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
    
    $correo_raw = isset($input["email"]) ? $input["email"] : '';
    $nueva_pass_raw = isset($input["nueva_password"]) ? $input["nueva_password"] : '';
    $confirmar_pass_raw = isset($input["confirmar_password"]) ? $input["confirmar_password"] : '';
    
    $correo = filter_var(trim($correo_raw), FILTER_VALIDATE_EMAIL);
    $nueva_password = trim($nueva_pass_raw);
    $confirmar_password = trim($confirmar_pass_raw);

    if (!$correo) {
        $response["status"] = "error";
        $response["message"] = "Correo electrónico inválido o no especificado.";
        echo json_encode($response);
        exit();
    }

    if (empty($nueva_password) || empty($confirmar_password)) {
        $response["status"] = "error";
        $response["message"] = "Por favor llena ambos campos.";
        echo json_encode($response);
        exit();
    }

    if ($nueva_password !== $confirmar_password) {
        $response["status"] = "error";
        $response["message"] = "Las contraseñas no coinciden.";
        echo json_encode($response);
        exit();
    }

    if (strlen($nueva_password) < 6) {
        $response["status"] = "error";
        $response["message"] = "La contraseña debe tener al menos 6 caracteres.";
        echo json_encode($response);
        exit();
    }

    try {
        // Actualización segura de la columna 'contrasena' en la tabla camaristas
        $stmt = $pdo->prepare("UPDATE camaristas SET contrasena = :contrasena WHERE correo = :correo");
        $stmt->execute([
            'contrasena' => $nueva_password, // Nota: Si usas password_hash en tu login, recuerda aplicarlo aquí también si es necesario
            'correo' => $correo
        ]);

        $response["status"] = "success";
        $response["message"] = "¡Contraseña actualizada con éxito! Ya puedes iniciar sesión.";

    } catch (PDOException $e) {
        $response["status"] = "error";
        $response["message"] = "Error de base de datos: " . $e->getMessage();
    }

    echo json_encode($response);
} else {
    $response["status"] = "error";
    $response["message"] = "Método no permitido.";
    echo json_encode($response);
}
?>