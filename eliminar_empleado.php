<?php
// Incluimos la conexión apuntando a la carpeta config
require_once 'config/conexion.php';

// Iniciar sesión si no se ha iniciado antes
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Filtro de seguridad: Si no ha iniciado sesión, redirigir al login
if (!isset($_SESSION['id_usuario'])) {
    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Sesión no iniciada.']);
        exit;
    }
    header("Location: index.php");
    exit;
}

// Verificar que la petición sea exclusivamente por POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_usuario'])) {
    $id_eliminar = (int)$_POST['id_usuario'];

    // VALIDACIÓN 1: Evitar que el usuario borre su propia cuenta en uso
    if ($id_eliminar === (int)$_SESSION['id_usuario']) {
        $msg = 'No puedes eliminar tu propio usuario mientras tienes la sesión activa.';
        if ($es_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $msg]);
            exit;
        }
        echo "<script>
                alert('" . addslashes($msg) . "');
                window.location.href = 'empleados.php';
              </script>";
        exit;
    }

    try {
        // Intentar la eliminación física del registro
        $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = :id");
        $stmt->execute(['id' => $id_eliminar]);

        if ($es_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Empleado eliminado exitosamente.']);
            exit;
        }

        // Redirigir si se eliminó con éxito
        header("Location: empleados.php");
        exit;

    } catch (PDOException $e) {
        // VALIDACIÓN 2: Capturar restricción de Llave Foránea (SQLSTATE 23000 / Error 1451)
        if ($e->getCode() == 23000 || $e->getCode() == 1451) {
            $mensaje_error = "No se puede eliminar este empleado porque tiene historial o registros asociados en otras tablas del sistema.";
        } else {
            $mensaje_error = "Error al intentar eliminar el empleado: " . $e->getMessage();
        }

        if ($es_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $mensaje_error]);
            exit;
        }

        echo "<script>
                alert('" . addslashes($mensaje_error) . "');
                window.location.href = 'empleados.php';
              </script>";
        exit;
    }
} else {
    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Petición inválida.']);
        exit;
    }
    // Si se intenta acceder directamente escribiendo la URL (GET), redirigir
    header("Location: empleados.php");
    exit;
}
?>