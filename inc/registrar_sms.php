<?php
require_once __DIR__ . '/auth.php';
csrf_requerir_origen(); // modifica datos por GET: exige origen
ini_set('display_errors', '0'); // errores al log, no a la respuesta
ini_set('display_startup_errors', '0'); // errores al log, no a la respuesta
error_reporting(E_ALL);


include('sdba/sdba.php'); // include main file

$respuestaOk = false;
$mensajeError = 'hasta aca bien';
//$usuario = $_SESSION['id_usr'];


$mensaje = $_GET['mensaje'];
$sender = $_GET['sender'];

/*$mensaje = 'sms_prueba_web_no_valido';
$sender = 'hugo romero';*/

$sms = Sdba::table('sms');
$data = array('id_sms'=>'','sms'=>$mensaje,'otro'=>$sender);
$sms->insert($data);


//if (isset($_POST) && !empty($_POST)) {
/*
	$cliente = $_POST['cliente'];
	$documento = $_POST['documento'];
	$telefono = $_POST['telefono'];
	$email = $_POST['email'];

	//verificar si usuario existe
	$usuarios = Sdba::table('clientes');
	$usuarios->where('doc_identidad', $documento);
	$usuario1 = $usuarios->get_one();
	if ($usuario1) {
		$respuestaOk = false;
		$mensajeError = 'Usuario tomado, Escoge otro usuario';
	}
	else{

		$respuestaOk = true;
		//guardamos en tabla ventas
			
			$ventas = Sdba::table('clientes');
			$data = array('id_cliente'=>'','cliente'=> $cliente,'doc_identidad'=>$documento,'telefono'=>$telefono,'email'=>$email,'estado'=>'1');
			$ventas->insert($data);
			$venta_id = $ventas->insert_id();
			if ($venta_id) {
				$respuestaOk = true;
				$mensajeError = 'entro';
			}
	}


		

//}		

		$salidaJson = array('respuesta' => $respuestaOk,
							'mensaje' => $mensajeError);

		echo json_encode($salidaJson);*/


?>