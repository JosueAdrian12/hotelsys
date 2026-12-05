<?php
// 1. Iniciar sesión y validar autenticación
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Normalizar id de usuario en sesión por si el login usa otra llave
if (!isset($_SESSION['id_usuario'])) {
    foreach (['usuario_id', 'id', 'user_id'] as $kSes) {
        if (isset($_SESSION[$kSes]) && is_numeric($_SESSION[$kSes])) {
            $_SESSION['id_usuario'] = (int) $_SESSION[$kSes];
            break;
        }
    }
}

if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

require_once 'config/conexion.php';

// Asegurar que PDO muestre excepciones de SQL para depurar rápido si algo falla
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// --- FUNCIÓN HELPER PARA FORMATO DE PESOS MEXICANOS ---
function formatoPesos($monto, $con_decimales = true) {
    if ($monto === null || $monto === '') return '-';
    $decimales = $con_decimales ? 2 : 0;
    return '$' . number_format((float)$monto, $decimales, '.', ',');
}

// --- FUNCIÓN HELPER PARA ETIQUETA VISUAL DE ID SEGÚN TABLA/ORIGEN ---
function formatearIdActividad($cobro) {
    $tipoRaw = strtolower(trim((string)($cobro['tipo_cobro'] ?? 'estancia')));
    $rawId = trim((string)($cobro['id_pago'] ?? ''));

    // Extraer solo el número limpio evitando prefijos como #47, #CO-44, PAGSER-12, etc.
    $num = '';
    if (preg_match('/(\d+)\s*$/', $rawId, $m)) {
        $num = $m[1];
    }

    if (in_array($tipoRaw, ['servicio', 'servicios', 'pagos_servicios'], true) || !empty($cobro['id_servicio'])) {
        if ($num === '' && !empty($cobro['id_servicio'])) {
            $num = (string)(int)$cobro['id_servicio'];
        }
        return '#PAGSER-' . $num;
    }

    if (in_array($tipoRaw, ['check-out', 'checkout', 'check_out', 'salida'], true)) {
        if ($num === '' && !empty($cobro['id_estancia'])) {
            $num = (string)(int)$cobro['id_estancia'];
        }
        return '#CHEOUT-' . $num;
    }

    // Por defecto: Estancia / Check-in (pagos_estancias)
    if ($num === '' && !empty($cobro['id_estancia'])) {
        $num = (string)(int)$cobro['id_estancia'];
    }
    return '#CHEIN-' . $num;
}

$id_usuario_actual = (int) $_SESSION['id_usuario'];

// Obtener el rol del usuario actual (Recepcionista, Vendedor, Administrador, etc.)
$stmt_rol_actual = $pdo->prepare("SELECT rol FROM usuarios WHERE id_usuario = :id_usuario LIMIT 1");
$stmt_rol_actual->execute(['id_usuario' => $id_usuario_actual]);
$usuario_actual_info = $stmt_rol_actual->fetch();

if (!$usuario_actual_info) {
    header("Location: index.php");
    exit;
}

$rol_usuario_actual = trim((string) ($usuario_actual_info['rol'] ?? ''));

// Detectar si se solicitó regresar a la página anterior
if (isset($_GET['volver']) && $_GET['volver'] === '1') {
    $destino_volver = $_SESSION['url_anterior_turnos'] ?? '';
    unset($_SESSION['url_anterior_turnos']);
    if (!empty($destino_volver)) {
        header("Location: " . $destino_volver);
        exit;
    }
    header("Location: turnos.php");
    exit;
}

// Registrar página interna previa si viene de otra vista distinta a turnos.php e index.php
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $referer_turnos = $_SERVER['HTTP_REFERER'] ?? '';
    $host_actual_turnos = $_SERVER['HTTP_HOST'] ?? '';
    $es_url_valida_turnos = false;
    $ruta_destino_turnos = '';

    if (!empty($referer_turnos)) {
        $partes_url = parse_url($referer_turnos);
        $host_ref = $partes_url['host'] ?? '';
        $ruta_ref = $partes_url['path'] ?? '';
        $query_ref = isset($partes_url['query']) ? ('?' . $partes_url['query']) : '';

        if (($host_ref === '' || $host_ref === $host_actual_turnos || strpos($host_actual_turnos, $host_ref) !== false || strpos($host_ref, explode(':', $host_actual_turnos)[0]) !== false)
            && !empty($ruta_ref)
            && basename($ruta_ref) !== 'turnos.php'
            && basename($ruta_ref) !== 'index.php') {
            $es_url_valida_turnos = true;
            $ruta_destino_turnos = basename($ruta_ref) . $query_ref;
        }
    }

    if ($es_url_valida_turnos && !empty($ruta_destino_turnos)) {
        $_SESSION['url_anterior_turnos'] = $ruta_destino_turnos;
    } elseif (!isset($_GET['numero_caja'])) {
        unset($_SESSION['url_anterior_turnos']);
    }
}

$mostrar_boton_regresar_turnos = !empty($_SESSION['url_anterior_turnos']);

// 2. Verificar si el usuario tiene un turno actualmente ABIERTO
$stmt_turno = $pdo->prepare("SELECT * FROM turnos WHERE id_usuario = :id_usuario AND estatus = 'abierto' LIMIT 1");
$stmt_turno->execute(['id_usuario' => $id_usuario_actual]);
$turno_activo = $stmt_turno->fetch();

// Mensajes flash temporales para éxito al abrir/cerrar
$mensaje = $_SESSION['mensaje_turno'] ?? "";
$tipo_mensaje = $_SESSION['tipo_mensaje_turno'] ?? "";
unset($_SESSION['mensaje_turno'], $_SESSION['tipo_mensaje_turno']);

// Variable auxiliar para activar la apertura automática del PDF tras cerrar el turno
$id_turno_a_imprimir = null;

// 3. Procesar Acciones (Abrir o Cerrar Turno)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // --- ACCIÓN ABRIR TURNO ---
    if ($accion === 'abrir') {
        if ($turno_activo) {
            header("Location: turnos.php");
            exit;
        } else {
            $monto_inicial_limpio = isset($_POST['monto_inicial']) ? str_replace(',', '', $_POST['monto_inicial']) : 0;
            $monto_inicial = ($monto_inicial_limpio !== '') ? floatval($monto_inicial_limpio) : 0.00;
            $numero_caja = $_POST['numero_caja'] ?? 'caja_1'; 

            try {
                $sql_abrir = "INSERT INTO turnos (id_usuario, numero_caja, fecha_inicio, monto_inicial, monto_final, estatus) 
                              VALUES (:id_usuario, :numero_caja, NOW(), :monto_inicial, 0.00, 'abierto')";
                $stmt = $pdo->prepare($sql_abrir);
                $stmt->execute([
                    'id_usuario'    => $id_usuario_actual,
                    'numero_caja'   => $numero_caja,
                    'monto_inicial' => $monto_inicial
                ]);

                $_SESSION['mensaje_turno'] = "¡Turno abierto con éxito en la " . str_replace('_', ' ', $numero_caja) . "!";
                $_SESSION['tipo_mensaje_turno'] = "exito";

                header("Location: turnos.php");
                exit;

            } catch (Exception $e) {
                $_SESSION['mensaje_turno'] = "Error al abrir turno: " . $e->getMessage();
                $_SESSION['tipo_mensaje_turno'] = "error";
                header("Location: turnos.php");
                exit;
            }
        }
    }

    // --- ACCIÓN CERRAR TURNO ---
    if ($accion === 'cerrar') {
        if (!$turno_activo) {
            $_SESSION['mensaje_turno'] = "No tienes ningún turno abierto para cerrar.";
            $_SESSION['tipo_mensaje_turno'] = "error";
            header("Location: turnos.php");
            exit;
        } else {
            try {
                $id_turno_actual = $turno_activo['id_turno'];

                // Calcular efectivo en vivo para el cierre seguro
                $stmt_calc = $pdo->prepare("SELECT monto_inicial FROM turnos WHERE id_turno = :id_turno");
                $stmt_calc->execute(['id_turno' => $id_turno_actual]);
                $t_data = $stmt_calc->fetch();
                
                $s_efec = $pdo->prepare("SELECT SUM(monto) AS total FROM pagos_estancias WHERE id_turno = :id_turno AND id_usuario = :id_usuario AND metodo_pago = 'Efectivo'");
                $s_efec->execute(['id_turno' => $id_turno_actual, 'id_usuario' => $id_usuario_actual]);
                $efec1 = $s_efec->fetch()['total'] ?? 0;

                $s_efec2 = $pdo->prepare("SELECT SUM(monto) AS total FROM pagos_servicios WHERE id_turno = :id_turno AND id_usuario = :id_usuario AND metodo_pago = 'Efectivo' AND (estado_pago = 'Pagado' OR estado_pago IS NULL)");
                $s_efec2->execute(['id_turno' => $id_turno_actual, 'id_usuario' => $id_usuario_actual]);
                $efec2 = $s_efec2->fetch()['total'] ?? 0;

                $monto_final_calculado = floatval($t_data['monto_inicial']) + floatval($efec1) + floatval($efec2);

                $sql_cerrar = "UPDATE turnos 
                               SET fecha_fin = NOW(), 
                                   monto_final = :monto_final, 
                                   estatus = 'cerrado' 
                               WHERE id_turno = :id_turno";
                $stmt = $pdo->prepare($sql_cerrar);
                $stmt->execute([
                    'monto_final' => $monto_final_calculado,
                    'id_turno'    => $id_turno_actual
                ]);

                // Guardamos el ID del turno cerrado para abrir su reporte PDF automáticamente mediante JS abajo
                $id_turno_a_imprimir = $id_turno_actual;

                // Actualizamos $turno_activo para que la vista refleje inmediatamente que ya no hay turno abierto
                $turno_activo = null; 

            } catch (Exception $e) {
                $_SESSION['mensaje_turno'] = "Error al cerrar turno: " . $e->getMessage();
                $_SESSION['tipo_mensaje_turno'] = "error";
                header("Location: turnos.php");
                exit;
            }
        }
    }
}

// 4. Capturar la caja seleccionada vía GET o usar 'caja_1' por defecto
$caja_seleccionada = $_GET['numero_caja'] ?? 'caja_1';

$dinero_anterior = 0.00;
$ultimo_turno_cerrado = null;

if (!empty($rol_usuario_actual) && $rol_usuario_actual !== 'Camarista') {
    $stmt_ultimo = $pdo->prepare("
        SELECT t.monto_final, t.id_usuario, t.fecha_fin 
        FROM turnos t
        JOIN usuarios u ON t.id_usuario = u.id_usuario
        WHERE t.estatus = 'cerrado' 
          AND t.numero_caja = :numero_caja 
          AND u.rol = :rol_usuario
        ORDER BY t.fecha_fin DESC 
        LIMIT 1
    ");
    $stmt_ultimo->execute([
        'numero_caja'  => $caja_seleccionada,
        'rol_usuario'  => $rol_usuario_actual
    ]);
    $ultimo_turno_cerrado = $stmt_ultimo->fetch();
    $dinero_anterior = $ultimo_turno_cerrado ? floatval($ultimo_turno_cerrado['monto_final']) : 0.00;
}

// --- HELPERS PARA DETECTAR CHECK-OUT Y PAGOS PREVIOS EN CHECK-IN ---
function obtenerColumnasTabla(PDO $pdo, $tabla) {
    static $cache = [];
    if (isset($cache[$tabla])) {
        return $cache[$tabla];
    }
    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$tabla}`");
        $stmt->execute();
        $cols = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!empty($row['Field'])) {
                $cols[strtolower($row['Field'])] = $row['Field'];
            }
        }
        $cache[$tabla] = $cols;
        return $cols;
    } catch (Exception $e) {
        $cache[$tabla] = [];
        return [];
    }
}

function esEstanciaPagadaEnCheckIn(PDO $pdo, $id_estancia, $estancia_row = null, $fecha_checkout = null) {
    $id_estancia = (int) $id_estancia;
    if ($id_estancia <= 0) {
        return false;
    }

    if (!is_array($estancia_row)) {
        $cols_est = obtenerColumnasTabla($pdo, 'estancias');
        if (!empty($cols_est)) {
            $stmt_est = $pdo->prepare("SELECT * FROM estancias WHERE id_estancia = :id_estancia LIMIT 1");
            $stmt_est->execute(['id_estancia' => $id_estancia]);
            $estancia_row = $stmt_est->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    }

    // 1. Verificar si hay pagos en pagos_estancias (o previo al check-out)
    $cols_pe = obtenerColumnasTabla($pdo, 'pagos_estancias');
    $suma_pagos_previos = 0.0;
    if (!empty($cols_pe)) {
        $cond_fecha = '';
        $params_pe = ['id_estancia' => $id_estancia];
        if (!empty($fecha_checkout) && isset($cols_pe['fecha_pago'])) {
            $cond_fecha = " AND `" . $cols_pe['fecha_pago'] . "` <= :fecha_checkout";
            $params_pe['fecha_checkout'] = $fecha_checkout;
        }
        $sql_pe = "SELECT COUNT(*) AS total_pagos, COALESCE(SUM(monto), 0) AS suma_pagos
                   FROM pagos_estancias
                   WHERE id_estancia = :id_estancia{$cond_fecha}";
        $stmt_pe = $pdo->prepare($sql_pe);
        $stmt_pe->execute($params_pe);
        $row_pe = $stmt_pe->fetch(PDO::FETCH_ASSOC);
        $suma_pagos_previos = $row_pe ? (float)$row_pe['suma_pagos'] : 0.0;

        // Si existen pagos de estancia anteriores al check-out, evaluar si cubren el costo de hospedaje
        if ($row_pe && (int)$row_pe['total_pagos'] > 0 && $suma_pagos_previos > 0) {
            if (is_array($estancia_row) && !empty($estancia_row['fecha_entrada']) && !empty($estancia_row['fecha_salida'])) {
                try {
                    $f_in = new DateTime($estancia_row['fecha_entrada']);
                    $f_out = new DateTime($estancia_row['fecha_salida']);
                    $noches = $f_in->diff($f_out)->days;
                    if ($noches < 1) $noches = 1;

                    $precio_noche = null;
                    foreach (['precio_noche', 'precio', 'tarifa', 'tarifa_noche'] as $pcol) {
                        if (isset($estancia_row[$pcol]) && is_numeric($estancia_row[$pcol])) {
                            $precio_noche = (float)$estancia_row[$pcol];
                            break;
                        }
                    }
                    if ($precio_noche === null && !empty($estancia_row['id_habitacion'])) {
                        $cols_hab = obtenerColumnasTabla($pdo, 'habitaciones');
                        if (!empty($cols_hab)) {
                            $p_hab_col = $cols_hab['precio'] ?? ($cols_hab['precio_noche'] ?? null);
                            if ($p_hab_col) {
                                $s_hab = $pdo->prepare("SELECT `{$p_hab_col}` FROM habitaciones WHERE id_habitacion = :id_hab LIMIT 1");
                                $s_hab->execute(['id_hab' => $estancia_row['id_habitacion']]);
                                $val_ph = $s_hab->fetchColumn();
                                if ($val_ph !== false && is_numeric($val_ph)) {
                                    $precio_noche = (float)$val_ph;
                                }
                            }
                        }
                    }
                    if ($precio_noche !== null && $precio_noche > 0) {
                        $costo_est = $noches * $precio_noche;
                        if ($suma_pagos_previos + 0.01 >= $costo_est) {
                            return true;
                        }
                    } else {
                        return true;
                    }
                } catch (Exception $e) {
                    return true;
                }
            } else {
                return true;
            }
        }
    }

    // 2. Verificar banderas/estados en la tabla estancias si existen
    if (is_array($estancia_row)) {
        foreach ($estancia_row as $col => $val) {
            $col_l = strtolower((string)$col);
            $val_l = strtolower(trim((string)$val));
            if (in_array($col_l, ['pagado', 'esta_pagado', 'pago_checkin', 'pagada_checkin', 'anticipo_pagado']) && in_array($val_l, ['1', 'si', 'sí', 'true', 'pagado', 'pagada', 'completo', 'completa'], true)) {
                return true;
            }
            if (in_array($col_l, ['estado_pago', 'estatus_pago', 'pago_estatus', 'estado_cobro']) && in_array($val_l, ['pagado', 'pagada', 'liquidado', 'liquidada', 'cubierto', 'cubierta', 'completo', 'completa'], true)) {
                return true;
            }
        }
    }

    return false;
}

function obtenerCheckOutsDelTurno(PDO $pdo, $id_usuario, $turno_row) {
    $resultados = [];
    $id_usuario = (int)$id_usuario;
    $id_turno = (int)($turno_row['id_turno'] ?? 0);
    $fecha_inicio = $turno_row['fecha_inicio'] ?? null;
    $fecha_fin = $turno_row['fecha_fin'] ?? null;

    // A. Buscar en tabla check_outs / checkouts / salidas si existe
    foreach (['check_outs', 'checkouts', 'salidas_estancias'] as $tabla_co) {
        $cols = obtenerColumnasTabla($pdo, $tabla_co);
        if (empty($cols)) {
            continue;
        }

        $col_id = $cols['id_checkout'] ?? ($cols['id_salida'] ?? ($cols['id'] ?? 'id_estancia'));
        $col_est = $cols['id_estancia'] ?? null;
        $col_hab = $cols['id_habitacion'] ?? ($cols['numero_habitacion'] ?? null);
        $col_usu = $cols['id_usuario'] ?? null;
        $col_tur = $cols['id_turno'] ?? null;
        $col_fec = $cols['fecha_checkout'] ?? ($cols['fecha_salida'] ?? ($cols['fecha_hora'] ?? ($cols['fecha_registro'] ?? ($cols['created_at'] ?? null))));

        if (!$col_est) {
            continue;
        }

        $wheres = [];
        $params = [];

        if ($col_tur && $id_turno > 0) {
            $wheres[] = "`{$col_tur}` = :id_turno";
            $params['id_turno'] = $id_turno;
            if ($col_usu) {
                $wheres[] = "(`{$col_usu}` = :id_usuario OR `{$col_usu}` IS NULL)";
                $params['id_usuario'] = $id_usuario;
            }
        } elseif ($col_fec && $fecha_inicio) {
            $wheres[] = "`{$col_fec}` >= :fecha_inicio";
            $params['fecha_inicio'] = $fecha_inicio;
            if (!empty($fecha_fin)) {
                $wheres[] = "`{$col_fec}` <= :fecha_fin";
                $params['fecha_fin'] = $fecha_fin;
            }
            if ($col_usu) {
                $wheres[] = "(`{$col_usu}` = :id_usuario OR `{$col_usu}` IS NULL)";
                $params['id_usuario'] = $id_usuario;
            }
        }

        if (empty($wheres)) {
            continue;
        }

        $order_by = $col_fec ? " ORDER BY `{$col_fec}` DESC" : "";
        $sql = "SELECT * FROM `{$tabla_co}` WHERE " . implode(" AND ", $wheres) . $order_by;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id_est = (int)($r[$col_est] ?? 0);
            if ($id_est <= 0) continue;
            $resultados[$id_est] = [
                'id_checkout' => $r[$col_id] ?? ('CO-' . $id_est),
                'id_estancia' => $id_est,
                'id_habitacion' => $col_hab ? ($r[$col_hab] ?? null) : null,
                'fecha_checkout' => $col_fec ? ($r[$col_fec] ?? null) : null,
                'row_checkout' => $r
            ];
        }
        if (!empty($resultados)) {
            return array_values($resultados);
        }
    }

    // B. Buscar directamente en tabla estancias (check_out.php actualiza estatus_estancia='Finalizada', fecha_salida=NOW(), id_usuario_checkout)
    $cols_est = obtenerColumnasTabla($pdo, 'estancias');
    if (!empty($cols_est)) {
        $col_fec_co = $cols_est['fecha_checkout_real'] ?? ($cols_est['fecha_checkout'] ?? ($cols_est['fecha_salida_real'] ?? ($cols_est['fecha_salida'] ?? ($cols_est['fecha_fin'] ?? ($cols_est['updated_at'] ?? null)))));
        $col_usu_est = $cols_est['id_usuario_checkout'] ?? ($cols_est['id_usuario'] ?? null);
        $col_tur_est = $cols_est['id_turno_checkout'] ?? ($cols_est['id_turno'] ?? null);

        $wheres = [];
        $params = [];

        if ($col_tur_est && $id_turno > 0) {
            $wheres[] = "`{$col_tur_est}` = :id_turno";
            $params['id_turno'] = $id_turno;
            if ($col_usu_est && $col_usu_est !== $col_tur_est) {
                $wheres[] = "(`{$col_usu_est}` = :id_usuario OR `{$col_usu_est}` IS NULL)";
                $params['id_usuario'] = $id_usuario;
            }
        } elseif ($col_fec_co && $fecha_inicio) {
            $wheres[] = "`{$col_fec_co}` >= :fecha_inicio";
            $params['fecha_inicio'] = $fecha_inicio;
            if (!empty($fecha_fin)) {
                $wheres[] = "`{$col_fec_co}` <= :fecha_fin";
                $params['fecha_fin'] = $fecha_fin;
            }
            if ($col_usu_est) {
                $wheres[] = "(`{$col_usu_est}` = :id_usuario OR `{$col_usu_est}` IS NULL)";
                $params['id_usuario'] = $id_usuario;
            }
        }

        $estado_conds = [];
        foreach (['estatus_estancia', 'estado_estancia', 'estatus', 'estado'] as $ecol) {
            if (isset($cols_est[$ecol])) {
                $estado_conds[] = "LOWER(COALESCE(`{$cols_est[$ecol]}`, '')) IN ('check-out', 'checkout', 'check_out', 'finalizada', 'finalizado', 'cerrada', 'cerrado', 'salida')";
            }
        }

        if (!empty($wheres) && !empty($estado_conds)) {
            $sql = "SELECT * FROM estancias WHERE (" . implode(" OR ", $estado_conds) . ") AND " . implode(" AND ", $wheres);
            if ($col_fec_co) {
                $sql .= " ORDER BY `{$col_fec_co}` DESC";
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id_est = (int)($r['id_estancia'] ?? 0);
                if ($id_est <= 0) continue;
                $resultados[$id_est] = [
                    'id_checkout' => $id_est,
                    'id_estancia' => $id_est,
                    'id_habitacion' => $r['id_habitacion'] ?? null,
                    'fecha_checkout' => $col_fec_co ? ($r[$col_fec_co] ?? date('Y-m-d H:i:s')) : date('Y-m-d H:i:s'),
                    'row_estancia' => $r
                ];
            }
        }
    }

    return array_values($resultados);
}

// 5. Si el turno está ABIERTO, calcular resumen de cobros y obtener la lista exclusiva
$total_efectivo = 0.00;
$total_transferencia = 0.00;
$total_cobrado = 0.00;
$lista_cobros = [];

if ($turno_activo) {
    $id_turno_actual = $turno_activo['id_turno'];
    $caja_seleccionada = $turno_activo['numero_caja']; 

    $sql_est = $pdo->prepare("SELECT metodo_pago, SUM(monto) AS total FROM pagos_estancias WHERE id_turno = :id_turno AND id_usuario = :id_usuario GROUP BY metodo_pago");
    $sql_est->execute([
        'id_turno'   => $id_turno_actual,
        'id_usuario' => $id_usuario_actual
    ]);
    foreach ($sql_est->fetchAll() as $c) {
        if ($c['metodo_pago'] === 'Efectivo') $total_efectivo += $c['total'];
        if ($c['metodo_pago'] === 'Trasferencia' || $c['metodo_pago'] === 'Transferencia') $total_transferencia += $c['total'];
    }

    $sql_ser = $pdo->prepare("SELECT metodo_pago, SUM(monto) AS total FROM pagos_servicios WHERE id_turno = :id_turno AND id_usuario = :id_usuario AND (estado_pago = 'Pagado' OR estado_pago IS NULL) GROUP BY metodo_pago");
    $sql_ser->execute([
        'id_turno'   => $id_turno_actual,
        'id_usuario' => $id_usuario_actual
    ]);
    foreach ($sql_ser->fetchAll() as $c) {
        if ($c['metodo_pago'] === 'Efectivo') $total_efectivo += $c['total'];
        if ($c['metodo_pago'] === 'Trasferencia' || $c['metodo_pago'] === 'Transferencia') $total_transferencia += $c['total'];
    }

    $total_cobrado = $total_efectivo + $total_transferencia;

    $sql_historial_cobros = "
        SELECT 
            'Estancia' AS tipo_cobro,
            p.id_pago,
            p.id_estancia,
            NULL AS id_servicio,
            NULL AS tipo_servicio,
            NULL AS nombre_servicio,
            p.metodo_pago,
            p.monto,
            p.fecha_pago,
            p.id_turno,
            u.nombre_completo AS usuario_cobro,
            u.rol,
            NULL AS estado_pago,
            0 AS pagada_en_checkin
        FROM pagos_estancias p
        LEFT JOIN usuarios u ON p.id_usuario = u.id_usuario
        WHERE p.id_usuario = :id_usu1 AND p.id_turno = :id_turno1 AND u.rol != 'Camarista'

        UNION ALL

        SELECT 
            'Servicio' AS tipo_cobro,
            p.id_pago,
            p.id_estancia,
            p.id_servicio,
            s.tipo_servicio,
            s.nombre_servicio,
            p.metodo_pago,
            p.monto,
            p.fecha_pago,
            p.id_turno,
            u.nombre_completo AS usuario_cobro,
            u.rol,
            p.estado_pago,
            0 AS pagada_en_checkin
        FROM pagos_servicios p
        LEFT JOIN usuarios u ON p.id_usuario = u.id_usuario
        LEFT JOIN servicios s ON p.id_servicio = s.id_servicio
        WHERE p.id_usuario = :id_usu2 AND p.id_turno = :id_turno2 AND u.rol != 'Camarista'

        ORDER BY fecha_pago DESC";

    $stmt_hc = $pdo->prepare($sql_historial_cobros);
    $stmt_hc->execute([
        'id_usu1'   => $id_usuario_actual,
        'id_turno1' => $id_turno_actual,
        'id_usu2'   => $id_usuario_actual,
        'id_turno2' => $id_turno_actual
    ]);
    $lista_cobros = $stmt_hc->fetchAll();

    // Integrar actividades de Check-out realizadas en este turno
    $checkouts_turno = obtenerCheckOutsDelTurno($pdo, $id_usuario_actual, $turno_activo);

    foreach ($checkouts_turno as $co) {
        $id_est_co = (int)($co['id_estancia'] ?? 0);
        if ($id_est_co <= 0) {
            continue;
        }

        $estancia_row = $co['row_estancia'] ?? null;
        if (!is_array($estancia_row)) {
            $cols_est = obtenerColumnasTabla($pdo, 'estancias');
            if (!empty($cols_est)) {
                $stmt_e = $pdo->prepare("SELECT * FROM estancias WHERE id_estancia = :id_estancia LIMIT 1");
                $stmt_e->execute(['id_estancia' => $id_est_co]);
                $estancia_row = $stmt_e->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        }

        $pagada_checkin = esEstanciaPagadaEnCheckIn($pdo, $id_est_co, $estancia_row, $co['fecha_checkout'] ?? null);

        // Si ya existe un cobro de estancia en este turno y estaba pagada en check-in, mostrar $0.00 en la fila del check-out;
        // si no existía fila de check-out, agregar la actividad (con $0.00 si ya estaba pagada en check-in).
        $monto_co = 0.00;
        $metodo_co = $pagada_checkin ? 'Pagado en Check-in' : 'Check-out';

        if (!$pagada_checkin && is_array($estancia_row)) {
            foreach (['saldo_pendiente', 'saldo', 'restante', 'monto_pendiente', 'total', 'monto_total'] as $mcol) {
                if (isset($estancia_row[$mcol]) && is_numeric($estancia_row[$mcol]) && (float)$estancia_row[$mcol] > 0) {
                    $monto_co = (float)$estancia_row[$mcol];
                    break;
                }
            }
        }

        $lista_cobros[] = [
            'tipo_cobro'         => 'Check-out',
            'id_pago'            => $co['id_checkout'] ?? $id_est_co,
            'id_estancia'        => $id_est_co,
            'id_servicio'        => null,
            'tipo_servicio'      => null,
            'nombre_servicio'    => null,
            'metodo_pago'        => $metodo_co,
            'monto'              => $monto_co,
            'fecha_pago'         => $co['fecha_checkout'] ?? date('Y-m-d H:i:s'),
            'id_turno'           => $id_turno_actual,
            'usuario_cobro'      => $usuario_actual_info['nombre_completo'] ?? '',
            'rol'                => $rol_usuario_actual,
            'estado_pago'        => $pagada_checkin ? 'Pagado en Check-in' : null,
            'pagada_en_checkin'  => $pagada_checkin ? 1 : 0
        ];
    }

    usort($lista_cobros, function($a, $b) {
        return strcmp((string)($b['fecha_pago'] ?? ''), (string)($a['fecha_pago'] ?? ''));
    });
}

if ($turno_activo) {
    $mensaje = "Ya tienes un turno abierto en la " . str_replace('_', ' ', $turno_activo['numero_caja']) . ". Debes cerrarlo antes de iniciar otro.";
    $tipo_mensaje = "error";
} elseif (!$turno_activo && empty($mensaje)) {
    $mensaje = "Pulsa Abrir turno ahora para iniciar tu turno";
    $tipo_mensaje = "aviso";
}

include 'includes/header.php';
?>

<!-- Estilo global para prohibir que el usuario seleccione texto con el cursor en todo el panel -->
<style>
    body, html, * {
        -webkit-user-select: none !important;
        -moz-user-select: none !important;
        -ms-user-select: none !important;
        user-select: none !important;
    }
    /* Permite escribir y seleccionar dentro de los inputs o textareas necesarios */
    input, textarea, select {
        -webkit-user-select: text !important;
        -moz-user-select: text !important;
        -ms-user-select: text !important;
        user-select: text !important;
    }

    /* Scroll vertical limpio y compacto para la tabla de actividad del turno */
    .tabla-scroll-turno {
        max-height: 360px;
        overflow-y: auto;
        overflow-x: auto;
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 #f8fafc;
    }
    .tabla-scroll-turno::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }
    .tabla-scroll-turno::-webkit-scrollbar-track {
        background: #f8fafc;
    }
    .tabla-scroll-turno::-webkit-scrollbar-thumb {
        background-color: #cbd5e1;
        border-radius: 9999px;
    }
    .tabla-scroll-turno::-webkit-scrollbar-thumb:hover {
        background-color: #94a3b8;
    }
    .tabla-scroll-turno thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: #f9fafb;
    }

    .ventana-modal {
        filter: none !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
        transform: none;
        box-sizing: border-box;
        max-height: calc(100vh - 1.5rem);
        display: flex;
        flex-direction: column;
    }

    @keyframes modalFadeIn {
        0% {
            opacity: 0;
        }
        100% {
            opacity: 1;
        }
    }
    .animate-modal-open {
        animation: modalFadeIn 0.16s ease-out forwards;
    }
</style>

            <!-- CONTENIDO PRINCIPAL DE TURNOS -->
            <div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

                <!-- Encabezado superior estilo módulo -->
                <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
                    <div class="flex flex-col">
                        <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Apertura, Arqueo y Cierre de Turnos</h2>
                        <p class="text-[11px] text-gray-500 mt-0.5">Gestiona el fondo de caja, consulta el arqueo en vivo y revisa los cobros y actividades de tu turno actual.</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a href="home.php" class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-xl hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                            <img src="icons/inicio.png" alt="Inicio" class="w-3.5 h-3.5 object-contain">
                            <span>Inicio</span>
                        </a>

                        <?php if ($mostrar_boton_regresar_turnos): ?>
                            <a href="turnos.php?volver=1" style="background-color: #014d4e; color: #ffffff;" class="px-3 py-1.5 text-xs font-semibold rounded-xl hover:opacity-95 transition-opacity shadow-sm flex items-center gap-2">
                                <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
                                <span>Regresar</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- SECCIÓN PRINCIPAL: DISTRIBUCIÓN EN 2 COLUMNAS -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
                    
                    <!-- COLUMNA IZQUIERDA: ACCIÓN Y AVISO -->
                    <div class="lg:col-span-5 flex flex-col justify-between space-y-4">
                        
                        <!-- Tarjeta principal -->
                        <div class="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
                            
                            <?php if (!$turno_activo): ?>
                                <!-- Formulario de Apertura -->
                                <div class="flex items-center gap-3 mb-4 pb-3 border-b border-gray-100">
                                    <div class="w-8 h-8 rounded bg-gray-100 flex items-center justify-center text-gray-600 font-semibold text-sm">
                                        <i class="fa-solid fa-cash-register"></i>
                                    </div>
                                    <div>
                                        <h2 class="text-base font-semibold text-gray-900">Iniciar nuevo turno</h2>
                                        <p class="text-xs text-gray-500">Rol detectado: <strong><?php echo htmlspecialchars($rol_usuario_actual); ?></strong></p>
                                    </div>
                                </div>

                                <form action="turnos.php" method="POST" class="space-y-4">
                                    <input type="hidden" name="accion" value="abrir">

                                    <div>
                                        <label for="numero_caja" class="block text-xs font-medium text-gray-600 mb-1">Seleccionar Caja:</label>
                                        <select id="numero_caja" name="numero_caja" required onchange="cambiarCaja(this.value)"
                                            class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-900 text-sm focus:ring-1 focus:ring-gray-400 focus:outline-none">
                                            <option value="caja_1" <?php echo ($caja_seleccionada === 'caja_1') ? 'selected' : ''; ?>>Caja 1</option>
                                            <option value="caja_2" <?php echo ($caja_seleccionada === 'caja_2') ? 'selected' : ''; ?>>Caja 2</option>
                                            <option value="caja_3" <?php echo ($caja_seleccionada === 'caja_3') ? 'selected' : ''; ?>>Caja 3</option>
                                            <option value="caja_4" <?php echo ($caja_seleccionada === 'caja_4') ? 'selected' : ''; ?>>Caja 4</option>
                                            <option value="caja_5" <?php echo ($caja_seleccionada === 'caja_5') ? 'selected' : ''; ?>>Caja 5</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label for="monto_inicial" class="block text-xs font-medium text-gray-600 mb-1">Fondo inicial de caja ($):</label>
                                        <div class="relative">
                                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400 text-sm">$</span>
                                            <input type="text" id="monto_inicial" name="monto_inicial" value="<?php echo number_format($dinero_anterior, 2, '.', ','); ?>" 
                                                onfocus="clearCurrencyInput(this)" 
                                                onblur="formatCurrencyInput(this)" required
                                                class="w-full pl-7 pr-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-900 text-sm focus:ring-1 focus:ring-gray-400 focus:outline-none">
                                        </div>
                                        <p class="text-xs text-gray-400 mt-1">Último monto dejado por otro/a <strong><?php echo htmlspecialchars($rol_usuario_actual); ?></strong> en esta caja.</p>
                                    </div>

                                    <button type="submit" class="w-full bg-[#014d4e] hover:bg-[#013b3c] text-white text-sm font-medium py-2 px-4 rounded-lg shadow-sm transition-colors cursor-pointer">
                                        Abrir turno ahora
                                    </button>
                                </form>

                            <?php else: ?>
                                <!-- Formulario de Cierre -->
                                <div class="flex items-center gap-3 mb-4 pb-3 border-b border-gray-100">
                                    <div class="w-8 h-8 rounded bg-gray-100 flex items-center justify-center text-gray-600 font-semibold text-sm">
                                        <i class="fa-solid fa-lock"></i>
                                    </div>
                                    <div>
                                        <h2 class="text-base font-semibold text-gray-900">Finalizar turno actual</h2>
                                        <p class="text-xs text-gray-500">
                                            <strong class="font-semibold text-gray-800"><?php echo ucwords(str_replace('_', ' ', $turno_activo['numero_caja'])); ?></strong> - <?php echo htmlspecialchars($rol_usuario_actual); ?>
                                        </p>
                                    </div>
                                </div>

                                <form id="formCerrarTurno" action="turnos.php" method="POST" class="space-y-4">
                                    <input type="hidden" name="accion" value="cerrar">

                                    <div>
                                        <label for="monto_final" class="block text-xs font-medium text-gray-600 mb-1">Monto final contado en caja ($):</label>
                                        <div class="relative">
                                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400 text-sm">$</span>
                                            <input type="text" id="monto_final" name="monto_final" value="<?php echo number_format($turno_activo['monto_inicial'] + $total_efectivo, 2, '.', ','); ?>" 
                                                readonly
                                                class="w-full pl-7 pr-3 py-2 bg-gray-100 border border-gray-300 rounded-lg text-gray-700 text-sm font-medium cursor-not-allowed focus:outline-none">
                                        </div>
                                        <p class="text-xs text-gray-400 mt-1">Este monto se calcula automáticamente y no se puede modificar.</p>
                                    </div>

                                    <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white text-sm font-medium py-2 px-4 rounded-lg shadow-sm transition-colors cursor-pointer">
                                        Finalizar Turno
                                    </button>
                                </form>
                            <?php endif; ?>

                        </div>

                        <!-- Contenedor de aviso independiente -->
                        <?php if (!empty($mensaje)): ?>
                            <div class="p-3.5 rounded-xl border text-xs bg-white shadow-sm flex items-center <?php echo ($tipo_mensaje === 'exito') ? 'border-green-300 text-green-900' : (($tipo_mensaje === 'error') ? 'border-red-300 text-red-900' : 'border-amber-300 text-amber-900 bg-amber-50/50'); ?>">
                                <div>
                                    <span class="font-semibold"><?php echo ($tipo_mensaje === 'exito') ? 'Éxito: ' : (($tipo_mensaje === 'error') ? 'Aviso: ' : 'Aviso: '); ?></span>
                                    <?php echo htmlspecialchars($mensaje); ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="flex-1"></div>
                        <?php endif; ?>
                    </div>

                    <!-- COLUMNA DERECHA: ESTADO / ARQUEO EN TIEMPO REAL -->
                    <div class="lg:col-span-7 flex flex-col">
                        <?php if (!$turno_activo): ?>
                            <div class="bg-white border border-gray-200 rounded-xl p-6 shadow-sm flex flex-col justify-between h-full">
                                <div>
                                    <span class="text-xs font-medium text-gray-500 border border-gray-200 px-2.5 py-1 rounded">Sin turno activo</span>
                                    <h3 class="text-base font-semibold text-gray-900 mt-3">Comienza tu jornada seleccionando tu caja</h3>
                                    <p class="text-xs text-gray-500 mt-1">El sistema busca de forma aislada el cierre del último <strong><?php echo htmlspecialchars($rol_usuario_actual); ?></strong> que operó en la caja seleccionada.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-3 h-full flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between pb-2.5 border-b border-gray-100">
                                        <div class="flex items-center gap-2">
                                            <span class="w-2 h-2 bg-green-600 rounded-full"></span>
                                            <h3 class="text-sm font-semibold text-gray-900">
                                                Arqueo en vivo - <?php echo ucwords(str_replace('_', ' ', $turno_activo['numero_caja'])); ?> - Turno #<?php echo $turno_activo['id_turno']; ?>
                                            </h3>
                                        </div>
                                        <span class="text-xs text-gray-500">Iniciado: <?php echo date('h:i A', strtotime($turno_activo['fecha_inicio'])); ?></span>
                                    </div>

                                    <div class="grid grid-cols-2 gap-3 mt-3">
                                        <div class="bg-gray-50 p-2.5 rounded-lg border border-gray-200">
                                            <span class="text-[11px] text-gray-500 block">Cobros en efectivo</span>
                                            <span class="text-sm font-semibold text-gray-900 mt-0.5 block"><?php echo formatoPesos($total_efectivo); ?></span>
                                        </div>
                                        <div class="bg-gray-50 p-2.5 rounded-lg border border-gray-200">
                                            <span class="text-[11px] text-gray-500 block">Por transferencia</span>
                                            <span class="text-sm font-semibold text-gray-900 mt-0.5 block"><?php echo formatoPesos($total_transferencia); ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="space-y-2.5 pt-1">
                                    <div class="bg-gray-50 border border-gray-200 p-2.5 rounded-lg flex items-center justify-between">
                                        <div>
                                            <span class="text-xs font-semibold text-gray-900 block">Dinero neto generado</span>
                                            <span class="text-[11px] text-gray-500">Suma total de cobros del turno</span>
                                        </div>
                                        <div class="text-sm font-bold text-gray-900">
                                            <?php echo formatoPesos($total_cobrado); ?>
                                        </div>
                                    </div>

                                    <div class="bg-gray-50 border border-gray-200 p-2.5 rounded-lg flex items-center justify-between">
                                        <div>
                                            <span class="text-xs font-semibold text-gray-900 block">Efectivo esperado en caja</span>
                                            <span class="text-[11px] text-gray-500">
                                                Fondo inicial (<?php echo formatoPesos($turno_activo['monto_inicial']); ?>) + Efectivo cobrado (<?php echo formatoPesos($total_efectivo); ?>)
                                            </span>
                                        </div>
                                        <div class="text-sm font-bold text-gray-900 whitespace-nowrap">
                                            <?php echo formatoPesos($turno_activo['monto_inicial'] + $total_efectivo); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                </div>

                <!-- SECCIÓN INFERIOR: HISTORIAL DE COBROS -->
                <div id="actividad-turno-actual" class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden scroll-mt-6">
                    <div class="px-4 md:px-6 py-4 border-b border-gray-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">Actividad y Cobros de Tu Turno Actual</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Listado detallado de estancias, check-outs y servicios registrados en este turno.</p>
                        </div>
                        
                        <?php if ($turno_activo): ?>
                            <button type="button" onclick="abrirModalReporteTurno(<?php echo (int)$turno_activo['id_turno']; ?>)"
                               class="inline-flex items-center gap-1.5 bg-white hover:bg-gray-50 text-gray-700 text-xs font-medium py-2 px-3.5 rounded-lg border border-gray-300 shadow-sm transition-colors whitespace-nowrap cursor-pointer">
                                <img src="icons/pdf.png" alt="PDF" class="w-4 h-4 object-contain">
                                Generar reporte
                            </button>
                        <?php else: ?>
                            <button type="button" disabled 
                               class="inline-flex items-center gap-1.5 bg-gray-50 text-gray-400 text-xs font-medium py-2 px-3.5 rounded-lg border border-gray-200 cursor-not-allowed opacity-60 whitespace-nowrap">
                                <img src="icons/pdf.png" alt="PDF" class="w-4 h-4 object-contain opacity-50">
                                Generar reporte
                            </button>
                        <?php endif; ?>
                    </div>

                    <div class="w-full tabla-scroll-turno">
                        <table class="w-full text-left border-collapse min-w-[700px]">
                            <thead>
                                <tr class="bg-gray-50 border-b border-gray-200 text-xs font-medium text-gray-600">
                                    <th class="py-3 px-4 md:px-6">Referencia</th>
                                    <th class="py-3 px-4 md:px-6">Ref. Estancia / Servicio</th>
                                    <th class="py-3 px-4 md:px-6">Tipo</th>
                                    <th class="py-3 px-4 md:px-6">Fecha</th>
                                    <th class="py-3 px-4 md:px-6"># Turno</th>
                                    <th class="py-3 px-4 md:px-6">Método de Pago</th>
                                    <th class="py-3 px-4 md:px-6">Monto</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 text-xs">
                                <?php if ($turno_activo && count($lista_cobros) > 0): ?>
                                    <?php foreach ($lista_cobros as $cobro): ?>
                                        <?php
                                            $tipo_c = $cobro['tipo_cobro'] ?? 'Estancia';
                                            $pagada_ci = !empty($cobro['pagada_en_checkin']);
                                            $monto_mostrar = $pagada_ci ? 0.00 : ($cobro['monto'] ?? 0.00);
                                            $id_formateado = formatearIdActividad($cobro);
                                            $id_limpio_attr = preg_replace('/^(PAGSER|CHEOUT|CHEIN|CO|CI)[-_# ]*/i', '', (string)($cobro['id_pago'] ?? ''));
                                        ?>
                                        <tr id="pago-<?php echo htmlspecialchars($id_limpio_attr); ?>" data-ref-id="<?php echo htmlspecialchars($id_formateado); ?>" data-estancia="<?php echo (int) ($cobro['id_estancia'] ?? 0); ?>" class="hover:bg-gray-50 transition-colors">
                                            <td class="py-3 px-4 md:px-6 font-semibold text-gray-900 whitespace-nowrap"><?php echo htmlspecialchars($id_formateado); ?></td>
                                            <td class="py-3 px-4 md:px-6 text-gray-600">
                                                <?php if ($tipo_c === 'Estancia'): ?>
                                                    <strong class="font-semibold text-gray-900">Estancia:</strong> Check-in<br>
                                                    <span class="text-gray-400 text-[11px]">(Estancia #<?php echo (int)$cobro['id_estancia']; ?>)</span>
                                                <?php elseif ($tipo_c === 'Check-out'): ?>
                                                    <strong class="font-semibold text-gray-900">Estancia:</strong> Check-Out<br>
                                                    <span class="text-gray-400 text-[11px]">(Estancia #<?php echo (int)$cobro['id_estancia']; ?><?php echo $pagada_ci ? ' · Pagada en Check-in' : ''; ?>)</span>
                                                <?php else: ?>
                                                    <strong class="font-semibold text-gray-900"><?php echo htmlspecialchars($cobro['tipo_servicio'] ?? 'Servicio'); ?>:</strong> <?php echo htmlspecialchars($cobro['nombre_servicio'] ?? ''); ?><br>
                                                    <span class="text-gray-400 text-[11px]">(Estancia #<?php echo (int)$cobro['id_estancia']; ?>)</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 px-4 md:px-6 whitespace-nowrap">
                                                <?php if ($tipo_c === 'Estancia'): ?>
                                                    <span class="inline-block px-2 py-0.5 rounded text-[11px] font-medium bg-green-50 text-green-700 border border-green-200">Estancia</span>
                                                <?php elseif ($tipo_c === 'Check-out'): ?>
                                                    <span class="inline-block px-2 py-0.5 rounded text-[11px] font-medium bg-amber-50 text-amber-700 border border-amber-200">Check-out</span>
                                                <?php else: ?>
                                                    <span class="inline-block px-2 py-0.5 rounded text-[11px] font-medium bg-cyan-50 text-cyan-700 border border-cyan-200">Servicio</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 px-4 md:px-6 text-gray-600 whitespace-nowrap"><?php echo htmlspecialchars((string)$cobro['fecha_pago']); ?></td>
                                            <td class="py-3 px-4 md:px-6 text-gray-600 whitespace-nowrap">#<?php echo (int)$cobro['id_turno']; ?></td>
                                            <td class="py-3 px-4 md:px-6 text-gray-600 whitespace-nowrap"><?php echo htmlspecialchars((string)($cobro['metodo_pago'] ?? '')); ?></td>
                                            <td class="py-3 px-4 md:px-6 font-semibold <?php echo ((float)$monto_mostrar === 0.0) ? 'text-gray-500' : 'text-green-700'; ?> whitespace-nowrap">
                                                <?php echo formatoPesos($monto_mostrar); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="py-6 text-center text-gray-400">
                                            <?php echo (!$turno_activo) ? "Abre un turno para ver la actividad registrada." : "No hay cobros ni actividad registrados en este turno todavía."; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <!-- CONTENEDOR GLOBAL DE MODALES -->
    <div id="contenedorModales" class="fixed inset-0 z-50 pointer-events-none overflow-hidden"></div>

    <!-- Script para limpiar al enfocar, formatear montos y cambiar de caja dinámicamente -->
    <script>
        let zIndexCounterTurno = 100;

        function posicionarVentanaFlotanteTurno(ventanaHtml, contenedor, anchoEstimado = 760, altoEstimado = 600) {
            ventanaHtml.setAttribute('data-ancho-base', String(anchoEstimado));
            ventanaHtml.setAttribute('data-alto-base', String(altoEstimado));

            const ventanasAbiertas = contenedor.querySelectorAll('.ventana-modal').length;
            const margen = 12;
            const anchoEfectivo = Math.min(anchoEstimado, Math.max(280, window.innerWidth - (margen * 2)));
            const altoEfectivo = Math.min(altoEstimado, Math.max(200, window.innerHeight - (margen * 2)));

            const centroBaseX = Math.round((window.innerWidth - anchoEfectivo) / 2);
            const centroBaseY = Math.round((window.innerHeight - altoEfectivo) / 2);

            let startXPos, startYPos;
            if (ventanasAbiertas === 0) {
                startXPos = centroBaseX;
                startYPos = centroBaseY;
            } else {
                const cascadeOffset = (ventanasAbiertas % 12) * 28;
                startXPos = centroBaseX + cascadeOffset;
                startYPos = centroBaseY + cascadeOffset;
            }

            const maxX = Math.max(margen, window.innerWidth - anchoEfectivo - margen);
            const maxY = Math.max(margen, window.innerHeight - altoEfectivo - margen);
            startXPos = Math.min(Math.max(margen, startXPos), maxX);
            startYPos = Math.min(Math.max(margen, startYPos), maxY);

            zIndexCounterTurno++;
            ventanaHtml.style.left = startXPos + 'px';
            ventanaHtml.style.top = startYPos + 'px';
            ventanaHtml.style.zIndex = zIndexCounterTurno;
        }

        function configurarVentanaFlotanteTurno(ventana) {
            ventana.addEventListener('mousedown', () => {
                zIndexCounterTurno++;
                ventana.style.zIndex = zIndexCounterTurno;
            });

            const botonesCerrar = ventana.querySelectorAll('.btn-cerrar');
            botonesCerrar.forEach(btn => {
                btn.addEventListener('click', () => {
                    ventana.remove();
                });
            });

            let isDragging = false;
            let startX = 0, startY = 0;
            let posX = Math.round(parseFloat(ventana.style.left) || 0);
            let posY = Math.round(parseFloat(ventana.style.top) || 0);

            ventana.addEventListener('mousedown', (e) => {
                if (e.target.tagName === 'BUTTON' || e.target.closest('button') || e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'IFRAME') {
                    return;
                }

                e.preventDefault();
                isDragging = true;

                startX = e.clientX - posX;
                startY = e.clientY - posY;

                function onMouseMove(moveEvent) {
                    if (!isDragging) return;
                    const margen = 12;
                    const maxX = Math.max(margen, window.innerWidth - ventana.offsetWidth - margen);
                    const maxY = Math.max(margen, window.innerHeight - ventana.offsetHeight - margen);
                    posX = Math.min(Math.max(margen, Math.round(moveEvent.clientX - startX)), maxX);
                    posY = Math.min(Math.max(margen, Math.round(moveEvent.clientY - startY)), maxY);
                    ventana.style.left = posX + 'px';
                    ventana.style.top = posY + 'px';
                }

                function onMouseUp() {
                    isDragging = false;
                    document.removeEventListener('mousemove', onMouseMove);
                    document.removeEventListener('mouseup', onMouseUp);
                }

                document.addEventListener('mousemove', onMouseMove);
                document.addEventListener('mouseup', onMouseUp);
            });
        }

        function abrirModalReporteTurno(idTurno) {
            const numTurno = parseInt(idTurno, 10);
            if (!numTurno) return;

            const contenedor = document.getElementById('contenedorModales');
            const idVentana = 'modal-reporte-turno';
            const idIframe = 'iframeReporteTurno';

            if (!contenedor) {
                window.open('reportes/generar_reporte_turno.php?id_turno=' + numTurno, '_blank');
                return;
            }

            if (document.getElementById(idVentana)) {
                document.getElementById(idVentana).remove();
            }

            const anchoModal = Math.min(780, Math.max(340, window.innerWidth - 32));
            const altoIframe = Math.min(540, Math.max(320, window.innerHeight - 190));

            const ventanaHtml = document.createElement('div');
            ventanaHtml.id = idVentana;
            ventanaHtml.style.width = anchoModal + 'px';
            ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-[calc(100vw-2rem)] overflow-hidden pointer-events-auto animate-modal-open';

            posicionarVentanaFlotanteTurno(ventanaHtml, contenedor, anchoModal, altoIframe + 115);

            const etiquetaCaja = (typeof textoCajaActual !== 'undefined' && textoCajaActual)
                ? textoCajaActual
                : '<?php echo $turno_activo ? htmlspecialchars(ucwords(str_replace('_', ' ', (string)$turno_activo['numero_caja'])), ENT_QUOTES, 'UTF-8') : ''; ?>';
            const tituloHeader = etiquetaCaja ? `Reporte de Turno - ${etiquetaCaja}` : 'Reporte de Turno';

            ventanaHtml.innerHTML = `
                <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-gray-900">${tituloHeader}</h3>
                    <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
                </div>

                <div class="bg-white p-0">
                    <iframe id="${idIframe}" src="reportes/generar_reporte_turno.php?id_turno=${numTurno}&modal=1"
                            style="height: ${altoIframe}px;"
                            class="w-full border-0 bg-white block"></iframe>
                </div>

                <div class="px-5 py-3 bg-white border-t border-gray-200 flex items-center justify-between gap-2 text-xs">
                    <div>
                        <a href="reportes/generar_reporte_turno.php?id_turno=${numTurno}&descargar=1"
                           id="btnDescargarReporteTurnoModal"
                           class="inline-flex items-center gap-1.5 px-4 py-2 bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 rounded-lg font-semibold transition-colors cursor-pointer">
                            <img src="icons/descargar.png" alt="Descargar" class="w-4 h-4 object-contain">
                            Descargar
                        </a>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg font-medium hover:bg-gray-300 transition-colors cursor-pointer">Cerrar</button>
                        <button type="button" id="btnImprimirReporteTurnoModal"
                                class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg font-semibold transition-colors cursor-pointer">
                            Imprimir
                        </button>
                    </div>
                </div>
            `;

            contenedor.appendChild(ventanaHtml);
            configurarVentanaFlotanteTurno(ventanaHtml);

            ventanaHtml.querySelector('#btnImprimirReporteTurnoModal').addEventListener('click', function() {
                const iframe = document.getElementById(idIframe);
                if (iframe && iframe.contentWindow) {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                }
            });
        }

        function abrirModalConfirmarCerrarTurno(formEl) {
            if (!formEl) return;

            const contenedor = document.getElementById('contenedorModales');
            const idVentana = 'modal-confirmar-cerrar-turno';

            if (!contenedor) {
                formEl.submit();
                return;
            }

            if (document.getElementById(idVentana)) {
                document.getElementById(idVentana).remove();
            }

            const montoFinalInput = formEl.querySelector('#monto_final');
            const montoFinalTexto = montoFinalInput ? montoFinalInput.value : '';

            const anchoModal = Math.min(440, Math.max(320, window.innerWidth - 32));
            const altoEstimado = 250;

            const ventanaHtml = document.createElement('div');
            ventanaHtml.id = idVentana;
            ventanaHtml.style.width = anchoModal + 'px';
            ventanaHtml.className = 'ventana-modal absolute bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-[calc(100vw-2rem)] overflow-hidden pointer-events-auto animate-modal-open';

            posicionarVentanaFlotanteTurno(ventanaHtml, contenedor, anchoModal, altoEstimado);

            ventanaHtml.innerHTML = `
                <div class="modal-header bg-gray-50 px-5 py-3 border-b border-gray-200 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <img src="icons/alerta.png" alt="Alerta" class="w-4 h-4 object-contain">
                        <h3 class="text-sm font-bold text-gray-900">Confirmar cierre de turno</h3>
                    </div>
                    <button type="button" class="btn-cerrar text-gray-400 hover:text-red-600 text-3xl font-bold leading-none px-1 transition-colors cursor-pointer">&times;</button>
                </div>

                <div class="p-5 space-y-3 text-xs text-gray-600">
                    <p class="text-sm font-semibold text-gray-900">¿Estás seguro de que deseas finalizar tu turno actual?</p>
                    <p>Al confirmar, se registrará la hora de cierre, se guardará el corte final y generará el reporte de turno.</p>
                    ${montoFinalTexto ? `
                        <div class="bg-gray-50 border border-gray-200 rounded-xl p-3 flex items-center justify-between">
                            <span class="font-medium text-gray-600">Monto final de caja:</span>
                            <span class="text-sm font-bold text-gray-900">$${montoFinalTexto}</span>
                        </div>
                    ` : ''}
                </div>

                <div class="px-5 py-3 bg-gray-50 border-t border-gray-200 flex justify-end gap-2 text-xs">
                    <button type="button" class="btn-cerrar px-4 py-2 bg-gray-200 text-gray-700 rounded-lg font-medium hover:bg-gray-300 transition-colors cursor-pointer">
                        Cancelar
                    </button>
                    <button type="button" id="btnConfirmarFinalizarTurno"
                            class="px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg font-semibold transition-colors cursor-pointer">
                        Sí, finalizar
                    </button>
                </div>
            `;

            contenedor.appendChild(ventanaHtml);
            configurarVentanaFlotanteTurno(ventanaHtml);

            const btnConfirmar = ventanaHtml.querySelector('#btnConfirmarFinalizarTurno');
            btnConfirmar.addEventListener('click', function() {
                btnConfirmar.disabled = true;
                btnConfirmar.textContent = 'Finalizando...';
                ventanaHtml.remove();
                formEl.submit();
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const formCerrar = document.getElementById('formCerrarTurno');
            if (formCerrar) {
                formCerrar.addEventListener('submit', function(e) {
                    e.preventDefault();
                    abrirModalConfirmarCerrarTurno(formCerrar);
                });
            }

            window.addEventListener('resize', function() {
                const contenedor = document.getElementById('contenedorModales');
                if (!contenedor) return;
                contenedor.querySelectorAll('.ventana-modal').forEach(ventana => {
                    const anchoRef = parseInt(ventana.getAttribute('data-ancho-base') || '760', 10);
                    const altoRef = parseInt(ventana.getAttribute('data-alto-base') || '600', 10);
                    const anchoReal = Math.min(anchoRef, Math.max(280, window.innerWidth - 24));
                    const altoReal = Math.min(altoRef, Math.max(200, window.innerHeight - 24));
                    const x = Math.max(12, Math.round((window.innerWidth - anchoReal) / 2));
                    const y = Math.max(12, Math.round((window.innerHeight - altoReal) / 2));
                    ventana.style.left = x + 'px';
                    ventana.style.top = y + 'px';
                });
            });
        });

        // Si PHP detecta que se acaba de cerrar un turno exitosamente, abre el modal del reporte en automático
        <?php if (!empty($id_turno_a_imprimir)): ?>
            document.addEventListener('DOMContentLoaded', function() {
                abrirModalReporteTurno(<?php echo (int)$id_turno_a_imprimir; ?>);
            });
        <?php endif; ?>

        function cambiarCaja(caja) {
            window.location.href = "turnos.php?numero_caja=" + caja;
        }

        function clearCurrencyInput(input) {
            let valSinComas = input.value.replace(/,/g, '');
            if (parseFloat(valSinComas) === 0 || input.value === '0.00') {
                input.value = '';
            }
        }

        function formatCurrencyInput(input) {
            let value = input.value.replace(/,/g, '');
            let num = parseFloat(value);
            if (isNaN(num) || input.value.trim() === '') {
                input.value = '0.00';
            } else {
                input.value = num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
        }

        function toggleDropdown(menuId, iconId) {
            const menu = document.getElementById(menuId);
            const icon = document.getElementById(iconId ? iconId : null);
            
            menu.classList.toggle('hidden');
            if (icon) {
                icon.classList.toggle('rotate-180');
            }
        }

        window.addEventListener('click', function(e) {
            const dropdown = document.getElementById('profile-dropdown');
            const button = dropdown ? dropdown.previousElementSibling : null;
            if (button && dropdown && !button.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.classList.add('hidden');
                const icon = document.getElementById('profile-chevron');
                if (icon) icon.classList.remove('rotate-180');
            }
        });

        (function() {
            const params = new URLSearchParams(window.location.search);
            const idPago = params.get('id_pago');
            const idEstancia = params.get('id_estancia');
            const seccion = document.getElementById('actividad-turno-actual');

            if (window.location.hash === '#actividad-turno-actual' && seccion) {
                seccion.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            let filaObjetivo = null;
            if (idPago) {
                const limpio = idPago.replace(/^(PAGSER|CHEOUT|CHEIN|CO|CI)[-_# ]*/i, '');
                filaObjetivo = document.getElementById('pago-' + limpio) || document.getElementById('pago-' + idPago);
            } else if (idEstancia) {
                filaObjetivo = document.querySelector('#actividad-turno-actual tbody tr[data-estancia="' + idEstancia + '"]');
            }

            if (filaObjetivo) {
                filaObjetivo.classList.add('bg-amber-50');
                filaObjetivo.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        })();
    </script>
</body>
</html>