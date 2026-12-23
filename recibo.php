<?php
ob_start();
require_once 'inc/dompdf/autoload.inc.php';
require 'inc/vendor/autoload.php';
use Luecano\NumeroALetras\NumeroALetras;

include('inc/control.php');
include('inc/sdba/sdba.php'); // include main file


$facturan = 0;
	$factura = $ventas = Sdba::table('configuracion');
	$factura->where('parametro','factura');
	//$factura->order_by('id_comprobante','desc');
	$factura_list = $factura->get_one();
	$facturan = $factura_list['valor'] + 1;

	$id = intval($_GET['id'] ?? 0); // intval: el id de la URL se imprime en la página (XSS) y va a SQL

	//obtenemos fecha de la venta
	$venta = Sdba::table('ventas'); // creating table object
	$venta->where('id_venta', $id);
	$venta->left_join('usuario','usuarios','id_usuario');
	$venta_l = $venta->get_one();

	//obtenemos el nombre del cliente

	$cl = $venta_l['cliente'];
	$vendedor = $venta_l['usuario'];
	$cliente = Sdba::table('clientes');
	$cliente->where('id_cliente', $cl);
	$cls = $cliente->get_one();
	$clsn = $cls['cliente'];



	$fechita = date("d-m-Y H:i:s", strtotime($venta_l['fecha_ope'])); 

	// Premio TOP 50 (premios.php): sale UNA sola vez, en el primer ticket de una venta del cliente
	// hecha después de asignarle el premio. Reimprimir ese mismo ticket lo vuelve a mostrar.
	$premio = null;
	// Vista de prueba (botón "Probar ticket" de premios.php): recibo.php?id=X&prueba_premio=1|2.
	// Muestra el mensaje con el premio armado hoy, SIN registrar nada (no toca el TOP 50 ni el stock).
	$prueba_premio = intval($_GET['prueba_premio'] ?? 0);
	if (in_array($prueba_premio, [1, 2], true) && ($_SESSION['type'] ?? '') === 'admin') {
		try {
			require_once __DIR__ . '/inc/premios_helper.php';
			$cp = (require __DIR__ . '/inc/db_conn.php');
			$cp->set_charset('utf8');
			if (premios_migrado($cp)) {
				$tp_p = premios_tipos($cp)[$prueba_premio] ?? null;
				if ($tp_p) $premio = ['nombre' => $tp_p['nombre'], 'items' => $tp_p['items']];
			}
			$cp->close();
		} catch (Throwable $e) { /* premios aún no instalados */ }
	}
	elseif ($id > 0 && intval($cl) > 0) {
		try {
			require_once __DIR__ . '/inc/premios_helper.php';
			$cp = (require __DIR__ . '/inc/db_conn.php');
			$cp->set_charset('utf8');
			if (premios_migrado($cp)) {
				$camp_p = $cp->real_escape_string(PREMIOS_CAMPANIA);
				// (estado y fecha se leen de ventas aquí: el join con usuarios de arriba puede pisar 'estado')
				$rp = $cp->query("SELECT a.*, t.nombre FROM premio_asignaciones a
				                  JOIN premio_tipos t ON t.id_tipo = a.id_tipo
				                  JOIN ventas v ON v.id_venta = $id AND v.cliente = a.id_cliente
				                  WHERE a.campania = '$camp_p' AND v.estado != '2' AND v.consumo_propio IS NULL
				                    AND (a.id_venta_entrega = $id OR (a.id_venta_entrega IS NULL AND a.fecha <= v.fecha_ope))");
				$pa = $rp ? $rp->fetch_assoc() : null;
				if ($pa && !$pa['id_venta_entrega']) {
					// Se marca como entregado solo si nadie lo tomó antes (otro ticket al mismo tiempo)
					$cp->query("UPDATE premio_asignaciones SET id_venta_entrega = $id, fecha_entrega = NOW()
					            WHERE id_asig = " . intval($pa['id_asig']) . " AND id_venta_entrega IS NULL");
					if ($cp->affected_rows !== 1) $pa = null;
				}
				if ($pa) $premio = ['nombre' => $pa['nombre'], 'items' => json_decode($pa['items'], true) ?: []];
			}
			$cp->close();
		} catch (Throwable $e) { /* premios aún no instalados */ }
	}
	
	$ventas = Sdba::table('detalle_ventas'); // creating table object
	$ventas->where('venta', $id);
	$ventas->left_join('producto','productos','id_producto');
	$ventas_list = $ventas->get();
	if ($venta_l['tipo']=='1') {
		$tipo = 'Contado';
	}
	else{
		$tipo = 'Credito';
	}

	// Detalle de canastas (recibo.php?id=X&canasta=1): debajo de cada canasta se lista lo que
	// realmente lleva = receta - lo quitado + lo agregado en esta venta, por la cantidad vendida.
	$con_canasta = !empty($_GET['canasta']);
	$contenido_canasta = array(); // [id_detalle] => [[cantidad, nombre], ...]
	if ($con_canasta) {
		try {
			$cn = (require __DIR__ . '/inc/db_conn.php');
			$cn->set_charset('utf8');
			foreach ($ventas_list as $key) {
				if (empty($key['es_canasta'])) continue;
				$id_det = intval($key['id_detalle']);
				$n = floatval($key['cantidad']); // canastas vendidas en la línea
				$lineas = array(); // id_vp => [cantidad por canasta, nombre]
				$rr = $cn->query("SELECT ci.id_vp, ci.cantidad, p.nom_prod, v.variante
				                  FROM canasta_items ci
				                  JOIN productos p ON p.id_producto = ci.id_producto
				                  LEFT JOIN variante_p vp ON vp.id_vp = ci.id_vp
				                  LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
				                  WHERE ci.id_canasta = " . intval($key['producto']) . " ORDER BY ci.id_item");
				while ($rr && $it = $rr->fetch_assoc()) {
					$vp = intval($it['id_vp']);
					if (!isset($lineas[$vp])) $lineas[$vp] = array(0, $it['nom_prod'] . ($it['variante'] ? ' (' . $it['variante'] . ')' : ''));
					$lineas[$vp][0] += floatval($it['cantidad']);
				}
				$rm = $cn->query("SELECT d.tipo, d.id_vp, d.cantidad, p.nom_prod, v.variante
				                  FROM detalle_venta_canasta d
				                  JOIN productos p ON p.id_producto = d.id_producto
				                  LEFT JOIN variante_p vp ON vp.id_vp = d.id_vp
				                  LEFT JOIN variantes v ON v.id_variante = vp.variante_vp
				                  WHERE d.id_detalle = $id_det ORDER BY d.id");
				while ($rm && $m = $rm->fetch_assoc()) {
					$vp = intval($m['id_vp']);
					if (!isset($lineas[$vp])) $lineas[$vp] = array(0, $m['nom_prod'] . ($m['variante'] ? ' (' . $m['variante'] . ')' : ''));
					$lineas[$vp][0] += ($m['tipo'] == 'quita' ? -1 : 1) * floatval($m['cantidad']);
				}
				foreach ($lineas as $l) {
					$cant = round($l[0] * $n, 3);
					if ($cant > 0) $contenido_canasta[$id_det][] = array($cant, $l[1]);
				}
			}
			$cn->close();
		} catch (Throwable $e) { /* tablas de canastas aún no creadas */ }
	}

	$mostrar_de_venta = '';
	$i=1;
	$tot = 0;
	foreach ($ventas_list as $key ) {


		$id_unidad = $key['unidad_prod'];
		$unidad = Sdba::table('unidades');
		$unidad->where('id_unidad', $id_unidad);
		$unidad_same = $unidad->get_one();

		$unidad_p = $unidad_same['codigo'];
		$mostrar = $key["cantidad"];
		$mostrar_f = '['.$mostrar.']['.$unidad_same["nombre"].']';

		//
		$variantes = Sdba::table('variante_p');
		$variantes->where('id_vp',$key['id_vp']);
		$variantes->left_join('variante_vp','variantes','id_variante');
		$variantes_s = $variantes->get_one();
		$nombre_vp = $variantes_s['variante'];
		$cantidad_vp = $variantes_s['cantidad_vp'];

		if($mostrar == $cantidad_vp){
			$mostrar_f = '[1]['.$nombre_vp.']';
		}

		/*if($mostrar > $cantidad_vp){
			$canti = $mostrar / $cantidad_vp;
			$mostrar_f = '['.$canti.']['.$nombre_vp.']';
			//$mostrar_f = '[1]['.$nombre_vp.']';
		}*/

		// if ($id_unidad=='5') {
		// 	function decimalAFraction($decimal) {
		// 	    // Separa la parte entera y decimal
		// 	    $partes = explode('.', $decimal);
		// 	    $entero = $partes[0]; // No se usa directamente para simplificar, pero puede ser útil
		// 	    $decimales = isset($partes[1]) ? $partes[1] : '';

		// 	    // Calcula el numerador
		// 	    $numerador = (int)$decimales;

		// 	    // Calcula el denominador
		// 	    $longitudDecimales = strlen($decimales);
		// 	    $denominador = pow(10, $longitudDecimales);

		// 	    // Si hay parte entera (no es un número entre 0 y 1), crea una fracción mixta
		// 	    if ($entero > 0) {
		// 	        $numerador += $entero * $denominador;
		// 	    }

		// 	    // Simplifica la fracción
		// 	    $mcd = mcd($numerador, $denominador);
		// 	    $numeradorFinal = $numerador / $mcd;
		// 	    $denominadorFinal = $denominador / $mcd;

		// 	    return $numeradorFinal . '/' . $denominadorFinal;
		// 	}

		// 	// Función para calcular el Máximo Común Divisor (MCD)
		// 	function mcd($a, $b) {
		// 	    if ($b == 0) {
		// 	        return $a;
		// 	    }
		// 	    return mcd($b, $a % $b);
		// 	}

		// 	// Ejemplo de uso
		// 	$numeroDecimal = $key["cantidad"];
		// 	$mostrar = decimalAFraction($numeroDecimal);
		// }

		$tot = $tot + $key['total'];
		$mostrar_de_venta .= '<tr>
								<td style="font-weight:bold; font-size:11px;"> '.$mostrar_f.$key['nom_prod'].'</td>
								<td style="text-align: right; font-weight:bold;"  >'.number_format($key["total"],2,'.',',').'</td>
							</tr>';
		if (!empty($contenido_canasta[$key['id_detalle']])) {
			$mostrar_de_venta .= '<tr><td colspan="2" style="font-size:10px; padding-left:8px; padding-bottom:4px;"><b>CONTIENE:</b><br>';
			foreach ($contenido_canasta[$key['id_detalle']] as $c) {
				$mostrar_de_venta .= '&nbsp;- ' . floatval($c[0]) . ' x ' . htmlspecialchars($c[1]) . '<br>';
			}
			$mostrar_de_venta .= '</td></tr>';
		}
		$i++;
	}

	// Si ya hay un pago registrado y cobró de más por redondeo (efectivo sin monedas
	// chicas), se muestra el desglose real en vez del subtotal sin redondear.
	$pagos_q = Sdba::table('venta_pagos');
	$pagos_q->where('venta', $id);
	$pagos_list = $pagos_q->get();
	$pagado = 0;
	foreach ($pagos_list as $pg) { $pagado += (float)$pg['monto']; }
	$pagado = round($pagado, 2);

	$redondeo = 0;
	$total_final = $tot;
	if ($pagado > 0 && $pagado - $tot > 0.001) {
		$redondeo = round($pagado - $tot, 2);
		$total_final = $pagado;
	}

	$formatter = new NumeroALetras();
	$letras =  $formatter->toInvoice($total_final, 2).' SOLES';

?>

<style>
	body{
		font-family: Helvetica, Sans-Serif;
	}
	thead th{
		font-size: 9px;
		font-weight: bold;
		text-align: left; /* dompdf 3 centra los th por defecto */
	}
	tbody td{
		font-size: 9px;
	}
	@page {
		margin-left: 0.4cm;
		margin-right: 0.4cm;
		margin-top: 0.4cm;
	}
</style>	
<?php // logo incrustado (data URI): dompdf 3 no carga rutas relativas fuera de su chroot ?>
<img style="width:230px; text-align:center;" src="data:image/png;base64,<?= base64_encode(file_get_contents(__DIR__ . '/assets/img/logo_avasa.png')) ?>">
<h6 style="margin-top:0px;">“Y aunque tu principio haya sido pequeño,
Tu postrer estado será muy grande”</h6>
<h6 style="text-align:right; margin-top:-20px;">Job 8: 7</h6>
<h5 style="text-align:center;"><b>NOTA VENTA Nº <?= $id ?></b></h5>
			<h6>FECHA: <?php echo $fechita; ?><br>CLIENTE: <?php echo $clsn; ?>	
			</h6>
			<hr>
		    <table>
		    	<thead>
		    		<tr>
		    			<th>[CANT.][UNID] DESCRIPCIÓN</th>
		    			<!-- <th style="text-align: right;">P/U</th> -->
		    			<th style="text-align: right;">TOTAL</th>
		    		</tr>
		    	</thead>
		    	<tbody>
						<?php echo $mostrar_de_venta; ?>

						<?php if ($redondeo > 0): ?>
						<tr>
							<td style="text-align: right;">SUBTOTAL: S/</td>
							<td style="padding-left:8px;text-align: right; font-size:11px;"><?php echo number_format($tot,2,'.',','); ?></td>
						</tr>
						<tr>
							<td style="text-align: right;">REDONDEO: S/</td>
							<td style="padding-left:8px;text-align: right; font-size:11px;"><?php echo number_format($redondeo,2,'.',','); ?></td>
						</tr>
						<?php endif; ?>
						<tr>
							<td style="text-align: right;" class="text-right" ><h4>TOTAL: S/</h4></td>
							<td style="padding-left:8px;text-align: right; font-size:12px;" class=""><h4><?php echo number_format($total_final,2,'.',','); ?></h4>
							</td>
						</tr>
						<tr>
							<td colspan="2"><B>IMPORTE EN LETRAS: </B><?php echo $letras;?></td>

						</tr>
						<tr>
							<td colspan="2"><B>VENDEDOR: </B><?php echo $vendedor;?></td>
							
						</tr>
						<tr>
							<td colspan="2"><B>PERSONAL ENTREGA: __________________________</td>
							
						</tr>
		    	</tbody>
		    </table>
		    <h6 style="text-align:center;">DIOS TE BENDIGA<br>
					GRACIAS POR TU PREFERENCIA<br>
					Todo reclamo deberá realizarse dentro de los
					13 días posteriores a la emisión de la boleta.</h6>

<?php if ($premio): require_once __DIR__ . '/inc/premios_helper.php'; ?>
<div style="font-weight:bold; font-size:11px; line-height:1.4; margin-top:6px;"><?php // misma fuente que el nombre del producto en el detalle ?>
	******************************<br>
	&nbsp;&nbsp;¡ G R A C I A S &nbsp;P O R<br>
	&nbsp;&nbsp;E S T E &nbsp;A Ñ O &nbsp;J U N T O S !<br>
	******************************<br>
	AGRADECEMOS A DIOS POR TU<br>
	CONFIANZA Y PREFERENCIA.<br><br>
	"Aunque tu principio haya sido<br>
	pequeño, tu postrer estado será<br>
	muy grande." - Job 8:7<br><br>
	------------------------------<br>
	<b>¡SORPRESA! ERES PARTE DE<br>
	NUESTRO TOP 50 Y GANASTE:</b><br>
	<span style="font-size:13px;">&nbsp;&nbsp;** <?= htmlspecialchars($premio['nombre']) ?> **</span><br>
	<?php foreach ($premio['items'] as $it): ?>
	&nbsp;- <?= htmlspecialchars(premio_item_texto($it)) ?><br>
	<?php endforeach; ?>
	------------------------------<br>
	==============================<br>
	¡DIOS TE BENDIGA Y PRÓSPERO<br>
	AÑO NUEVO!<br>
	Te desea:<br>
	&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;G R U P O &nbsp;A V A S A<br>
	==============================
</div>
<?php endif; ?>

<?php
use Dompdf\Dompdf;
$dompdf = new Dompdf();
$dompdf->loadHtml(ob_get_clean());
$dompdf->setPaper(array(0,0,200,2000));
$dompdf->render();
$pdf = $dompdf->output();
$filename = "recibo.pdf";
file_put_contents($filename, $pdf);
//$dompdf->stream($filename);
$dompdf->stream($filename, array("Attachment" => 0));

?>	

<script>
	window.print();
</script>	
