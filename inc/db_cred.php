<?php
// Credenciales de la BD para las conexiones mysqli directas, tomadas de la ÚNICA fuente:
// inc/sdba/sdba_config.php. Lo usa inc/db_conn.php: para conectar, usa ese
// ($conn = require __DIR__ . '/inc/db_conn.php';), que además configura la conexión.
// Mismo comportamiento de errores mysqli que en PHP 7.4 (8.1+ lanza excepciones por defecto).
mysqli_report(MYSQLI_REPORT_OFF);
if (!class_exists('Sdba_config')) require __DIR__ . '/sdba/sdba_config.php';
return [Sdba_config::$dbhost, Sdba_config::$dbuser, Sdba_config::$dbpass, Sdba_config::$dbname];
