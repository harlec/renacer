-- Premios TOP 50 (premios.php). Ejecutar una sola vez en la base de datos.
--  * premio_tipos/premio_items: qué lleva cada premio (Premio 1 = 10 cupos, Premio 2 = 40).
--  * premio_ajustes: ajustes manuales del ranking (incluir / excluir a un cliente) y quién
--    fue elegido para el Premio 1.
--  * premio_asignaciones: premio asignado a un cliente (una sola vez por campaña). Asignar NO
--    toca el stock: en la próxima venta del cliente (inc/registrar_venta.php) se entrega, se
--    descuenta su stock con el motivo de la venta ('v-<id>') y queda en id_venta_entrega; el
--    ticket de esa venta (recibo.php) muestra el mensaje. Anular la venta devuelve el stock y
--    el premio vuelve a quedar pendiente.

CREATE TABLE IF NOT EXISTS premio_tipos (
  id_tipo INT NOT NULL PRIMARY KEY,
  nombre VARCHAR(50) NOT NULL,
  cupos INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

INSERT IGNORE INTO premio_tipos (id_tipo, nombre, cupos) VALUES (1, 'PREMIO 1', 10), (2, 'PREMIO 2', 40);

CREATE TABLE IF NOT EXISTS premio_items (
  id_item INT AUTO_INCREMENT PRIMARY KEY,
  id_tipo INT NOT NULL,
  id_producto INT NOT NULL,
  id_vp INT NOT NULL,
  cantidad DECIMAL(10,3) NOT NULL DEFAULT 1,
  KEY idx_premio_items_tipo (id_tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS premio_ajustes (
  campania VARCHAR(30) NOT NULL,
  id_cliente INT NOT NULL,
  accion VARCHAR(10) NULL,              -- 'incluir' | 'excluir' | NULL
  premio1 TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (campania, id_cliente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS premio_asignaciones (
  id_asig INT AUTO_INCREMENT PRIMARY KEY,
  campania VARCHAR(30) NOT NULL,
  id_cliente INT NOT NULL,
  id_tipo INT NOT NULL,
  posicion INT NOT NULL DEFAULT 0,
  compras DECIMAL(12,2) NOT NULL DEFAULT 0,
  items TEXT NOT NULL,                  -- JSON: lo que se entregó (se llena al entregar)
  fecha DATETIME NOT NULL,
  usuario INT NULL,
  id_venta_entrega INT NULL,
  fecha_entrega DATETIME NULL,
  UNIQUE KEY uq_premio_cliente (campania, id_cliente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
