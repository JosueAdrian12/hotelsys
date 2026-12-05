<?php
require_once 'config/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$es_ajax = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax']) && $_POST['ajax'] === '1');

if (!isset($_SESSION['id_usuario'])) {
    if ($es_ajax) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'message' => 'No tienes sesión activa.']);
        exit;
    }
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_huesped = $_POST['id_huesped'] ?? null;

    if ($id_huesped) {
        try {
            $sql = "DELETE FROM huesped WHERE id_huesped = :id_huesped";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['id_huesped' => $id_huesped]);

            if ($es_ajax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => true, 'message' => 'El huésped se eliminó correctamente']);
                exit;
            }
        } catch (PDOException $e) {
            if ($es_ajax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => false, 'message' => 'No se puede eliminar el huésped porque tiene estancias o registros relacionados.']);
                exit;
            }
        }
    } else if ($es_ajax) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'message' => 'ID de huésped no válido.']);
        exit;
    }
}

// Redirigir siempre de vuelta a la lista de huéspedes
header("Location: huespedes.php");
exit;