<?php
// Un cliente "fusionado" es un duplicado que ya se unió a otro cliente (principal).
// La fuente de verdad es la tabla cliente_fusiones (no clientes.estado). Si esa tabla
// aún no existe (migración sin correr), todo sigue funcionando como si no hubiera fusiones.

// Limpia un texto libre (nombre de cliente) ANTES de guardarlo: quita < > " ` y caracteres de
// control, con los que se inyecta HTML/JS (XSS). El nombre de un cliente lo escriben los
// vendedores y se muestra en decenas de pantallas de administración; limpiarlo al guardar
// protege todas a la vez. El apóstrofe se conserva (D'ANGELO es un nombre válido).
function texto_limpio($s, $max = 150)
{
    $s = preg_replace('/\s+/u', ' ', (string)$s);                 // saltos de línea/tabs -> espacio
    $s = trim(preg_replace('/[<>"`\x00-\x1F\x7F]/u', '', $s));
    return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
}

function cliente_conn_helper()
{
    $c = (require __DIR__ . '/db_conn.php');
    $c->set_charset('utf8');
    return $c;
}

// Ids de clientes que ya fueron fusionados en otro (y no se deshicieron).
function cliente_ids_fusionados(?mysqli $conn = null)
{
    static $cache = null;
    if ($cache !== null && $conn === null) return $cache;
    $propia = false;
    if ($conn === null) { $conn = cliente_conn_helper(); $propia = true; }
    $ids = [];
    try {
        $r = $conn->query("SELECT DISTINCT id_duplicado FROM cliente_fusiones WHERE deshecha = 0");
        while ($r && $x = $r->fetch_assoc()) $ids[] = (int)$x['id_duplicado'];
    } catch (Throwable $e) {
        $ids = [];
    }
    if ($propia) { $conn->close(); $cache = $ids; }
    return $ids;
}

// Si el cliente fue fusionado en otro, devuelve el id del principal; si no, el mismo id.
// Así, si alguien vuelve a escribir el nombre del duplicado, la venta va al cliente
// correcto en vez de recrear el duplicado.
function cliente_resolver_fusion(mysqli $conn, $id)
{
    $id = (int)$id;
    for ($i = 0; $i < 5; $i++) {
        try {
            $r = $conn->query("SELECT id_principal FROM cliente_fusiones WHERE id_duplicado = $id AND deshecha = 0 ORDER BY id_fusion DESC LIMIT 1");
            $row = $r ? $r->fetch_assoc() : null;
        } catch (Throwable $e) {
            return $id; // tabla aún no creada
        }
        if (!$row) break;
        $id = (int)$row['id_principal'];
    }
    return $id;
}
