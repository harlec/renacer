-- Canastas: un producto (productos.es_canasta = 1) que se ARMA con otros productos.
--  * Armar N canastas descuenta sus productos del stock y suma N al stock de la canasta.
--  * Desarmar devuelve los productos al stock y resta de la canasta.
--  * En venta.php la canasta se vende como una sola línea (así sale en boleta/factura), y se
--    puede modificar al momento: los productos quitados vuelven al stock y los agregados se
--    descuentan, todo con motivo 'v-<id_venta>' para que la anulación los revierta.
-- Administrable desde canastas.php. Ejecutar manualmente en la BD antes de usarlo.

ALTER TABLE productos
    ADD COLUMN es_canasta TINYINT(1) NOT NULL DEFAULT 0;

-- Receta: qué lleva cada canasta. cantidad está en unidades de la presentación (id_vp),
-- p.ej. 2 x "LECHE GLORIA LATA" o 1 x "PANETÓN CAJA".
CREATE TABLE IF NOT EXISTS canasta_items (
  id_item INT AUTO_INCREMENT PRIMARY KEY,
  id_canasta INT NOT NULL,
  id_producto INT NOT NULL,
  id_vp INT NOT NULL,
  cantidad DECIMAL(10,3) NOT NULL DEFAULT 1,
  KEY idx_canasta_items_canasta (id_canasta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Historial de armado / desarmado.
CREATE TABLE IF NOT EXISTS canasta_movimientos (
  id_mov INT AUTO_INCREMENT PRIMARY KEY,
  id_canasta INT NOT NULL,
  tipo VARCHAR(10) NOT NULL,            -- 'armar' | 'desarmar'
  cantidad INT NOT NULL,
  fecha DATETIME NOT NULL,
  usuario INT NULL,
  KEY idx_canasta_mov_canasta (id_canasta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Cambios hechos a una canasta al venderla. cantidad = por canasta (en unidades de id_vp);
-- precio = precio de esa presentación al momento de la venta.
CREATE TABLE IF NOT EXISTS detalle_venta_canasta (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_venta INT NOT NULL,
  id_detalle INT NOT NULL,
  id_canasta INT NOT NULL,
  tipo VARCHAR(10) NOT NULL,            -- 'quita' | 'agrega'
  id_producto INT NOT NULL,
  id_vp INT NOT NULL,
  cantidad DECIMAL(10,3) NOT NULL,
  precio DECIMAL(10,2) NOT NULL DEFAULT 0,
  KEY idx_dvc_venta (id_venta),
  KEY idx_dvc_detalle (id_detalle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
