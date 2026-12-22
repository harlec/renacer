<?php
require_once __DIR__ . '/csrf.php'; csrf_requerir_origen(); // modifica datos por GET
// Solo se puede borrar un movimiento mientras siga pendiente (no aplicado a ninguna
// planilla todavía) - una vez aplicado, se borra como cualquier otro descuento desde
// ver_planilla_detalle.php (inc/borrar_planilla_descuento.php).
session_start();
require_once __DIR__ . '/auth.php'; auth_requiere_admin(); // solo admin: sus pantallas ya bloquean al vendedor
header('Content-Type: application/json');

if (!isset($_SESSION['id_usr'])) {
    echo json_encode(['ok' => false, 'mensaje' => 'Sin sesión']);
    exit;
}

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['ok' => false, 'mensaje' => 'Falta indicar el movimiento']);
    exit;
}

$conn = (require __DIR__ . '/db_conn.php');
$conn->set_charset('utf8');

if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'mensaje' => 'DB: ' . $conn->connect_error]);
    exit;
}

$r = $conn->query("SELECT id_venta FROM movimientos_empleado WHERE id_movimiento = $id");
$mov = $r ? $r->fetch_assoc() : null;

if (!$mov) {
    echo json_encode(['ok' => false, 'mensaje' => 'El movimiento no existe']);
    exit;
}
if ($mov['id_venta'] !== null) {
    echo json_encode(['ok' => false, 'mensaje' => 'Este movimiento viene de una venta real; anúlala desde ver_venta.php en vez de borrar el movimiento']);
    exit;
}

$rc = $conn->query("SELECT COUNT(*) AS n FROM movimiento_cuotas WHERE id_movimiento = $id AND id_detalle_aplicado IS NOT NULL");
$aplicadas = $rc ? (int) $rc->fetch_assoc()['n'] : 0;
if ($aplicadas > 0) {
    echo json_encode(['ok' => false, 'mensaje' => 'Este movimiento ya tiene cuotas aplicadas a una planilla; bórralas desde el detalle de esa planilla']);
    exit;
}

$conn->query("DELETE FROM movimiento_cuotas WHERE id_movimiento = $id");
$conn->query("DELETE FROM movimientos_empleado WHERE id_movimiento = $id");
$ok = !$conn->error;
$conn->close();

echo json_encode(['ok' => $ok]);
