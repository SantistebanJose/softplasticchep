<?php
session_start();
require_once __DIR__ . '/../controllers/featureFlags.php';
require __DIR__ . '/../controllers_tablet/clssAuthOperario.php';

if (empty($_SESSION['operario_id'])) {
    header('Location: loginoperarios.php');
    exit;
}

exigirAccesoEtapa('EMPAQUET', 'EMPAQUETADO'); // TODO: confirmar que esta es la clave de etapa correcta

$operarioId     = (int) $_SESSION['operario_id'];
$operarioNombre = $_SESSION['operario_nombre'] ?? 'Operario';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Empaquetado · Plásticos Chepito</title>
    <link rel="icon" type="image/png" href="../assets/img/logo.png?v=20261028">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/produccion_tablet.css">
</head>
<body class="pc-emp-body">
<?php $prefijoEfectosNavidenos = '../'; require __DIR__ . '/../components/efectos_navidenos.php'; ?>

<header class="pc-op-brand-bar pc-op-brand-bar-inline">
    <div class="pc-op-brand">
        <a href="panel.php" class="pc-op-back" title="Volver al panel"><i class="fa-solid fa-arrow-left"></i></a>
        <img src="../assets/img/logo.png" alt="Plásticos Chepito" class="pc-op-brand-mark">
        <div class="pc-op-brand-text">
            <span class="pc-op-brand-name">Empaquetado</span>
            <span class="pc-op-brand-tag">Operario: <?= htmlspecialchars($operarioNombre) ?></span>
        </div>
    </div>
    <a href="logoutoperario.php" class="pc-op-panel-logout">
        <i class="fa-solid fa-right-from-bracket"></i> Salir
    </a>
</header>

<style>
:root{
    --emp-accent:#2F6FED; --emp-accent-bg:#EAF0FE; --emp-accent-dark:#1E54C4;
    --emp-header-h:64px;
    --emp-actionbar-h:84px;
    --safe-b: env(safe-area-inset-bottom, 0px);
    --safe-l: env(safe-area-inset-left, 0px);
    --safe-r: env(safe-area-inset-right, 0px);

    /* ---- lienzo / superficies ---- */
    --pc-canvas:#F3F2ED;
    --pc-surface:#FFFFFF;
    --pc-surface-soft:#FBFAF6;
    --pc-border:#E7E2D6;
    --pc-border-soft:#EFEBDE;
    --pc-ink:#1B2130;
    --pc-ink-soft:#6B6656;
    --pc-muted:#9A9585;

    /* ---- escala ---- */
    --pc-r-lg:20px; --pc-r-md:14px; --pc-r-sm:10px;
    --pc-gap:20px;
    --pc-shadow-card:0 1px 2px rgba(27,33,48,.05), 0 10px 24px -14px rgba(27,33,48,.14);
}
*{ box-sizing:border-box; }
.pc-emp-body{
    overscroll-behavior-y:contain;
    background:var(--pc-canvas);
}

/* =============================================================================
   TIPOGRAFÍA — Poppins para títulos de sección, Inter para todo lo demás
   ============================================================================= */
.pc-emp-shell, .pc-action-bar{ color:var(--pc-ink); }
.pc-emp-shell h1, .pc-emp-shell h2, .pc-emp-shell h3, .pc-emp-shell h4,
#estacionArmadoTitulo{
    font-family:'Poppins', 'Inter', sans-serif;
    letter-spacing:-0.01em;
}

/* =============================================================================
   SHELL — dos paneles (lista + detalle) que se reacomodan según orientación.
   Cada panel es una tarjeta independiente con relleno simétrico por los 4 lados.
   ============================================================================= */
.pc-emp-shell{
    display:flex; flex-direction:column;
    padding-bottom: calc(var(--emp-actionbar-h) + var(--safe-b) + var(--pc-gap));
    min-height: calc(100vh - var(--emp-header-h));
}
.pc-emp-shell.pc-shell-solo-lista{ padding-bottom: var(--pc-gap); }

.pc-emp-workspace{
    display:grid;
    grid-template-columns: 1fr;
    gap:var(--pc-gap);
    padding: var(--pc-gap) calc(var(--pc-gap) + var(--safe-l)) var(--pc-gap) calc(var(--pc-gap) + var(--safe-r));
}
.pc-panel{
    min-width:0;
    background:var(--pc-surface);
    border:1px solid var(--pc-border);
    border-radius:var(--pc-r-lg);
    box-shadow:var(--pc-shadow-card);
    padding:var(--pc-gap);
}
.pc-panel-head{ display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:12px; }
.pc-panel-head h2{ margin:0; }
.pc-panel-lead{ font-size:.86em; color:var(--pc-muted); margin:0 0 16px; line-height:1.5; }

/* Landscape en pantalla ancha (tablet apoyada u horizontal): lista + detalle lado a lado, cada uno con su propio scroll */
@media (orientation:landscape) and (min-width:760px){
    .pc-emp-workspace{
        grid-template-columns: minmax(320px, 36%) 1fr;
        align-items:start;
        height: calc(100vh - var(--emp-header-h) - var(--emp-actionbar-h) - var(--safe-b) - calc(var(--pc-gap) * 2));
    }
    .pc-panel-list, .pc-panel-detail{
        height:100%; overflow-y:auto; -webkit-overflow-scrolling:touch;
        scrollbar-width:thin;
    }
}

/* Portrait (tablet en vertical, sostenida con ambas manos): todo apilado, lista arriba compacta y angosta en alto */
@media (orientation:portrait){
    .pc-emp-workspace{ grid-template-columns:1fr; }
    .pc-panel-list{ order:1; }
    .pc-panel-detail{ order:2; }
    .pc-emp-workspace.pc-vista-armado-movil{ grid-template-columns:1fr; padding-top:12px; }
    .pc-emp-workspace.pc-vista-armado-movil .pc-panel-list{ display:none; }
    .pc-emp-workspace.pc-vista-armado-movil .pc-panel-detail{ order:1; padding:14px; }
    .pc-emp-workspace.pc-vista-armado-movil #estacionVaciaCard{ display:none !important; }
}

/* Tablets grandes / escritorio: centrar el conjunto para que no se estire de más */
@media (min-width:1280px){
    .pc-emp-workspace{ max-width:1280px; margin:0 auto; }
}

/* ---------- Vista "Mis paquetes": SOLO listado, sin estación de armado ---------- */
.pc-emp-workspace.pc-vista-registros{ grid-template-columns:1fr !important; height:auto !important; }
.pc-emp-workspace.pc-vista-registros .pc-panel-detail{ display:none !important; }
.pc-emp-workspace.pc-vista-registros .pc-panel-list{
    max-width:780px; margin:0 auto; width:100%; height:auto !important; overflow:visible !important;
}
.pc-action-bar.pc-oculta{ display:none; }

/* ---------- Switch Pendientes / Mis paquetes (panel de lista) ---------- */
.pc-list-switch{ display:flex; gap:6px; background:var(--pc-canvas); border:1px solid var(--pc-border-soft); border-radius:var(--pc-r-md); padding:5px; margin-bottom:var(--pc-gap); }
.pc-list-switch-btn{
    flex:1; border:none; background:none; border-radius:9px; padding:12px 10px;
    font-size:.92em; font-weight:700; color:var(--pc-ink-soft); min-height:46px;
    display:flex; align-items:center; justify-content:center; gap:7px;
    touch-action:manipulation; transition:background .12s ease, color .12s ease;
}
.pc-list-switch-btn.activo{ background:var(--pc-surface); color:var(--pc-ink); box-shadow:0 1px 3px rgba(0,0,0,.08); }
.pc-list-switch-btn .badge-cnt{ background:var(--pc-border-soft); color:var(--pc-ink-soft); font-size:.78em; font-weight:700; border-radius:999px; padding:2px 8px; }
.pc-list-switch-btn.activo .badge-cnt{ background:var(--emp-accent); color:#fff; }

/* ---------- Stat row (compacta dentro del panel angosto). Son botones: llevan directo a la vista relacionada. ---------- */
.pc-stat-row{ display:grid; grid-template-columns:repeat(2,1fr); gap:10px; margin-bottom:var(--pc-gap); }
.pc-stat-chip{
    border:1px solid var(--pc-border); border-radius:var(--pc-r-md); background:var(--pc-surface); padding:12px; display:flex; align-items:center; gap:9px;
    cursor:pointer; touch-action:manipulation; text-align:left; width:100%; transition:border-color .12s ease, transform .08s ease;
}
.pc-stat-chip:active{ transform:scale(.97); }
.pc-stat-chip .ico{ width:34px; height:34px; border-radius:10px; flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:14px; }
.pc-stat-chip .txt .n{ font-size:19px; font-weight:700; line-height:1.15; color:var(--pc-ink); }
.pc-stat-chip .txt .l{ font-size:10.5px; color:var(--pc-muted); font-weight:600; text-transform:uppercase; letter-spacing:.02em; }
.pc-stat-chip.s-gray .ico{ background:var(--pc-border-soft); color:var(--pc-ink-soft); }
.pc-stat-chip.s-info .ico{ background:#E3F2FD; color:#0B4DA6; }
.pc-stat-chip.s-success .ico{ background:#E8F7EE; color:#16A34A; }
.pc-stat-chip.s-purple .ico{ background:#F1EAFD; color:#7C3AED; }

/* ---------- Lista de productos pendientes: pestañas -> tarjetas de lista ---------- */
.pc-tabs-row{ display:flex; align-items:center; gap:10px; flex-wrap:wrap; row-gap:8px; overflow-x:auto; padding-bottom:4px; -webkit-overflow-scrolling:touch; }
.pc-tab-item{
    display:flex; align-items:center; gap:10px; padding:13px 14px; cursor:pointer;
    font-size:.96em; font-weight:600; color:var(--pc-ink-soft); white-space:nowrap; min-height:52px;
    border:1px solid var(--pc-border); border-radius:var(--pc-r-md); background:var(--pc-surface);
    touch-action:manipulation; transition:border-color .12s ease, background .12s ease;
}
.pc-tab-item.activo{ color:var(--pc-ink); border-color:var(--emp-accent); background:var(--emp-accent-bg); box-shadow:0 2px 8px rgba(47,111,237,.15); }
.pc-tab-item .cnt{ background:var(--pc-border-soft); color:var(--pc-ink-soft); font-size:.78em; font-weight:700; border-radius:999px; padding:3px 9px; min-width:20px; text-align:center; }
.pc-tab-item.activo .cnt{ background:var(--emp-accent); color:#fff; }

/* En landscape con panel angosto, la lista se vuelve una columna vertical de tarjetas (lista real, no scroll horizontal) */
@media (orientation:landscape) and (min-width:760px){
    .pc-tabs-row{ flex-direction:column; align-items:stretch; overflow-x:visible; }
    .pc-tab-item{ width:100%; justify-content:space-between; }
    .pc-tab-item span:not(.cnt){ flex:1; overflow:hidden; text-overflow:ellipsis; }
}

.pc-est-empty{ text-align:center; color:var(--pc-muted); padding:56px 12px; font-size:1.05em; }
.pc-est-empty i{ font-size:1.7em; display:block; margin-bottom:12px; opacity:.4; }

.pc-chip-wrap{ display:flex; flex-wrap:wrap; gap:9px; min-height:48px; align-items:flex-start; padding-top:2px; }
/* ---------- Chips táctiles (operarios, sucursal): grandes, sin combos ---------- */
.pc-chip-wrap{ display:flex; flex-wrap:wrap; gap:9px; min-height:48px; align-items:flex-start; padding-top:2px; }
.pc-chip-wrap-scroll{
    max-height:184px; overflow-y:auto; -webkit-overflow-scrolling:touch;
    padding:2px 4px 6px 2px; margin:0 -2px;
    scrollbar-width:thin;
}
.pc-chip-tap{
    border:1.5px solid var(--pc-border); background:var(--pc-surface); border-radius:999px; padding:12px 18px;
    font-size:.96em; font-weight:600; cursor:pointer; color:var(--pc-ink); min-height:48px;
    touch-action:manipulation; transition:background .12s ease, border-color .12s ease;
}
.pc-chip-tap.activo{ background:var(--emp-accent); border-color:var(--emp-accent); color:#fff; box-shadow:0 2px 6px rgba(47,111,237,.35); }
.pc-chip-count{ font-weight:700; color:var(--emp-accent); text-transform:none; letter-spacing:0; margin-left:4px; }

/* ---------- Cabecera del formulario de armado ---------- */
#estacionArmadoCard > h4{
    font-size:1.2em; font-weight:700; padding-bottom:16px; margin-bottom:20px !important;
    border-bottom:1px solid var(--pc-border-soft);
}
.form-label{
    font-size:.78em; font-weight:700; color:var(--pc-ink-soft);
    text-transform:uppercase; letter-spacing:.04em; margin-bottom:6px;
}
#formEstacionArmado .form-select,
#formEstacionArmado .form-control{
    border:1.5px solid var(--pc-border); border-radius:var(--pc-r-sm); color:var(--pc-ink);
}
#formEstacionArmado .form-select:focus,
#formEstacionArmado .form-control:focus{
    border-color:var(--emp-accent); box-shadow:0 0 0 3px var(--emp-accent-bg);
}
.pc-estacion-toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;position:relative;z-index:5;background:var(--pc-surface);padding:0 0 10px;margin-bottom:8px;border-bottom:1px solid var(--pc-border-soft)}
.pc-estacion-toolbar h4{margin:0!important;min-width:0;font-size:1.05rem;line-height:1.3}
.pc-btn-volver-productos{display:none;flex:0 0 auto;min-height:42px;border:1px solid var(--pc-border);background:#fff;color:var(--pc-ink);border-radius:var(--pc-r-sm);padding:8px 11px;font-weight:700}
@media (orientation:portrait){
 .pc-estacion-toolbar{position:sticky;top:0;padding-top:6px}
 .pc-btn-volver-productos{display:inline-flex;align-items:center;gap:7px}
 .pc-estacion-titulo-paso{margin:16px 0 8px}
 .pc-chip-wrap-scroll{max-height:112px;overflow-y:auto;-webkit-overflow-scrolling:touch}
}

/* ---------- Estación visual de sacos/colores (táctil, agrandada) ---------- */
.pc-estacion-titulo-paso{
    display:flex; align-items:center; gap:9px; margin:28px 0 12px;
    font-size:.82em; font-weight:700; color:var(--pc-ink-soft); text-transform:uppercase; letter-spacing:.03em;
}
.pc-estacion-titulo-paso .num{
    width:22px; height:22px; border-radius:999px; background:var(--emp-accent); color:#fff;
    display:flex; align-items:center; justify-content:center; font-size:.85em; flex-shrink:0;
}
.pc-estacion{ display:grid; grid-template-columns:1.3fr 1fr; gap:var(--pc-gap); align-items:start; }
@media (max-width:900px), (orientation:portrait){ .pc-estacion{ grid-template-columns:1fr; } }
.pc-estacion-hint{ font-size:.85em; color:var(--pc-muted); margin:0 0 14px; line-height:1.5; }
.pc-sacos-grid{ display:grid; grid-template-columns:repeat(auto-fill, minmax(clamp(140px,18vw,170px),1fr)); gap:14px; }
.pc-saco-card{
    border:1.5px solid var(--pc-border); border-radius:var(--pc-r-md); padding:13px; background:var(--pc-surface);
    cursor:pointer; text-align:left; position:relative; min-height:132px;
    touch-action:manipulation; transition:border-color .12s ease, box-shadow .12s ease;
}
.pc-saco-card:active{ transform:scale(.96); border-color:var(--emp-accent); }
.pc-saco-card.agotado{ opacity:.4; cursor:not-allowed; pointer-events:none; }
.pc-saco-card.en-paquete{border-color:var(--emp-accent);background:var(--emp-accent-bg)}
.pc-saco-card .swatch{ width:100%; height:52px; border-radius:9px; box-shadow: inset 0 0 0 1px rgba(0,0,0,.08); }
.pc-saco-card .nombre{ font-size:.94em; font-weight:700; margin:10px 0 1px; color:var(--pc-ink); }
.pc-saco-card .origen{ font-size:.81em; color:var(--pc-muted); }
.pc-saco-card .disp{ font-size:.81em; color:var(--pc-ink-soft); margin-top:2px; font-weight:600; }
.pc-saco-card .en-mezcla{
    position:absolute; top:8px; right:8px; background:var(--emp-accent); color:#fff;
    font-size:.72em; font-weight:700; border-radius:999px; padding:3px 10px;
}
.pc-mezcla-panel{ background:var(--pc-surface-soft); border:1px solid var(--pc-border-soft); border-radius:var(--pc-r-md); padding:16px; }
.pc-mezcla-panel-titulo{ font-size:.82em; color:var(--pc-muted); margin:0 0 12px; text-transform:uppercase; letter-spacing:.03em; font-weight:700; }
.pc-mezcla-lista{ display:flex; flex-direction:column; gap:9px; min-height:36px; }
.pc-mezcla-fila{ display:flex; align-items:center; gap:8px; font-size:.92em; }
.pc-mezcla-fila .swatch-mini{ width:18px; height:18px; border-radius:5px; flex:0 0 auto; border:1px solid rgba(0,0,0,.08); }
.pc-mezcla-fila .nombre{ flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.pc-mezcla-fila input{ width:96px; flex:0 0 auto; min-height:44px; }
.pc-paquete-box{ margin-top:16px; background:#FFF9EC; border:1px solid #F4E4BC; border-radius:var(--pc-r-sm); padding:14px 16px; }
.pc-paquete-box .fila{ display:flex; justify-content:space-between; align-items:center; font-size:.92em; }
.pc-paquete-barra{ height:9px; background:var(--pc-border-soft); border-radius:5px; margin-top:8px; overflow:hidden; }
.pc-paquete-barra > div{ height:100%; background:var(--emp-accent); transition:width .15s ease; }
.pc-swatch-picker{ display:flex; flex-wrap:wrap; gap:8px; margin-bottom:8px; }
.pc-swatch-chip{
    width:38px; height:38px; border-radius:9px; border:2px solid transparent;
    cursor:pointer; padding:0; position:relative; touch-action:manipulation;
    box-shadow: inset 0 0 0 1px rgba(0,0,0,.08);
}
.pc-swatch-chip.activo{ border-color:var(--emp-accent); }
.pc-swatch-chip.agotado{ opacity:.35; cursor:not-allowed; pointer-events:none; }

.pc-bulto-card{ border:1px solid var(--pc-border); border-radius:var(--pc-r-md); padding:16px; margin-bottom:14px; background:var(--pc-surface); }
.pc-bulto-card{overflow:hidden}
.pc-bulto-card-head{ display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; font-size:.95em; font-weight:700; color:var(--pc-ink); flex-wrap:wrap; gap:8px; }
.pc-bulto-card-head .resumen{display:flex;align-items:center;gap:8px;min-width:0}
.pc-bulto-card-head .contador-colores{font-size:.76em;font-weight:700;color:var(--emp-accent);background:var(--emp-accent-bg);border-radius:999px;padding:4px 9px;white-space:nowrap}
.pc-paquete-vacio{display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px dashed var(--pc-border);border-radius:var(--pc-r-sm);color:var(--pc-muted);font-size:.82em;margin:0 0 10px}
.pc-packer-active-hint{display:inline-flex;align-items:center;border-radius:999px;background:var(--emp-accent-bg);color:var(--emp-accent-dark);padding:5px 10px;font-size:.76em;font-weight:700;margin:0 0 8px}
.pc-package-actions{display:flex;flex-wrap:wrap;gap:7px;margin-top:8px}
.pc-color-row{ display:flex; gap:8px; align-items:center; margin-bottom:8px; flex-wrap:wrap; }
.pc-color-row select{ flex:2; min-width:160px; min-height:46px; }
.pc-color-row input{ flex:1; min-width:100px; min-height:46px; }
.pc-package-color-dot{width:16px;height:16px;border:1px solid rgba(27,33,48,.14);border-radius:5px;flex:0 0 auto}
.pc-package-color-info{flex:2;min-width:0;display:flex;flex-direction:column;gap:3px}
.pc-package-color-info select{width:100%;min-width:0!important;min-height:42px!important}
.pc-package-color-info small{font-size:.72em;color:var(--pc-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pc-bulto-remove{ border:none; background:none; color:#c94a4a; font-size:1.2em; flex:0 0 auto; padding:10px; min-width:44px; min-height:44px; border-radius:var(--pc-r-sm); }
.pc-bultos-total{
    display:flex; justify-content:space-between; align-items:center;
    padding:14px 16px; background:#FFF9EC; border:1px solid #F4E4BC; border-radius:var(--pc-r-sm);
    font-size:.95em; margin-top:12px;
}
.pc-bultos-total b{ color:var(--emp-accent); font-size:1.1em; }
.pc-packer-layout{display:grid;grid-template-columns:minmax(0,.95fr) minmax(0,1.05fr);gap:14px;align-items:start}
.pc-packer-pane{min-width:0;border:1px solid var(--pc-border-soft);border-radius:var(--pc-r-md);padding:12px;background:var(--pc-surface)}
.pc-packer-pane-title{font-size:.82em;font-weight:700;color:var(--pc-ink-soft);text-transform:uppercase;letter-spacing:.03em;margin:0 0 8px}
.pc-packer-scroll{max-height:min(48vh,520px);overflow-y:auto;-webkit-overflow-scrolling:touch;overscroll-behavior:contain;padding:2px 4px 2px 0}
.pc-packer-switch{display:none}
@media (orientation:portrait){
 .pc-packer-layout{grid-template-columns:1fr}
 .pc-packer-switch{display:flex;gap:6px;padding:4px;background:var(--pc-canvas);border:1px solid var(--pc-border-soft);border-radius:var(--pc-r-md);margin:8px 0}
 .pc-packer-switch button{flex:1;min-height:42px;border:0;border-radius:9px;background:transparent;color:var(--pc-ink-soft);font-weight:700;padding:8px}
 .pc-packer-switch button.activo{background:#fff;color:var(--pc-ink);box-shadow:0 1px 4px rgba(20,33,61,.12)}
 .pc-packer-pane[aria-hidden="true"]{display:none}
 .pc-packer-scroll{max-height:35vh}
 .pc-packer-pane .pc-sacos-grid{grid-template-columns:repeat(auto-fill,minmax(112px,1fr));gap:8px}
 .pc-packer-pane .pc-saco-card{min-height:108px;padding:9px}
 .pc-packer-pane .pc-saco-card .swatch{height:34px}
 .pc-packer-pane .pc-saco-card .nombre{margin-top:6px;font-size:.86em}
 .pc-packer-pane .pc-saco-card .origen,.pc-packer-pane .pc-saco-card .disp{font-size:.74em}
 .pc-packer-pane .pc-swatch-picker{gap:5px}
 .pc-packer-pane .pc-swatch-chip{width:30px;height:30px}
 .pc-packer-pane #sacosBultoGrid{grid-template-columns:repeat(auto-fill,minmax(82px,1fr));gap:7px}
 .pc-packer-pane #sacosBultoGrid .pc-saco-card{min-height:0;padding:7px;text-align:center;border-radius:11px}
 .pc-packer-pane #sacosBultoGrid .pc-saco-card .swatch{height:34px;border-radius:8px}
 .pc-packer-pane #sacosBultoGrid .pc-saco-card .nombre{font-size:.72em;line-height:1.2;margin:6px 0 2px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
 .pc-packer-pane #sacosBultoGrid .pc-saco-card .origen{font-size:.64em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
 .pc-packer-pane #sacosBultoGrid .pc-saco-card .disp{font-size:.67em;margin-top:2px}
 .pc-packer-pane #sacosBultoGrid .pc-saco-card .en-mezcla{font-size:.62em;padding:2px 6px;top:3px;right:3px}
 .pc-estacion-titulo-paso{margin:16px 0 8px}
 .pc-bulto-card{padding:11px;margin-bottom:9px}
 .pc-bulto-card-head{font-size:.86em;margin-bottom:7px}
 .pc-color-row{display:grid;grid-template-columns:16px minmax(0,1fr) 72px 40px;gap:6px;align-items:center}
 .pc-package-color-info{grid-column:2;grid-row:1}
 .pc-package-color-info select{min-height:40px!important;font-size:.78em}
 .pc-package-color-info small{font-size:.65em}
 .pc-color-row input{grid-column:3;grid-row:1;min-width:0;width:100%;min-height:42px}
 .pc-color-row .pc-bulto-remove{grid-column:4;grid-row:1}
 .pc-chip-wrap-scroll{max-height:112px}
 .pc-estacion > div:first-child .pc-sacos-grid{max-height:35vh;overflow-y:auto;overscroll-behavior:contain;padding:2px}
}

.pc-btn-tap{ min-height:48px; font-size:.95em; touch-action:manipulation; border-radius:var(--pc-r-sm); }

/* ---------- Mis últimos registros (vista de solo consulta) ---------- */
.pc-mis-registros{ display:flex; flex-direction:column; gap:10px; }
.pc-reg-card{ border:1px solid var(--pc-border-soft); border-radius:var(--pc-r-md); background:var(--pc-surface); padding:14px 16px; display:flex; align-items:center; gap:14px; flex-wrap:wrap; }
.pc-reg-info{ flex:1; min-width:180px; }
.pc-reg-producto{ font-weight:700; font-size:1em; color:var(--pc-ink); }
.pc-reg-detalle{ font-size:.85em; color:var(--pc-muted); margin-top:2px; }
.pc-reg-total{ font-size:1.1em; font-weight:700; color:var(--pc-ink); white-space:nowrap; }
.pc-reg-fecha{ font-size:.8em; color:var(--pc-muted); white-space:nowrap; }
.pc-reg-badge-vendido{ background:#FDF1E0; color:#D97706; border:1px solid #f4dcb0; border-radius:999px; padding:4px 11px; font-size:.78em; font-weight:700; white-space:nowrap; }
.pc-reg-badge-disp{ background:#E8F7EE; color:#16A34A; border:1px solid #cdeedb; border-radius:999px; padding:4px 11px; font-size:.78em; font-weight:700; white-space:nowrap; }
.pc-reg-del-btn{ border:none; background:#FCEAEC; color:#c94a4a; border-radius:var(--pc-r-sm); padding:11px 15px; font-size:.9em; min-height:46px; touch-action:manipulation; }

/* =============================================================================
   BARRA DE ACCIÓN FIJA — zona de pulgares
   Ancho completo con extremos anclados a las esquinas inferiores: al sostener
   la tablet con ambas manos, cada pulgar cae naturalmente sobre un extremo.
   Solo existe en la vista "Pendientes" (armado); en "Mis paquetes" se oculta.
   ============================================================================= */
.pc-action-bar{
    position:fixed; left:0; right:0; bottom:0; z-index:40;
    display:flex; align-items:center; gap:16px;
    background:var(--pc-surface); border-top:1px solid var(--pc-border);
    padding: 14px calc(var(--pc-gap) + var(--safe-r)) calc(14px + var(--safe-b)) calc(var(--pc-gap) + var(--safe-l));
    box-shadow: 0 -8px 20px rgba(20,20,10,.07);
    min-height: var(--emp-actionbar-h);
}
.pc-action-bar-info{ flex:1; min-width:0; }
.pc-action-bar-info .titulo{ font-size:.78em; color:var(--pc-muted); text-transform:uppercase; letter-spacing:.03em; font-weight:700; }
.pc-action-bar-info .valor{ font-size:1.05em; font-weight:700; color:var(--pc-ink); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.pc-btn-guardar{
    background:var(--emp-accent); color:#fff; border:none; border-radius:var(--pc-r-md);
    padding:16px 26px; font-size:1.02em; font-weight:700; min-height:56px; min-width:190px;
    display:flex; align-items:center; justify-content:center; gap:10px; flex:0 0 auto;
    box-shadow:0 4px 10px rgba(47,111,237,.32); touch-action:manipulation; transition:background .12s ease;
}
.pc-btn-guardar:active{ transform:scale(.97); background:var(--emp-accent-dark); }
.pc-btn-guardar:disabled{ opacity:.45; box-shadow:none; }
.pc-emp-wizard-progress{display:none;align-items:center;gap:10px;margin:0 0 14px;color:#64748b;font-size:.88rem;font-weight:700}
.pc-emp-wizard-progress .progress{height:7px;flex:1;background:#e9edf5;border-radius:999px}
.pc-emp-wizard-progress .progress-bar{background:#1769ff;border-radius:999px;transition:width .2s ease}
.pc-emp-wizard-step{min-width:0}
.pc-emp-wizard-controls{display:none;flex:1;gap:10px;justify-content:flex-end}
.pc-emp-wizard-controls .btn{min-height:52px;flex:1;font-weight:700}
@media(max-width:1024px){
 .pc-emp-wizard-progress{display:flex}
 .pc-emp-wizard-step{display:none}
 .pc-emp-wizard-step.active{display:block}
 .pc-emp-wizard-controls{display:flex}
 .pc-action-bar{gap:8px;padding:10px calc(14px + var(--safe-r)) calc(10px + var(--safe-b)) calc(14px + var(--safe-l));min-height:72px}
 .pc-action-bar-info{display:none}
 .pc-btn-guardar{flex:1;min-width:0;min-height:52px;padding:12px}
}
@media(max-width:480px){.pc-emp-wizard-controls{gap:7px}.pc-emp-wizard-controls .btn{padding:9px 7px;font-size:.9rem}}
#btnGuardarPaquete[hidden]{display:none}

@media (orientation:portrait){
    .pc-action-bar-info{ display:none; } /* en vertical se prioriza el botón, ancho completo */
    .pc-btn-guardar{ flex:1; min-width:0; }
}

/* Tablets muy angostas en portrait: reducir el relleno de las tarjetas un poco */
@media (max-width:600px){
    .pc-emp-body{overflow-x:hidden}
    .pc-emp-shell,.pc-emp-workspace,.pc-panel,.pc-panel-detail,#estacionArmadoCard,#formEstacionArmado{width:100%;min-width:0;max-width:100%}
    .pc-emp-workspace{padding:12px;gap:12px}
    .pc-panel{padding:12px}
    .pc-panel-detail{overflow-x:hidden}
    .pc-tabs-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;overflow:visible;padding:0}
    .pc-tab-item{width:100%;min-width:0;white-space:normal;justify-content:flex-start;gap:7px;padding:10px;font-size:.84em;line-height:1.25}
    .pc-tab-item span:not(.cnt){white-space:normal;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
    .pc-tab-item .cnt{flex:0 0 auto;padding:2px 7px}
    .pc-estacion{display:block;width:100%;min-width:0}
    .pc-estacion>div:first-child,.pc-mezcla-panel{width:100%;min-width:0;max-width:100%}
    .pc-estacion>div:first-child{margin-bottom:10px}
    .pc-sacos-grid{width:100%;min-width:0;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
    .pc-saco-card{min-width:0;max-width:100%;padding:9px;overflow:hidden}
    .pc-saco-card .nombre{overflow-wrap:anywhere;line-height:1.2}
    .pc-mezcla-panel{padding:12px}
    .pc-mezcla-fila{display:grid;grid-template-columns:18px minmax(0,1fr) minmax(76px,88px) 40px;gap:6px;width:100%;min-width:0}
    .pc-mezcla-fila .nombre{white-space:normal;overflow:hidden;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;line-height:1.2}
    .pc-mezcla-fila input{width:100%;min-width:0;max-width:100%;padding-inline:7px;font-size:.9rem}
    .pc-mezcla-fila .pc-bulto-remove{width:40px;min-width:40px;min-height:40px;padding:6px}
    .pc-paquete-box{padding:11px}
    .pc-paquete-box .fila{gap:8px;flex-wrap:wrap;min-width:0}
    .pc-paquete-box .fila>*{min-width:0}
    .pc-paquete-box .fila .form-control{width:100%;max-width:120px}
}
</style>

<div class="pc-emp-shell" id="empShell">
    <div class="pc-emp-workspace" id="empWorkspace">

        <aside class="pc-panel pc-panel-list">
            <div class="pc-list-switch" role="tablist">
                <button type="button" class="pc-list-switch-btn activo" id="btnVistaPendientes" onclick="cambiarVistaLista('pendientes')" role="tab" aria-selected="true">
                    <i class="fa-solid fa-layer-group"></i> Pendientes
                </button>
                <button type="button" class="pc-list-switch-btn" id="btnVistaRegistros" onclick="cambiarVistaLista('registros')" role="tab" aria-selected="false">
                    <i class="fa-solid fa-clock-rotate-left"></i> Mis empaquetados
                </button>
            </div>

            <div class="pc-stat-row" id="statRowEmp"></div>

            <div class="pc-list-section" id="seccionPendientes">
                <p class="pc-panel-lead">Toca un producto para empezar a armar su paquete.</p>
                <div class="pc-tabs-toolbar">
                    <div class="pc-tabs-row" id="tabsEmpaquetado"></div>
                </div>
            </div>

            <div class="pc-list-section" id="seccionRegistros" style="display:none;">
                <p class="pc-panel-lead">Solo consulta. Si hay un error, comunícate con el administrador.</p>
                <div class="pc-stat-row" id="resumenMisEmpaquetados"></div>
                <div class="pc-mis-registros" id="misRegistrosLista">
                    <div class="pc-est-empty">Cargando...</div>
                </div>
            </div>
        </aside>

        <main class="pc-panel pc-panel-detail">
            <div id="estacionVaciaCard">
                <div class="pc-est-empty">
                    <i class="fa-solid fa-hand-pointer"></i>
                    Elige un producto en la lista para empezar a armar un paquete.
                </div>
            </div>

            <div id="estacionArmadoCard" style="display:none;">
                <div class="pc-estacion-toolbar">
                    <button type="button" class="pc-btn-volver-productos" onclick="volverAProductos()"><i class="fa-solid fa-arrow-left"></i> Productos</button>
                    <h4 id="estacionArmadoTitulo" tabindex="-1">Armar paquete</h4>
                </div>

                <form id="formEstacionArmado">
                    <input type="hidden" id="est_producto_id" value="0">
                    <div class="pc-emp-wizard-progress" aria-live="polite">
                        <span id="empWizardPasoTexto">Paso 1 de 2</span>
                        <div class="progress" role="progressbar" aria-label="Progreso del empaquetado" aria-valuemin="1" aria-valuemax="2" aria-valuenow="1"><div class="progress-bar" id="empWizardBarra" style="width:50%"></div></div>
                    </div>
                    <section class="pc-emp-wizard-step active" data-emp-wizard-step="1">
                    <p class="pc-estacion-titulo-paso"><span class="num">1</span> Datos del empaquetado</p>
                    <div class="mb-3">
                        <label class="form-label">Unidad de medida *</label>
                        <select class="form-select form-select-lg" id="est_unidad_medida" required style="max-width:280px;"></select>
                        <small class="text-muted" id="avisoUnidadEstacion" style="display:none;">
                            Este producto no tiene "Salida en Empaquetado" configurada — selecciónala aquí.
                        </small>
                    </div>
                    <div class="mb-3" id="est_maquina_wrap" style="display:none;">
                        <label class="form-label" for="est_maquina_id">Máquina *</label>
                        <select class="form-select form-select-lg" id="est_maquina_id" style="max-width:420px;">
                            <option value="">Selecciona una máquina...</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Operarios * <span class="pc-chip-count" id="est_operarios_count"></span></label>
                        <small class="text-muted d-block mb-2">Tu usuario ya está seleccionado. Solo aparecen operarios habilitados para Empaquetado.</small>
                        <div id="est_operarios_chips" class="pc-chip-wrap"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Sucursal *</label>
                        <div id="est_sucursal_chips" class="pc-chip-wrap pc-chip-wrap-scroll"></div>
                    </div>
                    </section>

                    <section class="pc-emp-wizard-step" data-emp-wizard-step="2">
                    <div id="bloqueBultos">
                        <p class="pc-estacion-titulo-paso"><span class="num">2</span> Arma los paquetes</p>
                        <div class="pc-packer-switch" role="tablist" aria-label="Materiales y paquetes">
                            <button type="button" data-packer-pane="disponibles" aria-pressed="true">Disponibles</button>
                            <button type="button" data-packer-pane="paquetes" aria-pressed="false">Paquetes <span id="bultosTabCount"></span></button>
                        </div>
                        <div class="pc-packer-layout">
                            <section class="pc-packer-pane" id="paneDisponibles" aria-hidden="false">
                                <h5 class="pc-packer-pane-title">Toca un color para agregarlo</h5>
                                <p class="pc-packer-active-hint" id="paqueteActivoHint">Selecciona un paquete para empezar.</p>
                                <p class="pc-estacion-hint mb-2" id="colorGranularidadHint">Añade los colores que necesites al paquete activo. Se respeta la capacidad total y cada origen queda identificado.</p>
                                <button type="button" class="btn btn-sm btn-outline-primary mb-2" onclick="escanearOrigenQR()"><i class="fa-solid fa-qrcode"></i> Escanear saco</button>
                                <div class="pc-packer-scroll"><div class="pc-sacos-grid" id="sacosBultoGrid"></div></div>
                            </section>
                            <section class="pc-packer-pane" id="panePaquetes" aria-hidden="false">
                                <h5 class="pc-packer-pane-title">Paquetes en preparación</h5>
                                <div class="pc-packer-scroll"><div id="listaBultos"></div></div>
                                <button type="button" class="btn btn-outline-secondary pc-btn-tap mt-2 mb-1" onclick="agregarBulto()">
                                    <i class="fa-solid fa-plus"></i> Agregar paquete
                                </button>
                                <div class="pc-bultos-total">
                                    <span><span id="bultosCount">0</span> paquete(s)</span>
                                    <span>Total: <b id="bultosTotal">0</b></span>
                                </div>
                            </section>
                        </div>
                    </div>

                    <div id="bloqueMezcla" style="display:none;">
                        <p class="pc-estacion-titulo-paso"><span class="num">2</span> Registra la mezcla</p>
                        <p class="pc-estacion-hint">Toca un saco para llevarlo a la mezcla. Ajusta el kg exacto después.</p>
                        <div class="pc-estacion">
                            <div>
                                <div class="pc-sacos-grid" id="sacosMezclaGrid"></div>
                            </div>
                            <div class="pc-mezcla-panel">
                                <p class="pc-mezcla-panel-titulo">Mezcla actual</p>
                                <div class="pc-mezcla-lista" id="listaMezclaOrigenes"></div>

                                <div class="pc-paquete-box">
                                    <div class="fila">
                                        <span>Kg totales mezclados</span>
                                        <b id="mezclaKgTotal">0</b>
                                    </div>
                                    <div class="fila mt-2">
                                        <label class="form-label mb-0">Bolsas producidas (<span id="mezclaUnidadesPorBolsa">144</span> und c/u) *</label>
                                        <input type="number" min="1" step="1" class="form-control form-control-sm" style="max-width:120px; min-height:44px;"
                                            id="mezclaBolsasProducidas" oninput="actualizarBolsasProducidas(this.value)" placeholder="Ej. 50">
                                    </div>
                                    <div class="fila mt-2" style="font-size:.85em;">
                                        <span class="text-muted">Estimado teórico</span>
                                        <span><b id="mezclaBolsasTeoricas">-</b> bolsas <span id="mezclaDiferenciaBadge" class="badge" style="display:none; margin-left:6px;"></span></span>
                                    </div>
                                    <div class="fila mt-2" style="font-size:.8em; color:#9a9585;">
                                        <span>Paquete de <span id="mezclaBolsasPorPaquete">24</span> bolsas</span>
                                        <span id="mezclaPaqueteFrac">0 / 24</span>
                                    </div>
                                    <div class="pc-paquete-barra"><div id="mezclaPaqueteBarra" style="width:0%;"></div></div>
                                    <div class="text-muted mt-1" style="font-size:.78em;">
                                        ≈ <span id="mezclaPaquetesEstimados">0</span> paquete(s) de <span id="mezclaBolsasPorPaqueteHint">24</span> bolsas (solo referencia para transporte)
                                    </div>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-outline-secondary pc-btn-tap mt-2" onclick="agregarOrigenMezcla()">
                            <i class="fa-solid fa-plus"></i> Agregar saco/color manualmente
                        </button>
                    </div>
                    </section>
                </form>
            </div>
        </main>

    </div>
</div>

<div class="pc-action-bar" id="actionBarEmp">
    <div class="pc-action-bar-info">
        <div class="titulo">Resumen</div>
        <div class="valor" id="accionBarResumen">Selecciona un producto</div>
    </div>
    <div class="pc-emp-wizard-controls" id="empWizardControls">
        <button type="button" class="btn btn-outline-secondary" id="empWizardAnterior" onclick="moverPasoEmpaquetado(-1)" hidden>← Anterior</button>
        <button type="button" class="btn btn-primary" id="empWizardSiguiente" onclick="moverPasoEmpaquetado(1)">Siguiente →</button>
    </div>
    <button type="submit" form="formEstacionArmado" class="pc-btn-guardar" id="btnGuardarPaquete">
        <i class="fa-solid fa-floppy-disk"></i> Guardar paquete
    </button>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="../assets/js/device-tracking.js"></script>
<script src="../assets/js/app-common.js"></script>
<script src="../assets/js/qr-camera.js?v=20261114"></script>
<?php if (FEATURE_STICKER_QR): ?><script src="../assets/js/traceability-stickers.js?v=20261114-3"></script><?php endif; ?>
<script>
const FEATURE_STICKER_QR = <?= FEATURE_STICKER_QR ? 'true' : 'false' ?>;
const OPERARIO_ID     = <?= json_encode($operarioId) ?>;
const OPERARIO_NOMBRE = <?= json_encode($operarioNombre) ?>;

const CONTROLADOR_EMPAQUETADO = '../controllers/clssEmpaquetado.php';
const CONTROLADOR_SUCURSAL    = '../controllers/clssSucursal.php';

const llamarEmpaquetado = (accion, params = {}) => llamar(CONTROLADOR_EMPAQUETADO, accion, params);
const llamarSucursal    = (accion, params = {}) => llamar(CONTROLADOR_SUCURSAL, accion, params);

let estacionProductoIdActual = 0;
let empUnidadesCache = null;
let empOperariosCache = null;
let empMaquinasCache = null;
let origenesDisponiblesCache = [];
let unidadEmpaquetadoProductoActual = null;
let reglasEmpaquetadoActuales = null;
let bultosState = [];
let bultoActivoTempId = null;
let mezclaOrigenes = [];
let contadorMezclaOrigen = 0;
let bolsasProducidasValor = '';
let contadorBulto = 0;
let contadorColorRow = 0;
let estOperariosSeleccionados = [];
let estSucursalSeleccionada = 0;

let capacidadEnUnidadOrigenActual = null;

let cacheFilasEmpaquetado = [];
let tabActivoEmp = null;

let registrosGlobalCache = [];

let vistaListaActual = 'pendientes';
let pasoWizardEmpaquetado = 1;
const empWizardResponsive = window.matchMedia('(max-width: 1024px)');

document.addEventListener('DOMContentLoaded', () => {
    // DeviceTracking.pedirNombreSiFalta(); // <-- NUEVO

    document.querySelectorAll('[data-packer-pane]').forEach(btn => {
        btn.addEventListener('click', () => seleccionarPanelPacker(btn.dataset.packerPane));
    });

    cargarPendientesEmpaquetado();
    cargarMisRegistros();
    iniciarAutoRefreshEmp();
    actualizarResumenBarraAccion();
});

empWizardResponsive.addEventListener('change', () => mostrarPasoEmpaquetado(pasoWizardEmpaquetado));

const POLL_INTERVAL_MS_EMP = 30000;
let pollTimerEmp = null;
let refrescoAutoEmpEnCurso = false;
function iniciarAutoRefreshEmp() {
    if (pollTimerEmp) clearInterval(pollTimerEmp);
    pollTimerEmp = setInterval(async () => {
        if (document.hidden || refrescoAutoEmpEnCurso) return;
        refrescoAutoEmpEnCurso = true;
        try {
            await Promise.all([cargarMisRegistros(), cargarPendientesEmpaquetado()]);
            // Solo refresca los sacos/colores disponibles si el operario no
            // está editando un campo (para no interrumpir la captura).
            if (estacionProductoIdActual && !document.activeElement?.closest('#formEstacionArmado')) {
                await refrescarOrigenesSilencioso();
            }
        } catch (error) {
            console.error('No se pudo actualizar automáticamente Empaquetado:', error);
        } finally {
            refrescoAutoEmpEnCurso = false;
        }
    }, POLL_INTERVAL_MS_EMP);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) { cargarMisRegistros(); cargarPendientesEmpaquetado(); }
    });
}


function formatearCantidadEmp(n) {
    if (n === null || n === undefined || n === '') return '-';
    return Number(n).toLocaleString('es-PE', { maximumFractionDigits: 4 });
}
function formatearFechaHoraLegibleEmp(fechaIso) {
    if (!fechaIso) return '';
    const [fecha, hora] = String(fechaIso).split(' ');
    if (!fecha) return fechaIso;
    const [y, m, d] = fecha.split('-');
    return `${d}/${m}/${y}${hora ? ' ' + hora.substring(0, 5) : ''}`;
}
function esFechaHoyEmp(fechaIso) {
    if (!fechaIso) return false;
    const hoy = new Date();
    const hoyStr = `${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-${String(hoy.getDate()).padStart(2, '0')}`;
    return String(fechaIso).split(' ')[0] === hoyStr;
}
function parseJsonColumnaEmp(v) {
    if (!v) return [];
    if (typeof v === 'string') { try { return JSON.parse(v) || []; } catch (e) { return []; } }
    return Array.isArray(v) ? v : [];
}
function textoBultosDetalle(bultos) {
    if (!bultos || bultos.length === 0) return '-';
    return bultos.map(b => {
        if (b.kg_total_mezclados !== undefined) {
            const colores = (b.colores || [])
                .map(c => `${c.color_nombre ?? 'Sin color'}: ${formatearCantidadEmp(c.cantidad_kg)} kg`)
                .join(', ');
            return `${formatearCantidadEmp(b.cantidad)} bolsas (mezcla — ${colores})`;
        }
        const colores = (b.colores || [])
            .map(c => `${c.color_nombre ?? 'Sin color'}: ${formatearCantidadEmp(c.cantidad)}`)
            .join(', ');
        return `${formatearCantidadEmp(b.cantidad)}${colores ? ` (${colores})` : ''}`;
    }).join(' + ');
}
function textoOperariosEmp(r) {
    const lista = parseJsonColumnaEmp(r.js_operarios);
    if (lista.length > 0) return lista.map(o => o.nombre_completo).join(', ');
    return r.operario_nombre ?? '-';
}
function registroEsDeOperarioActual(r) {
    const lista = parseJsonColumnaEmp(r.js_operarios);
    if (lista.length > 0) return lista.some(o => o.operario_id == OPERARIO_ID);
    return r.operario_id == OPERARIO_ID;
}

const PALETA_COLOR_FALLBACK = {
    'VERDE': '#639922', 'AZUL': '#378ADD', 'CELESTE': '#5DB8E8', 'ROJO': '#E24B4A',
    'AMARILLO': '#EF9F27', 'NARANJA': '#D85A30', 'MORADO': '#7F77DD', 'VIOLETA': '#7F77DD',
    'ROSADO': '#D4537E', 'ROSA': '#D4537E', 'NEGRO': '#2C2C2A', 'BLANCO': '#D3D1C7',
    'GRIS': '#888780', 'MARRON': '#712B13', 'CAFE': '#712B13', 'TURQUESA': '#1D9E75',
    'PLOMO': '#5F5E5A', 'BEIGE': '#B4B2A9',
};
function colorHexPara(colorNombre, colorHexBD) {
    if (colorHexBD) return colorHexBD.startsWith('#') ? colorHexBD : `#${colorHexBD}`;
    const clave = String(colorNombre ?? '').trim().toUpperCase();
    if (PALETA_COLOR_FALLBACK[clave]) return PALETA_COLOR_FALLBACK[clave];
    let hash = 0;
    for (let i = 0; i < clave.length; i++) hash = clave.charCodeAt(i) + ((hash << 5) - hash);
    const hue = Math.abs(hash) % 360;
    return `hsl(${hue}, 45%, 55%)`;
}

function cambiarVistaLista(vista) {
    vistaListaActual = vista;
    const esPendientes = vista === 'pendientes';

    document.getElementById('seccionPendientes').style.display = esPendientes ? 'block' : 'none';
    document.getElementById('seccionRegistros').style.display = esPendientes ? 'none' : 'block';
    document.getElementById('btnVistaPendientes').classList.toggle('activo', esPendientes);
    document.getElementById('btnVistaRegistros').classList.toggle('activo', !esPendientes);
    document.getElementById('btnVistaPendientes').setAttribute('aria-selected', esPendientes);
    document.getElementById('btnVistaRegistros').setAttribute('aria-selected', !esPendientes);

    document.getElementById('empWorkspace').classList.toggle('pc-vista-registros', !esPendientes);
    if (!esPendientes) document.getElementById('empWorkspace').classList.remove('pc-vista-armado-movil');
    document.getElementById('empShell').classList.toggle('pc-shell-solo-lista', !esPendientes);
    document.getElementById('actionBarEmp').classList.toggle('pc-oculta', !esPendientes);

    if (!esPendientes) cargarMisRegistros();
}

function actualizarResumenBarraAccion() {
    const el = document.getElementById('accionBarResumen');
    const btn = document.getElementById('btnGuardarPaquete');
    if (!el || !btn) return;

    if (!estacionProductoIdActual) {
        el.textContent = 'Selecciona un producto';
        btn.disabled = true;
        document.getElementById('empWizardSiguiente').disabled = true;
        return;
    }
    btn.disabled = false;
    document.getElementById('empWizardSiguiente').disabled = false;

    if (esModoMezcla()) {
        const kgTotal = mezclaOrigenes.reduce((s, m) => s + (parseFloat(m.cantidad_kg) || 0), 0);
        const bolsas = parseFloat(bolsasProducidasValor) || 0;
        el.textContent = `${formatearCantidadEmp(kgTotal)} kg mezclados · ${formatearCantidadEmp(bolsas)} bolsas`;
    } else {
        const total = bultosState.reduce((s, b) => s + totalBulto(b), 0);
        const capacidad = capacidadEnUnidadOrigenActual; // CAMBIO
        const unidadBase = origenesDisponiblesCache[0]?.unidad_salida_codigo || '';
        let texto = `${bultosState.length} paquete(s) · total ${formatearCantidadEmp(total)}${unidadBase ? ' ' + unidadBase : ''}`;
        if (capacidad) {
            const unidadPaquete = unidadEmpaquetadoProductoActual?.nombre_corto || '';
            texto += ` (= ${formatearCantidadEmp(total / capacidad)} ${unidadPaquete})`;
        }
        el.textContent = texto;
    }
}

function renderOperariosChips(containerId, seleccionados, toggleFnName) {
    const cont = document.getElementById(containerId);
    if (!cont) return;
    if (!empOperariosCache || empOperariosCache.length === 0) {
        cont.innerHTML = '<div class="text-muted" style="font-size:.9em;">(sin operarios disponibles - revisar consola)</div>';
        return;
    }
    cont.innerHTML = empOperariosCache.map(o => {
        const operarioId = Number(o.id);
        const seleccionado = seleccionados.some(id => Number(id) === operarioId);
        const esUsuarioActual = operarioId === Number(OPERARIO_ID);
        return `
        <button type="button" class="pc-chip-tap ${seleccionado ? 'activo' : ''}"
                aria-pressed="${seleccionado ? 'true' : 'false'}"
                onclick="${toggleFnName}(${operarioId})">
            ${o.nombre_completo}${esUsuarioActual ? ' · Tú' : ''}
        </button>`;
    }).join('');

    const contador = document.getElementById('est_operarios_count');
    if (contador) {
        contador.textContent = seleccionados.length > 0
            ? `(${seleccionados.length} seleccionado${seleccionados.length > 1 ? 's' : ''})`
            : '';
    }
}

function toggleOperarioEstacion(id) {
    id = Number(id);
    const i = estOperariosSeleccionados.indexOf(id);
    if (i >= 0) estOperariosSeleccionados.splice(i, 1); else estOperariosSeleccionados.push(id);
    renderOperariosChips('est_operarios_chips', estOperariosSeleccionados, 'toggleOperarioEstacion');
}

function renderSucursalChips(containerId, seleccionadaId, selectFnName) {
    const cont = document.getElementById(containerId);
    if (!cont) return;
    const sucursales = empSucursalesCache || [];
    if (sucursales.length === 0) {
        cont.innerHTML = '<div class="text-muted" style="font-size:.9em;">(sin sucursales)</div>';
        return;
    }
    cont.innerHTML = sucursales.map(s => `
        <button type="button" class="pc-chip-tap ${seleccionadaId == s.id ? 'activo' : ''}"
                onclick="${selectFnName}(${s.id})">
            ${s.nombre}
        </button>`).join('');
}

function seleccionarSucursalEstacion(id) {
    estSucursalSeleccionada = (estSucursalSeleccionada == id) ? 0 : id;
    renderSucursalChips('est_sucursal_chips', estSucursalSeleccionada, 'seleccionarSucursalEstacion');
}

function renderStatRowEmp() {
    const pendientes = new Set(cacheFilasEmpaquetado.map(f => f.producto_id)).size;
    const hoy = registrosGlobalCache.filter(r => esFechaHoyEmp(r.created_at));
    const tuyosHoy = hoy.filter(registroEsDeOperarioActual);
    const disponiblesStock = registrosGlobalCache.filter(r => !r.pasado_venta).length;

    document.getElementById('statRowEmp').innerHTML = `
        <button type="button" class="pc-stat-chip s-gray" onclick="cambiarVistaLista('pendientes')"><div class="ico"><i class="fa-solid fa-layer-group"></i></div><div class="txt"><div class="n">${pendientes}</div><div class="l">Pendientes</div></div></button>
        <button type="button" class="pc-stat-chip s-info" onclick="cambiarVistaLista('registros')"><div class="ico"><i class="fa-solid fa-box"></i></div><div class="txt"><div class="n">${hoy.length}</div><div class="l">Paquetes hoy</div></div></button>
        <button type="button" class="pc-stat-chip s-success" onclick="cambiarVistaLista('registros')"><div class="ico"><i class="fa-solid fa-user-check"></i></div><div class="txt"><div class="n">${tuyosHoy.length}</div><div class="l">Tuyos hoy</div></div></button>
        <button type="button" class="pc-stat-chip s-purple" onclick="cambiarVistaLista('registros')"><div class="ico"><i class="fa-solid fa-warehouse"></i></div><div class="txt"><div class="n">${disponiblesStock}</div><div class="l">En stock</div></div></button>
    `;

    const btnReg = document.getElementById('btnVistaRegistros');
    if (btnReg) {
        const existente = btnReg.querySelector('.badge-cnt');
        if (existente) existente.remove();
        if (tuyosHoy.length > 0) {
            btnReg.insertAdjacentHTML('beforeend', `<span class="badge-cnt">${tuyosHoy.length}</span>`);
        }
    }
}

async function cargarPendientesEmpaquetado() {
    const [jsonEns, jsonProd] = await Promise.all([
        llamarEmpaquetado('LISTARENSAMBLAJESPARAEMPAQUETADO', {}),
        llamarEmpaquetado('LISTARPRODUCCIONESPARAEMPAQUETADO', {})
    ]);

    if (!jsonEns.success) console.error('Error LISTARENSAMBLAJESPARAEMPAQUETADO:', jsonEns.message);
    if (!jsonProd.success) console.error('Error LISTARPRODUCCIONESPARAEMPAQUETADO:', jsonProd.message);
    if (!jsonEns.success && !jsonProd.success) {
        cacheFilasEmpaquetado = [];
        renderTabsEmp();
        actualizarEstacionArmado();
        renderStatRowEmp();
        return;
    }

    const filasEns = (jsonEns.success ? jsonEns.ensamblajes : []).map(f => ({
        ...f,
        origen_tipo: 'ensamblaje',
        origen_id: f.ensamblaje_id
    }));
    const filasProd = (jsonProd.success ? jsonProd.producciones : []).map(f => ({
        ...f,
        origen_tipo: 'produccion',
        origen_id: f.produccion_id,
        cantidad_disponible: f.cantidad_disponible
    }));
    cacheFilasEmpaquetado = [...filasEns, ...filasProd];

    if (tabActivoEmp !== null && !cacheFilasEmpaquetado.some(f => claveTabEmp(f) === tabActivoEmp)) {
        tabActivoEmp = null;
    }
    if (tabActivoEmp === null && cacheFilasEmpaquetado.length > 0) {
        tabActivoEmp = claveTabEmp(cacheFilasEmpaquetado[0]);
    }

    renderTabsEmp();
    actualizarEstacionArmado();
    renderStatRowEmp();
}

function claveTabEmp(fila) {
    return fila.producto_id != null ? `id:${fila.producto_id}` : `cod:${fila.producto_codigo ?? ''}`;
}

function renderTabsEmp() {
    const cont = document.getElementById('tabsEmpaquetado');

    const grupos = new Map();
    cacheFilasEmpaquetado.forEach(f => {
        const clave = claveTabEmp(f);
        const label = `${f.producto_codigo ?? ''} - ${f.producto_descripcion ?? 'Sin nombre'}`;
        if (!grupos.has(clave)) grupos.set(clave, { label, count: 0 });
        grupos.get(clave).count++;
    });

    if (grupos.size === 0) {
        cont.innerHTML = '<span class="text-muted" style="padding:12px 0;">No hay productos pendientes de empaquetar.</span>';
        return;
    }

    const tabs = [...grupos.entries()].sort((a, b) => a[1].label.localeCompare(b[1].label));

    cont.innerHTML = tabs.map(([clave, info]) => `
        <button type="button" class="pc-tab-item ${tabActivoEmp === clave ? 'activo' : ''}"
                onclick="seleccionarTabEmp('${clave}')" title="${info.label.replace(/"/g, '&quot;')}">
            <i class="fa-solid fa-layer-group"></i>
            <span>${info.label}</span>
            <span class="cnt">${info.count}</span>
        </button>`).join('');
}

function seleccionarTabEmp(clave) {
    tabActivoEmp = clave;
    if (vistaListaActual !== 'pendientes') cambiarVistaLista('pendientes');
    mostrarPasoEmpaquetado(1);
    const vistaVertical = window.matchMedia('(orientation: portrait)').matches;
    document.getElementById('empWorkspace').classList.toggle('pc-vista-armado-movil', vistaVertical);
    document.getElementById('actionBarEmp').classList.remove('pc-oculta');
    renderTabsEmp();
    actualizarEstacionArmado();
    if (vistaVertical) {
        document.getElementById('estacionArmadoCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function mostrarPasoEmpaquetado(paso) {
    pasoWizardEmpaquetado = Math.max(1, Math.min(2, paso));
    document.querySelectorAll('#formEstacionArmado [data-emp-wizard-step]').forEach(el => {
        el.classList.toggle('active', Number(el.dataset.empWizardStep) === pasoWizardEmpaquetado);
    });
    const texto = document.getElementById('empWizardPasoTexto');
    const barra = document.getElementById('empWizardBarra');
    const progreso = barra?.closest('[role="progressbar"]');
    if (texto) texto.textContent = `Paso ${pasoWizardEmpaquetado} de 2`;
    if (barra) barra.style.width = `${pasoWizardEmpaquetado * 50}%`;
    if (progreso) progreso.setAttribute('aria-valuenow', String(pasoWizardEmpaquetado));
    document.getElementById('empWizardAnterior').hidden = pasoWizardEmpaquetado === 1;
    document.getElementById('empWizardSiguiente').hidden = pasoWizardEmpaquetado === 2;
    document.getElementById('empWizardSiguiente').disabled = !estacionProductoIdActual;
    document.getElementById('btnGuardarPaquete').hidden = empWizardResponsive.matches && pasoWizardEmpaquetado !== 2;
}

function moverPasoEmpaquetado(delta) {
    const siguiente = pasoWizardEmpaquetado + delta;
    if (siguiente > pasoWizardEmpaquetado && pasoWizardEmpaquetado === 1) {
        const unidad = document.getElementById('est_unidad_medida');
        if (!unidad.value) {
            Swal.fire('Falta la unidad', 'Selecciona la unidad de medida para continuar.', 'warning');
            return;
        }
        if (!estOperariosSeleccionados.length) {
            Swal.fire('Falta información', 'Selecciona al menos un operario para continuar.', 'warning');
            return;
        }
        if (!estSucursalSeleccionada) {
            Swal.fire('Falta la sucursal', 'Selecciona la sucursal donde se armó este paquete.', 'warning');
            return;
        }
        const maquina = document.getElementById('est_maquina_id');
        if (maquina.required && !maquina.value) {
            Swal.fire('Falta seleccionar máquina', 'Este producto requiere elegir la máquina utilizada en Empaquetado.', 'warning');
            return;
        }
    }
    mostrarPasoEmpaquetado(siguiente);
    document.getElementById('estacionArmadoCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function volverAProductos() {
    document.getElementById('empWorkspace').classList.remove('pc-vista-armado-movil');
    document.getElementById('actionBarEmp').classList.add('pc-oculta');
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function seleccionarPanelPacker(panel) {
    const disponiblesActivo = panel === 'disponibles';
    document.getElementById('paneDisponibles').setAttribute('aria-hidden', disponiblesActivo ? 'false' : 'true');
    document.getElementById('panePaquetes').setAttribute('aria-hidden', disponiblesActivo ? 'true' : 'false');
    document.querySelectorAll('[data-packer-pane]').forEach(btn => {
        const activo = btn.dataset.packerPane === panel;
        btn.classList.toggle('activo', activo);
        btn.setAttribute('aria-pressed', activo ? 'true' : 'false');
    });
}

async function actualizarEstacionArmado() {
    const estCard = document.getElementById('estacionArmadoCard');
    const vacCard = document.getElementById('estacionVaciaCard');

    const fila = cacheFilasEmpaquetado.find(f => claveTabEmp(f) === tabActivoEmp);
    if (!fila) {
        estCard.style.display = 'none';
        vacCard.style.display = 'block';
        estacionProductoIdActual = 0;
        if (cacheFilasEmpaquetado.length === 0) document.getElementById('empWorkspace').classList.remove('pc-vista-armado-movil');
        actualizarResumenBarraAccion();
        return;
    }

    const productoId = fila.producto_id;
    const label = `${fila.producto_codigo ?? ''} - ${fila.producto_descripcion ?? ''}`;

    vacCard.style.display = 'none';
    estCard.style.display = 'block';
    document.getElementById('estacionArmadoTitulo').textContent = `Armar paquete — ${label}`;
    document.getElementById('est_producto_id').value = productoId;

    if (estacionProductoIdActual === productoId) return;

    await cargarEstacionParaProducto(productoId);
}

let tokenCargaEstacion = 0;

async function cargarEstacionParaProducto(productoId) {
    estacionProductoIdActual = productoId;
    const miToken = ++tokenCargaEstacion;   // <-- NUEVO

    bultosState = [];
    bultoActivoTempId = null;
    mezclaOrigenes = [];
    bolsasProducidasValor = '';
    const campoBolsasProducidas = document.getElementById('mezclaBolsasProducidas');
    if (campoBolsasProducidas) campoBolsasProducidas.value = '';

    await Promise.all([
        cargarSelectsEstacion(),
        cargarOrigenesDisponibles(productoId, miToken),   // <-- pasa el token
    ]);

    if (miToken !== tokenCargaEstacion) return;   // <-- descarta si ya quedó obsoleto

    aplicarUnidadEmpaquetadoFija();
    inicializarBloqueFormulario();
    actualizarResumenBarraAccion();
}

async function cargarOrigenesDisponibles(productoId, miToken) {
    const json = await llamarEmpaquetado('BUSCARORIGENESDISPONIBLES', { producto_id: productoId });

    if (miToken !== tokenCargaEstacion) return;   // <-- respuesta vieja, se ignora

    if (!json.success) console.error('Error BUSCARORIGENESDISPONIBLES:', json.message);
    origenesDisponiblesCache = json.success ? (json.origenes || []) : [];
    unidadEmpaquetadoProductoActual = json.success ? (json.unidad_empaquetado || null) : null;
    reglasEmpaquetadoActuales = json.success ? (json.reglas_empaquetado || null) : null;
    capacidadEnUnidadOrigenActual = json.success ? (json.capacidad_en_unidad_origen ?? null) : null;
    aplicarMaquinaEmpaquetado();
    actualizarEtiquetasMezcla();
}

async function escanearOrigenQR() {
    const valor = await new Promise(resolve => window.abrirLectorQR(resolve));
    const codigo = String(valor || '').trim();
    const prod = codigo.match(/^PR-(\d{10})-(\d{5})-(\d{5})-(\d{5})$/);
    const ens = codigo.match(/^E-(\d{10})-(\d{5})-(\d{5})$/);
    if (!prod && !ens) { if (codigo) Swal.fire('QR no válido', 'Escanea el sticker de una pasada o un ensamblaje.', 'warning'); return; }
    if (!estacionProductoIdActual) { Swal.fire('Selecciona producto', 'Primero abre la estación de empaquetado para un producto.', 'info'); return; }
    await cargarOrigenesDisponibles(estacionProductoIdActual, ++tokenCargaEstacion);
    const tipo = prod ? 'produccion' : 'ensamblaje';
    const id = Number((prod || ens)[1]);
    const origen = origenesDisponiblesCache.find(item => item.origen_tipo === tipo && Number(item.origen_id) === id);
    const sucursalQr = Number((prod || ens)[2]);
    const idRelacionado = Number((prod || ens)[3]);
    if (!origen || (origen.origen_sucursal && Number(origen.origen_sucursal) !== sucursalQr)
        || (prod && origen.origen_molde_id && Number(origen.origen_molde_id) !== idRelacionado)
        || (ens && origen.origen_producto_id && Number(origen.origen_producto_id) !== idRelacionado)) {
        Swal.fire('Origen no disponible', 'El QR no pertenece a un saco disponible para este producto, sucursal o etapa.', 'warning'); return;
    }
    const qrMeta = { codigo_qr: codigo, pasada: prod ? Number(prod[4]) : null };
    const modosMezcla = reglasEmpaquetadoActuales?.conversion_peso_a_unidad === true
        || reglasEmpaquetadoActuales?.conversion_peso_a_unidad === 1
        || reglasEmpaquetadoActuales?.conversion_peso_a_unidad === '1';
    if (modosMezcla) tocarSacoMezcla(tipo, id, qrMeta); else tocarSacoBulto(tipo, id, qrMeta);
}

function aplicarMaquinaEmpaquetado() {
    const requerida = reglasEmpaquetadoActuales?.requiere_maquina_empaquetado === true
        || reglasEmpaquetadoActuales?.requiere_maquina_empaquetado === 1
        || reglasEmpaquetadoActuales?.requiere_maquina_empaquetado === '1'
        || reglasEmpaquetadoActuales?.requiere_maquina_empaquetado === 'true';
    const contenedor = document.getElementById('est_maquina_wrap');
    const select = document.getElementById('est_maquina_id');
    if (!contenedor || !select) return;
    contenedor.style.display = requerida ? '' : 'none';
    select.required = requerida;
    if (!requerida) select.value = '';
}

async function cargarMisRegistros() {
    const cont = document.getElementById('misRegistrosLista');
    const json = await llamarEmpaquetado('LISTARTODOSEMPAQUETADOS', {});
    if (!json.success) {
        cont.innerHTML = `<div class="pc-est-empty" style="color:#c94a4a;">${json.message}</div>`;
        return;
    }

    registrosGlobalCache = json.empaquetados || [];
    renderStatRowEmp();

    const misRegistros = registrosGlobalCache
        .filter(registroEsDeOperarioActual)
        .sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)));

    const cantidadesPorUnidad = misRegistros.reduce((totales, r) => {
        const unidad = r.unidad_corto || 'Unidad';
        totales[unidad] = (totales[unidad] || 0) + Number(r.cantidad_tota || 0);
        return totales;
    }, {});
    const totalPropio = Object.entries(cantidadesPorUnidad).map(([unidad, cantidad]) => `${formatearCantidadEmp(cantidad)} ${unidad}`).join(' · ') || '0';
    const disponiblesPropios = misRegistros.filter(r => !r.pasado_venta).length;
    const vendidosPropios = misRegistros.length - disponiblesPropios;
    document.getElementById('resumenMisEmpaquetados').innerHTML = `
        <div class="pc-stat-chip s-info"><div class="ico"><i class="fa-solid fa-box"></i></div><div class="txt"><div class="n">${misRegistros.length}</div><div class="l">Registros</div></div></div>
        <div class="pc-stat-chip s-success"><div class="ico"><i class="fa-solid fa-scale-balanced"></i></div><div class="txt"><div class="n">${totalPropio}</div><div class="l">Cantidad empaquetada por unidad</div></div></div>
        <div class="pc-stat-chip s-purple"><div class="ico"><i class="fa-solid fa-warehouse"></i></div><div class="txt"><div class="n">${disponiblesPropios}</div><div class="l">Disponibles</div></div></div>
        <div class="pc-stat-chip s-gray"><div class="ico"><i class="fa-solid fa-cart-check"></i></div><div class="txt"><div class="n">${vendidosPropios}</div><div class="l">Vendidos</div></div></div>`;

    if (misRegistros.length === 0) {
        cont.innerHTML = '<div class="pc-est-empty">Aún no tienes registros de empaquetado.</div>';
        return;
    }

    cont.innerHTML = misRegistros.map(r => {
        const bultos = parseJsonColumnaEmp(r.js_cantidades);
        const bultosTexto = textoBultosDetalle(bultos);
        const vendido = !!r.pasado_venta;
        return `
        <div class="pc-reg-card">
            <div class="pc-reg-info">
                <div class="pc-reg-producto">${r.producto_codigo ?? ''} - ${r.producto_descripcion ?? '-'}</div>
                <div class="pc-reg-detalle">${bultosTexto}</div>
                <div class="pc-reg-detalle">${textoOperariosEmp(r)}</div>
            </div>
            <div class="pc-reg-total">${textoDesgloseEmp(r)}</div>
            <div class="pc-reg-fecha">${formatearFechaHoraLegibleEmp(r.created_at)}</div>
            ${vendido
                ? `<span class="pc-reg-badge-vendido">Vendido</span>`
                : `<span class="pc-reg-badge-disp">Disponible</span>`}
            ${FEATURE_STICKER_QR ? `<button type="button" class="btn btn-sm btn-outline-dark" title="Imprimir sticker de procedencia"
                    data-sticker-stage="A" data-sticker-id="${r.id}"
                    data-sticker-code="${r.sticker_unico ?? ''}" data-sticker-tape="${r.codigo_escribir_cinta ?? ''}">
                <i class="fa-solid fa-tag"></i> Sticker
            </button>` : ''}
        </div>`;
    }).join('');
}

function textoDesgloseEmp(r) {
    const desglose = parseJsonColumnaEmp(r.js_desglose);
    if (!desglose || desglose.length === 0) {
        return `${formatearCantidadEmp(r.cantidad_tota)} ${r.unidad_corto ?? ''}`;
    }
    return desglose.map(d => `${formatearCantidadEmp(d.cantidad)} ${d.nombre_corto}`).join(' + ');
}

function eliminarMiRegistro(id) {
    Swal.fire({
        title: '¿Eliminar este registro?',
        text: 'Úsalo solo para corregir un error recién hecho.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then(async (result) => {
        if (!result.isConfirmed) return;
        const json = await llamarEmpaquetado('ELIMINAREMPAQUETADO', { id });
        if (json.success) {
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: json.message, showConfirmButton: false, timer: 1800 });
            const productoAfectado = estacionProductoIdActual;
            await Promise.all([cargarPendientesEmpaquetado(), cargarMisRegistros()]);
            if (productoAfectado) {
                await cargarOrigenesDisponibles(productoAfectado, ++tokenCargaEstacion);
                aplicarUnidadEmpaquetadoFija();
                if (esModoMezcla()) renderMezcla(); else renderBultos();
            }
        } else {
            Swal.fire('Error', json.message, 'error');
        }
    });
}

async function obtenerUnidadesEmp() {
    if (empUnidadesCache) return empUnidadesCache;
    const json = await llamarEmpaquetado('BUSCARUNIDADESMEDIDA', { texto: '' });
    if (!json.success) console.error('Error BUSCARUNIDADESMEDIDA:', json.message);
    empUnidadesCache = json.success ? json.unidades : [];
    return empUnidadesCache;
}
async function obtenerOperariosEmp() {
    if (empOperariosCache) return empOperariosCache;
    const json = await llamarEmpaquetado('BUSCAROPERARIOS');
    if (!json.success) console.error('Error BUSCAROPERARIOS:', json.message);
    empOperariosCache = json.success ? json.operario : [];
    return empOperariosCache;
}
async function obtenerMaquinasEmp() {
    if (empMaquinasCache) return empMaquinasCache;
    const json = await llamarEmpaquetado('BUSCARMAQUINAS');
    if (!json.success) console.error('Error BUSCARMAQUINAS:', json.message);
    empMaquinasCache = json.success ? (json.maquinas || []) : [];
    return empMaquinasCache;
}
let empSucursalesCache = null;
async function obtenerSucursalesEmp() {
    if (empSucursalesCache) return empSucursalesCache;
    const json = await llamarSucursal('LISTARSUCURSALES', { visibilidad: 'activas' });
    empSucursalesCache = json.success ? json.sucursales : [];
    return empSucursalesCache;
}

async function cargarSelectsEstacion() {
    const [unidades, operarios, sucursales, maquinas] = await Promise.all([
        obtenerUnidadesEmp(), obtenerOperariosEmp(), obtenerSucursalesEmp(), obtenerMaquinasEmp()
    ]);
    const sUnidad = document.getElementById('est_unidad_medida');
    sUnidad.innerHTML = unidades.length
        ? '<option value="">Selecciona...</option>' + unidades.map(u => `<option value="${u.id}">${u.nombre} (${u.nombre_corto})</option>`).join('')
        : '<option value="">(sin unidades disponibles - revisar consola)</option>';

    const sMaquina = document.getElementById('est_maquina_id');
    sMaquina.innerHTML = '<option value="">Selecciona una máquina...</option>' + maquinas.map(m => `<option value="${m.id}">${m.alias || m.nombre}</option>`).join('');

    const yoEstoyEnLista = (operarios || []).some(o => o.id == OPERARIO_ID);
    estOperariosSeleccionados = yoEstoyEnLista ? [Number(OPERARIO_ID)] : [];
    renderOperariosChips('est_operarios_chips', estOperariosSeleccionados, 'toggleOperarioEstacion');

    estSucursalSeleccionada = (sucursales && sucursales.length === 1) ? sucursales[0].id : 0;
    renderSucursalChips('est_sucursal_chips', estSucursalSeleccionada, 'seleccionarSucursalEstacion');
}


async function refrescarOrigenesSilencioso() {
    if (!estacionProductoIdActual) return;
    const json = await llamarEmpaquetado('BUSCARORIGENESDISPONIBLES', { producto_id: estacionProductoIdActual });
    if (!json.success) return;
    origenesDisponiblesCache = json.origenes || [];
    unidadEmpaquetadoProductoActual = json.unidad_empaquetado || null;
    reglasEmpaquetadoActuales = json.reglas_empaquetado || null;
    capacidadEnUnidadOrigenActual = json.capacidad_en_unidad_origen ?? null;
    aplicarMaquinaEmpaquetado();
    actualizarEtiquetasMezcla();
    if (esModoMezcla()) renderMezcla(); else renderBultos();
}

function aplicarUnidadEmpaquetadoFija() {
    const sUnidad = document.getElementById('est_unidad_medida');
    const aviso = document.getElementById('avisoUnidadEstacion');

    if (unidadEmpaquetadoProductoActual && unidadEmpaquetadoProductoActual.id) {
        sUnidad.innerHTML = `<option value="${unidadEmpaquetadoProductoActual.id}" selected>
            ${unidadEmpaquetadoProductoActual.nombre} (${unidadEmpaquetadoProductoActual.nombre_corto})
        </option>`;
        sUnidad.disabled = true;
        aviso.style.display = 'none';
    } else {
        sUnidad.disabled = false;
        aviso.style.display = 'block';
    }
}

function claveOrigen(tipo, id) { return `${tipo}:${id}`; }

function cantidadComprometidaOrigen(tipo, id) {
    let total = 0;
    bultosState.forEach(b => b.colores.forEach(c => {
        if (c.origen_tipo === tipo && c.origen_id === id) total += (parseFloat(c.cantidad) || 0);
    }));
    return total;
}

function disponibleRestanteOrigen(tipo, id, excluirTempColorId = null) {
    const o = origenesDisponiblesCache.find(x => x.origen_tipo === tipo && x.origen_id == id);
    if (!o) return 0;
    let comprometido = 0;
    bultosState.forEach(b => b.colores.forEach(c => {
        if (c.origen_tipo === tipo && c.origen_id === id && c.tempColorId !== excluirTempColorId) {
            comprometido += (parseFloat(c.cantidad) || 0);
        }
    }));
    return Math.max(0, (parseFloat(o.disponible) || 0) - comprometido);
}

function limitarCantidadesAlDisponible() {
    const usados = new Map();
    bultosState.forEach(b => b.colores.forEach(c => {
        if (!c.origen_tipo || !c.origen_id) return;
        const clave = claveOrigen(c.origen_tipo, c.origen_id);
        const origen = origenesDisponiblesCache.find(o => o.origen_tipo === c.origen_tipo && o.origen_id == c.origen_id);
        const base = Math.max(0, Number(origen?.disponible) || 0);
        const yaUsado = usados.get(clave) || 0;
        const cantidad = Math.max(0, Number(c.cantidad) || 0);
        c.cantidad = Math.min(cantidad, Math.max(0, base - yaUsado));
        usados.set(clave, yaUsado + c.cantidad);
    }));
}

function totalBulto(bulto) {
    return bulto.colores.reduce((s, c) => s + (parseFloat(c.cantidad) || 0), 0);
}

function agregarBulto() {
    const bulto = { tempId: ++contadorBulto, colores: [] };
    bultosState.push(bulto);
    bultoActivoTempId = bulto.tempId;
    renderBultos();
}

function esModoMezcla() {
    return !!(reglasEmpaquetadoActuales && reglasEmpaquetadoActuales.conversion_peso_a_unidad);
}

function actualizarEtiquetasMezcla() {
    const unidades = Math.max(1, Number(reglasEmpaquetadoActuales?.unidades_por_bolsa) || 144);
    const bolsas = Math.max(1, Number(reglasEmpaquetadoActuales?.bolsas_por_paquete) || 24);
    document.getElementById('mezclaUnidadesPorBolsa').textContent = unidades;
    document.getElementById('mezclaBolsasPorPaquete').textContent = bolsas;
    document.getElementById('mezclaBolsasPorPaqueteHint').textContent = bolsas;
}

function agregarOrigenMezcla() {
    mezclaOrigenes.push({ tempId: ++contadorMezclaOrigen, origen_tipo: '', origen_id: 0, color_id: null, color_nombre: '', cantidad_kg: '' });
    renderMezcla();
}
function quitarOrigenMezcla(tempId) {
    mezclaOrigenes = mezclaOrigenes.filter(o => o.tempId !== tempId);
    renderMezcla();
}

function disponibleKgOrigen(tipo, id, excluirTempId = null) {
    const o = origenesDisponiblesCache.find(x => x.origen_tipo === tipo && x.origen_id == id);
    if (!o) return 0;
    const dispKgBase = o.disponible_kg !== undefined ? parseFloat(o.disponible_kg) : parseFloat(o.disponible);
    let comprometido = 0;
    mezclaOrigenes.forEach(m => {
        if (m.origen_tipo === tipo && m.origen_id === id && m.tempId !== excluirTempId) {
            comprometido += (parseFloat(m.cantidad_kg) || 0);
        }
    });
    return dispKgBase - comprometido;
}

function tocarSacoMezcla(origenTipo, origenId, qrMeta = null) {
    const o = origenesDisponiblesCache.find(x => x.origen_tipo === origenTipo && x.origen_id == origenId);
    if (!o) return;
    const restante = disponibleKgOrigen(origenTipo, origenId);
    if (restante <= 0.0001) return;

    let fila = mezclaOrigenes.find(m => m.origen_tipo === origenTipo && m.origen_id == origenId);
    if (!fila) {
        fila = { tempId: ++contadorMezclaOrigen, origen_tipo: origenTipo, origen_id: parseInt(origenId, 10), color_id: o.color_id, color_nombre: o.color_nombre, cantidad_kg: '' };
        mezclaOrigenes.push(fila);
    }
    if (qrMeta) {
        if (!Array.isArray(fila.qr_scans)) fila.qr_scans = [];
        fila.qr_scans.push({ codigo_qr: qrMeta.codigo_qr, pasada: qrMeta.pasada });
    }
    const actual = parseFloat(fila.cantidad_kg) || 0;
    fila.cantidad_kg = Math.round((actual + restante) * 10000) / 10000;
    renderMezcla();
}

function tocarSacoBulto(origenTipo, origenId, qrMeta = null) {
    if (bultosState.length === 0) agregarBulto();
    let bulto = bultosState.find(item => item.tempId === bultoActivoTempId) || bultosState[bultosState.length - 1];
    let fila = bulto.colores.find(c => c.origen_tipo === origenTipo && c.origen_id == origenId);
    const restanteOrigen = disponibleRestanteOrigen(origenTipo, origenId, fila ? fila.tempColorId : null);
    if (restanteOrigen <= 0.0001) return;

    const capacidad = capacidadEnUnidadOrigenActual; // CAMBIO
    const granularidad = reglasEmpaquetadoActuales?.granularidad_color || 1;
    const incremento = granularidad > 1 ? granularidad : 1;

    if (capacidad !== null && totalBulto(bulto) >= capacidad - 0.0001) {
        const nuevo = { tempId: ++contadorBulto, colores: [] };
        bultosState.push(nuevo);
        bultoActivoTempId = nuevo.tempId;
        bulto = nuevo;
        fila = null;
    }

    const espacioBulto = capacidad !== null
        ? Math.max(0, capacidad - totalBulto(bulto) + (fila ? (parseFloat(fila.cantidad) || 0) : 0))
        : Infinity;
    const aAgregar = Math.min(incremento, restanteOrigen, espacioBulto);
    if (aAgregar <= 0) return;

    if (!fila) {
        const o = origenesDisponiblesCache.find(x => x.origen_tipo === origenTipo && x.origen_id == origenId);
        const filaVacia = bulto.colores.find(c => !c.origen_tipo);
        if (filaVacia) {
            filaVacia.origen_tipo = origenTipo;
            filaVacia.origen_id = parseInt(origenId, 10);
            filaVacia.color_id = o ? o.color_id : null;
            filaVacia.color_nombre = o ? o.color_nombre : '';
            filaVacia.cantidad = aAgregar;
            fila = filaVacia;
        } else {
            fila = {
                tempColorId: ++contadorColorRow, origen_tipo: origenTipo, origen_id: parseInt(origenId, 10),
                color_id: o ? o.color_id : null, color_nombre: o ? o.color_nombre : '', cantidad: aAgregar,
            };
            bulto.colores.push(fila);
        }
    } else {
        fila.cantidad = (parseFloat(fila.cantidad) || 0) + aAgregar;
    }
    if (qrMeta && fila) {
        if (!Array.isArray(fila.qr_scans)) fila.qr_scans = [];
        fila.qr_scans.push({ codigo_qr: qrMeta.codigo_qr, pasada: qrMeta.pasada, cantidad: aAgregar });
    }

    renderBultos();
}

function actualizarOrigenMezcla(tempId, valorSelect) {
    const fila = mezclaOrigenes.find(m => m.tempId === tempId);
    if (!fila) return;
    if (!valorSelect) {
        fila.origen_tipo = ''; fila.origen_id = 0; fila.color_id = null; fila.color_nombre = '';
    } else {
        const [tipo, id] = valorSelect.split(':');
        const o = origenesDisponiblesCache.find(x => x.origen_tipo === tipo && x.origen_id == id);
        fila.origen_tipo = tipo; fila.origen_id = parseInt(id, 10);
        fila.color_id = o ? o.color_id : null;
        fila.color_nombre = o ? o.color_nombre : '';
    }
    renderMezcla();
}
function actualizarCantidadKgMezcla(tempId, valor) {
    const fila = mezclaOrigenes.find(m => m.tempId === tempId);
    if (fila) fila.cantidad_kg = valor;
    actualizarResumenMezcla();
}
function actualizarBolsasProducidas(valor) {
    bolsasProducidasValor = valor;
    actualizarResumenMezcla();
}

function actualizarResumenMezcla() {
    const kgTotal = mezclaOrigenes.reduce((s, m) => s + (parseFloat(m.cantidad_kg) || 0), 0);
    document.getElementById('mezclaKgTotal').textContent = formatearCantidadEmp(kgTotal);

    const pesoUnitG = reglasEmpaquetadoActuales?.peso_unitario_g;
    const elTeorico = document.getElementById('mezclaBolsasTeoricas');
    const elDiff = document.getElementById('mezclaDiferenciaBadge');
    const elPaquetes = document.getElementById('mezclaPaquetesEstimados');

    const bolsasPorPaquete = Math.max(1, Number(reglasEmpaquetadoActuales?.bolsas_por_paquete) || 24);
    const unidadesPorBolsa = Math.max(1, Number(reglasEmpaquetadoActuales?.unidades_por_bolsa) || 144);
    elPaquetes.textContent = formatearCantidadEmp((parseFloat(bolsasProducidasValor) || 0) / bolsasPorPaquete);

    const bolsas = parseFloat(bolsasProducidasValor) || 0;
    const frac = Math.min(bolsas, bolsasPorPaquete);
    document.getElementById('mezclaPaqueteFrac').textContent = `${Math.round(frac)} / ${bolsasPorPaquete}`;
    document.getElementById('mezclaPaqueteBarra').style.width = ((frac / bolsasPorPaquete) * 100) + '%';

    if (pesoUnitG && kgTotal > 0) {
        const bolsasTeoricas = (kgTotal * 1000) / pesoUnitG / unidadesPorBolsa;
        elTeorico.textContent = formatearCantidadEmp(bolsasTeoricas);
        const declarado = parseFloat(bolsasProducidasValor) || 0;
        if (declarado > 0 && bolsasTeoricas > 0) {
            const diffPct = Math.abs(declarado - bolsasTeoricas) / bolsasTeoricas * 100;
            elDiff.style.display = 'inline-block';
            if (diffPct > 20) {
                elDiff.className = 'badge bg-danger';
                elDiff.textContent = `⚠ Difiere ${diffPct.toFixed(0)}%`;
            } else if (diffPct > 8) {
                elDiff.className = 'badge bg-warning text-dark';
                elDiff.textContent = `Difiere ${diffPct.toFixed(0)}%`;
            } else {
                elDiff.className = 'badge bg-success';
                elDiff.textContent = `Dentro de lo esperado`;
            }
        } else {
            elDiff.style.display = 'none';
        }
    } else {
        elTeorico.textContent = '-';
        elDiff.style.display = 'none';
    }
    actualizarResumenBarraAccion();
}

function renderSacosMezclaGrid() {
    const cont = document.getElementById('sacosMezclaGrid');
    if (!cont) return;
    if (origenesDisponiblesCache.length === 0) {
        cont.innerHTML = '<div class="text-muted" style="font-size:.9em;">No hay sacos disponibles para este producto.</div>';
        return;
    }
    cont.innerHTML = origenesDisponiblesCache.map(o => {
        const restante = disponibleKgOrigen(o.origen_tipo, o.origen_id);
        const enMezcla = mezclaOrigenes.find(m => m.origen_tipo === o.origen_tipo && m.origen_id == o.origen_id);
        const enMezclaKg = enMezcla ? (parseFloat(enMezcla.cantidad_kg) || 0) : 0;
        const agotado = restante <= 0.0001;
        const origenLabel = o.origen_tipo === 'ensamblaje' ? `Ensamblaje #${o.origen_id}` : `Producción #${o.origen_id}`;
        const hex = colorHexPara(o.color_nombre, o.color_hex);
        return `
        <button type="button" class="pc-saco-card ${agotado ? 'agotado' : ''}"
                onclick="tocarSacoMezcla('${o.origen_tipo}', ${o.origen_id})" title="Tocar para agregar a la mezcla">
            ${enMezclaKg > 0 ? `<span class="en-mezcla">${formatearCantidadEmp(enMezclaKg)} kg</span>` : ''}
            <div class="swatch" style="background:${hex};"></div>
            <p class="nombre">${o.color_nombre ?? 'Sin color'}</p>
            <p class="origen">${origenLabel}</p>
            <p class="disp">disp: ${formatearCantidadEmp(restante)} kg</p>
        </button>`;
    }).join('');
}

function renderSacosBultoGrid() {
    const cont = document.getElementById('sacosBultoGrid');
    if (!cont) return;
    if (origenesDisponiblesCache.length === 0) {
        cont.innerHTML = '<div class="text-muted" style="font-size:.9em;">No hay sacos disponibles para este producto.</div>';
        return;
    }
    cont.innerHTML = origenesDisponiblesCache.map(o => {
        const restante = Math.max(0, disponibleRestanteOrigen(o.origen_tipo, o.origen_id));
        const comprometido = cantidadComprometidaOrigen(o.origen_tipo, o.origen_id);
        const agotado = restante <= 0.0001;
        const origenLabel = o.origen_tipo === 'ensamblaje' ? `Ensamblaje #${o.origen_id}` : `Producción #${o.origen_id}`;
        const hex = colorHexPara(o.color_nombre, o.color_hex);
        return `
        <button type="button" class="pc-saco-card ${agotado ? 'agotado' : ''} ${comprometido > 0 ? 'en-paquete' : ''}"
                onclick="tocarSacoBulto('${o.origen_tipo}', ${o.origen_id})" title="Tocar para agregar al paquete actual">
            ${comprometido > 0 ? `<span class="en-mezcla">+${formatearCantidadEmp(comprometido)}</span>` : ''}
            <div class="swatch" style="background:${hex};"></div>
            <p class="nombre">${o.color_nombre ?? 'Sin color'}</p>
            <p class="origen">${origenLabel}</p>
            <p class="disp">disp: ${formatearCantidadEmp(restante)} ${o.unidad_salida_codigo || ''}</p>
        </button>`;
    }).join('');
}

function renderMezcla() {
    renderSacosMezclaGrid();
    const cont = document.getElementById('listaMezclaOrigenes');
    if (!cont) return;
    const filasConValor = mezclaOrigenes.filter(m => m.origen_tipo || parseFloat(m.cantidad_kg) > 0);
    if (filasConValor.length === 0) {
        cont.innerHTML = '<div class="text-muted" style="font-size:.9em;">Toca un saco a la izquierda para empezar a mezclar.</div>';
        actualizarResumenMezcla();
        return;
    }
    cont.innerHTML = filasConValor.map(m => {
        const hex = m.origen_tipo ? colorHexPara(m.color_nombre, (origenesDisponiblesCache.find(x => x.origen_tipo === m.origen_tipo && x.origen_id == m.origen_id) || {}).color_hex) : '#d3d1c7';
        const maxKg = m.origen_tipo ? disponibleKgOrigen(m.origen_tipo, m.origen_id, m.tempId) + (parseFloat(m.cantidad_kg) || 0) : null;
        const origenLabel = m.origen_tipo ? (m.origen_tipo === 'ensamblaje' ? `Ensamblaje #${m.origen_id}` : `Producción #${m.origen_id}`) : 'Sin asignar';
        return `
        <div class="pc-mezcla-fila">
            <span class="swatch-mini" style="background:${hex};"></span>
            <span class="nombre" title="${m.color_nombre ?? 'Sin color'} · ${origenLabel}">${m.color_nombre ?? 'Sin color'} · ${origenLabel}</span>
            <input type="number" min="0.0001" step="0.0001" ${maxKg !== null ? `max="${maxKg}"` : ''} class="form-control form-control-sm"
                   placeholder="Kg" value="${m.cantidad_kg}"
                   oninput="actualizarCantidadKgMezcla(${m.tempId}, this.value)">
            <button type="button" class="pc-bulto-remove" onclick="quitarOrigenMezcla(${m.tempId})" title="Quitar">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>`;
    }).join('');
    actualizarResumenMezcla();
}

function inicializarBloqueFormulario() {
    const modoMezcla = esModoMezcla();
    document.getElementById('bloqueBultos').style.display = modoMezcla ? 'none' : 'block';
    document.getElementById('bloqueMezcla').style.display = modoMezcla ? 'block' : 'none';
    if (modoMezcla) {
        renderMezcla();
    } else {
        if (bultosState.length === 0) agregarBulto(); else renderBultos();
        seleccionarPanelPacker('disponibles');
    }
}

function quitarBulto(tempId) {
    bultosState = bultosState.filter(b => b.tempId !== tempId);
    if (bultoActivoTempId === tempId) bultoActivoTempId = bultosState.length ? bultosState[bultosState.length - 1].tempId : null;
    renderBultos();
}
function seleccionarBultoParaAgregar(tempId) {
    bultoActivoTempId = tempId;
    renderBultos();
    seleccionarPanelPacker('disponibles');
}
function distribuirParejoBulto(bultoTempId) {
    const bulto = bultosState.find(b => b.tempId === bultoTempId);
    if (!bulto) return;
    const colores = bulto.colores.filter(c => c.origen_tipo && c.origen_id);
    if (colores.length < 2) return;
    const capacidad = capacidadEnUnidadOrigenActual;
    const unidad = String(origenesDisponiblesCache[0]?.unidad_salida_codigo || '').toUpperCase();
    const cantidadActual = colores.reduce((s, c) => s + (parseFloat(c.cantidad) || 0), 0);
    const objetivoTotal = capacidad !== null && capacidad !== undefined ? Number(capacidad) : cantidadActual;
    if (!(objetivoTotal > 0)) return;

    // La granularidad define el incremento al tocar la tarjeta; no limita
    // el reparto parejo, que también debe funcionar con muchos colores.
    const maximos = colores.map(c => {
        const actual = parseFloat(c.cantidad) || 0;
        return Math.max(0, disponibleRestanteOrigen(c.origen_tipo, c.origen_id, c.tempColorId) + actual);
    });
    const cantidadIgual = Math.min(objetivoTotal / colores.length, ...maximos);
    const paso = /^(DOC|DOCENA|DOCENAS|UND|UNIDAD|UNIDADES)$/.test(unidad) ? 1 : 0.0001;
    const igualRedondeado = Math.floor((cantidadIgual + 1e-9) / paso) * paso;
    if (igualRedondeado <= 0) {
        Swal.fire('No se puede repartir', 'La cantidad disponible no alcanza para asignar al menos una unidad a cada color.', 'info');
        return;
    }
    colores.forEach(c => { c.cantidad = igualRedondeado; });
    renderBultos();
}
function agregarColorABulto(bultoTempId) {
    const bulto = bultosState.find(b => b.tempId === bultoTempId);
    if (!bulto) return;
    bulto.colores.push({ tempColorId: ++contadorColorRow, origen_tipo: '', origen_id: 0, color_id: null, color_nombre: '', cantidad: '' });
    renderBultos();
}
function quitarColorDeBulto(bultoTempId, tempColorId) {
    const bulto = bultosState.find(b => b.tempId === bultoTempId);
    if (!bulto) return;
    bulto.colores = bulto.colores.filter(c => c.tempColorId !== tempColorId);
    renderBultos();
}
function actualizarOrigenColor(bultoTempId, tempColorId, valorSelect) {
    const bulto = bultosState.find(b => b.tempId === bultoTempId);
    if (!bulto) return;
    const fila = bulto.colores.find(c => c.tempColorId === tempColorId);
    if (!fila) return;
    if (!valorSelect) {
        fila.origen_tipo = ''; fila.origen_id = 0; fila.color_id = null; fila.color_nombre = '';
    } else {
        const [tipo, id] = valorSelect.split(':');
        const o = origenesDisponiblesCache.find(x => x.origen_tipo === tipo && x.origen_id == id);
        fila.origen_tipo = tipo; fila.origen_id = parseInt(id, 10);
        fila.color_id = o ? o.color_id : null;
        fila.color_nombre = o ? o.color_nombre : '';
    }
    renderBultos();
}
function elegirColorEnFilaBulto(bultoTempId, tempColorId, origenTipo, origenId) {
    actualizarOrigenColor(bultoTempId, tempColorId, claveOrigen(origenTipo, origenId));
}
function actualizarCantidadColor(bultoTempId, tempColorId, valor) {
    const bulto = bultosState.find(b => b.tempId === bultoTempId);
    if (!bulto) return;
    const fila = bulto.colores.find(c => c.tempColorId === tempColorId);
    if (fila) {
        const solicitada = Math.max(0, Number(valor) || 0);
        const restante = fila.origen_tipo ? Math.max(0, disponibleRestanteOrigen(fila.origen_tipo, fila.origen_id, fila.tempColorId)) : Infinity;
        const capacidad = capacidadEnUnidadOrigenActual;
        const espacio = capacidad !== null && capacidad !== undefined
            ? Math.max(0, Number(capacidad) - (totalBulto(bulto) - (Number(fila.cantidad) || 0)))
            : Infinity;
        fila.cantidad = Math.min(solicitada, restante, espacio);
        const input = document.getElementById(`cant-color-${tempColorId}`);
        if (input) {
            input.value = fila.cantidad || '';
            input.max = String(Math.max(0, Math.min(restante, espacio)));
        }
    }
    renderSacosBultoGrid();
    actualizarResumenBultos();
}

function renderBultos() {
    limitarCantidadesAlDisponible();
    renderSacosBultoGrid();
    const cont = document.getElementById('listaBultos');
    const capacidad = capacidadEnUnidadOrigenActual; // CAMBIO

    if (bultosState.length === 0) {
        cont.innerHTML = '<div class="text-muted" style="font-size:.9em;">Agrega al menos un bulto.</div>';
        actualizarResumenBultos();
        return;
    }

    cont.innerHTML = bultosState.map((b, idx) => {
        const total = totalBulto(b);
        const excedido = capacidad !== null && total > capacidad + 0.0001;
        const textoTotal = capacidad !== null
            ? `total: ${formatearCantidadEmp(total)} / ${formatearCantidadEmp(capacidad)}`
            : `total: ${formatearCantidadEmp(total)}`;

        const filasColores = b.colores.map(c => {
            const valorActual = c.origen_tipo ? claveOrigen(c.origen_tipo, c.origen_id) : '';
            const opciones = origenesDisponiblesCache.map(o => {
                const clave = claveOrigen(o.origen_tipo, o.origen_id);
                const restante = disponibleRestanteOrigen(o.origen_tipo, o.origen_id, c.tempColorId);
                const deshabilitado = restante <= 0.0001 && clave !== valorActual;
                const origenLabel = o.origen_tipo === 'ensamblaje' ? `Ensamblaje #${o.origen_id}` : `Producción #${o.origen_id}`;
                return `<option value="${clave}" ${clave === valorActual ? 'selected' : ''} ${deshabilitado ? 'disabled' : ''}>
                    ${o.color_nombre ?? 'Sin color'} · ${origenLabel} (disp: ${formatearCantidadEmp(restante)})
                </option>`;
            }).join('');

            const restanteOrigenActual = c.origen_tipo ? disponibleRestanteOrigen(c.origen_tipo, c.origen_id, c.tempColorId) : null;
            const espacioRestanteBulto = capacidad !== null ? Math.max(0, capacidad - (total - (parseFloat(c.cantidad) || 0))) : null;
            const topes = [restanteOrigenActual, espacioRestanteBulto].filter(v => v !== null && v !== undefined);
            const maxInput = topes.length > 0 ? Math.max(0, Math.min(...topes)) : null;

            const origenActual = origenesDisponiblesCache.find(o => o.origen_tipo === c.origen_tipo && o.origen_id == c.origen_id);
            const hexActual = origenActual ? colorHexPara(origenActual.color_nombre, origenActual.color_hex) : '#d9dee8';
            const disponibleTexto = origenActual ? `Disponible: ${formatearCantidadEmp(disponibleRestanteOrigen(c.origen_tipo, c.origen_id, c.tempColorId))} ${origenActual.unidad_salida_codigo || ''}` : 'Elige un origen disponible';
            return `
            <div class="pc-color-row">
                <span class="pc-package-color-dot" style="background:${hexActual}"></span>
                <div class="pc-package-color-info">
                    <select class="form-select form-select-sm" aria-label="Color y origen" onchange="actualizarOrigenColor(${b.tempId}, ${c.tempColorId}, this.value)">
                        <option value="">Selecciona color/origen...</option>
                        ${opciones}
                    </select>
                    <small>${disponibleTexto}</small>
                </div>
                <input type="number" min="0" step="0.0001" ${maxInput !== null ? `max="${maxInput}"` : ''} id="cant-color-${c.tempColorId}" class="form-control form-control-sm"
                       aria-label="Cantidad para este color" placeholder="Cantidad" value="${c.cantidad}"
                       oninput="actualizarCantidadColor(${b.tempId}, ${c.tempColorId}, this.value)">
                <button type="button" class="pc-bulto-remove" onclick="quitarColorDeBulto(${b.tempId}, ${c.tempColorId})" title="Quitar color">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>`;
        }).join('');

        return `
        <div class="pc-bulto-card" style="${excedido ? 'border-color:#c94a4a;' : ''}">
            <div class="pc-bulto-card-head" style="${excedido ? 'color:#c94a4a;' : ''}">
                <div class="resumen">
                    <span>Paquete ${idx + 1} — ${textoTotal}${excedido ? ' ⚠ excede la capacidad' : ''}</span>
                    <span class="contador-colores">${b.colores.filter(c => c.origen_tipo && c.origen_id).length} colores</span>
                </div>
                <div>
                    ${bultoActivoTempId === b.tempId
                        ? '<span class="badge text-bg-primary">En edición</span>'
                        : `<button type="button" class="btn btn-sm btn-outline-primary" onclick="seleccionarBultoParaAgregar(${b.tempId})">Agregar colores aquí</button>`}
                    <button type="button" class="pc-bulto-remove" onclick="quitarBulto(${b.tempId})" title="Quitar bulto">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </div>
            </div>
            ${b.colores.length === 0 ? '<p class="pc-paquete-vacio"><i class="fa-solid fa-hand-pointer"></i> Elige colores en “Disponibles” para agregarlos a este paquete.</p>' : ''}
            ${filasColores}
            <div class="pc-package-actions">
                ${b.colores.filter(c => c.origen_tipo && c.origen_id).length > 1 ? `<button type="button" class="btn btn-sm btn-outline-secondary" onclick="distribuirParejoBulto(${b.tempId})" title="Reparte por igual entre los colores y respeta el disponible de cada producción"><i class="fa-solid fa-scale-balanced"></i> Repartir parejo</button>` : ''}
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="seleccionarBultoParaAgregar(${b.tempId})">
                    <i class="fa-solid fa-plus"></i> Elegir más colores
                </button>
            </div>
        </div>`;
    }).join('');
    actualizarResumenBultos();
}

function actualizarResumenBultos() {
    const total = bultosState.reduce((s, b) => s + totalBulto(b), 0);
    document.getElementById('bultosCount').textContent = bultosState.length;
    document.getElementById('bultosTabCount').textContent = bultosState.length > 0 ? `(${bultosState.length})` : '';
    const indiceActivo = bultosState.findIndex(b => b.tempId === bultoActivoTempId);
    const hintPaquete = document.getElementById('paqueteActivoHint');
    if (hintPaquete) hintPaquete.textContent = indiceActivo >= 0 ? `Añadiendo colores al paquete ${indiceActivo + 1}` : 'Selecciona un paquete para empezar.';

    const capacidad = capacidadEnUnidadOrigenActual; // CAMBIO
    const unidadPaquete = unidadEmpaquetadoProductoActual?.nombre_corto || '';
    const unidadBase = origenesDisponiblesCache[0]?.unidad_salida_codigo || '';
    const granularidad = Math.max(1, Number(reglasEmpaquetadoActuales?.granularidad_color) || 1);
    const hintGranularidad = document.getElementById('colorGranularidadHint');
    if (hintGranularidad) {
        hintGranularidad.textContent = `Cada toque agrega ${granularidad} ${unidadBase || 'unidad(es)'} al paquete activo, si hay cantidad disponible y espacio. Puedes añadir todos los colores necesarios; cada origen conserva su trazabilidad.`;
    }

    let texto = `${formatearCantidadEmp(total)}${unidadBase ? ' ' + unidadBase : ''}`;
    if (capacidad) {
        texto += ` (= ${formatearCantidadEmp(total / capacidad)} ${unidadPaquete})`;
    }
    document.getElementById('bultosTotal').textContent = texto;
    actualizarResumenBarraAccion();
}

function obtenerBultosJsonEmp() {
    const bultos = bultosState.map(b => ({
        colores: b.colores
            .filter(c => c.origen_tipo && c.origen_id && parseFloat(c.cantidad) > 0)
            .map(c => ({
                origen_tipo: c.origen_tipo, origen_id: c.origen_id,
                color_id: c.color_id, color_nombre: c.color_nombre,
                cantidad: parseFloat(c.cantidad),
            })),
    })).filter(b => b.colores.length > 0);
    return JSON.stringify(bultos);
}

document.getElementById('formEstacionArmado').addEventListener('submit', async function (e) {
    e.preventDefault();

    if (empWizardResponsive.matches && pasoWizardEmpaquetado !== 2) {
        moverPasoEmpaquetado(1);
        return;
    }

    if (!estSucursalSeleccionada) {
        Swal.fire('Falta la sucursal', 'Selecciona la sucursal donde se armó este paquete.', 'warning');
        return;
    }
    if (estOperariosSeleccionados.length === 0) {
        Swal.fire('Falta información', 'Selecciona al menos un operario.', 'warning');
        return;
    }
    const maquinaIdEmp = document.getElementById('est_maquina_id').value || '';
    if (document.getElementById('est_maquina_id').required && !maquinaIdEmp) {
        Swal.fire('Falta seleccionar máquina', 'Este producto requiere elegir la máquina utilizada en Empaquetado.', 'warning');
        return;
    }

    let params;

    if (esModoMezcla()) {
        const origenesValidos = mezclaOrigenes.filter(m => m.origen_tipo && m.origen_id && parseFloat(m.cantidad_kg) > 0);
        if (origenesValidos.length === 0) {
            Swal.fire('Falta información', 'Toca al menos un saco/color y verifica que tenga kg mayor a 0.', 'warning');
            return;
        }
        const bolsas = parseInt(bolsasProducidasValor, 10);
        if (!bolsas || bolsas <= 0) {
            Swal.fire('Falta información', 'Indica cuántas bolsas se produjeron.', 'warning');
            return;
        }
        params = {
            producto_id: estacionProductoIdActual,
            operarios: JSON.stringify(estOperariosSeleccionados),
            sucursal_id: estSucursalSeleccionada || '',
            maquina_id: maquinaIdEmp,
            mezcla_origenes: JSON.stringify(origenesValidos.map(m => ({
                origen_tipo: m.origen_tipo, origen_id: m.origen_id,
                color_id: m.color_id, color_nombre: m.color_nombre,
                cantidad_kg: parseFloat(m.cantidad_kg),
            }))),
            bolsas_producidas: bolsas,
        };
    } else {
        const bultosJson = obtenerBultosJsonEmp();
        const bultosParsed = JSON.parse(bultosJson);
        if (bultosParsed.length === 0) {
            Swal.fire('Falta información', 'Agrega al menos un bulto con un color/origen y cantidad mayor a 0.', 'warning');
            return;
        }

        const capacidad = capacidadEnUnidadOrigenActual;
        if (capacidad !== null) {
            const totalesExcedidos = bultosParsed
                .map((b, i) => ({ idx: i + 1, total: b.colores.reduce((s, c) => s + c.cantidad, 0) }))
                .filter(b => b.total > capacidad + 0.0001);
            if (totalesExcedidos.length > 0) {
                const detalle = totalesExcedidos.map(b => `Bulto ${b.idx}: ${formatearCantidadEmp(b.total)}`).join(', ');
                Swal.fire('Bulto excede la capacidad',
                    `${detalle} — la capacidad de ${unidadEmpaquetadoProductoActual.nombre} es ${formatearCantidadEmp(capacidad)}. Ajusta las cantidades.`,
                    'warning');
                return;
            }
        }

        params = {
            producto_id: estacionProductoIdActual,
            operarios: JSON.stringify(estOperariosSeleccionados),
            sucursal_id: estSucursalSeleccionada || '',
            maquina_id: maquinaIdEmp,
            bultos: bultosJson,
        };
    }

    const json = await llamarEmpaquetado('CREAREMPAQUETADO', params);

    if (json.success) {
        Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: json.message, showConfirmButton: false, timer: 2200 });

        const productoRecienUsado = estacionProductoIdActual;
        await Promise.all([
            cargarPendientesEmpaquetado(),
            cargarMisRegistros(),
        ]);
        estacionProductoIdActual = 0;
        await cargarEstacionParaProducto(productoRecienUsado);
    } else {
        Swal.fire('Error', json.message, 'error');
    }
});
</script>
</body>
</html>
