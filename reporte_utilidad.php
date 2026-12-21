<?php
include('inc/control.php');
if ($_SESSION['type']=='operador') {
    header("Location: dashboard.php"); exit;
}
$hoy = date('Y-m-d');
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Sistema - Utilidad por Ventas</title>
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" type="text/css" href="/assets/css/bootstrap.min.css">
    <link rel="stylesheet" type="text/css" href="/assets/css/custom.css">
    <link rel="stylesheet" type="text/css" href="//cdn.datatables.net/1.10.22/css/jquery.dataTables.min.css">
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/buttons/1.6.4/css/buttons.dataTables.min.css">
    <style>
        :root { --c-navy: #1e3a4c; --c-orange: #ff5023; }
        .resumen-row { display:grid; grid-template-columns: repeat(5, 1fr); gap:14px; margin-bottom:20px; }
        .resumen-card { background:#fff; border-radius:12px; padding:16px 18px; box-shadow:0 1px 3px rgba(0,0,0,.08); }
        .resumen-card .rc-label { font-size:12px; color:#888; font-weight:600; text-transform:uppercase; display:flex; align-items:center; gap:6px; }
        .resumen-card .rc-valor { font-size:24px; font-weight:800; color:var(--c-navy); margin-top:6px; }
        .resumen-card .rc-sub { font-size:12px; color:#888; margin-top:2px; }
        .resumen-card.total { background:var(--c-navy); }
        .resumen-card.total .rc-label, .resumen-card.total .rc-sub { color:#bcd; }
        .resumen-card.total .rc-valor { color:#fff; }
        .neg { color:#d9534f !important; }
        .pos { color:#2e9e5b; font-weight:700; }
        td.neg { font-weight:700; }
        @media (max-width: 900px) { .resumen-row { grid-template-columns: 1fr 1fr; } }
        @media print {
            .navbar, .submenu, .filtros, .dt-buttons, .dataTables_filter, .dataTables_paginate, .dataTables_length, .dataTables_info { display:none !important; }
        }
    </style>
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
            <?php menu('5'); ?>
          </div>
          <div class="submenu">
            <ul class="subtop-tabs">
                <li><a href="reportes.php">Reporte Stock</a></li>
                <li><a href="reportes_vd.php">Ventas diarias</a></li>
                <li><a href="reporte_ventas.php">Reporte ventas</a></li>
                <li class="active"><a href="reporte_utilidad.php">Utilidad por ventas</a></li>
                <li><a href="reporte_compras.php">Reporte compras</a></li>
                <li><a href="reporte_kardex.php">Reporte Kardex</a></li>
                <li><a href="reporte_mv.php">Ventas por categoría</a></li>
                <li><a href="reporte_evolucion.php">Evolución de ventas</a></li>
                <li><a href="reporte_prediccion_stock.php">Predicción de Stock</a></li>
                <li><a href="reporte_huevos.php">Reporte Huevos</a></li>
            </ul>
          </div>
        </nav>
        <div class="kbg">
            <div class="cuerpofull">
                <div class="titulo">
                    <h3>Utilidad por Ventas</h3>
                </div>
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-md-12">
                            <div class="kdashboard">
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="panel panel-default pa">
                                            <div class="panel-body table-responsive">
                                                <h3 class="">Utilidad por Ventas</h3>
                                                <div class="row filtros" style="margin-bottom:16px">
                                                    <div class="col-md-3">
                                                        <label style="font-size:12px;color:#888;font-weight:600">Período</label>
                                                        <select id="periodoSelect" class="form-control">
                                                            <option value="ultimo_dia">Último día (hoy)</option>
                                                            <option value="ayer">Ayer</option>
                                                            <option value="ultima_semana">Última semana</option>
                                                            <option value="ultimo_mes">Último mes</option>
                                                            <option value="mes_anterior">Mes anterior</option>
                                                            <option value="todo_el_anio">Todo el año</option>
                                                            <option value="rango">Rango de fechas</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-2 rango-f" style="display:none">
                                                        <label style="font-size:12px;color:#888;font-weight:600">Desde</label>
                                                        <input type="date" id="fDesde" class="form-control" value="<?php echo date('Y-m-01'); ?>" max="<?php echo $hoy; ?>">
                                                    </div>
                                                    <div class="col-md-2 rango-f" style="display:none">
                                                        <label style="font-size:12px;color:#888;font-weight:600">Hasta</label>
                                                        <input type="date" id="fHasta" class="form-control" value="<?php echo $hoy; ?>" max="<?php echo $hoy; ?>">
                                                    </div>
                                                    <div class="col-md-2 rango-f" style="display:none">
                                                        <label style="font-size:12px;visibility:hidden;display:block">.</label>
                                                        <button type="button" id="btnAplicar" class="btn btn-success">Aplicar</button>
                                                    </div>
                                                </div>
                                                <div id="periodoTexto" style="color:#888;font-size:12px;margin-bottom:10px"></div>

                                                <div id="avisoCosto" class="alert alert-warning" style="display:none"></div>
                                                <div id="avisoRetiros" class="alert alert-info" style="display:none"></div>
                                                <div class="resumen-row">
                                                    <div class="resumen-card">
                                                        <div class="rc-label">Ventas</div>
                                                        <div class="rc-valor" id="resVentas">S/ 0.00</div>
                                                        <div class="rc-sub" id="resUnidades">0 unidades</div>
                                                    </div>
                                                    <div class="resumen-card">
                                                        <div class="rc-label">Costo de compra</div>
                                                        <div class="rc-valor" id="resCosto">S/ 0.00</div>
                                                        <div class="rc-sub">según variante</div>
                                                    </div>
                                                    <div class="resumen-card total">
                                                        <div class="rc-label">Utilidad</div>
                                                        <div class="rc-valor" id="resUtilidad">S/ 0.00</div>
                                                        <div class="rc-sub" id="resProductos">0 ventas</div>
                                                    </div>
                                                    <div class="resumen-card">
                                                        <div class="rc-label">Margen</div>
                                                        <div class="rc-valor" id="resMargen">0%</div>
                                                        <div class="rc-sub">utilidad / ventas</div>
                                                    </div>
                                                    <div class="resumen-card">
                                                        <div class="rc-label">Más rentable</div>
                                                        <div class="rc-valor" id="resTop" style="font-size:15px">-</div>
                                                    </div>
                                                </div>

                                                <ul class="nav nav-tabs" id="vistaTabs" style="margin-bottom:14px">
                                                    <li class="active"><a href="#" data-vista="ventas">Por venta</a></li>
                                                    <li><a href="#" data-vista="productos">Por producto / variante</a></li>
                                                    <li><a href="#" data-vista="auditoria">Auditoría de costos</a></li>
                                                </ul>
                                                <div id="wrapVentas">
                                                    <p style="color:#888;font-size:12px">Haz clic en <b>+</b> para ver el detalle de cada venta. Un <b>*</b> junto al producto indica que su costo es estimado (la variante no tiene precio de compra; se usó el costo unitario de la última compra). Un <b>**</b> indica que no hay costo de ninguna fuente y se contó como 0.</p>
                                                    <table id="datosVentas" class="table" style="width:100%">
                                                        <thead><tr>
                                                            <th></th><th>N°</th><th>Fecha</th><th>Cliente</th>
                                                            <th>Venta (S/)</th><th>Costo (S/)</th><th>Utilidad (S/)</th><th>Margen</th>
                                                        </tr></thead>
                                                        <tbody></tbody>
                                                    </table>
                                                </div>
                                                <div id="wrapAuditoria" style="display:none">
                                                    <p style="color:#888;font-size:12px">Productos/variantes vendidos en el período con algún problema de costo o de datos. Ordenado por monto vendido: corrige primero los de arriba (<a href="revisar_costos_variantes.php" target="_blank">ver variantes sin costo</a>).</p>
                                                    <table id="datosAud" class="table" style="width:100%">
                                                        <thead><tr>
                                                            <th>Producto / Variante</th><th>ID prod.</th><th>ID var.</th><th>Cant. var.</th>
                                                            <th>P. venta var.</th><th>P. compra var.</th><th>Venta (S/)</th><th>Costo (S/)</th><th>Margen</th><th>Diagnóstico</th>
                                                        </tr></thead>
                                                        <tbody></tbody>
                                                    </table>
                                                </div>
                                                <div id="wrapProductos" style="display:none">
                                                    <table id="datos" class="table" style="width:100%">
                                                        <thead><tr>
                                                            <th>Producto / Variante</th><th>Cantidad</th><th>Venta (S/)</th>
                                                            <th>Costo (S/)</th><th>Utilidad (S/)</th><th>Margen</th><th>Util. x unidad</th>
                                                        </tr></thead>
                                                        <tbody></tbody>
                                                    </table>
                                                </div>
                                                <br><br>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js"></script>
    <script src="//cdn.datatables.net/1.10.22/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/1.6.1/js/dataTables.buttons.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/1.6.1/js/buttons.flash.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>
    <script src="https://cdn.datatables.net/buttons/1.6.1/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/1.6.1/js/buttons.print.min.js"></script>
    <script>
    $(document).ready(function() {
        $.extend(true, $.fn.dataTable.defaults, {
            "language": {
                "decimal": ",",
                "thousands": ".",
                "info": "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros",
                "infoEmpty": "Mostrando registros del 0 al 0 de un total de 0 registros",
                "infoFiltered": "(filtrado de un total de _MAX_ registros)",
                "loadingRecords": "Cargando...",
                "lengthMenu": "Mostrar _MENU_ registros",
                "paginate": { "first": "Primero", "last": "Último", "next": "Siguiente", "previous": "Anterior" },
                "processing": "Procesando...",
                "search": "Buscar:",
                "searchPlaceholder": "Término de búsqueda",
                "zeroRecords": "No se encontraron resultados",
                "emptyTable": "Ningún dato disponible en esta tabla",
                "buttons": { "excel": "Excel", "pdf": "PDF", "print": "Imprimir" }
            }
        });

        function fmt(n) {
            return (parseFloat(n) || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        function money(n) { return 'S/ ' + fmt(n); }

        // Datos numéricos crudos para ordenar/exportar; el formato solo se aplica al mostrar.
        function renderNum(data, type) { return type === 'display' ? fmt(data) : data; }
        function renderUtil(data, type) {
            if (type !== 'display') return data;
            return '<span class="' + (data < 0 ? 'neg' : 'pos') + '">' + fmt(data) + '</span>';
        }
        function renderPct(data, type) {
            return type === 'display' ? (parseFloat(data) || 0).toFixed(1) + '%' : data;
        }

        function renderResumen(r) {
            r = r || {};
            $('#resVentas').text(money(r.ventas));
            $('#resUnidades').text(fmt(r.unidades) + ' unidades');
            $('#resCosto').text(money(r.costo));
            $('#resUtilidad').text(money(r.utilidad));
            $('#resProductos').text((r.productos || 0) + ' productos');
            $('#resMargen').text((parseFloat(r.margen) || 0).toFixed(1) + '%').toggleClass('neg', r.margen < 0);
            $('#resTop').text(r.top || '-');
        }

        var vista = 'ventas';
        function params(d) {
            d.periodo = $('#periodoSelect').val();
            d.desde = $('#fDesde').val();
            d.hasta = $('#fHasta').val();
        }
        function onData(json) {
            renderResumen(json.resumen);
            if (json.resumen) {
                $('#resProductos').text((json.resumen.ventas_n || 0) + ' ventas · ' + (json.resumen.productos || 0) + ' productos');
            }
            var r = json.resumen || {}, av = '';
            if ((r.pct_sin_costo || 0) > 0) av += '<b>' + r.pct_sin_costo + '%</b> de las ventas no tiene costo en ninguna fuente (costo contado como 0, utilidad inflada). ';
            if ((r.pct_estimada || 0) > 0) av += '<b>' + r.pct_estimada + '%</b> usa costo estimado de la última compra (variante sin precio de compra). ';
            if (av) av += 'Revisa la pestaña <b>Auditoría de costos</b>.';
            $('#avisoCosto').html(av).toggle(av !== '');
            var ret = (r.retiros_n || 0) > 0
                ? '<b>Retiros de dueños (consumo propio):</b> ' + r.retiros_n + ' retiro(s) por <b>' + money(r.retiros_costo) + '</b> a costo'
                  + ' (' + money(r.retiros_precio) + ' a precio de venta). No se cuentan como ventas ni utilidad.'
                : '';
            $('#avisoRetiros').html(ret).toggle(ret !== '');
            $('#periodoTexto').text(json.ok ? 'Del ' + json.desde + ' al ' + json.hasta : '');
            return json.ok ? json.data : [];
        }
        var btns = [
            { extend: 'excel', title: 'Utilidad por ventas', exportOptions: { columns: ':not(:first-child)' } },
            { extend: 'pdf', title: 'Utilidad por ventas', orientation: 'landscape', exportOptions: { columns: ':not(:first-child)' } }
        ];

        var tablaProd = $('#datos').DataTable({
            dom: 'Bfrtip',
            order: [[4, 'desc']],
            pageLength: 50,
            deferLoading: 0,
            ajax: { url: 'inc/get_reporte_utilidad.php', data: function (d) { params(d); d.vista = 'productos'; }, dataSrc: onData },
            columns: [
                { title: 'Producto / Variante' },
                { title: 'Cantidad', render: renderNum },
                { title: 'Venta (S/)', render: renderNum },
                { title: 'Costo (S/)', render: renderNum },
                { title: 'Utilidad (S/)', render: renderUtil },
                { title: 'Margen', render: renderPct },
                { title: 'Util. x unidad', render: renderNum }
            ],
            buttons: [
                { extend: 'excel', title: 'Utilidad por producto' },
                { extend: 'pdf', title: 'Utilidad por producto', orientation: 'landscape' }
            ]
        });

        var tablaAud = $('#datosAud').DataTable({
            dom: 'Bfrtip',
            order: [[6, 'desc']],
            pageLength: 50,
            deferLoading: 0,
            ajax: { url: 'inc/get_reporte_utilidad.php', data: function (d) { params(d); d.vista = 'auditoria'; }, dataSrc: onData },
            columns: [
                { title: 'Producto / Variante', render: function (d, t, row) {
                    return t === 'display' ? '<a href="editar_producto.php?id=' + row[1] + '" target="_blank">' + $('<div>').text(d).html() + '</a>' : d; } },
                { title: 'ID prod.' }, { title: 'ID var.' },
                { title: 'Cant. var.', render: renderNum },
                { title: 'P. venta var.', render: renderNum },
                { title: 'P. compra var.', render: renderNum },
                { title: 'Venta (S/)', render: renderNum },
                { title: 'Costo (S/)', render: renderNum },
                { title: 'Margen', render: renderPct },
                { title: 'Diagnóstico' }
            ],
            buttons: [
                { extend: 'excel', title: 'Auditoría de costos' },
                { extend: 'pdf', title: 'Auditoría de costos', orientation: 'landscape' }
            ]
        });

        function detalleHtml(lineas) {
            var h = '<table class="table table-condensed" style="margin:0 0 0 40px;width:95%;background:#fafafa">' +
                '<thead><tr><th>Producto / Variante</th><th>Cant.</th><th>Venta</th><th>Costo</th><th>Utilidad</th><th>Margen</th></tr></thead><tbody>';
            (lineas || []).forEach(function (l) {
                h += '<tr><td>' + $('<div>').text(l[0]).html() + '</td><td>' + fmt(l[1]) + '</td><td>' + fmt(l[2]) +
                     '</td><td>' + fmt(l[3]) + '</td><td>' + renderUtil(l[4], 'display') + '</td><td>' + (parseFloat(l[5]) || 0).toFixed(1) + '%</td></tr>';
            });
            return h + '</tbody></table>';
        }

        var tablaVentas = $('#datosVentas').DataTable({
            dom: 'Bfrtip',
            order: [[2, 'desc']],
            pageLength: 50,
            ajax: { url: 'inc/get_reporte_utilidad.php', data: function (d) { params(d); d.vista = 'ventas'; }, dataSrc: onData },
            columns: [
                { data: null, orderable: false, defaultContent: '<a href="#" class="det-toggle" style="font-weight:800;font-size:16px;text-decoration:none">+</a>' },
                { data: 0, title: 'N°' },
                { data: 1, title: 'Fecha' },
                { data: 2, title: 'Cliente' },
                { data: 3, render: renderNum },
                { data: 4, render: renderNum },
                { data: 5, render: renderUtil },
                { data: 6, render: renderPct }
            ],
            buttons: btns
        });

        $('#datosVentas tbody').on('click', 'a.det-toggle', function (e) {
            e.preventDefault();
            var tr = $(this).closest('tr'), row = tablaVentas.row(tr);
            if (row.child.isShown()) { row.child.hide(); $(this).text('+'); }
            else {
                var link = $(this); link.text('…');
                row.child('<div style="padding:8px 40px;color:#888">Cargando detalle…</div>').show();
                $.getJSON('inc/get_reporte_utilidad.php', { vista: 'detalle', venta: row.data()[0] })
                    .done(function (j) { row.child(detalleHtml(j.lineas)).show(); link.text('−'); })
                    .fail(function () { row.child('<div style="padding:8px 40px;color:#c0392b">No se pudo cargar el detalle.</div>').show(); link.text('−'); });
            }
        });

        function recargar() {
            if (vista === 'ventas') tablaVentas.ajax.reload(); else if (vista === 'auditoria') tablaAud.ajax.reload(); else tablaProd.ajax.reload();
        }

        $('#vistaTabs a').on('click', function (e) {
            e.preventDefault();
            vista = $(this).data('vista');
            $('#vistaTabs li').removeClass('active'); $(this).parent().addClass('active');
            $('#wrapVentas').toggle(vista === 'ventas');
            $('#wrapProductos').toggle(vista === 'productos');
            $('#wrapAuditoria').toggle(vista === 'auditoria');
            recargar();
        });

        $('#periodoSelect').on('change', function () {
            var esRango = $(this).val() === 'rango';
            $('.rango-f').toggle(esRango);
            if (!esRango) recargar();
        });
        $('#btnAplicar').on('click', recargar);
    });
    </script>
</body>
</html>
