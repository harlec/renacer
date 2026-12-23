<?php
require_once __DIR__ . '/csrf.php'; csrf_requerir_origen(); // modifica datos por GET
session_start();
if (empty($_SESSION['ingress'])) {
    echo json_encode(['respuesta' => false, 'mensaje' => 'Sin sesión']);
    exit;
}

header('Content-Type: application/json');
ob_start();
ini_set('display_errors', '0');

$respuestaOk  = false;
$mensajeError = 'Error en el proceso';

$id = intval($_GET['id'] ?? 0);

if ($id > 0) {
    $conn = (require __DIR__ . '/db_conn.php');
    $conn->set_charset('utf8');
    $conn->begin_transaction();

    try {
        $r  = $conn->query("SELECT estado FROM ventas WHERE id_venta = $id FOR UPDATE");
        $vl = $r ? $r->fetch_assoc() : null;

        if (!$vl) {
            throw new Exception('La venta no existe.');
        }
        if ($vl['estado'] == '2') {
            throw new Exception('Esta venta ya estaba anulada.');
        }
        if ($vl['estado'] != '0') {
            throw new Exception('Esta venta ya fue facturada — no se puede anular directamente. Primero anula el comprobante emitido.');
        }

        // Si es un consumo de abarrotes de un empleado (ver inc/registrar_venta.php), y ese
        // movimiento ya tiene alguna cuota aplicada como descuento en una planilla, no se
        // puede anular así de simple (habría que revertir también el descuento y el pago
        // registrado).
        $rm  = $conn->query("SELECT id_movimiento FROM movimientos_empleado WHERE id_venta = $id");
        $mov = $rm ? $rm->fetch_assoc() : null;
        if ($mov) {
            $rc = $conn->query("SELECT COUNT(*) AS n FROM movimiento_cuotas WHERE id_movimiento = " . (int)$mov['id_movimiento'] . " AND id_detalle_aplicado IS NOT NULL");
            $aplicadas = $rc ? (int) $rc->fetch_assoc()['n'] : 0;
            if ($aplicadas > 0) {
                throw new Exception('Esta venta ya se descontó de una planilla del empleado — no se puede anular directamente.');
            }
        }

        $fecha = date('Y-m-d');

        // Revierte el stock que se descontó al registrar la venta — mismo patrón que
        // inc/registrar_venta.php al descontarlo (actualiza productos.stockp, que es el
        // contador real que usan tablet.php/venta.php), solo que sumando en vez de restando.
        $motivo_original = $conn->real_escape_string('v-' . $id);
        // También hay ingresos con ese motivo: productos quitados de una canasta al venderla
        // (volvieron al stock), que al anular se vuelven a descontar.
        $rs = $conn->query("SELECT producto, egreso, ingreso, fv FROM stock WHERE motivo = '$motivo_original'");
        while ($srow = $rs->fetch_assoc()) {
            $pid  = (int)$srow['producto'];
            $cant = round((float)$srow['egreso'] - (float)$srow['ingreso'], 3);
            $fv   = $conn->real_escape_string($srow['fv'] ?? '');
            if ($pid <= 0 || $cant == 0) continue;

            $conn->query("UPDATE productos SET stockp = ROUND(stockp + ($cant), 3) WHERE id_producto = $pid");
            $rsp      = $conn->query("SELECT stockp FROM productos WHERE id_producto = $pid");
            $stocktot = round(floatval($rsp->fetch_assoc()['stockp']), 3);

            $motivo_reverso = $conn->real_escape_string('EV-' . $id);
            $col = $cant > 0 ? 'ingreso' : 'egreso';
            $abs = abs($cant);
            $conn->query("INSERT INTO stock (producto, $col, motivo, stock, fv, stockt, fecha, estado)
                          VALUES ($pid, $abs, '$motivo_reverso', $stocktot, '$fv', $stocktot, '$fecha', '0')");
        }

        $conn->query("UPDATE ventas SET estado = '2' WHERE id_venta = $id");

        // Si en esta venta se entregó un premio TOP 50, vuelve a quedar pendiente
        // (su stock se devolvió arriba junto con el resto de movimientos 'v-<id>').
        try {
            require_once(__DIR__ . '/premios_helper.php');
            premio_liberar_de_venta($conn, $id);
        } catch (Throwable $e) { /* premios no instalados */ }

        if ($mov) {
            $conn->query("DELETE FROM movimiento_cuotas WHERE id_movimiento = " . (int)$mov['id_movimiento']);
            $conn->query("DELETE FROM movimientos_empleado WHERE id_movimiento = " . (int)$mov['id_movimiento']);
        }

        $conn->commit();
        $respuestaOk  = true;
        $mensajeError = 'ok';

    } catch (Exception $e) {
        $conn->rollback();
        $mensajeError = $e->getMessage();
    }

    $conn->close();
} else {
    $mensajeError = 'Falta indicar la venta a anular.';
}

ob_clean();
echo json_encode(['respuesta' => $respuestaOk, 'mensaje' => $mensajeError]);
