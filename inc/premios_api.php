<?php
// API de premios TOP 50 (premios.php). Solo administradores.
//   POST accion=guardar_tipo id_tipo, items (JSON [{id_vp, cantidad}])
//   POST accion=ajuste       id_cliente, valor ('incluir' | 'excluir' | 'limpiar')
//   POST accion=premio1      id_cliente, valor (1 | 0)
//   POST accion=asignar      desde, hasta, [id_cliente]  -> descuenta stock
//   POST accion=anular       id_asig                     -> devuelve stock (si aún no se entregó)
require_once __DIR__ . '/csrf.php'; // CSRF: rechaza origen ajeno
session_start();
header('Content-Type: application/json');
ob_start();
ini_set('display_errors', '0');

function responder($ok, $mensaje, $extra = []) {
    ob_clean();
    echo json_encode(array_merge(['respuesta' => $ok, 'mensaje' => $mensaje], $extra));
    exit;
}

if (empty($_SESSION['ingress'])) responder(false, 'Sin sesión. Vuelve a iniciar sesión.');
if (($_SESSION['type'] ?? '') !== 'admin') responder(false, 'Solo un administrador puede gestionar los premios.');

require_once __DIR__ . '/premios_helper.php';
$conn = (require __DIR__ . '/db_conn.php');
$conn->set_charset('utf8');
if (!premios_migrado($conn)) responder(false, 'Falta ejecutar sql/add_premios.sql en la base de datos.');

$id_usuario = intval($_SESSION['id_usr'] ?? 0);
$accion     = $_POST['accion'] ?? '';
$camp       = $conn->real_escape_string(PREMIOS_CAMPANIA);
$id_cliente = intval($_POST['id_cliente'] ?? 0);

function mover_stock_premio($conn, $pid, $delta, $motivo) {
    $pid = intval($pid); $delta = round(floatval($delta), 3);
    if ($pid <= 0 || $delta == 0) return;
    $conn->query("UPDATE productos SET stockp = ROUND(stockp + ($delta), 3) WHERE id_producto = $pid");
    $rs  = $conn->query("SELECT stockp FROM productos WHERE id_producto = $pid");
    $st  = round(floatval($rs->fetch_assoc()['stockp']), 3);
    $mot = $conn->real_escape_string($motivo);
    $col = $delta > 0 ? 'ingreso' : 'egreso';
    $abs = abs($delta);
    $hoy = date('Y-m-d');
    $conn->query("INSERT INTO stock (producto, $col, motivo, stock, fv, stockt, fecha, estado)
                  VALUES ($pid, $abs, '$mot', $st, '', $st, '$hoy', '0')");
}

function asignado($conn, $camp, $id_cliente) {
    $r = $conn->query("SELECT id_asig FROM premio_asignaciones WHERE campania = '$camp' AND id_cliente = $id_cliente");
    return $r && $r->fetch_assoc();
}

function fecha_ok($s, $def) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : $def; }

switch ($accion) {

case 'guardar_tipo':
    $id_tipo = intval($_POST['id_tipo'] ?? 0);
    $items = json_decode($_POST['items'] ?? '[]', true);
    if (!in_array($id_tipo, [1, 2], true) || !is_array($items)) responder(false, 'Datos inválidos.');
    $limpios = [];
    foreach ($items as $it) {
        $ivp = intval($it['id_vp'] ?? 0); $c = round(floatval($it['cantidad'] ?? 0), 3);
        if ($ivp <= 0 || $c <= 0) continue;
        $rv = $conn->query("SELECT vp.producto_vp, p.es_canasta FROM variante_p vp JOIN productos p ON p.id_producto = vp.producto_vp WHERE vp.id_vp = $ivp");
        $vp = $rv ? $rv->fetch_assoc() : null;
        if (!$vp) responder(false, 'Uno de los productos ya no existe.');
        $limpios[$ivp] = [intval($vp['producto_vp']), ($limpios[$ivp][1] ?? 0) + $c];
    }
    if (!$limpios) responder(false, 'Agrega al menos un producto al premio.');
    $conn->begin_transaction();
    $conn->query("DELETE FROM premio_items WHERE id_tipo = $id_tipo");
    foreach ($limpios as $ivp => $x) {
        $conn->query("INSERT INTO premio_items (id_tipo, id_producto, id_vp, cantidad) VALUES ($id_tipo, {$x[0]}, $ivp, {$x[1]})");
    }
    $conn->commit();
    responder(true, 'Premio guardado. Los premios ya asignados no cambian.');

case 'ajuste':
    $valor = $_POST['valor'] ?? '';
    if ($id_cliente <= 0 || !in_array($valor, ['incluir', 'excluir', 'limpiar'], true)) responder(false, 'Datos inválidos.');
    if ($valor === 'excluir' && asignado($conn, $camp, $id_cliente)) responder(false, 'Este cliente ya tiene el premio asignado. Anula la asignación primero.');
    $acc = $valor === 'limpiar' ? 'NULL' : "'$valor'";
    $p1  = $valor === 'excluir' ? ', premio1 = 0' : '';
    $conn->query("INSERT INTO premio_ajustes (campania, id_cliente, accion) VALUES ('$camp', $id_cliente, $acc)
                  ON DUPLICATE KEY UPDATE accion = $acc $p1");
    responder(true, 'ok');

case 'premio1':
    $valor = intval($_POST['valor'] ?? 0) === 1 ? 1 : 0;
    if ($id_cliente <= 0) responder(false, 'Datos inválidos.');
    if (asignado($conn, $camp, $id_cliente)) responder(false, 'Este cliente ya tiene el premio asignado. Anúlalo para cambiarlo.');
    if ($valor === 1) {
        $tipos = premios_tipos($conn);
        $cupos = $tipos[1]['cupos'] ?? 10;
        $r = $conn->query("SELECT
                (SELECT COUNT(*) FROM premio_asignaciones WHERE campania = '$camp' AND id_tipo = 1) +
                (SELECT COUNT(*) FROM premio_ajustes a WHERE a.campania = '$camp' AND a.premio1 = 1 AND IFNULL(a.accion, '') != 'excluir'
                    AND NOT EXISTS (SELECT 1 FROM premio_asignaciones s WHERE s.campania = a.campania AND s.id_cliente = a.id_cliente)) AS n");
        $n = $r ? intval($r->fetch_assoc()['n']) : 0;
        if ($n >= $cupos) responder(false, "Ya elegiste los $cupos clientes del Premio 1. Quita a alguno primero.");
    }
    $conn->query("INSERT INTO premio_ajustes (campania, id_cliente, premio1) VALUES ('$camp', $id_cliente, $valor)
                  ON DUPLICATE KEY UPDATE premio1 = $valor");
    responder(true, 'ok');

case 'asignar':
    $desde = fecha_ok($_POST['desde'] ?? '', date('Y-01-01'));
    $hasta = fecha_ok($_POST['hasta'] ?? '', date('Y-m-d'));
    $tipos = premios_tipos($conn);
    $rk = premios_ranking($conn, $desde, $hasta);

    // Cupos: lo ya asignado + lo que se va a asignar no puede pasar de 10 / 40.
    $usados = [1 => 0, 2 => 0];
    foreach ($rk['top'] as $t) $usados[$t['tipo']]++;
    foreach ([1, 2] as $tp) {
        if ($usados[$tp] > ($tipos[$tp]['cupos'] ?? 0)) {
            responder(false, 'Hay ' . $usados[$tp] . ' clientes con el ' . $tipos[$tp]['nombre'] . ' y el máximo es ' . $tipos[$tp]['cupos'] . '.');
        }
    }

    $pend = array_values(array_filter($rk['top'], function ($t) use ($id_cliente) {
        return !$t['asig'] && ($id_cliente <= 0 || $t['id_cliente'] === $id_cliente);
    }));
    if (!$pend) responder(false, $id_cliente > 0 ? 'Ese cliente no está en el TOP 50 o ya tiene su premio.' : 'No hay premios pendientes de asignar.');
    foreach ($pend as $t) {
        if (empty($tipos[$t['tipo']]['items'])) responder(false, 'Primero arma el ' . $tipos[$t['tipo']]['nombre'] . ' (qué productos lleva).');
    }

    $conn->begin_transaction();
    try {
        // Stock: se suma lo que piden todos los premios y se verifica con las filas bloqueadas.
        $demanda = [];
        foreach ($pend as $t) foreach ($tipos[$t['tipo']]['items'] as $it) {
            $demanda[$it['id_producto']] = ($demanda[$it['id_producto']] ?? 0) + $it['base'];
        }
        foreach ($demanda as $pid => $cant) {
            $r = $conn->query("SELECT stockp, nom_prod FROM productos WHERE id_producto = $pid FOR UPDATE");
            $row = $r ? $r->fetch_assoc() : null;
            if (!$row || floatval($row['stockp']) + 1e-9 < $cant) {
                throw new Exception('Stock insuficiente de "' . ($row['nom_prod'] ?? "ID $pid") . '": hay ' . floatval($row['stockp'] ?? 0) . ' y se necesitan ' . round($cant, 3) . '.');
            }
        }
        $ahora = date('Y-m-d H:i:s');
        foreach ($pend as $t) {
            $items = $tipos[$t['tipo']]['items'];
            $json = $conn->real_escape_string(json_encode(array_map(function ($it) {
                return ['id_producto' => $it['id_producto'], 'id_vp' => $it['id_vp'], 'cantidad' => $it['cantidad'],
                        'base' => $it['base'], 'nombre' => $it['nombre'], 'variante' => $it['variante']];
            }, $items), JSON_UNESCAPED_UNICODE));
            $ok = $conn->query("INSERT INTO premio_asignaciones (campania, id_cliente, id_tipo, posicion, compras, items, fecha, usuario)
                                VALUES ('$camp', {$t['id_cliente']}, {$t['tipo']}, {$t['posicion']}, " . round($t['monto'], 2) . ", '$json', '$ahora', $id_usuario)");
            if (!$ok) throw new Exception('No se pudo asignar el premio a ' . $t['cliente'] . '.');
            $id_asig = $conn->insert_id;
            foreach ($items as $it) mover_stock_premio($conn, $it['id_producto'], -$it['base'], 'PREMIO-' . $id_asig);
        }
        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        responder(false, $e->getMessage());
    }
    responder(true, count($pend) . ' premio(s) asignado(s). El stock ya se descontó; el mensaje saldrá en el próximo ticket de cada cliente.');

case 'anular':
    $id_asig = intval($_POST['id_asig'] ?? 0);
    $conn->begin_transaction();
    $r = $conn->query("SELECT * FROM premio_asignaciones WHERE id_asig = $id_asig FOR UPDATE");
    $a = $r ? $r->fetch_assoc() : null;
    if (!$a) { $conn->rollback(); responder(false, 'La asignación no existe.'); }
    if ($a['id_venta_entrega']) { $conn->rollback(); responder(false, 'Este premio ya salió en el ticket v-' . $a['id_venta_entrega'] . ': no se puede anular.'); }
    foreach ((json_decode($a['items'], true) ?: []) as $it) {
        mover_stock_premio($conn, $it['id_producto'], $it['base'], 'PREMIO-ANUL-' . $id_asig);
    }
    $conn->query("DELETE FROM premio_asignaciones WHERE id_asig = $id_asig");
    $conn->commit();
    responder(true, 'Asignación anulada; los productos volvieron al stock.');
}

responder(false, 'Acción no válida.');
