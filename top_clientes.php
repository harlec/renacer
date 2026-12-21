<?php
session_start();
include('inc/control.php');
include('inc/sdba/sdba.php');
require_once('inc/dashboard_data.php');

// Mismo control de acceso que el Escritorio
$usuarios_permitidos = ['hars', 'susan', 'robert'];
if (!in_array(strtolower(trim($_SESSION['usuario'] ?? '')), $usuarios_permitidos)) {
    header("Location: venta.php");
    exit;
}

$es_admin = ($_SESSION['type'] == 'admin');
$usuario_id = (int)$_SESSION['id_usr'];
$hoy = date('Y-m-d');
$meses_es = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
$mes_corto = ['01'=>'ene','02'=>'feb','03'=>'mar','04'=>'abr','05'=>'may','06'=>'jun','07'=>'jul','08'=>'ago','09'=>'sep','10'=>'oct','11'=>'nov','12'=>'dic'];

function h($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); }
function sol($n) { return 'S/ ' . number_format((float)$n, 2); }
function sol0($n) { return 'S/ ' . number_format((float)$n, 0); }
function fecha_ok($s) { return is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) !== false; }

// ── Filtros ────────────────────────────────────────────────────────────────
$anio_actual = (int)date('Y');
$r = Sdba::db()->query("SELECT MIN(YEAR(fecha)) AS a FROM ventas WHERE estado != '2'")->row();
$anio_min = max(2000, min($anio_actual, (int)($r['a'] ?? $anio_actual) ?: $anio_actual));

$modo = in_array($_GET['modo'] ?? '', ['anio', 'mes', 'rango']) ? $_GET['modo'] : 'anio';
$anio = (int)($_GET['anio'] ?? $anio_actual);
if ($anio < $anio_min || $anio > $anio_actual) $anio = $anio_actual;
$mes = sprintf('%02d', min(12, max(1, (int)($_GET['mes'] ?? date('m')))));
$orden = ($_GET['orden'] ?? '') === 'freq' ? 'freq' : 'monto';
$excluir_genericos = !isset($_GET['f']) || isset($_GET['sin_genericos']); // marcado por defecto

$top_sel = $_GET['top'] ?? '10';
if (in_array($top_sel, ['10', '50', '100'], true)) {
    $top_n = (int)$top_sel;
} else {
    $top_sel = 'otro';
    $top_n = min(1000, max(1, (int)($_GET['top_n'] ?? 20)));
}

if ($modo === 'anio') {
    $desde = "$anio-01-01";
    $hasta = "$anio-12-31";
    $periodo_txt = "Año $anio";
} elseif ($modo === 'mes') {
    $desde = "$anio-$mes-01";
    $hasta = date('Y-m-t', strtotime($desde));
    $periodo_txt = $meses_es[$mes] . " $anio";
} else {
    $desde = fecha_ok($_GET['desde'] ?? null) ? $_GET['desde'] : date('Y-m-01');
    $hasta = fecha_ok($_GET['hasta'] ?? null) ? $_GET['hasta'] : $hoy;
    if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
    $periodo_txt = date('d/m/Y', strtotime($desde)) . ' – ' . date('d/m/Y', strtotime($hasta));
}

// Días transcurridos del período (para frecuencia), sin contar el futuro.
$fin_real = min($hasta, $hoy);
$dias_periodo = max(1, (int)round((strtotime($fin_real) - strtotime($desde)) / 86400) + 1);
$meses_periodo = $dias_periodo / 30.4;

// ── Consultas ──────────────────────────────────────────────────────────────
$where = "v.estado != '2' AND v.consumo_propio IS NULL AND v.cliente > 0
    AND v.fecha >= '$desde 00:00:00' AND v.fecha < DATE_ADD('$hasta', INTERVAL 1 DAY)"
    . (!$es_admin ? " AND v.usuario = '$usuario_id'" : '')
    . ($excluir_genericos ? " AND UPPER(c.cliente) NOT IN " . DASH_CLIENTES_GENERICOS : '');

$order_sql = $orden === 'freq'
    ? 'dias DESC, num_compras DESC, monto DESC'
    : 'monto DESC, dias DESC';

$clientes = Sdba::db()->query("SELECT v.cliente AS id, c.cliente AS nombre, c.doc_identidad AS doc, c.telefono,
        SUM(dv.cantidad * dv.precio) AS monto,
        COUNT(DISTINCT v.id_venta) AS num_compras,
        COUNT(DISTINCT DATE(v.fecha)) AS dias,
        MIN(v.fecha) AS primera, MAX(v.fecha) AS ultima
    FROM ventas v
    INNER JOIN clientes c ON c.id_cliente = v.cliente
    INNER JOIN detalle_ventas dv ON dv.venta = v.id_venta
    WHERE $where
    GROUP BY v.cliente
    ORDER BY $order_sql
    LIMIT $top_n")->result();

$tot = Sdba::db()->query("SELECT SUM(dv.cantidad * dv.precio) AS monto, COUNT(DISTINCT v.cliente) AS clientes,
        COUNT(DISTINCT v.id_venta) AS compras
    FROM ventas v
    INNER JOIN clientes c ON c.id_cliente = v.cliente
    INNER JOIN detalle_ventas dv ON dv.venta = v.id_venta
    WHERE $where")->row();
$total_periodo = (float)($tot['monto'] ?? 0);
$clientes_periodo = (int)($tot['clientes'] ?? 0);

// Serie mensual por cliente (solo si el período abarca de 2 a 24 meses)
$claves_mes = [];
for ($m = strtotime(date('Y-m-01', strtotime($desde))); $m <= strtotime($fin_real); $m = strtotime('+1 month', $m)) {
    $claves_mes[] = date('Y-m', $m);
}
$mostrar_meses = count($claves_mes) >= 2 && count($claves_mes) <= 24 && $clientes;
$serie = [];
if ($mostrar_meses) {
    $ids = implode(',', array_map(fn($c) => (int)$c['id'], $clientes));
    $rows = Sdba::db()->query("SELECT v.cliente, DATE_FORMAT(v.fecha, '%Y-%m') AS m,
            SUM(dv.cantidad * dv.precio) AS monto, COUNT(DISTINCT DATE(v.fecha)) AS dias
        FROM ventas v
        INNER JOIN clientes c ON c.id_cliente = v.cliente
        INNER JOIN detalle_ventas dv ON dv.venta = v.id_venta
        WHERE $where AND v.cliente IN ($ids)
        GROUP BY v.cliente, m")->result();
    foreach ($rows as $x) $serie[(int)$x['cliente']][$x['m']] = ['monto' => (float)$x['monto'], 'dias' => (int)$x['dias']];
}

// ── Armar filas ────────────────────────────────────────────────────────────
$filas = [];
$suma_top = 0;
$max_val = 0;
foreach ($clientes as $k => $c) {
    $monto = (float)$c['monto'];
    $dias = (int)$c['dias'];
    $suma_top += $monto;
    $max_val = max($max_val, $orden === 'freq' ? $dias : $monto);
    $meses = [];
    foreach ($claves_mes as $cm) {
        $meses[] = ['m' => $mes_corto[substr($cm, 5, 2)] . ' ' . substr($cm, 2, 2), 'monto' => $serie[(int)$c['id']][$cm]['monto'] ?? 0, 'dias' => $serie[(int)$c['id']][$cm]['dias'] ?? 0];
    }
    $filas[] = [
        'rank' => $k + 1, 'id' => (int)$c['id'], 'nombre' => $c['nombre'] ?: 'SIN NOMBRE', 'doc' => (string)$c['doc'],
        'telefono' => preg_replace('/\D+/', '', (string)$c['telefono']),
        'monto' => $monto, 'compras' => (int)$c['num_compras'], 'dias' => $dias,
        'ticket' => $c['num_compras'] ? $monto / $c['num_compras'] : 0,
        'por_mes' => round($dias / max($meses_periodo, 1), 1),
        'cada' => $dias > 1 ? round($dias_periodo / $dias, 1) : null,
        'primera' => substr($c['primera'], 0, 10), 'ultima' => substr($c['ultima'], 0, 10),
        'pct' => $total_periodo > 0 ? $monto / $total_periodo * 100 : 0,
        'meses' => $meses,
    ];
}
$pct_top = $total_periodo > 0 ? $suma_top / $total_periodo * 100 : 0;

// URL con los filtros actuales cambiando algunos parámetros
function url_con($cambios) {
    $p = array_merge($_GET, $cambios, ['f' => 1]);
    return 'top_clientes.php?' . http_build_query($p);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Top clientes</title>
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" type="text/css" href="/assets/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" type="text/css" href="/assets/css/escritorio.css?v=<?= filemtime(__DIR__ . '/assets/css/escritorio.css') ?>">
    <script src="https://unpkg.com/@phosphor-icons/web@2.1.1"></script>
</head>

<body class="esc">
<?php menu_v2('1'); ?>

<main class="esc-main">

    <div class="esc-title">
        <div>
            <div class="fecha"><a href="dashboard.php">← Escritorio</a> · <?= h($periodo_txt) ?></div>
            <h1>Top clientes</h1>
        </div>
    </div>

    <!-- Filtros -->
    <form class="esc-card esc-filters" method="GET" action="top_clientes.php" id="fFiltros">
        <input type="hidden" name="f" value="1">
        <div class="grp">
            <span class="lbl">Ranking por</span>
            <div class="esc-seg lg">
                <label><input type="radio" name="orden" value="monto" <?= $orden === 'monto' ? 'checked' : '' ?>><span><i class="ph ph-coins"></i> Más consumen</span></label>
                <label><input type="radio" name="orden" value="freq" <?= $orden === 'freq' ? 'checked' : '' ?>><span><i class="ph ph-repeat"></i> Más recurrentes</span></label>
            </div>
        </div>

        <div class="grp">
            <span class="lbl">Cantidad</span>
            <div class="esc-seg lg">
                <?php foreach (['10', '50', '100'] as $t): ?>
                    <label><input type="radio" name="top" value="<?= $t ?>" <?= $top_sel === $t ? 'checked' : '' ?>><span>Top <?= $t ?></span></label>
                <?php endforeach; ?>
                <label><input type="radio" name="top" value="otro" <?= $top_sel === 'otro' ? 'checked' : '' ?>><span>Otro</span></label>
            </div>
            <input type="number" name="top_n" id="topN" min="1" max="1000" value="<?= $top_n ?>" class="esc-input num <?= $top_sel === 'otro' ? '' : 'esc-hide' ?>" title="Cantidad de clientes (máx. 1000)">
        </div>

        <div class="grp">
            <span class="lbl">Período</span>
            <div class="esc-seg lg">
                <label><input type="radio" name="modo" value="anio" <?= $modo === 'anio' ? 'checked' : '' ?>><span>Año</span></label>
                <label><input type="radio" name="modo" value="mes" <?= $modo === 'mes' ? 'checked' : '' ?>><span>Mes</span></label>
                <label><input type="radio" name="modo" value="rango" <?= $modo === 'rango' ? 'checked' : '' ?>><span>Rango</span></label>
            </div>
            <select name="anio" class="esc-input" data-modo="anio mes">
                <?php for ($a = $anio_actual; $a >= $anio_min; $a--): ?>
                    <option value="<?= $a ?>" <?= $a === $anio ? 'selected' : '' ?>><?= $a ?></option>
                <?php endfor; ?>
            </select>
            <select name="mes" class="esc-input" data-modo="mes">
                <?php foreach ($meses_es as $k => $nm): ?>
                    <option value="<?= $k ?>" <?= $k === $mes ? 'selected' : '' ?>><?= $nm ?></option>
                <?php endforeach; ?>
            </select>
            <span data-modo="rango" class="rango">
                <input type="date" name="desde" class="esc-input" value="<?= h($modo === 'rango' ? $desde : date('Y-m-01')) ?>">
                <span class="esc-note">a</span>
                <input type="date" name="hasta" class="esc-input" value="<?= h($modo === 'rango' ? $hasta : $hoy) ?>">
            </span>
        </div>

        <label class="chk"><input type="checkbox" name="sin_genericos" value="1" <?= $excluir_genericos ? 'checked' : '' ?>> Excluir genéricos (VARIOS, FACTURA MANUAL…)</label>

        <button type="submit" class="esc-btn"><i class="ph ph-funnel"></i> Aplicar</button>
    </form>

    <!-- KPIs -->
    <div class="esc-row">
        <div class="esc-kpis">
            <div class="esc-kpi">
                <span class="esc-chip" style="background:oklch(0.94 0.05 230);color:oklch(0.55 0.13 230)"><i class="ph-duotone ph-users-three"></i></span>
                <div class="txt">
                    <span class="lbl">Clientes con compras</span>
                    <span class="val"><?= number_format($clientes_periodo) ?></span>
                    <span class="sub"><?= h($periodo_txt) ?></span>
                </div>
            </div>
            <div class="esc-kpi">
                <span class="esc-chip" style="background:oklch(0.94 0.05 37);color:oklch(0.58 0.17 37)"><i class="ph-duotone ph-coins"></i></span>
                <div class="txt">
                    <span class="lbl">Ventas a clientes</span>
                    <span class="val"><?= sol0($total_periodo) ?></span>
                    <span class="sub"><?= number_format((int)($tot['compras'] ?? 0)) ?> compras</span>
                </div>
            </div>
        </div>
        <div class="esc-kpis">
            <div class="esc-kpi">
                <span class="esc-chip" style="background:oklch(0.94 0.05 145);color:oklch(0.55 0.13 145)"><i class="ph-duotone ph-trophy"></i></span>
                <div class="txt">
                    <span class="lbl">Compras del top <?= count($filas) ?></span>
                    <span class="val"><?= sol0($suma_top) ?></span>
                    <span class="sub"><?= number_format($pct_top, 1) ?>% de las ventas a clientes</span>
                </div>
            </div>
            <div class="esc-kpi">
                <span class="esc-chip" style="background:oklch(0.94 0.05 270);color:oklch(0.55 0.15 270)"><i class="ph-duotone ph-receipt"></i></span>
                <div class="txt">
                    <span class="lbl">Ticket promedio del top</span>
                    <?php $compras_top = array_sum(array_column($filas, 'compras')); ?>
                    <span class="val"><?= sol($compras_top ? $suma_top / $compras_top : 0) ?></span>
                    <span class="sub"><?= number_format($compras_top) ?> compras</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Ranking -->
    <section class="esc-card">
        <div class="esc-head">
            <span class="esc-chip" style="background:oklch(0.94 0.05 230);color:oklch(0.55 0.13 230)"><i class="ph-duotone <?= $orden === 'freq' ? 'ph-repeat' : 'ph-ranking' ?>"></i></span>
            <h2>Top <?= $top_n ?> · <?= $orden === 'freq' ? 'más recurrentes' : 'más consumen' ?></h2>
            <span class="esc-meta"><?= $orden === 'freq' ? 'Ordenado por días con compra' : 'Ordenado por monto comprado' ?></span>
            <?php if ($filas): ?><button type="button" class="esc-btn ghost" id="btnCsv"><i class="ph ph-download-simple"></i> CSV</button><?php endif; ?>
        </div>

        <?php if ($filas): ?>
        <div class="esc-table-wrap">
            <table class="esc-table">
                <thead>
                    <tr>
                        <th class="r">#</th>
                        <th>Cliente</th>
                        <th class="r"><a href="<?= h(url_con(['orden' => 'monto'])) ?>" class="<?= $orden === 'monto' ? 'on' : '' ?>">Total comprado</a></th>
                        <th class="r">% part.</th>
                        <th class="r">Compras</th>
                        <th class="r"><a href="<?= h(url_con(['orden' => 'freq'])) ?>" class="<?= $orden === 'freq' ? 'on' : '' ?>">Días con compra</a></th>
                        <th class="r">Frecuencia</th>
                        <th class="r">Ticket prom.</th>
                        <th class="r">Última compra</th>
                        <?php if ($mostrar_meses): ?><th>Por mes <span class="esc-note">(<?= $orden === 'freq' ? 'días' : 'monto' ?>)</span></th><?php endif; ?>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($filas as $f):
                    $val = $orden === 'freq' ? $f['dias'] : $f['monto'];
                    $dias_ult = (int)round((strtotime($hoy) - strtotime($f['ultima'])) / 86400);
                    $tel = strlen($f['telefono']) === 9 ? '51' . $f['telefono'] : $f['telefono']; ?>
                    <tr>
                        <td class="r n"><?= $f['rank'] ?></td>
                        <td class="cli">
                            <a href="ver_cliente.php?id=<?= $f['id'] ?>" class="nm"><?= h($f['nombre']) ?></a>
                            <div class="tr"><i style="width:<?= $max_val ? round($val / $max_val * 100, 1) : 0 ?>%"></i></div>
                            <?php if ($f['doc']): ?><span class="esc-note"><?= h($f['doc']) ?></span><?php endif; ?>
                        </td>
                        <td class="r mono <?= $orden === 'monto' ? 'b' : '' ?>"><?= sol($f['monto']) ?></td>
                        <td class="r mono muted"><?= number_format($f['pct'], 1) ?>%</td>
                        <td class="r mono"><?= number_format($f['compras']) ?></td>
                        <td class="r mono <?= $orden === 'freq' ? 'b' : '' ?>"><?= number_format($f['dias']) ?></td>
                        <td class="r"><span class="mono"><?= $f['por_mes'] ?>/mes</span><?php if ($f['cada']): ?><div class="esc-note">cada <?= $f['cada'] ?> d</div><?php endif; ?></td>
                        <td class="r mono"><?= sol($f['ticket']) ?></td>
                        <td class="r"><?= date('d/m/Y', strtotime($f['ultima'])) ?><div class="esc-note <?= $dias_ult > 14 ? 'warn' : '' ?>"><?= $dias_ult === 0 ? 'hoy' : 'hace ' . $dias_ult . ' d' ?></div></td>
                        <?php if ($mostrar_meses):
                            $mxm = max(1, max(array_column($f['meses'], $orden === 'freq' ? 'dias' : 'monto'))); ?>
                            <td><div class="esc-vbars">
                                <?php foreach ($f['meses'] as $mm):
                                    $v = $orden === 'freq' ? $mm['dias'] : $mm['monto']; ?>
                                    <i title="<?= h($mm['m']) ?>: <?= $orden === 'freq' ? $mm['dias'] . ' días' : sol0($mm['monto']) ?>" style="height:<?= $v ? max(3, round($v / $mxm * 26)) : 2 ?>px;background:<?= $v ? 'oklch(0.65 0.13 230)' : '#ebe7e2' ?>"></i>
                                <?php endforeach; ?>
                            </div></td>
                        <?php endif; ?>
                        <td><a class="esc-wa <?= $tel ? '' : 'off' ?>" <?= $tel ? 'href="https://wa.me/' . h($tel) . '" target="_blank" rel="noopener"' : '' ?> title="WhatsApp"><i class="ph ph-whatsapp-logo"></i></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="esc-empty">Sin compras de clientes en este período</div>
        <?php endif; ?>
    </section>

</main>

<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
<script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js"></script>
<script>
(function () {
    const form = document.getElementById('fFiltros');
    const topN = document.getElementById('topN');

    function modoActual() { return form.querySelector('input[name="modo"]:checked').value; }
    function pintarModo() {
        const m = modoActual();
        form.querySelectorAll('[data-modo]').forEach(el => {
            const on = el.dataset.modo.split(' ').includes(m);
            el.classList.toggle('esc-hide', !on);
            el.querySelectorAll('input,select').forEach(i => i.disabled = !on);
            if (el.matches('input,select')) el.disabled = !on;
        });
    }
    pintarModo();

    form.addEventListener('change', e => {
        const t = e.target;
        if (t.name === 'top') {
            topN.classList.toggle('esc-hide', t.value !== 'otro');
            if (t.value === 'otro') { topN.focus(); topN.select(); return; }
        }
        if (t.name === 'modo') {
            pintarModo();
            if (t.value === 'rango') return; // espera a que elija fechas y pulse Aplicar
        }
        if (t.name === 'desde' || t.name === 'hasta') return;
        form.submit();
    });

    const btn = document.getElementById('btnCsv');
    if (btn) btn.addEventListener('click', () => {
        const filas = <?= json_encode(array_map(fn($f) => [
            $f['rank'], $f['nombre'], $f['doc'], $f['telefono'], round($f['monto'], 2), round($f['pct'], 2),
            $f['compras'], $f['dias'], $f['por_mes'], round($f['ticket'], 2), $f['primera'], $f['ultima'],
        ], $filas), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        const cab = ['#', 'Cliente', 'Documento', 'Teléfono', 'Total comprado', '% participación', 'Compras', 'Días con compra', 'Visitas/mes', 'Ticket promedio', 'Primera compra', 'Última compra'];
        const csv = [cab, ...filas].map(r => r.map(v => '"' + String(v ?? '').replace(/"/g, '""') + '"').join(',')).join('\r\n');
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['\ufeff' + csv], {type: 'text/csv;charset=utf-8'}));
        a.download = <?= json_encode('top_clientes_' . ($orden === 'freq' ? 'recurrentes' : 'consumo') . '_' . $desde . '_' . $hasta . '.csv') ?>;
        a.click();
        URL.revokeObjectURL(a.href);
    });
})();
</script>
</body>
</html>
