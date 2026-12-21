-- ============================================================
-- DIAGNÓSTICO (solo lectura, no cambia nada): números guardados como texto.
-- Contexto: variante_p.precio_vp tiene valores como '31,00', '20 ', '' y '3.5.00'
-- (salieron como advertencias al ejecutar add_precio_historial.sql). En PHP 8 hacer
-- cuentas con '' o dividir entre una cantidad 0 es error fatal: así se cayó venta.php.
-- Ejecutar cada consulta en phpMyAdmin y revisar los resultados antes de limpiar.
-- ============================================================

-- 1) ¿Qué columnas numéricas están definidas como TEXTO? (deberían ser DECIMAL)
SELECT TABLE_NAME AS tabla, COLUMN_NAME AS columna, COLUMN_TYPE AS tipo
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND DATA_TYPE IN ('varchar', 'char', 'text', 'tinytext')
  AND COLUMN_NAME REGEXP 'precio|costo|cantidad|stock|total|monto|importe|saldo|ingreso|egreso'
ORDER BY tabla, columna;

-- 2) Variantes con precio, costo o cantidad que no son un número limpio (o cantidad 0).
--    Columna "problema" explica cada caso. Los vacíos y '31,00' se pueden corregir solos;
--    los ambiguos como '3.5.00' hay que decidirlos a mano.
SELECT vp.id_vp, p.id_producto, p.nom_prod AS producto, v.variante,
       vp.cantidad_vp, vp.precio_vp, vp.precioc_vp,
       CONCAT_WS(' · ',
         IF(TRIM(vp.precio_vp) = '', 'precio vacío', NULL),
         IF(TRIM(vp.precio_vp) <> '' AND TRIM(vp.precio_vp) NOT REGEXP '^-?[0-9]+([.][0-9]+)?$', 'precio mal escrito', NULL),
         IF(CAST(vp.precioc_vp AS CHAR) NOT REGEXP '^-?[0-9]+([.][0-9]+)?$', 'costo mal escrito', NULL),
         IF(TRIM(CAST(vp.cantidad_vp AS CHAR)) NOT REGEXP '^[0-9]+([.][0-9]+)?$', 'cantidad mal escrita', NULL),
         IF(vp.cantidad_vp + 0 = 0, 'cantidad 0 (rompe la división en venta.php)', NULL)
       ) AS problema
FROM variante_p vp
LEFT JOIN productos p ON p.id_producto = vp.producto_vp
LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
WHERE TRIM(vp.precio_vp) NOT REGEXP '^-?[0-9]+([.][0-9]+)?$'
   OR CAST(vp.precioc_vp AS CHAR) NOT REGEXP '^-?[0-9]+([.][0-9]+)?$'
   OR TRIM(CAST(vp.cantidad_vp AS CHAR)) NOT REGEXP '^[0-9]+([.][0-9]+)?$'
   OR vp.cantidad_vp + 0 = 0
ORDER BY p.nom_prod, vp.id_vp;

-- 3) Productos con precio de venta / compra que no son un número limpio.
SELECT id_producto, nom_prod AS producto, estado, precio_venta, precio_compra
FROM productos
WHERE TRIM(CAST(precio_venta AS CHAR)) NOT REGEXP '^-?[0-9]+([.][0-9]+)?$'
   OR TRIM(CAST(precio_compra AS CHAR)) NOT REGEXP '^-?[0-9]+([.][0-9]+)?$'
ORDER BY nom_prod;

-- 4) Verificar que add_precio_historial.sql se ejecutó COMPLETO
--    (deben salir 4 grupos 'inicial' y las 2 columnas costo_unit / costo_nivel).
SELECT origen, tipo, IF(id_vp IS NULL, 'producto', 'variante') AS nivel, COUNT(*) AS filas
FROM precio_historial GROUP BY origen, tipo, nivel;
SHOW COLUMNS FROM detalle_ventas LIKE 'costo%';
