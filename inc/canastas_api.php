<?php
require_once __DIR__ . '/csrf.php'; // CSRF: rechaza origen ajeno
// API de canastas (ver sql/add_canastas.sql y canastas.php).
//   POST accion=guardar   id, nombre, precio, categoria, items (JSON [{id_vp, cantidad}])
//   POST accion=armar     id, cantidad   -> descuenta productos, suma canastas
//   POST accion=desarmar  id, cantidad   -> devuelve productos, resta canastas
//   POST accion=estado    id, estado ('1'|'0')
//   GET  accion=detalle   id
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

$id_usuario = intval($_SESSION['id_usr'] ?? 0);
$es_admin   = ($_SESSION['type'] ?? '') === 'admin';
$accion     = $_REQUEST['accion'] ?? '';
$id         = intval($_REQUEST['id'] ?? 0);

$conn = (require __DIR__ . '/db_conn.php');
$conn->set_charset('utf8');

/** Suma (delta > 0) o resta (delta < 0) stock a un producto y deja el movimiento en `stock`. */
function mover_stock($conn, $pid, $delta, $motivo, $fecha) {
    $pid   = intval($pid);
    $delta = round(floatval($delta), 3);
    if ($pid <= 0 || $delta == 0) return;
    $conn->query("UPDATE productos SET stockp = ROUND(stockp + ($delta), 3) WHERE id_producto = $pid");
    $rs  = $conn->query("SELECT stockp FROM productos WHERE id_producto = $pid");
    $st  = round(floatval($rs->fetch_assoc()['stockp']), 3);
    $mot = $conn->real_escape_string($motivo);
    $col = $delta > 0 ? 'ingreso' : 'egreso';
    $abs = abs($delta);
    $conn->query("INSERT INTO stock (producto, $col, motivo, stock, fv, stockt, fecha, estado)
                  VALUES ($pid, $abs, '$mot', $st, '', $st, '$fecha', '0')");
}

/** Receta con datos de cada producto. cantidad_base = unidades de stock que consume 1 canasta. */
function receta($conn, $id_canasta) {
    $id_canasta = intval($id_canasta);
    $r = $conn->query("SELECT ci.id_item, ci.id_producto, ci.id_vp, ci.cantidad,
                              p.nom_prod, p.stockp, v.variante,
                              vp.cantidad_vp, vp.precio_vp, vp.precioc_vp
                       FROM canasta_items ci
                       JOIN productos p    ON p.id_producto = ci.id_producto
                       JOIN variante_p vp  ON vp.id_vp = ci.id_vp
                       LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
                       WHERE ci.id_canasta = $id_canasta
                       ORDER BY ci.id_item");
    $items = [];
    while ($r && $row = $r->fetch_assoc()) {
        $row['cantidad']      = floatval($row['cantidad']);
        $row['cantidad_vp']   = floatval($row['cantidad_vp']) ?: 1;
        $row['precio_vp']     = floatval($row['precio_vp']);
        $row['precioc_vp']    = floatval($row['precioc_vp']);
        $row['stockp']        = floatval($row['stockp']);
        $row['cantidad_base'] = round($row['cantidad'] * $row['cantidad_vp'], 3);
        $items[] = $row;
    }
    return $items;
}

function canasta($conn, $id, $bloquear = false) {
    $id = intval($id);
    $r = $conn->query("SELECT * FROM productos WHERE id_producto = $id AND es_canasta = 1" . ($bloquear ? ' FOR UPDATE' : ''));
    return $r ? $r->fetch_assoc() : null;
}

$fecha = date('Y-m-d');

try {
    switch ($accion) {

    case 'detalle':
        $c = canasta($conn, $id);
        if (!$c) responder(false, 'La canasta no existe.');
        $rv = $conn->query("SELECT id_vp, precio_vp FROM variante_p WHERE producto_vp = $id ORDER BY id_vp LIMIT 1");
        $vp = $rv ? $rv->fetch_assoc() : null;
        responder(true, 'ok', [
            'canasta' => [
                'id'        => (int)$c['id_producto'],
                'nombre'    => $c['nom_prod'],
                'precio'    => floatval($vp['precio_vp'] ?? $c['precio_venta']),
                'categoria' => $c['categoria'],
                'stock'     => floatval($c['stockp']),
            ],
            'items' => receta($conn, $id),
        ]);

    case 'guardar':
        if (!$es_admin) responder(false, 'Solo un administrador puede crear o editar canastas.');
        $nombre    = strtoupper(trim($_POST['nombre'] ?? ''));
        $precio    = round(floatval($_POST['precio'] ?? 0), 2);
        $categoria = intval($_POST['categoria'] ?? 0);
        $items_in  = json_decode($_POST['items'] ?? '[]', true);
        if ($nombre === '')  responder(false, 'Escribe el nombre de la canasta.');
        if ($precio <= 0)    responder(false, 'El precio de la canasta debe ser mayor a 0.');
        if (!is_array($items_in) || !count($items_in)) responder(false, 'Agrega al menos un producto a la canasta.');

        // Validar y normalizar items (agrupando la misma presentación)
        $items = [];
        foreach ($items_in as $it) {
            $ivp  = intval($it['id_vp'] ?? 0);
            $cant = round(floatval($it['cantidad'] ?? 0), 3);
            if ($ivp <= 0 || $cant <= 0) continue;
            $items[$ivp] = ($items[$ivp] ?? 0) + $cant;
        }
        if (!count($items)) responder(false, 'Las cantidades de los productos deben ser mayores a 0.');

        $costo = 0;
        $detalle_items = [];
        foreach ($items as $ivp => $cant) {
            $r  = $conn->query("SELECT vp.producto_vp, vp.precioc_vp, p.es_canasta, p.nom_prod
                                FROM variante_p vp JOIN productos p ON p.id_producto = vp.producto_vp
                                WHERE vp.id_vp = $ivp");
            $vp = $r ? $r->fetch_assoc() : null;
            if (!$vp) responder(false, "Una de las presentaciones elegidas ya no existe (id $ivp).");
            if ($vp['es_canasta'] == 1) responder(false, 'Una canasta no puede contener otra canasta (' . $vp['nom_prod'] . ').');
            $costo += $cant * floatval($vp['precioc_vp']);
            $detalle_items[] = ['id_producto' => intval($vp['producto_vp']), 'id_vp' => $ivp, 'cantidad' => $cant];
        }
        $costo = round($costo, 2);
        $nombre_s = $conn->real_escape_string($nombre);

        // Historial de precios: foto antes de guardar (solo al editar una canasta existente)
        require_once __DIR__ . '/precio_historial.php';
        $precios_antes = $id > 0 ? precio_hist_foto($id) : null;

        $conn->begin_transaction();
        if ($id > 0) {
            $c = canasta($conn, $id, true);
            if (!$c) throw new Exception('La canasta no existe.');

            // Si ya hay canastas armadas, no se puede cambiar lo que llevan: al desarmarlas
            // se devolvería la receta nueva y no lo que realmente tienen dentro.
            $actual = [];
            foreach (receta($conn, $id) as $it) $actual[intval($it['id_vp'])] = round($it['cantidad'], 3);
            $nuevo = $items; ksort($actual); ksort($nuevo);
            if (floatval($c['stockp']) > 0 && $actual != $nuevo) {
                throw new Exception('Hay ' . floatval($c['stockp']) . ' canasta(s) armadas. Desármalas antes de cambiar sus productos (el nombre y el precio sí se pueden cambiar).');
            }

            $conn->query("UPDATE productos SET nom_prod = '$nombre_s', precio_venta = $precio, precio_compra = $costo"
                       . ($categoria > 0 ? ", categoria = $categoria" : '') . " WHERE id_producto = $id");
            $conn->query("UPDATE variante_p SET precio_vp = $precio, precioc_vp = $costo WHERE producto_vp = $id");
            $conn->query("DELETE FROM canasta_items WHERE id_canasta = $id");
            $id_canasta = $id;
        } else {
            // Unidad "NIU" (unidad) y presentación de 1 unidad, para que venta.php la liste como cualquier producto.
            $ru = $conn->query("SELECT id_unidad FROM unidades WHERE codigo = 'NIU' ORDER BY id_unidad LIMIT 1");
            $unidad = ($ru && ($u = $ru->fetch_assoc())) ? intval($u['id_unidad']) : 3;
            $rv = $conn->query("SELECT id_variante FROM variantes WHERE cantidad = 1 ORDER BY (UPPER(variante) LIKE 'UNID%') DESC, id_variante LIMIT 1");
            if ($rv && ($v = $rv->fetch_assoc())) {
                $id_variante = intval($v['id_variante']);
            } else {
                $conn->query("INSERT INTO variantes (variante, cantidad, estado) VALUES ('UNIDAD', 1, '1')");
                $id_variante = $conn->insert_id;
            }
            if ($categoria <= 0) {
                $rc = $conn->query("SELECT id_categoria FROM categorias ORDER BY id_categoria LIMIT 1");
                $categoria = ($rc && ($cc = $rc->fetch_assoc())) ? intval($cc['id_categoria']) : 1;
            }

            $conn->query("INSERT INTO productos (cod_sunat, serie, nom_prod, codigo_producto, unidad_prod, categoria, precio_venta, precio_compra, stockp, exonerada, proveedor, estado, es_canasta)
                          VALUES ('', '', '$nombre_s', '', $unidad, $categoria, $precio, $costo, 0, 'no', 1, '1', 1)");
            $id_canasta = $conn->insert_id;
            if (!$id_canasta) throw new Exception('No se pudo crear la canasta.');
            $conn->query("INSERT INTO variante_p (producto_vp, variante_vp, cantidad_vp, precio_vp, precioc_vp, state_vp)
                          VALUES ($id_canasta, $id_variante, 1, $precio, $costo, '1')");
            $conn->query("INSERT INTO stock (producto, ingreso, motivo, stock, fv, stockt, fecha, estado)
                          VALUES ($id_canasta, 0, 'si', 0, '', 0, '$fecha', '0')");
        }

        foreach ($detalle_items as $it) {
            $conn->query("INSERT INTO canasta_items (id_canasta, id_producto, id_vp, cantidad)
                          VALUES ($id_canasta, {$it['id_producto']}, {$it['id_vp']}, {$it['cantidad']})");
        }
        $conn->commit();
        if ($precios_antes) precio_hist_comparar($id_canasta, $precios_antes, precio_hist_foto($id_canasta), 'canasta');
        responder(true, 'Canasta guardada.', ['id' => $id_canasta]);

    case 'armar':
    case 'desarmar':
        $n = intval($_POST['cantidad'] ?? 0);
        if ($n <= 0) responder(false, 'Indica cuántas canastas.');

        $conn->begin_transaction();
        $c = canasta($conn, $id, true);
        if (!$c) throw new Exception('La canasta no existe.');
        $items = receta($conn, $id);
        if (!count($items)) throw new Exception('La canasta no tiene productos.');

        // Total por producto (dos presentaciones del mismo producto suman sobre el mismo stock)
        $por_producto = [];
        foreach ($items as $it) {
            $pid = intval($it['id_producto']);
            if (!isset($por_producto[$pid])) $por_producto[$pid] = ['nombre' => $it['nom_prod'], 'base' => 0];
            $por_producto[$pid]['base'] += $it['cantidad_base'] * $n;
        }

        if ($accion === 'armar') {
            foreach ($por_producto as $pid => $p) {
                $r  = $conn->query("SELECT stockp FROM productos WHERE id_producto = $pid FOR UPDATE");
                $st = floatval($r->fetch_assoc()['stockp'] ?? 0);
                if ($st < $p['base']) {
                    throw new Exception("Stock insuficiente de \"{$p['nombre']}\" para armar $n canasta(s). Disponible: $st, se necesita: " . round($p['base'], 3) . '.');
                }
            }
        } else {
            if (floatval($c['stockp']) < $n) {
                throw new Exception('Solo hay ' . floatval($c['stockp']) . ' canasta(s) armadas.');
            }
        }

        $now = date('Y-m-d H:i:s');
        $conn->query("INSERT INTO canasta_movimientos (id_canasta, tipo, cantidad, fecha, usuario) VALUES ($id, '$accion', $n, '$now', $id_usuario)");
        $id_mov = $conn->insert_id;
        $motivo = ($accion === 'armar' ? 'CA-' : 'CD-') . $id_mov;
        $signo  = $accion === 'armar' ? -1 : 1;

        foreach ($por_producto as $pid => $p) mover_stock($conn, $pid, $signo * $p['base'], $motivo, $fecha);
        mover_stock($conn, $id, -$signo * $n, $motivo, $fecha);

        $conn->commit();
        $rs = $conn->query("SELECT stockp FROM productos WHERE id_producto = $id");
        responder(true, ($accion === 'armar' ? "Se armaron $n canasta(s)." : "Se desarmaron $n canasta(s); los productos volvieron al stock."),
                  ['stock' => floatval($rs->fetch_assoc()['stockp'])]);

    case 'estado':
        if (!$es_admin) responder(false, 'Solo un administrador puede cambiar esto.');
        $c = canasta($conn, $id);
        if (!$c) responder(false, 'La canasta no existe.');
        $estado = ($_POST['estado'] ?? '') === '1' ? '1' : '0';
        if ($estado === '0' && floatval($c['stockp']) > 0) {
            responder(false, 'Desarma las canastas existentes antes de desactivarla.');
        }
        $conn->query("UPDATE productos SET estado = '$estado' WHERE id_producto = $id");
        responder(true, $estado === '1' ? 'Canasta activada.' : 'Canasta desactivada.');

    default:
        responder(false, 'Acción no válida.');
    }
} catch (Exception $e) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    responder(false, $e->getMessage());
}
