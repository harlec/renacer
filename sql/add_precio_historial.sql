-- ============================================================
-- Migración: historial de precios y costo congelado por venta.
--  1) precio_historial: cada cambio de precio de venta o de costo (producto o variante),
--     con valor anterior, nuevo, origen (edicion / compra / canasta), compra de referencia,
--     usuario y fecha. Lo escribe inc/precio_historial.php.
--  2) detalle_ventas.costo_unit / costo_nivel: costo por UNIDAD BASE vigente al momento de la
--     venta, para que la utilidad de un mes ya cerrado no cambie cuando cambia el costo hoy.
--     Ventas anteriores a esta migración quedan en NULL y el reporte las sigue calculando
--     con el costo vigente (como hasta ahora).
-- El código funciona aunque esta migración aún no se haya ejecutado (solo no guarda nada).
-- Ejecutar una sola vez en la base de datos.
-- ============================================================
CREATE TABLE IF NOT EXISTS `precio_historial` (
  `id_hist`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_producto`     INT NOT NULL,
  `id_vp`           INT NULL COMMENT 'NULL = precio del producto (productos.precio_venta / precio_compra)',
  `tipo`            ENUM('venta','costo') NOT NULL,
  `precio_anterior` DECIMAL(12,4) NULL COMMENT 'NULL = primer precio registrado',
  `precio_nuevo`    DECIMAL(12,4) NOT NULL,
  `origen`          VARCHAR(20) NOT NULL COMMENT 'inicial | edicion | compra | compra_recalculo | canasta',
  `referencia`      INT NULL COMMENT 'id_compra cuando origen es compra',
  `usuario`         INT NULL,
  `fecha`           DATETIME NOT NULL,
  PRIMARY KEY (`id_hist`),
  KEY `idx_producto_fecha` (`id_producto`, `fecha`),
  KEY `idx_vp_fecha` (`id_vp`, `fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Foto inicial: los precios vigentes hoy quedan como punto de partida del historial.
INSERT INTO precio_historial (id_producto, id_vp, tipo, precio_anterior, precio_nuevo, origen, fecha)
SELECT producto_vp, id_vp, 'venta', NULL, precio_vp, 'inicial', NOW() FROM variante_p WHERE precio_vp > 0;
INSERT INTO precio_historial (id_producto, id_vp, tipo, precio_anterior, precio_nuevo, origen, fecha)
SELECT producto_vp, id_vp, 'costo', NULL, precioc_vp, 'inicial', NOW() FROM variante_p WHERE precioc_vp > 0;
INSERT INTO precio_historial (id_producto, id_vp, tipo, precio_anterior, precio_nuevo, origen, fecha)
SELECT id_producto, NULL, 'venta', NULL, precio_venta, 'inicial', NOW() FROM productos WHERE precio_venta > 0;
INSERT INTO precio_historial (id_producto, id_vp, tipo, precio_anterior, precio_nuevo, origen, fecha)
SELECT id_producto, NULL, 'costo', NULL, precio_compra, 'inicial', NOW() FROM productos WHERE precio_compra > 0;

ALTER TABLE `detalle_ventas`
    ADD COLUMN `costo_unit` DECIMAL(12,4) NULL
        COMMENT 'Costo por unidad base al momento de la venta (NULL = venta anterior a la migración o sin costo conocido)',
    ADD COLUMN `costo_nivel` TINYINT NULL
        COMMENT '0 = costo de la variante (precioc_vp), 1 = estimado con la última compra';

-- Si aún no se ejecutó sql/add_fecha_actualizacion_costo.sql, ejecútalo también:
-- inc/precio_historial.php ahora mantiene esa fecha al día.
