<?php
// Control de acceso para los endpoints de inc/ (los llama el navegador por AJAX o formulario).
// Incluir justo después de session_start():
//     require_once __DIR__ . '/auth.php';                          // cualquier usuario con sesión
//     require_once __DIR__ . '/auth.php'; auth_requiere_admin();   // solo administradores
// Si no hay sesión responde JSON con respuesta=false y corta la ejecución. Usa HTTP 200 a
// propósito: los $.ajax existentes leen el mensaje en su success en vez de fallar en silencio.
// Las preventas públicas (cliente por DNI) NO usan esto: tienen su propio inc/preventa_control.php.

if (session_status() === PHP_SESSION_NONE) session_start();

// CSRF: rechaza peticiones que declaran venir de otro sitio (ver csrf.php)
require_once __DIR__ . '/csrf.php';

function auth_rechazar($mensaje, $extra = []) {
    if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['respuesta' => false, 'ok' => false, 'mensaje' => $mensaje], $extra));
    exit;
}

function auth_requiere_admin() {
    if (($_SESSION['type'] ?? '') !== 'admin') auth_rechazar('No autorizado: solo administradores.');
}

if (empty($_SESSION['ingress']) || empty($_SESSION['id_usr'])) {
    auth_rechazar('Tu sesión expiró. Inicia sesión de nuevo; no se guardó ningún cambio.', ['sesion_expirada' => true]);
}
