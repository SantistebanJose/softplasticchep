<?php
require_once __DIR__ . '/controllers/featureFlags.php';
$pageTitle    = 'Producción';
$pageSubtitle = 'Avances de producción';
$activePage = 'produccion';

include("header.php");
?>

<style>
/* ===================================================================
   Módulo de materiales estilo "menú" — cards de materiales a la
   izquierda, ticket de avance a la derecha. Prefijo pc-mat- / pc-tk-
   para no chocar con el resto del sistema de diseño (pc-*).
   Paleta: tonos de "pellet" de resina plástica, coherente con el
   rubro (Plásticos Chepito). No decorativo porque sí — cada material
   recibe un color estable (hash de su nombre) para reconocerlo de un
   vistazo entre compras repetidas.

   NOTA: ya no existe selección de lote/proveedor en este formulario.
   El usuario solo elige material + cantidad; el backend reparte la
   cantidad automáticamente entre los lotes disponibles (FIFO).
=================================================================== */
:root{
    --resina-1:#2F6FED; --resina-1-bg:#EAF0FE;
    --resina-2:#E23744; --resina-2-bg:#FCEAEC;
    --resina-3:#16A34A; --resina-3-bg:#E8F7EE;
    --resina-4:#D97706; --resina-4-bg:#FDF1E0;
    --resina-5:#7C3AED; --resina-5-bg:#F1EAFD;
    --resina-6:#0E9488; --resina-6-bg:#E2F5F3;
}

.pc-color-dot{
    display:inline-block; width:12px; height:12px; border-radius:50%;
    border:1px solid rgba(0,0,0,.15); vertical-align:middle; margin-right:5px;
}

.pc-mat-layout{
    display:grid; grid-template-columns:1.35fr 1fr; gap:16px; align-items:start;
}
@media (max-width: 900px){ .pc-mat-layout{ grid-template-columns:1fr; } }

.pc-mat-panel, .pc-tk-panel{
    border:1px solid #e7e4dd; border-radius:14px; background:#fdfcfa; overflow:hidden;
}
.pc-mat-panel-head, .pc-tk-panel-head{
    padding:10px 14px; border-bottom:1px solid #eee7db; display:flex;
    justify-content:space-between; align-items:center; background:#fffefb;
}
.pc-mat-panel-head h6, .pc-tk-panel-head h6{ margin:0; font-weight:700; font-size:.95em; }
.pc-mat-search{ padding:10px 12px 0 12px; }

.pc-mat-grid{
    display:grid; grid-template-columns:repeat(auto-fill, minmax(128px,1fr));
    gap:10px; padding:12px; max-height:340px; overflow-y:auto;
}
.pc-mat-card{
    position:relative; border:1px solid #eae6da; border-radius:12px; background:#fff;
    padding:10px 10px 8px 10px; cursor:pointer; text-align:left;
    transition:transform .12s ease, box-shadow .12s ease, border-color .12s ease;
}
.pc-mat-card:hover{ transform:translateY(-2px); box-shadow:0 6px 14px rgba(0,0,0,.07); }
.pc-mat-card.activa{ border-color:var(--card-color, #2F6FED); box-shadow:0 0 0 2px var(--card-color, #2F6FED) inset; }
.pc-mat-card .pellet{
    width:30px; height:30px; border-radius:9px; display:flex; align-items:center; justify-content:center;
    background:var(--card-bg,#EAF0FE); color:var(--card-color,#2F6FED); font-size:.95em; margin-bottom:8px;
}
.pc-mat-card .nombre{ font-weight:600; font-size:.85em; line-height:1.2; display:block; min-height:2.2em; }
.pc-mat-card .stock{ font-size:.72em; color:#8a8578; margin-top:4px; display:block; }
.pc-mat-card .stock b{ color:#4a4636; }
.pc-mat-card .badge-en-ticket{
    position:absolute; top:-6px; right:-6px; background:var(--card-color,#2F6FED); color:#fff;
    font-size:.68em; font-weight:700; border-radius:999px; min-width:18px; height:18px; padding:0 5px;
    display:flex; align-items:center; justify-content:center;
}
.pc-mat-empty{ grid-column:1/-1; text-align:center; color:#9a9585; font-size:.85em; padding:20px 6px; }
.pc-mat-tabs{ display:flex; gap:6px; padding:0 12px 10px 12px; }
.pc-mat-tab{
    flex:1; border:1px solid #e2ddcd; background:#fff; border-radius:9px;
    padding:7px 10px; font-size:.78em; font-weight:600; color:#8a8578;
    display:flex; align-items:center; justify-content:center; gap:6px; cursor:pointer;
    transition:.12s ease;
}
.pc-mat-tab:hover{ border-color:#d8d4c8; color:#5c5947; }
.pc-mat-tab.activo{ background:#152238; border-color:#152238; color:#fff; }

.pc-tk-list{ list-style:none; margin:0; padding:0; max-height:340px; overflow-y:auto; }
.pc-tk-item{ border-bottom:1px dashed #eee2c8; padding:10px 12px; display:flex; gap:10px; }
.pc-tk-item:last-child{ border-bottom:none; }
.pc-tk-item .pellet-sm{
    width:26px; height:26px; border-radius:8px; flex:0 0 auto; display:flex; align-items:center; justify-content:center;
    background:var(--card-bg,#EAF0FE); color:var(--card-color,#2F6FED); font-size:.8em; margin-top:2px;
}
.pc-tk-item .cuerpo{ flex:1; min-width:0; }
.pc-tk-item .nombre{ font-weight:600; font-size:.85em; }
.pc-tk-item .lote-info{ font-size:.72em; color:#8a8578; margin-top:1px; }
.pc-tk-item .lote-info b{ color:#5c5947; }
.pc-tk-item input.comentario{ font-size:.75em; border:none; border-bottom:1px dashed #ddd6c0; width:100%; padding:2px 0; margin-top:6px; background:transparent; }
.pc-tk-item input.comentario:focus{ outline:none; border-color:#d97706; }
.pc-tk-qty{ display:flex; align-items:center; gap:0; flex:0 0 auto; }
.pc-tk-qty button{
    width:24px; height:24px; border:1px solid #e2ddcd; background:#fff; border-radius:6px;
    display:flex; align-items:center; justify-content:center; font-size:.75em; cursor:pointer;
}
.pc-tk-qty button:disabled{ opacity:.35; cursor:not-allowed; }
.pc-tk-qty input{ width:56px; text-align:center; border:none; font-variant-numeric:tabular-nums; font-weight:700; font-size:.85em; }
.pc-tk-remove{ border:none; background:none; color:#c94a4a; font-size:.85em; align-self:flex-start; }
.pc-tk-empty{ text-align:center; color:#9a9585; font-size:.85em; padding:26px 12px; }
.pc-tk-empty i{ font-size:1.6em; display:block; margin-bottom:6px; opacity:.5; }

/* Resumen del ticket: total en kg + cantidad de materiales, justo debajo
   de la lista, a modo de "total a pagar" de una comanda. */
.pc-tk-resumen{
    display:flex; align-items:center; gap:12px;
    padding:12px 14px; border-top:1px solid #eee7db;
    background:linear-gradient(0deg,#fffaf0,#fffefb);
}
.pc-tk-resumen-icon{
    width:36px; height:36px; border-radius:10px; flex:0 0 auto;
    background:var(--pc-blue-light,#EAF0FE); color:var(--pc-blue,#2F6FED);
    display:flex; align-items:center; justify-content:center; font-size:1em;
}
.pc-tk-resumen-texto{ display:flex; flex-direction:column; gap:1px; min-width:0; }
.pc-tk-resumen-texto .total{ font-size:.95em; color:#3a3730; }
.pc-tk-resumen-texto .total b{ font-size:1.15em; color:var(--pc-blue,#2F6FED); }
.pc-tk-resumen-texto .detalle{ font-size:.75em; color:#8a8578; }

/* ===================================================================
   Listado de producción en CARDS, agrupado por PRODUCTO ("escalera").
   Cada grupo tiene un encabezado con el nombre del producto y, debajo,
   la cuadrícula de avances (moldes) que lo están fabricando.
=================================================================== */
.pc-prod-group{ margin-bottom:26px; }
.pc-prod-group:last-child{ margin-bottom:4px; }
.pc-prod-group-header{
    display:flex; align-items:center; gap:10px; margin:4px 0 12px 0;
}
.pc-prod-group-header .linea{ flex:1; height:1px; background:#e7e4dd; }
.pc-prod-group-header .texto{
    font-size:.78em; font-weight:800; letter-spacing:.06em; text-transform:uppercase;
    color:#8a5a10; background:#FDF1E0; border:1px solid #f0dcae; border-radius:999px;
    padding:6px 16px; white-space:nowrap; display:flex; align-items:center; gap:6px;
}
.pc-prod-group-header .texto i{ font-size:.85em; opacity:.8; }
.pc-prod-group-count{ font-weight:600; color:#b8834a; opacity:.85; }

.pc-prod-grid{
    display:grid; grid-template-columns:repeat(auto-fill, minmax(266px,1fr));
    gap:12px; margin-top:4px;
}

/* Card minimalista: sin bloques de color, un solo hairline, jerarquía por
   tipografía y espaciado en vez de fondos/badges. El único acento de color
   vivo es el punto de estado (arriba-izq) y el botón "Pasar a ensamblaje". */
.pc-prod-card{
    border:1px solid #ece9e1; border-radius:12px; background:#fff;
    padding:16px 16px 14px 16px; display:flex; flex-direction:column; gap:10px;
    transition:border-color .15s ease, box-shadow .15s ease;
}
.pc-prod-card:hover{ border-color:#d8d4c8; box-shadow:0 2px 10px rgba(20,18,10,.05); }
.pc-prod-card.inactiva{ opacity:.55; }

.pc-prod-card-top{ display:flex; align-items:center; gap:8px; }
.pc-prod-dot{ width:7px; height:7px; border-radius:50%; flex:0 0 auto; background:#c8c3b4; }
.pc-prod-card.estado-curso .pc-prod-dot{ background:#0B4DA6; animation:pc-pulse-blue 1.6s infinite; }
.pc-prod-card.estado-fin .pc-prod-dot{ background:#16A34A; }
.pc-prod-card.estado-ensamblaje .pc-prod-dot{ background:#8a8578; }
.pc-prod-card.estado-pausada .pc-prod-dot{ background:#D97706; }

.pc-prod-id{ font-size:.72em; color:#a7a293; font-weight:600; }
.pc-prod-estado-txt{ font-size:.72em; color:#8a8578; font-weight:600; }
.pc-prod-card.estado-curso .pc-prod-estado-txt{ color:#0B4DA6; }
.pc-prod-card.estado-fin .pc-prod-estado-txt{ color:#16A34A; }
.pc-prod-card.estado-pausada .pc-prod-estado-txt{ color:#B45309; }
.pc-prod-card-spacer{ flex:1; }
.pc-prod-edit-btn{
    border:none; background:none; color:#c3beae; padding:3px 5px; font-size:.85em; cursor:pointer;
    border-radius:6px; transition:.12s ease; line-height:1;
}
.pc-prod-edit-btn:hover{ color:#2F6FED; background:#EAF0FE; }

.pc-prod-title{ font-size:1em; font-weight:700; color:#1f2430; line-height:1.25; }

.pc-prod-meta{ font-size:.78em; color:#9a9585; line-height:1.4; }
.pc-prod-meta span:not(:last-child)::after{ content:"·"; margin:0 6px; color:#d8d4c8; }

.pc-prod-stats{ display:flex; gap:22px; }
.pc-prod-stat .num{ font-size:1.2em; font-weight:700; color:#1f2430; line-height:1; }
.pc-prod-stat .lbl{ font-size:.66em; color:#9a9585; margin-top:3px; text-transform:uppercase; letter-spacing:.03em; }

.pc-prod-tags{ display:flex; flex-wrap:wrap; gap:6px; }
.pc-prod-tag{ font-size:.7em; color:#8a8578; background:#f6f4ee; border-radius:6px; padding:3px 8px; font-weight:600; }

.pc-prod-corrida-line{ font-size:.78em; color:#9a9585; display:flex; align-items:center; gap:6px; }
.pc-prod-corrida-line b{ color:#5c5947; font-weight:600; }

.pc-prod-card-foot{
    display:flex; align-items:center; gap:2px; padding-top:10px; margin-top:2px;
    border-top:1px solid #f1efe8; flex-wrap:wrap;
}
.pc-prod-wizard-progress{display:flex;align-items:center;gap:14px;margin-bottom:18px;color:#64748b;font-size:.9rem;font-weight:600}
.pc-prod-wizard-progress .progress{flex:1;height:7px;background:#e9edf5;border-radius:999px}
.pc-prod-wizard-progress .progress-bar{background:#1769ff;border-radius:999px;transition:width .2s ease}
.pc-prod-wizard-step{display:none;min-height:250px}
.pc-prod-wizard-step.active{display:block}
.pc-prod-summary{display:grid;gap:10px}
.pc-prod-summary-row{display:grid;grid-template-columns:minmax(110px,.7fr) 2fr;gap:12px;padding:12px 14px;border:1px solid #e5e9f1;border-radius:12px;background:#fbfcfe}
.pc-prod-summary-label{color:#64748b;font-weight:600}
.pc-prod-summary-material{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid #eef0f4}
@media(max-width:575.98px){.pc-prod-summary-row{grid-template-columns:1fr;gap:4px}}
.pc-prod-ghost-btn{
    border:none; background:none; color:#8a8578; font-size:.78em; font-weight:600;
    padding:6px 8px; border-radius:7px; display:inline-flex; align-items:center; gap:5px; cursor:pointer;
    transition:.12s ease;
}
.pc-prod-ghost-btn:hover{ background:#f6f4ee; color:#1f2430; }
.pc-prod-ghost-btn.danger:hover{ color:#c94a4a; background:#FCEAEC; }
.pc-prod-ghost-btn.success:hover{ color:#16A34A; background:#E8F7EE; }
.pc-prod-ghost-btn.warn:hover{ color:#D97706; background:#FDF1E0; }

.pc-prod-sin-ensamblaje{
    font-size:.72em; color:#a7a293; font-style:italic;
    display:flex; align-items:center; gap:5px; margin-top:-2px;
}
.pc-prod-sin-ensamblaje i{ font-size:.9em; opacity:.7; }

.pc-btn-ensamblaje{
    margin-left:auto; padding:7px 13px; font-size:.78em; border-radius:8px; border:none;
    background:#1f2430; color:#fff; font-weight:600; display:inline-flex; align-items:center; gap:6px;
    cursor:pointer; transition:background .12s ease;
}
.pc-btn-ensamblaje:hover{ background:#2F6FED; color:#fff; }

.pc-prod-empty{ text-align:center; color:#9a9585; padding:40px 12px; grid-column:1/-1; }


.pc-tk-total-input{
    width:90px; border:none; border-bottom:2px solid transparent; background:transparent;
    font-weight:700; font-size:1.1em; color:var(--pc-blue,#2F6FED); text-align:right;
    font-variant-numeric:tabular-nums;
}
.pc-tk-total-input:not([readonly]){ border-bottom-color:#d97706; }
.pc-tk-total-input:focus{ outline:none; }

/* ---------- Chips de estadísticas rápidas ---------- */
.pc-stat-row{
    display:grid; grid-template-columns:repeat(4,1fr); gap:12px;
    margin-bottom:18px;
}
.pc-stat-chip{
    border:1px solid #e7e4dd; border-radius:12px; background:#fff;
    padding:12px 14px; display:flex; align-items:center; gap:10px;
    transition:box-shadow .15s ease;
}
.pc-stat-chip:hover{ box-shadow:0 4px 12px rgba(0,0,0,.06); }
.pc-stat-chip .ico{
    width:34px; height:34px; border-radius:9px; flex-shrink:0;
    display:flex; align-items:center; justify-content:center; font-size:15px;
}
.pc-stat-chip .txt .n{ font-size:19px; font-weight:700; line-height:1.15; color:#152238; }
.pc-stat-chip .txt .l{ font-size:11px; color:#8a8578; }
.pc-stat-chip.s-gray .ico{ background:#EEECE6; color:#8a8578; }
.pc-stat-chip.s-info .ico{ background:#E3F2FD; color:#0B4DA6; }
.pc-stat-chip.s-success .ico{ background:#E8F7EE; color:#16A34A; }
.pc-stat-chip.s-warning .ico{ background:#FDF1E0; color:#D97706; }

.pc-ens-step{ display:flex; gap:12px; padding:14px 0; }
.pc-ens-step + .pc-ens-step{ border-top:1px solid #eee7db; }
.pc-ens-step-num{
    width:26px; height:26px; border-radius:50%; flex:0 0 auto;
    background:#152238; color:#fff; font-weight:700; font-size:.8em;
    display:flex; align-items:center; justify-content:center; margin-top:2px;
}
.pc-ens-step-num.alt{ background:#D97706; }
.pc-ens-step-body{ flex:1; min-width:0; }
    .pc-modal-avance .modal-body{max-height:min(78vh,900px);overflow-y:auto;overscroll-behavior:contain}
    .pc-modal-avance .modal-footer{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center}
    .pc-wizard-controls{display:flex;gap:10px;justify-content:space-between;width:100%}
    .pc-wizard-controls .btn{min-height:46px;flex:1}
    @media(max-width:600px){.pc-modal-avance .modal-body{padding:12px}.pc-modal-avance .pc-ens-step{gap:8px;padding:10px 0}.pc-modal-avance .modal-footer{grid-template-columns:1fr;gap:8px}.pc-modal-avance .modal-footer>.btn{width:100%;min-height:46px}.pc-modal-avance .pc-wizard-controls{gap:8px}}
.pc-decision-choice{
    display:flex; align-items:flex-start; gap:14px; width:100%; margin:0;
    padding:16px 18px; border:2px solid #d97706; border-radius:14px;
    background:#fff4dc; box-shadow:0 2px 8px rgba(120,72,0,.10);
}
.pc-decision-choice .form-check-input{
    float:none; flex:0 0 auto; width:2.4em; height:1.3em; margin:3px 0 0;
    cursor:pointer; border:2px solid #8a5a10;
}
.pc-decision-choice .form-check-input:checked{ background-color:#166534; border-color:#166534; }
.pc-decision-choice .decision-text{ display:flex; flex-direction:column; gap:4px; cursor:pointer; }
.pc-decision-choice .form-check-label{ color:#152238; font-size:1.04em; font-weight:800; line-height:1.3; }
.pc-decision-choice .form-text{ margin:0; color:#60420c; font-size:.9em; font-weight:600; }
.pc-decision-choice-last{ border-color:#b45309; background:#ffedd0; }
@media (max-width:560px){ .pc-decision-choice{ padding:15px 14px; gap:12px; } .pc-decision-choice .form-check-label{ font-size:1em; } }

.pc-merma-lista{ display:flex; flex-direction:column; gap:6px; margin-bottom:10px; }
.pc-merma-lista:empty{ display:none; }
.pc-merma-item{
    display:flex; align-items:center; gap:8px; font-size:.8em;
    background:#FDF1E0; border:1px solid #f0dcae; border-radius:8px; padding:6px 10px;
}
.pc-merma-item .dots{ display:flex; gap:2px; flex:0 0 auto; }
.pc-merma-item .cant{ font-weight:700; color:#8a5a10; flex:0 0 auto; }
.pc-merma-item .nota{ color:#8a8578; flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }

.pc-merma-form{ background:#fdfcfa; border:1px dashed #e2ddcd; border-radius:10px; padding:12px; }

@media (max-width:900px){ .pc-stat-row{ grid-template-columns:repeat(2,1fr); } }

/* ---------- Estado visual en las cards de producción ---------- */
.pc-prod-card.pc-flash{ animation:pc-flash-bg 1.8s ease; }
@keyframes pc-flash-bg{
    0%{ background:#FFF6DC; box-shadow:0 0 0 2px #F5D98A inset; }
    100%{ background:#fff; box-shadow:none; }
}

@keyframes pc-pulse-blue{
    0%{ box-shadow:0 0 0 0 rgba(11,77,166,.6); }
    70%{ box-shadow:0 0 0 6px rgba(11,77,166,0); }
    100%{ box-shadow:0 0 0 0 rgba(11,77,166,0); }
}

/* ---------- Pestañas de producto (reemplazan los filtros anteriores) ---------- */
.pc-tabs-toolbar{
    display:flex; align-items:center; justify-content:space-between; gap:16px;
    flex-wrap:wrap; border-bottom:1px solid #e7e4dd; margin-bottom:18px;
}
.pc-tabs-row{
    display:flex; align-items:center; gap:22px; flex-wrap:wrap; row-gap:4px;
}
.pc-tab-item{
    display:flex; align-items:center; gap:8px; padding:10px 2px 12px 2px;
    border:none; background:none; cursor:pointer; font-size:.92em; font-weight:600;
    color:#8a8578; border-bottom:2px solid transparent; white-space:nowrap;
    transition:color .12s ease, border-color .12s ease;
}
.pc-tab-item:hover{ color:#152238; }
.pc-tab-item i{ font-size:.95em; }
.pc-tab-item .cnt{
    background:#EEECE6; color:#5c5947; font-size:.75em; font-weight:700;
    border-radius:999px; padding:2px 8px; min-width:20px; text-align:center;
}
.pc-tab-item.activo{ color:#152238; border-bottom-color:#2F6FED; }
.pc-tab-item.activo .cnt{ background:#152238; color:#fff; }

.pc-toggle-inactivos{
    display:flex; align-items:center; gap:7px; font-size:.82em; color:#8a8578;
    cursor:pointer; user-select:none; padding-bottom:12px; white-space:nowrap;
}
.pc-toggle-inactivos input{ width:15px; height:15px; cursor:pointer; accent-color:#2F6FED; }

/* ---------- Chips de color para merma (multi-selección + nota libre) ---------- */
.pc-merma-chip{
    display:inline-flex; align-items:center; gap:5px; padding:5px 10px;
    border:1px solid #e2ddcd; background:#fff; border-radius:999px;
    font-size:.75em; font-weight:600; color:#5c5947; cursor:pointer;
    transition:.12s ease;
}
.pc-merma-chip:hover{ border-color:#d8d4c8; }
.pc-merma-chip.activo{ background:#152238; border-color:#152238; color:#fff; }
.pc-merma-chip.activo .pc-color-dot{ border-color:rgba(255,255,255,.5); }

/* ---------- Badge "no requiere ensamblaje" ---------- */
.pc-prod-tag.no-ensamblaje{ background:#EEECE6; color:#6b6656; }
.pc-prod-tag.externo-pendiente{ background:#FFF4D6; color:#9A5B00; }
</style>

<div class="pc-card">
    <div class="pc-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2>Producción</h2>
        <?php //echo json_encode($_SESSION)?>
        <button class="pc-btn pc-btn-primary" onclick="abrirModalCrearProduccion()">
            <i class="fa-solid fa-plus"></i> Registrar producción
        </button>
    </div>
<br>
    <div class="pc-stat-row" id="statRowProduccion"></div>

    <!-- Antes había una fila de filtros (texto, operario, máquina, molde,
         color, fechas, estado). Se reemplazó por pestañas de producto:
         al tocar una, se cargan solo los avances de ese producto. El
         toggle "Ver inactivos" es lo único que queda como filtro aparte. -->
    <div class="pc-tabs-toolbar">
        <div class="pc-tabs-row" id="prodProductoTabs"></div>
        <label class="pc-toggle-inactivos" title="Incluir también los avances desactivados">
            <input type="checkbox" id="prodVerInactivos">
            Ver inactivos
        </label>
    </div>

    <div id="gridProducciones">
        <div class="pc-prod-empty">Cargando...</div>
    </div>
</div>

<!-- Modal Crear/Editar -->
<div class="modal fade" id="modalProduccion" tabindex="-1">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <form id="formProduccion">
        <div class="modal-header">
            <h5 class="modal-title" id="modalProduccionTitulo">Registrar producción</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">

          <div id="bannerCambioMolde" class="alert alert-info d-none" role="status"></div>

          <div class="pc-prod-wizard-progress"><span id="prodWizardPasoTexto">Paso 1 de 4</span><div class="progress"><div id="prodWizardBarra" class="progress-bar" style="width:25%"></div></div></div>
          <section class="pc-prod-wizard-step active" data-prod-wizard-step="1">
          <h6 class="mb-3">Molde y color</h6>
          <div class="row">
            <input type="hidden" id="prod_producto_id" value="">
            <div class="col-md-6 mb-2">
                <label class="form-label">Molde *</label>
                <select class="form-select" id="prod_molde_id" required disabled>
                    <option value="">Cargando moldes...</option>
                </select>
                <div class="form-text">El producto terminado se asigna en Ensamblaje.</div>
            </div>
            <div class="col-md-6 mb-2">
                <label class="form-label">Color final producido *</label>
                <select class="form-select" id="prod_color_id" required>
                    <option value="">Selecciona un color...</option>
                </select>
                <div class="form-text">Independiente de los tintes consumidos.</div>
            </div>
          </div>
          </section>

          <section class="pc-prod-wizard-step" data-prod-wizard-step="2">
          <h6 class="mb-3">Operarios y datos de producción</h6>
          <div class="row">
            <div class="col-md-3 mb-2">
                <label class="form-label">Operario(s) *</label>
                <select class="form-select" id="prod_operario_id" multiple>
                </select>
                <div class="form-text">El primero que agregues queda como responsable principal.</div>
            </div>
            <div class="col-md-3 mb-2">
                <label class="form-label">Máquina *</label>
                <select class="form-select" id="prod_maquina_id" required>
                    <option value="">Selecciona...</option>
                </select>
            </div>
            <div class="col-md-3 mb-2">
                <label class="form-label">Categoría de material *</label>
                <select class="form-select" id="prod_categoria_material_id" required>
                    <option value="">Selecciona...</option>
                </select>
            </div>
            <div class="col-md-3 mb-2">
                <label class="form-label">Sucursal *</label>
                <select class="form-select" id="prod_sucursal_id" required>
                    <option value="">Selecciona...</option>
                </select>
            </div>
        </div>

          <div class="row">
            <div class="col-md-4 mb-2">
                <label class="form-label">Fecha de registro</label>
                <input type="datetime-local" class="form-control" id="prod_fecha">
            </div>
            <div class="col-md-8 mb-2">
                <label class="form-label">Observaciones</label>
                <input type="text" class="form-control" id="prod_observaciones" placeholder="Opcional">
            </div>
        </div>
          </section>

          <section class="pc-prod-wizard-step" data-prod-wizard-step="3">
          <h6 class="mb-3">Materiales y tintes</h6>
          <hr>

          <!-- Materiales consumidos: menú de cards + ticket, al estilo de una
               comanda. Cada card es un material; al tocarla se agrega (o se
               suma 1) directamente al ticket, usando el stock total del
               material como límite. Ya no se elige lote/proveedor: eso lo
               reparte el sistema automáticamente al guardar. -->
          <div class="mb-1 d-flex justify-content-between align-items-center">
                <label class="form-label mb-0">Materiales / tintes consumidos *</label>
                <span class="form-text mb-0">Selecciona al menos un material o tinte de la izquierda.</span>
            </div>

          <div class="pc-mat-layout">
            <div class="pc-mat-panel">
                <div class="pc-mat-panel-head">
                    <h6><i class="fa-solid fa-boxes-stacked"></i> Menú de materiales</h6>
                </div>
                <div class="pc-mat-tabs">
                    <button type="button" class="pc-mat-tab activo" data-tipo="material" onclick="seleccionarTabMaterial('material')">
                        <i class="fa-solid fa-cube"></i> Materiales
                    </button>
                    <button type="button" class="pc-mat-tab" data-tipo="tinte" onclick="seleccionarTabMaterial('tinte')">
                        <i class="fa-solid fa-droplet"></i> Tintes
                    </button>
                </div>
                <div class="pc-mat-search">
                    <input type="text" id="prod_mat_buscar" class="form-control form-control-sm" placeholder="Buscar material...">
                </div>
                <div class="pc-mat-grid" id="prod_materiales_grid">
                    <div class="pc-mat-empty">Cargando materiales...</div>
                </div>
            </div>

            <div class="pc-tk-panel">
                <div class="pc-tk-panel-head">
                    <h6><i class="fa-solid fa-receipt"></i> Ticket de este avance</h6>
                </div>
                <ul class="pc-tk-list" id="prod_ticket_list">
                    <li class="pc-tk-empty"><i class="fa-solid fa-basket-shopping"></i>Aún no agregas materiales.<br>Toca una card de la izquierda para empezar.</li>
                </ul>
                <div class="pc-tk-resumen" id="prod_ticket_footer">
                <div class="pc-tk-resumen-icon"><i class="fa-solid fa-scale-balanced"></i></div>
                <div class="pc-tk-resumen-texto">
                    <span class="total">
                    <input type="number" step="1" min="1" id="prod_cantidad" class="pc-tk-total-input" required>                        Kg en total
                    </span>
                    <span class="detalle" id="prod_ticket_total_detalle">0 material(es) en este avance</span>
                </div>
            </div>
            </div>
          </div>
          </section>

          <section class="pc-prod-wizard-step" data-prod-wizard-step="4">
            <h6 class="mb-3">Resumen antes de guardar</h6>
            <div id="prod-resumen-previo" class="pc-prod-summary"></div>
          </section>

        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="button" class="btn btn-outline-secondary" id="prodWizardAnterior" onclick="moverPasoProduccion(-1)" hidden>← Anterior</button>
          <button type="button" class="btn btn-primary" id="prodWizardSiguiente" onclick="moverPasoProduccion(1)">Siguiente →</button>
          <button type="submit" class="btn btn-success" id="prodWizardGuardar" hidden>Confirmar y guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<!-- Modal previo: Cantidad producida (antes de pasar a ensamblaje) -->
<div class="modal fade pc-modal-avance" id="modalCantidadEnsamblaje" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <form id="formCantidadEnsamblaje">
        <div class="modal-header">
            <h5 class="modal-title" id="tituloModalCantidadEnsamblaje"><i class="fa-solid fa-weight-hanging"></i> Cantidad producida</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">

            <div class="pc-ens-step" id="pasoCantidadProducida">
                <div class="pc-ens-step-num">1</div>
            <div class="pc-ens-step-body">
                <div class="form-check form-switch pc-decision-choice mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="produccion_completo">
                    <div class="decision-text">
                        <label class="form-check-label" for="produccion_completo">La producción está completa</label>
                        <div class="form-text">Si no lo marcas, podrás registrar más pasadas.</div>
                    </div>
                </div>
                <div id="bloque_cantidad_individual">
                    <label class="form-label mb-1" id="lbl_cantidad_producida">Cantidad producida (kg) *</label>
                    <input type="number" step="0.0001" min="0.0001" class="form-control"
                           id="cantidad_producida_ensamblaje" placeholder="Ej. 25.5" required autofocus>
                </div>
                <div id="bloque_cantidad_por_operario" class="mt-2" style="display:none;">
                    <div id="lista_cantidad_operarios" class="d-grid gap-2"></div>
                    <div class="alert alert-primary d-flex justify-content-between align-items-center mt-3 mb-0">
                        <strong>Total producido</strong>
                        <strong><span id="total_cantidad_operarios">0</span> <span id="unidad_producida_badge_multi">kg</span></strong>
                    </div>
                    <div class="form-text">Reparte la cantidad entre todas las personas que participaron.</div>
                </div>
                <div id="bloque_cantidad_mixta" class="mt-2" style="display:none;">
                    <div class="alert alert-info py-2">Registra la producción en docenas y unidades para cada operario.</div>
                    <div id="lista_cantidad_mixta" class="d-grid gap-2"></div>
                    <div class="alert alert-primary mt-3 mb-0"><strong>Total:</strong> <span id="total_cantidad_mixta">0 doc + 0 und</span></div>
                </div>
                </div>
            </div>

            <div class="pc-ens-step" id="bloqueDestinoExterno" style="display:none;">
                <div class="pc-ens-step-num">2</div>
                <div class="pc-ens-step-body w-100">
                    <label class="form-label">Destino del ensamblaje *</label>
                    <select id="produccion_destino_ensamblaje" class="form-select">
                        <option value="local">Local · continúa la ruta actual</option>
                        <option value="externo">Externo · se registra su retorno armado</option>
                    </select>
                    <div id="bloqueDestinatarioExterno" class="mt-3" style="display:none;">
                        <label for="produccion_enviado_a" class="form-label">¿A quién se envía? *</label>
                        <input id="produccion_enviado_a" class="form-control" maxlength="160" placeholder="Nombre de la persona o taller">
                    </div>
                </div>
            </div>

            <div class="pc-ens-step" id="tarjetaFotoPesaje">
                <div class="pc-ens-step-num">2</div>
                <div class="pc-ens-step-body w-100">
                    <label class="form-label mb-1">Foto de la balanza *</label>
                    <div class="text-muted small mb-2">Toma al menos una foto (máximo 3) con la cámara. No se permite elegir desde la galería.</div>
                    <button type="button" class="btn btn-outline-primary" id="btnTomarFotoPesaje" onclick="abrirCamaraPesaje()"><i class="fa-solid fa-camera"></i> Tomar foto (0/3)</button>
                    <span id="estadoFotoPesaje" class="small text-danger ms-2">Toma al menos una foto.</span>
                    <div id="fotosPesajePreview" style="display:none;padding-top:12px;gap:10px;flex-wrap:wrap;"></div>
                    <div id="panelCamaraPesaje" style="display:none;padding-top:12px;">
                        <video id="videoCamaraPesaje" autoplay playsinline style="display:none;width:100%;max-height:360px;background:#111;border-radius:10px;"></video>
                        <canvas id="canvasCamaraPesaje" style="display:none;"></canvas>
                        <img id="capturaCamaraPesaje" alt="Foto capturada de la balanza" style="display:none;width:100%;max-height:360px;object-fit:contain;background:#111;border-radius:10px;">
                        <div id="errorCamaraPesaje" class="text-danger small mt-2" style="display:none;"></div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <button type="button" class="btn btn-outline-primary" id="btnCapturarPesaje" style="display:none;" onclick="capturarFotoPesaje()"><i class="fa-solid fa-camera"></i> Capturar</button>
                            <button type="button" class="btn btn-outline-secondary" id="btnNuevaCapturaPesaje" style="display:none;" onclick="reintentarFotoPesaje()">Repetir</button>
                            <button type="button" class="btn btn-success" id="btnConfirmarPesaje" style="display:none;" onclick="confirmarFotoPesaje()">Usar esta foto</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pc-ens-step" id="tarjetaMerma">
                <div class="pc-ens-step-num alt">3</div>
                <div class="pc-ens-step-body">
                    <label class="form-label mb-1">Merma <span class="text-muted fw-normal">(opcional)</span></label>

                    <div id="merma_lista_registrada" class="pc-merma-lista"></div>

                    <div class="pc-merma-form">
                        <div class="d-flex flex-wrap gap-1 mb-2" id="merma_colores_chips"></div>
                        <input type="text" class="form-control form-control-sm mb-2" id="merma_nota"
                               placeholder='Nota opcional (ej. "combinado azul y rojo", "purga")'>
                        <div class="input-group">
                            <input type="number" step="0.0001" min="0.0001" class="form-control"
                                   id="cantidad_merma_kg" placeholder="Cantidad de merma">
                            <span class="input-group-text" id="unidad_merma_badge">KG</span>
                            <button type="button" class="btn btn-outline-danger" id="btnRegistrarMerma">
                                <i class="fa-solid fa-triangle-exclamation"></i> Registrar
                            </button>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-sm mt-2" id="btnCancelarEdicionMerma" style="display:none">Cancelar edición</button>
                    </div>
                </div>
            </div>

            <div class="pc-ens-step pc-ens-step-decision mt-3" id="bloque_ultima_pasada">
                <div class="pc-ens-step-num alt">4</div>
                <div class="pc-ens-step-body w-100">
                    <div class="form-check form-switch pc-decision-choice pc-decision-choice-last">
                        <input class="form-check-input" type="checkbox" role="switch" id="produccion_ultima_pasada">
                        <div class="decision-text">
                            <label class="form-check-label" for="produccion_ultima_pasada">Sí, esta es la última pasada</label>
                            <div class="form-text">Al marcarla se cerrarán las pasadas de esta producción.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pc-ens-step mt-3" id="bloquePausa">
                <div class="pc-ens-step-num alt">5</div>
                <div class="pc-ens-step-body w-100">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="produccion_pausar">
                        <label class="form-check-label" for="produccion_pausar">Detener después de este avance</label>
                    </div>
                    <div class="form-text">Elige si es por cambio de turno o por una emergencia de molde.</div>
                    <div id="pausa_materiales_contenido" class="mt-2" style="display:none"></div>
                </div>
            </div>

        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <div class="pc-wizard-controls">
            <button type="button" class="btn btn-outline-secondary" id="btnPasoAnterior" onclick="moverPasoAvance(-1)">← Anterior</button>
            <button type="button" class="btn btn-outline-primary" id="btnPasoSiguiente" onclick="moverPasoAvance(1)">Siguiente →</button>
          </div>
          <button type="submit" class="btn btn-primary" id="btnSubmitCantidadEnsamblaje">Continuar <i class="fa-solid fa-arrow-right"></i></button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/js/device-tracking.js"></script>
<script src="assets/js/app-common.js"></script>
<?php if (FEATURE_STICKER_QR): ?><script src="assets/js/traceability-stickers.js?v=20261114-3"></script><?php endif; ?>
<script>
const FEATURE_STICKER_QR = <?= FEATURE_STICKER_QR ? 'true' : 'false' ?>;


var total = 0;
const modalProduccion = new bootstrap.Modal(document.getElementById('modalProduccion'));
document.getElementById('modalProduccion').addEventListener('hidden.bs.modal', () => {
    origenCambioMoldeProduccion = 0;
    productoDestinoEmergenciaProduccion = 0;
});

let modoEdicionProduccion = false;
let produccionIdActual = 0;
let origenCambioMoldeProduccion = 0;
let productoDestinoEmergenciaProduccion = 0;
let tsOperario = null;
let materialesProdCache = null; // cache de materiales para las cards
let materialesProdCachePorProducto = {}; // productoId -> materiales[]
let productosMoldeProdCache = null; // cache de productos (para el 1er select en cascada)
let coloresProduccionCache = null;
let categoriasMaterialProdCache = null; // cache de categorías de material para el select
let contadorLineaTicket = 0;
let tipoMaterialActivo = 'material'; // 'material' | 'tinte' — pestaña activa del menú
let pollMaterialesTimer = null;
let ticketLineas = []; // [{tempId, material_id, material_nombre, unidad_corto, color, icono,
                        //   disponible, cantidad, comentario}]

// ── Pestañas de producto (reemplazan los filtros de arriba) ─────────────────
let produccionesCache = [];      // último listado recibido del backend
let productoTabActivo = 'TODOS'; // mostrar todas las producciones desde que se abre el listado

document.addEventListener('DOMContentLoaded', () => {
    //DeviceTracking.pedirNombreSiFalta(); // <-- NUEVO: pide nombre del dispositivo si aún no lo tiene

    cargarProducciones().catch(err => {
        console.error('Error cargando datos iniciales:', err);
        document.getElementById('gridProducciones').innerHTML =
            `<div class="pc-prod-empty" style="color:red;">Error de conexión con el servidor. Revisa la consola (F12).</div>`;
    });

    document.getElementById('prod_mat_buscar').addEventListener('input', renderGridMateriales);

    cargarColoresProduccion();

    document.getElementById('prodVerInactivos').addEventListener('change', () => cargarProducciones());

    iniciarAutoRefresh();
    document.getElementById('modalProduccion').addEventListener('shown.bs.modal', () => {
        iniciarAutoRefreshMaterialesModal();
    });
    document.getElementById('modalProduccion').addEventListener('hidden.bs.modal', () => {
        detenerAutoRefreshMaterialesModal();
    });
});

async function cargarColoresProduccion(seleccion = '') {
    if (!coloresProduccionCache) {
        const json = await llamarColor('LISTARCOLORES', { texto: '', estado: 'activa' });
        coloresProduccionCache = json.success ? json.colores : [];
    }
    const select = document.getElementById('prod_color_id');
    select.innerHTML = '<option value="">Selecciona un color...</option>' +
        coloresProduccionCache.map(c => `<option value="${c.id}">${c.nombre}</option>`).join('');
    select.value = seleccion || '';
}

function esTinte(m) {
    return m.color === true || m.color === 't' || m.color === 'true';
}

function seleccionarTabMaterial(tipo) {
    tipoMaterialActivo = tipo;
    document.querySelectorAll('.pc-mat-tab').forEach(btn => {
        btn.classList.toggle('activo', btn.dataset.tipo === tipo);
    });
    renderGridMateriales();
}
function inicializarTomSelectOperario() {
    if (tsOperario) return;
    // maxItems: null -> permite marcar varios operarios en el mismo avance.
    // El primero que se agregue queda como responsable principal
    // (operario_id), y la lista completa se guarda en js_operarios.
    tsOperario = new TomSelect('#prod_operario_id', {
        valueField: 'id',
        labelField: 'nombre_completo',
        searchField: ['nombre_completo', 'dni'],
        options: [],
        maxItems: null,
        placeholder: 'Buscar por nombre o DNI...',
        render: {
            option: function (data, escape) {
                return `<div>
                    <span>${escape(data.nombre_completo)}</span>
                    ${data.dni ? `<span class="text-muted small"> — DNI ${escape(data.dni)}</span>` : ''}
                    ${data.cargo ? `<div class="text-muted small">${escape(data.cargo)}</div>` : ''}
                </div>`;
            },
            item: function (data, escape) {
                return `<div>${escape(data.nombre_completo)}</div>`;
            }
        }
    });
}
// =============================================================================
// TIEMPO REAL: refresco silencioso en segundo plano
// =============================================================================
const POLL_INTERVAL_MS = 8000; // cada 8s, sin avisar nada al usuario
let pollTimer = null;
let cargandoListadoProducciones = false;
let snapshotEstados = {}; // { produccion_id: 'sin' | 'curso' | 'fin' }

function iniciarAutoRefresh() {
    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(() => {
        if (document.hidden) return; // pestaña en segundo plano: no gastar llamadas
        if (modalProduccion._element.classList.contains('show')) return; // no interrumpir mientras editas
        cargarProducciones(true); // silencioso = true, sin "Cargando..."
    }, POLL_INTERVAL_MS);

    // Al volver a la pestaña, refresca de inmediato (sin avisar nada)
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) cargarProducciones(true);
    });

    // Al cerrar el modal (guardaste, cancelaste, o iniciaste/finalizaste desde
    // otra pestaña), refresca de inmediato al volver a esta vista
    document.getElementById('modalProduccion').addEventListener('hidden.bs.modal', () => {
        cargarProducciones(true);
    });
}
function iniciarAutoRefreshMaterialesModal() {
    if (pollMaterialesTimer) clearInterval(pollMaterialesTimer);
    pollMaterialesTimer = setInterval(() => {
        if (document.hidden) return;
        refrescarMaterialesEnVivo();
    }, POLL_INTERVAL_MS);
}

function detenerAutoRefreshMaterialesModal() {
    if (pollMaterialesTimer) clearInterval(pollMaterialesTimer);
    pollMaterialesTimer = null;
}

// Vuelve a traer el stock real de los materiales del producto actual y
// refresca tanto el menú de cards como el ticket ya armado, por si otro
// operario consumió stock mientras este formulario seguía abierto.
async function refrescarMaterialesEnVivo() {
    const materiales = await obtenerOpcionesMaterialesProd('');

    ticketLineas.forEach(l => {
        const actualizado = materiales.find(m => m.id == l.material_id);
        if (!actualizado) return;
        // cantidadOriginalDb: lo que esta línea ya tenía consumido en BD
        // (solo aplica en modo edición); se suma de vuelta para no penalizar
        // al propio avance que se está editando.
        l.disponible = parseFloat(actualizado.stock_actual) + (l.cantidadOriginalDb || 0);
        if (l.cantidad > l.disponible) l.cantidad = l.disponible;
    });

    renderGridMateriales();
    renderTicket();
}
function actualizarTextoUltimaActualizacion() {
    const el = document.getElementById('lastUpdateTxt');
    if (!el || !ultimaActualizacion) return;
    const segs = Math.floor((Date.now() - ultimaActualizacion) / 1000);
    let texto;
    if (segs < 3) texto = 'Actualizado justo ahora';
    else if (segs < 60) texto = `Actualizado hace <b>${segs}s</b>`;
    else texto = `Actualizado hace <b>${Math.floor(segs / 60)} min</b>`;
    el.innerHTML = texto;
}

const CONTROLADOR_PRODUCCION = 'controllers/clssProduccion.php';
const CONTROLADOR_MOLDES     = 'controllers/clssMoldes.php';
const CONTROLADOR_COLOR      = 'controllers/clssColor.php';
const CONTROLADOR_SUCURSAL   = 'controllers/clssSucursal.php';

const llamarProduccion = (accion, params = {}) => llamar(CONTROLADOR_PRODUCCION, accion, params);
const llamarMoldes     = (accion, params = {}) => llamar(CONTROLADOR_MOLDES, accion, params);
const llamarColor      = (accion, params = {}) => llamar(CONTROLADOR_COLOR, accion, params);
const llamarSucursal   = (accion, params = {}) => llamar(CONTROLADOR_SUCURSAL, accion, params);
let sucursalesProdCache = null;
async function obtenerSucursalesProd() {
    if (sucursalesProdCache) return sucursalesProdCache;
    const json = await llamarSucursal('LISTARSUCURSALES', { visibilidad: 'activas' });
    sucursalesProdCache = json.success ? json.sucursales : [];
    return sucursalesProdCache;
}
function estadoCorto(p) {
    if (p.detenido) return 'pausada';
    if (p.enviado_ensamblaje) return 'ensamblaje';
    if (!p.fecha_hora_inicio) return 'sin';
    if (!p.fecha_hora_fin) return 'curso';
    return 'fin';
}

function renderStatRow(producciones) {
    const activas = producciones.filter(p => !p.deleted_at);
    const sinIniciar = activas.filter(p => estadoCorto(p) === 'sin').length;
    const enCurso = activas.filter(p => estadoCorto(p) === 'curso').length;
    const finalizadas = activas.filter(p => estadoCorto(p) === 'fin').length;
    const kgHoy = activas
        .filter(p => p.fecha && p.fecha.substring(0, 10) === fechaLocalISO())
        .reduce((s, p) => s + Number(p.cantidad || 0), 0);

    document.getElementById('statRowProduccion').innerHTML = `
        <div class="pc-stat-chip s-gray">
            <div class="ico"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="txt"><div class="n">${sinIniciar}</div><div class="l">Sin iniciar</div></div>
        </div>
        <div class="pc-stat-chip s-info">
            <div class="ico"><i class="fa-solid fa-gear"></i></div>
            <div class="txt"><div class="n">${enCurso}</div><div class="l">En curso</div></div>
        </div>
        <div class="pc-stat-chip s-success">
            <div class="ico"><i class="fa-solid fa-flag-checkered"></i></div>
            <div class="txt"><div class="n">${finalizadas}</div><div class="l">Finalizadas</div></div>
        </div>
        <div class="pc-stat-chip s-warning">
            <div class="ico"><i class="fa-solid fa-weight-hanging"></i></div>
            <div class="txt"><div class="n">${formatearCantidadProd(kgHoy)}</div><div class="l">Kg registrados hoy</div></div>
        </div>
    `;
}

function renderListaMermas(p) {
    const cont = document.getElementById('merma_lista_registrada');
    const mermas = p && Array.isArray(p.js_cantidades_merma) ? p.js_cantidades_merma : [];
    if (mermas.length === 0) { cont.innerHTML = ''; return; }

    cont.innerHTML = mermas.map(m => {
        const colores = m.colores || (m.color_nombre ? [{ nombre: m.color_nombre, rgb: m.color_rgb }] : []);
        const dots = colores.map(c => `<span class="pc-color-dot" style="background:${c.rgb || '#ccc'}"></span>`).join('');
        return `<div class="pc-merma-item">
            <span class="dots">${dots}</span>
            <span class="cant">${formatearCantidadProd(m.cantidad)} ${m.unidad_medida || 'KG'}</span>
            <span class="nota">${escaparHtmlMerma(m.merma || (colores.map(c => c.nombre).join(', ') || 'Sin descripción'))}</span>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="editarMermaUI(${Number(m.id)})" aria-label="Editar merma"><i class="fa-solid fa-pen"></i></button>
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="eliminarMermaUI(${Number(m.id)})" aria-label="Eliminar merma"><i class="fa-solid fa-trash"></i></button>
        </div>`;
    }).join('');
}
function escaparHtmlMerma(valor) { return String(valor ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
function formatearCantidadProd(n) {
    return Number(n ?? 0).toLocaleString('es-PE', { maximumFractionDigits: 4 });
}

function abrirFotoPesaje(rutaCodificada) {
    const ruta = decodeURIComponent(String(rutaCodificada || '')).replace(/^\/+/, '');
    const url = /^https:\/\/res\.cloudinary\.com\//i.test(ruta)
        ? ruta
        : `https://res.cloudinary.com/${ruta}`;
    Swal.fire({
        title: 'Foto del pesaje',
        imageUrl: url,
        imageAlt: 'Evidencia fotográfica del pesaje',
        showCloseButton: true,
        showConfirmButton: false,
        didOpen: () => {
            const imagen = document.querySelector('.swal2-image');
            if (imagen) {
                imagen.style.maxWidth = '100%';
                imagen.style.maxHeight = '72vh';
                imagen.style.width = 'auto';
                imagen.style.objectFit = 'contain';
            }
        }
    });
}
function resumenMermasPorUnidad(mermas) {
    const totales = new Map();
    (mermas || []).forEach(m => {
        const unidad = String(m.unidad_medida || 'KG').trim().toUpperCase();
        totales.set(unidad, (totales.get(unidad) || 0) + Number(m.cantidad || 0));
    });
    return [...totales.entries()].map(([unidad, cantidad]) => `${formatearCantidadProd(cantidad)} ${unidad}`).join(' · ');
}
function unidadEtapa(p, campo) {
    const item = p && p.item ? p.item : null;
    if (item && item[campo]) return String(item[campo]).trim();
    // Si falta específicamente la unidad de merma, se usa la de
    // producción del mismo molde como mejor aproximación — es más
    // seguro que asumir "kg" a ciegas cuando el molde en realidad se
    // mide en otra unidad (ej. UND).
    if (campo === 'salida_merma' && item && item['salida_produccion']) {
        return String(item['salida_produccion']).trim();
    }
    return 'kg';
}

function esUnidadEntera(unidad) {
    return (unidad || '').toLowerCase() !== 'kg';
}

// Un molde/producto puede estar configurado para NO pasar por ensamblaje
// (ej. producto terminado que sale directo de producción). item.necesita_ensamblaje
// vale "no" en ese caso; cualquier otro valor (incluyendo ausencia del
// campo, por compatibilidad con moldes viejos sin configurar) se trata
// como "sí necesita ensamblaje".
function necesitaEnsamblaje(p) {
    const item = p && p.item ? p.item : null;
    if (!item || item.necesita_ensamblaje === undefined || item.necesita_ensamblaje === null) return true;
    return String(item.necesita_ensamblaje).trim().toLowerCase() !== 'no';
}

function aplicarUnidadesEtapaModal(p) {
    // La cantidad producida y la merma SIEMPRE usan la unidad configurada
    // en el propio molde ("Salida en Producción" / "Salida de Merma"),
    // sin importar si el molde necesita ensamblaje o no. La unidad de
    // "Salida en Empaquetado" es otra cosa: es la que usa el módulo de
    // Empaquetado más adelante, no la que se registra aquí.
    const unidadProduccion = unidadEtapa(p, 'salida_produccion');
    const unidadMerma = unidadEtapa(p, 'salida_merma');
    const lbl = document.getElementById('lbl_cantidad_producida');
    const inputProducida = document.getElementById('cantidad_producida_ensamblaje');
    lbl.textContent = `Cantidad producida (${unidadProduccion}) *`;
    inputProducida.step = esUnidadEntera(unidadProduccion) ? '1' : '0.0001';
    inputProducida.min = esUnidadEntera(unidadProduccion) ? '1' : '0.0001';
    inputProducida.placeholder = esUnidadEntera(unidadProduccion) ? 'Ej. 120' : 'Ej. 25.5';
    inputProducida.dataset.unidad = unidadProduccion;

    const inputMerma = document.getElementById('cantidad_merma_kg');
    inputMerma.placeholder = `${unidadMerma} de merma`;
    document.getElementById('unidad_merma_badge').textContent = unidadMerma.toUpperCase();
    inputMerma.step = esUnidadEntera(unidadMerma) ? '1' : '0.0001';
    inputMerma.min = esUnidadEntera(unidadMerma) ? '1' : '0.0001';
    inputMerma.dataset.unidad = unidadMerma;

    const btnMerma = document.getElementById('btnRegistrarMerma');
    btnMerma.innerHTML = `<i class="fa-solid fa-triangle-exclamation"></i> Registrar (${unidadMerma})`;
}

function formatearFechaHoraLocal(fechaIso) {
    // Convierte "2026-07-10 14:30:00" a formato válido para datetime-local
    fechaIso = normalizarFechaHora(fechaIso);
    return fechaIso ? fechaIso.replace(' ', 'T').substring(0, 16) : '';
}

function normalizarFechaHora(fechaIso) {
    if (typeof fechaIso === 'string') return fechaIso.replace('T', ' ');
    if (fechaIso instanceof Date && !Number.isNaN(fechaIso.getTime())) return fechaIso.toISOString().replace('T', ' ');
    if (fechaIso && typeof fechaIso === 'object') return normalizarFechaHora(fechaIso.date || fechaIso.fecha || fechaIso.value || '');
    return '';
}

function formatearFechaHoraLegible(fechaIso) {
    // Convierte "2026-07-10 14:30:00" a "10/07/2026 14:30" para mostrar en tabla
    fechaIso = normalizarFechaHora(fechaIso);
    if (!fechaIso) return '';
    const [fecha, hora] = fechaIso.split(' ');
    if (!fecha) return fechaIso;
    const [y, m, d] = fecha.split('-');
    return `${d}/${m}/${y}${hora ? ' ' + hora.substring(0, 5) : ''}`;
}

function formatearFechaCorta(fechaIso) {
    // Convierte "2026-07-10 14:30:00" a "10/07", para la línea de metadatos
    fechaIso = normalizarFechaHora(fechaIso);
    if (!fechaIso) return '';
    const [fecha] = fechaIso.split(' ');
    if (!fecha) return fechaIso;
    const [, m, d] = fecha.split('-');
    return `${d}/${m}`;
}

// ── Texto de una sola línea con el estado de la corrida (dentro de la card) ─
function estadoCorridaTexto(p) {
    if (p.detenido) return `Pausada${p.detenido_fecha ? ` · <b>${formatearFechaHoraLegible(p.detenido_fecha)}</b>` : ''}`;
    if (p.enviado_ensamblaje) {
        const etapa = necesitaEnsamblaje(p) ? 'ensamblaje' : 'empaquetado';
        return `Enviado a ${etapa} · <b>${formatearFechaHoraLegible(p.fecha_envio_ensamblaje)}</b>`;
    }
    if (!p.fecha_hora_inicio) {
        return 'Corrida sin iniciar';
    }
    if (!p.fecha_hora_fin) {
        return `Iniciada · <b>${formatearFechaHoraLegible(p.fecha_hora_inicio)}</b>`;
    }
    return `Inicio <b>${formatearFechaHoraLegible(p.fecha_hora_inicio)}</b> — Fin <b>${formatearFechaHoraLegible(p.fecha_hora_fin)}</b>`;
}

// ── Nombres de los operarios que participaron en el avance ──────────────────
// Prioriza la lista completa (js_operarios); si por alguna razón viene
// vacía (avances viejos sin migrar, o datos incompletos) cae de vuelta al
// nombre único que ya traía el JOIN (operario_nombre).
function operariosTexto(p) {
    if (Array.isArray(p.js_operarios) && p.js_operarios.length > 0) {
        return p.js_operarios.map(o => o.nombre_completo).filter(Boolean).join(', ');
    }
    return p.operario_nombre || '';
}

// ── Estética de cada material: color y ícono estables por nombre, para
//    reconocer un material de un vistazo entre compras repetidas. No
//    depende de datos de categoría (no existen), solo de un hash simple. ──
const PALETA_RESINA = [
    { color: '#2F6FED', bg: '#EAF0FE' },
    { color: '#E23744', bg: '#FCEAEC' },
    { color: '#16A34A', bg: '#E8F7EE' },
    { color: '#D97706', bg: '#FDF1E0' },
    { color: '#7C3AED', bg: '#F1EAFD' },
    { color: '#0E9488', bg: '#E2F5F3' },
];
const ICONOS_MATERIAL = [
    'fa-cube', 'fa-flask', 'fa-layer-group', 'fa-industry',
    'fa-vial', 'fa-box-open', 'fa-recycle', 'fa-weight-hanging',
];
function estiloMaterial(material) {
    const nombre = material.nombre || '';
    let hash = 0;
    for (let i = 0; i < nombre.length; i++) hash = (hash * 31 + nombre.charCodeAt(i)) >>> 0;
    const icono = esTinte(material) ? 'fa-droplet' : ICONOS_MATERIAL[hash % ICONOS_MATERIAL.length];

    // Los tintes usan su color real (material.rgb) en vez del color
    // "hasheado" por nombre — se reconocen de un vistazo, igual que en
    // el módulo de Colores.
    if (esTinte(material) && material.rgb) {
        return { color: material.rgb, bg: material.rgb + '22', icono };
    }
    return { ...PALETA_RESINA[hash % PALETA_RESINA.length], icono };
}

// Categorías de material: mismo patrón de cache que antes, se piden una
// sola vez por carga de página y se reutilizan cada vez que se abre el modal.
async function obtenerCategoriasMaterialProd() {
    if (categoriasMaterialProdCache) return categoriasMaterialProdCache;
    const json = await llamarProduccion('BUSCARCATEGORIASMATERIAL');
    categoriasMaterialProdCache = json.success ? json.categorias : [];
    return categoriasMaterialProdCache;
}

// Productos disponibles para el primer select de la cascada (los que
// tienen al menos un molde activo asociado).
async function obtenerProductosMoldeProd() {
    if (productosMoldeProdCache) return productosMoldeProdCache;
    const json = await llamarProduccion('BUSCARPRODUCTOSMOLDE');
    productosMoldeProdCache = json.success ? json.productos : [];
    return productosMoldeProdCache;
}

// Carga el select de moldes filtrado por producto (2do paso de la cascada).
// Si se pasa `seleccion`, intenta preseleccionar ese molde (acepta el valor
// "unico_molde" tipo "7-2" o directamente un molde_id numérico).
async function cargarMoldesDeProducto(productoId, seleccion) {
    const moldeSelect = document.getElementById('prod_molde_id');
    moldeSelect.disabled = false;
    moldeSelect.innerHTML = '<option value="">Cargando moldes...</option>';
    const json = await llamarProduccion('BUSCARMOLDESPORPRODUCTO', { producto_id: 0 });
    const moldes = json.success ? json.moldes : [];

    if (moldes.length === 0) {
        moldeSelect.innerHTML = '<option value="">Este producto no tiene moldes asociados</option>';
        return;
    }

    moldeSelect.innerHTML = '<option value="">Selecciona un molde...</option>' +
        moldes.map(m => `<option value="${m.unico_molde}" data-molde-id="${m.molde_id}" data-etiqueta="${m.etiqueta}" data-cantidad-productos="${m.cantidad_productos}">${m.molde_nombre}</option>`).join('');

    if (seleccion) {
        const porUnico   = [...moldeSelect.options].find(o => o.value == seleccion);
        const moldeIdSeleccionado = String(seleccion).split('-')[0];
        const porMoldeId = [...moldeSelect.options].find(o => o.dataset.moldeId == moldeIdSeleccionado);
        moldeSelect.value = (porUnico || porMoldeId)?.value ?? '';
    }
}

async function cargarSelectsModal(seleccion = {}) {
    const [operario, maquinas, categorias, productos, sucursales] = await Promise.all([
        llamarProduccion('BUSCAROPERARIOS'),
        llamarProduccion('BUSCARMAQUINAS'),
        obtenerCategoriasMaterialProd(),
        obtenerProductosMoldeProd(),
        obtenerSucursalesProd(),
    ]);

    // Operario: Tom Select en modo múltiple (buscador por nombre o DNI).
    // `seleccion.operarios_ids` trae la lista completa (edición); si no
    // viene, se cae a un solo operario_id (compatibilidad / creación).
    inicializarTomSelectOperario();
    tsOperario.clearOptions();
    if (operario.success) operario.operario.forEach(o => {
        tsOperario.addOption({
            id: o.id,
            nombre_completo: o.nombre_completo,
            cargo: o.cargo,
            dni: o.dni,
        });
    });
    const operariosParaMarcar = Array.isArray(seleccion.operarios_ids) && seleccion.operarios_ids.length
        ? seleccion.operarios_ids
        : (seleccion.operario_id ? [seleccion.operario_id] : []);
    if (operariosParaMarcar.length) {
        tsOperario.setValue(operariosParaMarcar.map(String));
    } else {
        tsOperario.clear();
    }
    const sucursalSelect = document.getElementById('prod_sucursal_id');
    sucursalSelect.innerHTML = '<option value="">Selecciona...</option>' +
        (sucursales || []).map(s => `<option value="${s.id}">${s.nombre}</option>`).join('');
    if (seleccion.sucursal_id) sucursalSelect.value = seleccion.sucursal_id;

    const maquinaSelect = document.getElementById('prod_maquina_id');
    maquinaSelect.innerHTML = '<option value="">Selecciona...</option>';
    if (maquinas.success) maquinas.maquinas.forEach(m =>
        maquinaSelect.insertAdjacentHTML('beforeend', `<option value="${m.id}">${m.nombre}</option>`));
    if (seleccion.maquina_id) maquinaSelect.value = seleccion.maquina_id;

    const categoriaSelect = document.getElementById('prod_categoria_material_id');
    categoriaSelect.innerHTML = '<option value="">Selecciona...</option>' +
        (categorias || []).map(c => `<option value="${c.id}">${c.nombre}</option>`).join('');
    if (seleccion.categoria_material_id) categoriaSelect.value = seleccion.categoria_material_id;

    document.getElementById('prod_producto_id').value = '';
    await cargarMoldesDeProducto('', seleccion.unico_molde || seleccion.molde_id || null);
}
async function obtenerOpcionesMaterialesProd(productoId) {
    const key = productoId || 'sin_producto';
    if (materialesProdCachePorProducto[key]) return materialesProdCachePorProducto[key];
    const params = productoId ? { producto_id: productoId } : {};
    const json = await llamarProduccion('BUSCARMATERIALESPRODUCCION', params);
    materialesProdCachePorProducto[key] = json.success ? json.materiales : [];
    return materialesProdCachePorProducto[key];
}

// Agrupa avances por molde para que los moldes compartidos no queden bajo
// "Sin producto asociado".
function agruparProduccionesPorProducto(producciones) {
    const grupos = new Map();
    producciones.forEach(p => {
        const nombreMolde = p.molde_nombre || 'Sin molde';
        if (!grupos.has(nombreMolde)) grupos.set(nombreMolde, []);
        grupos.get(nombreMolde).push(p);
    });
    return grupos;
}

// ── Pestañas de molde ────────────────────────────────────────────────────
// Dibuja una pestaña por cada molde que tenga al menos un avance en el
// listado actual, con su conteo, más una pestaña "Todos" para ver el
// tablero completo agrupado. Al tocar una pestaña, solo se ven sus avances.
function renderTabsProducto(grupos) {
    const contenedor = document.getElementById('prodProductoTabs');
    const totalGeneral = [...grupos.values()].reduce((s, items) => s + items.length, 0);

    let html = `
        <button type="button" class="pc-tab-item ${productoTabActivo === 'TODOS' ? 'activo' : ''}" onclick="seleccionarTabProducto('TODOS')">
            <i class="fa-solid fa-grip"></i> Todos <span class="cnt">${totalGeneral}</span>
        </button>`;

    for (const [nombreMolde, items] of grupos) {
        const nombreEscapado = nombreMolde.replace(/'/g, "\\'");
        html += `
            <button type="button" class="pc-tab-item ${productoTabActivo === nombreMolde ? 'activo' : ''}" onclick="seleccionarTabProducto('${nombreEscapado}')">
                <i class="fa-solid fa-shapes"></i> ${nombreMolde} <span class="cnt">${items.length}</span>
            </button>`;
    }

    contenedor.innerHTML = html;
}

function seleccionarTabProducto(nombre) {
    productoTabActivo = nombre;
    const grupos = agruparProduccionesPorProducto(produccionesCache);
    renderTabsProducto(grupos);
    renderGridProducciones(produccionesCache, false);
}

function tarjetaProduccionHtml(p, nuevosEstados, silencioso) {
    const estado = estadoCorto(p);
    nuevosEstados[p.id] = estado;
    const cambioDeEstado = silencioso && snapshotEstados[p.id] && snapshotEstados[p.id] !== estado;

    const puedeGestionar = p.puede_gestionar !== false && p.puede_gestionar !== 0 && p.puede_gestionar !== '0';
    const puedeIniciar = puedeGestionar && !p.deleted_at && !p.fecha_hora_inicio;
    const puedeRegistrarAvance = puedeGestionar && !p.deleted_at && !p.detenido && p.fecha_hora_inicio && !p.pases_finalizados && !p.enviado_ensamblaje;

    // Ahora SIEMPRE que la corrida terminó se muestra el botón de avanzar:
    // el texto (y el destino real) depende de si el molde/producto
    // necesita ensamblaje o no (item.necesita_ensamblaje === "no").
    const requiereEnsamblaje = necesitaEnsamblaje(p);
    const etapaTexto = requiereEnsamblaje ? 'ensamblaje' : 'empaquetado';
    const esRegularizacionStockMolde = Boolean(p.regularizacion_stock_molde);
    const unidadCantidad = esRegularizacionStockMolde
        ? (p.unidad_salida_produccion || 'unidad')
        : 'Kg insertados';

    const textoEstadoMap = {
        sin: 'Sin iniciar',
        curso: 'En curso',
        fin: 'Finalizada',
        pausada: 'Pausada',
        ensamblaje: requiereEnsamblaje ? 'En ensamblaje' : 'En empaquetado',
    };
    const textoEstado = textoEstadoMap[estado];

    const metaPartes = [];
    if (p.color_nombre) {
        metaPartes.push(`${p.color_rgb ? `<span class="pc-color-dot" style="background:${p.color_rgb}"></span>` : ''}${p.color_nombre}`);
    }
    const nombresOperarios = operariosTexto(p);
    if (nombresOperarios) metaPartes.push(nombresOperarios);
    if (p.maquina_nombre) metaPartes.push(p.maquina_nombre);
    if (p.sucursal_nombre) metaPartes.push(p.sucursal_nombre);
    if (p.fecha) metaPartes.push(formatearFechaCorta(p.fecha));
    const tags = [];
    if (p.categoria_material_nombre) tags.push(p.categoria_material_nombre);
    if (esRegularizacionStockMolde) tags.push('Stock regularizado · no consumió materiales');

    const mermas = Array.isArray(p.js_cantidades_merma) ? p.js_cantidades_merma : [];
    const resumenMerma = resumenMermasPorUnidad(mermas);
    if (resumenMerma) tags.push(`Merma: ${resumenMerma}`);
    const salidas = Array.isArray(p.js_cantidades_salientes) ? p.js_cantidades_salientes : [];
    if (salidas.length) tags.push(`Pasadas: ${salidas.length}${p.pases_finalizados ? ' · finalizadas' : ' · pendientes'}`);
    if (p.realizado_por_fuera && Array.isArray(p.js_realizado_por_fuera)) {
        p.js_realizado_por_fuera.forEach(envio => {
            const retorno = envio.recepcion;
            tags.push({
                texto: retorno
                    ? `Externo · ${envio.enviado_a || 'sin destinatario'} · regresaron ${formatearCantidadProd(retorno.cantidad_producto_armado)} ${retorno.unidad_producto || ''}`
                    : `Externo pendiente · enviado a ${envio.enviado_a || 'sin destinatario'}`,
                clase: retorno ? 'no-ensamblaje' : 'externo-pendiente'
            });
        });
    }
    if (!requiereEnsamblaje && !p.enviado_ensamblaje) tags.push({ texto: 'Va directo a empaquetado', clase: 'no-ensamblaje' });

    return `
    <div class="pc-prod-card estado-${estado} ${p.deleted_at ? 'inactiva' : ''} ${cambioDeEstado ? 'pc-flash' : ''}" id="fila-produccion-${p.id}">
        <div class="pc-prod-card-top">
            <span class="pc-prod-dot"></span>
            <span class="pc-prod-id">#${p.id}</span>
            <span class="pc-prod-estado-txt">${p.deleted_at ? 'Inactivo' : textoEstado}</span>
            <span class="pc-prod-card-spacer"></span>
            ${puedeGestionar ? `<button type="button" class="pc-prod-edit-btn" onclick="abrirModalEditarProduccion(${p.id})" title="Editar">
                <i class="fa-solid fa-pen"></i>
            </button>` : ''}
        </div>

        <div class="pc-prod-title">${p.molde_nombre ?? '-'}</div>

        <div class="pc-prod-meta">${metaPartes.map(t => `<span>${t}</span>`).join('')}</div>

        <div class="pc-prod-stats">
            <div class="pc-prod-stat">
                <div class="num">${formatearCantidadProd(p.cantidad)}</div>
                <div class="lbl">${esRegularizacionStockMolde ? `Cantidad regularizada · ${unidadCantidad}` : (p.origen_cambio_molde_evento ? 'Kg nuevos' : unidadCantidad)}</div>
            </div>
            <div class="pc-prod-stat">
                <div class="num">${esRegularizacionStockMolde ? '—' : p.items_count}</div>
                <div class="lbl">${esRegularizacionStockMolde ? 'Materiales no consumidos' : `Material${p.items_count == 1 ? '' : 'es'}`}</div>
            </div>
        </div>

        ${tags.length ? `<div class="pc-prod-tags">${tags.map(t => typeof t === 'string' ? `<span class="pc-prod-tag">${t}</span>` : `<span class="pc-prod-tag ${t.clase}">${t.texto}</span>`).join('')}</div>` : ''}
        ${!puedeGestionar && !esRegularizacionStockMolde ? '<div class="pc-prod-sin-ensamblaje"><i class="fa-solid fa-eye"></i> Solo seguimiento · registrado por otro operario</div>' : ''}

        <div class="pc-prod-corrida-line"><i class="fa-regular fa-clock"></i> ${estadoCorridaTexto(p)}</div>
        ${p.cierre_cambio_molde ? `<div class="pc-prod-corrida-line text-warning-emphasis"><i class="fa-solid fa-triangle-exclamation"></i> Cerrada por cambio de molde · remanente no medido${p.cierre_cambio_molde.molde ? ` · destino: ${p.cierre_cambio_molde.molde}` : ''}</div>` : ''}
        ${p.origen_cambio_molde_evento?.produccion_origen_id ? `<div class="pc-prod-corrida-line text-warning-emphasis"><i class="fa-solid fa-circle-info"></i> Remanente no medido de #${p.origen_cambio_molde_evento.produccion_origen_id}</div>` : ''}
        ${salidas.length ? `<div class="pc-prod-corrida-line"><i class="fa-solid fa-scale-balanced"></i> Salidas: ${salidas.map(s => `P${s.pasada}: ${formatearCantidadProd(s.cantidad)} ${s.unidad || ''}${s.ultima_pasada ? ' (última)' : ''}`).join(' · ')}</div>` : ''}
        ${FEATURE_STICKER_QR && salidas.length ? `<div class="pc-prod-corrida-line pc-prod-qr-passes"><i class="fa-solid fa-qrcode"></i> Stickers por pasada: ${salidas.map(s => {
            const pasada = Number(s.pasada || 0);
            const codigo = s.codigo_qr || `PR-${String(p.id).padStart(10, '0')}-${String(p.sucursal || 0).padStart(5, '0')}-${String(p.molde_id || 0).padStart(5, '0')}-${String(pasada).padStart(5, '0')}`;
            return `<button type="button" class="btn btn-sm btn-outline-primary" data-sticker-stage="P" data-sticker-id="${p.id}" data-sticker-pass="1" data-sticker-code="${codigo}" data-sticker-tape="${p.id}/${p.sucursal || 0}/${p.molde_id || 0}/${pasada}">P${pasada}</button>`;
        }).join(' ')}</div>` : ''}
        ${Array.isArray(p.fotos_pesaje) && p.fotos_pesaje.length ? `<div class="pc-prod-corrida-line"><i class="fa-solid fa-camera"></i> ${p.fotos_pesaje.map((foto, i) => `<a href="#" onclick="event.preventDefault(); abrirFotoPesaje('${encodeURIComponent(String(foto.url || ''))}')">Foto ${i + 1}</a>`).join(' · ')}</div>` : ''}

        ${!requiereEnsamblaje ? `<div class="pc-prod-sin-ensamblaje"><i class="fa-solid fa-circle-info"></i> Este molde no pasa por ensamblaje</div>` : ''}

        <div class="pc-prod-card-foot">
            ${puedeIniciar
                ? `<button type="button" class="pc-prod-ghost-btn success" onclick="iniciarProduccion(${p.id})" title="Iniciar corrida">
                    <i class="fa-solid fa-play"></i> Iniciar</button>`
                : ''
            }
            ${puedeRegistrarAvance
                ? `<button type="button" class="pc-prod-ghost-btn warn" onclick="abrirModalCantidadParaEnsamblaje(${p.id})" title="Registrar avance">
                    <i class="fa-solid fa-scale-balanced"></i> Registrar avance</button>`
                : ''
            }
            ${(p.puede_reanudar === true || p.puede_reanudar === 1 || p.puede_reanudar === '1') && p.detenido && !p.deleted_at ? `<button type="button" class="pc-prod-ghost-btn success" onclick="reanudarProduccion(${p.id})"><i class="fa-solid fa-play"></i> Reanudar</button>` : ''}
            ${puedeRegistrarAvance ? `<button type="button" class="pc-prod-ghost-btn warn" onclick="agregarMaterialAProduccion(${p.id})"><i class="fa-solid fa-plus"></i> Añadir material</button>` : ''}
            ${p.puede_registrar_emergencia && p.cierre_cambio_molde ? `<button type="button" class="pc-prod-ghost-btn warn" onclick="crearProduccionEmergencia(${p.id})"><i class="fa-solid fa-plus"></i> Nueva producción de emergencia</button>` : ''}
            ${puedeGestionar && !p.deleted_at
                ? `<button type="button" class="pc-prod-ghost-btn danger" onclick="eliminarProduccion(${p.id})" title="Desactivar">
                       <i class="fa-solid fa-trash"></i></button>`
                : (puedeGestionar ? `<button type="button" class="pc-prod-ghost-btn" onclick="reactivarProduccion(${p.id})" title="Reactivar">
                       <i class="fa-solid fa-rotate-left"></i></button>`
                  : '')
            }
        </div>
    </div>`;
}

async function reanudarProduccion(id) {
    const [maquinasJson, opsJson] = await Promise.all([
        llamarProduccion('BUSCARMAQUINAS'), llamarProduccion('BUSCAROPERARIOS')
    ]);
    if (!maquinasJson.success || !opsJson.success) { Swal.fire('Error', 'No se pudieron cargar máquinas y operarios activos.', 'error'); return; }
    const p = produccionesCache.find(x => Number(x.id) === Number(id));
    const participantes = Array.isArray(p?.js_operarios) ? p.js_operarios : [];
    const ops = opsJson.operario || [];
    const html = `<label class="form-label">Máquina activa</label><select id="reanudar-maquina" class="form-select mb-3">${(maquinasJson.maquinas || []).map(m => `<option value="${m.id}" ${Number(m.id)===Number(p?.maquina_id)?'selected':''}>${m.nombre}</option>`).join('')}</select><div class="form-label">Operarios que continuarán</div><div class="text-start" style="max-height:220px;overflow:auto">${ops.map(o => `<label class="d-block py-1"><input type="checkbox" class="reanudar-op me-2" value="${o.id}" ${participantes.some(x=>Number(x.operario_id)===Number(o.id))?'checked':''}>${o.nombre_completo}</label>`).join('')}</div>`;
    const result = await Swal.fire({ title: 'Reanudar producción', html, showCancelButton: true, confirmButtonText: 'Reanudar', cancelButtonText: 'Cancelar', preConfirm: () => ({ maquina: document.getElementById('reanudar-maquina')?.value, operarios: [...document.querySelectorAll('.reanudar-op:checked')].map(x => Number(x.value)) }) });
    if (!result.isConfirmed) return;
    if (!result.value.maquina || !result.value.operarios.length) { Swal.fire('Faltan datos', 'Elige una máquina y al menos un operario.', 'warning'); return; }
    const r = await llamarProduccion('REANUDARPRODUCCION', { id, maquina_id: result.value.maquina, operarios_ids: JSON.stringify(result.value.operarios) });
    if (r.success) { Swal.fire('Listo', r.message, 'success'); cargarProducciones(); } else Swal.fire('Error', r.message, 'error');
}

async function crearProduccionEmergencia(id) {
    const p = produccionesCache.find(x => Number(x.id) === Number(id));
    const cierre = p?.cierre_cambio_molde;
    if (!cierre || !p.puede_registrar_emergencia) return;
    const confirmacion = await Swal.fire({
        title: 'Nueva producción de emergencia',
        text: `Se creará una corrida para ${cierre.molde || 'el molde seleccionado'} con el remanente no medido.`,
        icon: 'info', showCancelButton: true, confirmButtonText: 'Continuar', cancelButtonText: 'Cancelar'
    });
    if (!confirmacion.isConfirmed) return;
    const operarios = [...new Set([...(Array.isArray(p.js_operarios) ? p.js_operarios.map(op => Number(op.operario_id)) : []), Number(p.operario_id)].filter(Boolean))];
    const creado = await llamarProduccion('GUARDARPRODUCCION', {
        id: 0, operario_id: operarios[0] || '', operarios: JSON.stringify(operarios), maquina_id: p.maquina_id,
        categoria_material_id: p.categoria_material_id, sucursal_id: p.sucursal_id ?? p.sucursal,
        molde_id: cierre.molde_destino_id, unico_molde: `${cierre.molde_destino_id}-${cierre.producto_destino_id}`,
        molde_producto: cierre.molde || '', color_id: p.color_id, cantidad: 0,
        fecha: fechaHoraLocalInput().replace('T', ' '), observaciones: `Producción por cambio de molde de #${id}`,
        detalle: '[]', origen_cambio_molde_id: id, producto_destino_emergencia_id: cierre.producto_destino_id,
    });
    if (!creado.success) { Swal.fire('No se pudo crear', creado.message, 'error'); return; }
    const inicio = await llamarProduccion('INICIARCORRIDA', { id: creado.id });
    if (!inicio.success) {
        await cargarProducciones();
        Swal.fire('Producción creada', `Se creó la producción #${creado.id}, pero no se pudo iniciar: ${inicio.message}`, 'warning');
        return;
    }
    await cargarProducciones();
    const tarjeta = document.getElementById(`fila-produccion-${creado.id}`);
    tarjeta?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    tarjeta?.classList.add('pc-flash');
    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Corrida creada. Añade material o registra un avance.', showConfirmButton: false, timer: 2400 });
}

async function agregarMaterialAProduccion(id) {
    const p = produccionesCache.find(x => Number(x.id) === Number(id));
    if (!p) return;
    const productoId = Number(p.origen_cambio_molde_evento?.producto_destino_id || String(p.unico_molde_producto || '').split('-')[1] || 0);
    const materiales = await obtenerOpcionesMaterialesProd(productoId);
    const escapar = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const html = `<label class="form-label" for="emergencia-material">Material o tinte</label><select id="emergencia-material" class="form-select"><option value="">Seleccionar</option>${materiales.map(m => `<option value="${Number(m.id)}" data-stock="${Number(m.stock_actual)}">${escapar(m.nombre)} · stock ${formatearCantidadProd(m.stock_actual)} ${escapar(m.unidad_corto || '')}</option>`).join('')}</select><label class="form-label mt-3" for="emergencia-cantidad">Cantidad</label><input id="emergencia-cantidad" class="form-control" type="number" min="0.0001" step="0.0001" placeholder="0"><label class="form-label mt-3" for="emergencia-comentario">Nota (opcional)</label><input id="emergencia-comentario" class="form-control" maxlength="200">`;
    const r = await Swal.fire({ title: 'Añadir material', html, showCancelButton: true, confirmButtonText: 'Agregar', cancelButtonText: 'Cancelar', preConfirm: () => {
        const select = document.getElementById('emergencia-material');
        const cantidad = Number(document.getElementById('emergencia-cantidad')?.value);
        const stock = Number(select?.selectedOptions[0]?.dataset.stock || 0);
        if (!select?.value || !Number.isFinite(cantidad) || cantidad <= 0 || cantidad > stock) { Swal.showValidationMessage('Selecciona material y una cantidad válida disponible en stock.'); return false; }
        return { material_id: Number(select.value), cantidad, comentario: document.getElementById('emergencia-comentario')?.value.trim() || '' };
    }});
    if (!r.isConfirmed) return;
    const guardado = await llamarProduccion('AGREGARMATERIALPRODUCCION', { id, detalle: JSON.stringify([r.value]) });
    if (!guardado.success) { Swal.fire('No se pudo agregar', guardado.message, 'error'); return; }
    materialesProdCachePorProducto = {};
    await cargarProducciones();
    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: guardado.message, showConfirmButton: false, timer: 1800 });
}

let pasoWizardProduccion = 1;
function textoOpcionProd(id) {
    const el = document.getElementById(id);
    return el?.selectedOptions?.[0]?.textContent?.trim() || '—';
}
function escaparResumenProd(valor) {
    return String(valor ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function dibujarResumenProduccion() {
    const operarios = Array.from(document.getElementById('prod_operario_id')?.selectedOptions || []).map(o => o.textContent.trim());
    const materiales = ticketLineas.length
        ? ticketLineas.map(l => `<div class="pc-prod-summary-material"><span>${escaparResumenProd(l.material_nombre)}</span><b>${formatearCantidadProd(l.cantidad)} ${escaparResumenProd(l.unidad_corto || '')}</b></div>`).join('')
        : '<div>Sin materiales nuevos</div>';
    document.getElementById('prod-resumen-previo').innerHTML = `
        <div class="pc-prod-summary-row"><span class="pc-prod-summary-label">Molde y producto</span><b>${escaparResumenProd(textoOpcionProd('prod_molde_id'))}</b></div>
        <div class="pc-prod-summary-row"><span class="pc-prod-summary-label">Color</span><b>${escaparResumenProd(textoOpcionProd('prod_color_id'))}</b></div>
        <div class="pc-prod-summary-row"><span class="pc-prod-summary-label">Operarios</span><b>${escaparResumenProd(operarios.join(', ') || '—')}</b></div>
        <div class="pc-prod-summary-row"><span class="pc-prod-summary-label">Máquina · categoría · sucursal</span><b>${escaparResumenProd([textoOpcionProd('prod_maquina_id'), textoOpcionProd('prod_categoria_material_id'), textoOpcionProd('prod_sucursal_id')].join(' · '))}</b></div>
        <div class="pc-prod-summary-row"><span class="pc-prod-summary-label">Kilos nuevos</span><b>${escaparResumenProd(document.getElementById('prod_cantidad').value || '0')} kg</b></div>
        <div class="pc-prod-summary-row"><span class="pc-prod-summary-label">Materiales y tintes</span><div>${materiales}</div></div>
        <div class="pc-prod-summary-row"><span class="pc-prod-summary-label">Fecha · observaciones</span><span>${escaparResumenProd(document.getElementById('prod_fecha').value || '—')} · ${escaparResumenProd(document.getElementById('prod_observaciones').value || 'Sin observaciones')}</span></div>`;
}
function validarPasoWizardProduccion() {
    const operadorIds = tsOperario ? tsOperario.getValue() : [];
    if (pasoWizardProduccion === 1 && (!document.getElementById('prod_molde_id').value || !document.getElementById('prod_color_id').value)) {
        Swal.fire('Completa este paso', 'Selecciona el molde y el color final.', 'info'); return false;
    }
    if (pasoWizardProduccion === 2 && (!operadorIds.length || !document.getElementById('prod_maquina_id').value || !document.getElementById('prod_categoria_material_id').value || !document.getElementById('prod_sucursal_id').value)) {
        Swal.fire('Completa este paso', 'Selecciona operario, máquina, categoría y sucursal.', 'info'); return false;
    }
    if (pasoWizardProduccion === 3 && (!ticketLineas.length || Number(document.getElementById('prod_cantidad').value) <= 0)) {
        Swal.fire('Completa este paso', 'Agrega materiales o tintes y verifica los kilos nuevos.', 'info'); return false;
    }
    return true;
}
function actualizarPasoWizardProduccion() {
    document.querySelectorAll('#modalProduccion [data-prod-wizard-step]').forEach(el => el.classList.toggle('active', Number(el.dataset.prodWizardStep) === pasoWizardProduccion));
    document.getElementById('prodWizardPasoTexto').textContent = `Paso ${pasoWizardProduccion} de 4`;
    document.getElementById('prodWizardBarra').style.width = `${pasoWizardProduccion * 25}%`;
    document.getElementById('prodWizardAnterior').hidden = pasoWizardProduccion === 1;
    document.getElementById('prodWizardSiguiente').hidden = pasoWizardProduccion === 4;
    document.getElementById('prodWizardGuardar').hidden = pasoWizardProduccion !== 4;
    if (pasoWizardProduccion === 4) dibujarResumenProduccion();
}
function moverPasoProduccion(delta) {
    if (delta > 0 && !validarPasoWizardProduccion()) return;
    pasoWizardProduccion = Math.max(1, Math.min(4, pasoWizardProduccion + delta));
    actualizarPasoWizardProduccion();
    document.querySelector('#modalProduccion .modal-body').scrollTop = 0;
}
function reiniciarWizardProduccion() {
    pasoWizardProduccion = 1;
    actualizarPasoWizardProduccion();
}
// Dibuja el tablero de cards según la pestaña de molde activa. Si es
// "TODOS", se ve como antes (secciones agrupadas por producto); si es un
// producto puntual, se ve solo su cuadrícula de avances.
function renderGridProducciones(producciones, silencioso) {
    const grid = document.getElementById('gridProducciones');
    renderStatRow(producciones);

    if (producciones.length === 0) {
        grid.innerHTML = '<div class="pc-prod-empty">No hay registros de producción.</div>';
        snapshotEstados = {};
        return;
    }

    const nuevosEstados = {};
    const grupos = agruparProduccionesPorProducto(producciones);

    let html = '';
    if (productoTabActivo === 'TODOS') {
        for (const [nombreMolde, items] of grupos) {
            html += `
                <div class="pc-prod-group">
                    <div class="pc-prod-group-header">
                        <span class="linea"></span>
                        <span class="texto"><i class="fa-solid fa-shapes"></i> ${nombreMolde} <span class="pc-prod-group-count">· ${items.length}</span></span>
                        <span class="linea"></span>
                    </div>
                    <div class="pc-prod-grid">
                        ${items.map(p => tarjetaProduccionHtml(p, nuevosEstados, silencioso)).join('')}
                    </div>
                </div>`;
        }
    } else {
        const items = grupos.get(productoTabActivo) || [];
        html = items.length
            ? `<div class="pc-prod-grid">${items.map(p => tarjetaProduccionHtml(p, nuevosEstados, silencioso)).join('')}</div>`
            : '<div class="pc-prod-empty">No hay avances registrados para este molde.</div>';
        // Igual calculamos el estado de todos para que el snapshot no pierda
        // de vista lo que pasa en las pestañas que no se están mostrando.
        producciones.forEach(p => { if (!(p.id in nuevosEstados)) nuevosEstados[p.id] = estadoCorto(p); });
    }

    grid.innerHTML = html;
    snapshotEstados = nuevosEstados;
}

async function cargarProducciones(silencioso = false) {
    const grid = document.getElementById('gridProducciones');
    if (cargandoListadoProducciones) return;
    cargandoListadoProducciones = true;
    if (!silencioso) grid.innerHTML = '<div class="pc-prod-empty">Cargando...</div>';

    try {
        const verInactivos = document.getElementById('prodVerInactivos').checked;
        const json = await llamarProduccion('LISTARPRODUCCIONES', { estado: verInactivos ? '' : 'activa' });
        if (!json.success) {
            grid.innerHTML = `<div class="pc-prod-empty">${json.message}</div>`;
            return;
        }

        produccionesCache = json.producciones || [];
        const grupos = agruparProduccionesPorProducto(produccionesCache);

    // El listado abre en "Todos" para que los avances de otros moldes no
    // queden ocultos dentro de la primera pestaña.
        if (productoTabActivo === null || (productoTabActivo !== 'TODOS' && !grupos.has(productoTabActivo))) {
            productoTabActivo = 'TODOS';
        }

        renderTabsProducto(grupos);
        renderGridProducciones(produccionesCache, silencioso);
    } catch (error) {
        console.error('No se pudo cargar el listado de Producción:', error);
        grid.innerHTML = '<div class="pc-prod-empty">No se pudo cargar el listado. Intenta actualizar en unos segundos.</div>';
    } finally {
        cargandoListadoProducciones = false;
    }
}
// =============================================================================
// MENÚ DE MATERIALES + TICKET (sin selección de lote)
// =============================================================================

async function renderGridMateriales() {
    const grid = document.getElementById('prod_materiales_grid');
    const materiales = await obtenerOpcionesMaterialesProd('');
    const filtro = document.getElementById('prod_mat_buscar').value.trim().toLowerCase();

    let visibles = materiales.filter(m => esTinte(m) === (tipoMaterialActivo === 'tinte'));
    if (filtro) visibles = visibles.filter(m => m.nombre.toLowerCase().includes(filtro));

    if (visibles.length === 0) {
        grid.innerHTML = `<div class="pc-mat-empty">Este producto no tiene ${tipoMaterialActivo === 'tinte' ? 'tintes' : 'materiales'} configurados.</div>`;
        return;
    }

    grid.innerHTML = visibles.map(m => {
        const est = estiloMaterial(m);
        const enTicket = ticketLineas.filter(l => l.material_id == m.id)
            .reduce((s, l) => s + Number(l.cantidad || 0), 0);
        return `
        <button type="button" class="pc-mat-card ${enTicket > 0 ? 'activa' : ''}"
                style="--card-color:${est.color};--card-bg:${est.bg};"
                data-material-id="${m.id}" onclick="seleccionarMaterial(${m.id})" title="Tocar para agregar al ticket">
            ${enTicket > 0 ? `<span class="badge-en-ticket">${formatearCantidadProd(enTicket)}</span>` : ''}
            <span class="pellet"><i class="fa-solid ${est.icono}"></i></span>
            <span class="nombre">${m.nombre}</span>
            <span class="stock">stock: <b>${formatearCantidadProd(m.stock_actual)}</b> ${m.unidad_corto ?? ''}</span>
        </button>`;
    }).join('');
}
// Tocar una card de material la agrega al ticket con cantidad 1 (o, si ya
// estaba en el ticket, le suma 1). No se pregunta por lote/proveedor: el
// backend decide automáticamente de dónde sale el material al guardar.
async function seleccionarMaterial(materialId) {
    const materiales = await obtenerOpcionesMaterialesProd('');
    const material = materiales.find(m => m.id == materialId);
    if (!material) return;

    const existente = ticketLineas.find(l => l.material_id == materialId);
    if (existente) {
        cambiarCantidadTicket(existente.tempId, 1);
        return;
    }

    const est = estiloMaterial(material); // <-- antes: estiloMaterial(material.nombre)
    ticketLineas.push({
        tempId: ++contadorLineaTicket,
        material_id: material.id,
        material_nombre: material.nombre,
        unidad_corto: material.unidad_corto,
        color: est.color,
        bg: est.bg,
        icono: est.icono,
        disponible: parseFloat(material.stock_actual),
        cantidadOriginalDb: 0, // NUEVO: no viene de un avance ya guardado
        cantidad: 1,
        comentario: '',
    });
    renderTicket();
    renderGridMateriales();
}
function cambiarCantidadTicket(tempId, delta) {
    const linea = ticketLineas.find(l => l.tempId === tempId);
    if (!linea) return;
    const nueva = Math.round((linea.cantidad + delta) * 10000) / 10000;
    if (nueva < 0.0001) return;
    if (nueva > linea.disponible + 0.0001) return; // no se puede pedir más de lo disponible
    linea.cantidad = nueva;
    renderTicket();
    renderGridMateriales();
}

function fijarCantidadTicket(tempId, valor) {
    const linea = ticketLineas.find(l => l.tempId === tempId);
    if (!linea) return;
    let n = parseFloat(valor);
    if (isNaN(n) || n < 0.0001) n = 0.0001;
    if (n > linea.disponible) n = linea.disponible;
    linea.cantidad = Math.round(n * 10000) / 10000;
    renderTicket();
    renderGridMateriales();
}

function fijarComentarioTicket(tempId, valor) {
    const linea = ticketLineas.find(l => l.tempId === tempId);
    if (linea) linea.comentario = valor;
}

function quitarLineaTicket(tempId) {
    ticketLineas = ticketLineas.filter(l => l.tempId !== tempId);
    renderTicket();
    renderGridMateriales();
}

function renderTicket() {
    const list = document.getElementById('prod_ticket_list');
    const totalInput = document.getElementById('prod_cantidad');
    const detalle = document.getElementById('prod_ticket_total_detalle');

    if (ticketLineas.length === 0) {
        list.innerHTML = `<li class="pc-tk-empty"><i class="fa-solid fa-basket-shopping"></i>Aún no agregas materiales.<br>Toca una card de la izquierda para empezar.</li>`;
        totalInput.readOnly = origenCambioMoldeProduccion > 0;
        if (origenCambioMoldeProduccion > 0) totalInput.value = '0';
        detalle.textContent = origenCambioMoldeProduccion > 0
            ? 'Puedes iniciar solo con el remanente no medido, o agregar materiales nuevos.'
            : 'Sin materiales — ingresa los kg manualmente (ej. reproceso)';
        return;
    }

    list.innerHTML = ticketLineas.map(l => `
        <li class="pc-tk-item">
            <span class="pellet-sm" style="--card-color:${l.color};--card-bg:${l.bg};"><i class="fa-solid ${l.icono}"></i></span>
            <div class="cuerpo">
                <span class="nombre">${l.material_nombre}</span>
                <div class="lote-info">stock disponible: <b>${formatearCantidadProd(l.disponible)}</b> ${l.unidad_corto ?? ''}</div>
                <input type="text" class="comentario" placeholder="Comentario opcional"
                       value="${l.comentario ?? ''}"
                       onchange="fijarComentarioTicket(${l.tempId}, this.value)">
            </div>
            <div class="pc-tk-qty">
                <button type="button" onclick="cambiarCantidadTicket(${l.tempId}, -1)"><i class="fa-solid fa-minus"></i></button>
                <input type="number" step="0.0001" min="0.0001" value="${l.cantidad}"
                       onchange="fijarCantidadTicket(${l.tempId}, this.value)">
                <button type="button" onclick="cambiarCantidadTicket(${l.tempId}, 1)"
                        ${l.cantidad + 1 > l.disponible + 0.0001 ? 'disabled' : ''}><i class="fa-solid fa-plus"></i></button>
            </div>
            <button type="button" class="pc-tk-remove" onclick="quitarLineaTicket(${l.tempId})" title="Quitar">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </li>
    `).join('');

    // Los materiales del ticket pueden venir en distintas unidades (Kg, ML,
    // L, UND) — sumarlos todos como si fueran la misma cosa no tiene
    // sentido. Se agrupan por unidad para el desglose; el campo "Kg en
    // total" (que alimenta produccion.cantidad, los kg insertados en
    // máquina) SOLO suma las líneas cuya unidad es Kg. El resto (tintes en
    // ML/L, piezas en UND) queda solo como información en el desglose.
    const subtotalesPorUnidad = {};
    ticketLineas.forEach(l => {
        const u = (l.unidad_corto || '').trim() || '-';
        subtotalesPorUnidad[u] = (subtotalesPorUnidad[u] || 0) + Number(l.cantidad || 0);
    });

    const totalKg = Object.entries(subtotalesPorUnidad)
        .filter(([u]) => u.toLowerCase() === 'kg')
        .reduce((s, [, cant]) => s + cant, 0);

    totalInput.readOnly = true;
    totalInput.value = Math.round(totalKg); // entero, igual que antes

    const desglose = Object.entries(subtotalesPorUnidad)
        .map(([u, cant]) => `${formatearCantidadProd(cant)} ${u}`)
        .join(' · ');

    detalle.textContent = `${ticketLineas.length} material${ticketLineas.length === 1 ? '' : 'es'} en este avance — ${desglose}`;
}

function obtenerDetalleJsonProd() {
    return JSON.stringify(ticketLineas.map(l => ({
        material_id: l.material_id,
        cantidad: l.cantidad,
        comentario: l.comentario,
    })));
}

function limpiarFormularioProduccion() {
    document.getElementById('formProduccion').reset();
    document.getElementById('prod_mat_buscar').value = '';
    document.getElementById('prod_molde_id').innerHTML = '<option value="">Selecciona un molde...</option>';
    document.getElementById('prod_molde_id').disabled = false;
    if (tsOperario) tsOperario.clear();
    produccionIdActual = 0;
    ticketLineas = [];
    tipoMaterialActivo = 'material';
    document.querySelectorAll('.pc-mat-tab').forEach(btn => btn.classList.toggle('activo', btn.dataset.tipo === 'material'));
    renderTicket();
}

async function abrirModalCrearProduccion() {
    origenCambioMoldeProduccion = 0;
    productoDestinoEmergenciaProduccion = 0;
    document.getElementById('bannerCambioMolde')?.classList.add('d-none');
    limpiarFormularioProduccion();
    document.getElementById('prod_cantidad').min = '1';
    document.getElementById('prod_cantidad').required = true;
    modoEdicionProduccion = false;
    document.getElementById('modalProduccionTitulo').textContent = 'Registrar producción';
    await cargarSelectsModal();
    await cargarColoresProduccion();
    // Fecha/hora actual por defecto
    document.getElementById('prod_fecha').value = fechaHoraLocalInput();
    await renderGridMateriales();
    reiniciarWizardProduccion();
    modalProduccion.show();
}

async function abrirModalEditarProduccion(id) {
    origenCambioMoldeProduccion = 0;
    productoDestinoEmergenciaProduccion = 0;
    document.getElementById('bannerCambioMolde')?.classList.add('d-none');
    const json = await llamarProduccion('OBTENERPRODUCCION', { id });
    if (!json.success) { Swal.fire('Error', json.message, 'error'); return; }
    console.log('json', json);
    limpiarFormularioProduccion();
    document.getElementById('prod_cantidad').min = '1';
    document.getElementById('prod_cantidad').required = true;
    modoEdicionProduccion = true;
    produccionIdActual = id;

    const p = json.produccion;
    document.getElementById('modalProduccionTitulo').textContent = 'Editar avance #' + id;
    document.getElementById('prod_cantidad').value = p.cantidad;
    document.getElementById('prod_fecha').value = formatearFechaHoraLocal(p.fecha);
    document.getElementById('prod_observaciones').value = p.observaciones ?? '';
    await cargarColoresProduccion(p.color_id);

    // "unico_molde_producto" tiene el formato "{molde_id}-{producto_id}":
    // de ahí se saca qué producto tenía seleccionado este avance, para
    // preseleccionar el primer paso de la cascada (Producto).
    const partesUnico = (p.unico_molde_producto || '').split('-');
    const productoIdDesdeUnico = partesUnico.length > 1 ? partesUnico[1] : null;

    // Lista completa de operarios que participaron (para preseleccionar
    // el Tom Select en modo múltiple). Si el avance es viejo y no tiene
    // js_operarios, se cae de vuelta al operario_id único.
    const operariosIdsExistentes = Array.isArray(p.js_operarios) && p.js_operarios.length
        ? p.js_operarios.map(o => o.operario_id)
        : (p.operario_id ? [p.operario_id] : []);

    await cargarSelectsModal({
        operarios_ids: operariosIdsExistentes,
        operario_id: p.operario_id,
        maquina_id: p.maquina_id,
        producto_id: productoIdDesdeUnico,
        unico_molde: p.unico_molde_producto,
        categoria_material_id: p.categoria_material_id,
        sucursal_id: p.sucursal_id,
    });
    await renderGridMateriales();

    // El detalle guardado puede tener varias filas para un mismo material
    // (una por lote, por el reparto FIFO). Se agrupan por material_id para
    // mostrar UNA sola línea en el ticket, como el usuario la ve.
    const detalle = json.detalle || [];
    const agregadoPorMaterial = {};
    detalle.forEach(d => {
        if (!agregadoPorMaterial[d.material_id]) {
            agregadoPorMaterial[d.material_id] = {
                material_id: d.material_id,
                material_nombre: d.material_nombre,
                unidad_corto: d.unidad_base_corto,
                cantidad: 0,
                comentario: d.comentario ?? '',
            };
        }
        agregadoPorMaterial[d.material_id].cantidad += parseFloat(d.cantidad);
    });

    const materiales = await obtenerOpcionesMaterialesProd('');
    ticketLineas = Object.values(agregadoPorMaterial).map(d => {
        const materialActual = materiales.find(m => m.id == d.material_id);
        const est = estiloMaterial(materialActual || { nombre: d.material_nombre });
        const disponibleParaEditar = (materialActual ? parseFloat(materialActual.stock_actual) : 0) + d.cantidad;
        return {
            tempId: ++contadorLineaTicket,
            material_id: d.material_id,
            material_nombre: d.material_nombre,
            unidad_corto: d.unidad_corto,
            color: est.color,
            bg: est.bg,
            icono: est.icono,
            disponible: disponibleParaEditar,
            cantidadOriginalDb: d.cantidad, // NUEVO
            cantidad: d.cantidad,
            comentario: d.comentario,
        };
    });
    renderTicket();
    renderGridMateriales();

    reiniciarWizardProduccion();
    modalProduccion.show();
}

document.getElementById('formProduccion').addEventListener('submit', async function (e) {
    e.preventDefault();
    if (pasoWizardProduccion < 4) { moverPasoProduccion(1); return; }

    if (!document.getElementById('prod_maquina_id').value) {
        Swal.fire('Falta un dato', 'Debes seleccionar la máquina.', 'warning');
        return;
    }
    if (!document.getElementById('prod_categoria_material_id').value) {
        Swal.fire('Falta un dato', 'Debes seleccionar la categoría de material.', 'warning');
        return;
    }
    if (!document.getElementById('prod_color_id').value) {
        Swal.fire('Falta un dato', 'Debes seleccionar el color final producido.', 'warning');
        return;
    }
    if (!document.getElementById('prod_sucursal_id').value) {
        Swal.fire('Falta un dato', 'Debes seleccionar la sucursal.', 'warning');
        return;
    }
    if (ticketLineas.length === 0) {
        if (!origenCambioMoldeProduccion) {
            Swal.fire('Falta un dato', 'Debes agregar al menos un material o tinte consumido.', 'warning');
            return;
        }
    }
    const moldeSelect = document.getElementById('prod_molde_id');
    const opcionMolde  = moldeSelect.selectedOptions[0];
    const moldeIdReal  = opcionMolde?.dataset.moldeId || '';
    const uniqueMolde  = moldeSelect.value;                          // ej: "7-2"
    const moldeProducto = opcionMolde?.dataset.etiqueta || '';       // ej: "MOLDE BASTON OVALADO — COLGADOR OVALADO MULTIUSO"

    // Operarios: Tom Select en modo múltiple. El PRIMERO que aparece
    // seleccionado queda como responsable principal (operario_id, se sigue
    // mandando por compatibilidad con reportes/filtros viejos); la lista
    // completa se manda en "operarios" y el backend arma js_operarios.
    const operariosIds = tsOperario ? tsOperario.getValue() : [];
    if (!operariosIds.length) {
        Swal.fire('Falta un dato', 'Debes seleccionar al menos un operario.', 'warning');
        return;
    }

    const params = {
        id: produccionIdActual,
        operario_id: operariosIds[0],
        operarios: JSON.stringify(operariosIds),
        maquina_id: document.getElementById('prod_maquina_id').value,
        categoria_material_id: document.getElementById('prod_categoria_material_id').value,
        sucursal_id: document.getElementById('prod_sucursal_id').value,
        molde_id: moldeIdReal,
        unico_molde: uniqueMolde,
        molde_producto: moldeProducto,
        color_id: document.getElementById('prod_color_id').value,
        cantidad: document.getElementById('prod_cantidad').value,
        fecha: document.getElementById('prod_fecha').value.replace('T', ' '),
        observaciones: document.getElementById('prod_observaciones').value.trim(),
        detalle: obtenerDetalleJsonProd(),
        origen_cambio_molde_id: origenCambioMoldeProduccion,
        producto_destino_emergencia_id: productoDestinoEmergenciaProduccion,
    };

    const json = await llamarProduccion('GUARDARPRODUCCION', params);

    if (json.success) {
        const esNuevo = !produccionIdActual;
        const esEmergenciaNueva = esNuevo && origenCambioMoldeProduccion > 0;
        origenCambioMoldeProduccion = 0;
        productoDestinoEmergenciaProduccion = 0;
        modalProduccion.hide();
        materialesProdCachePorProducto = {}; // 👉 NUEVO, aquí
        if (esNuevo) productoTabActivo = 'TODOS';
        await cargarProducciones();
        if (esNuevo && json.id) {
            if (esEmergenciaNueva) {
                const inicio = await llamarProduccion('INICIARCORRIDA', { id: json.id });
                if (!inicio.success) {
                    await cargarProducciones();
                    Swal.fire('Producción creada', `Se creó la producción #${json.id}, pero no se pudo iniciar automáticamente: ${inicio.message} Puedes iniciarla desde su tarjeta.`, 'warning');
                    return;
                }
                await cargarProducciones();
                abrirModalCantidadParaEnsamblaje(Number(json.id));
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Producción de emergencia iniciada. Registra su primer avance.', showConfirmButton: false, timer: 2200 });
                return;
            }
            const tarjeta = document.getElementById(`fila-produccion-${json.id}`);
            tarjeta?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            tarjeta?.classList.add('pc-flash');
            tarjeta?.querySelector('.pc-prod-ghost-btn.success')?.focus({ preventScroll: true });
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Producción guardada. Pulsa Iniciar en la tarjeta.', showConfirmButton: false, timer: 2200 });
        } else {
            Swal.fire('Listo', json.message, 'success');
        }
    } else {
        Swal.fire('Error', json.message, 'error');
    }
});

// ── Eliminar / Reactivar ─────────────────────────────────────────────────────
function eliminarProduccion(id) {
    Swal.fire({
        title: '¿Desactivar este avance de producción?',
        text: 'El material consumido se devolverá al stock. Podrás reactivarlo luego.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, desactivar',
        cancelButtonText: 'Cancelar'
    }).then(async (result) => {
        if (!result.isConfirmed) return;
        const json = await llamarProduccion('ELIMINARPRODUCCION', { id });
        if (json.success) {
            Swal.fire('Listo', json.message, 'success');
            cargarProducciones();
        } else {
            Swal.fire('Error', json.message, 'error');
        }
    });
}

function reactivarProduccion(id) {
    llamarProduccion('REACTIVARPRODUCCION', { id }).then(json => {
        if (json.success) {
            Swal.fire('Listo', json.message, 'success');
            cargarProducciones();
        } else {
            Swal.fire('Error', json.message, 'error');
        }
    });
}

// ── Iniciar / Finalizar corrida (acciones directas desde la card) ───────────
function iniciarProduccion(id) {
    const boton = document.querySelector(`#fila-produccion-${id} .pc-prod-ghost-btn.success`);
    if (boton?.disabled) return;
    if (boton) { boton.disabled = true; boton.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Iniciando…'; }
    llamarProduccion('INICIARCORRIDA', { id }).then(json => {
        if (json.success) { Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: json.message, showConfirmButton: false, timer: 1800 }); cargarProducciones(); }
        else { Swal.fire('Error', json.message, 'error'); if (boton) { boton.disabled = false; boton.innerHTML = '<i class="fa-solid fa-play"></i> Iniciar'; } }
    }).catch(() => {
        if (boton) { boton.disabled = false; boton.innerHTML = '<i class="fa-solid fa-play"></i> Iniciar'; }
        Swal.fire('Error', 'No se pudo iniciar la corrida.', 'error');
    });
}

function finalizarProduccion(id) {
    abrirModalCantidadParaEnsamblaje(id);
}

const modalCantidadEnsamblaje = new bootstrap.Modal(document.getElementById('modalCantidadEnsamblaje'));
const pasosAvance = ['pasoCantidadProducida', 'bloqueDestinoExterno', 'tarjetaFotoPesaje', 'tarjetaMerma', 'bloque_ultima_pasada', 'bloquePausa'];
let indicePasoAvance = 0;
function obtenerPasosAvance() {
    const p = produccionesCache.find(x => Number(x.id) === Number(produccionIdParaEnsamblaje));
    return pasosAvance.filter(id => {
        if (id === 'bloque_ultima_pasada' && document.getElementById('produccion_completo').checked) return false;
        if (id === 'bloqueDestinoExterno' && !necesitaEnsamblaje(p)) return false;
        return true;
    });
}
function renderPasoAvance() {
    const modal = document.getElementById('modalCantidadEnsamblaje');
    const pasos = obtenerPasosAvance();
    indicePasoAvance = Math.max(0, Math.min(indicePasoAvance, pasos.length - 1));
    pasosAvance.forEach(id => { document.getElementById(id).style.display = pasos[indicePasoAvance] === id ? '' : 'none'; });
    modal.querySelector('.modal-body').scrollTop = 0;
    document.getElementById('btnPasoAnterior').style.display = indicePasoAvance === 0 ? 'none' : '';
    document.getElementById('btnPasoSiguiente').style.display = indicePasoAvance === pasos.length - 1 ? 'none' : '';
    document.getElementById('btnSubmitCantidadEnsamblaje').style.display = indicePasoAvance === pasos.length - 1 ? '' : 'none';
}
function moverPasoAvance(direccion) { indicePasoAvance += direccion; renderPasoAvance(); }
document.getElementById('modalCantidadEnsamblaje').addEventListener('shown.bs.modal', () => { indicePasoAvance = 0; renderPasoAvance(); });
document.getElementById('formCantidadEnsamblaje').addEventListener('submit', e => {
    const pasos = obtenerPasosAvance();
    if (pasos[indicePasoAvance] !== pasos[pasos.length - 1]) { e.preventDefault(); moverPasoAvance(1); }
}, true);
let produccionIdParaEnsamblaje = null;
let coloresMermaCache = null;       // cache de colores activos, para los chips de merma
let mermaColoresSeleccionados = []; // ids de color marcados en el modal de merma
let mermaEditandoId = null;
let cantidadesPorOperario = {};
let cantidadesMixtasPorOperario = {};
let archivosFotosPesaje = [];
let capturaPendienteFotoPesaje = false;
let streamCamaraPesaje = null;

let modoSoloMerma = false;

function abrirModalCantidadParaEnsamblaje(produccionId) {
    detenerCamaraPesaje();
    archivosFotosPesaje.forEach(foto => URL.revokeObjectURL(foto.previewUrl));
    archivosFotosPesaje = [];
    capturaPendienteFotoPesaje = false;
    produccionIdParaEnsamblaje = produccionId;
    document.getElementById('formCantidadEnsamblaje').reset();
    document.getElementById('produccion_destino_ensamblaje').value = 'local';
    document.getElementById('bloqueDestinatarioExterno').style.display = 'none';
    document.getElementById('produccion_enviado_a').required = false;
    renderFotosPesajeCapturadas();
    document.getElementById('panelCamaraPesaje').style.display = 'none';
    document.getElementById('errorCamaraPesaje').style.display = 'none';
    document.getElementById('videoCamaraPesaje').style.display = 'none';
    document.getElementById('capturaCamaraPesaje').style.display = 'none';

    const p = produccionesCache.find(x => x.id == produccionId);
    document.getElementById('bloqueDestinoExterno').style.display = necesitaEnsamblaje(p) ? '' : 'none';
    const etapaTexto = necesitaEnsamblaje(p) ? 'Ensamblaje' : 'Empaquetado';
    const numeroPasada = (Array.isArray(p?.js_cantidades_salientes) ? p.js_cantidades_salientes.length : 0) + 1;

    document.getElementById('tituloModalCantidadEnsamblaje').innerHTML =
        `<i class="fa-solid fa-weight-hanging"></i> Registrar avance ${numeroPasada}`;
    document.getElementById('btnSubmitCantidadEnsamblaje').innerHTML = 'Registrar avance <i class="fa-solid fa-arrow-right"></i>';

    aplicarUnidadesEtapaModal(p);
    inicializarCantidadProducidaPorOperario(p);
    renderInfoMermaModal(p);
    document.getElementById('produccion_completo').checked = false;
    document.getElementById('produccion_ultima_pasada').checked = false;
    document.getElementById('produccion_pausar').checked = false;
    document.getElementById('pausa_materiales_contenido').style.display = 'none';
    document.getElementById('pausa_materiales_contenido').innerHTML = '';
    document.getElementById('produccion_completo').disabled = numeroPasada > 1;
    if (numeroPasada > 1) document.getElementById('produccion_completo').checked = false;
    sincronizarUltimaPasadaCompleta();

    modalCantidadEnsamblaje.show();
}

document.getElementById('produccion_destino_ensamblaje').addEventListener('change', function () {
    const externo = this.value === 'externo';
    document.getElementById('bloqueDestinatarioExterno').style.display = externo ? '' : 'none';
    document.getElementById('produccion_enviado_a').required = externo;
});

document.getElementById('produccion_completo').addEventListener('change', sincronizarUltimaPasadaCompleta);
function sincronizarUltimaPasadaCompleta() {
    const completa = document.getElementById('produccion_completo').checked;
    const ultima = document.getElementById('produccion_ultima_pasada');
    const estabaForzada = ultima.disabled;
    if (completa) ultima.checked = true;
    else if (estabaForzada) ultima.checked = false;
    ultima.disabled = completa;
    document.getElementById('bloque_ultima_pasada').style.display = completa ? 'none' : '';
    renderPasoAvance();
    document.getElementById('btnSubmitCantidadEnsamblaje').innerHTML = completa
        ? 'Registrar producción completa <i class="fa-solid fa-check"></i>'
        : (ultima.checked ? 'Registrar avance y finalizar <i class="fa-solid fa-flag-checkered"></i>' : 'Registrar avance <i class="fa-solid fa-arrow-right"></i>');
}

document.getElementById('produccion_ultima_pasada').addEventListener('change', sincronizarUltimaPasadaCompleta);
document.getElementById('produccion_pausar').addEventListener('change', async function () {
    const panel = document.getElementById('pausa_materiales_contenido');
    if (!this.checked) { panel.style.display = 'none'; return; }
    panel.style.display = '';
    panel.innerHTML = `<div class="alert alert-warning py-2">El avance actual quedará guardado antes de detener la producción.</div><label class="form-label">Motivo de la detención</label><select class="form-select" id="pausa-motivo"><option value="cambio_turno">Cambio de turno</option><option value="emergencia_molde">Emergencia: cambio de molde</option></select><div id="pausa-detalle-condicional" class="mt-3"></div>`;
    document.getElementById('pausa-motivo').addEventListener('change', renderDetallePausaAdmin);
    await renderDetallePausaAdmin();
});

async function renderDetallePausaAdmin() {
    const panel = document.getElementById('pausa-detalle-condicional');
    if (document.getElementById('pausa-motivo')?.value !== 'emergencia_molde') {
        panel.innerHTML = '<div class="form-text">El material queda reservado para esta misma producción. Al reanudar, el operario entrante registrará sus propios avances.</div>';
        return;
    }
    const productosJson = await llamarProduccion('BUSCARPRODUCTOSMOLDE');
    if (!productosJson.success) { Swal.fire('Error', productosJson.message, 'error'); return; }
    const escapar = valor => String(valor ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    panel.innerHTML = `<div class="alert alert-info">Esta corrida se cerrará al registrar el avance. El material que quede dentro de la máquina no se pesa; queda anotado como remanente no medido. Luego registra una producción nueva e ingresa solo los materiales preparados para esa corrida.</div><label class="form-label">Producto de emergencia *</label><select class="form-select mb-2" id="pausa-producto-destino"><option value="">Selecciona producto...</option>${(productosJson.productos || []).map(x => `<option value="${Number(x.producto_id)}">${escapar(x.descripcion)}</option>`).join('')}</select><select class="form-select mb-3" id="pausa-molde-destino" disabled><option value="">Selecciona primero un producto</option></select>`;
    document.getElementById('pausa-producto-destino').addEventListener('change', async e => {
        const sel = document.getElementById('pausa-molde-destino');
        if (!e.target.value) { sel.innerHTML = '<option value="">Sin molde seleccionado</option>'; sel.disabled = true; return; }
        const m = await llamarProduccion('BUSCARMOLDESPORPRODUCTO', { producto_id: e.target.value });
        sel.innerHTML = `<option value="">Selecciona molde</option>${(m.moldes || []).map(x => `<option value="${Number(x.molde_id)}">${escapar(x.molde_nombre)}</option>`).join('')}`; sel.disabled = false;
    });
}

async function abrirCamaraPesaje() {
    if (archivosFotosPesaje.length >= 3) return;
    const error = document.getElementById('errorCamaraPesaje');
    error.style.display = 'none';
    document.getElementById('panelCamaraPesaje').style.display = '';
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        error.textContent = 'La cámara requiere HTTPS o localhost y un navegador compatible.';
        error.style.display = '';
        return;
    }
    try {
        streamCamaraPesaje = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        const video = document.getElementById('videoCamaraPesaje');
        video.srcObject = streamCamaraPesaje;
        await video.play();
        video.style.display = '';
        document.getElementById('capturaCamaraPesaje').style.display = 'none';
        document.getElementById('btnCapturarPesaje').style.display = '';
        document.getElementById('btnNuevaCapturaPesaje').style.display = 'none';
        document.getElementById('btnConfirmarPesaje').style.display = 'none';
    } catch (e) {
        detenerCamaraPesaje();
        error.textContent = e?.name === 'NotAllowedError'
            ? 'Permite el acceso a la cámara en el navegador y vuelve a intentarlo.'
            : e?.name === 'NotFoundError' ? 'No se encontró una cámara disponible.'
            : 'No se pudo abrir la cámara. Verifica el permiso del navegador.';
        error.style.display = '';
    }
}

function capturarFotoPesaje() {
    const video = document.getElementById('videoCamaraPesaje');
    if (!streamCamaraPesaje || !video.videoWidth) return;
    const canvas = document.getElementById('canvasCamaraPesaje');
    const escala = Math.min(1, 1600 / Math.max(video.videoWidth, video.videoHeight));
    canvas.width = Math.round(video.videoWidth * escala);
    canvas.height = Math.round(video.videoHeight * escala);
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    document.getElementById('capturaCamaraPesaje').src = canvas.toDataURL('image/jpeg', .78);
    document.getElementById('capturaCamaraPesaje').style.display = '';
    video.style.display = 'none';
    document.getElementById('btnCapturarPesaje').style.display = 'none';
    document.getElementById('btnNuevaCapturaPesaje').style.display = '';
    document.getElementById('btnConfirmarPesaje').style.display = '';
    capturaPendienteFotoPesaje = true;
}

function reintentarFotoPesaje() {
    document.getElementById('capturaCamaraPesaje').style.display = 'none';
    document.getElementById('videoCamaraPesaje').style.display = '';
    document.getElementById('btnCapturarPesaje').style.display = '';
    document.getElementById('btnNuevaCapturaPesaje').style.display = 'none';
    document.getElementById('btnConfirmarPesaje').style.display = 'none';
}

async function confirmarFotoPesaje() {
    if (!capturaPendienteFotoPesaje || archivosFotosPesaje.length >= 3) return;
    const canvas = document.getElementById('canvasCamaraPesaje');
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', .78));
    if (!blob) {
        const error = document.getElementById('errorCamaraPesaje');
        error.textContent = 'No se pudo preparar la foto. Captúrala nuevamente.';
        error.style.display = '';
        return;
    }
    const n = archivosFotosPesaje.length + 1;
    archivosFotosPesaje.push({ file: new File([blob], `pesaje_${n}.jpg`, {type:'image/jpeg'}), previewUrl: URL.createObjectURL(blob) });
    capturaPendienteFotoPesaje = false;
    renderFotosPesajeCapturadas();
    document.getElementById('panelCamaraPesaje').style.display = 'none';
    detenerCamaraPesaje();
}

function renderFotosPesajeCapturadas() {
    const cont = document.getElementById('fotosPesajePreview');
    cont.innerHTML = archivosFotosPesaje.map((foto, i) => `<div style="position:relative;width:110px"><img src="${foto.previewUrl}" alt="Foto ${i + 1} de balanza" style="width:110px;height:90px;object-fit:cover;border-radius:8px;border:1px solid #dee2e6"><span class="small d-block text-center">Foto ${i + 1}</span><button type="button" class="btn btn-sm btn-danger" aria-label="Quitar foto ${i + 1}" onclick="quitarFotoPesaje(${i})" style="position:absolute;top:3px;right:3px;padding:0 6px">&times;</button></div>`).join('');
    cont.style.display = archivosFotosPesaje.length ? 'flex' : 'none';
    const boton = document.getElementById('btnTomarFotoPesaje');
    boton.innerHTML = `<i class="fa-solid fa-camera"></i> Tomar foto (${archivosFotosPesaje.length}/3)`;
    boton.style.display = archivosFotosPesaje.length >= 3 ? 'none' : '';
    const estado = document.getElementById('estadoFotoPesaje');
    estado.className = `small ms-2 ${archivosFotosPesaje.length ? 'text-success' : 'text-danger'}`;
    estado.textContent = archivosFotosPesaje.length ? `${archivosFotosPesaje.length} foto(s) capturada(s).` : 'Toma al menos una foto.';
}

function quitarFotoPesaje(i) {
    if (archivosFotosPesaje[i]) URL.revokeObjectURL(archivosFotosPesaje[i].previewUrl);
    archivosFotosPesaje.splice(i, 1);
    renderFotosPesajeCapturadas();
}

function detenerCamaraPesaje() {
    if (streamCamaraPesaje) streamCamaraPesaje.getTracks().forEach(track => track.stop());
    streamCamaraPesaje = null;
    const video = document.getElementById('videoCamaraPesaje');
    if (video) video.srcObject = null;
}
document.getElementById('modalCantidadEnsamblaje').addEventListener('hidden.bs.modal', detenerCamaraPesaje);

function inicializarCantidadProducidaPorOperario(p) {
    const operarios = Array.isArray(p?.js_operarios_activos) && p.js_operarios_activos.length
        ? p.js_operarios_activos : (Array.isArray(p?.js_operarios) ? p.js_operarios : []);
    const bloqueIndividual = document.getElementById('bloque_cantidad_individual');
    const bloqueMultiple = document.getElementById('bloque_cantidad_por_operario');
    const inputTotal = document.getElementById('cantidad_producida_ensamblaje');
    const unidad = inputTotal.dataset.unidad || 'kg';
    cantidadesPorOperario = {};
    cantidadesMixtasPorOperario = {};
    const bloqueMixta = document.getElementById('bloque_cantidad_mixta');
    const descripcionProducto = String(p?.producto_descripcion || p?.producto_nombre || '').toUpperCase();
    const permiteMixta = /COLGADOR\s+ADULTO/.test(descripcionProducto) && unidad.toUpperCase() === 'DOC';
    if (permiteMixta) {
        const participantes = operarios.length ? operarios : [{ operario_id: p?.operario_id, nombre_completo: p?.operario_nombre }];
        document.getElementById('bloque_cantidad_individual').style.display = 'none';
        document.getElementById('bloque_cantidad_por_operario').style.display = 'none';
        bloqueMixta.style.display = '';
        inputTotal.required = false;
        inputTotal.value = '0';
        participantes.forEach(o => { cantidadesMixtasPorOperario[o.operario_id] = { DOC: 0, UND: 0 }; });
        document.getElementById('lista_cantidad_mixta').innerHTML = participantes.map(o => `
            <div class="border rounded p-2"><strong class="d-block mb-2">${o.nombre_completo || `Operario #${o.operario_id}`}</strong>
                <div class="row g-2"><label class="col">Docenas<input type="number" min="0" step="1" inputmode="numeric" class="form-control" data-mixta-operario="${o.operario_id}" data-mixta-unidad="DOC" placeholder="0"></label>
                <label class="col">Unidades<input type="number" min="0" step="1" inputmode="numeric" class="form-control" data-mixta-operario="${o.operario_id}" data-mixta-unidad="UND" placeholder="0"></label></div>
            </div>`).join('');
        document.querySelectorAll('#lista_cantidad_mixta [data-mixta-operario]').forEach(input => input.addEventListener('input', actualizarCantidadMixta));
        actualizarCantidadMixta();
        return;
    }
    bloqueMixta.style.display = 'none';

    if (operarios.length <= 1) {
        bloqueIndividual.style.display = '';
        bloqueMultiple.style.display = 'none';
        inputTotal.required = true;
        return;
    }

    bloqueIndividual.style.display = 'none';
    bloqueMultiple.style.display = '';
    inputTotal.required = false;
    inputTotal.value = '0';
    document.getElementById('unidad_producida_badge_multi').textContent = unidad.toUpperCase();
    operarios.forEach(o => { cantidadesPorOperario[o.operario_id] = 0; });
    document.getElementById('lista_cantidad_operarios').innerHTML = operarios.map(o => `
        <label class="border rounded p-2">
            <span class="form-label mb-1 d-block">${o.nombre_completo || `Operario #${o.operario_id}`}</span>
            <input type="number" class="form-control" min="0" step="${esUnidadEntera(unidad) ? '1' : '0.0001'}"
                   inputmode="decimal" data-operario-id="${o.operario_id}" required placeholder="Cantidad">
        </label>
    `).join('');
    document.querySelectorAll('#lista_cantidad_operarios [data-operario-id]').forEach(input => {
        input.addEventListener('input', () => actualizarCantidadOperario(input.dataset.operarioId, input.value));
    });
    actualizarTotalCantidadOperarios();
}

function actualizarCantidadMixta() {
    document.querySelectorAll('#lista_cantidad_mixta [data-mixta-operario]').forEach(input => {
        const oid = input.dataset.mixtaOperario, unidad = input.dataset.mixtaUnidad;
        cantidadesMixtasPorOperario[oid] ||= { DOC: 0, UND: 0 };
        cantidadesMixtasPorOperario[oid][unidad] = input.value.trim() === '' ? 0 : Math.max(0, Number(input.value) || 0);
    });
    const totales = Object.values(cantidadesMixtasPorOperario).reduce((t, c) => ({ DOC: t.DOC + c.DOC, UND: t.UND + c.UND }), { DOC: 0, UND: 0 });
    document.getElementById('total_cantidad_mixta').textContent = `${totales.DOC} doc + ${totales.UND} und`;
    document.getElementById('cantidad_producida_ensamblaje').value = String(totales.DOC + totales.UND);
}

function actualizarCantidadOperario(operarioId, valor) {
    const cantidad = valor === '' ? 0 : Number(valor);
    cantidadesPorOperario[operarioId] = Number.isFinite(cantidad) && cantidad >= 0 ? cantidad : 0;
    actualizarTotalCantidadOperarios();
}

function actualizarTotalCantidadOperarios() {
    const total = Object.values(cantidadesPorOperario).reduce((s, n) => s + (Number(n) || 0), 0);
    const input = document.getElementById('cantidad_producida_ensamblaje');
    input.value = (Math.round(total * 10000) / 10000).toString();
    document.getElementById('total_cantidad_operarios').textContent = formatearCantidadProd(total);
}

async function obtenerColoresParaMerma() {
    if (coloresMermaCache) return coloresMermaCache;
    const json = await llamarColor('LISTARCOLORES', { texto: '', estado: 'activa' });
    coloresMermaCache = json.success ? json.colores : [];
    return coloresMermaCache;
}

function toggleColorMerma(id) {
    const idx = mermaColoresSeleccionados.indexOf(id);
    if (idx >= 0) mermaColoresSeleccionados.splice(idx, 1);
    else mermaColoresSeleccionados.push(id);
    renderChipsColorMerma();
}

function renderChipsColorMerma() {
    const cont = document.getElementById('merma_colores_chips');
    if (!cont || !cont.dataset.colores) return;
    const colores = JSON.parse(cont.dataset.colores);
    cont.innerHTML = colores.map(c => {
        const activo = mermaColoresSeleccionados.includes(Number(c.id));
        return `<button type="button" class="pc-merma-chip ${activo ? 'activo' : ''}" onclick="toggleColorMerma(${c.id})">
            ${activo ? '<i class="fa-solid fa-check"></i>' : `<span class="pc-color-dot" style="background:${c.rgb || '#ccc'}"></span>`}
            ${c.nombre}
        </button>`;
    }).join('');
}

// El color/tipo de la merma es independiente del color propio del avance
// (puede ser una mezcla al cambiar de molde, purga, etc.). Por defecto se
// pre-marca el color del avance como punto de partida (el caso más común
// es merma de un solo color), pero el operario puede desmarcarlo, sumar
// otros colores, y/o agregar una nota libre.
//
// La lista de mermas ya registradas para este avance se dibuja con
// renderListaMermas() (llena #merma_lista_registrada) — antes este código
// intentaba escribir en un elemento #merma_registrada_txt que no existe en
// el HTML, lo que rompía el modal con un error de JS.
async function renderInfoMermaModal(p) {
    if (mermaEditandoId) cancelarEdicionMerma();
    const cont = document.getElementById('merma_colores_chips');
    const notaInput = document.getElementById('merma_nota');
    document.getElementById('cantidad_merma_kg').value = '';
    if (notaInput) notaInput.value = '';
    mermaColoresSeleccionados = [];

    if (!p) { if (cont) cont.innerHTML = ''; renderListaMermas(null); return; }

    const colores = await obtenerColoresParaMerma();
    cont.dataset.colores = JSON.stringify(colores);

    if (p.color_id) mermaColoresSeleccionados = [Number(p.color_id)];
    renderChipsColorMerma();

    renderListaMermas(p);
}

function cancelarEdicionMerma() {
    mermaEditandoId = null;
    document.getElementById('cantidad_merma_kg').value = '';
    document.getElementById('merma_nota').value = '';
    document.getElementById('btnRegistrarMerma').innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i> Registrar';
    document.getElementById('btnCancelarEdicionMerma').style.display = 'none';
    const p = produccionesCache.find(x => Number(x.id) === Number(produccionIdParaEnsamblaje));
    mermaColoresSeleccionados = p?.color_id ? [Number(p.color_id)] : [];
    renderChipsColorMerma();
}

function editarMermaUI(mermaId) {
    const p = produccionesCache.find(x => Number(x.id) === Number(produccionIdParaEnsamblaje));
    const merma = (p?.js_cantidades_merma || []).find(m => Number(m.id) === Number(mermaId));
    if (!merma) return;
    mermaEditandoId = Number(mermaId);
    document.getElementById('cantidad_merma_kg').value = merma.cantidad;
    document.getElementById('merma_nota').value = merma.merma || '';
    mermaColoresSeleccionados = (merma.colores || []).map(c => Number(c.color_id || c.id)).filter(Boolean);
    document.getElementById('btnRegistrarMerma').innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Guardar cambios';
    document.getElementById('btnCancelarEdicionMerma').style.display = '';
    renderChipsColorMerma();
    document.getElementById('cantidad_merma_kg').scrollIntoView({ behavior: 'smooth', block: 'center' });
}

async function eliminarMermaUI(mermaId) {
    const confirmacion = await Swal.fire({ title: '¿Eliminar esta merma?', text: 'Se quitará del avance y de los totales de merma.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' });
    if (!confirmacion.isConfirmed) return;
    const json = await llamarProduccion('ELIMINARMERMA', { id: produccionIdParaEnsamblaje, merma_id: mermaId });
    if (!json.success) { Swal.fire('Error', json.message, 'error'); return; }
    const p = produccionesCache.find(x => Number(x.id) === Number(produccionIdParaEnsamblaje));
    if (p) p.js_cantidades_merma = json.mermas || [];
    if (Number(mermaEditandoId) === Number(mermaId)) cancelarEdicionMerma();
    renderListaMermas(p);
    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: json.message, showConfirmButton: false, timer: 1600 });
}

document.getElementById('btnRegistrarMerma').addEventListener('click', async () => {
    const inputMerma = document.getElementById('cantidad_merma_kg');
    const unidadMerma = inputMerma.dataset.unidad || 'kg';
    const valor = parseFloat(inputMerma.value);
    const nota = document.getElementById('merma_nota').value.trim(); // <-- antes: variable "nota" no definida

    if (isNaN(valor) || valor <= 0) {
        Swal.fire('Dato inválido', 'Ingresa una cantidad de merma mayor a 0.', 'warning');
        return;
    }
    if (esUnidadEntera(unidadMerma) && !Number.isInteger(valor)) {
        Swal.fire('Dato inválido', `La cantidad de merma debe ser un número entero (unidad: ${unidadMerma}).`, 'warning');
        return;
    }

    const json = await llamarProduccion(mermaEditandoId ? 'EDITARMERMA' : 'REGISTRARMERMA', {
        id: produccionIdParaEnsamblaje,
        merma_id: mermaEditandoId,
        cantidad_merma: valor,
        colores: JSON.stringify(mermaColoresSeleccionados),
        nota: nota,
    });

    if (!json.success) {
        Swal.fire('Error', json.message, 'error');
        return;
    }

    const p = produccionesCache.find(x => x.id == produccionIdParaEnsamblaje);
    if (p) {
        p.js_cantidades_merma = Array.isArray(p.js_cantidades_merma) ? p.js_cantidades_merma : [];
        if (mermaEditandoId) {
            const idx = p.js_cantidades_merma.findIndex(m => Number(m.id) === Number(mermaEditandoId));
            if (idx >= 0) p.js_cantidades_merma[idx] = json.merma;
        } else p.js_cantidades_merma.push(json.merma);
    }
    const fueEdicion = Boolean(mermaEditandoId);
    if (fueEdicion) cancelarEdicionMerma();

    // Se deja el modal listo para registrar otra merma distinta en la
    // misma sesión (ej. primero la mezcla de transición, luego la merma
    // pura del nuevo color), volviendo a pre-marcar el color del avance.
    document.getElementById('cantidad_merma_kg').value = '';
    document.getElementById('merma_nota').value = '';
    mermaColoresSeleccionados = p && p.color_id ? [Number(p.color_id)] : [];
    renderChipsColorMerma();

    // Refresca la lista visible de mermas ya registradas (antes intentaba
    // escribir en un elemento inexistente y nunca actualizaba la vista).
    renderListaMermas(p);

    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: fueEdicion ? 'Merma actualizada' : 'Merma registrada', showConfirmButton: false, timer: 1500 });
});

document.getElementById('btnCancelarEdicionMerma').addEventListener('click', cancelarEdicionMerma);

document.getElementById('formCantidadEnsamblaje').addEventListener('submit', async function (e) {
    // El manejador de captura cancela el submit cuando el botón solo debe
    // avanzar al siguiente paso. No enviar el avance hasta llegar al último.
    if (e.defaultPrevented) return;
    e.preventDefault();

    const completaRaw = document.getElementById('produccion_completo').checked ? 'true' : 'false';
    const ultimaPasada = completaRaw === 'true' || document.getElementById('produccion_ultima_pasada').checked;
    const pausarDespues = document.getElementById('produccion_pausar').checked;
    const motivoDetencion = document.getElementById('pausa-motivo')?.value || 'cambio_turno';
    if (pausarDespues && motivoDetencion === 'cambio_turno' && ultimaPasada) { Swal.fire('Revisa el avance', 'No puedes marcarlo como última pasada y detenerlo por cambio de turno a la vez.', 'warning'); return; }
    if (pausarDespues && motivoDetencion === 'emergencia_molde' && (!document.getElementById('pausa-producto-destino')?.value || !document.getElementById('pausa-molde-destino')?.value)) { Swal.fire('Selecciona producto y molde', 'Para cerrar por emergencia, elige el producto y el molde de la nueva producción.', 'warning'); return; }

    if (archivosFotosPesaje.length < 1) {
        Swal.fire('Foto obligatoria', 'Toma al menos una foto de la balanza con la cámara antes de enviar la producción.', 'warning');
        return;
    }

    const inputProducida = document.getElementById('cantidad_producida_ensamblaje');
    const unidadProducida = inputProducida.dataset.unidad || 'kg';
    const valor = parseFloat(inputProducida.value);
    const esCantidadMixta = document.getElementById('bloque_cantidad_mixta').style.display !== 'none';

    if (isNaN(valor) || valor <= 0) {
        Swal.fire('Dato inválido', 'Ingresa una cantidad producida mayor a 0.', 'warning');
        return;
    }
    if (!esCantidadMixta && esUnidadEntera(unidadProducida) && !Number.isInteger(valor)) {
        Swal.fire('Dato inválido', `La cantidad producida debe ser un número entero (unidad: ${unidadProducida}).`, 'warning');
        return;
    }

    const p = produccionesCache.find(x => x.id == produccionIdParaEnsamblaje);
    const destinoEnsamblaje = necesitaEnsamblaje(p) ? document.getElementById('produccion_destino_ensamblaje').value : 'local';
    const enviadoA = destinoEnsamblaje === 'externo' ? document.getElementById('produccion_enviado_a').value.trim() : '';
    if (destinoEnsamblaje === 'externo' && !enviadoA) {
        Swal.fire('Falta el destinatario', 'Indica a quién se enviará esta pasada externa.', 'warning');
        return;
    }
    const operariosActivos = Array.isArray(p?.js_operarios_activos) && p.js_operarios_activos.length ? p.js_operarios_activos : (Array.isArray(p?.js_operarios) ? p.js_operarios : []);
    const esMultiOperario = operariosActivos.length > 1;
    let desglose = [];
    let unidadesMixtas = [];
    if (esCantidadMixta) {
        const detallesMixtos = Object.entries(cantidadesMixtasPorOperario).map(([operario_id, cantidades]) => ({ operario_id: Number(operario_id), cantidades }));
        if (!detallesMixtos.length || detallesMixtos.every(item => item.cantidades.DOC === 0 && item.cantidades.UND === 0)) {
            Swal.fire('Cantidad requerida', 'Ingresa docenas o unidades para continuar.', 'warning'); return;
        }
        unidadesMixtas = detallesMixtos;
    } else if (esMultiOperario) {
        const inputs = [...document.querySelectorAll('#lista_cantidad_operarios [data-operario-id]')];
        if (inputs.some(input => input.value.trim() === '')) {
            Swal.fire('Falta el desglose', 'Ingresa la cantidad de cada operario, aunque sea 0.', 'warning');
            return;
        }
        desglose = inputs.map(input => ({
            operario_id: Number(input.dataset.operarioId),
            cantidad: Number(input.value),
        }));
        if (desglose.some(item => !Number.isFinite(item.cantidad) || item.cantidad < 0
            || (esUnidadEntera(unidadProducida) && !Number.isInteger(item.cantidad)))) {
            Swal.fire('Dato inválido', `Revisa las cantidades individuales. La unidad ${unidadProducida} requiere valores enteros.`, 'warning');
            return;
        }
        const suma = desglose.reduce((total, item) => total + item.cantidad, 0);
        if (suma <= 0 || Math.abs(suma - valor) > 0.0001) {
            Swal.fire('Revisa el total', 'La suma del reparto debe coincidir con el total producido.', 'warning');
            return;
        }
    }

    const formData = await prepararFormDataConDevice(new FormData(), 'ENVIARAENSAMBLAJE');
    formData.append('id', produccionIdParaEnsamblaje);
    formData.append('cantidad_producida', valor);
    formData.append('unidad', unidadProducida);
    formData.append('desglose_operarios', JSON.stringify(desglose));
    if (esCantidadMixta) formData.append('unidades_mixtas_operarios', JSON.stringify(unidadesMixtas));
    formData.append('realizado_por_fuera', destinoEnsamblaje === 'externo' ? 'true' : 'false');
    formData.append('enviado_a', enviadoA);
    formData.append('completo', completaRaw);
    formData.append('ultima_pasada', ultimaPasada ? 'true' : 'false');
    formData.append('pausar_despues', pausarDespues ? 'true' : 'false');
    if (pausarDespues) {
        const motivo = motivoDetencion;
        formData.append('motivo_pausa', motivo);
        if (motivo === 'emergencia_molde') {
            formData.append('pausa_materiales', '[]');
            formData.append('producto_destino_id', document.getElementById('pausa-producto-destino')?.value || '0');
            formData.append('molde_destino_id', document.getElementById('pausa-molde-destino')?.value || '0');
        } else {
            formData.append('pausa_materiales', '[]');
        }
    }
    archivosFotosPesaje.forEach(foto => formData.append('fotos_pesaje[]', foto.file, foto.file.name));
    const botonEnviar = document.getElementById('btnSubmitCantidadEnsamblaje');
    const textoBoton = botonEnviar.innerHTML;
    botonEnviar.disabled = true;
    botonEnviar.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Subiendo foto y enviando...';
    let json;
    try {
        const respuesta = await fetch(CONTROLADOR_PRODUCCION, { method: 'POST', body: formData });
        json = await respuesta.json();
    } catch (error) {
        botonEnviar.disabled = false;
        botonEnviar.innerHTML = textoBoton;
        Swal.fire('Error', 'No se pudo subir la foto. Verifica la conexión e inténtalo nuevamente.', 'error');
        return;
    }
    botonEnviar.disabled = false;
    botonEnviar.innerHTML = textoBoton;

    if (!json.success) {
        Swal.fire('Error', json.message, 'error');
        return;
    }

    modalCantidadEnsamblaje.hide();
    archivosFotosPesaje.forEach(foto => URL.revokeObjectURL(foto.previewUrl));
    archivosFotosPesaje = [];
    Swal.fire('Listo', json.message, 'success');
    cargarProducciones();
});
</script>

<?php require __DIR__ . '/footer.php'; ?>
