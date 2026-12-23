<?php
session_start();
require_once __DIR__ . '/auth.php';
$id_usuario = $_SESSION['id_usr'];

header('Content-Type: application/json');
ob_start();
ini_set('display_errors', '0');

$respuestaOk = false;
$mensajeError = 'Error en el proceso';
$venta_id      = null;
$error_pid     = null;
$premio_entregado = null;

if (isset($_POST) && !empty($_POST)) {

    $fecha     = $_POST['fecha'];
    $cliente   = $_POST['cliente'];
    $fecha_ope = date("Y-m-d H:i:s");
    $id_p      = (array)($_POST['id_pro'] ?? []); // (array): count(null) es error fatal en PHP 8
    $cantidad  = $_POST['cantidad'];
    $precio    = $_POST['precio'];
    $total_pre = $_POST['total_pre'];
    $total     = $_POST['total1'];
    $id_vp     = $_POST['id_vp'];
    $es_empleado  = ($_POST['es_empleado'] ?? '0') === '1';
    // Consumo propio de los dueños: descuenta stock pero no es ingreso (ver inc/consumo_propio.php).
    require_once(__DIR__ . '/consumo_propio.php');
    $es_propio    = ($_POST['es_empleado'] ?? '0') === 'propio';
    $dueno        = $es_propio ? strtoupper(trim($_POST['dueno'] ?? '')) : '';
    if ($es_propio && (!puede_consumo_propio($id_usuario) || !array_key_exists($dueno, CONSUMO_PROPIO_DUENOS))) {
        ob_clean();
        echo json_encode(['respuesta' => false, 'mensaje' => !puede_consumo_propio($id_usuario)
            ? 'Tu usuario no puede registrar consumo propio.' : 'Selecciona el dueño que retira la mercadería.',
            'venta_id' => null, 'error_producto_id' => null]);
        exit;
    }
    if ($es_propio) $cliente = 'CONSUMO PROPIO - ' . $dueno;
    $id_empleado  = $es_empleado ? intval($_POST['id_empleado'] ?? 0) : 0;

    if (!empty($fecha) && !empty($id_p) && !empty($total_pre) && (!$es_empleado || $id_empleado > 0)) {

        $conn = (require __DIR__ . '/db_conn.php');
        $conn->set_charset('utf8');
        $conn->begin_transaction();

        try {
            // Canastas modificadas al vender (ver sql/add_canastas.sql): canasta_mods[i] es un JSON
            // {quita:[{id_item, cantidad}], agrega:[{id_vp, cantidad}]} por canasta. Se resuelve
            // contra la BD (no se confía en nombres ni precios del navegador).
            $mods_post = $_POST['canasta_mods'] ?? [];
            $mods = [];
            for ($i = 0; $i < count($id_p); $i++) {
                $raw = trim($mods_post[$i] ?? '');
                if ($raw === '') continue;
                $m = json_decode($raw, true);
                if (!is_array($m) || (empty($m['quita']) && empty($m['agrega']))) continue;
                $pid = intval($id_p[$i]);
                $rc  = $conn->query("SELECT nom_prod FROM productos WHERE id_producto = $pid AND es_canasta = 1");
                if (!$rc || !$rc->fetch_assoc()) throw new Exception("Se enviaron cambios de canasta para un producto que no es canasta (ID: $pid).");
                $lin = ['quita' => [], 'agrega' => []];
                foreach (($m['quita'] ?? []) as $q) {
                    $iid = intval($q['id_item'] ?? 0);
                    $qc  = round(floatval($q['cantidad'] ?? 0), 3);
                    if ($iid <= 0 || $qc <= 0) continue;
                    $ri = $conn->query("SELECT ci.id_producto, ci.id_vp, ci.cantidad, vp.cantidad_vp, vp.precio_vp
                                        FROM canasta_items ci JOIN variante_p vp ON vp.id_vp = ci.id_vp
                                        WHERE ci.id_item = $iid AND ci.id_canasta = $pid");
                    $it = $ri ? $ri->fetch_assoc() : null;
                    if (!$it) throw new Exception('Uno de los productos quitados ya no pertenece a la canasta. Vuelve a abrir la canasta.');
                    $qc = min($qc, floatval($it['cantidad']));
                    $lin['quita'][] = ['id_producto' => intval($it['id_producto']), 'id_vp' => intval($it['id_vp']), 'cantidad' => $qc,
                                       'base' => $qc * (floatval($it['cantidad_vp']) ?: 1), 'precio' => floatval($it['precio_vp'])];
                }
                foreach (($m['agrega'] ?? []) as $a) {
                    $ivp = intval($a['id_vp'] ?? 0);
                    $ac  = round(floatval($a['cantidad'] ?? 0), 3);
                    if ($ivp <= 0 || $ac <= 0) continue;
                    $rv = $conn->query("SELECT vp.producto_vp, vp.cantidad_vp, vp.precio_vp, p.es_canasta
                                        FROM variante_p vp JOIN productos p ON p.id_producto = vp.producto_vp
                                        WHERE vp.id_vp = $ivp");
                    $vp = $rv ? $rv->fetch_assoc() : null;
                    if (!$vp || $vp['es_canasta'] == 1) throw new Exception('Uno de los productos agregados a la canasta no es válido.');
                    $lin['agrega'][] = ['id_producto' => intval($vp['producto_vp']), 'id_vp' => $ivp, 'cantidad' => $ac,
                                        'base' => $ac * (floatval($vp['cantidad_vp']) ?: 1), 'precio' => floatval($vp['precio_vp'])];
                }
                if ($lin['quita'] || $lin['agrega']) $mods[$i] = $lin;
            }

            // PRE-VALIDACIÓN: bloquear filas y verificar stock antes de tocar nada.
            // Se suma lo que pide cada producto en toda la venta (líneas + lo agregado a canastas).
            $demanda = [];
            for ($i = 0; $i < count($id_p); $i++) {
                $pid  = intval($id_p[$i]);
                $cant = floatval($cantidad[$i]);
                if ($cant <= 0) continue;
                $demanda[$pid] = ($demanda[$pid] ?? 0) + $cant;
                foreach (($mods[$i]['agrega'] ?? []) as $a) {
                    $demanda[$a['id_producto']] = ($demanda[$a['id_producto']] ?? 0) + $a['base'] * $cant;
                }
            }
            foreach ($demanda as $pid => $cant) {
                $cant = round($cant, 3);
                $r   = $conn->query("SELECT stockp, nom_prod FROM productos WHERE id_producto = $pid FOR UPDATE");
                $row = $r ? $r->fetch_assoc() : null;
                if (!$row || floatval($row['stockp']) < $cant) {
                    $nombre    = $row['nom_prod'] ?? "ID: $pid";
                    $error_pid = $pid;
                    throw new Exception("Stock insuficiente: \"$nombre\". Disponible: " . floatval($row['stockp'] ?? 0) . ", solicitado: $cant.");
                }
            }

            // Normalizar nombre: sin espacios extra, todo en mayúsculas
            require_once(__DIR__ . '/cliente_helper.php');
            $cliente = strtoupper(texto_limpio($cliente)); // sin < > " (XSS)
            $cliente_safe = $conn->real_escape_string($cliente);
            require_once(__DIR__ . '/cliente_helper.php');

            // DNI opcional (no aplica a ventas a empleados). Solo se acepta si tiene 8 dígitos.
            $dni = ($es_empleado || $es_propio) ? '' : preg_replace('/\D+/', '', $_POST['dni_cliente'] ?? '');
            if (strlen($dni) !== 8) $dni = '';
            $dni_safe = $conn->real_escape_string($dni);
            $id_elegido = ($es_empleado || $es_propio) ? 0 : intval($_POST['cliente_id'] ?? 0);

            $id_cliente = null;
            // a) cliente elegido explícitamente (del desplegable o vinculado por DNI)
            if ($id_elegido > 0) {
                $rc = $conn->query("SELECT id_cliente FROM clientes WHERE id_cliente = $id_elegido LIMIT 1");
                if ($rc && $rc->fetch_assoc()) $id_cliente = cliente_resolver_fusion($conn, $id_elegido);
            }
            // b) si no, por DNI (si ya hay un cliente con ese documento, es ese)
            if (!$id_cliente && $dni !== '') {
                $rc = $conn->query("SELECT id_cliente FROM clientes WHERE doc_identidad = '$dni_safe' LIMIT 1");
                $cl = $rc ? $rc->fetch_assoc() : null;
                if ($cl) $id_cliente = cliente_resolver_fusion($conn, $cl['id_cliente']);
            }
            // c) si no, por nombre exacto (comportamiento de siempre)
            if (!$id_cliente) {
                $rc = $conn->query("SELECT id_cliente FROM clientes WHERE UPPER(TRIM(cliente)) = UPPER('$cliente_safe') LIMIT 1");
                $cl = $rc ? $rc->fetch_assoc() : null;
                if ($cl) {
                    $id_cliente = cliente_resolver_fusion($conn, $cl['id_cliente']);
                } else {
                    $doc_col = $dni !== '' ? ", doc_identidad" : "";
                    $doc_val = $dni !== '' ? ", '$dni_safe'" : "";
                    $conn->query("INSERT INTO clientes (cliente, estado$doc_col) VALUES ('$cliente_safe', '1'$doc_val)");
                    $id_cliente = $conn->insert_id;
                }
            }
            // Si se ingresó DNI y este cliente aún no tiene documento, se le guarda (sin pisar uno existente).
            if ($dni !== '') {
                $conn->query("UPDATE clientes SET doc_identidad = '$dni_safe' WHERE id_cliente = " . intval($id_cliente) . " AND (doc_identidad IS NULL OR TRIM(doc_identidad) IN ('', '-'))");
                // Corrección explícita: la persona eligió un cliente cuyo DNI estaba mal digitado.
                // Solo si ningún otro cliente ya tiene ese DNI.
                if (intval($_POST['corregir_dni'] ?? 0) === 1 && $id_elegido > 0 && cliente_resolver_fusion($conn, $id_elegido) == $id_cliente) {
                    $rd = $conn->query("SELECT 1 FROM clientes WHERE doc_identidad = '$dni_safe' AND id_cliente != " . intval($id_cliente) . " LIMIT 1");
                    if ($rd && !$rd->fetch_assoc()) {
                        $conn->query("UPDATE clientes SET doc_identidad = '$dni_safe' WHERE id_cliente = " . intval($id_cliente));
                    }
                }
                // Actualizar el nombre al nombre completo de Migo: solo si lo pidió la persona, el cliente
                // fue elegido explícitamente y su documento coincide con el DNI ingresado.
                if (intval($_POST['actualizar_nombre'] ?? 0) === 1 && $id_elegido > 0 && $cliente !== '') {
                    $rn = $conn->query("SELECT cliente, doc_identidad FROM clientes WHERE id_cliente = " . intval($id_cliente));
                    $cn = $rn ? $rn->fetch_assoc() : null;
                    if ($cn && trim($cn['doc_identidad']) === $dni && $cn['cliente'] !== $cliente) {
                        $conn->query("UPDATE clientes SET cliente = '$cliente_safe' WHERE id_cliente = " . intval($id_cliente));
                        $log_ant = $conn->real_escape_string(json_encode(['cliente' => $cn['cliente']], JSON_UNESCAPED_UNICODE));
                        $log_nue = $conn->real_escape_string(json_encode(['cliente' => $cliente], JSON_UNESCAPED_UNICODE));
                        $log_ip  = $conn->real_escape_string($_SERVER['REMOTE_ADDR'] ?? '');
                        try {
                            $conn->query("INSERT INTO log_ediciones (tabla_afectada, id_registro, accion, usuario_id, fecha_edicion, datos_anteriores, datos_nuevos, ip_usuario, observaciones)
                                          VALUES ('clientes', " . intval($id_cliente) . ", 'EDIT', " . intval($id_usuario) . ", NOW(), '$log_ant', '$log_nue', '$log_ip', 'Nombre actualizado por DNI (Migo) al registrar venta')");
                        } catch (Throwable $e) { /* auditoría opcional */ }
                    }
                }
            }

            // Insertar venta
            $fecha_safe = $conn->real_escape_string($fecha);
            $total_safe = floatval($total);
            $id_empleado_sql = $id_empleado > 0 ? $id_empleado : 'NULL';
            $propio_sql = $es_propio ? "'" . $conn->real_escape_string($dueno) . "'" : 'NULL';
            $conn->query("INSERT INTO ventas (fecha, fecha_ope, total, cliente, usuario, estado, id_empleado, consumo_propio) VALUES ('$fecha_safe', '$fecha_ope', $total_safe, $id_cliente, $id_usuario, '0', $id_empleado_sql, $propio_sql)");
            $venta_id = $conn->insert_id;
            if (!$venta_id) throw new Exception("No se pudo crear la venta");

            // Detalle + movimiento de stock
            for ($i = 0; $i < count($id_p); $i++) {
                $pid    = intval($id_p[$i]);
                $cant   = floatval($cantidad[$i]);
                $prec   = floatval($precio[$i]);
                $tot    = floatval($total_pre[$i]);
                $ivp    = intval($id_vp[$i]);
                $motivo = $conn->real_escape_string('v-' . $venta_id);

                // Detalle venta
                $conn->query("INSERT INTO detalle_ventas (venta, producto, id_vp, cantidad, precio, total, estado)
                              VALUES ($venta_id, $pid, $ivp, $cant, $prec, $tot, '0')");
                $id_detalle = $conn->insert_id;

                // Descontar stock atómicamente y leer resultado
                $conn->query("UPDATE productos SET stockp = ROUND(stockp - $cant, 3) WHERE id_producto = $pid");
                $rs       = $conn->query("SELECT stockp FROM productos WHERE id_producto = $pid");
                $stocktot = round(floatval($rs->fetch_assoc()['stockp']), 3);

                // Registrar movimiento
                $conn->query("INSERT INTO stock (producto, egreso, motivo, stock, fv, stockt, fecha, estado)
                              VALUES ($pid, $cant, '$motivo', $stocktot, '', $stocktot, '$fecha_safe', '0')");

                // Cambios a la canasta: lo quitado vuelve al stock (ingreso) y lo agregado se
                // descuenta (egreso), con el mismo motivo 'v-<id>' para que borrar_venta.php los revierta.
                if (isset($mods[$i]) && $cant > 0) {
                    foreach (['quita' => 1, 'agrega' => -1] as $tipo => $signo) {
                        foreach ($mods[$i][$tipo] as $mc) {
                            $mpid  = $mc['id_producto'];
                            $delta = round($signo * $mc['base'] * $cant, 3);
                            $col   = $signo > 0 ? 'ingreso' : 'egreso';
                            $abs   = abs($delta);
                            $conn->query("UPDATE productos SET stockp = ROUND(stockp + ($delta), 3) WHERE id_producto = $mpid");
                            $rs2 = $conn->query("SELECT stockp FROM productos WHERE id_producto = $mpid");
                            $st2 = round(floatval($rs2->fetch_assoc()['stockp']), 3);
                            $conn->query("INSERT INTO stock (producto, $col, motivo, stock, fv, stockt, fecha, estado)
                                          VALUES ($mpid, $abs, '$motivo', $st2, '', $st2, '$fecha_safe', '0')");
                            $conn->query("INSERT INTO detalle_venta_canasta (id_venta, id_detalle, id_canasta, tipo, id_producto, id_vp, cantidad, precio)
                                          VALUES ($venta_id, $id_detalle, $pid, '$tipo', $mpid, {$mc['id_vp']}, {$mc['cantidad']}, {$mc['precio']})");
                        }
                    }
                }
            }

            // Consumo de abarrotes de un empleado: se registra como movimiento pendiente
            // para que se descuente automáticamente de las próximas planillas que se
            // generen (ver inc/registrar_planilla_periodo.php), en la cantidad de cuotas
            // indicada (por defecto 1, en partes iguales). No se cobra en caja.
            if ($id_empleado > 0) {
                $cuotas = intval($_POST['cuotas'] ?? 1);
                if ($cuotas < 1) $cuotas = 1;
                if ($cuotas > 24) $cuotas = 24;

                $conn->query("INSERT INTO movimientos_empleado (id_empleado, tipo, fecha, importe, descripcion, usuario, id_venta, partes)
                              VALUES ($id_empleado, 'abarrotes', '$fecha_safe', $total_safe, 'Consumo abarrotes - venta #$venta_id', $id_usuario, $venta_id, $cuotas)");
                $id_movimiento = $conn->insert_id;

                // Reparte el total en cuotas iguales; la última absorbe el redondeo para
                // que la suma exacta siempre coincida con el total de la venta.
                $base = floor(($total_safe / $cuotas) * 100) / 100;
                $acumulado = 0;
                for ($i = 1; $i < $cuotas; $i++) {
                    $conn->query("INSERT INTO movimiento_cuotas (id_movimiento, numero_cuota, monto) VALUES ($id_movimiento, $i, $base)");
                    $acumulado += $base;
                }
                $ultimo_monto = round($total_safe - $acumulado, 2);
                $conn->query("INSERT INTO movimiento_cuotas (id_movimiento, numero_cuota, monto) VALUES ($id_movimiento, $cuotas, $ultimo_monto)");
            }

            // Congela el costo de cada línea (utilidad estable aunque el costo cambie después)
            require_once __DIR__ . '/precio_historial.php';
            costo_snapshot_venta($conn, $venta_id);
            // Premio TOP 50 pendiente (premios.php): se entrega en esta compra y descuenta su stock.
            if (!$es_empleado && !$es_propio) {
                $conn->query("SAVEPOINT premio");
                try {
                    require_once(__DIR__ . '/premios_helper.php');
                    $premio_entregado = premio_entregar_en_venta($conn, $venta_id, $id_cliente, $fecha_safe);
                } catch (Throwable $e) {
                    // Cualquier falla del premio no debe tumbar la venta: se deshace solo lo del premio.
                    try { $conn->query("ROLLBACK TO SAVEPOINT premio"); } catch (Throwable $e2) {}
                }
            }

            $conn->commit();
            $respuestaOk = true;
            $mensajeError = 'entro';

        } catch (Exception $e) {
            $conn->rollback();
            $respuestaOk = false;
            $mensajeError = $e->getMessage();
            $venta_id     = null;
        }

        $conn->close();
    }
}

ob_clean();
echo json_encode(['respuesta' => $respuestaOk, 'mensaje' => $mensajeError, 'venta_id' => $venta_id, 'error_producto_id' => $error_pid, 'premio' => $premio_entregado]);
