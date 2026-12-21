<?php
// Normaliza números escritos a mano en formularios antes de guardarlos.
// Motivo: variante_p.precio_vp y otros se guardaban como texto tal cual se escribía
// ('31,00', '20 ', '3.5.00', ''), y en PHP 8 hacer cuentas con eso es error fatal
// (así se cayó venta.php). Mejor rechazarlo al guardar que descubrirlo al vender.

// Devuelve el número como texto normalizado ('31.00'), '0' si viene vacío, o null si es inválido.
//   '31,00' -> '31.00'   ' 20 ' -> '20'   '1,250.50' -> '1250.50'   '' -> '0'   '3.5.00' -> null
function num_normalizar($v) {
    if ($v === null) return '0';
    $s = preg_replace('/\s+/u', '', (string)$v);
    if ($s === '') return '0';
    $coma = strpos($s, ',') !== false;
    $punto = strpos($s, '.') !== false;
    if ($coma && !$punto && substr_count($s, ',') === 1) $s = str_replace(',', '.', $s); // decimal con coma
    elseif ($coma && $punto) $s = str_replace(',', '', $s);                               // coma de miles
    return preg_match('/^-?(\d+(\.\d+)?|\.\d+)$/', $s) ? $s : null;
}

// Normaliza UN campo. Devuelve el valor normalizado; si es inválido lo deja como vino y
// agrega el error a $errores.
function num_campo($valor, $etiqueta, array &$errores) {
    $n = num_normalizar($valor);
    if ($n === null) { $errores[] = "$etiqueta: '$valor'"; return $valor; }
    return $n;
}

// Normaliza una lista (los campos "xxx[]" de las variantes). $etiqueta recibe el n° de fila.
function num_lista($lista, $etiqueta, array &$errores) {
    $out = [];
    foreach ((array)$lista as $k => $v) $out[$k] = num_campo($v, $etiqueta . ' (fila ' . ((int)$k + 1) . ')', $errores);
    return $out;
}

// Responde el error al formulario (mismo formato JSON que los endpoints de productos) y corta.
function num_rechazar($errores) {
    echo json_encode(['respuesta' => false,
        'mensaje' => 'Revisa estos números (usa punto para decimales, ej. 3.50): ' . implode(' · ', $errores)]);
    exit;
}
