<?php
// API de DEMOSTRACIÓN para HotelSys.
// IMPORTANTE: antes de producción exige autenticación real desde el servidor
// y verificación del correo nuevo. Un id_camarista enviado por el cliente NO autentica.
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *'); // Restringir al dominio real al desplegar.
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido']);
    exit;
}

include_once '../config/conexion.php'; // Debe definir $pdo (PDO).

try {
    $datos = json_decode(file_get_contents('php://input'), true);
    if (!is_array($datos)) {
        throw new InvalidArgumentException('Datos JSON inválidos.');
    }
    $id = filter_var($datos['id_camarista'] ?? null, FILTER_VALIDATE_INT);
    $correo = strtolower(trim((string)($datos['correo'] ?? '')));
    $telefono = trim((string)($datos['telefono'] ?? ''));

    if (!$id || $id < 1) {
        throw new InvalidArgumentException('Identificador de camarista inválido.');
    }
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Escribe un correo válido.');
    }
    if (!preg_match('/^[0-9]{10}$/', $telefono)) {
        throw new InvalidArgumentException('El teléfono debe contener 10 dígitos.');
    }

    // En producción: obtener el ID desde una sesión/token validado en el servidor,
    // NUNCA confiar en el ID enviado por Flutter.
    $consulta = $pdo->prepare('SELECT id_camarista FROM camaristas WHERE id_camarista = :id LIMIT 1');
    $consulta->execute(['id' => $id]);
    if (!$consulta->fetch(PDO::FETCH_ASSOC)) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Camarista no encontrada.']);
        exit;
    }

    $duplicado = $pdo->prepare('SELECT id_camarista FROM camaristas WHERE correo = :correo AND id_camarista <> :id LIMIT 1');
    $duplicado->execute(['correo' => $correo, 'id' => $id]);
    if ($duplicado->fetch(PDO::FETCH_ASSOC)) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => 'Ese correo ya está registrado.']);
        exit;
    }

    $actualizar = $pdo->prepare('UPDATE camaristas SET correo = :correo, telefono = :telefono WHERE id_camarista = :id');
    $actualizar->execute(['correo' => $correo, 'telefono' => $telefono, 'id' => $id]);

    echo json_encode([
        'status' => 'success',
        'message' => 'Información actualizada correctamente.',
        'data' => ['correo' => $correo, 'telefono' => $telefono]
    ]);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Error al actualizar perfil: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error interno al actualizar perfil.']);
}
