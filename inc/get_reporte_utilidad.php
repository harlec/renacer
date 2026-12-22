<?php
require_once __DIR__ . '/csrf.php'; // CSRF: rechaza origen ajeno
ob_start();
@ini_set('memory_limit', '512M');
@set_time_limit(120);
ini_set('display_errors', '0');
error_reporting(0);
session_start();
ob_clean();
header('Content-Type: application/json');

$vacio = ['ok' => false, 'data' => [], 'resumen' => [], 'desde' => '', 'hasta' => ''];

if (!isset($_SESSION['id_usr'])) {
    echo json_encode($vacio);
    exit;
}

$conn = (require __DIR__ . '/db_conn.php');
$conn->set_charset('utf8');

if ($conn->connect_error) {
    echo json_encode($vacio);
    exit;
}

// Costo congelado al momento de la venta (sql/add_precio_historial.sql). Si la columna aún no
// existe, el reporte funciona como antes: con el costo vigente.
$rcol = $conn->query("SHOW COLUMNS FROM detalle_ventas LIKE 'costo_unit'");
$sel_costo = ($rcol && $rcol->num_rows) ? 'dv.costo_unit, dv.costo_nivel' : 'NULL AS costo_unit, NULL AS costo_nivel';

// Costo de una línea. Devuelve [costo, nivel, inconsistente]. Nivel 0 = costo de la variante,
// 1 = estimado con la última compra, 2 = sin costo. Prioridad: costo congelado en la venta.
function costo_linea($x, $cant, $venta, $costo_compra) {
    if ($x['costo_unit'] !== null) {
        $costo = $cant * (float)$x['costo_unit'];
        $nivel = (int)$x['costo_nivel'];
        if ($nivel == 1 && $venta > 0 && $costo > $venta * 1.5) return [0, 2, true];
        return [$costo, $nivel, false];
    }
    $cvp = (float)$x['cantidad_vp']; $pcvp = (float)$x['precioc_vp'];
    if ($pcvp > 0) return [$cant / ($cvp > 0 ? $cvp : 1) * $pcvp, 0, false];
    if (isset($costo_compra[$x['id_producto']])) {
        $costo = $cant * $costo_compra[$x['id_producto']];
        // Estimado absurdo (compra registrada en otra unidad, producto borrado...): se descarta.
        if ($venta > 0 && $costo > $venta * 1.5) return [0, 2, true];
        return [$costo, 1, false];
    }
    return [0, 2, false];
}

// Detalle de UNA venta (se pide al hacer clic en "+": así el listado no arrastra todas las líneas).
if (($_GET['vista'] ?? '') === 'detalle') {
    $idv = (int)($_GET['venta'] ?? 0);
    $lineas = [];
    $rows = [];
    $ids = [];
    $r = $conn->query("
        SELECT dv.producto AS id_producto, p.nom_prod AS producto, va.variante AS variante,
               dv.cantidad, dv.total AS venta, vp.cantidad_vp, vp.precioc_vp, $sel_costo
        FROM detalle_ventas dv
        LEFT JOIN variante_p vp ON vp.id_vp = dv.id_vp
        LEFT JOIN variantes va ON va.id_variante = vp.variante_vp
        LEFT JOIN productos p ON p.id_producto = dv.producto
        WHERE dv.venta = $idv
    ");
    while ($r && $x = $r->fetch_assoc()) { $rows[] = $x; $ids[(int)$x['id_producto']] = true; }
    $cc = [];
    if ($ids) {
        $in = implode(',', array_keys($ids));
        $rcomp = $conn->query("
            SELECT dc.producto, dc.total, dc.flete, dc.cantidad
            FROM detalle_compras dc JOIN compras c ON c.id_compra = dc.compra
            WHERE c.estado != '2' AND dc.cantidad > 0 AND dc.total > 0 AND dc.producto IN ($in)
            ORDER BY dc.id_de_compra ASC");
        while ($rcomp && $c = $rcomp->fetch_assoc()) {
            $cc[$c['producto']] = ((float)$c['total'] + (float)$c['flete']) / (float)$c['cantidad'];
        }
    }
    foreach ($rows as $x) {
        $cant = (float)$x['cantidad']; $venta = (float)$x['venta'];
        [$costo, $nivel] = costo_linea($x, $cant, $venta, $cc);
        $marca = $nivel == 1 ? ' *' : ($nivel == 2 ? ' **' : '');
        $nombre = strtoupper($x['producto'] ?: 'PRODUCTO #' . $x['id_producto']);
        if ($x['variante']) $nombre .= ' - ' . strtoupper($x['variante']);
        $lineas[] = [$nombre . $marca, round($cant, 2), round($venta, 2), round($costo, 2), round($venta - $costo, 2),
                     $venta > 0 ? round(($venta - $costo) / $venta * 100, 1) : 0];
    }
    echo json_encode(['ok' => true, 'lineas' => $lineas], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

// Periodos: el rango se resuelve como [desde, hasta) sobre ventas.fecha_ope.
$vista = $_GET['vista'] ?? 'productos';
if (!in_array($vista, ['ventas', 'productos', 'auditoria'], true)) $vista = 'productos';
$periodo = $_GET['periodo'] ?? 'ultimo_dia';
$hoy = date('Y-m-d');
$manana = date('Y-m-d', strtotime($hoy . ' +1 day'));

switch ($periodo) {
    case 'ayer':
        $desde = date('Y-m-d', strtotime($hoy . ' -1 day'));
        $hasta = $hoy;
        break;
    case 'ultima_semana':
        $desde = date('Y-m-d', strtotime($hoy . ' -6 days'));
        $hasta = $manana;
        break;
    case 'ultimo_mes':
        $desde = date('Y-m-d', strtotime($hoy . ' -29 days'));
        $hasta = $manana;
        break;
    case 'mes_anterior':
        $desde = date('Y-m-01', strtotime('first day of last month'));
        $hasta = date('Y-m-01');
        break;
    case 'todo_el_anio':
        $desde = date('Y-01-01');
        $hasta = $manana;
        break;
    case 'rango':
        $d = $_GET['desde'] ?? '';
        $h = $_GET['hasta'] ?? '';
        $okd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
        $okh = preg_match('/^\d{4}-\d{2}-\d{2}$/', $h);
        if (!$okd || !$okh) {
            $desde = $hoy;
            $hasta = $manana;
        } else {
            if ($d > $h) { $t = $d; $d = $h; $h = $t; }
            $desde = $d;
            $hasta = date('Y-m-d', strtotime($h . ' +1 day'));
        }
        break;
    case 'ultimo_dia':
    default:
        $desde = $hoy;
        $hasta = $manana;
}

$desde_safe = $conn->real_escape_string($desde);
$hasta_safe = $conn->real_escape_string($hasta);

// ---------------------------------------------------------------------------
// COSTO DE CADA LÍNEA (en orden de confianza) — ver costo_linea() arriba
//  *) Si la línea tiene costo congelado (detalle_ventas.costo_unit, ventas desde la migración
//     add_precio_historial.sql) se usa ese: la utilidad de un periodo cerrado ya no cambia.
//     Para ventas anteriores, se calcula en vivo con estas reglas:
//  0) Variante de la línea con precio de compra cargado (precioc_vp):
//       costo = cantidad / cantidad_vp * precioc_vp
//     (dv.cantidad está en unidades BASE —lo que descuenta stock—, y precioc_vp es el
//      costo de UNA variante, cuya equivalencia en unidades base es cantidad_vp).
//  1) Variante sin costo -> costo unitario REAL de la última compra del producto:
//       (total + flete) / cantidad base de detalle_compras. Marca "*" (estimado).
//  2) Sin compras registradas -> costo 0. Marca "**" (sin costo, utilidad inflada).
//     NO se usa productos.precio_compra: guarda el precio de la unidad con que se compró
//     (caja, jaba...), no por unidad base, y multiplicarlo por la cantidad base lo
//     disparaba (ej. huevo: jaba de 180 x 2160 huevos).
// ---------------------------------------------------------------------------
$costo_compra = []; // id_producto => costo por unidad base de la última compra
$rcomp = $conn->query("
    SELECT dc.producto, dc.total, dc.flete, dc.cantidad
    FROM detalle_compras dc
    JOIN compras c ON c.id_compra = dc.compra
    WHERE c.estado != '2' AND dc.cantidad > 0 AND dc.total > 0
    ORDER BY dc.id_de_compra ASC
");
if ($rcomp) {
    while ($c = $rcomp->fetch_assoc()) {
        $costo_compra[$c['producto']] = ((float)$c['total'] + (float)$c['flete']) / (float)$c['cantidad'];
    }
}

$sql = "
    SELECT dv.venta AS id_venta, v.fecha_ope, v.cliente AS id_cliente, v.consumo_propio,
           dv.producto AS id_producto, dv.id_vp,
           p.nom_prod AS producto, va.variante AS variante,
           dv.cantidad AS cantidad, dv.total AS venta,
           vp.id_vp AS vp_existe, p.id_producto AS p_existe, vp.cantidad_vp, vp.precio_vp, vp.precioc_vp, $sel_costo
    FROM detalle_ventas dv
    JOIN ventas v ON v.id_venta = dv.venta
    LEFT JOIN variante_p vp ON vp.id_vp = dv.id_vp
    LEFT JOIN variantes va ON va.id_variante = vp.variante_vp
    LEFT JOIN productos p ON p.id_producto = dv.producto
    WHERE v.estado != '2'
      AND v.fecha_ope >= '$desde_safe' AND v.fecha_ope < '$hasta_safe'
";

$result = $conn->query($sql);

$clientes = [];
$rc = $conn->query("SELECT DISTINCT id_cliente, cliente FROM clientes");
if ($rc) {
    while ($c = $rc->fetch_assoc()) $clientes[$c['id_cliente']] = $c['cliente'];
}

$por_var = [];   // key producto|vp
$por_venta = []; // key id_venta
$t_unid = 0; $t_venta = 0; $t_costo = 0;
$v_estimada = 0; $v_sin_costo = 0;
// Consumo propio (retiro de los dueños): no es venta ni utilidad; se informa aparte, a costo.
$ret_costo = 0; $ret_precio = 0; $ret_ventas = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $cant = (float)$row['cantidad'];
        $venta = (float)$row['venta'];
        $cvp = (float)$row['cantidad_vp'];
        $pcvp = (float)$row['precioc_vp'];
        [$costo, $nivel, $incons] = costo_linea($row, $cant, $venta, $costo_compra);
        if (!empty($row['consumo_propio'])) {
            $ret_costo += $costo; $ret_precio += $venta; $ret_ventas[$row['id_venta']] = true;
            continue;
        }
        if ($nivel == 1) $v_estimada += $venta;
        if ($nivel == 2) $v_sin_costo += $venta;

        $nombre = strtoupper($row['producto'] ?: 'PRODUCTO #' . $row['id_producto']);
        if ($row['variante']) $nombre .= ' - ' . strtoupper($row['variante']);
        $marca = $nivel == 1 ? ' *' : ($nivel == 2 ? ' **' : '');

        $k = $row['id_producto'] . '|' . $row['id_vp'];
        if (!isset($por_var[$k])) {
            $por_var[$k] = ['n' => $nombre, 'u' => 0, 'v' => 0, 'c' => 0, 'nivel' => $nivel,
                            'cvp' => $cvp, 'pvp' => (float)$row['precio_vp'], 'pcvp' => $pcvp,
                            'vp_ok' => $row['vp_existe'] !== null, 'id_vp' => (int)$row['id_vp'],
                            'id_producto' => (int)$row['id_producto'], 'incons' => false,
                            'p_ok' => $row['p_existe'] !== null];
        }
        if ($incons) $por_var[$k]['incons'] = true;
        $por_var[$k]['u'] += $cant; $por_var[$k]['v'] += $venta; $por_var[$k]['c'] += $costo;

        $iv = $row['id_venta'];
        if (!isset($por_venta[$iv])) {
            $por_venta[$iv] = [
                'id' => $iv, 'fecha' => $row['fecha_ope'],
                'cliente' => $clientes[$row['id_cliente']] ?? '-',
                'v' => 0, 'c' => 0, 'n' => 0,
            ];
        }
        $por_venta[$iv]['v'] += $venta; $por_venta[$iv]['c'] += $costo;
        $por_venta[$iv]['n'] = max($por_venta[$iv]['n'], $nivel);

        $t_unid += $cant; $t_venta += $venta; $t_costo += $costo;
    }
}

$data = [];
$mejor = null; $mejor_util = null;
if ($vista === 'ventas') {
    foreach ($por_venta as $pv) {
        $util = round($pv['v'] - $pv['c'], 2);
        // [id, fecha, cliente, venta, costo, utilidad, margen%, nivel]
        $data[] = [(int)$pv['id'], $pv['fecha'], $pv['cliente'], round($pv['v'], 2), round($pv['c'], 2), $util,
                   $pv['v'] > 0 ? round($util / $pv['v'] * 100, 1) : 0, $pv['n']];
    }
    usort($data, fn($a, $b) => strcmp($b[1], $a[1]));
}
foreach ($por_var as $pv) {
    $util = round($pv['v'] - $pv['c'], 2);
    if ($pv['nivel'] < 2 && ($mejor_util === null || $util > $mejor_util)) { $mejor_util = $util; $mejor = $pv['n']; }
    $u = round($pv['u'], 2);
    $marca = $pv['nivel'] == 1 ? ' *' : ($pv['nivel'] == 2 ? ' **' : '');
    $margen = $pv['v'] > 0 ? round($util / $pv['v'] * 100, 1) : 0;
    if ($vista === 'productos') {
        // [producto, cantidad, venta, costo, utilidad, margen%, utilidad x unidad]
        $data[] = [$pv['n'] . $marca, $u, round($pv['v'], 2), round($pv['c'], 2), $util, $margen, $u > 0 ? round($util / $u, 2) : 0];
    } elseif ($vista === 'auditoria') {
        // Diagnóstico por producto/variante: solo se listan los que tienen algún problema.
        $dx = [];
        if ($pv['id_vp'] == 0)          $dx[] = 'Línea sin variante (id_vp vacío)';
        elseif (!$pv['vp_ok'])          $dx[] = 'La variante de la línea ya no existe';
        elseif ($pv['pcvp'] <= 0)       $dx[] = 'Variante SIN precio de compra';
        if (!$pv['p_ok'])               array_unshift($dx, 'Producto ELIMINADO (ya no existe en productos)');
        if ($pv['incons'])              $dx[] = 'Costo de la última compra inconsistente (¿compra en otra unidad?): se contó 0';
        elseif ($pv['nivel'] == 2)      $dx[] = 'Sin compras registradas: costo 0';
        if ($pv['nivel'] < 2 && $util < 0) $dx[] = 'Se vende bajo el costo';
        // Coherencia: precio de venta por unidad base cobrado vs el de la variante.
        $pbase_real = $u > 0 ? $pv['v'] / $u : 0;
        $pbase_var = ($pv['vp_ok'] && $pv['cvp'] > 0) ? $pv['pvp'] / $pv['cvp'] : 0;
        if ($pbase_var > 0 && $pbase_real > 0 && ($pbase_real / $pbase_var > 1.6 || $pbase_real / $pbase_var < 0.6)) {
            $dx[] = 'Precio cobrado ≠ precio de la variante (revisar cantidad_vp / unidad)';
        }
        if (!$dx) continue;
        // [producto, id_producto, id_vp, cantidad_vp, precio_vp, precioc_vp, venta, costo, margen%, diagnóstico]
        $data[] = [$pv['n'], $pv['id_producto'], $pv['id_vp'], $pv['cvp'], $pv['pvp'], $pv['pcvp'],
                   round($pv['v'], 2), round($pv['c'], 2), $margen, implode(' · ', $dx)];
    }
}
if ($vista === 'productos') usort($data, fn($a, $b) => $b[4] <=> $a[4]);
if ($vista === 'auditoria') usort($data, fn($a, $b) => $b[6] <=> $a[6]);

$t_util = round($t_venta - $t_costo, 2);

$conn->close();

echo json_encode([
    'ok' => true,
    'data' => $data,
    'desde' => $desde,
    'hasta' => date('Y-m-d', strtotime($hasta . ' -1 day')),
    'resumen' => [
        'ventas'      => round($t_venta, 2),
        'costo'       => round($t_costo, 2),
        'utilidad'    => $t_util,
        'margen'      => $t_venta > 0 ? round($t_util / $t_venta * 100, 1) : 0,
        'unidades'    => round($t_unid, 2),
        'productos'   => count($por_var),
        'ventas_n'    => count($por_venta),
        'top'         => $mejor ?: '-',
        'pct_estimada'  => $t_venta > 0 ? round($v_estimada / $t_venta * 100, 1) : 0,
        'pct_sin_costo' => $t_venta > 0 ? round($v_sin_costo / $t_venta * 100, 1) : 0,
        'retiros_costo'  => round($ret_costo, 2),
        'retiros_precio' => round($ret_precio, 2),
        'retiros_n'      => count($ret_ventas),
    ],
], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
