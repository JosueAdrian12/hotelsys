<?php
// HotelSys — subir foto de perfil (guardar archivo en disco y solo ruta en MySQL).
// Destino: hotelsys/api_hotelsys/api_subir_foto_perfil.php
// IMPORTANTE: usar HTTPS en producción y configurar CORS para el dominio real.
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *'); // Solo desarrollo local; restringir en producción.
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
function responder(int $codigo, string $estado, string $mensaje, array $extra = []): void {
    http_response_code($codigo);
    echo json_encode(array_merge(['status' => $estado, 'message' => $mensaje], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, 'error', 'Método no permitido.');
require_once '../config/conexion.php'; // Debe declarar $pdo como conexión PDO.

$id = filter_var($_POST['id_camarista'] ?? null, FILTER_VALIDATE_INT);
$clave = (string)($_POST['password_actual'] ?? '');
if (!$id || $id < 1 || $clave === '') {
    responder(401, 'error', 'Debes confirmar tu contraseña actual.');
}
if (!isset($_FILES['foto']) || !is_array($_FILES['foto'])) {
    responder(400, 'error', 'Selecciona una fotografía.');
}
$archivo = $_FILES['foto'];
if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    responder(400, 'error', 'No se recibió la fotografía correctamente.');
}
$limite = 4 * 1024 * 1024;
if (($archivo['size'] ?? 0) <= 0 || $archivo['size'] > $limite) {
    responder(413, 'error', 'La imagen debe pesar entre 1 byte y 4 MB.');
}
$tmp = $archivo['tmp_name'] ?? '';
if (!is_string($tmp) || !is_uploaded_file($tmp)) {
    responder(400, 'error', 'Archivo de carga inválido.');
}

// Comprobar contenido real, no la extensión del nombre recibido.
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tmp);
$permitidos = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];
if (!isset($permitidos[$mime]) || @getimagesize($tmp) === false) {
    responder(415, 'error', 'Solo se aceptan imágenes JPG, PNG o WebP válidas.');
}
try {
    $consulta = $pdo->prepare('SELECT contrasena, foto FROM camaristas WHERE id_camarista = :id LIMIT 1');
    $consulta->execute(['id' => $id]);
    $camarista = $consulta->fetch(PDO::FETCH_ASSOC);
    if (!$camarista) responder(401, 'error', 'Credenciales incorrectas.');

    $guardada = (string)$camarista['contrasena'];
    // Acepta de forma temporal las contraseñas antiguas sin hash; migrarlas en el futuro.
    $esHash = password_get_info($guardada)['algo'] !== null;
    $valida = $esHash ? password_verify($clave, $guardada) : hash_equals($guardada, $clave);
    if (!$valida) responder(401, 'error', 'Contraseña actual incorrecta.');

    $carpeta = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'perfiles';
    if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true) && !is_dir($carpeta)) {
        throw new RuntimeException('No fue posible crear la carpeta de imágenes.');
    }
    // El nombre único evita colisiones y reemplazos accidentales.
    $nombre = 'camarista_' . $id . '_' . bin2hex(random_bytes(12)) . '.' . $permitidos[$mime];
    $destino = $carpeta . DIRECTORY_SEPARATOR . $nombre;
    if (!move_uploaded_file($tmp, $destino)) {
        throw new RuntimeException('No fue posible guardar la fotografía.');
    }
    $rutaRelativa = 'uploads/perfiles/' . $nombre;
    try {
        $actualizar = $pdo->prepare('UPDATE camaristas SET foto = :foto WHERE id_camarista = :id');
        $actualizar->execute(['foto' => $rutaRelativa, 'id' => $id]);
    } catch (Throwable $e) {
        @unlink($destino);
        throw $e;
    }

    // Borra el archivo anterior solo si es una ruta local con formato esperado.
    $anterior = (string)($camarista['foto'] ?? '');
    if (preg_match('~^uploads/perfiles/[A-Za-z0-9_.-]+$~D', $anterior)) {
        $archivoAnterior = $carpeta . DIRECTORY_SEPARATOR . basename($anterior);
        if ($archivoAnterior !== $destino && is_file($archivoAnterior)) @unlink($archivoAnterior);
    }

    responder(200, 'success', 'Fotografía actualizada.', ['foto' => $rutaRelativa]);
} catch (Throwable $e) {
    error_log('HotelSys subir fotografía: ' . $e->getMessage());
    responder(500, 'error', 'No se pudo guardar la fotografía. Revisa el registro de PHP.');
}
