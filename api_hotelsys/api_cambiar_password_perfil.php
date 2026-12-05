<?php
// HotelSys - cambio de contraseña desde Configuración y Perfil.
// Requiere contraseña actual; no acepta cambios con solo id_camarista.
// En producción: HTTPS, autenticación de sesión/token y límite de intentos.
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *'); // Restringir al dominio autorizado en producción.
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status'=>'error', 'message'=>'Método no permitido.']);
    exit;
}

include_once '../config/conexion.php'; // Debe declarar $pdo.

function responder($codigo, $estado, $mensaje) {
    http_response_code($codigo);
    echo json_encode(['status'=>$estado, 'message'=>$mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $datos = json_decode(file_get_contents('php://input'), true);
    if (!is_array($datos)) responder(400, 'error', 'Datos JSON incorrectos.');

    $id = filter_var($datos['id_camarista'] ?? null, FILTER_VALIDATE_INT);
    $actual = (string)($datos['password_actual'] ?? '');
    $nueva = (string)($datos['password_nueva'] ?? '');
    $confirmar = (string)($datos['password_confirmar'] ?? '');

    if (!$id || $id < 1 || $actual === '') {
        responder(422, 'error', 'Indica tu contraseña actual.');
    }
    if (!preg_match('/^[0-9]{8}$/D', $nueva)) {
        responder(422, 'error', 'La nueva contraseña debe tener exactamente 8 dígitos numéricos.');
    }
    if ($nueva !== $confirmar) {
        responder(422, 'error', 'Las nuevas contraseñas no coinciden.');
    }
    if ($actual === $nueva) {
        responder(422, 'error', 'La nueva contraseña debe ser diferente a la actual.');
    }

    // IMPORTANTE: no basta el ID proporcionado por Flutter. La contraseña
    // actual debe verificarse en el servidor. Añade un token/sesión validado
    // para vincular la petición a la camarista autenticada.
    $stmt = $pdo->prepare('SELECT contrasena FROM camaristas WHERE id_camarista = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) responder(401, 'error', 'Contraseña actual incorrecta.');

    $guardada = (string)$fila['contrasena'];
    $esHash = password_get_info($guardada)['algo'] !== null;
    // Compatibilidad para registros antiguos con contraseña en texto plano.
    // Migrar dichas contraseñas al guardar un hash nuevo.
    $valida = $esHash
        ? password_verify($actual, $guardada)
        : hash_equals($guardada, $actual);

    if (!$valida) responder(401, 'error', 'Contraseña actual incorrecta.');
    if ($esHash && password_verify($nueva, $guardada)) {
        responder(422, 'error', 'La nueva contraseña debe ser diferente a la actual.');
    }

    $hashNuevo = password_hash($nueva, PASSWORD_DEFAULT);
    // Actualización condicionada al valor anterior, evita sobreescribir
    // una modificación concurrente.
    $upd = $pdo->prepare('UPDATE camaristas SET contrasena = :nueva WHERE id_camarista = :id AND contrasena = :anterior');
    $upd->execute(['nueva' => $hashNuevo, 'id' => $id, 'anterior' => $guardada]);
    if ($upd->rowCount() !== 1) responder(409, 'error', 'La contraseña cambió. Vuelve a intentarlo.');

    responder(200, 'success', 'Contraseña actualizada correctamente.');
} catch (Throwable $e) {
    error_log('HotelSys cambio de contraseña: ' . $e->getMessage());
    responder(500, 'error', 'Error interno al cambiar la contraseña.');
}
