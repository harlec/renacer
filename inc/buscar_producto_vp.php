<?php
require_once __DIR__ . '/csrf.php'; // CSRF: rechaza origen ajeno
// Fuente de datos para el select2 de "Factura simple" en notas_venta.php.
// Devuelve presentaciones de producto (variante_p) que calzan con el término buscado,
// en el formato {results:[{id,text,...}]} que espera select2.
ob_start();
ini_set('display_errors', '0');
error_reporting(0);
session_start();
ob_clean();
header('Content-Type: application/json');

if (!isset($_SESSION['id_usr'])) {
    echo json_encode(['results' => []]);
    exit;
}

$conn = (require __DIR__ . '/db_conn.php');
$conn->set_charset('utf8');

if ($conn->connect_error) {
    echo json_encode(['results' => []]);
    exit;
}

$term = trim($_GET['term'] ?? '');
$termino_safe = $conn->real_escape_string($term);

$r = $conn->query("
    SELECT vp.id_vp, vp.precio_vp, vp.cantidad_vp,
           p.id_producto, p.nom_prod,
           v.variante,
           u.codigo AS unidad_codigo, u.nombre AS unidad_nombre
    FROM variante_p vp
    LEFT JOIN productos p ON p.id_producto = vp.producto_vp
    LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
    LEFT JOIN unidades  u ON u.id_unidad = p.unidad_prod
    WHERE p.nom_prod LIKE '%$termino_safe%'
      AND p.estado = '1'
    ORDER BY p.nom_prod
    LIMIT 30
");

if (!$r) {
    error_log('buscar_producto_vp.php: ' . $conn->error);
}

$results = [];
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $cantidad_vp = (float)$row['cantidad_vp'];

        $variante = trim((string)$row['variante']);
        $texto = $row['nom_prod'] . ($variante && $variante !== '0000-00-00' ? ' – ' . $variante : '');
        if ($cantidad_vp > 1) $texto .= ' (x' . rtrim(rtrim(number_format($cantidad_vp, 2), '0'), '.') . ')';

        $results[] = [
            'id'            => (int)$row['id_vp'],
            'text'          => $texto,
            'prod_id'       => (int)$row['id_producto'],
            // Precio de ESTA presentación tal cual (ej. la caja completa), no dividido
            // entre cantidad_vp — cada resultado ya es la unidad de venta a facturar.
            'precio'        => round((float)$row['precio_vp'], 2),
            'unidad_codigo' => $row['unidad_codigo'] ?: 'NIU',
        ];
    }
}

$conn->close();
echo json_encode(['results' => $results]);
