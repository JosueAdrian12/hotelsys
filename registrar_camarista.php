<?php
session_start();

require_once 'config/conexion.php';

$es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre_completo = trim($_POST['nombre_completo'] ?? '');
    $telefono        = trim($_POST['telefono'] ?? '');
    $correo          = trim($_POST['correo'] ?? '');
    $usuario         = trim($_POST['usuario'] ?? '');
    $password        = $_POST['password'] ?? '';
    $estatus         = 'no_disponible'; // Asignado automáticamente

    if ($nombre_completo === '' || $usuario === '' || $password === '') {
        $error = "Por favor, completa los campos obligatorios.";
    } else {
        try {
            $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM camaristas WHERE usuario = :usuario");
            $stmt_check->execute(['usuario' => $usuario]);
            if ($stmt_check->fetchColumn() > 0) {
                throw new Exception("El nombre de usuario ya está registrado.");
            }

            $ruta_foto_db = null;

            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $fileTmpPath   = $_FILES['foto']['tmp_name'];
                $fileName      = $_FILES['foto']['name'];
                $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

                $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
                if (in_array($fileExtension, $allowedExtensions)) {
                    $uploadFileDir = 'img_camaristas/';
                    if (!is_dir($uploadFileDir)) {
                        mkdir($uploadFileDir, 0755, true);
                    }

                    $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
                    $dest_path = $uploadFileDir . $newFileName;

                    if (move_uploaded_file($fileTmpPath, $dest_path)) {
                        $ruta_foto_db = $dest_path;
                    } else {
                        throw new Exception("Error al mover la imagen cargada.");
                    }
                } else {
                    throw new Exception("Formato de imagen no permitido.");
                }
            }

            $stmt_insert = $pdo->prepare("INSERT INTO camaristas (nombre_completo, telefono, correo, usuario, contrasena, estatus, foto) VALUES (:nombre_completo, :telefono, :correo, :usuario, :contrasena, :estatus, :foto)");
            $stmt_insert->execute([
                'nombre_completo' => $nombre_completo,
                'telefono'        => $telefono,
                'correo'          => $correo,
                'usuario'         => $usuario,
                'contrasena'      => $password,
                'estatus'         => $estatus,
                'foto'            => $ruta_foto_db
            ]);

            $mensaje = "Camarista registrado exitosamente.";
            $nombre_completo = $telefono = $correo = $usuario = '';

        } catch (Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    }

    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => empty($error) && !empty($mensaje),
            'message' => !empty($error) ? $error : $mensaje
        ]);
        exit;
    }
}
?>
