<?php
// Renueva la sesión (session_start refresca la cookie/archivo) y avisa si ya venció.
session_start();
header('Content-Type: application/json');
echo json_encode(array('ok' => !empty($_SESSION['ingress'])));
