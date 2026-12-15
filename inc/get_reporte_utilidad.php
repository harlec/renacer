<?php
ob_start();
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

$conn = new mysqli('localhost', 'admin_renacer', 'ikm169uhn', 'admin_renacer');
$conn->set_charset('utf8');

if ($conn->connect_error) {
    echo json_encode($vacio);
    exit;
}

// Periodos: el rango se resuelve como [desde, hasta) sobre ventas.fecha_ope.
$vista = ($_GET['vista'] ?? '') === 'ventas' ? 'ventas' : 'productos';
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

// Venta de la línea = dv.total (lo realmente cobrado).
// dv.cantidad está en unidades BASE (es lo que descuenta stock: kg, unidades de huevo...),
// mientras que variante_p.precioc_vp es el costo de UNA variante (1/4 kg, docena...) cuya
// equivalencia en unidades base es variante_p.cantidad_vp. Por eso:
//   costo = cantidad / cantidad_vp * precioc_vp
// Si la variante no tiene costo, se usa productos.precio_compra (que es por unidad base).
$sql = "
    SELECT dv.venta AS id_venta, v.fecha_ope, v.cliente AS id_cliente,
           dv.producto AS id_producto, dv.id_vp,
           p.nom_prod AS producto, va.variante AS variante,
           dv.cantidad AS cantidad, dv.total AS venta,
           CASE WHEN vp.precioc_vp > 0
                THEN dv.cantidad / (CASE WHEN vp.cantidad_vp > 0 THEN vp.cantidad_vp ELSE 1 END) * vp.precioc_vp
                WHEN vb.costo_base > 0
                THEN dv.cantidad * vb.costo_base
                ELSE dv.cantidad * COALESCE(p.precio_compra, 0)
           END AS costo,
           CASE WHEN vp.precioc_vp > 0 THEN 0 WHEN vb.costo_base > 0 THEN 1 ELSE 2 END AS estimado
    FROM detalle_ventas dv
    JOIN ventas v ON v.id_venta = dv.venta
    LEFT JOIN variante_p vp ON vp.id_vp = dv.id_vp
    LEFT JOIN variantes va ON va.id_variante = vp.variante_vp
    LEFT JOIN productos p ON p.id_producto = dv.producto
    LEFT JOIN (
        SELECT producto_vp, MAX(precioc_vp) AS costo_base
        FROM variante_p
        WHERE cantidad_vp = 1 AND precioc_vp > 0
        GROUP BY producto_vp
    ) vb ON vb.producto_vp = dv.producto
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

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $cant = (float)$row['cantidad'];
        $venta = (float)$row['venta'];
        $costo = (float)$row['costo'];

        $nombre = strtoupper($row['producto'] ?: 'PRODUCTO #' . $row['id_producto']);
        if ($row['variante']) $nombre .= ' - ' . strtoupper($row['variante']);
        $nombre_linea = $nombre . ($row['estimado'] > 0 ? ' *' : '');

        $k = $row['id_producto'] . '|' . $row['id_vp'];
        if (!isset($por_var[$k])) $por_var[$k] = ['n' => $nombre, 'u' => 0, 'v' => 0, 'c' => 0];
        $por_var[$k]['u'] += $cant; $por_var[$k]['v'] += $venta; $por_var[$k]['c'] += $costo;

        $iv = $row['id_venta'];
        if (!isset($por_venta[$iv])) {
            $por_venta[$iv] = [
                'id' => $iv, 'fecha' => $row['fecha_ope'],
                'cliente' => $clientes[$row['id_cliente']] ?? '-',
                'v' => 0, 'c' => 0, 'lineas' => [],
            ];
        }
        $por_venta[$iv]['v'] += $venta; $por_venta[$iv]['c'] += $costo;
        $por_venta[$iv]['lineas'][] = [
            $nombre_linea, round($cant, 2), round($venta, 2), round($costo, 2),
            round($venta - $costo, 2),
            $venta > 0 ? round(($venta - $costo) / $venta * 100, 1) : 0,
        ];

        $t_unid += $cant; $t_venta += $venta; $t_costo += $costo;
    }
}

$data = [];
$mejor = null; $mejor_util = null;
if ($vista === 'ventas') {
    foreach ($por_venta as $pv) {
        $util = round($pv['v'] - $pv['c'], 2);
        // [id, fecha, cliente, venta, costo, utilidad, margen%, lineas]
        $data[] = [(int)$pv['id'], $pv['fecha'], $pv['cliente'], round($pv['v'], 2), round($pv['c'], 2), $util,
                   $pv['v'] > 0 ? round($util / $pv['v'] * 100, 1) : 0, $pv['lineas']];
    }
    usort($data, fn($a, $b) => strcmp($b[1], $a[1]));
}
foreach ($por_var as $pv) {
    $util = round($pv['v'] - $pv['c'], 2);
    if ($mejor_util === null || $util > $mejor_util) { $mejor_util = $util; $mejor = $pv['n']; }
    if ($vista !== 'ventas') {
        $u = round($pv['u'], 2);
        // [producto, cantidad, venta, costo, utilidad, margen%, utilidad x unidad]
        $data[] = [$pv['n'], $u, round($pv['v'], 2), round($pv['c'], 2), $util,
                   $pv['v'] > 0 ? round($util / $pv['v'] * 100, 1) : 0, $u > 0 ? round($util / $u, 2) : 0];
    }
}
if ($vista !== 'ventas') usort($data, fn($a, $b) => $b[4] <=> $a[4]);

$t_util = round($t_venta - $t_costo, 2);

$conn->close();

echo json_encode([
    'ok' => true,
    'data' => $data,
    'desde' => $desde,
    'hasta' => date('Y-m-d', strtotime($hasta . ' -1 day')),
    'resumen' => [
        'ventas'    => round($t_venta, 2),
        'costo'     => round($t_costo, 2),
        'utilidad'  => $t_util,
        'margen'    => $t_venta > 0 ? round($t_util / $t_venta * 100, 1) : 0,
        'unidades'  => round($t_unid, 2),
        'productos' => count($por_var),
        'ventas_n'  => count($por_venta),
        'top'       => $mejor ?: '-',
    ],
]);
