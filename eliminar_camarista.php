<?php
session_start();
require_once 'config/conexion.php';

$es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if (!isset($_SESSION['id_usuario'])) {
    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Sesión no iniciada.']);
        exit;
    }
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_camarista = $_POST['id_camarista'] ?? null;

    if ($id_camarista) {
        try {
            // Obtener la foto para eliminarla del servidor si existe
            $stmt_foto = $pdo->prepare("SELECT foto FROM camaristas WHERE id_camarista = :id");
            $stmt_foto->execute(['id' => $id_camarista]);
            $camarista = $stmt_foto->fetch(PDO::FETCH_ASSOC);

            if ($camarista && !empty($camarista['foto']) && file_exists($camarista['foto'])) {
                unlink($camarista['foto']);
            }

            // Eliminar registros dependientes en incidencias o poner NULL si aplica, o proceder a borrar
            // Si hay restricciones de FK, asegúrate de borrarlas o manejarlas. Aquí eliminamos el registro directamente:
            $stmt_del = $pdo->prepare("DELETE FROM camaristas WHERE id_camarista = :id");
            $stmt_del->execute(['id' => $id_camarista]);

            if ($es_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => 'Camarista eliminado exitosamente.']);
                exit;
            }

        } catch (Exception $e) {
            if ($es_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'No se pudo eliminar el camarista: ' . $e->getMessage()]);
                exit;
            }
        }
    } else if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'ID de camarista inválido.']);
        exit;
    }
}

header("Location: empleados.php");
exit;