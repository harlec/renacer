<?php
include('inc/control.php');
if (($_SESSION['type'] ?? '') !== 'admin') { header('Location: dashboard.php'); exit; }

require_once __DIR__ . '/inc/premios_helper.php';
$conn = (require __DIR__ . '/inc/db_conn.php');
$conn->set_charset('utf8');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$migrada = premios_migrado($conn);
$desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'] ?? '') ? $_GET['desde'] : date('Y-01-01');
$hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'] ?? '') ? $_GET['hasta'] : date('Y-m-d');

$tipos = []; $rk = ['top' => [], 'siguientes' => [], 'excluidos' => []]; $catalogo = [];
if ($migrada) {
    $tipos = premios_tipos($conn);
    $rk = premios_ranking($conn, $desde, $hasta);

    // Catálogo de presentaciones para armar los premios (igual que canastas.php)
    $rp = $conn->query("SELECT vp.id_vp, vp.cantidad_vp, vp.precio_vp, vp.precioc_vp, p.codigo_producto, p.nom_prod, p.stockp, v.variante
                        FROM variante_p vp
                        JOIN productos p ON p.id_producto = vp.producto_vp
                        LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
                        WHERE p.estado = '1'
                        ORDER BY p.nom_prod, vp.cantidad_vp");
    while ($rp && $row = $rp->fetch_assoc()) {
        $cvp = floatval($row['cantidad_vp']) ?: 1;
        $catalogo[] = [
            'id_vp'    => (int)$row['id_vp'],
            'nombre'   => trim($row['codigo_producto'] . ' ' . $row['nom_prod']),
            'variante' => $row['variante'] . '(' . floatval($row['cantidad_vp']) . ')',
            'costo'    => floatval($row['precioc_vp']),
            'stock'    => round(floatval($row['stockp']) / $cvp, 3),
        ];
    }
}

$cnt = [1 => 0, 2 => 0]; $asignados = 0; $entregados = 0;
foreach ($rk['top'] as $t) {
    $cnt[$t['tipo']]++;
    if ($t['asig']) { $asignados++; if ($t['asig']['id_venta_entrega']) $entregados++; }
}
$pendientes = count($rk['top']) - $asignados;
// Premios aún no entregados por tipo (asignados o por asignar), para comparar con el stock
$por_entregar = [1 => 0, 2 => 0];
foreach ($rk['top'] as $t) if (!$t['asig'] || !$t['asig']['id_venta_entrega']) $por_entregar[$t['tipo']]++;
// Última venta válida, para el botón "Probar ticket" (vista previa sin registrar nada)
$ultima_venta = 0;
if ($migrada) {
    $ru = $conn->query("SELECT MAX(id_venta) AS id FROM ventas WHERE estado != '2'");
    $ultima_venta = $ru ? intval($ru->fetch_assoc()['id']) : 0;
}

// Cuántos premios alcanzan con el stock actual (por tipo)
function alcanza($items) {
    if (!$items) return 0;
    $min = null;
    foreach ($items as $it) { $p = $it['base'] > 0 ? floor(($it['stock'] + 1e-9) / $it['base']) : 0; $min = $min === null ? $p : min($min, $p); }
    return max(0, (int)$min);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="UTF-8">
	<title>Premios TOP 50</title>
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php $v = '20261222'; ?>
	<link rel="stylesheet" type="text/css" href="/assets/css/bootstrap.min.css">
	<link rel="stylesheet" type="text/css" href="/assets/css/custom.css?v=<?= $v ?>">
	<link rel="stylesheet" type="text/css" href="https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/7.0.5/sweetalert2.min.css">
	<link rel="stylesheet" type="text/css" href="/assets/css/select2.min.css?v=<?= $v ?>">
	<link rel="stylesheet" href="https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css">
	<style>
		.num { text-align: right; white-space: nowrap; }
		.pr-toolbar { display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 14px; }
		.pr-resumen { display: flex; gap: 18px; flex-wrap: wrap; color: #555; margin-bottom: 12px; }
		.pr-resumen b { color: #222; }
		#top td { vertical-align: middle; }
		.pr-p1 { background: #fff7e6; }
		.badge-p1 { background: #ff8101; }
		.badge-p2 { background: #5b8def; }
		.pr-card { border: 1px solid #e3e3e3; border-left: 4px solid #ff8101; border-radius: 6px; padding: 12px 14px; margin-bottom: 14px; background: #fff; }
		.pr-card.p2 { border-left-color: #5b8def; }
		.pr-chip { display: inline-block; background: #f4f4f4; border: 1px solid #e6e6e6; border-radius: 14px; padding: 2px 9px; font-size: 12px; margin: 2px; }
		.pr-items input { width: 70px; }
		.siguientes td { color: #777; }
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
			<?php menu('7'); ?>
		</div>
		<div class="submenu">
			<ul class="subtop-tabs">
				<li><a href="agregar_cliente.php">Registrar Cliente</a></li>
				<li><a href="ver_clientes.php">Listar Clientes</a></li>
				<li><a href="clientes_duplicados.php">Duplicados</a></li>
				<li class="active"><a href="premios.php">Premios</a></li>
			</ul>
		</div>
	</nav>
	<div class="kbg">
		<div class="cuerpo">
			<div class="titulo"><h3>Premios TOP <?= PREMIOS_TOP ?> <small><?= h(PREMIOS_CAMPANIA) ?></small></h3></div>
			<div class="container-fluid">
				<div class="panel panel-default pa"><div class="panel-body">
				<?php if (!$migrada): ?>
					<div class="alert alert-warning">Falta ejecutar <code>sql/add_premios.sql</code> en la base de datos.</div>
				<?php else: ?>
					<form class="pr-toolbar" method="get">
						<div><label>Compras desde</label><input type="date" class="form-control" name="desde" value="<?= h($desde) ?>"></div>
						<div><label>hasta</label><input type="date" class="form-control" name="hasta" value="<?= h($hasta) ?>"></div>
						<button class="btn btn-default">Ver ranking</button>
						<div style="flex:1;min-width:240px">
							<label>Agregar un cliente al TOP</label>
							<input class="form-control" id="buscar-cliente" placeholder="Escribe el nombre..." style="text-transform:uppercase">
						</div>
					</form>

					<div class="pr-resumen">
						<span><b><?= count($rk['top']) ?></b> en el TOP</span>
						<span>Premio 1: <b><?= $cnt[1] ?> / <?= $tipos[1]['cupos'] ?? 10 ?></b></span>
						<span>Premio 2: <b><?= $cnt[2] ?> / <?= $tipos[2]['cupos'] ?? 40 ?></b></span>
						<span>Asignados: <b><?= $asignados ?></b></span>
						<span>Entregados: <b><?= $entregados ?></b></span>
					</div>

					<div class="alert alert-info" style="font-size:12px">
						1) Arma el Premio 1 y el Premio 2 (panel derecho). 2) Marca con ★ a los <?= $tipos[1]['cupos'] ?? 10 ?> clientes del Premio 1; el resto recibe el Premio 2.
						3) Con <b>Quitar</b> sacas a un cliente y sube el siguiente. 4) <b>Asignar premios</b> confirma a los ganadores (no toca el stock).
						5) En la <b>próxima compra</b> de cada ganador se le entrega: sale una sola vez al final de su ticket y <b>recién ahí se descuenta el stock</b>.
						Si se anula esa venta, el stock vuelve y el premio queda pendiente para su siguiente compra.
					</div>

					<?php if ($pendientes > 0): ?>
					<button id="asignar-todos" class="btn btn-success btn-lg" style="margin-bottom:12px">Asignar premios a <?= $pendientes ?> cliente(s)</button>
					<?php endif; ?>

					<table id="top" class="table table-condensed table-hover">
						<thead><tr><th>#</th><th>Cliente</th><th class="num">Compras</th><th class="num">Ventas</th><th>Premio</th><th>Estado</th><th></th></tr></thead>
						<tbody>
						<?php foreach ($rk['top'] as $t): $a = $t['asig']; ?>
							<tr class="<?= $t['tipo'] == 1 ? 'pr-p1' : '' ?>">
								<td><?= $t['posicion'] ?></td>
								<td><?= h($t['cliente']) ?><?= $t['incluido'] ? ' <span class="label label-default" title="Agregado a mano">a mano</span>' : '' ?>
									<?= $t['doc'] && trim($t['doc']) !== '-' ? '<br><small class="text-muted">' . h($t['doc']) . '</small>' : '' ?></td>
								<td class="num">S/ <?= number_format($t['monto'], 2) ?></td>
								<td class="num"><?= $t['n'] ?></td>
								<td>
									<?php if ($a): ?>
										<span class="badge badge-p<?= $t['tipo'] ?>"><?= h($tipos[$t['tipo']]['nombre'] ?? 'PREMIO ' . $t['tipo']) ?></span>
									<?php else: ?>
										<button class="btn btn-xs <?= $t['tipo'] == 1 ? 'btn-warning' : 'btn-default' ?> premio1" data-id="<?= $t['id_cliente'] ?>" data-valor="<?= $t['tipo'] == 1 ? 0 : 1 ?>"
											title="<?= $t['tipo'] == 1 ? 'Pasar a Premio 2' : 'Elegir para Premio 1' ?>"><?= $t['tipo'] == 1 ? '★ Premio 1' : '☆ Premio 2' ?></button>
									<?php endif; ?>
								</td>
								<td>
									<?php if (!$a): ?><span class="text-muted">Sin asignar</span>
									<?php elseif ($a['id_venta_entrega']): ?><span class="text-success">Entregado en <a href="ver_venta.php?id=<?= (int)$a['id_venta_entrega'] ?>">v-<?= (int)$a['id_venta_entrega'] ?></a></span><br><small class="text-muted"><?= h($a['fecha_entrega']) ?></small>
									<?php else: ?><span class="text-primary">Asignado</span><br><small class="text-muted">se entrega en su próxima compra</small>
									<?php endif; ?>
								</td>
								<td class="num">
									<?php if (!$a): ?>
										<button class="btn btn-xs btn-success asignar-uno" data-id="<?= $t['id_cliente'] ?>" data-nombre="<?= h($t['cliente']) ?>" title="Asignar solo a este cliente">Asignar</button>
										<button class="btn btn-xs btn-link quitar" data-id="<?= $t['id_cliente'] ?>" title="Sacar del TOP (sube el siguiente)">Quitar</button>
									<?php elseif (!$a['id_venta_entrega']): ?>
										<button class="btn btn-xs btn-link anular" data-id="<?= (int)$a['id_asig'] ?>" data-nombre="<?= h($t['cliente']) ?>">Anular</button>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>

					<?php if ($rk['siguientes']): ?>
					<h4 style="margin-top:24px">Siguientes en el ranking <small>suben si quitas a alguien</small></h4>
					<table class="table table-condensed siguientes">
						<tbody>
						<?php foreach ($rk['siguientes'] as $i => $s): ?>
							<tr><td><?= count($rk['top']) + $i + 1 ?></td><td><?= h($s['cliente']) ?></td><td class="num">S/ <?= number_format($s['monto'], 2) ?></td><td class="num"><?= $s['n'] ?> ventas</td>
								<td class="num"><button class="btn btn-xs btn-default incluir" data-id="<?= $s['id_cliente'] ?>">Subir al TOP</button></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php endif; ?>

					<?php if ($rk['excluidos']): ?>
					<h4 style="margin-top:24px">Quitados del TOP</h4>
					<table class="table table-condensed siguientes">
						<tbody>
						<?php foreach ($rk['excluidos'] as $s): ?>
							<tr><td><?= h($s['cliente']) ?></td><td class="num">S/ <?= number_format($s['monto'], 2) ?></td>
								<td class="num"><button class="btn btn-xs btn-default limpiar" data-id="<?= $s['id_cliente'] ?>">Volver al ranking</button></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php endif; ?>
				<?php endif; ?>
				</div></div>
			</div>
		</div>

		<?php if ($migrada): ?>
		<div class="detalles">
			<div class="titulo-n"><h3>Armar premios</h3></div>
			<div class="container-fluid">
				<?php foreach ([1, 2] as $tp): $tt = $tipos[$tp] ?? ['nombre' => 'PREMIO ' . $tp, 'cupos' => 0, 'items' => []]; ?>
				<div class="pr-card <?= $tp == 2 ? 'p2' : '' ?>">
					<div style="display:flex;justify-content:space-between;align-items:center">
						<b><?= h($tt['nombre']) ?></b>
						<small class="text-muted"><?= $tt['cupos'] ?> cliente(s) · por entregar <?= $por_entregar[$tp] ?> · el stock alcanza para <?= alcanza($tt['items']) ?></small>
					</div>
					<?php if ($tt['items'] && $por_entregar[$tp] > alcanza($tt['items'])): ?>
					<div class="text-danger" style="font-size:12px">Falta stock: a quien compre sin stock del premio no se le entrega (queda pendiente para su siguiente compra).</div>
					<?php endif; ?>
					<div style="margin:6px 0">
						<?php if (!$tt['items']): ?><span class="text-danger" style="font-size:12px">Aún no tiene productos.</span><?php endif; ?>
						<?php foreach ($tt['items'] as $it): ?>
							<span class="pr-chip"><b><?= floatval($it['cantidad']) ?>×</b> <?= h($it['nombre']) ?> <small class="text-muted"><?= h($it['variante']) ?></small></span>
						<?php endforeach; ?>
					</div>
					<button class="btn btn-xs btn-default editar-tipo" data-tipo="<?= $tp ?>">Editar productos</button>
					<?php if ($ultima_venta): ?>
					<a class="btn btn-xs btn-info" target="_blank" href="recibo.php?id=<?= $ultima_venta ?>&prueba_premio=<?= $tp ?>" title="Vista previa con la última venta (v-<?= $ultima_venta ?>). No registra nada ni afecta el TOP 50.">Probar ticket</a>
					<?php endif; ?>
					<div class="editor" id="editor-<?= $tp ?>" style="display:none;margin-top:8px">
						<div style="display:flex;gap:6px;margin-bottom:6px">
							<select class="buscar-prod" data-tipo="<?= $tp ?>" style="flex:1"><option value=""></option></select>
						</div>
						<table class="table table-condensed pr-items" data-tipo="<?= $tp ?>">
							<tbody>
							<?php foreach ($tt['items'] as $it): ?>
								<tr data-vp="<?= $it['id_vp'] ?>"><td><?= h($it['nombre']) ?><br><small class="text-muted"><?= h($it['variante']) ?></small></td>
									<td><input type="number" class="form-control input-sm cant" min="0.001" step="any" value="<?= floatval($it['cantidad']) ?>"></td>
									<td><button type="button" class="btn btn-xs btn-danger quitar-item">x</button></td></tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<button class="btn btn-success btn-sm guardar-tipo" data-tipo="<?= $tp ?>">Guardar <?= h($tt['nombre']) ?></button>
					</div>
				</div>
				<?php endforeach; ?>
				<p class="text-muted" style="font-size:12px">Se entrega lo que lleve el premio al momento de la compra. Los ya entregados no cambian.</p>
			</div>
		</div>
		<?php endif; ?>
	</div>
</div>

<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
<script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js"></script>
<script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/7.0.5/sweetalert2.min.js"></script>
<script src="/assets/js/select2.full.min.js?v=<?= $v ?>"></script>
<script>
$(function() {
	var CATALOGO = <?= json_encode($catalogo, JSON_UNESCAPED_UNICODE) ?>;
	var DESDE = <?= json_encode($desde) ?>, HASTA = <?= json_encode($hasta) ?>;
	var porVp = {};
	CATALOGO.forEach(function(p) { porVp[p.id_vp] = p; });
	function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
	function api(data, ok) {
		$.ajax({ type: 'POST', dataType: 'json', url: '/inc/premios_api.php', data: data,
			success: function(r) { if (r.respuesta) ok(r); else swal('Atención', r.mensaje, 'warning'); },
			error: function() { swal('Error', 'No se pudo comunicar con el servidor.', 'error'); }
		});
	}
	function recargar() { location.reload(); }

	// ---------- Ranking ----------
	$('.premio1').on('click', function() { api({ accion: 'premio1', id_cliente: $(this).data('id'), valor: $(this).data('valor') }, recargar); });
	$('.quitar').on('click', function() { api({ accion: 'ajuste', id_cliente: $(this).data('id'), valor: 'excluir' }, recargar); });
	$('.incluir').on('click', function() { api({ accion: 'ajuste', id_cliente: $(this).data('id'), valor: 'incluir' }, recargar); });
	$('.limpiar').on('click', function() { api({ accion: 'ajuste', id_cliente: $(this).data('id'), valor: 'limpiar' }, recargar); });

	$('#buscar-cliente').autocomplete({
		minLength: 2,
		source: function(req, resp) { $.getJSON('/inc/autocomplete-cliente.php', { term: req.term }, resp); },
		select: function(e, ui) {
			api({ accion: 'ajuste', id_cliente: ui.item.id, valor: 'incluir' }, recargar);
			return false;
		}
	});

	function asignar(idCliente, texto) {
		swal({ title: 'Asignar premios', text: texto, type: 'question', showCancelButton: true,
		       confirmButtonText: 'Asignar', cancelButtonText: 'Cancelar' })
		.then(function(res) {
			if (!res || !res.value) return;
			api({ accion: 'asignar', desde: DESDE, hasta: HASTA, id_cliente: idCliente || 0 }, function(r) {
				swal('Listo', r.mensaje, 'success').then(recargar);
			});
		});
	}
	$('#asignar-todos').on('click', function() {
		asignar(0, 'Se asignará el premio a todos los clientes del TOP que aún no lo tienen. El stock NO se descuenta ahora: se descuenta cuando cada cliente vuelva a comprar y se le entregue.');
	});
	$('.asignar-uno').on('click', function() {
		asignar($(this).data('id'), 'Se asignará el premio a ' + $(this).data('nombre') + '. El stock se descuenta cuando vuelva a comprar y se le entregue.');
	});
	$('.anular').on('click', function() {
		var id = $(this).data('id'), nombre = $(this).data('nombre');
		swal({ title: 'Anular premio', text: 'El premio de ' + nombre + ' se anula y los productos vuelven al stock.', type: 'warning',
		       showCancelButton: true, confirmButtonText: 'Anular', cancelButtonText: 'Cancelar' })
		.then(function(res) { if (res && res.value) api({ accion: 'anular', id_asig: id }, recargar); });
	});

	// ---------- Armar premios ----------
	function matcherPalabras(params, data) {
		var q = $.trim(params.term || '').toLowerCase();
		if (!q) return data;
		var t = (data.text || '').toLowerCase();
		return q.split(/\s+/).every(function(w) { return t.indexOf(w) !== -1; }) ? data : null;
	}
	$('.editar-tipo').on('click', function() { $('#editor-' + $(this).data('tipo')).toggle(); });
	$('.buscar-prod').each(function() {
		var sel = $(this), tipo = sel.data('tipo');
		sel.select2({
			placeholder: 'Buscar producto / variante...', width: '100%', matcher: matcherPalabras,
			data: CATALOGO.map(function(p) { return { id: p.id_vp, text: p.nombre + ' — ' + p.variante + ' (stock ' + p.stock + ')' }; })
		});
		sel.on('select2:select', function() {
			var vp = parseInt(sel.val(), 10), p = porVp[vp], tb = $('.pr-items[data-tipo="' + tipo + '"] tbody');
			var fila = tb.find('tr[data-vp="' + vp + '"]');
			if (fila.length) { var i = fila.find('.cant'); i.val((parseFloat(i.val()) || 0) + 1); }
			else tb.append('<tr data-vp="' + vp + '"><td>' + esc(p.nombre) + '<br><small class="text-muted">' + esc(p.variante) + '</small></td>' +
				'<td><input type="number" class="form-control input-sm cant" min="0.001" step="any" value="1"></td>' +
				'<td><button type="button" class="btn btn-xs btn-danger quitar-item">x</button></td></tr>');
			sel.val(null).trigger('change');
		});
	});
	$('.pr-items').on('click', '.quitar-item', function() { $(this).closest('tr').remove(); });
	$('.guardar-tipo').on('click', function() {
		var tipo = $(this).data('tipo'), items = [];
		$('.pr-items[data-tipo="' + tipo + '"] tbody tr').each(function() {
			items.push({ id_vp: $(this).data('vp'), cantidad: parseFloat($(this).find('.cant').val()) || 0 });
		});
		api({ accion: 'guardar_tipo', id_tipo: tipo, items: JSON.stringify(items) }, function(r) {
			swal('Listo', r.mensaje, 'success').then(recargar);
		});
	});
});
</script>
</body>
</html>
