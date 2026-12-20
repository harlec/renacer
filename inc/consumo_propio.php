<?php
// Consumo propio (retiro de mercadería de los dueños). Ver sql/add_consumo_propio.sql.
// Solo los usuarios dueños pueden registrarlo; la venta descuenta stock pero no es ingreso.

const CONSUMO_PROPIO_USUARIOS = [2, 3, 4, 5];
const CONSUMO_PROPIO_DUENOS   = ['SUSAN' => 'Susan', 'ROBER' => 'Rober'];

function puede_consumo_propio($id_usuario) {
    return in_array((int)$id_usuario, CONSUMO_PROPIO_USUARIOS, true);
}

// Etiqueta para listados: "Consumo propio - Susan".
function consumo_propio_label($dueno) {
    $d = CONSUMO_PROPIO_DUENOS;
    return 'Consumo propio - ' . (array_key_exists($dueno, $d) ? $d[$dueno] : ucfirst(strtolower((string)$dueno)));
}

function consumo_propio_badge($dueno) {
    return '<span style="background:#e2d9f3;color:#4b2a85;font-size:10px;font-weight:700;padding:2px 6px;border-radius:8px;text-transform:uppercase">'
         . htmlspecialchars(consumo_propio_label($dueno)) . '</span>';
}
