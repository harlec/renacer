<?php

ini_set('display_errors', '0'); // errores al log, no a la respuesta
ini_set('display_startup_errors', '0'); // errores al log, no a la respuesta
error_reporting(E_ALL);

session_start();
require_once __DIR__ . '/auth.php';
$id_usuario = $_SESSION['id_usr']; 
//$tienda = $_SESSION['tienda'];

include('sdba/sdba.php'); // include main file
include('config_facturacion.php');

define('MONTO_MAXIMO_PROFORMA', 700);

$respuestaOk = false;
$mensajeError = 'hasta aca bien';
$venta_id = null;
//$usuario = $_SESSION['id_usr'];

if (isset($_POST) && !empty($_POST)) {

	$fecha = $_POST['fecha'];
	$cliente = $_POST['cliente'];
	$tipo = $_POST['tipo'];
	$fecha_ope = date("Y-m-d H:i:s");
	$id_p = (array)($_POST['id_pro'] ?? []); // (array): count(null) es error fatal en PHP 8
	$fv= $_POST['fv'];
	$precio = $_POST['precio'];
	$cantidad = $_POST['cantidad'];
	//$monto = $_POST['monto'];
	$total = $_POST['total'];
	$total_pre = $_POST['total_pre'];
	$respuestaOk = true;

	//validamos el monto individual de la proforma
	if ($respuestaOk && (float)$total >= MONTO_MAXIMO_PROFORMA) {
		$respuestaOk = false;
		$mensajeError = 'El monto de la proforma no puede ser mayor o igual a S/ ' . number_format(MONTO_MAXIMO_PROFORMA, 2);
	}

	//validamos el acumulado diario de proformas contra el tope configurado
	if ($respuestaOk) {
		$tope_diario = (float) get_config('monto_maximo_proforma_diario', '0');
		if ($tope_diario > 0) {
			$hoy = date('Y-m-d');
			$acumulado = Sdba::table('proforma');
			$acumulado->where('fecha_ope', $hoy . ' 00:00:00', false, false, 'AND', '>=');
			$acumulado->where('fecha_ope', $hoy . ' 23:59:59', false, false, 'AND', '<=');
			$acumulado->where('estado', '1', false, false, 'AND', '!=');
			$total_hoy = (float) $acumulado->sum('total');

			if ($total_hoy + (float)$total > $tope_diario) {
				$respuestaOk = false;
				$mensajeError = 'Se alcanzó el monto máximo acumulado de proformas del día (S/ ' . number_format($tope_diario, 2) . '). Acumulado actual: S/ ' . number_format($total_hoy, 2);
			}
		}
	}

	//guardamos en tabla ventas

	if ($respuestaOk && !empty($fecha) && !empty($id_p) && !empty($total_pre)) {
			
			$ventas = Sdba::table('proforma');
			$data = array('id_venta'=>'','fecha'=> $fecha,'fecha_ope'=>$fecha_ope,'total'=>$total,'cliente'=>$cliente,'usuario'=>$id_usuario,'tipo'=>$tipo,'estado'=>'0');
			$ventas->insert($data);
			$venta_id = $ventas->insert_id();
			if ($venta_id) {
				$respuestaOk = true;
				$mensajeError = 'entro';
			}
			//guardamos en tabla detalle de venta
			for ($i=0; $i < count($id_p) ; $i++) { 

				//calculamos la comision
				$productos = Sdba::table('productos');
				$productos->where('id_producto', $id_p[$i]); //agregado para corregir error de categorias
				$pl = $productos->get_one();


				//guardamos el detalle de las ventas
				$dventas = Sdba::table('detalle_proforma');
				$ddata = array('id_detalle'=>'','venta'=>$venta_id,'producto'=>$id_p[$i],'cantidad'=>$cantidad[$i],'precio'=>$precio[$i],'total'=>$total_pre[$i],'estado'=>'0');
				$dventas->insert($ddata);


				//ya no actualizamos el stock ---by Hugo

				// //actualizamos el stock total
				// $stock = Sdba::table('stock');
				// $stock->where('producto',$id_p[$i]);
				// $stock->order_by('id_stock','desc');
				// $stockl = $stock->get_one();
				// $cstock = $stockl['stockt'];
				// $stocktot = $cstock - $cantidad[$i];

				// //actualizamos el stock por lote
				// $stock->reset();
				// $stock->where('producto',$id_p[$i])->and_where('fv =',$fv[$i]);
				// $stock->order_by('id_stock','desc');
				// $stockl = $stock->get_one();
				// $cstock = $stockl['stock'];
				// $nstock = $cstock - $cantidad[$i];

				// $motivo = 'v-'.$venta_id;
				// $datas = array('id_stock'=>'','producto'=>$id_p[$i],'egreso'=>$cantidad[$i],'motivo'=>$motivo,'stock'=>$nstock,'fv'=>$fv[$i],'stockt'=>$stocktot,'fecha'=>$fecha, 'estado'=>'0');
				// $stock->insert($datas);

				// //actualizamos la variacion
				// $variacion = Sdba::table('variantes');
				// $variacion->where('producto',$id_p[$i])->and_where('variante',$fv[$i]);
				// $vr = $variacion->get_one();
				// $idvr = $vr['id_variante'];
				// $datava = array('id_variante'=>$idvr,'producto'=>$id_p[$i],'variante'=>$fv[$i], 'stock'=>$nstock);
				// $variacion->set($datava);
			}	

	}


		

}		

		$salidaJson = array('respuesta' => $respuestaOk,
							'mensaje' => $mensajeError,
							'venta_id' => $venta_id);

		echo json_encode($salidaJson);


?>