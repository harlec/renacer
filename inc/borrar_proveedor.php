<?php
require_once __DIR__ . '/csrf.php'; csrf_requerir_origen(); // modifica datos por GET
// Borrado suave del proveedor (estado='0'), igual que ventas/compras: nunca se elimina
// físicamente para no romper el historial de compras que ya lo referencian.
session_start();
require_once __DIR__ . '/auth.php'; auth_requiere_admin(); // solo admin: sus pantallas ya bloquean al vendedor
header('Content-Type: application/json');

if (empty($_SESSION['ingress'])) {
    echo json_encode(['ok' => false, 'mensaje' => 'Sin sesión']);
    exit;
}

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['ok' => false, 'mensaje' => 'Falta indicar el proveedor']);
    exit;
}

$conn = (require __DIR__ . '/db_conn.php');
$conn->set_charset('utf8');

if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'mensaje' => 'DB: ' . $conn->connect_error]);
    exit;
}

$ok = $conn->query("UPDATE proveedores SET estado = '0' WHERE id_proveedor = $id");
$conn->close();

echo json_encode(['ok' => (bool)$ok, 'mensaje' => $ok ? 'ok' : 'No se pudo eliminar']);
