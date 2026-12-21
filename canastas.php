<?php
include('inc/control.php');
$es_admin = ($_SESSION['type'] ?? '') === 'admin';

$conn = (require __DIR__ . '/inc/db_conn.php');
$conn->set_charset('utf8');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$migrada = false;
try {
    $rc = $conn->query("SHOW COLUMNS FROM productos LIKE 'es_canasta'");
    $migrada = $rc && $rc->num_rows > 0;
} catch (Throwable $e) {}

$canastas = [];
$catalogo = [];
$categorias_l = '';
$movs = [];

if ($migrada) {
    // Canastas con su receta: costo, valor de los productos sueltos y cuántas más se pueden armar
    $r = $conn->query("SELECT p.id_producto, p.nom_prod, p.stockp, p.estado, p.precio_compra,
                              (SELECT precio_vp FROM variante_p WHERE producto_vp = p.id_producto ORDER BY id_vp LIMIT 1) AS precio
                       FROM productos p WHERE p.es_canasta = 1 ORDER BY p.estado DESC, p.nom_prod");
    while ($r && $row = $r->fetch_assoc()) {
        // precio_vp se guarda como texto ('' / '31,00'): número desde aquí, para que las cuentas
        // y number_format de abajo no den error fatal en PHP 8
        $row['precio'] = floatval($row['precio']);
        $row['stockp'] = floatval($row['stockp']);
        $canastas[(int)$row['id_producto']] = $row + ['items' => [], 'valor' => 0, 'costo' => 0, 'posibles' => null];
    }

    if ($canastas) {
        $ids = implode(',', array_keys($canastas));
        $ri = $conn->query("SELECT ci.id_canasta, ci.id_producto, ci.cantidad, p.nom_prod, p.stockp, v.variante,
                                   vp.cantidad_vp, vp.precio_vp, vp.precioc_vp
                            FROM canasta_items ci
                            JOIN productos p ON p.id_producto = ci.id_producto
                            JOIN variante_p vp ON vp.id_vp = ci.id_vp
                            LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
                            WHERE ci.id_canasta IN ($ids) ORDER BY ci.id_item");
        $necesita = []; // [canasta][producto] = unidades base por canasta
        while ($ri && $it = $ri->fetch_assoc()) {
            $cid = (int)$it['id_canasta'];
            $canastas[$cid]['items'][] = $it;
            // floatval: precios guardados como texto ('' o '31,00') son error fatal en PHP 8
            $canastas[$cid]['valor'] += floatval($it['cantidad']) * floatval($it['precio_vp']);
            $canastas[$cid]['costo'] += floatval($it['cantidad']) * floatval($it['precioc_vp']);
            $pid = (int)$it['id_producto'];
            $necesita[$cid][$pid] = ($necesita[$cid][$pid] ?? 0) + floatval($it['cantidad']) * (floatval($it['cantidad_vp']) ?: 1);
            $necesita[$cid]['_stock'][$pid] = floatval($it['stockp']);
        }
        foreach ($necesita as $cid => $prods) {
            $stocks = $prods['_stock']; unset($prods['_stock']);
            $min = null;
            foreach ($prods as $pid => $base) {
                $pos = $base > 0 ? floor(($stocks[$pid] + 1e-9) / $base) : 0;
                $min = $min === null ? $pos : min($min, $pos);
            }
            $canastas[$cid]['posibles'] = max(0, (int)$min);
        }
    }

    // Catálogo de presentaciones (variantes) para armar la receta: las mismas que lista venta.php
    // (variante_p de productos activos), sin canastas. Precio = precio de la variante.
    $rp = $conn->query("SELECT vp.id_vp, vp.cantidad_vp, vp.precio_vp, vp.precioc_vp,
                               p.codigo_producto, p.nom_prod, p.stockp, v.variante
                        FROM variante_p vp
                        JOIN productos p ON p.id_producto = vp.producto_vp
                        LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
                        WHERE p.estado = '1' AND IFNULL(p.es_canasta, 0) = 0
                        ORDER BY p.nom_prod, vp.cantidad_vp");
    if (!$rp) error_log('canastas.php catálogo: ' . $conn->error);
    while ($rp && $row = $rp->fetch_assoc()) {
        $cvp = floatval($row['cantidad_vp']) ?: 1;
        $catalogo[] = [
            'id_vp'     => (int)$row['id_vp'],
            'nombre'    => trim($row['codigo_producto'] . ' ' . $row['nom_prod']),
            'variante'  => $row['variante'] . '(' . floatval($row['cantidad_vp']) . ')',
            'precio'    => floatval($row['precio_vp']),
            'costo'     => floatval($row['precioc_vp']),
            'stock'     => round(floatval($row['stockp']) / $cvp, 3),
        ];
    }

    $rcat = $conn->query("SELECT id_categoria, nom_cat FROM categorias ORDER BY nom_cat");
    while ($rcat && $c = $rcat->fetch_assoc()) {
        $sel = stripos($c['nom_cat'], 'canasta') !== false ? ' selected' : '';
        $categorias_l .= '<option value="' . (int)$c['id_categoria'] . '"' . $sel . '>' . h($c['nom_cat']) . '</option>';
    }

    $rm = $conn->query("SELECT m.*, p.nom_prod, u.usuario AS nom_usuario
                        FROM canasta_movimientos m
                        JOIN productos p ON p.id_producto = m.id_canasta
                        LEFT JOIN usuarios u ON u.id_usuario = m.usuario
                        ORDER BY m.id_mov DESC LIMIT 30");
    while ($rm && $row = $rm->fetch_assoc()) $movs[] = $row;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="UTF-8">
	<title>Canastas</title>
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php $v = '20261210'; ?>
	<link rel="stylesheet" type="text/css" href="/assets/css/bootstrap.min.css">
	<link rel="stylesheet" type="text/css" href="/assets/css/custom.css?v=<?= $v ?>">
	<link rel="stylesheet" type="text/css" href="https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/7.0.5/sweetalert2.min.css">
	<link rel="stylesheet" type="text/css" href="/assets/css/select2.min.css?v=<?= $v ?>">
	<style>
		.num { text-align: right; white-space: nowrap; }
		#receta td { vertical-align: middle; }
		#receta input { width: 70px; }
		.inactiva { opacity: .55; }

		.cn-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
		.cn-resumen { display: flex; gap: 18px; flex-wrap: wrap; color: #555; }
		.cn-resumen b { color: #222; }

		.cn-card { border: 1px solid #e3e3e3; border-left: 4px solid #ff8101; border-radius: 6px; background: #fff; padding: 14px 16px; margin-bottom: 14px; }
		.cn-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
		.cn-nombre { font-size: 17px; font-weight: bold; text-transform: uppercase; }
		.cn-precio { font-size: 20px; color: #ff8101; font-weight: bold; margin-top: 2px; }
		.cn-stock { text-align: center; min-width: 80px; }
		.cn-stock-num { font-size: 30px; font-weight: bold; line-height: 1; color: #3c763d; }
		.cn-stock-num.cero { color: #bbb; }
		.cn-stock-lbl { font-size: 11px; color: #888; text-transform: uppercase; }

		.cn-items { margin: 12px 0; display: flex; flex-wrap: wrap; gap: 6px; }
		.cn-chip { background: #f4f4f4; border: 1px solid #e6e6e6; border-radius: 14px; padding: 3px 10px; font-size: 12px; }
		.cn-chip small { color: #888; }

		.cn-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; border-top: 1px solid #eee; padding-top: 10px; }
		.cn-stats > div { display: flex; flex-direction: column; }
		.cn-stats span { font-size: 11px; color: #888; text-transform: uppercase; }
		.cn-stats b { font-size: 15px; }
		.cn-stats small { font-size: 11px; color: #888; }
		@media (max-width: 900px) { .cn-stats { grid-template-columns: repeat(2, 1fr); } }

		.cn-acciones { margin-top: 12px; display: flex; gap: 6px; flex-wrap: wrap; }
	</style>
</head>
<body class="mobile dashboard">
<div class="">
	<nav class="navbar navbar-inverse navbar-fixed-top">
		<div class="">
			<div class="navbar-header">
				<button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#navbar" aria-expanded="false" aria-controls="navbar">
					<span class="sr-only">Toggle navigation</span><span class="icon-bar"></span><span class="icon-bar"></span><span class="icon-bar"></span>
				</button>
				<a class="navbar-brand" href="#"><img class="img-responsive logo" src="/assets/img/harlec-sistema.png"></a>
			</div>
			<?php menu('3'); ?>
		</div>
		<div class="submenu">
			<ul class="subtop-tabs">
				<li><a href="agregar_producto.php">Registrar producto</a></li>
				<li><a href="ver_productos.php">Listar productos</a></li>
				<li><a href="categorias.php">Categorías</a></li>
				<li><a href="variantes.php">Variantes</a></li>
				<li class="active"><a href="canastas.php">Canastas</a></li>
			</ul>
		</div>
	</nav>
	<div class="kbg">
		<div class="cuerpo">
			<div class="titulo">
				<h3>Canastas</h3>
			</div>
			<div class="container-fluid">
				<div class="panel panel-default pa"><div class="panel-body">
				<?php if (!$migrada): ?>
					<div class="alert alert-warning">Falta ejecutar <code>sql/add_canastas.sql</code> en la base de datos.</div>
				<?php else: ?>
					<?php
						$tot_armadas = 0; $tot_valor_stock = 0;
						foreach ($canastas as $c) { $tot_armadas += $c['stockp']; $tot_valor_stock += $c['stockp'] * $c['precio']; }
					?>
					<div class="cn-toolbar">
						<div class="cn-resumen">
							<span><b><?= count($canastas) ?></b> tipo(s)</span>
							<span><b><?= floatval($tot_armadas) ?></b> armadas</span>
							<span>Valor en canastas: <b>S/ <?= number_format($tot_valor_stock, 2) ?></b></span>
						</div>
						<?php if ($es_admin): ?>
						<button id="nueva" class="btn btn-success">+ Nueva canasta</button>
						<?php endif; ?>
					</div>

					<?php if (!$canastas): ?>
						<p class="text-muted" style="margin-top:20px">Aún no hay canastas. Crea una con <b>+ Nueva canasta</b>, luego <b>Armar</b> las que tengas listas.</p>
					<?php endif; ?>

					<?php foreach ($canastas as $c):
						$ganancia = $c['precio'] - $c['costo'];
						$margen   = $c['precio'] > 0 ? round($ganancia / $c['precio'] * 100) : 0;
						$dif      = $c['precio'] - $c['valor'];
					?>
					<div class="cn-card <?= $c['estado'] == '1' ? '' : 'inactiva' ?>">
						<div class="cn-head">
							<div>
								<div class="cn-nombre"><?= h($c['nom_prod']) ?><?= $c['estado'] == '1' ? '' : ' <span class="label label-default">inactiva</span>' ?></div>
								<div class="cn-precio">S/ <?= number_format($c['precio'], 2) ?></div>
							</div>
							<div class="cn-stock">
								<div class="cn-stock-num <?= $c['stockp'] > 0 ? '' : 'cero' ?>"><?= floatval($c['stockp']) ?></div>
								<div class="cn-stock-lbl">armadas</div>
							</div>
						</div>

						<div class="cn-items">
							<?php foreach ($c['items'] as $it): ?>
								<span class="cn-chip"><b><?= floatval($it['cantidad']) ?>×</b> <?= h($it['nom_prod']) ?> <small><?= h($it['variante']) ?></small></span>
							<?php endforeach; ?>
						</div>

						<div class="cn-stats">
							<div><span>Productos sueltos</span><b>S/ <?= number_format($c['valor'], 2) ?></b>
								<small class="<?= $dif >= 0 ? 'text-success' : 'text-danger' ?>"><?= $dif >= 0 ? '+' : '−' ?> <?= number_format(abs($dif), 2) ?> vs precio</small></div>
							<div><span>Costo</span><b>S/ <?= number_format($c['costo'], 2) ?></b></div>
							<div><span>Ganancia</span><b class="<?= $ganancia >= 0 ? 'text-success' : 'text-danger' ?>">S/ <?= number_format($ganancia, 2) ?></b><small><?= $margen ?>%</small></div>
							<div><span>Se pueden armar</span><b><?= $c['posibles'] === null ? '-' : $c['posibles'] ?></b><small>con el stock actual</small></div>
						</div>

						<div class="cn-acciones">
							<?php if ($c['estado'] == '1'): ?>
							<button class="btn btn-success armar" data-id="<?= $c['id_producto'] ?>" data-nombre="<?= h($c['nom_prod']) ?>" data-max="<?= (int)$c['posibles'] ?>" <?= $c['posibles'] > 0 ? '' : 'disabled' ?>>+ Armar</button>
							<?php endif; ?>
							<button class="btn btn-warning desarmar" data-id="<?= $c['id_producto'] ?>" data-nombre="<?= h($c['nom_prod']) ?>" data-max="<?= floatval($c['stockp']) ?>" <?= $c['stockp'] > 0 ? '' : 'disabled' ?>>− Desarmar</button>
							<?php if ($es_admin): ?>
							<button class="btn btn-default editar" data-id="<?= $c['id_producto'] ?>">Editar</button>
							<button class="btn btn-link estado" data-id="<?= $c['id_producto'] ?>" data-estado="<?= $c['estado'] == '1' ? '0' : '1' ?>"><?= $c['estado'] == '1' ? 'Desactivar' : 'Activar' ?></button>
							<?php endif; ?>
						</div>
					</div>
					<?php endforeach; ?>
				<?php endif; ?>

				<?php if ($movs): ?>
					<h4 style="margin-top:30px">Últimos armados / desarmados</h4>
					<table class="table table-condensed">
						<thead><tr><th>Fecha</th><th>Canasta</th><th>Movimiento</th><th class="num">Cantidad</th><th>Usuario</th></tr></thead>
						<tbody>
						<?php foreach ($movs as $m): ?>
							<tr>
								<td><?= h($m['fecha']) ?></td>
								<td><?= h($m['nom_prod']) ?></td>
								<td><?= $m['tipo'] === 'armar' ? '<span class="text-success">Armado</span>' : '<span class="text-warning">Desarmado</span>' ?></td>
								<td class="num"><?= (int)$m['cantidad'] ?></td>
								<td><?= h($m['nom_usuario']) ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
				</div></div>
			</div>
		</div>

		<?php if ($es_admin && $migrada): ?>
		<div class="detalles">
			<div class="titulo-n"><h3 id="form-titulo">Nueva canasta</h3></div>
			<div class="container-fluid"><div class="row"><div class="col-xs-12">
				<form id="form-canasta" onsubmit="return false">
					<input type="hidden" id="c_id" value="0">
					<div class="form-group">
						<label for="c_nombre">Nombre</label>
						<input class="form-control" id="c_nombre" style="text-transform:uppercase" placeholder="CANASTA NAVIDEÑA 120">
					</div>
					<div class="row">
						<div class="col-xs-6 form-group">
							<label for="c_precio">Precio de venta (S/)</label>
							<input class="form-control" id="c_precio" type="number" step="0.01" min="0">
							<small id="c_sugerido" class="text-muted" style="display:none">
								Sugerido: <b>S/ <span id="c_sugerido_val"></span></b>
								<a href="#" id="c_usar_sugerido">usar</a>
							</small>
						</div>
						<div class="col-xs-6 form-group">
							<label for="c_categoria">Categoría</label>
							<select class="form-control" id="c_categoria"><option value="">-- elegir categoría --</option><?= $categorias_l ?></select>
						</div>
					</div>
					<label>Productos que lleva</label>
					<div style="display:flex;gap:6px;margin-bottom:8px">
						<select id="c_producto" style="flex:1"><option value=""></option></select>
						<button type="button" id="c_agregar" class="btn btn-primary">Agregar</button>
					</div>
					<table id="receta" class="table table-condensed">
						<thead><tr><th>Producto</th><th>Cant.</th><th class="num">Precio</th><th class="num">Subtotal</th><th></th></tr></thead>
						<tbody></tbody>
						<tfoot>
							<tr><td colspan="3" class="text-right">Valor de los productos sueltos</td><td class="num"><b id="r_valor">0.00</b></td><td></td></tr>
							<tr><td colspan="3" class="text-right">Costo</td><td class="num" id="r_costo">0.00</td><td></td></tr>
							<tr><td colspan="3" class="text-right">Ganancia con el precio de la canasta</td><td class="num" id="r_margen">-</td><td></td></tr>
						</tfoot>
					</table>
					<div id="aviso-armadas" class="alert alert-info" style="display:none;font-size:12px"></div>
					<div class="row">
						<div class="col-xs-6"><button id="cancelar" class="btn btn-black btn-block" type="button">Cancelar</button></div>
						<div class="col-xs-6"><button id="guardar" class="btn btn-success btn-block" type="button">Guardar</button></div>
					</div>
				</form>
			</div></div></div>
		</div>
		<?php endif; ?>
	</div>
</div>

<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
<script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/7.0.5/sweetalert2.min.js"></script>
<script src="/assets/js/select2.full.min.js?v=<?= $v ?>"></script>
<script>
$(function() {
	var CATALOGO = <?= json_encode($catalogo, JSON_UNESCAPED_UNICODE) ?>;
	var porVp = {};
	CATALOGO.forEach(function(p) { porVp[p.id_vp] = p; });
	function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
	function api(data, ok) {
		$.ajax({ type: 'POST', dataType: 'json', url: '/inc/canastas_api.php', data: data,
			success: function(r) { if (r.respuesta) ok(r); else swal('Atención', r.mensaje, 'warning'); },
			error: function() { swal('Error', 'No se pudo comunicar con el servidor.', 'error'); }
		});
	}

	// ---------- Armar / desarmar ----------
	function pedirCantidad(btn, accion) {
		var nombre = $(btn).data('nombre'), max = parseFloat($(btn).data('max')) || 0;
		var texto = accion === 'armar'
			? 'Se descontarán sus productos del stock. Con el stock actual puedes armar hasta ' + max + '.'
			: 'Los productos volverán al stock. Hay ' + max + ' armadas.';
		swal({ title: (accion === 'armar' ? 'Armar ' : 'Desarmar ') + nombre, text: texto, input: 'number',
		       inputValue: 1, inputAttributes: { min: 1, step: 1 }, showCancelButton: true,
		       confirmButtonText: accion === 'armar' ? 'Armar' : 'Desarmar', cancelButtonText: 'Cancelar' })
		.then(function(res) {
			var n = parseInt(res && res.value, 10);
			if (!n || n < 1) return;
			api({ accion: accion, id: $(btn).data('id'), cantidad: n }, function(r) {
				swal('Listo', r.mensaje, 'success').then(function() { location.reload(); });
			});
		});
	}
	$('.armar').on('click', function() { pedirCantidad(this, 'armar'); });
	$('.desarmar').on('click', function() { pedirCantidad(this, 'desarmar'); });
	$('.estado').on('click', function() {
		api({ accion: 'estado', id: $(this).data('id'), estado: String($(this).data('estado')) }, function() { location.reload(); });
	});

	// ---------- Formulario de canasta ----------
	if (!$('#form-canasta').length) return;

	// Buscador de variantes: cada palabra escrita debe aparecer (en cualquier orden), p.ej. "panet donof".
	function matcherPalabras(params, data) {
		var q = $.trim(params.term || '').toLowerCase();
		if (!q) return data;
		var t = (data.text || '').toLowerCase();
		return q.split(/\s+/).every(function(w) { return t.indexOf(w) !== -1; }) ? data : null;
	}
	$('#c_producto').select2({
		placeholder: 'Buscar producto / variante...', width: '100%', matcher: matcherPalabras,
		data: CATALOGO.map(function(p) {
			return { id: p.id_vp, text: p.nombre + ' — ' + p.variante + ' — S/ ' + p.precio.toFixed(2) + ' (stock ' + p.stock + ')' };
		})
	});
	$('#c_producto').on('select2:select', function() { $('#c_agregar').click(); });
	$('#c_categoria').select2({ width: '100%' });

	function filaReceta(id_vp, cantidad) {
		var p = porVp[id_vp];
		if (!p) return;
		var existente = $('#receta tbody tr[data-vp="' + id_vp + '"]');
		if (existente.length) {
			var inp = existente.find('.r_cant');
			inp.val((parseFloat(inp.val()) || 0) + cantidad);
		} else {
			$('#receta tbody').append('<tr data-vp="' + id_vp + '"><td>' + esc(p.nombre) + '<br><small class="text-muted">' + esc(p.variante) + '</small></td>' +
				'<td><input type="number" class="form-control input-sm r_cant" min="0.001" step="any" value="' + cantidad + '"></td>' +
				'<td class="num">' + p.precio.toFixed(2) + '</td><td class="num r_sub"></td>' +
				'<td><button type="button" class="btn btn-xs btn-danger r_quitar">x</button></td></tr>');
		}
		recalcular();
	}
	function recalcular() {
		var valor = 0, costo = 0;
		$('#receta tbody tr').each(function() {
			var p = porVp[$(this).data('vp')], c = parseFloat($(this).find('.r_cant').val()) || 0;
			valor += c * p.precio; costo += c * p.costo;
			$(this).find('.r_sub').text((c * p.precio).toFixed(2));
		});
		// Precio sugerido: la suma de las variantes redondeada hacia arriba al siguiente S/ 5
		// (95 -> 100). Solo se llena solo si el precio no se escribió a mano.
		var sugerido = valor > 0 ? Math.ceil(valor / 5 - 1e-9) * 5 : 0;
		$('#c_sugerido_val').text(sugerido.toFixed(2));
		$('#c_sugerido').toggle(sugerido > 0);
		if (!precioManual) $('#c_precio').val(sugerido > 0 ? sugerido.toFixed(2) : '');
		var precio = parseFloat($('#c_precio').val()) || 0;
		$('#r_valor').text(valor.toFixed(2));
		$('#r_costo').text(costo.toFixed(2));
		$('#r_margen').text(precio > 0 ? (precio - costo).toFixed(2) : '-');
	}
	var precioManual = false;
	$('#c_precio').on('input', function() { precioManual = $(this).val() !== ''; });
	$('#c_usar_sugerido').on('click', function(e) {
		e.preventDefault(); precioManual = false; recalcular();
	});
	function limpiar() {
		precioManual = false;
		$('#c_id').val('0'); $('#c_nombre').val(''); $('#c_precio').val('');
		$('#receta tbody').empty(); $('#aviso-armadas').hide();
		$('#form-titulo').text('Nueva canasta'); recalcular();
	}

	$('#c_agregar').on('click', function() {
		var vp = $('#c_producto').val();
		if (!vp) return;
		filaReceta(parseInt(vp, 10), 1);
		$('#c_producto').val(null).trigger('change');
	});
	$('#receta').on('input change', '.r_cant', recalcular);
	$('#receta').on('click', '.r_quitar', function() { $(this).closest('tr').remove(); recalcular(); });
	$('#c_precio').on('input', recalcular);
	$('#cancelar').on('click', limpiar);
	$('#nueva').on('click', function() {
		limpiar();
		$('html, body').animate({ scrollTop: $('.detalles').offset().top - 80 }, 200);
		$('#c_nombre').focus();
	});

	$('.editar').on('click', function() {
		$.getJSON('/inc/canastas_api.php', { accion: 'detalle', id: $(this).data('id') }, function(r) {
			if (!r.respuesta) { swal('Atención', r.mensaje, 'warning'); return; }
			limpiar();
			$('#form-titulo').text('Editar canasta');
			$('#c_id').val(r.canasta.id); $('#c_nombre').val(r.canasta.nombre); $('#c_precio').val(r.canasta.precio);
			precioManual = true; // conservar el precio guardado; el sugerido se muestra al lado
			$('#c_categoria').val(r.canasta.categoria).trigger('change');
			r.items.forEach(function(it) {
				if (!porVp[it.id_vp]) porVp[it.id_vp] = { nombre: it.nom_prod, variante: it.variante + ' (' + it.cantidad_vp + ')', precio: it.precio_vp, costo: it.precioc_vp };
				filaReceta(it.id_vp, it.cantidad);
			});
			if (r.canasta.stock > 0) {
				$('#aviso-armadas').text('Hay ' + r.canasta.stock + ' canasta(s) armadas: puedes cambiar nombre y precio, pero para cambiar sus productos primero desármalas.').show();
			}
			$('html, body').animate({ scrollTop: $('.detalles').offset().top - 80 }, 200);
		});
	});

	$('#guardar').on('click', function() {
		var items = [];
		$('#receta tbody tr').each(function() {
			items.push({ id_vp: $(this).data('vp'), cantidad: parseFloat($(this).find('.r_cant').val()) || 0 });
		});
		var btn = $(this).prop('disabled', true);
		$.ajax({ type: 'POST', dataType: 'json', url: '/inc/canastas_api.php',
			data: { accion: 'guardar', id: $('#c_id').val(), nombre: $('#c_nombre').val(), precio: $('#c_precio').val(),
			        categoria: $('#c_categoria').val(), items: JSON.stringify(items) },
			success: function(r) {
				btn.prop('disabled', false);
				if (r.respuesta) swal('Listo', r.mensaje, 'success').then(function() { location.reload(); });
				else swal('Atención', r.mensaje, 'warning');
			},
			error: function() { btn.prop('disabled', false); swal('Error', 'No se pudo comunicar con el servidor.', 'error'); }
		});
	});
});
</script>
</body>
</html>
