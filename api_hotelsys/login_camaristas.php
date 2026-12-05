<?php
// HotelSys: login devuelve la RUTA de la foto, sin mostrarla en la pantalla de login.
header('Access-Control-Allow-Origin: *'); // Solo en desarrollo local.
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.']);
    exit;
}
require_once '../config/conexion.php';
$data = json_decode(file_get_contents('php://input'));
$usuario = trim((string)($data->usuario ?? ''));
$password = (string)($data->password ?? '');
if ($usuario === '' || $password === '') {
    echo json_encode(['status' => 'error', 'message' => 'Por favor ingresa usuario y contraseña']);
    exit;
}
try {
    $query = $pdo->prepare(
        'SELECT id_camarista, nombre_completo, telefono, correo, foto, estatus, usuario, contrasena
         FROM camaristas WHERE usuario = :usuario LIMIT 1'
    );
    $query->execute(['usuario' => $usuario]);
    $camarista = $query->fetch(PDO::FETCH_ASSOC);
    $valida = $camarista && (
        password_verify($password, (string)$camarista['contrasena']) ||
        hash_equals((string)$camarista['contrasena'], $password) // Compatibilidad temporal con contraseñas antiguas.
    );
    if (!$valida) {
        echo json_encode(['status' => 'error', 'message' => 'Usuario o contraseña incorrectos']);
        exit;
    }
    unset($camarista['contrasena']);
    echo json_encode([
        'status' => 'success',
        'message' => 'Inicio de sesión exitoso',
        'data' => $camarista
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('HotelSys login: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Ocurrió un error en el servidor.']);
}
