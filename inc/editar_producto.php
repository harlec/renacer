<?php
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);
session_start();
require_once __DIR__ . '/auth.php'; auth_requiere_admin();

include('sdba/sdba.php'); // include main file

$respuestaOk = false;
$mensajeError = 'hasta aca bien';
//$usuario = $_SESSION['id_usr'];

//if (isset($_POST) && !empty($_POST)) {
	$id = $_POST['id'];
	$nombre = $_POST['nombre'];
	$precio_v = $_POST['precio_v'];
	//$precio_c = $_POST['precio_c'];
	$unidad = $_POST['unidad'];
	$categoria = $_POST['categoria'];
	//$marca = $_POST['marca'];
	//$color = $_POST['color'];
	//$serie = $_POST['serie'];
	// $exonerada = $_POST['exonerada'];
	// $codigo = $_POST['codigo'];
	$stockn = $_POST['stock'];
	$id_vp = $_POST['id_vp'];
	$variante = (array)($_POST['variante'] ?? []); // (array): count(null) es error fatal en PHP 8
	$cantidadv = $_POST['cantidadv'];
	$preciov = $_POST['preciov'];
	$preciocv = $_POST['preciocv'] ?? [];
	$fecha = date("Y-m-d");

	// Precios y cantidades: '31,00' -> '31.00'; rechaza lo ambiguo ('3.5.00') antes de guardar nada
	require_once __DIR__ . '/numero.php';
	$errores = [];
	$precio_v  = num_campo($precio_v, 'Precio de venta', $errores);
	$precio_c  = num_campo($_POST['precio_c'] ?? '', 'Precio de compra', $errores);
	$cantidadv = num_lista($cantidadv, 'Cantidad de la presentación', $errores);
	$preciov   = num_lista($preciov, 'Precio de la presentación', $errores);
	$preciocv  = num_lista($preciocv, 'Costo de la presentación', $errores);
	if ($errores) num_rechazar($errores);

	$respuestaOk = true;
	require_once __DIR__ . '/precio_historial.php';
	$precios_antes = precio_hist_foto($id);
	//guardamos en tabla ventas

			$ventas = Sdba::table('productos');
			$ventas->where('id_producto', $id);
			$data = array('nom_prod'=>$nombre,'codigo_producto'=>'','precio_venta'=>$precio_v,'precio_compra'=>$precio_c,'unidad_prod'=>$unidad,'categoria'=>$categoria);
			$ventas->update($data);

			//insertamos las variantes
			$variantes = Sdba::table('variante_p');
				for ($i=0; $i < count($variante ) ; $i++) { 
					$data2 = array('id_vp'=>$id_vp[$i],'producto_vp'=>$id,'variante_vp'=>$variante[$i],'cantidad_vp'=>$cantidadv[$i],'precio_vp'=>$preciov[$i],'precioc_vp'=>$preciocv[$i] ?? 0,'state_vp'=>'1');
					$variantes->set($data2);
				}
				// Historial: registra cada precio de venta / costo que cambió con esta edición
				precio_hist_comparar($id, $precios_antes, precio_hist_foto($id), 'edicion');
				$respuestaOk = true;
				$mensajeError = 'entro';


		

//}		

		$salidaJson = array('respuesta' => $respuestaOk,
							'mensaje' => $mensajeError);

		echo json_encode($salidaJson);


?>