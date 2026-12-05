<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include_once '../config/conexion.php';

$inputJSON = file_get_contents("php://input");
$data = json_decode($inputJSON);

$accion = $data->accion ?? 'obtener_datos';
$id_camarista = $data->id_camarista ?? null;

if (!$id_camarista || !is_numeric($id_camarista)) {
    echo json_encode([
        "status" => "error",
        "message" => "Acceso no autorizado o ID inválido."
    ]);
    exit();
}

try {
    // 1. OBTENER DATOS Y TAREAS
    if ($accion === 'obtener_datos') {
        $stmt_cam = $pdo->prepare("SELECT id_camarista, nombre_completo, estatus, correo, telefono FROM camaristas WHERE id_camarista = :id");
        $stmt_cam->execute(['id' => $id_camarista]);
        $camarista = $stmt_cam->fetch(PDO::FETCH_ASSOC);

        if (!$camarista) {
            echo json_encode([
                "status" => "error",
                "message" => "Camarista no encontrado."
            ]);
            exit();
        }

        $estatus_actual = trim($camarista['estatus'] ?? 'no_disponible');
        if ($estatus_actual === '') { $estatus_actual = 'no_disponible'; }
        $camarista['estatus'] = $estatus_actual;

        $sql_tareas = "SELECT i.*, h.numero_habitacion, h.tipo_habitacion, h.estatus as habitacion_estatus, c.nombre_completo as camarista_nombre
                       FROM incidencias i
                       INNER JOIN habitaciones h ON i.id_habitacion = h.id_habitacion
                       INNER JOIN camaristas c ON i.id_camarista = c.id_camarista
                       WHERE i.id_camarista = :id_camarista AND i.estatus != 'Atendido'
                       ORDER BY i.fecha_reporte DESC";
        $stmt_t = $pdo->prepare($sql_tareas);
        $stmt_t->execute(['id_camarista' => $id_camarista]);
        $tareas_pendientes = $stmt_t->fetchAll(PDO::FETCH_ASSOC);

        $sql_terminadas = "SELECT i.*, h.numero_habitacion, h.tipo_habitacion, c.nombre_completo as camarista_nombre
                           FROM incidencias i
                           INNER JOIN habitaciones h ON i.id_habitacion = h.id_habitacion
                           INNER JOIN camaristas c ON i.id_camarista = c.id_camarista
                           WHERE i.id_camarista = :id_camarista AND i.estatus = 'Atendido'
                           ORDER BY i.fecha_reporte DESC LIMIT 30";
        $stmt_term = $pdo->prepare($sql_terminadas);
        $stmt_term->execute(['id_camarista' => $id_camarista]);
        $tareas_terminadas = $stmt_term->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            "status" => "success",
            "camarista" => $camarista,
            "tareas_pendientes" => $tareas_pendientes,
            "tareas_terminadas" => $tareas_terminadas
        ]);
        exit();
    }

    // 2. CAMBIAR TURNO
    if ($accion === 'cambiar_turno') {
        $stmt_cam = $pdo->prepare("SELECT estatus FROM camaristas WHERE id_camarista = :id");
        $stmt_cam->execute(['id' => $id_camarista]);
        $cam = $stmt_cam->fetch(PDO::FETCH_ASSOC);
        
        if (!$cam) {
            throw new Exception("Camarista no válido.");
        }

        $estatus_actual = trim($cam['estatus'] ?? 'no_disponible');
        $nuevo_estatus_turno = ($estatus_actual === 'no_disponible') ? 'descanso' : 'no_disponible';

        if ($nuevo_estatus_turno === 'no_disponible') {
            $stmt_check = $pdo->prepare("SELECT COUNT(*) as pendientes FROM incidencias WHERE id_camarista = :id_camarista AND estatus != 'Atendido'");
            $stmt_check->execute(['id_camarista' => $id_camarista]);
            $res_pendientes = $stmt_check->fetch(PDO::FETCH_ASSOC);
            $total_pendientes = $res_pendientes ? intval($res_pendientes['pendientes']) : 0;

            if ($total_pendientes > 0) {
                throw new Exception("No puedes finalizar tu turno mientras tengas tareas pendientes por atender.");
            }
        }

        $stmt_upd = $pdo->prepare("UPDATE camaristas SET estatus = :estatus WHERE id_camarista = :id");
        $stmt_upd->execute([
            'estatus' => $nuevo_estatus_turno,
            'id'      => $id_camarista
        ]);

        echo json_encode([
            "status" => "success",
            "message" => "Estatus de turno actualizado correctamente.",
            "nuevo_estatus" => $nuevo_estatus_turno
        ]);
        exit();
    }

    // 3. VACIAR HISTORIAL
    if ($accion === 'vaciar_historial') {
        $stmt_del = $pdo->prepare("DELETE FROM incidencias WHERE id_camarista = :id_camarista AND estatus = 'Atendido'");
        $stmt_del->execute(['id_camarista' => $id_camarista]);

        echo json_encode([
            "status" => "success",
            "message" => "Historial de tareas terminadas vaciado correctamente."
        ]);
        exit();
    }

    // 4. ACTUALIZAR TAREA (Guardando comentario_camarista)
    if ($accion === 'actualizar_tarea') {
        $id_incidencia   = $data->id_incidencia ?? null;
        $nuevo_estatus   = $data->nuevo_estatus ?? null;
        $nueva_desc      = trim($data->descripcion ?? '');
        $comentario_cam  = trim($data->comentario_camarista ?? '');
        $cambiar_a_mant  = $data->cambiar_mantenimiento ?? false;

        if (!$id_incidencia || !$nuevo_estatus) {
            throw new Exception("Faltan datos obligatorios.");
        }

        $pdo->beginTransaction();

        $stmt_get = $pdo->prepare("SELECT i.id_camarista, i.id_habitacion, h.estatus as hab_estatus 
                                   FROM incidencias i 
                                   INNER JOIN habitaciones h ON i.id_habitacion = h.id_habitacion 
                                   WHERE i.id_incidencia = :id_incidencia AND i.id_camarista = :id_camarista");
        $stmt_get->execute([
            'id_incidencia' => $id_incidencia,
            'id_camarista'  => $id_camarista
        ]);
        $incidencia_data = $stmt_get->fetch(PDO::FETCH_ASSOC);

        if (!$incidencia_data) {
            throw new Exception("No tienes permisos para modificar esta tarea.");
        }
        
        $id_hab      = $incidencia_data['id_habitacion'];
        $hab_estatus = strtolower($incidencia_data['hab_estatus']);

        $stmt_desc = $pdo->prepare("UPDATE incidencias SET descripcion = :descripcion, comentario_camarista = :comentario WHERE id_incidencia = :id_incidencia");
        $stmt_desc->execute([
            'descripcion'   => $nueva_desc,
            'comentario'    => $comentario_cam,
            'id_incidencia' => $id_incidencia
        ]);

        if ($nuevo_estatus === 'en_camino') {
            $pdo->prepare("UPDATE incidencias SET estatus = 'en_camino' WHERE id_incidencia = :id_incidencia")
                ->execute(['id_incidencia' => $id_incidencia]);

            $pdo->prepare("UPDATE camaristas SET estatus = 'activo' WHERE id_camarista = :id_camarista")
                ->execute(['id_camarista' => $id_camarista]);

        } elseif ($nuevo_estatus === 'Atendido') {
            $pdo->prepare("UPDATE incidencias SET estatus = 'Atendido' WHERE id_incidencia = :id_incidencia")
                ->execute(['id_incidencia' => $id_incidencia]);

            $pdo->prepare("UPDATE camaristas SET estatus = 'descanso' WHERE id_camarista = :id_camarista")
                ->execute(['id_camarista' => $id_camarista]);

            if ($cambiar_a_mant) {
                if ($hab_estatus === 'limpieza') {
                    $pdo->prepare("UPDATE habitaciones SET estatus = 'mantenimiento' WHERE id_habitacion = :id_habitacion")
                        ->execute(['id_habitacion' => $id_hab]);
                } else {
                    throw new Exception("Solo se puede cambiar a mantenimiento si la habitación se encuentra en estado de limpieza.");
                }
            } else {
                $pdo->prepare("UPDATE habitaciones SET estatus = 'disponible' WHERE id_habitacion = :id_habitacion")
                    ->execute(['id_habitacion' => $id_hab]);
            }
        }

        $pdo->commit();

        echo json_encode([
            "status" => "success",
            "message" => "Tarea actualizada exitosamente."
        ]);
        exit();
    }

    echo json_encode([
        "status" => "error",
        "message" => "Acción no válida."
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}
?>