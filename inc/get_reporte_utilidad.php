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

// Precio de venta = lo realmente cobrado en la línea (dv.total).
// Costo = precio de compra de la VARIANTE (variante_p.precioc_vp) x cantidad.
// Si la línea no tiene variante o ésta no tiene costo, se usa el costo del producto.
// La suma se hace por línea y se agrupa por variante; los nombres se resuelven
// con joins 1-a-1 (variante_p por id_vp) para no multiplicar filas.
$sql = "
    SELECT dv.producto AS id_producto,
           dv.id_vp AS id_vp,
           MAX(p.nom_prod) AS producto,
           MAX(va.variante) AS variante,
           SUM(dv.cantidad) AS unidades,
           SUM(dv.total) AS venta,
           SUM(dv.cantidad * COALESCE(NULLIF(vp.precioc_vp, 0), p.precio_compra, 0)) AS costo
    FROM detalle_ventas dv
    JOIN ventas v ON v.id_venta = dv.venta
    LEFT JOIN variante_p vp ON vp.id_vp = dv.id_vp
    LEFT JOIN variantes va ON va.id_variante = vp.variante_vp
    LEFT JOIN productos p ON p.id_producto = dv.producto
    WHERE v.estado != '2'
      AND v.fecha_ope >= '$desde_safe' AND v.fecha_ope < '$hasta_safe'
    GROUP BY dv.producto, dv.id_vp
";

$result = $conn->query($sql);

$data = [];
$t_unid = 0; $t_venta = 0; $t_costo = 0;
$mejor = null; $mejor_util = null;
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $unid = round((float)$row['unidades'], 2);
        $venta = round((float)$row['venta'], 2);
        $costo = round((float)$row['costo'], 2);
        $util = round($venta - $costo, 2);
        $margen = $venta > 0 ? round($util / $venta * 100, 1) : 0;

        $nombre = strtoupper($row['producto'] ?: 'PRODUCTO #' . $row['id_producto']);
        if ($row['variante']) {
            $nombre .= ' - ' . strtoupper($row['variante']);
        }

        // [producto, unidades, venta, costo, utilidad, margen%, utilidad por unidad]
        $data[] = [$nombre, $unid, $venta, $costo, $util, $margen, $unid > 0 ? round($util / $unid, 2) : 0];

        $t_unid += $unid; $t_venta += $venta; $t_costo += $costo;
        if ($mejor_util === null || $util > $mejor_util) {
            $mejor_util = $util;
            $mejor = $nombre;
        }
    }
}

usort($data, fn($a, $b) => $b[4] <=> $a[4]);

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
        'productos' => count($data),
        'top'       => $mejor ?: '-',
    ],
]);
