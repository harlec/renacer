-- Consumo propio (retiro de mercadería de los dueños): la venta descuenta stock y figura
-- en listados/reportes, pero NO es ingreso: no genera cobros (venta_pagos), no aparece
-- como pendiente en Caja ni como crédito, y se excluye de montos vendidos y utilidad.
-- Guarda el nombre del dueño que retira ('SUSAN' / 'ROBER'); NULL = venta normal.

ALTER TABLE ventas ADD COLUMN consumo_propio VARCHAR(20) NULL DEFAULT NULL;
