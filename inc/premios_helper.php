<?php
// Premios TOP 50 (ver sql/add_premios.sql). Lo usan premios.php, inc/premios_api.php y recibo.php.

const PREMIOS_CAMPANIA = 'FIN 2026';   // cambiar para una nueva campaña: cada cliente recibe un premio por campaña
const PREMIOS_TOP      = 50;

function premios_migrado($conn) {
    try {
        $r = $conn->query("SHOW TABLES LIKE 'premio_asignaciones'");
        return $r && $r->num_rows > 0;
    } catch (Throwable $e) { return false; }
}

/** Tipos de premio con sus productos: [id_tipo => ['nombre', 'cupos', 'items' => [...]]]. */
function premios_tipos($conn) {
    $tipos = [];
    $r = $conn->query("SELECT id_tipo, nombre, cupos FROM premio_tipos ORDER BY id_tipo");
    while ($r && $t = $r->fetch_assoc()) {
        $tipos[(int)$t['id_tipo']] = ['nombre' => $t['nombre'], 'cupos' => (int)$t['cupos'], 'items' => []];
    }
    $r = $conn->query("SELECT pi.id_tipo, pi.id_producto, pi.id_vp, pi.cantidad, p.nom_prod, p.stockp,
                              v.variante, vp.cantidad_vp, vp.precio_vp, vp.precioc_vp
                       FROM premio_items pi
                       JOIN productos p ON p.id_producto = pi.id_producto
                       JOIN variante_p vp ON vp.id_vp = pi.id_vp
                       LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
                       ORDER BY pi.id_item");
    while ($r && $it = $r->fetch_assoc()) {
        $t = (int)$it['id_tipo'];
        if (!isset($tipos[$t])) continue;
        $cvp = floatval($it['cantidad_vp']) ?: 1;
        $tipos[$t]['items'][] = [
            'id_producto' => (int)$it['id_producto'],
            'id_vp'       => (int)$it['id_vp'],
            'cantidad'    => floatval($it['cantidad']),
            'base'        => floatval($it['cantidad']) * $cvp,   // unidades de stock por premio
            'nombre'      => $it['nom_prod'],
            'variante'    => $it['variante'],
            'cantidad_vp' => floatval($it['cantidad_vp']),
            'precio_vp'   => floatval($it['precio_vp']),
            'precioc_vp'  => floatval($it['precioc_vp']),
            'stock'       => floatval($it['stockp']),
        ];
    }
    return $tipos;
}

/**
 * Ranking TOP 50 por compras en el periodo. Siempre entran los ya asignados y los incluidos a
 * mano; los excluidos no entran (así sube el siguiente). Excluye ventas anuladas, consumo propio,
 * consumos de empleados y "FACTURA MANUAL".
 * Devuelve ['top' => [...], 'siguientes' => [...], 'excluidos' => [...]].
 */
function premios_ranking($conn, $desde, $hasta) {
    $camp = $conn->real_escape_string(PREMIOS_CAMPANIA);
    $d = $conn->real_escape_string($desde);
    $h = $conn->real_escape_string($hasta);

    $compras = []; // id_cliente => [monto, n]
    $r = $conn->query("SELECT v.cliente, SUM(dv.total) AS monto, COUNT(DISTINCT v.id_venta) AS n
                       FROM ventas v
                       JOIN detalle_ventas dv ON dv.venta = v.id_venta
                       JOIN clientes c ON c.id_cliente = v.cliente
                       WHERE v.estado != '2' AND v.consumo_propio IS NULL AND v.id_empleado IS NULL
                         AND v.fecha >= '$d' AND v.fecha <= '$h'
                         AND TRIM(c.cliente) != '' AND UPPER(TRIM(c.cliente)) != 'FACTURA MANUAL'
                       GROUP BY v.cliente");
    while ($r && $x = $r->fetch_assoc()) $compras[(int)$x['cliente']] = [floatval($x['monto']), (int)$x['n']];

    $ajustes = [];
    $r = $conn->query("SELECT id_cliente, accion, premio1 FROM premio_ajustes WHERE campania = '$camp'");
    while ($r && $x = $r->fetch_assoc()) $ajustes[(int)$x['id_cliente']] = $x;

    $asig = [];
    $r = $conn->query("SELECT * FROM premio_asignaciones WHERE campania = '$camp'");
    while ($r && $x = $r->fetch_assoc()) $asig[(int)$x['id_cliente']] = $x;

    // 1) fijos: asignados + incluidos a mano; 2) se completa con el ranking automático
    $sel = [];
    foreach ($asig as $id => $_) $sel[$id] = true;
    foreach ($ajustes as $id => $a) if ($a['accion'] === 'incluir') $sel[$id] = true;
    arsort_compras($compras);
    $siguientes = [];
    foreach ($compras as $id => $c) {
        if (isset($sel[$id]) || (($ajustes[$id]['accion'] ?? '') === 'excluir')) continue;
        if (count($sel) < PREMIOS_TOP) $sel[$id] = true;
        elseif (count($siguientes) < 10) $siguientes[] = $id;
        else break;
    }

    $ids = array_unique(array_merge(array_keys($sel), $siguientes, array_keys(array_filter($ajustes, function ($a) { return $a['accion'] === 'excluir'; }))));
    $nombres = [];
    if ($ids) {
        $r = $conn->query("SELECT id_cliente, cliente, doc_identidad FROM clientes WHERE id_cliente IN (" . implode(',', array_map('intval', $ids)) . ")");
        while ($r && $x = $r->fetch_assoc()) $nombres[(int)$x['id_cliente']] = $x;
    }
    $fila = function ($id) use ($compras, $ajustes, $asig, $nombres) {
        return [
            'id_cliente' => $id,
            'cliente'    => $nombres[$id]['cliente'] ?? ('CLIENTE #' . $id),
            'doc'        => $nombres[$id]['doc_identidad'] ?? '',
            'monto'      => $compras[$id][0] ?? 0,
            'n'          => $compras[$id][1] ?? 0,
            'incluido'   => ($ajustes[$id]['accion'] ?? '') === 'incluir',
            'premio1'    => !empty($ajustes[$id]['premio1']),
            'asig'       => $asig[$id] ?? null,
        ];
    };

    $top = array_map($fila, array_keys($sel));
    usort($top, function ($a, $b) { return $b['monto'] <=> $a['monto']; });
    foreach ($top as $i => &$t) {
        $t['posicion'] = $i + 1;
        // Premio que le toca: el asignado, o el elegido (Premio 1) / por defecto Premio 2
        $t['tipo'] = $t['asig'] ? (int)$t['asig']['id_tipo'] : ($t['premio1'] ? 1 : 2);
    }
    unset($t);
    $excl = [];
    foreach ($ajustes as $id => $a) if ($a['accion'] === 'excluir') $excl[] = $fila($id);

    return ['top' => $top, 'siguientes' => array_map($fila, $siguientes), 'excluidos' => $excl];
}

function arsort_compras(&$compras) {
    uasort($compras, function ($a, $b) { return $b[0] <=> $a[0]; });
}

/** Texto del producto para el ticket: "1 x PANETON GLORIA (CAJA)". */
function premio_item_texto($it) {
    return floatval($it['cantidad']) . ' x ' . $it['nombre'] . ($it['variante'] ? ' (' . $it['variante'] . ')' : '');
}

/**
 * Entrega el premio pendiente del cliente en esta venta (se llama desde inc/registrar_venta.php,
 * dentro de su transacción). Descuenta el stock del premio con el motivo de la venta ('v-<id>'),
 * así anular la venta lo devuelve (inc/borrar_venta.php) y el premio vuelve a quedar pendiente.
 * Si no hay stock suficiente no entrega nada (la venta sigue normal y el premio queda pendiente).
 * Devuelve el nombre del premio entregado o null.
 */
function premio_entregar_en_venta($conn, $venta_id, $id_cliente, $fecha) {
    $venta_id = intval($venta_id); $id_cliente = intval($id_cliente);
    if ($venta_id <= 0 || $id_cliente <= 0 || !premios_migrado($conn)) return null;
    $camp = $conn->real_escape_string(PREMIOS_CAMPANIA);
    $r = $conn->query("SELECT id_asig, id_tipo FROM premio_asignaciones
                       WHERE campania = '$camp' AND id_cliente = $id_cliente AND id_venta_entrega IS NULL FOR UPDATE");
    $a = $r ? $r->fetch_assoc() : null;
    if (!$a) return null;
    $tipos = premios_tipos($conn);
    $tipo = $tipos[(int)$a['id_tipo']] ?? null;
    if (!$tipo || !$tipo['items']) return null;

    $demanda = [];
    foreach ($tipo['items'] as $it) $demanda[$it['id_producto']] = ($demanda[$it['id_producto']] ?? 0) + $it['base'];
    foreach ($demanda as $pid => $cant) {
        $rs = $conn->query("SELECT stockp FROM productos WHERE id_producto = " . intval($pid) . " FOR UPDATE");
        $st = $rs ? $rs->fetch_assoc() : null;
        if (!$st || floatval($st['stockp']) + 1e-9 < $cant) return null;
    }
    $motivo = $conn->real_escape_string('v-' . $venta_id);
    $fecha  = $conn->real_escape_string($fecha);
    foreach ($tipo['items'] as $it) {
        $pid = intval($it['id_producto']); $cant = round($it['base'], 3);
        $conn->query("UPDATE productos SET stockp = ROUND(stockp - $cant, 3) WHERE id_producto = $pid");
        $rs = $conn->query("SELECT stockp FROM productos WHERE id_producto = $pid");
        $st = round(floatval($rs->fetch_assoc()['stockp']), 3);
        $conn->query("INSERT INTO stock (producto, egreso, motivo, stock, fv, stockt, fecha, estado)
                      VALUES ($pid, $cant, '$motivo', $st, '', $st, '$fecha', '0')");
    }
    $json = $conn->real_escape_string(json_encode(array_map(function ($it) {
        return ['id_producto' => $it['id_producto'], 'id_vp' => $it['id_vp'], 'cantidad' => $it['cantidad'],
                'base' => $it['base'], 'nombre' => $it['nombre'], 'variante' => $it['variante']];
    }, $tipo['items']), JSON_UNESCAPED_UNICODE));
    $conn->query("UPDATE premio_asignaciones SET id_venta_entrega = $venta_id, fecha_entrega = NOW(), items = '$json'
                  WHERE id_asig = " . intval($a['id_asig']));
    return $tipo['nombre'];
}

/** Al anular una venta: el premio que se entregó en ella vuelve a quedar pendiente (su stock ya lo devuelve la anulación). */
function premio_liberar_de_venta($conn, $venta_id) {
    $venta_id = intval($venta_id);
    if ($venta_id <= 0 || !premios_migrado($conn)) return;
    $conn->query("UPDATE premio_asignaciones SET id_venta_entrega = NULL, fecha_entrega = NULL, items = '[]' WHERE id_venta_entrega = $venta_id");
}
