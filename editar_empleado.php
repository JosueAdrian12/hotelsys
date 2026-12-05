<?php
require_once 'config/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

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

if (!isset($_SESSION['id_usuario'])) {
    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Sesión no iniciada.']);
        exit;
    }
    header("Location: index.php");
    exit;
}

$mensaje = "";
$error_ajax = "";
$id_usuario = $_GET['id'] ?? $_POST['id_usuario'] ?? null;

if (!$id_usuario) {
    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'ID de empleado no especificado.']);
        exit;
    }
    header("Location: empleados.php");
    exit;
}

// Consultar datos actuales del empleado
try {
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id_usuario = :id");
    $stmt->execute(['id' => $id_usuario]);
    $empleado = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$empleado) {
        if ($es_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Empleado no encontrado.']);
            exit;
        }
        header("Location: empleados.php");
        exit;
    }
} catch (PDOException $e) {
    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Error al consultar el empleado: ' . $e->getMessage()]);
        exit;
    }
    die("Error al consultar el empleado: " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario'] ?? '');
    $contrasena = $_POST['contrasena'] ?? '';
    $nombre_completo = trim($_POST['nombre_completo'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $rol = trim($_POST['rol'] ?? '');

    if (!empty($usuario) && !empty($nombre_completo) && !empty($rol)) {
        $errorPass = ($contrasena !== '') ? validarContrasenaSegura($contrasena) : null;

        if ($errorPass !== null) {
            $mensaje = $errorPass;
            $error_ajax = $errorPass;
        } else {
            try {
                $ruta_foto = $empleado['foto']; // Mantener la foto anterior por defecto

                // Si subió una nueva foto, procesarla y borrar la anterior
                if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                    $carpeta_destino = 'img_empleados/';
                    if (!file_exists($carpeta_destino)) {
                        mkdir($carpeta_destino, 0777, true);
                    }

                    $extension = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                    $extensiones_permitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                    if (in_array($extension, $extensiones_permitidas)) {
                        // Borrar foto anterior si existía físicamente
                        if (!empty($empleado['foto']) && file_exists($empleado['foto'])) {
                            unlink($empleado['foto']);
                        }

                        $nombre_foto = uniqid('emp_') . '.' . $extension;
                        $ruta_foto = $carpeta_destino . $nombre_foto;
                        move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_foto);
                    }
                }

                if (!empty($contrasena)) {
                    $contrasena_encriptada = hash('sha256', $contrasena);
                    $sql = "UPDATE usuarios 
                            SET usuario = :usuario, contraseña = :contrasena, nombre_completo = :nombre_completo, 
                                telefono = :telefono, correo = :correo, rol = :rol, foto = :foto 
                            WHERE id_usuario = :id_usuario";
                    $params = [
                        'usuario' => $usuario,
                        'contrasena' => $contrasena_encriptada,
                        'nombre_completo' => $nombre_completo,
                        'telefono' => $telefono,
                        'correo' => $correo,
                        'rol' => $rol,
                        'foto' => $ruta_foto,
                        'id_usuario' => $id_usuario
                    ];
                } else {
                    $sql = "UPDATE usuarios 
                            SET usuario = :usuario, nombre_completo = :nombre_completo, 
                                telefono = :telefono, correo = :correo, rol = :rol, foto = :foto 
                            WHERE id_usuario = :id_usuario";
                    $params = [
                        'usuario' => $usuario,
                        'nombre_completo' => $nombre_completo,
                        'telefono' => $telefono,
                        'correo' => $correo,
                        'rol' => $rol,
                        'foto' => $ruta_foto,
                        'id_usuario' => $id_usuario
                    ];
                }

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);

                if ($es_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'message' => 'Empleado actualizado exitosamente.']);
                    exit;
                }

                header("Location: empleados.php");
                exit;

            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $mensaje = "Error: El nombre de usuario ya pertenece a otro registro.";
                } else {
                    $mensaje = "Error al actualizar: " . $e->getMessage();
                }
                $error_ajax = $mensaje;
            }
        }
    } else {
        $mensaje = "Por favor, llena todos los campos obligatorios.";
        $error_ajax = $mensaje;
    }

    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $error_ajax]);
        exit;
    }
}