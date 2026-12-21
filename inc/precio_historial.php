<?php
// Historial de precios (tabla precio_historial) y costo congelado por línea de venta
// (detalle_ventas.costo_unit). Ver sql/add_precio_historial.sql.
//
// Todo es "mejor esfuerzo": si la migración aún no se ejecutó o algo falla, NO interrumpe
// la edición, la compra ni la venta que lo llama; simplemente no se guarda el dato.

// Conexión propia para el historial (las de Sdba son una por tabla y no se comparten).
function ph_conn() {
    static $c = null;
    if ($c === null) {
        try {
            $c = (require __DIR__ . '/db_conn.php');
            $c->set_charset('utf8');
            if ($c->connect_error) $c = false;
        } catch (Throwable $e) { $c = false; }
    }
    return $c ?: null;
}

function ph_num($v) {
    if ($v === null || $v === '') return null;
    return round((float)$v, 4);
}

// Registra un cambio si el precio realmente cambió. $id_vp = null para el precio del producto.
// $tipo: 'venta' | 'costo'. $origen: 'edicion' | 'compra' | 'compra_recalculo' | 'canasta'.
function precio_hist_registrar($id_producto, $id_vp, $tipo, $anterior, $nuevo, $origen, $referencia = null) {
    $ant = ph_num($anterior);
    $nue = ph_num($nuevo);
    if ($nue === null) return;
    if ($ant !== null && abs($ant - $nue) < 0.0001) return;
    if ($ant === null && $nue == 0) return;
    $c = ph_conn();
    if (!$c) return;
    try {
        $st = $c->prepare("INSERT INTO precio_historial
            (id_producto, id_vp, tipo, precio_anterior, precio_nuevo, origen, referencia, usuario, fecha)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        if (!$st) return;
        $idp = (int)$id_producto;
        $idvp = $id_vp ? (int)$id_vp : null;
        $ref = $referencia ? (int)$referencia : null;
        $usr = isset($_SESSION['id_usr']) ? (int)$_SESSION['id_usr'] : null;
        $st->bind_param('iisddsii', $idp, $idvp, $tipo, $ant, $nue, $origen, $ref, $usr);
        $st->execute();
        $st->close();
        // Mantiene al día la "fecha de última actualización del costo" (sql/add_fecha_actualizacion_costo.sql)
        if ($tipo === 'costo') {
            if ($idvp) $c->query("UPDATE variante_p SET fecha_actualizacion_costo = CURDATE() WHERE id_vp = $idvp");
            else       $c->query("UPDATE productos SET fecha_actualizacion_costo = CURDATE() WHERE id_producto = $idp");
        }
    } catch (Throwable $e) {
        // tabla/columna aún no creada: se ignora
    }
}

// Precios actuales de un producto y sus variantes, para comparar antes/después de editar.
// Devuelve ['p' => ['venta'=>, 'costo'=>], 'vp' => [id_vp => ['venta'=>, 'costo'=>]]]
function precio_hist_foto($id_producto) {
    $out = ['p' => null, 'vp' => []];
    $c = ph_conn();
    if (!$c) return $out;
    $id = (int)$id_producto;
    try {
        $r = $c->query("SELECT precio_venta, precio_compra FROM productos WHERE id_producto = $id");
        if ($r && $x = $r->fetch_assoc()) $out['p'] = ['venta' => $x['precio_venta'], 'costo' => $x['precio_compra']];
        $r = $c->query("SELECT id_vp, precio_vp, precioc_vp FROM variante_p WHERE producto_vp = $id");
        while ($r && $x = $r->fetch_assoc()) $out['vp'][(int)$x['id_vp']] = ['venta' => $x['precio_vp'], 'costo' => $x['precioc_vp']];
    } catch (Throwable $e) {}
    return $out;
}

// Compara dos fotos (antes/después) y registra lo que cambió.
function precio_hist_comparar($id_producto, $antes, $despues, $origen, $referencia = null) {
    if ($despues['p']) {
        foreach (['venta', 'costo'] as $t) {
            precio_hist_registrar($id_producto, null, $t, $antes['p'][$t] ?? null, $despues['p'][$t], $origen, $referencia);
        }
    }
    foreach ($despues['vp'] as $idvp => $v) {
        foreach (['venta', 'costo'] as $t) {
            precio_hist_registrar($id_producto, $idvp, $t, $antes['vp'][$idvp][$t] ?? null, $v[$t], $origen, $referencia);
        }
    }
}

// Congela el costo por unidad base de cada línea de una venta, con la misma regla del
// reporte de utilidad (inc/get_reporte_utilidad.php):
//   0) variante con costo: precioc_vp / cantidad_vp
//   1) si no: costo real de la última compra del producto ((total + flete) / cantidad base)
//   2) si no hay ninguno: se deja NULL (el reporte lo seguirá calculando en vivo)
// Usar la MISMA conexión de la transacción de la venta, antes del commit.
function costo_snapshot_venta($conn, $id_venta) {
    $id_venta = (int)$id_venta;
    if (!$conn || $id_venta <= 0) return;
    try {
        $r = $conn->query("SELECT dv.id_dv, dv.producto, vp.cantidad_vp, vp.precioc_vp
            FROM detalle_ventas dv LEFT JOIN variante_p vp ON vp.id_vp = dv.id_vp
            WHERE dv.venta = $id_venta AND dv.costo_unit IS NULL");
        if (!$r) return;
        $lineas = [];
        $prods = [];
        while ($x = $r->fetch_assoc()) { $lineas[] = $x; $prods[(int)$x['producto']] = true; }
        if (!$lineas) return;

        $ultima = [];
        $in = implode(',', array_keys($prods));
        $rc = $conn->query("SELECT dc.producto, dc.total, dc.flete, dc.cantidad
            FROM detalle_compras dc JOIN compras c ON c.id_compra = dc.compra
            WHERE c.estado != '2' AND dc.cantidad > 0 AND dc.total > 0 AND dc.producto IN ($in)
            ORDER BY dc.id_de_compra ASC");
        while ($rc && $c = $rc->fetch_assoc()) {
            $ultima[(int)$c['producto']] = ((float)$c['total'] + (float)$c['flete']) / (float)$c['cantidad'];
        }

        foreach ($lineas as $x) {
            $pcvp = (float)$x['precioc_vp'];
            $cvp = (float)$x['cantidad_vp'];
            if ($pcvp > 0) { $cu = $pcvp / ($cvp > 0 ? $cvp : 1); $nivel = 0; }
            elseif (isset($ultima[(int)$x['producto']])) { $cu = $ultima[(int)$x['producto']]; $nivel = 1; }
            else continue;
            $conn->query("UPDATE detalle_ventas SET costo_unit = " . round($cu, 4) . ", costo_nivel = $nivel WHERE id_dv = " . (int)$x['id_dv']);
        }
    } catch (Throwable $e) {
        // columna aún no creada: se ignora, la venta sigue normal
    }
}

// Para editar una venta (se borran y re-insertan sus líneas): lee el costo congelado de cada
// línea por producto|variante, y luego lo devuelve a las líneas re-insertadas equivalentes.
function costo_leer_venta($conn, $id_venta) {
    $out = [];
    if (!$conn) return $out;
    try {
        $r = $conn->query("SELECT producto, id_vp, costo_unit, costo_nivel FROM detalle_ventas
            WHERE venta = " . (int)$id_venta . " AND costo_unit IS NOT NULL");
        while ($r && $x = $r->fetch_assoc()) {
            $out[(int)$x['producto'] . '|' . (int)$x['id_vp']] = [(float)$x['costo_unit'], (int)$x['costo_nivel']];
        }
    } catch (Throwable $e) {}
    return $out;
}

function costo_restaurar_venta($conn, $id_venta, $costos) {
    if (!$conn || !$costos) return;
    try {
        foreach ($costos as $k => [$cu, $nivel]) {
            [$prod, $vp] = array_map('intval', explode('|', $k));
            $conn->query("UPDATE detalle_ventas SET costo_unit = " . round($cu, 4) . ", costo_nivel = $nivel
                WHERE venta = " . (int)$id_venta . " AND producto = $prod AND id_vp = $vp AND costo_unit IS NULL");
        }
    } catch (Throwable $e) {}
}

// Últimos cambios de un producto, para mostrarlos en editar_producto.php.
function precio_hist_listar($id_producto, $limite = 60) {
    $c = ph_conn();
    if (!$c) return [];
    $id = (int)$id_producto;
    $limite = (int)$limite;
    $out = [];
    try {
        $r = $c->query("SELECT h.*, va.variante, vp.cantidad_vp, u.nombres AS usuario_nombre
            FROM precio_historial h
            LEFT JOIN variante_p vp ON vp.id_vp = h.id_vp
            LEFT JOIN variantes va ON va.id_variante = vp.variante_vp
            LEFT JOIN usuarios u ON u.id_usuario = h.usuario
            WHERE h.id_producto = $id
            ORDER BY h.fecha DESC, h.id_hist DESC
            LIMIT $limite");
        while ($r && $x = $r->fetch_assoc()) $out[] = $x;
    } catch (Throwable $e) {}
    return $out;
}
