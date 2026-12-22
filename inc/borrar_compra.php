<?php
ini_set('display_errors', '0'); // errores al log, no a la respuesta
ini_set('display_startup_errors', '0'); // errores al log, no a la respuesta
error_reporting(E_ALL);
session_start();
require_once __DIR__ . '/auth.php';
csrf_requerir_origen(); // modifica datos por GET: exige origen

include('sdba/sdba.php'); // include main file

$respuestaOk = false;
$mensajeError = 'hasta aca bien';
//$usuario = $_SESSION['id_usr'];

//if (isset($_POST) && !empty($_POST)) {
	$id = intval($_GET['id'] ?? 0);
	$respuestaOk = true;
	$fecha = date("Y-m-d");

	// Si ya estaba anulada no se vuelve a descontar el stock (doble clic / repetir la URL)
	$cchk = Sdba::table('compras');
	$cchk->where('id_compra', $id);
	$compra_actual = $cchk->get_one();
	if (!$compra_actual || $compra_actual['estado'] == '2') {
		echo json_encode(array('respuesta' => false, 'mensaje' => 'La compra no existe o ya estaba anulada.'));
		exit;
	}

	$deventa = Sdba::table('stock');
	$deventa->where('motivo','c-'.$id);
	$vdl = $deventa->get();

	foreach ($vdl as $value) {
		$producto = $value['producto'];

		$stock = Sdba::table('stock');
		$stock->where('producto',$producto);
		$stock->order_by('id_stock','desc');
		$stockl = $stock->get_one();
		// floatval, no (int): los productos por kilo tienen stock con decimales
		$cstock = isset($stockl['stockt']) ? floatval($stockl['stockt']) : 0;
		$nstockt = round($cstock - floatval($value['ingreso']), 3); //stock total x producto
		$motivo = 'EC-'.$id;
		$datas = array('id_stock'=>'','producto'=>$producto,'egreso'=>$value['ingreso'],'motivo'=>$motivo,'stock'=>$nstockt,'fv'=>'','stockt'=>$nstockt,'fecha'=>$fecha, 'estado'=>'0');
		$stock->insert($datas);

		$productos = Sdba::table('productos');
		$productos->where('id_producto',$producto);
		$productos->update(array('stockp'=>$nstockt));
		
	}

	//regresamos el stock de la venta
	

			
			$compras = Sdba::table('compras');
			$compras->where('id_compra',$id);
			$data = array('estado'=>'2');
			$compras->update($data);

			// el flete de esta compra deja de contar como gasto
			$gflete = Sdba::table('gastos');
			$gflete->where('compra',$id);
			$gflete->update(array('estado'=>'2'));
			
				$respuestaOk = true;
				$mensajeError = 'entro';


		

//}		

		$salidaJson = array('respuesta' => $respuestaOk,
							'mensaje' => $mensajeError);

		echo json_encode($salidaJson);


?>