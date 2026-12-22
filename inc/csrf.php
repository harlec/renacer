<?php
// Protección CSRF por verificación de ORIGEN (sin tokens: no hay que tocar el JavaScript de cada página).
//
// Ataque que evita: una página ajena (o un <img src=".../inc/borrar_venta.php?id=5">) hace que el
// navegador de alguien con sesión abierta envíe una petición al sistema; el navegador adjunta la
// cookie de sesión y la acción se ejecuta como si la hubiera hecho esa persona.
//
// Cómo: el navegador SIEMPRE manda Origin en los POST/fetch entre sitios, y Referer en casi todo;
// una página ajena no puede falsificar esas cabeceras. Se exige que, si vienen, apunten a este
// mismo sitio. Uso, al inicio de cada endpoint (antes de modificar nada):
//     require_once __DIR__ . '/csrf.php';                          // rechaza solo origen ajeno
//     require_once __DIR__ . '/csrf.php'; csrf_requerir_origen();   // además exige cabecera (endpoints
//                                                                   // que modifican datos por GET)
// Complemento: cookie de sesión SameSite=Lax (ver .user.ini).

// ¿La petición viene de este mismo sitio? true / false / null (no trae ni Origin ni Referer)
function csrf_mismo_origen() {
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    $host_sin_puerto = preg_replace('/:\d+$/', '', $host);
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $cab) {
        $url = $_SERVER[$cab] ?? '';
        if ($url === '') continue;
        if ($url === 'null') return false;           // origen opaco (iframe sandbox, data:...): ajeno
        $h = strtolower((string)parse_url($url, PHP_URL_HOST));
        $p = parse_url($url, PHP_URL_PORT);
        return $h !== '' && ($h . ($p ? ":$p" : '') === $host || $h === $host_sin_puerto);
    }
    return null;
}

function csrf_rechazar() {
    http_response_code(403);
    if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['respuesta' => false, 'ok' => false,
        'mensaje' => 'Petición bloqueada: no viene de este sistema. Recarga la página e inténtalo de nuevo.']);
    exit;
}

// Para endpoints que modifican datos por GET: tampoco se acepta una petición SIN cabeceras
// (un atacante puede suprimir el Referer; las llamadas legítimas desde las páginas siempre lo traen).
function csrf_requerir_origen() {
    if (csrf_mismo_origen() !== true) csrf_rechazar();
}

// Al incluirse: rechaza cualquier petición que declare venir de OTRO sitio.
if (csrf_mismo_origen() === false) csrf_rechazar();
