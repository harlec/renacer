<?php
session_start();
require_once __DIR__ . '/auth.php'; auth_requiere_admin();

include('sdba/sdba.php'); // include main file

$respuestaOk = false;
$mensajeError = 'hasta aca bien';
//$usuario = $_SESSION['id_usr'];

//if (isset($_POST) && !empty($_POST)) {
	$id = $_POST['id'];
	require_once __DIR__ . '/cliente_helper.php';
	$cliente = strtoupper(texto_limpio($_POST['cliente'] ?? '')); // sin < > " (XSS)
	$documento = $_POST['documento'];
	$telefono = $_POST['telefono'];
	$email = $_POST['email'];

	
	$respuestaOk = true;

	$data = array('cliente'=> $cliente,'doc_identidad'=>$documento,'telefono'=>$telefono,'email'=>$email);
	
	//guardamos en tabla ventas
		
		$ventas = Sdba::table('clientes');
		$ventas->where('id_cliente',$id);
		$ventas->update($data);

		

//}		

		$salidaJson = array('respuesta' => $respuestaOk,
							'mensaje' => $mensajeError);

		echo json_encode($salidaJson);


?>