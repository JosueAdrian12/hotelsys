<?php
session_start();
require_once 'config/conexion.php';

$es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$mensaje = '';
$error = '';

function validarContrasenaSegura(string $password): ?string
{
    if (mb_strlen($password) < 8) {
        return "La contraseña debe tener al menos 8 caracteres.";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return "La contraseña debe incluir al menos una letra mayúscula.";
    }
    if (!preg_match('/[a-z]/', $password)) {
        return "La contraseña debe incluir al menos una letra minúscula.";
    }
    if (!preg_match('/[0-9]/', $password)) {
        return "La contraseña debe incluir al menos un número.";
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return "La contraseña debe incluir al menos un carácter especial.";
    }
    return null;
}

$id_camarista = $_GET['id'] ?? $_POST['id_camarista'] ?? null;

if (!$id_camarista) {
    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'ID de camarista no especificado.']);
        exit;
    }
    header("Location: empleados.php");
    exit;
}

// Obtener datos actuales del camarista
try {
    $stmt = $pdo->prepare("SELECT * FROM camaristas WHERE id_camarista = :id");
    $stmt->execute(['id' => $id_camarista]);
    $camarista = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$camarista) {
        if ($es_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Camarista no encontrado.']);
            exit;
        }
        header("Location: empleados.php");
        exit;
    }
} catch (Exception $e) {
    $error = "Error al obtener los datos: " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre_completo = trim($_POST['nombre_completo'] ?? '');
    $telefono        = trim($_POST['telefono'] ?? '');
    $correo          = trim($_POST['correo'] ?? '');
    $usuario         = trim($_POST['usuario'] ?? '');
    $password        = $_POST['password'] ?? '';

    if ($nombre_completo === '' || $usuario === '') {
        $error = "El nombre completo y el usuario son obligatorios.";
    } elseif ($password !== '') {
        $errorPass = validarContrasenaSegura($password);
        if ($errorPass !== null) {
            $error = $errorPass;
        }
    }

    if ($error === '') {
        try {
            // Verificar si el usuario ya existe en otro registro
            $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM camaristas WHERE usuario = :usuario AND id_camarista != :id");
            $stmt_check->execute(['usuario' => $usuario, 'id' => $id_camarista]);
            if ($stmt_check->fetchColumn() > 0) {
                throw new Exception("El nombre de usuario ya está en uso por otro camarista.");
            }

            $ruta_foto_db = $camarista['foto'];

            // Procesar nueva foto si se adjuntó una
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
                        // Eliminar foto anterior si existe
                        if (!empty($camarista['foto']) && file_exists($camarista['foto'])) {
                            unlink($camarista['foto']);
                        }
                        $ruta_foto_db = $dest_path;
                    } else {
                        throw new Exception("Error al mover la nueva imagen cargada.");
                    }
                } else {
                    throw new Exception("Formato de imagen no permitido.");
                }
            }

            // Actualizar con o sin contraseña nueva
            if (!empty($password)) {
                $stmt_update = $pdo->prepare("UPDATE camaristas SET nombre_completo = :nombre, telefono = :telefono, correo = :correo, usuario = :usuario, contrasena = :password, foto = :foto WHERE id_camarista = :id");
                $stmt_update->execute([
                    'nombre'   => $nombre_completo,
                    'telefono' => $telefono,
                    'correo'   => $correo,
                    'usuario'  => $usuario,
                    'password' => $password,
                    'foto'     => $ruta_foto_db,
                    'id'       => $id_camarista
                ]);
            } else {
                $stmt_update = $pdo->prepare("UPDATE camaristas SET nombre_completo = :nombre, telefono = :telefono, correo = :correo, usuario = :usuario, foto = :foto WHERE id_camarista = :id");
                $stmt_update->execute([
                    'nombre'   => $nombre_completo,
                    'telefono' => $telefono,
                    'correo'   => $correo,
                    'usuario'  => $usuario,
                    'foto'     => $ruta_foto_db,
                    'id'       => $id_camarista
                ]);
            }

            $mensaje = "Camarista actualizado exitosamente.";
            
            // Recargar datos actualizados
            $stmt = $pdo->prepare("SELECT * FROM camaristas WHERE id_camarista = :id");
            $stmt->execute(['id' => $id_camarista]);
            $camarista = $stmt->fetch(PDO::FETCH_ASSOC);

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