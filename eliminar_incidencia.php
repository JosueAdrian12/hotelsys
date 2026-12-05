<?php
session_start();

$es_ajax = (
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_POST['ajax']) && $_POST['ajax'] === '1') ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
);

if (!isset($_SESSION['id_usuario'])) {
    if ($es_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Sesión no válida.']);
        exit;
    }
    header("Location: index.php");
    exit;
}

require_once 'config/conexion.php';

$id_incidencia = $_POST['id_incidencia'] ?? ($_GET['id_incidencia'] ?? null);

if ($id_incidencia) {
    try {
        $stmt = $pdo->prepare("DELETE FROM incidencias WHERE id_incidencia = :id");
        $stmt->execute(['id' => $id_incidencia]);

        if ($es_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Incidencia eliminada correctamente.']);
            exit;
        }

        $_SESSION['mensaje'] = "Incidencia eliminada correctamente.";
        $_SESSION['tipo_mensaje'] = "exito";
    } catch (Exception $e) {
        $error_msg = "Error al eliminar la incidencia: " . $e->getMessage();
        if ($es_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $error_msg]);
            exit;
        }
        $_SESSION['mensaje'] = $error_msg;
        $_SESSION['tipo_mensaje'] = "error";
    }
} elseif ($es_ajax) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'ID de incidencia no válido.']);
    exit;
}

header("Location: incidencias.php");
exit;