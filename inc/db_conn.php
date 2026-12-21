<?php
// Devuelve una conexión mysqli NUEVA, configurada igual que Sdba (inc/sdba/sdba.php):
//  - errores mysqli como en PHP 7.4 (sin excepciones; el código revisa ->error / connect_error)
//  - sql_mode permisivo, igual en cualquier servidor (el sistema inserta '' en columnas
//    numéricas y fechas '0000-00-00', que el modo estricto de MySQL 5.7+/8 rechaza)
// Uso (require, no require_once: cada llamada devuelve una conexión nueva):
//     $conn = require __DIR__ . '/inc/db_conn.php';   // desde la raíz
//     $conn = require __DIR__ . '/db_conn.php';       // desde inc/
// Credenciales: inc/sdba/sdba_config.php (vía inc/db_cred.php).
if (!function_exists('db_nueva_conexion')) {
    function db_nueva_conexion() {
        $c = new mysqli(...(require __DIR__ . '/db_cred.php'));
        if (!$c->connect_error) $c->query("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
        return $c;
    }
}
return db_nueva_conexion();
