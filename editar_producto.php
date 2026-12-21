<?php
 // include main file
include('inc/control.php');
if ($_SESSION['type']=='operador') {
	header("Location: dashboard.php"); exit;
}

include('inc/sdba/sdba.php');

$id = intval($_GET['id'] ?? 0);
require_once('inc/precio_historial.php');
$historial = precio_hist_listar($id);
//obtnemos los datos del producto
$ventas = Sdba::table('productos'); // creating table object
$ventas->where('id_producto', $id);
$ventas_list = $ventas->get_one();

$nombre = $ventas_list['nom_prod'];
$codigo = $ventas_list['codigo_producto'];
$serie = $ventas_list['serie'];
$precio = $ventas_list['precio_venta'];
$precio_c = $ventas_list['precio_compra'];
$categoria = $ventas_list['categoria'];
$marca = $ventas_list['marca'];
$stockp = $ventas_list['stockp'];
$unidad_prod = $ventas_list['unidad_prod'];
$exonerada = $ventas_list['exonerada'];
if ($exonerada=='si') {
	$si = 'selected';
}
else{
	$no = 'selected';
}

//obtenemos las categorias
$cate = Sdba::table('categorias');
$catel = $cate->get();
$categorias_l='';
foreach ($catel as $value1) {
	$activo='';
	if ($value1['id_categoria']==$categoria) {
		$activo = 'selected';
	}
	$categorias_l .='<option '.$activo.' value="'.$value1['id_categoria'].'">'.$value1['nom_cat'].'</option>';
}



//obtenemos la unidad
$unidades = Sdba::table('unidades');
$ul = $unidades->get();
$uli = '';
foreach ($ul as $keyu) {
	$activo='';
	if ($keyu['id_unidad']==$unidad_prod) {
		$activo = 'selected';
	}
	$uli .='<option '.$activo.' value="'.$keyu['id_unidad'].'">'.$keyu['nombre'].'</option>';
}



//accedemos a la tabla stock
$stockt = Sdba::table('stock');
$stockt->where('producto',$id);
$stockt->order_by('id_stock','desc');
$st = $stockt->get_one();
$stocktt = $st['stockt'];


//variantes
$variantes = Sdba::table('variantes');
$variantes_list = $variantes->get();
$variantes_l = '';
foreach ($variantes_list as $vl) {
	$variantes_l .='<option value="'.$vl['id_variante'].'">'.$vl['variante'].'</option>';
}

//variantes productos
$variantes_p = Sdba::table('variante_p');
$variantes_p->where('producto_vp',$id);
$variantes_p->left_join('variante_vp','variantes','id_variante');
$variantes_plist = $variantes_p->get();
$variantes_pl = '';
foreach ($variantes_plist as $value) {
	$variantes_pl .='<tr><td><input type="hidden" name="id_vp[]" value="'.$value['id_vp'].'"><input type="hidden" name="variante[]" value="'.$value['variante_vp'].'"><input type="text" value="'.$value['variante'].'"></td><td><input type="text" name="cantidadv[]" value="'.$value['cantidad_vp'].'"></td><td><input type="text" name="preciov[]" value="'.$value['precio_vp'].'"></td><td><input type="number" step="0.01" name="preciocv[]" class="preciocv-input" value="'.($value['precioc_vp'] ?? 0).'"></td><td><button value="'.$value['id_vp'].'" class="borrar">x</button></td></tr>';
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="UTF-8">
	<title>Sistema - Menu Principal</title>
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" type="text/css" href="/assets/css/bootstrap.min.css">
    <link rel="stylesheet" type="text/css" href="/assets/css/custom.css">
    <link rel="stylesheet" href="/assets/css/jquery-ui.min.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.7.2/css/all.css" integrity="sha384-fnmOCqbTlWIlj8LyTjo7mOUStjsKC4pOpQbqyi7RrhN7udi9RwhKkMHpvLbHG9Sr" crossorigin="anonymous">
    <link rel="stylesheet" type="text/css" href="https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/7.0.5/sweetalert2.min.css">
    <link rel="stylesheet" type="text/css" href="/assets/css/select2.min.css">
</head>

<body class="mobile dashboard">
	<div class="">
		<nav class="navbar navbar-inverse navbar-fixed-top">
	      <div class="">
	        <div class="navbar-header">
	          <button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#navbar" aria-expanded="false" aria-controls="navbar">
	            <span class="sr-only">Toggle navigation</span>
	            <span class="icon-bar"></span>
	            <span class="icon-bar"></span>
	            <span class="icon-bar"></span>
	          </button>
	          <a class="navbar-brand" href="#"><img class="img-responsive logo" src="/assets/img/harlec-sistema.png"></a>
	        </div>
	        <?php menu('3'); ?>
	      </div>
	      <div class="submenu">
	      	<ul class="subtop-tabs">
	      		<li >
	      			<a href="agregar_producto.php">Registrar producto</a>
	      		</li>
	      		<li >
	      			<a href="ver_productos.php">Listar productos</a>
	      		</li>
	      		<li >
	      			<a href="categorias.php">Categorías</a>
	      		</li>
	      	</ul>
	      </div>
	    </nav>
		<div class="kbg">
			<div class="cuerpofull">
				<div class="titulo">
					<h3>Editar producto</h3>
				</div>
				<div class="container-fluid">
					<div class="row">
						<div class="col-md-12">
							<div class="kdashboard">
								<div class="row">
									<div class="col-md-12">
										<div class="panel panel-default pa">
											<div class="panel-body">
											    <form id="venta">
											    	<input type="hidden" value="<?php echo $id; ?>" name="id">
											    	<div class="row">
											    		<div class="col-md-6">
											    			<div class="form-group">
															    <label for="exampleInputPassword1">Nombre</label>
															    <input type="text" class="form-control" name="nombre" id="nombre" placeholder="Nombre" value="<?php echo $nombre; ?>">
															</div>

															<div class="form-group">
															    <label for="exampleInputPassword1">Unidad</label>
															    <select name="unidad" id="unidad" class="form-control">
															    	<?php echo $uli; ?>
															    </select>
															</div>
															<div class="form-group">
															    <label for="exampleInputPassword1">Categoría</label>
															    <select name="categoria" id="categorias" class="form-control">
															    	<?php echo $categorias_l; ?>
															    </select>
															</div>
															<div class="form-group">
															    <label for="exampleInputPassword1">Precio Venta</label>
															    <input type="text" class="form-control" name="precio_v" id="precio_v" placeholder="Precio Venta" value="<?php echo $precio; ?>">
															</div>
															<div class="form-group">
															    <label>Precio Compra</label>
															    <input type="number" step="0.01" class="form-control" name="precio_c" value="<?php echo $precio_c; ?>" placeholder="Precio de compra">
															</div>
															<div class="form-group">
															    <label>Stock</label>
															    <div class="input-group">
															    	<input type="text" class="form-control" name="stock" id="stock" placeholder="Stock" value="<?php echo $stocktt;?>" readonly style="background:#f5f5f5;cursor:not-allowed;">
															    	<span class="input-group-btn">
															    		<button type="button" class="btn btn-warning" data-toggle="modal" data-target="#modalStock"><i class="fas fa-sliders-h"></i> Ajustar</button>
															    	</span>
															    </div>
															</div>
											    		</div>
											    		<div class="col-md-6">
											    			<h3>Opciones adicionales</h3>
											    			<h4>Variantes de precios</h4> 
											    			<table class="table">
											    			<tr>
									    						<td width="40%"><select style="width: 100%" id="vari"><?= $variantes_l; ?><</select></td>
									    						<td><input name="conatidad" id="cantidad" placeholder="cantidad" type="text"></td>
									    						<td><input name´="precio" id="precio" placeholder="precio" type="text"></td>
									    						<td><input id="precioc" placeholder="precio compra" type="number" step="0.01"></td>
									    						<td><input type="button" class="btn  btn-success" id="add"value="+" /></td>
									    					</tr>
											    			</table>
											    			<table id="variantes" class="table">
											    				<thead>
											    					<tr>
											    						<th>Variante</th>
											    						<th>Cantidad</th>
											    						<th>Precio</th>
											    						<th>Precio Compra</th>
											    					</tr>
											    				</thead>
											    				<tbody>
											    					<?= $variantes_pl; ?>
											    				</tbody>
											    			</table>
											    		</div>
											    	</div>
											    	
												  <button type="button" id="guardar_venta" class="btn btn-success btn-block btn-lg">Editar </button>
												</form>



											</div>
										</div>

										<!-- Historial de precios (inc/precio_historial.php) -->
										<div class="panel panel-default pa" id="historial-precios">
											<div class="panel-heading"><strong>Historial de precios</strong>
												<small class="text-muted">· cambios de precio de venta y de costo (últimos 60)</small></div>
											<div class="panel-body" style="overflow-x:auto">
											<?php if ($historial): ?>
												<table class="table table-condensed table-hover" style="font-size:13px">
													<thead><tr>
														<th>Fecha</th><th>Presentación</th><th>Tipo</th>
														<th class="text-right">Anterior</th><th class="text-right">Nuevo</th><th class="text-right">Cambio</th>
														<th>Origen</th><th>Usuario</th>
													</tr></thead>
													<tbody>
													<?php foreach ($historial as $hst):
														$ant = $hst['precio_anterior'] !== null ? (float)$hst['precio_anterior'] : null;
														$nue = (float)$hst['precio_nuevo'];
														$pct = ($ant !== null && $ant > 0) ? ($nue - $ant) / $ant * 100 : null;
														// Para el negocio: costo que sube = malo (rojo); precio de venta que sube = bueno (verde)
														$bueno = $pct !== null && (($hst['tipo'] === 'venta') === ($pct > 0));
														$color = $pct === null || abs($pct) < 0.05 ? '#777' : ($bueno ? '#2d7a3a' : '#c2361a');
														$origenes = ['inicial' => 'Precio inicial', 'edicion' => 'Edición', 'canasta' => 'Canasta', 'compra' => 'Compra', 'compra_recalculo' => 'Compra'];
														$origen_txt = $origenes[$hst['origen']] ?? $hst['origen'];
														$presentacion = $hst['id_vp'] ? ($hst['variante'] ?: 'Variante #' . (int)$hst['id_vp']) . ($hst['cantidad_vp'] ? ' (x' . rtrim(rtrim(number_format((float)$hst['cantidad_vp'], 3, '.', ''), '0'), '.') . ')' : '') : 'Producto'; ?>
														<tr>
															<td style="white-space:nowrap"><?= date('d/m/Y H:i', strtotime($hst['fecha'])) ?></td>
															<td><?= htmlspecialchars($presentacion, ENT_QUOTES, 'UTF-8') ?></td>
															<td><span class="label <?= $hst['tipo'] === 'costo' ? 'label-warning' : 'label-info' ?>"><?= $hst['tipo'] === 'costo' ? 'Costo' : 'Venta' ?></span></td>
															<td class="text-right"><?= $ant !== null ? 'S/ ' . number_format($ant, 2) : '—' ?></td>
															<td class="text-right"><strong>S/ <?= number_format($nue, 2) ?></strong></td>
															<td class="text-right" style="color:<?= $color ?>"><?= $pct === null ? '' : ($pct > 0 ? '▲ +' : '▼ ') . number_format($pct, 1) . '%' ?></td>
															<td><?php if (strpos($hst['origen'], 'compra') === 0 && $hst['referencia']): ?><a href="ver_compra.php?id=<?= (int)$hst['referencia'] ?>">Compra #<?= (int)$hst['referencia'] ?></a><?php else: ?><?= htmlspecialchars($origen_txt, ENT_QUOTES, 'UTF-8') ?><?php endif; ?></td>
															<td><?= htmlspecialchars($hst['usuario_nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
														</tr>
													<?php endforeach; ?>
													</tbody>
												</table>
											<?php else: ?>
												<p class="text-muted" style="margin:0">Aún no hay cambios registrados. Desde ahora se guarda cada cambio de precio o costo (al editar el producto o al registrar una compra).</p>
											<?php endif; ?>
											</div>
										</div>
									</div>
									.
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
<!-- 			<div class="detalles">
				<div class="titulo">
					<h3>Stock</h3>
				</div>
				<div class="container-fluid">
					<div class="row">
						<div class="col-md-12">
						    <table class="table">
						      
						      </thead>
						      <tbody>
						      	<td>Stock</td>
							    <td><?php echo $stocktt; ?></td>
						      </tbody>
						    </table>

						    <h3>Agregar registro</h3>
						    <form id="stockfrm">
						    	<input type="hidden" name="producto" value="<?php echo $id; ?>">
						    	<input type="hidden" name="total" value="<?php echo $total; ?>">
						    	<div class="form-group">
						    		<label>Tipo</label>
						    		<select name ="tipo" class="form-control">
						    			<option value="1">Ingreso</option>
						    			<option value="2">Egreso</option>
						    		</select>
						    	</div>
						    	<div class="form-group">
						    		<label>Cantidad</label>
						    		<input class="form-control" type="text" name="cantidad">
						    	</div>
						    	<div class="form-group">
								    <label for="exampleInputPassword1">Fecha Vencimiento</label>
								    <input type="date" class="form-control" name="fv" id="fv" placeholder="Serie">
								</div>
						    	<div class="form-group">
						    		<label>Motivo</label>
						    		<input class="form-control" type="text" name="motivo" placeholder="Ingrese motivo">
						    	</div>
						    	<br>
						    	<button type="button" id="agregar_stock" class="btn btn-success btn-block btn-lg">Agregar Stock</button>
						    </form>
						</div>
					</div>
				</div>	
			</div> -->
		</div>

	<!-- Modal Ajustar Stock -->
	<div class="modal fade" id="modalStock" tabindex="-1" role="dialog">
		<div class="modal-dialog modal-sm" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<button type="button" class="close" data-dismiss="modal">&times;</button>
					<h4 class="modal-title">Ajustar Stock</h4>
				</div>
				<div class="modal-body">
					<p>Stock actual: <strong id="stock_actual_modal"><?php echo $stocktt;?></strong></p>
					<div class="form-group">
						<div class="btn-group btn-group-justified" data-toggle="buttons">
							<label class="btn btn-default active">
								<input type="radio" name="tipo_ajuste" value="ingreso" checked> Ingreso
							</label>
							<label class="btn btn-default">
								<input type="radio" name="tipo_ajuste" value="egreso"> Egreso
							</label>
							<label class="btn btn-default">
								<input type="radio" name="tipo_ajuste" value="ajuste"> Ajuste
							</label>
						</div>
					</div>
					<div class="form-group">
						<label id="lbl_cantidad">Cantidad a ingresar</label>
						<input type="number" class="form-control" id="modal_cantidad" min="0" placeholder="0">
						<small id="ajuste_hint" class="text-muted" style="display:none;">El sistema calculará la diferencia automáticamente.</small>
					</div>
					<div class="form-group">
						<label>Motivo <small class="text-muted">(opcional)</small></label>
						<input type="text" class="form-control" id="modal_motivo" placeholder="Ej: inventario físico">
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
					<button type="button" class="btn btn-success" id="btn_guardar_stock">Guardar</button>
				</div>
			</div>
		</div>
	</div>

	 	<!-- Tab panes -->
		

	  
	<!-- jQuery (necessary for Bootstrap's JavaScript plugins) -->
	<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
	<script src="/assets/js/jquery-ui.min.js"></script> 
	<script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js"></script>
	<script src="https://cdn.jsdelivr.net/npm/jquery-validation@1.17.0/dist/jquery.validate.min.js"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/7.0.5/sweetalert2.min.js"></script>
	<script src="/assets/js/select2.full.min.js"></script>
	<script >
	// A $( document ).ready() block.
	$(document ).ready(function() {

		$('#categorias').select2();
		$('#marca').select2();
		$('#vari').select2();
		$('#add').click(function() {
				var variante = $('#vari').val();
				var variante_text =  $("#vari option:selected").text();
				var cantidad = $('#cantidad').val();
				var precio = $('#precio').val();
				var precioc = $('#precioc').val();
				//alert(variante_text);
				$('#variantes').find('tbody').append('<tr><td><input type="hidden" name="id_vp[]" value=""><input type="hidden" name="variante[]" value="'+variante+'"><input type="text" value="'+variante_text+'"></td><td><input type="text" name="cantidadv[]" value="'+cantidad+'"></td><td><input type="text" name="preciov[]" value="'+precio+'"></td><td><input type="number" step="0.01" name="preciocv[]" class="preciocv-input" value="'+precioc+'"></td><td><button value="" class="borrar">x</button></td></tr>');
				$('#cantidad').val('');
				$('#precio').val('');
				$('#precioc').val('');
		    });


		    //borrar item
		    $("#variantes").on('click', '.borrar', function (e) {
		    	e.preventDefault();
		    	var id = $(this).val();
				var str1 = 'id=' + id;
				//alert(str1);
				$.ajax({	
		    	type:'GET',
				dataType: 'json',
			  	url: '/inc/borrar_vp.php',
			  	data: str1,
			  	success: function(data1) {
			   	 	console.log('borrado');
			   	 	//alert('borrado');
			   	 	
			   	 	
			  	}
			});
				$(this).parents("tr").remove();
			    //$(this).closest('tr').remove();
			    
			    // var resta = $(this).val();
			    // console.log(resta)
			    
			   /* total = total - resta*1;
			    $("#total").val(total);*/
			});

		    // Auto-calculate purchase price for other variants based on unit price ratio
		    $("#variantes").on('change', '.preciocv-input', function() {
			    var preciocVal = parseFloat($(this).val()) || 0;
			    var $row = $(this).closest('tr');
			    var cantidadVal = parseFloat($row.find('input[name="cantidadv[]"]').val()) || 0;
			    if (preciocVal > 0 && cantidadVal > 0) {
				    var unitPrice = preciocVal / cantidadVal;
				    $('#variantes tbody tr').each(function() {
					    if ($(this).is($row)) return;
					    var otherCantidad = parseFloat($(this).find('input[name="cantidadv[]"]').val()) || 0;
					    if (otherCantidad > 0) {
						    $(this).find('.preciocv-input').val((unitPrice * otherCantidad).toFixed(2));
					    }
				    });
			    }
		    });

		$('body').on('click',"#guardar_venta", function(e){
            e.preventDefault();
			var str2 = $('#venta').serialize();
			$.ajax({
				cache: false,
				type: "POST",
				dataType: "json",
				url: "/inc/editar_producto.php",
				data: str2,
				success: function(response){

					if(response.respuesta == false){
						swal('Advertencia',response.mensaje,'warning');

					}else{

						swal('Perfecto', response.idventa,'success');
						//var id_venta = response.id_venta;
						console.log(response.mesa);
						//$('#mostrarmesa').load('inc/mobile/ver_mesa.php?mesa='+ response.mesa);
						document.location.href = "ver_productos.php";
					
					}
				
				},
				error: function(){
					swal('Advertencia','Error General del Sistema','warning');
				}
			});
			
			$(this ).hide();
			//return false;
		});

		$('body').on('click',"#agregar_stock", function(e){
            e.preventDefault();
			var str2 = $('#stockfrm').serialize();
			$.ajax({
				cache: false,
				type: "POST",
				dataType: "json",
				url: "/inc/agregar_stock.php",
				data: str2,
				success: function(response){

					if(response.respuesta == false){
						swal('Advertencia',response.mensaje,'warning');

					}else{

						swal('Perfecto', response.idventa,'success');
						//var id_venta = response.id_venta;
						console.log(response.mesa);
						//$('#mostrarmesa').load('inc/mobile/ver_mesa.php?mesa='+ response.mesa);
						document.location.href = "editar_producto.php?id="+ response.id;
					
					}
				
				},
				error: function(){
					swal('Advertencia','Error General del Sistema','warning');
				}
			});
			
			$(this ).hide();
			//return false;
		});

		
	
		// Modal ajustar stock
		$('input[name="tipo_ajuste"]').on('change', function() {
			var tipo = $('input[name="tipo_ajuste"]:checked').val();
			if (tipo === 'ingreso') {
				$('#lbl_cantidad').text('Cantidad a ingresar');
				$('#ajuste_hint').hide();
			} else if (tipo === 'egreso') {
				$('#lbl_cantidad').text('Cantidad a egresar');
				$('#ajuste_hint').hide();
			} else {
				$('#lbl_cantidad').text('Ajustar a');
				$('#ajuste_hint').show();
			}
		});

		$('#modalStock').on('show.bs.modal', function() {
			$('#modal_cantidad').val('');
			$('#modal_motivo').val('');
			$('input[name="tipo_ajuste"][value="ingreso"]').prop('checked', true).closest('label').addClass('active').siblings().removeClass('active');
			$('#lbl_cantidad').text('Cantidad a ingresar');
			$('#ajuste_hint').hide();
		});

		$('#btn_guardar_stock').on('click', function() {
			var tipo_ajuste = $('input[name="tipo_ajuste"]:checked').val();
			var cantidad_input = parseFloat($('#modal_cantidad').val());
			var motivo = $('#modal_motivo').val() || tipo_ajuste;
			var stock_actual = parseFloat($('#stock').val()) || 0;

			if (isNaN(cantidad_input) || cantidad_input < 0) {
				swal('Advertencia', 'Ingrese una cantidad válida', 'warning');
				return;
			}

			var tipo, cantidad;
			if (tipo_ajuste === 'ingreso') {
				tipo = 1; cantidad = cantidad_input;
			} else if (tipo_ajuste === 'egreso') {
				tipo = 2; cantidad = cantidad_input;
			} else {
				if (cantidad_input > stock_actual) {
					tipo = 1; cantidad = cantidad_input - stock_actual;
				} else if (cantidad_input < stock_actual) {
					tipo = 2; cantidad = stock_actual - cantidad_input;
				} else {
					swal('Aviso', 'El stock ya es ' + stock_actual, 'info');
					return;
				}
			}

			$.ajax({
				cache: false,
				type: 'POST',
				dataType: 'json',
				url: '/inc/agregar_stock.php',
				data: { producto: <?php echo $id; ?>, tipo: tipo, cantidad: cantidad, motivo: motivo, fv: '', total: stock_actual },
				success: function(response) {
					if (!response.respuesta) {
						swal('Advertencia', response.mensaje, 'warning');
					} else {
						var nuevo_stock = tipo_ajuste === 'ajuste' ? cantidad_input : (tipo === 1 ? stock_actual + cantidad : stock_actual - cantidad);
						$('#stock').val(nuevo_stock);
						$('#stock_actual_modal').text(nuevo_stock);
						$('#modalStock').modal('hide');
						swal('Perfecto', 'Stock actualizado', 'success');
					}
				},
				error: function() { swal('Advertencia', 'Error General del Sistema', 'warning'); }
			});
		});

    console.log( "ready!" );
	});
		
	</script>
</body>
</html>