<?php
$pageTitle    = 'Productos';
$pageSubtitle = 'Catálogo de mercadería para la venta';
$activePage   = 'productos';

include("header.php");
?>

<style>
    /* ── Mejoras visuales específicas de esta vista (no rompe tus estilos globales) ── */
    .pc-card {
        box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        border-radius: 12px;
        overflow: hidden;
    }
    .pc-card-header h2 {
        font-weight: 600;
        letter-spacing: -0.01em;
        margin: 0;
    }
    .pc-filtros {
        background: #f8f9fb;
        padding: 14px 16px;
        border-radius: 10px;
        border: 1px solid #eceef1;
    }
    .pc-filtros .form-control,
    .pc-filtros .form-select {
        border-radius: 8px;
    }
    .pc-table-wrapper {
        overflow-x: auto;
        border-radius: 10px;
        border: 1px solid #eceef1;
    }
    .pc-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        margin: 0;
    }
    .pc-table thead th {
        background: #f8f9fb;
        font-size: 0.8rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #6b7280;
        font-weight: 600;
        padding: 12px 14px;
        border-bottom: 2px solid #eceef1;
        position: sticky;
        top: 0;
        white-space: nowrap;
    }
    .pc-table tbody td {
        padding: 11px 14px;
        border-bottom: 1px solid #f1f2f4;
        vertical-align: middle;
        font-size: 0.92rem;
    }
    .pc-table tbody tr {
        transition: background-color 0.15s ease;
    }
    .pc-table tbody tr:hover {
        background-color: #f6f8fb;
    }
    .pc-table tbody tr:last-child td {
        border-bottom: none;
    }
    .pc-badge-estado {
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 600;
        letter-spacing: 0.02em;
    }
    .pc-icon-btn {
        border: none;
        background: #f1f2f4;
        color: #4b5563;
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-right: 4px;
        transition: all 0.15s ease;
    }
    .pc-icon-btn:hover {
        background: #e5e7eb;
        color: #111827;
    }
    .pc-icon-btn[title="Desactivar"]:hover {
        background: #fee2e2;
        color: #b91c1c;
    }
    .pc-icon-btn[title="Reactivar"]:hover {
        background: #dcfce7;
        color: #15803d;
    }
    .pc-icon-btn[title="Configurar"]:hover {
        background: #e0e7ff;
        color: #3730a3;
    }
    .pc-btn {
        border-radius: 8px;
        font-weight: 500;
        padding: 8px 16px;
    }
    .pc-btn-export {
        background: #1d6f42; /* verde estilo Excel */
        color: #fff;
        border: none;
    }
    .pc-btn-export:hover {
        background: #175c37;
        color: #fff;
    }
    .pc-empty-state {
        text-align: center;
        padding: 40px 20px;
        color: #9ca3af;
    }
    .pc-product-cards { display: none; }
    .pc-mobile-product-card {
        background: #fff;
        border: 1px solid #e7ebf1;
        border-radius: 14px;
        padding: 14px;
        box-shadow: 0 2px 8px rgba(16, 24, 40, .05);
    }
    .pc-mobile-product-head { display:flex; align-items:center; gap:12px; min-width:0; }
    .pc-mobile-product-head .pc-thumb,
    .pc-mobile-product-head .pc-thumb-placeholder { width:64px; height:64px; flex:0 0 64px; border-radius:11px; }
    .pc-mobile-product-title { min-width:0; flex:1; }
    .pc-mobile-product-title strong { display:block; color:#17233a; font-size:.98rem; line-height:1.25; overflow-wrap:anywhere; }
    .pc-mobile-product-title small { color:#64748b; }
    .pc-mobile-stock { margin:12px 0; padding:10px 12px; background:#eff6ff; border:1px solid #dbeafe; border-radius:10px; color:#155eef; font-weight:750; }
    .pc-mobile-product-data { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px; }
    .pc-mobile-product-data > div { min-width:0; padding:8px 9px; background:#f8fafc; border-radius:9px; }
    .pc-mobile-product-data small { display:block; color:#64748b; font-size:.7rem; text-transform:uppercase; letter-spacing:.03em; }
    .pc-mobile-product-data span { display:block; color:#344054; font-size:.84rem; font-weight:600; overflow-wrap:anywhere; }
    .pc-mobile-add-stock { width:100%; min-height:46px; border:0; border-radius:10px; color:#fff; background:linear-gradient(135deg,#1769e0,#1455c0); font-weight:750; box-shadow:0 3px 8px rgba(21,94,239,.2); }
    .pc-mobile-add-stock:active { transform:scale(.99); }
    .pc-mobile-stock-actions { display:flex; flex-direction:column; gap:7px; }
    .pc-mobile-adjust-stock { width:100%; min-height:40px; border:1px solid #d0d5dd; border-radius:10px; color:#344054; background:#fff; font-weight:700; }
    .pc-mobile-adjust-stock:hover { background:#f8fafc; border-color:#98a2b3; }
    .pc-mobile-actions { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:7px; margin-top:10px; }
    .pc-mobile-actions .pc-mobile-action-btn { min-width:0; min-height:52px; padding:6px 3px; border:1px solid #e7ebf1; border-radius:10px; background:#f8fafc; color:#475467; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:3px; }
    .pc-mobile-actions .pc-mobile-action-btn i { font-size:.95rem; }
    .pc-mobile-actions .pc-mobile-action-btn small { font-size:.62rem; line-height:1; white-space:nowrap; }
    .pc-mobile-actions .pc-mobile-action-btn:hover { background:#eef4ff; border-color:#c7d7fe; color:#155eef; }
    .pc-mobile-actions .pc-mobile-action-btn.danger:hover { background:#fff1f0; border-color:#fecdca; color:#b42318; }
    .pc-table .pc-actions-cell { min-width:250px; width:250px; }
    .pc-product-actions { display:grid; grid-template-columns:minmax(0,1.25fr) minmax(0,.9fr); gap:7px; align-items:center; }
    .pc-product-actions .pc-action-primary,
    .pc-product-actions .pc-action-secondary { min-height:36px; width:100%; margin:0; padding:6px 9px; display:inline-flex; align-items:center; justify-content:center; gap:6px; border-radius:8px; white-space:nowrap; font-size:.82rem; font-weight:700; }
    .pc-product-actions .pc-action-primary { color:#fff; background:#155eef; border:1px solid #155eef; box-shadow:0 2px 5px rgba(21,94,239,.16); }
    .pc-product-actions .pc-action-primary:hover { color:#fff; background:#124fca; border-color:#124fca; }
    .pc-product-actions .pc-action-secondary { color:#344054; background:#fff; border:1px solid #d0d5dd; }
    .pc-product-actions .pc-action-secondary:hover { color:#155eef; background:#f8fafc; border-color:#98a2b3; }
    .pc-product-actions-icons { grid-column:1/-1; display:flex; align-items:center; gap:7px; padding-top:1px; }
    .pc-product-actions-icons .pc-icon-btn { width:34px; height:34px; margin:0; border:1px solid #eaecf0; background:#f8fafc; }
    .pc-product-actions-icons .pc-icon-btn:hover { border-color:#c7d7fe; background:#eef4ff; color:#155eef; }
    @media (max-width: 767.98px) {
        .pc-table-wrapper { display:none; }
        .pc-product-cards { display:grid; gap:11px; }
        .pc-card-header { align-items:stretch !important; }
        .pc-card-header > div { display:grid !important; grid-template-columns:1fr; width:100%; }
        .pc-card-header > div .pc-btn { width:100%; }
        .pc-filtros { padding:12px; }
        .pc-filtros .form-control, .pc-filtros .form-select { max-width:none !important; width:100%; }
    }

    /* El formulario de armado puede crecer con cada molde; desplaza su cuerpo,
       manteniendo siempre visibles el encabezado y los botones. */
    #modalConfigArmadoProducto .modal-dialog {
        height: calc(100vh - 2rem);
        height: calc(100dvh - 2rem);
        max-height: calc(100vh - 2rem);
        max-height: calc(100dvh - 2rem);
        margin-top: 1rem;
        margin-bottom: 1rem;
    }
    #modalConfigArmadoProducto .modal-content {
        display: flex;
        flex-direction: column;
        height: 100%;
        max-height: 100%;
        min-height: 0;
    }
    #modalConfigArmadoProducto #formConfigArmadoProducto {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
        overflow: hidden;
    }
    #modalConfigArmadoProducto .modal-body {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto !important;
        overscroll-behavior: contain;
        -webkit-overflow-scrolling: touch;
    }
    #modalConfigArmadoProducto .modal-header,
    #modalConfigArmadoProducto .modal-footer {
        flex: 0 0 auto;
    }

    /* ── Miniatura de producto en el listado ── */
    .pc-thumb {
        width: 42px;
        height: 42px;
        border-radius: 8px;
        object-fit: cover;
        border: 1px solid #eceef1;
        background: #f8f9fb;
        cursor: zoom-in;
    }
    .pc-thumb-placeholder {
        width: 42px;
        height: 42px;
        border-radius: 8px;
        background: #f1f2f4;
        color: #b0b4bb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #eceef1;
    }

    /* ── Foto del producto dentro del modal Crear/Editar ── */
    .pc-img-producto-wrap {
        width: 130px;
        height: 130px;
        margin: 0 auto;
        border-radius: 12px;
        overflow: hidden;
        border: 1px solid #eceef1;
        background: #f8f9fb;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .pc-img-producto-wrap img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .pc-img-placeholder {
        color: #b0b4bb;
    }

    /* ── Modal de configuración por molde ── */
    #configNavTabs .nav-link {
        font-weight: 500;
    }
    .config-tab-pane {
        padding-top: 14px;
    }
    .config-venta-block {
        background: #f8f9fb;
        border: 1px solid #eceef1;
        border-radius: 10px;
        padding: 12px 14px;
        margin-bottom: 16px;
    }
</style>

<div class="pc-card">
    <div class="pc-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2>Mercadería para la venta</h2>
        <div class="d-flex gap-2 flex-wrap">
            <button class="pc-btn pc-btn-export" onclick="exportarExcel()">
                <i class="fa-solid fa-file-excel"></i> Exportar a Excel
            </button>
            <button class="pc-btn pc-btn-primary" onclick="abrirModalCrear()">
                <i class="fa-solid fa-plus"></i> Nuevo producto
            </button>
        </div>
    </div>

    <div class="pc-filtros d-flex gap-2 flex-wrap mb-3">
        <input type="text" id="f_texto" class="form-control" style="max-width:260px"
               placeholder="Buscar por código o descripción...">
        <select id="f_estado" class="form-select" style="max-width:160px">
            <option value="">Todos</option>
            <option value="activo" selected>Activos</option>
            <option value="inactivo">Inactivos</option>
        </select>
       
    </div>

    <div class="pc-table-wrapper">
        <table class="pc-table" id="tablaProductos">
            <thead>
                <tr>
                    <th>Foto</th>
                    <th>Código</th>
                    <th>Descripción</th>
                    <th>U. Medida</th>
                    <th>Equivale</th>
                    <th>Stock actual</th>
                    <th>Mínimo</th>
                    <th>Máximo</th>
                    <th>Peso unit. (g)</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody id="tbodyProductos">
                <tr><td colspan="11" style="text-align:center;">Cargando...</td></tr>
            </tbody>
        </table>
    </div>
    <div class="pc-product-cards" id="productosTarjetasMovil">
        <div class="pc-empty-state">Cargando productos...</div>
    </div>
</div>

<!-- Modal Crear/Editar -->
<div class="modal fade" id="modalProducto" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="formProducto">
        <div class="modal-header">
          <h5 class="modal-title" id="modalProductoTitulo">Nuevo producto</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="id" id="prod_id">

          <!-- ── Foto del producto ─────────────────────────────────────── -->
          <div class="mb-3 text-center">
            <div class="pc-img-producto-wrap">
                <img id="prod_imagen_preview" src="" alt="Foto del producto" style="display:none;">
                <div id="prod_imagen_placeholder" class="pc-img-placeholder">
                    <i class="fa-solid fa-image fa-2x"></i>
                </div>
            </div>
            <div class="mt-2 d-flex gap-2 justify-content-center flex-wrap">
                <label class="btn btn-sm btn-outline-secondary mb-0" for="prod_imagen_camara">
                    <i class="fa-solid fa-camera"></i> Tomar foto
                </label>
                <label class="btn btn-sm btn-outline-secondary mb-0" for="prod_imagen_galeria">
                    <i class="fa-solid fa-image"></i> Subir de galería
                </label>
                <button type="button" class="btn btn-sm btn-outline-danger" id="btn_quitar_imagen_producto" style="display:none;">
                    <i class="fa-solid fa-xmark"></i> Quitar foto
                </button>
            </div>
            <!-- Dos triggers separados: uno fuerza la cámara (capture), el otro
                 no lleva capture y por eso abre el selector de archivos/galería.
                 Ambos vuelcan el archivo elegido al input real (prod_imagen,
                 el que sí se manda en el form) vía DataTransfer. -->
            <input type="file" class="d-none" id="prod_imagen_camara" accept="image/*" capture="environment">
            <input type="file" class="d-none" id="prod_imagen_galeria" accept="image/*">
            <input type="file" class="d-none" id="prod_imagen" name="imagen" accept="image/*">
            <input type="hidden" name="eliminar_imagen" id="prod_eliminar_imagen" value="0">
            <small class="text-muted d-block mt-1">JPG, PNG o WEBP, máx. 5MB.</small>
          </div>

          <div class="mb-2">
            <label class="form-label">Código *</label>
            <input type="text" class="form-control" name="codigo" id="prod_codigo" required>
          </div>

          <div class="mb-2">
            <label class="form-label">Descripción *</label>
            <input type="text" class="form-control" name="descripcion" id="prod_descripcion" required>
          </div>

          <div class="row">
            <div class="col-6 mb-2">
              <label class="form-label">Unidad de venta *</label>
              <select class="form-select" name="unidad_venta_id" id="prod_unidad_venta" required>
                <option value="">Seleccione...</option>
              </select>
            </div>
            <div class="col-6 mb-2">
              <label class="form-label">Peso unitario (g)</label>
              <input type="number" step="0.001" min="0" class="form-control" name="peso_unitario_g" id="prod_peso">
            </div>
          </div>

          <div class="row">
            <div class="col-6 mb-2">
              <label class="form-label">Cantidad equivale</label>
              <input type="number" step="0.01" min="0" class="form-control" name="cant_equivale" id="prod_cant_equivale"
                     placeholder="Ej: 24">
            </div>
            <div class="col-6 mb-2">
              <label class="form-label">Unidad equivale</label>
              <select class="form-select" name="unidad_equivale_id" id="prod_unidad_equivale">
                <option value="">Seleccione...</option>
              </select>
            </div>
          </div>
          <small class="text-muted">
            Ej: código PI, U. Medida "PK", equivale a 24 "GRUESAS".
          </small>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal de stock y límites -->
<div class="modal fade" id="modalStockProducto" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="formStockProducto">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fa-solid fa-boxes-stacked me-2"></i>Añadir stock</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="stock_producto_id">
          <input type="hidden" id="stock_producto_factor" value="0">
          <input type="hidden" id="stock_producto_unidad_venta" value="">
          <div class="fw-semibold mb-3" id="stock_producto_nombre"></div>
          <div class="alert alert-info py-2">Ingresa la cantidad que se agregará al stock. Esta acción solo aumenta el saldo y registra una entrada en el kardex.</div>
          <div class="small text-muted mb-2">Stock actual: <strong id="stock_producto_saldo_actual">0</strong> <span id="stock_producto_unidad_actual"></span></div>
          <div class="mb-3">
            <label class="form-label" for="stock_producto_actual">Cantidad a ingresar <span id="stock_producto_unidad" class="text-muted"></span></label>
            <div id="stock_actual_simple">
              <input class="form-control" id="stock_producto_actual" type="number" min="0.01" max="999999.99" step="0.01" placeholder="0" required>
            </div>
            <div id="stock_actual_compuesto" class="row g-2" hidden>
              <div class="col-6">
                <label class="form-label" for="stock_producto_paquetes">Paquetes completos a ingresar</label>
                <input class="form-control" id="stock_producto_paquetes" type="number" min="0" step="1" placeholder="0">
              </div>
              <div class="col-6">
                <label class="form-label" for="stock_producto_sueltas">Unidades sueltas a ingresar <span id="stock_producto_unidad_suelta"></span></label>
                <input class="form-control" id="stock_producto_sueltas" type="number" min="0" step="1" placeholder="0">
              </div>
              <div class="col-12 small text-muted" id="stock_producto_conversion"></div>
              <div class="col-12 fw-semibold" id="stock_producto_preview"></div>
            </div>
          </div>
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label" for="stock_producto_minimo">Stock mínimo <span class="text-muted" id="stock_producto_unidad_minimo"></span></label>
              <input class="form-control" id="stock_producto_minimo" type="number" min="0" max="999999.99" step="0.01" required>
            </div>
            <div class="col-6">
              <label class="form-label" for="stock_producto_maximo">Stock máximo <span class="text-muted" id="stock_producto_unidad_maximo"></span></label>
              <input class="form-control" id="stock_producto_maximo" type="number" min="0" max="999999.99" step="0.01" required>
              <small class="text-muted">0 = sin máximo</small>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary" id="btnGuardarStockProducto">Agregar stock</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal para corregir el saldo según conteo físico -->
<div class="modal fade" id="modalAjusteStockProducto" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="formAjusteStockProducto">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fa-solid fa-scale-balanced me-2"></i>Ajustar stock</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="ajuste_stock_producto_id">
          <div class="fw-semibold mb-3" id="ajuste_stock_producto_nombre"></div>
          <div class="alert alert-warning py-2">Usa esta opción para corregir el saldo al conteo físico. La diferencia se registrará como entrada o salida en el kardex.</div>
          <div class="small text-muted mb-2">Stock actual: <strong id="ajuste_stock_actual"></strong> <span id="ajuste_stock_unidad"></span></div>
          <label class="form-label" for="ajuste_stock_final">Cantidad física contada</label>
          <input class="form-control" id="ajuste_stock_final" type="number" min="0" max="999999.99" step="0.01" required>
          <div class="form-text" id="ajuste_stock_diferencia"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-secondary" id="btnConfirmarAjusteStock">Registrar ajuste</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Ver Foto (zoom de la miniatura del listado) -->
<div class="modal fade" id="modalVerFotoProducto" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Foto del producto</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center">
        <img id="fotoProductoAmpliada" src="" alt="" style="max-width:100%; border-radius:10px;">
      </div>
    </div>
  </div>
</div>

<!-- Modal Configuración de Producto (por molde) -->
<div class="modal fade" id="modalConfigProducto" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="formConfigProducto">
        <div class="modal-header">
          <h5 class="modal-title">
            <i class="fa-solid fa-gear"></i>
            <span id="configProductoTitulo">Configuración de Producto</span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="config_producto_id">

          <!-- "Se vende por" es una sola configuración a nivel de producto,
               no depende del molde, por eso va aquí arriba y no dentro de los tabs. -->
        <div class="config-venta-block">
            <label class="form-label mb-1">Se vende por</label>
            <select class="form-select" id="config_se_vende_por" required></select>
        </div>

        <div class="config-venta-block">
            <label class="form-label mb-1">Salida en Empaquetado</label>
            <select class="form-select" id="config_salida_empaquetado" required></select>
        </div>

        <div class="config-venta-block" id="bloque_salidaens_producto" style="display:none;">
            <label class="form-label mb-1">Salida en Ensamblaje</label>
            <select class="form-select" id="config_salida_ensamblaje"></select>
        </div>

        <div class="config-venta-block">
            <label class="form-label mb-2">Uso de máquina por etapa</label>
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" id="config_requiere_maquina_ensamblaje">
                <label class="form-check-label" for="config_requiere_maquina_ensamblaje">
                    Este producto requiere máquina en Ensamblaje
                </label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="config_requiere_maquina_empaquetado">
                <label class="form-check-label" for="config_requiere_maquina_empaquetado">
                    Este producto requiere máquina en Empaquetado
                </label>
            </div>
            <small class="text-muted">La máquina concreta se selecciona al registrar cada etapa.</small>
        </div>

        <div class="config-venta-block">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="config_permitir_colores_mixtos_ensamblaje">
                <label class="form-check-label" for="config_permitir_colores_mixtos_ensamblaje">
                    Permitir combinar moldes de distintos colores o categorías en Ensamblaje
                </label>
            </div>
            <small class="text-muted">El armado se mostrará como Multicolor; si combina categorías, no tendrá una categoría única. Cada molde conserva su categoría en el detalle.</small>
        </div>

        <div class="config-venta-block">
            <label class="form-label mb-1">Distribución de colores por bulto</label>
            <select class="form-select" id="config_modo_distribucion_color" required>
                <option value="libre">Libre (el operario decide las cantidades)</option>
                <option value="uniforme">Uniforme (misma cantidad por color)</option>
            </select>
        </div>

        <div class="config-venta-block">
            <label class="form-label mb-1">Granularidad de color</label>
            <select class="form-select" id="config_granularidad_color" required>
                <option value="1">Por unidad</option>
                <option value="12">Por docena (12 unidades)</option>
            </select>
        </div>

        <div class="config-venta-block">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="config_conversion_peso_a_unidad">
                <label class="form-check-label" for="config_conversion_peso_a_unidad">
                    Empaquetar este producto por bolsas contadas
                </label>
            </div>
            <small class="text-muted" id="avisoPesoUnitarioFaltante" style="display:none; color:#c94a4a !important;">
                ⚠ Este producto no tiene "Peso unitario (g)" configurado. Edítalo en los datos generales antes de activar esta opción.
            </small>
            <small class="text-muted d-block">Actívalo solo para productos que se registran por bolsas, como la Pinza Palanita.</small>
            <div class="row g-2 mt-1" id="config_bolsas_detalle" style="display:none;">
                <div class="col-6">
                    <label class="form-label mb-1" for="config_unidades_por_bolsa">Unidades por bolsa</label>
                    <input class="form-control" type="number" min="1" step="1" id="config_unidades_por_bolsa" value="144">
                </div>
                <div class="col-6">
                    <label class="form-label mb-1" for="config_bolsas_por_paquete">Bolsas por paquete</label>
                    <input class="form-control" type="number" min="1" step="1" id="config_bolsas_por_paquete" value="24">
                </div>
            </div>
        </div>




        <div class="config-venta-block" id="bloque_salidaens_producto" style="display:none;">
            <label class="form-label mb-1">Salida en Ensamblaje</label>
            <select class="form-select" id="config_salida_ensamblaje"></select>
        </div>

          <ul class="nav nav-tabs" id="configNavTabs" role="tablist"></ul>
          <div class="tab-content" id="configTabContent"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Receta de armado: moldes, cantidad por unidad armada y peso de cada pieza -->
<div class="modal fade" id="modalConfigArmadoProducto" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <form id="formConfigArmadoProducto">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fa-solid fa-puzzle-piece"></i> <span id="configArmadoTitulo">Configurar armado</span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="config_armado_producto_id">
          <p class="text-muted">Indica qué moldes componen una unidad del producto, cuántas piezas aporta cada molde y el peso de cada pieza.</p>
          <div id="configArmadoFilas" class="d-flex flex-column gap-3"></div>
          <button type="button" class="btn btn-outline-primary mt-3" onclick="agregarFilaConfiguracionArmado()"><i class="fa-solid fa-plus"></i> Añadir molde</button>
          <div class="alert alert-primary mt-3 mb-0"><b>Peso teórico por unidad armada:</b> <span id="configArmadoPesoTotal">0 g</span></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary">Guardar configuración</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- SheetJS: librería para generar archivos Excel (.xlsx) 100% en el navegador -->
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script src="assets/js/device-tracking.js"></script>
<script src="assets/js/app-common.js"></script>
<script>
const CONTROLADOR        = 'controllers/clssProductos.php';
const CONTROLADOR_MOLDES = 'controllers/clssMoldes.php';

const llamarProductos = (accion, params = {}) => llamar(CONTROLADOR, accion, params);
const llamarMoldes    = (accion, params = {}) => llamar(CONTROLADOR_MOLDES, accion, params);
const modalProducto        = new bootstrap.Modal(document.getElementById('modalProducto'));
const modalStockProducto   = new bootstrap.Modal(document.getElementById('modalStockProducto'));
const modalAjusteStockProducto = new bootstrap.Modal(document.getElementById('modalAjusteStockProducto'));
const modalConfigProducto  = new bootstrap.Modal(document.getElementById('modalConfigProducto'));
const modalVerFotoProducto = new bootstrap.Modal(document.getElementById('modalVerFotoProducto'));
const modalConfigArmadoProducto = new bootstrap.Modal(document.getElementById('modalConfigArmadoProducto'));

let unidadesCache  = [];
let productosCache = []; // guarda el último listado cargado, para exportar exactamente lo que se ve en pantalla
let categoriasMaterialConfigCache = [];
let productoPesoUnitarioActual = null; // NUEVO: peso_unitario_g del producto que se está configurando
let moldesDisponiblesArmado = [];
let productosDisponiblesArmado = [];
let contadorFilaArmado = 0;
document.addEventListener('DOMContentLoaded', () => {
    cargarUnidades()
        .then(cargarProductos)
        .catch(err => {
            console.error('Error cargando datos iniciales:', err);
            document.getElementById('tbodyProductos').innerHTML =
                `<tr><td colspan="11" style="text-align:center;color:red;">Error de conexión con el servidor. Revisa la consola (F12).</td></tr>`;
        });

    // ── Filtrado automático ──────────────────────────────────────────────
    // Texto: espera 350ms desde la última tecla presionada (debounce),
    // así no se dispara una petición al servidor por cada letra escrita.
    let debounceTimer;
    document.getElementById('f_texto').addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(cargarProductos, 350);
    });

    // Estado: se filtra apenas el usuario cambia la opción del select.
    document.getElementById('f_estado').addEventListener('change', cargarProductos);
});

document.getElementById('config_conversion_peso_a_unidad').addEventListener('change', actualizarAvisoPesoUnitario);
document.getElementById('config_conversion_peso_a_unidad').addEventListener('change', () => {
    document.getElementById('config_bolsas_detalle').style.display = document.getElementById('config_conversion_peso_a_unidad').checked ? '' : 'none';
});

// ── Foto del producto: cámara / galería, vista previa y "quitar" ────────────
const inputImagenProducto        = document.getElementById('prod_imagen');         // el que se manda en el form (name="imagen")
const inputImagenProductoCamara  = document.getElementById('prod_imagen_camara');  // capture="environment" -> fuerza cámara
const inputImagenProductoGaleria = document.getElementById('prod_imagen_galeria'); // sin capture -> selector de archivos/galería
const previewImagenProducto      = document.getElementById('prod_imagen_preview');
const placeholderImagenProducto  = document.getElementById('prod_imagen_placeholder');
const btnQuitarImagenProducto    = document.getElementById('btn_quitar_imagen_producto');
const inputEliminarImagenProducto = document.getElementById('prod_eliminar_imagen');

function mostrarPreviewImagenProducto(src) {
    if (src) {
        previewImagenProducto.src = src;
        previewImagenProducto.style.display = '';
        placeholderImagenProducto.style.display = 'none';
        btnQuitarImagenProducto.style.display = '';
    } else {
        previewImagenProducto.src = '';
        previewImagenProducto.style.display = 'none';
        placeholderImagenProducto.style.display = '';
        btnQuitarImagenProducto.style.display = 'none';
    }
}

// Redimensiona/comprime la foto en el navegador antes de subirla. Las fotos
// que salen directo de la cámara del celular pueden pesar 4-10MB sin
// comprimir y reventar el límite de upload_max_filesize del servidor; esto
// evita ese error sin depender de tocar el php.ini.
function comprimirImagenProducto(archivo, maxDimension = 1600, calidad = 0.82) {
    return new Promise((resolve) => {
        // Si por lo que sea falla la compresión (formato raro, etc.), se
        // sube el archivo original tal cual, para no bloquear al usuario.
        const imagen = new Image();
        const url = URL.createObjectURL(archivo);

        imagen.onload = () => {
            URL.revokeObjectURL(url);

            let { width, height } = imagen;
            if (width > maxDimension || height > maxDimension) {
                const escala = maxDimension / Math.max(width, height);
                width  = Math.round(width * escala);
                height = Math.round(height * escala);
            }

            const canvas = document.createElement('canvas');
            canvas.width  = width;
            canvas.height = height;
            canvas.getContext('2d').drawImage(imagen, 0, 0, width, height);

            canvas.toBlob((blob) => {
                if (!blob) { resolve(archivo); return; }
                const nombre = (archivo.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg';
                resolve(new File([blob], nombre, { type: 'image/jpeg' }));
            }, 'image/jpeg', calidad);
        };

        imagen.onerror = () => {
            URL.revokeObjectURL(url);
            resolve(archivo); // no se pudo leer como imagen: se sube tal cual y que la valide el backend
        };

        imagen.src = url;
    });
}

// Toma el archivo elegido en cualquiera de los dos triggers (cámara o
// galería), lo comprime y lo copia al input real que viaja en el FormData
// del form.
async function usarArchivoImagenProducto(archivoOriginal) {
    if (!archivoOriginal) return;

    const archivo = await comprimirImagenProducto(archivoOriginal);

    const dt = new DataTransfer();
    dt.items.add(archivo);
    inputImagenProducto.files = dt.files;

    inputEliminarImagenProducto.value = '0'; // si eligió una foto nueva, ya no aplica el "quitar" previo
    const lector = new FileReader();
    lector.onload = e => mostrarPreviewImagenProducto(e.target.result);
    lector.readAsDataURL(archivo);
}

inputImagenProductoCamara.addEventListener('change', () => {
    usarArchivoImagenProducto(inputImagenProductoCamara.files[0]);
    inputImagenProductoCamara.value = '';
});
inputImagenProductoGaleria.addEventListener('change', () => {
    usarArchivoImagenProducto(inputImagenProductoGaleria.files[0]);
    inputImagenProductoGaleria.value = '';
});

btnQuitarImagenProducto.addEventListener('click', () => {
    inputImagenProducto.value = '';
    inputEliminarImagenProducto.value = '1';
    mostrarPreviewImagenProducto(null);
});

function verFotoProducto(url) {
    if (!url) return;
    document.getElementById('fotoProductoAmpliada').src = url;
    modalVerFotoProducto.show();
}

// ── Catálogo de unidades ────────────────────────────────────────────────────
async function cargarUnidades() {
    const json = await llamarProductos('LISTARUNIDADES');
    if (!json.success) { Swal.fire('Error', json.message, 'error'); return; }
    unidadesCache = json.unidades || [];

    const selVenta    = document.getElementById('prod_unidad_venta');
    const selEquivale = document.getElementById('prod_unidad_equivale');
    selVenta.innerHTML    = '<option value="">Seleccione...</option>';
    selEquivale.innerHTML = '<option value="">Seleccione...</option>';

    unidadesCache.forEach(u => {
        const label = `${u.codigo} - ${u.nombre}`;
        selVenta.insertAdjacentHTML('beforeend', `<option value="${u.id}">${label}</option>`);
        selEquivale.insertAdjacentHTML('beforeend', `<option value="${u.id}">${label}</option>`);
    });
}

// ── Listado ──────────────────────────────────────────────────────────────────
async function cargarProductos() {
    const texto  = document.getElementById('f_texto').value.trim();
    const estado = document.getElementById('f_estado').value;

    const json = await llamarProductos('LISTARPRODUCTOS', { texto, estado });
    const tbody = document.getElementById('tbodyProductos');
    const tarjetas = document.getElementById('productosTarjetasMovil');

    if (!json.success) {
        tbody.innerHTML = `<tr><td colspan="11" style="text-align:center;">${json.message}</td></tr>`;
        tarjetas.innerHTML = `<div class="pc-empty-state">${escapeHtmlArmado(json.message || 'No se pudieron cargar los productos.')}</div>`;
        productosCache = [];
        return;
    }

    const productos = json.productos || [];
    productosCache = productos; // se guarda para el export

    if (productos.length === 0) {
        tbody.innerHTML = '<tr><td colspan="11"><div class="pc-empty-state"><i class="fa-solid fa-box-open fa-2x mb-2"></i><br>No hay productos registrados.</div></td></tr>';
        tarjetas.innerHTML = '<div class="pc-empty-state"><i class="fa-solid fa-box-open fa-2x mb-2"></i><br>No hay productos registrados.</div>';
        return;
    }

    tbody.innerHTML = productos.map(p => `
        <tr id="fila-${p.id}">
            <td>${p.img_ruta
                ? `<img src="${p.img_ruta}" class="pc-thumb" alt="" onclick="verFotoProducto('${p.img_ruta}')">`
                : `<span class="pc-thumb-placeholder"><i class="fa-solid fa-image"></i></span>`}
            </td>
            <td>${p.codigo}</td>
            <td>${p.descripcion}</td>
            <td>${p.unidad_venta_codigo ?? '-'}</td>
            <td>${p.cant_equivale ? p.cant_equivale + ' ' + (p.unidad_equivale_codigo ?? '') : '-'}</td>
            <td>${Number(p.stock ?? 0).toLocaleString('es-PE', { maximumFractionDigits: 2 })} ${p.unidad_venta_codigo ?? ''}</td>
            <td>${Number(p.stock_minimo ?? 0).toLocaleString('es-PE', { maximumFractionDigits: 2 })}</td>
            <td>${Number(p.stock_maximo ?? 0) > 0 ? Number(p.stock_maximo).toLocaleString('es-PE', { maximumFractionDigits: 2 }) : '—'}</td>
            <td>${p.peso_unitario_g ?? '-'}</td>
            <td>${p.activo
                ? '<span class="pc-badge-estado bg-success text-white">Activo</span>'
                : '<span class="pc-badge-estado bg-secondary text-white">Inactivo</span>'}
            </td>
            <td class="pc-actions-cell">
                <div class="pc-product-actions">
                    <button type="button" class="pc-action-primary" onclick="abrirModalStockProducto(${p.id})" title="Añadir stock">
                        <i class="fa-solid fa-circle-plus"></i><span>Añadir stock</span>
                    </button>
                    <button type="button" class="pc-action-secondary" onclick="abrirModalAjusteStockProducto(${p.id})" title="Ajustar al conteo físico">
                        <i class="fa-solid fa-scale-balanced"></i><span>Ajustar</span>
                    </button>
                    <div class="pc-product-actions-icons">
                        <button type="button" class="pc-icon-btn" onclick="abrirModalEditar(${p.id})" title="Editar"><i class="fa-solid fa-pen"></i></button>
                        <button type="button" class="pc-icon-btn" onclick="abrirModalConfiguracion(${p.id}, '${escapeAttr(p.descripcion)}')" title="Configurar"><i class="fa-solid fa-gear"></i></button>
                        <button type="button" class="pc-icon-btn" onclick="abrirModalConfiguracionArmado(${p.id}, '${escapeAttr(p.descripcion)}')" title="Configurar armado del producto"><i class="fa-solid fa-puzzle-piece"></i></button>
                        ${p.activo
                            ? `<button type="button" class="pc-icon-btn" onclick="eliminarProducto(${p.id})" title="Desactivar"><i class="fa-solid fa-trash"></i></button>`
                            : `<button type="button" class="pc-icon-btn" onclick="reactivarProducto(${p.id})" title="Reactivar"><i class="fa-solid fa-rotate-left"></i></button>`}
                    </div>
                </div>
            </td>
        </tr>
    `).join('');
    tarjetas.innerHTML = productos.map(p => {
        const codigo = escapeHtmlArmado(p.codigo ?? '');
        const descripcion = escapeHtmlArmado(p.descripcion ?? '');
        const foto = p.img_ruta
            ? `<img src="${escapeHtmlArmado(p.img_ruta)}" class="pc-thumb" alt="Foto de ${descripcion}" onclick="verFotoProducto('${escapeAttr(p.img_ruta)}')">`
            : '<span class="pc-thumb-placeholder"><i class="fa-solid fa-image"></i></span>';
        const stock = Number(p.stock ?? 0).toLocaleString('es-PE', { maximumFractionDigits: 2 });
        const unidad = escapeHtmlArmado(p.unidad_venta_codigo ?? '');
        const equivale = p.cant_equivale ? `${p.cant_equivale} ${escapeHtmlArmado(p.unidad_equivale_codigo ?? '')}` : '—';
        const minimo = Number(p.stock_minimo ?? 0).toLocaleString('es-PE', { maximumFractionDigits: 2 });
        const maximo = Number(p.stock_maximo ?? 0) > 0 ? Number(p.stock_maximo).toLocaleString('es-PE', { maximumFractionDigits: 2 }) : '—';
        const estadoProducto = p.activo
            ? '<span class="pc-badge-estado bg-success text-white">Activo</span>'
            : '<span class="pc-badge-estado bg-secondary text-white">Inactivo</span>';
        return `<article class="pc-mobile-product-card">
            <div class="pc-mobile-product-head">${foto}<div class="pc-mobile-product-title"><strong>${codigo} · ${descripcion}</strong><small>${estadoProducto}</small></div></div>
            <div class="pc-mobile-stock">Stock: ${stock} ${unidad}</div>
            <div class="pc-mobile-product-data">
                <div><small>Unidad</small><span>${unidad || '—'}</span></div>
                <div><small>Equivale</small><span>${equivale}</span></div>
                <div><small>Mínimo</small><span>${minimo}</span></div>
                <div><small>Máximo</small><span>${maximo}</span></div>
                <div><small>Peso unitario</small><span>${p.peso_unitario_g ?? '—'} g</span></div>
            </div>
            <div class="pc-mobile-stock-actions">
                <button type="button" class="pc-mobile-add-stock" onclick="abrirModalStockProducto(${Number(p.id)})"><i class="fa-solid fa-circle-plus me-2"></i>Añadir stock</button>
                <button type="button" class="pc-mobile-adjust-stock" onclick="abrirModalAjusteStockProducto(${Number(p.id)})"><i class="fa-solid fa-scale-balanced me-2"></i>Ajustar</button>
            </div>
            <div class="pc-mobile-actions">
                <button type="button" class="pc-mobile-action-btn" onclick="abrirModalEditar(${Number(p.id)})" title="Editar" aria-label="Editar producto"><i class="fa-solid fa-pen"></i><small>Editar</small></button>
                <button type="button" class="pc-mobile-action-btn" onclick="abrirModalConfiguracion(${Number(p.id)}, '${escapeAttr(p.descripcion)}')" title="Configurar" aria-label="Configurar producto"><i class="fa-solid fa-gear"></i><small>Config.</small></button>
                <button type="button" class="pc-mobile-action-btn" onclick="abrirModalConfiguracionArmado(${Number(p.id)}, '${escapeAttr(p.descripcion)}')" title="Configurar armado del producto" aria-label="Configurar armado"><i class="fa-solid fa-puzzle-piece"></i><small>Armado</small></button>
                ${p.activo
                    ? `<button type="button" class="pc-mobile-action-btn danger" onclick="eliminarProducto(${Number(p.id)})" title="Desactivar" aria-label="Desactivar producto"><i class="fa-solid fa-trash"></i><small>Desactivar</small></button>`
                    : `<button type="button" class="pc-mobile-action-btn" onclick="reactivarProducto(${Number(p.id)})" title="Reactivar" aria-label="Reactivar producto"><i class="fa-solid fa-rotate-left"></i><small>Reactivar</small></button>`}
            </div>
        </article>`;
    }).join('');
}

function escapeAttr(texto) {
    return String(texto ?? '').replace(/'/g, "\\'").replace(/"/g, '&quot;');
}

// ── Exportar a Excel ─────────────────────────────────────────────────────────
function exportarExcel() {
    if (!productosCache || productosCache.length === 0) {
        Swal.fire('Sin datos', 'No hay productos para exportar. Carga o filtra el listado primero.', 'info');
        return;
    }

    // Se arma la data en el mismo orden/columnas que se ve en la tabla
    const datos = productosCache.map(p => ({
        'Código'            : p.codigo,
        'Descripción'       : p.descripcion,
        'U. Medida'         : p.unidad_venta_codigo ?? '',
        'Cant. Equivale'    : p.cant_equivale ?? '',
        'U. Equivale'       : p.unidad_equivale_codigo ?? '',
        'Stock actual'      : p.stock ?? 0,
        'Stock mínimo'      : p.stock_minimo ?? 0,
        'Stock máximo'      : p.stock_maximo ?? 0,
        'Peso unitario (g)' : p.peso_unitario_g ?? '',
        'Estado'            : p.activo ? 'Activo' : 'Inactivo',
    }));

    const hoja = XLSX.utils.json_to_sheet(datos);

    // Ancho de columnas aproximado según el contenido
    hoja['!cols'] = [
        { wch: 14 }, // Código
        { wch: 40 }, // Descripción
        { wch: 12 }, // U. Medida
        { wch: 14 }, // Cant. Equivale
        { wch: 12 }, // U. Equivale
        { wch: 15 }, // Stock actual
        { wch: 14 }, // Stock mínimo
        { wch: 14 }, // Stock máximo
        { wch: 16 }, // Peso unitario
        { wch: 10 }, // Estado
    ];

    const libro = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(libro, hoja, 'Productos');

    const fecha = fechaLocalISO();
    XLSX.writeFile(libro, `productos_${fecha}.xlsx`);
}

// ── Crear / Editar ───────────────────────────────────────────────────────────
function abrirModalCrear() {
    document.getElementById('formProducto').reset();
    document.getElementById('prod_id').value = '';
    document.getElementById('modalProductoTitulo').textContent = 'Nuevo producto';
    inputEliminarImagenProducto.value = '0';
    mostrarPreviewImagenProducto(null);
    modalProducto.show();
}

async function abrirModalEditar(id) {
    const json = await llamarProductos('OBTENERPRODUCTO', { id });
    if (!json.success) { Swal.fire('Error', json.message, 'error'); return; }

    const p = json.producto;
    document.getElementById('modalProductoTitulo').textContent = 'Editar producto';
    document.getElementById('prod_id').value = p.id;
    document.getElementById('prod_codigo').value = p.codigo ?? '';
    document.getElementById('prod_descripcion').value = p.descripcion ?? '';
    document.getElementById('prod_unidad_venta').value = p.unidad_venta_id ?? '';
    document.getElementById('prod_unidad_equivale').value = p.unidad_equivale_id ?? '';
    document.getElementById('prod_cant_equivale').value = p.cant_equivale ?? '';
    document.getElementById('prod_peso').value = p.peso_unitario_g ?? '';

    inputImagenProducto.value = '';
    inputEliminarImagenProducto.value = '0';
    mostrarPreviewImagenProducto(p.img_ruta || null);

    modalProducto.show();
}

document.getElementById('formProducto').addEventListener('submit', async function (e) {
    e.preventDefault();
    const formData = new FormData(this); // incluye el archivo de "imagen" automáticamente
    await prepararFormDataConDevice(formData, 'GUARDARPRODUCTO'); // agrega accion + device_id + device_nombre + device_modelo

    const resp = await fetch(CONTROLADOR, { method: 'POST', body: formData });
    const json = await resp.json();

    if (json.success) {
        modalProducto.hide();
        Swal.fire('Listo', json.message, 'success');
        cargarProductos();
    } else {
        Swal.fire('Error', json.message, 'error');
    }
});

function abrirModalStockProducto(id) {
    const p = productosCache.find(item => String(item.id) === String(id));
    if (!p) {
        Swal.fire('No se pudo abrir', 'Vuelve a cargar el listado de productos.', 'warning');
        return;
    }
    document.getElementById('stock_producto_id').value = p.id;
    document.getElementById('stock_producto_nombre').textContent = `${p.codigo ?? ''} — ${p.descripcion ?? ''}`;
    document.getElementById('stock_producto_unidad_venta').value = p.unidad_venta_codigo ?? '';
    document.getElementById('stock_producto_unidad').textContent = `(${p.unidad_venta_codigo ?? 'unidad de venta'})`;
    const factorEquivalencia = Number(p.cant_equivale ?? 0);
    const esStockCompuesto = Number.isInteger(factorEquivalencia)
        && factorEquivalencia > 1
        && Number(p.unidad_equivale_id ?? 0) > 0
        && Boolean(p.unidad_equivale_codigo);
    document.getElementById('stock_producto_factor').value = esStockCompuesto ? factorEquivalencia : 0;
    const stock = Number(p.stock ?? 0);
    document.getElementById('stock_producto_saldo_actual').textContent = stock.toFixed(2);
    document.getElementById('stock_producto_unidad_actual').textContent = p.unidad_venta_codigo ?? '';
    const cajaSimple = document.getElementById('stock_actual_simple');
    const cajaCompuesta = document.getElementById('stock_actual_compuesto');
    cajaSimple.hidden = esStockCompuesto;
    cajaCompuesta.hidden = !esStockCompuesto;
    document.getElementById('stock_producto_actual').required = !esStockCompuesto;
    document.getElementById('stock_producto_paquetes').required = false;
    document.getElementById('stock_producto_sueltas').required = false;
    if (esStockCompuesto) {
        document.getElementById('stock_producto_paquetes').value = '';
        document.getElementById('stock_producto_sueltas').value = '';
        document.getElementById('stock_producto_sueltas').max = String(factorEquivalencia - 1);
        document.getElementById('stock_producto_unidad_suelta').textContent = p.unidad_equivale_codigo;
        document.getElementById('stock_producto_conversion').textContent = `1 ${p.unidad_venta_codigo} = ${factorEquivalencia} ${p.unidad_equivale_codigo}`;
        document.getElementById('stock_producto_unidad').textContent = `(${p.unidad_venta_codigo} + ${p.unidad_equivale_codigo})`;
        document.getElementById('stock_producto_preview').textContent = '';
    } else {
        document.getElementById('stock_producto_actual').value = '';
        document.getElementById('stock_producto_preview').textContent = '';
    }
    if (esStockCompuesto) actualizarPreviewStockCompuesto();
    document.getElementById('stock_producto_unidad_minimo').textContent = p.unidad_venta_codigo ? `(${p.unidad_venta_codigo})` : '';
    document.getElementById('stock_producto_unidad_maximo').textContent = p.unidad_venta_codigo ? `(${p.unidad_venta_codigo})` : '';
    document.getElementById('stock_producto_minimo').value = Number(p.stock_minimo ?? 0).toFixed(2);
    document.getElementById('stock_producto_maximo').value = Number(p.stock_maximo ?? 0).toFixed(2);
    modalStockProducto.show();
}

function abrirModalAjusteStockProducto(id) {
    const p = productosCache.find(item => String(item.id) === String(id));
    if (!p) {
        Swal.fire('No se pudo abrir', 'Vuelve a cargar el listado de productos.', 'warning');
        return;
    }
    const stockActual = Number(p.stock ?? 0);
    document.getElementById('ajuste_stock_producto_id').value = p.id;
    document.getElementById('ajuste_stock_producto_nombre').textContent = `${p.codigo ?? ''} — ${p.descripcion ?? ''}`;
    document.getElementById('ajuste_stock_actual').textContent = stockActual.toFixed(2);
    document.getElementById('ajuste_stock_unidad').textContent = p.unidad_venta_codigo ?? '';
    document.getElementById('ajuste_stock_final').value = stockActual.toFixed(2);
    actualizarDiferenciaAjusteStock();
    modalAjusteStockProducto.show();
}

function actualizarDiferenciaAjusteStock() {
    const actual = Number(document.getElementById('ajuste_stock_actual').textContent || 0);
    const final = Number(document.getElementById('ajuste_stock_final').value || 0);
    const diferencia = Math.round((final - actual) * 100) / 100;
    const texto = diferencia > 0
        ? `Se registrará una entrada de ${diferencia.toFixed(2)}.`
        : diferencia < 0
            ? `Se registrará una salida de ${Math.abs(diferencia).toFixed(2)}.`
            : 'El conteo coincide con el stock actual.';
    document.getElementById('ajuste_stock_diferencia').textContent = texto;
}

document.getElementById('ajuste_stock_final').addEventListener('input', actualizarDiferenciaAjusteStock);
document.getElementById('formAjusteStockProducto').addEventListener('submit', async function (e) {
    e.preventDefault();
    const boton = document.getElementById('btnConfirmarAjusteStock');
    boton.disabled = true;
    try {
        const json = await llamarProductos('AJUSTARSTOCKPRODUCTO', {
            producto_id: document.getElementById('ajuste_stock_producto_id').value,
            stock_final: document.getElementById('ajuste_stock_final').value,
        });
        if (!json.success) throw new Error(json.message || 'No se pudo ajustar el stock.');
        modalAjusteStockProducto.hide();
        await Swal.fire('Listo', json.message, 'success');
        await cargarProductos();
    } catch (error) {
        Swal.fire('Error', error.message || 'No se pudo ajustar el stock.', 'error');
    } finally {
        boton.disabled = false;
    }
});

function actualizarPreviewStockCompuesto() {
    const factor = Number(document.getElementById('stock_producto_factor').value);
    if (!factor) return;
    const paquetes = Number(document.getElementById('stock_producto_paquetes').value || 0);
    const sueltas = Number(document.getElementById('stock_producto_sueltas').value || 0);
    const stockVenta = (paquetes + sueltas / factor).toFixed(2);
    const unidadVenta = document.getElementById('stock_producto_unidad_venta').value;
    const unidadSuelta = document.getElementById('stock_producto_unidad_suelta').textContent;
    const stockActual = Number(document.getElementById('stock_producto_saldo_actual').textContent || 0);
    document.getElementById('stock_producto_preview').textContent = `Ingreso: ${paquetes} paquetes + ${sueltas} ${unidadSuelta} = ${stockVenta} ${unidadVenta}. Nuevo stock: ${(stockActual + Number(stockVenta)).toFixed(2)} ${unidadVenta}.`;
}
['stock_producto_paquetes', 'stock_producto_sueltas'].forEach(id => {
    document.getElementById(id).addEventListener('input', actualizarPreviewStockCompuesto);
});

document.getElementById('formStockProducto').addEventListener('submit', async function (e) {
    e.preventDefault();
    const boton = document.getElementById('btnGuardarStockProducto');
    boton.disabled = true;
    try {
        let stockNuevo = document.getElementById('stock_producto_actual').value;
        if (!document.getElementById('stock_actual_compuesto').hidden) {
            const factor = Number(document.getElementById('stock_producto_factor').value);
            const paquetes = Number(document.getElementById('stock_producto_paquetes').value);
            const sueltas = Number(document.getElementById('stock_producto_sueltas').value);
            if (!Number.isInteger(paquetes) || paquetes < 0 || !Number.isInteger(sueltas) || sueltas < 0 || sueltas >= factor) {
                throw new Error(`Ingresa paquetes completos y entre 0 y ${factor - 1} unidades sueltas.`);
            }
            stockNuevo = (paquetes + sueltas / factor).toFixed(2);
        }
        const json = await llamarProductos('AGREGARSTOCKPRODUCTO', {
            producto_id: document.getElementById('stock_producto_id').value,
            cantidad_ingreso: stockNuevo,
            stock_minimo: document.getElementById('stock_producto_minimo').value,
            stock_maximo: document.getElementById('stock_producto_maximo').value,
        });
        if (!json.success) throw new Error(json.message || 'No se pudo agregar stock.');
        modalStockProducto.hide();
        await Swal.fire('Listo', json.message, 'success');
        await cargarProductos();
    } catch (error) {
        Swal.fire('Error', error.message || 'No se pudo actualizar el stock.', 'error');
    } finally {
        boton.disabled = false;
    }
});

// ── Eliminar / Reactivar ─────────────────────────────────────────────────────
function eliminarProducto(id) {
    Swal.fire({
        title: '¿Desactivar producto?',
        text: 'Podrás reactivarlo luego desde el listado de inactivos.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, desactivar',
        cancelButtonText: 'Cancelar'
    }).then(async (result) => {
        if (!result.isConfirmed) return;
        const json = await llamarProductos('ELIMINARPRODUCTO', { id });
        if (json.success) {
            Swal.fire('Listo', json.message, 'success');
            cargarProductos();
        } else {
            Swal.fire('Error', json.message, 'error');
        }
    });
}

function reactivarProducto(id) {
    llamarProductos('REACTIVARPRODUCTO', { id }).then(json => {
        if (json.success) {
            Swal.fire('Listo', json.message, 'success');
            cargarProductos();
        } else {
            Swal.fire('Error', json.message, 'error');
        }
    });
}

// =============================================================================
// CONFIGURACIÓN DE PRODUCTO
// "Se vende por" vive a nivel producto (arriba del todo, fuera de los tabs).
// Cada tab de molde solo trae: necesita ensamblaje, salida en producción,
// salida de merma.
// =============================================================================

/**
 * Abre el modal de configuración: obtiene los moldes asociados a este
 * producto (reutilizando LISTARMOLDESPRODUCTO de clssMoldes.php, filtrado
 * por producto_id), la configuración por molde ya guardada
 * (producto.js_configuracion) y la configuración de venta ya guardada
 * (producto.js_configuracion_venta), y arma un tab por cada molde.
 */
async function abrirModalConfiguracion(productoId, productoDescripcion) {
    const [jsonMoldes, jsonProd, jsonCategorias] = await Promise.all([
        llamarMoldes('LISTARMOLDESPRODUCTO'),
        llamarProductos('OBTENERPRODUCTO', { id: productoId }),
        llamarProductos('LISTARCATEGORIASMATERIAL')
    ]);

    if (!jsonMoldes.success) { Swal.fire('Error', jsonMoldes.message, 'error'); return; }
    if (!jsonProd.success)   { Swal.fire('Error', jsonProd.message, 'error'); return; }
    if (!jsonCategorias.success) { Swal.fire('Error', jsonCategorias.message, 'error'); return; }
    categoriasMaterialConfigCache = jsonCategorias.categorias || [];

    const moldesDelProducto = (jsonMoldes.moldes_producto || [])
        .filter(m => m.producto_id === productoId);

    if (moldesDelProducto.length === 0) {
        Swal.fire('Sin moldes asociados', 'Este producto no tiene ningún molde asociado todavía. Ve al módulo de Moldes y asócialo primero.', 'info');
        return;
    }

    const configActual      = jsonProd.producto.js_configuracion || [];
    const configVentaActual = jsonProd.producto.js_configuracion_empaquetado || {};
    productoPesoUnitarioActual = jsonProd.producto.peso_unitario_g || null; // NUEVO

    document.getElementById('config_producto_id').value = productoId;
    document.getElementById('configProductoTitulo').textContent = `Configuración — ${productoDescripcion}`;

    llenarSelectUnidades('config_se_vende_por', configVentaActual.se_vende_por_unidad_medida_id);
    llenarSelectUnidades('config_salida_empaquetado', configVentaActual.salida_empaquetado_unidad_medida_id);
    llenarSelectUnidades('config_salida_ensamblaje', configVentaActual.salida_ensamblaje_unidad_medida_id);

    // NUEVO: reglas de empaquetado por producto
    document.getElementById('config_modo_distribucion_color').value = configVentaActual.modo_distribucion_color || 'libre';
    document.getElementById('config_granularidad_color').value = configVentaActual.granularidad_color || 1;
    document.getElementById('config_conversion_peso_a_unidad').checked = !!configVentaActual.conversion_peso_a_unidad;
    document.getElementById('config_unidades_por_bolsa').value = configVentaActual.unidades_por_bolsa || 144;
    document.getElementById('config_bolsas_por_paquete').value = configVentaActual.bolsas_por_paquete || 24;
    document.getElementById('config_bolsas_detalle').style.display = configVentaActual.conversion_peso_a_unidad ? '' : 'none';
    document.getElementById('config_requiere_maquina_ensamblaje').checked = !!configVentaActual.requiere_maquina_ensamblaje;
    document.getElementById('config_requiere_maquina_empaquetado').checked = !!configVentaActual.requiere_maquina_empaquetado;
    document.getElementById('config_permitir_colores_mixtos_ensamblaje').checked = !!configVentaActual.permitir_colores_mixtos_ensamblaje;
    actualizarAvisoPesoUnitario();

    construirTabsConfiguracion(moldesDelProducto, configActual);
    toggleSalidaEnsamblajeProducto();
    modalConfigProducto.show();
}

function construirTabsConfiguracion(moldes, configActual) {
    const navTabs    = document.getElementById('configNavTabs');
    const tabContent = document.getElementById('configTabContent');
    navTabs.innerHTML    = '';
    tabContent.innerHTML = '';

    moldes.forEach((m, idx) => {
        const activo = idx === 0;
        const cfg    = configActual.find(c => c.molde_id === m.molde_id) || {};
        const esSi   = cfg.necesita_ensamblaje === 'sí';
        const moldeCompartido = Number(m.cantidad_productos) > 1;
        const opcionesCategoria = categoriasMaterialConfigCache.map(c =>
            `<option value="${c.id}" ${String(c.id) === String(cfg.categoria_material_id ?? '') ? 'selected' : ''}>${escapeHtmlArmado(c.nombre)}</option>`
        ).join('');

        navTabs.insertAdjacentHTML('beforeend', `
            <li class="nav-item" role="presentation">
                <button class="nav-link ${activo ? 'active' : ''}" data-bs-toggle="tab"
                        data-bs-target="#tabMolde${m.molde_id}" type="button">
                    ${m.nombre}
                </button>
            </li>
        `);

        tabContent.insertAdjacentHTML('beforeend', `
            <div class="tab-pane fade config-tab-pane ${activo ? 'show active' : ''}"
                id="tabMolde${m.molde_id}"
                data-molde-id="${m.molde_id}"
                data-molde-nombre="${escapeAttr(m.nombre)}">

                <div class="mb-3">
                    <label class="form-label d-block">Necesita Ensamblaje</label>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="ensamblaje_${m.molde_id}"
                            id="ens_si_${m.molde_id}" value="si" ${esSi ? 'checked' : ''}
                            onchange="toggleSalidaEnsamblajeProducto()">
                        <label class="form-check-label" for="ens_si_${m.molde_id}">Sí</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="ensamblaje_${m.molde_id}"
                            id="ens_no_${m.molde_id}" value="no" ${!esSi ? 'checked' : ''}
                            onchange="toggleSalidaEnsamblajeProducto()">
                        <label class="form-check-label" for="ens_no_${m.molde_id}">No</label>
                    </div>
                </div>

                ${moldeCompartido ? `
                <div class="mb-3 rounded border border-warning-subtle bg-warning-subtle p-3">
                    <label class="form-label">Categoría de material para este producto</label>
                    <select class="form-select" id="sel_categoria_molde_${m.molde_id}">
                        <option value="">Seleccione...</option>${opcionesCategoria}
                    </select>
                    <small class="text-muted">Como este molde fabrica varios productos, la categoría seleccionada identifica cuál producto terminado corresponde. Para enviarlo directo a Empaquetado, cada producto debe tener una categoría distinta configurada.</small>
                </div>` : ''}

                <div class="mb-3">
                    <label class="form-label">Salida en Producción</label>
                    <select class="form-select" id="sel_salidaprod_${m.molde_id}"></select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Salida de Merma</label>
                    <select class="form-select" id="sel_salidamerma_${m.molde_id}"></select>
                </div>

                
            </div>
        `);

        llenarSelectUnidades(`sel_salidaprod_${m.molde_id}`, cfg.salida_produccion_unidad_medida_id);
        llenarSelectUnidades(`sel_salidamerma_${m.molde_id}`, cfg.salida_merma_unidad_medida_id);
    });
}

function llenarSelectUnidades(selectId, unidadIdSeleccionada) {
    const sel = document.getElementById(selectId);
    sel.innerHTML = '<option value="">Seleccione...</option>' +
        unidadesCache.map(u => `<option value="${u.id}" ${String(u.id) === String(unidadIdSeleccionada) ? 'selected' : ''}>${u.codigo} - ${u.nombre}</option>`).join('');
}

function escapeHtmlArmado(valor) {
    return String(valor ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

async function abrirModalConfiguracionArmado(productoId, descripcion) {
    const [jsonMoldes, jsonProducto] = await Promise.all([
        llamarMoldes('LISTARMOLDESPRODUCTO'),
        llamarProductos('OBTENERPRODUCTO', { id: productoId }),
    ]);
    if (!jsonMoldes.success) { Swal.fire('Error', jsonMoldes.message, 'error'); return; }
    if (!jsonProducto.success) { Swal.fire('Error', jsonProducto.message, 'error'); return; }

    moldesDisponiblesArmado = (jsonMoldes.moldes_producto || [])
        .filter(m => String(m.producto_id) === String(productoId));
    const jsonProductos = await llamarProductos('LISTARPRODUCTOS', { estado: 'activo' });
    if (!jsonProductos.success) { Swal.fire('Error', jsonProductos.message, 'error'); return; }
    productosDisponiblesArmado = jsonProductos.productos || [];
    document.getElementById('config_armado_producto_id').value = productoId;
    document.getElementById('configArmadoTitulo').textContent = `Armado — ${descripcion}`;
    const contenedor = document.getElementById('configArmadoFilas');
    contenedor.innerHTML = '';
    contadorFilaArmado = 0;
    const configuracion = jsonProducto.producto.js_configuracion_armado || [];
    if (configuracion.length) configuracion.forEach(fila => agregarFilaConfiguracionArmado(fila));
    actualizarPesoTotalArmado();
    modalConfigArmadoProducto.show();
}

function agregarFilaConfiguracionArmado(config = {}) {
    const id = ++contadorFilaArmado;
    const tipo = config.tipo_componente || (config.producto_id ? 'producto' : 'molde');
    const moldesSeleccion = moldesDisponiblesArmado.map(m =>
        `<option value="${m.molde_id}" ${tipo === 'molde' && String(m.molde_id) === String(config.molde_id ?? '') ? 'selected' : ''}>${escapeHtmlArmado(m.nombre)}</option>`
    ).join('');
    const productosSeleccion = productosDisponiblesArmado.filter(p => String(p.id) !== String(document.getElementById('config_armado_producto_id').value)).map(p =>
        `<option value="${p.id}" ${tipo === 'producto' && String(p.id) === String(config.producto_id ?? '') ? 'selected' : ''}>${escapeHtmlArmado(p.codigo)} - ${escapeHtmlArmado(p.descripcion)}</option>`
    ).join('');
    const unidadesSeleccion = unidadesCache.map(u =>
        `<option value="${u.id}" ${String(u.id) === String(config.unidad_id ?? '') ? 'selected' : ''}>${escapeHtmlArmado(u.codigo)} - ${escapeHtmlArmado(u.nombre)}</option>`
    ).join('');
    const fila = document.createElement('div');
    fila.className = 'config-venta-block';
    fila.dataset.filaArmado = id;
    fila.innerHTML = `
        <div class="d-flex justify-content-between align-items-center mb-2">
            <b>Componente ${id}</b>
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('[data-fila-armado]').remove(); actualizarPesoTotalArmado();" title="Quitar componente"><i class="fa-solid fa-trash"></i></button>
        </div>
        <div class="row g-2">
            <div class="col-md-4"><label class="form-label">Tipo</label><select class="form-select armado-tipo"><option value="molde" ${tipo === 'molde' ? 'selected' : ''}>Molde</option><option value="producto" ${tipo === 'producto' ? 'selected' : ''}>Producto</option></select></div>
            <div class="col-md-8 armado-selector-molde" ${tipo !== 'molde' ? 'hidden' : ''}><label class="form-label">Molde</label><select class="form-select armado-molde"><option value="">Selecciona un molde...</option>${moldesSeleccion}</select></div>
            <div class="col-md-8 armado-selector-producto" ${tipo !== 'producto' ? 'hidden' : ''}><label class="form-label">Producto</label><select class="form-select armado-producto"><option value="">Selecciona un producto...</option>${productosSeleccion}</select></div>
            <div class="col-md-6"><label class="form-label">Unidad de cantidad</label><select class="form-select armado-unidad"><option value="">Selecciona unidad...</option>${unidadesSeleccion}</select></div>
            <div class="col-md-6"><label class="form-label">Cantidad a utilizar</label><input class="form-control armado-cantidad" type="number" min="0.0001" step="0.0001" value="${escapeHtmlArmado(config.cantidad_a_utilizar ?? '')}" placeholder="Ej. 4"></div>
            <div class="col-md-6"><label class="form-label">Peso de cada pieza <span class="text-muted fw-normal">(opcional)</span></label><div class="input-group"><input class="form-control armado-peso" type="number" min="0.0001" step="0.0001" value="${escapeHtmlArmado(config.peso_molde ?? '')}" placeholder="Dejar vacío si se controla por unidades"><select class="form-select armado-unidad-peso" style="max-width:145px"><option value="GRAMOS" ${String(config.unidad_peso_molde || 'GRAMOS').toUpperCase() === 'GRAMOS' ? 'selected' : ''}>Gramos (g)</option><option value="KILOGRAMOS" ${String(config.unidad_peso_molde || '').toUpperCase() === 'KILOGRAMOS' ? 'selected' : ''}>Kilogramos (kg)</option></select></div></div>
            <div class="col-12 small text-muted armado-subtotal"></div>
        </div>`;
    document.getElementById('configArmadoFilas').appendChild(fila);
    fila.querySelector('.armado-tipo').addEventListener('change', e => {
        fila.querySelector('.armado-selector-molde').hidden = e.target.value !== 'molde';
        fila.querySelector('.armado-selector-producto').hidden = e.target.value !== 'producto';
        actualizarPesoTotalArmado();
    });
    fila.querySelectorAll('input,select').forEach(el => el.addEventListener('input', actualizarPesoTotalArmado));
    fila.querySelectorAll('select').forEach(el => el.addEventListener('change', actualizarPesoTotalArmado));
    actualizarPesoTotalArmado();
}

function actualizarPesoTotalArmado() {
    let totalGramos = 0;
    let componentesSinPeso = 0;
    document.querySelectorAll('#configArmadoFilas [data-fila-armado]').forEach(fila => {
        const cantidad = parseFloat(fila.querySelector('.armado-cantidad').value) || 0;
        const pesoTexto = fila.querySelector('.armado-peso').value.trim();
        const peso = parseFloat(pesoTexto) || 0;
        const enKg = fila.querySelector('.armado-unidad-peso').value === 'KILOGRAMOS';
        const subtotal = cantidad * peso * (enKg ? 1000 : 1);
        totalGramos += subtotal;
        if (cantidad && peso) {
            fila.querySelector('.armado-subtotal').textContent = `Peso utilizado por unidad armada: ${subtotal.toLocaleString('es-PE', {maximumFractionDigits: 4})} g`;
        } else if (cantidad && !pesoTexto) {
            componentesSinPeso++;
            fila.querySelector('.armado-subtotal').textContent = 'Componente controlado por cantidad; no se incluye en el peso.';
        } else {
            fila.querySelector('.armado-subtotal').textContent = '';
        }
    });
    document.getElementById('configArmadoPesoTotal').textContent = `${totalGramos.toLocaleString('es-PE', {maximumFractionDigits: 4})} g${totalGramos >= 1000 ? ` (${(totalGramos / 1000).toLocaleString('es-PE', {maximumFractionDigits: 4})} kg)` : ''}${componentesSinPeso ? ` · ${componentesSinPeso} componente(s) por unidades, sin peso` : ''}`;
}

document.getElementById('formConfigArmadoProducto').addEventListener('submit', async function (e) {
    e.preventDefault();
    const filas = [];
    let error = '';
    document.querySelectorAll('#configArmadoFilas [data-fila-armado]').forEach(fila => {
        const tipo = fila.querySelector('.armado-tipo').value;
        const moldeId = tipo === 'molde' ? fila.querySelector('.armado-molde').value : '';
        const productoId = tipo === 'producto' ? fila.querySelector('.armado-producto').value : '';
        const unidadId = fila.querySelector('.armado-unidad').value;
        const cantidadTxt = fila.querySelector('.armado-cantidad').value.trim();
        const pesoTxt = fila.querySelector('.armado-peso').value.trim();
        if (!moldeId && !productoId && !unidadId && !cantidadTxt && !pesoTxt) return;
        if ((!moldeId && !productoId) || !unidadId || !cantidadTxt || Number(cantidadTxt) <= 0 || (pesoTxt && Number(pesoTxt) <= 0)) {
            error = 'Completa el molde o producto, unidad y cantidad. El peso es opcional, pero si lo ingresas debe ser mayor a cero.';
            return;
        }
        const molde = moldesDisponiblesArmado.find(m => String(m.molde_id) === String(moldeId));
        const producto = productosDisponiblesArmado.find(p => String(p.id) === String(productoId));
        const unidad = unidadesCache.find(u => String(u.id) === String(unidadId));
        filas.push({
            tipo_componente: tipo,
            ...(tipo === 'molde' ? {molde_id: Number(moldeId), molde: molde?.nombre || ''} : {producto_id: Number(productoId), producto: producto?.descripcion || ''}),
            unidad_me: unidad?.codigo || '', unidad_id: Number(unidadId),
            cantidad_a_utilizar: Number(cantidadTxt),
            unidad_peso_molde: pesoTxt ? fila.querySelector('.armado-unidad-peso').value : null,
            peso_molde: pesoTxt ? Number(pesoTxt) : null,
        });
    });
    if (error) { Swal.fire('Falta información', error, 'warning'); return; }
    const boton = this.querySelector('button[type="submit"]');
    boton.disabled = true;
    const json = await llamarProductos('GUARDARCONFIGARMADO', {
        producto_id: document.getElementById('config_armado_producto_id').value,
        configuracion_armado: JSON.stringify(filas),
    });
    boton.disabled = false;
    if (!json.success) { Swal.fire('Error', json.message, 'error'); return; }
    modalConfigArmadoProducto.hide();
    Swal.fire('Guardado', json.message, 'success');
});

function toggleSalidaEnsamblajeProducto() {
    const algunSi = [...document.querySelectorAll('#configTabContent .tab-pane')]
        .some(pane => {
            const moldeId = pane.dataset.moldeId;
            return document.getElementById(`ens_si_${moldeId}`)?.checked;
        });
    document.getElementById('bloque_salidaens_producto').style.display = algunSi ? 'block' : 'none';
}

function actualizarAvisoPesoUnitario() {
    const checkbox = document.getElementById('config_conversion_peso_a_unidad');
    const aviso = document.getElementById('avisoPesoUnitarioFaltante');
    aviso.style.display = (checkbox.checked && !productoPesoUnitarioActual) ? 'block' : 'none';
}

document.getElementById('formConfigProducto').addEventListener('submit', async function (e) {
    e.preventDefault();

    const productoId = parseInt(document.getElementById('config_producto_id').value, 10);

    // ── "Se vende por" (a nivel producto) ───────────────────────────────
    const ventaSel = document.getElementById('config_se_vende_por');
    if (!ventaSel.value) {
        Swal.fire('Falta información', 'Selecciona "Se vende por" para el producto.', 'warning');
        return;
    }
    const ventaOpt = ventaSel.selectedOptions[0];
    const configuracionVenta = {
        se_vende_por_unidad_medida_id: parseInt(ventaSel.value, 10),
        se_vende_por: ventaOpt.textContent.split(' - ')[0].trim().toLowerCase(),
    };

    // ── "Salida en Empaquetado" (a nivel producto, siempre obligatoria) ──
    const empaqSel = document.getElementById('config_salida_empaquetado');
    if (!empaqSel.value) {
        Swal.fire('Falta información', 'Selecciona "Salida en Empaquetado" para el producto.', 'warning');
        return;
    }
    const empaqOpt = empaqSel.selectedOptions[0];
    configuracionVenta.salida_empaquetado_unidad_medida_id = parseInt(empaqSel.value, 10);
    configuracionVenta.salida_empaquetado = empaqOpt.textContent.split(' - ')[0].trim().toLowerCase();

    // NUEVO: reglas de empaquetado por producto
    const requiereConversion = document.getElementById('config_conversion_peso_a_unidad').checked;
    if (requiereConversion && !productoPesoUnitarioActual) {
        Swal.fire('Falta información', 'Este producto requiere "Peso unitario (g)" configurado antes de activar la conversión de peso a unidad. Edítalo primero desde el botón "Editar" del producto.', 'warning');
        return;
    }
    configuracionVenta.modo_distribucion_color = document.getElementById('config_modo_distribucion_color').value;
    configuracionVenta.granularidad_color = parseInt(document.getElementById('config_granularidad_color').value, 10);
    configuracionVenta.conversion_peso_a_unidad = requiereConversion;
    if (requiereConversion) {
        const unidadesPorBolsa = parseInt(document.getElementById('config_unidades_por_bolsa').value, 10);
        const bolsasPorPaquete = parseInt(document.getElementById('config_bolsas_por_paquete').value, 10);
        if (!Number.isInteger(unidadesPorBolsa) || unidadesPorBolsa <= 0 || !Number.isInteger(bolsasPorPaquete) || bolsasPorPaquete <= 0) {
            Swal.fire('Falta información', 'Indica cuántas unidades lleva cada bolsa y cuántas bolsas forman un paquete.', 'warning');
            return;
        }
        configuracionVenta.unidades_por_bolsa = unidadesPorBolsa;
        configuracionVenta.bolsas_por_paquete = bolsasPorPaquete;
    }
    configuracionVenta.requiere_maquina_ensamblaje = document.getElementById('config_requiere_maquina_ensamblaje').checked;
    configuracionVenta.requiere_maquina_empaquetado = document.getElementById('config_requiere_maquina_empaquetado').checked;
    configuracionVenta.permitir_colores_mixtos_ensamblaje = document.getElementById('config_permitir_colores_mixtos_ensamblaje').checked;
    // ── Configuración por molde ──────────────────────────────────────────
    const panes = document.querySelectorAll('#configTabContent .tab-pane');
    const configuraciones = [];
    let valido = true;
    let algunMoldeNecesitaEnsamblaje = false;

    panes.forEach(pane => {
        if (!valido) return;

        const moldeId     = parseInt(pane.dataset.moldeId, 10);
        const moldeNombre = pane.dataset.moldeNombre;

        const ensamblaje     = pane.querySelector(`input[name="ensamblaje_${moldeId}"]:checked`)?.value ?? 'no';
        const salidaProdSel  = document.getElementById(`sel_salidaprod_${moldeId}`);
        const salidaMermaSel = document.getElementById(`sel_salidamerma_${moldeId}`);
        const categoriaMoldeSel = document.getElementById(`sel_categoria_molde_${moldeId}`);

        if (!salidaProdSel.value || !salidaMermaSel.value) {
            Swal.fire('Falta información', `Completa todos los campos de configuración para "${moldeNombre}".`, 'warning');
            valido = false;
            return;
        }

        if (ensamblaje === 'si') algunMoldeNecesitaEnsamblaje = true;
        if (categoriaMoldeSel && ensamblaje !== 'si' && !categoriaMoldeSel.value) {
            Swal.fire('Falta información', `Selecciona la categoría de material que identifica a "${moldeNombre}" para este producto.`, 'warning');
            valido = false;
            return;
        }

        const salidaProdOpt  = salidaProdSel.selectedOptions[0];
        const salidaMermaOpt = salidaMermaSel.selectedOptions[0];

        configuraciones.push({
            molde_id: moldeId,
            molde: moldeNombre,
            necesita_ensamblaje: ensamblaje === 'si' ? 'sí' : 'no',
            categoria_material_id: categoriaMoldeSel?.value ? parseInt(categoriaMoldeSel.value, 10) : null,
            salida_produccion_unidad_medida_id: parseInt(salidaProdSel.value, 10),
            salida_produccion: salidaProdOpt.textContent.split(' - ')[0].trim().toLowerCase(),
            salida_merma_unidad_medida_id: parseInt(salidaMermaSel.value, 10),
            salida_merma: salidaMermaOpt.textContent.split(' - ')[0].trim().toLowerCase(),
        });
    });

    if (!valido) return;

    // "Salida en Ensamblaje" es a nivel producto, solo obligatoria si
    // algún molde necesita ensamblaje.
    if (algunMoldeNecesitaEnsamblaje) {
        const ensSel = document.getElementById('config_salida_ensamblaje');
        if (!ensSel.value) {
            Swal.fire('Falta información', 'Selecciona "Salida en Ensamblaje" para el producto.', 'warning');
            return;
        }
        const ensOpt = ensSel.selectedOptions[0];
        configuracionVenta.salida_ensamblaje_unidad_medida_id = parseInt(ensSel.value, 10);
        configuracionVenta.salida_ensamblaje = ensOpt.textContent.split(' - ')[0].trim().toLowerCase();
    }

    const json = await llamarProductos('GUARDARCONFIGPRODUCTO', {
        producto_id: productoId,
        configuraciones: JSON.stringify(configuraciones),
        configuracion_venta: JSON.stringify(configuracionVenta),
    });

    if (json.success) {
        modalConfigProducto.hide();
        Swal.fire('Listo', json.message, 'success');
    } else {
        Swal.fire('Error', json.message, 'error');
    }
});
</script>

<?php require __DIR__ . '/footer.php'; ?>
