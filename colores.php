<?php
$pageTitle    = 'Colores';
$pageSubtitle = 'Colores utilizados en producción';
$activePage   = 'colores';

include("header.php");
?>

<style>
#modalColor .modal-dialog{margin:.75rem auto;max-height:calc(100dvh - 1.5rem)}
#modalColor .modal-content{max-height:calc(100dvh - 1.5rem);overflow:hidden;border:0;border-radius:1rem;box-shadow:0 1rem 3rem #172b4d33}
#modalColor #formColor{display:flex;flex-direction:column;min-height:0;max-height:inherit}
#modalColor .modal-header{flex:0 0 auto;padding:1rem 1.25rem;border-bottom:1px solid #e5eaf1;background:#fff}
#modalColor .modal-body{min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:1.25rem}
#modalColor .modal-footer{position:sticky;bottom:0;z-index:2;flex:0 0 auto;justify-content:flex-end;padding:.85rem 1.25rem calc(.85rem + env(safe-area-inset-bottom));border-top:1px solid #e5eaf1;background:#fff;box-shadow:0 -6px 16px #172b4d0a}
#modalColor .modal-footer .btn{min-width:112px;min-height:42px;font-weight:600}
#colorFormulaLista .color-formula-row{grid-template-columns:minmax(0,1fr) minmax(130px,.45fr) 42px}
.tinte-picker{position:relative}.tinte-picker-trigger{width:100%;min-height:44px;display:flex;align-items:center;justify-content:space-between;gap:10px;text-align:left;background:#fff;border:1px solid #ced4da;border-radius:.5rem;padding:.5rem .75rem;color:#263449}.tinte-picker-trigger:hover,.tinte-picker.open .tinte-picker-trigger{border-color:#86b7fe;box-shadow:0 0 0 .18rem #0d6efd1a}.tinte-picker-placeholder{color:#6c757d}.tinte-picker-popover{position:absolute;z-index:1085;top:calc(100% + 5px);left:0;right:0;background:#fff;border:1px solid #d8e0ec;border-radius:12px;box-shadow:0 14px 34px #172b4d26;padding:10px}.tinte-picker-results{max-height:220px;overflow:auto;margin-top:8px}.tinte-option{width:100%;border:0;background:#fff;border-radius:8px;padding:9px 10px;display:flex;align-items:center;gap:10px;text-align:left;color:#24324a}.tinte-option:hover,.tinte-option:focus{background:#eef4ff;color:#155eef;outline:0}.tinte-option.selected{background:#eaf2ff;font-weight:700}.tinte-option-swatch{width:18px;height:18px;flex:0 0 18px;border:1px solid #d0d5dd;border-radius:50%;background:#f2f4f7}.tinte-option-empty{padding:12px;color:#667085;text-align:center;font-size:.9rem}
@media(max-width:575.98px){#modalColor .modal-dialog{margin:.4rem;max-height:calc(100dvh - .8rem)}#modalColor .modal-content{max-height:calc(100dvh - .8rem);border-radius:.85rem}#modalColor .modal-header{padding:.85rem 1rem}#modalColor .modal-body{padding:1rem}#modalColor .modal-footer{padding:.7rem 1rem calc(.7rem + env(safe-area-inset-bottom));gap:.65rem}#modalColor .modal-footer .btn{flex:1;min-width:0}#colorFormulaLista .color-formula-row{grid-template-columns:minmax(0,1fr) 42px}.color-formula-row>div:first-child{grid-column:1/-1}.color-formula-row .formula-quitar{grid-column:2;grid-row:2;min-height:38px}.color-formula-row>div:nth-child(2){grid-column:1;grid-row:2}.tinte-picker-results{max-height:48vh}}
.tinte-picker-popover.tinte-picker-portal{position:fixed!important;z-index:1090!important;left:0;right:auto;top:0;transform:none;overflow:hidden;max-height:min(70vh,420px);box-shadow:0 14px 34px #172b4d38}
.tinte-picker-popover.tinte-picker-portal .tinte-picker-results{max-height:none;overflow-y:auto}
</style>

<div class="pc-card">
    <div class="pc-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2>Colores</h2>
        <button class="pc-btn pc-btn-primary" onclick="abrirModalCrearColor()">
            <i class="fa-solid fa-plus"></i> Nuevo color
        </button>
    </div>

    <div class="pc-filtros d-flex gap-2 flex-wrap mb-3">
        <br>
        <input type="text" id="fcol_texto" class="form-control" style="max-width:260px"
               placeholder="Buscar por nombre...">
        <select id="fcol_estado" class="form-select" style="max-width:160px">
            <option value="">Todos</option>
            <option value="activa" selected>Activos</option>
            <option value="inactiva">Inactivos</option>
        </select>
    </div>

    <div class="pc-table-wrap pc-table-responsive-cards">
    <table class="pc-table" id="tablaColores">
        <thead>
            <tr>
                <th>Color</th>
                <th>Descripción</th>
                <th>RGB / HEX</th>
                <th>Fórmula de tintes</th>
                <th>Estado</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody id="tbodyColores">
            <tr><td colspan="6" style="text-align:center;">Cargando...</td></tr>
        </tbody>
    </table>
    </div>
</div>

<!-- Modal Crear/Editar -->
<div class="modal fade" id="modalColor" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <form id="formColor">
        <div class="modal-header">
          <h5 class="modal-title" id="modalColorTitulo">Nuevo color</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="id" id="color_id">

          <div class="mb-2">
            <label class="form-label">Nombre *</label>
            <input type="text" class="form-control" name="nombre" id="color_nombre" required>
          </div>

          <div class="mb-2">
            <label class="form-label">Descripción</label>
            <textarea class="form-control" name="descripcion" id="color_descripcion" rows="2"></textarea>
          </div>

          <div class="mb-2">
            <label class="form-label">Color (RGB/HEX)</label>
            <div class="d-flex gap-2 align-items-center">
                <input type="color" class="form-control form-control-color" id="color_picker" value="#000000" title="Elegir color">
                <input type="text" class="form-control" name="rgb" id="color_rgb" placeholder="#000000 o rgb(0,0,0)">
            </div>
          </div>

          <section class="border rounded-3 p-3 mt-3 bg-light" aria-labelledby="tituloFormulaTinte">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
              <div>
                <h6 class="mb-1 fw-bold" id="tituloFormulaTinte"><i class="fa-solid fa-flask me-1"></i> Mezcla para obtener este color</h6>
                <div class="form-text">Agrega cada tinte y la cantidad usada en gramos. Esto guarda la receta de referencia.</div>
              </div>
              <button type="button" class="btn btn-sm btn-outline-primary" id="btnAgregarTinteFormula"><i class="fa-solid fa-plus me-1"></i> Agregar tinte</button>
            </div>
            <div id="colorFormulaVacia" class="small text-muted py-2">Aún no se agregaron tintes.</div>
            <div id="colorFormulaLista" class="d-grid gap-2"></div>
            <div class="d-flex justify-content-end mt-2 fw-semibold small" id="colorFormulaTotal"></div>
          </section>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const CONTROLADOR_COLORES = 'controllers/clssColor.php';
const modalColor = new bootstrap.Modal(document.getElementById('modalColor'));
let tintesColor = [];

document.addEventListener('DOMContentLoaded', () => {
    cargarColores().catch(err => {
        console.error('Error cargando datos iniciales:', err);
        document.getElementById('tbodyColores').innerHTML =
            `<tr><td colspan="5" style="text-align:center;color:red;">Error de conexión con el servidor. Revisa la consola (F12).</td></tr>`;
    });
    cargarTintesColor();

    // ── Búsqueda automática ──────────────────────────────────────────────────
    let debounceTimer = null;
    document.getElementById('fcol_texto').addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(cargarColores, 350);
    });

    document.getElementById('fcol_estado').addEventListener('change', () => {
        cargarColores();
    });

    // Sincroniza el color picker con el campo de texto RGB/HEX
    document.getElementById('color_picker').addEventListener('input', (e) => {
        document.getElementById('color_rgb').value = e.target.value;
    });
    document.getElementById('btnAgregarTinteFormula').addEventListener('click', () => agregarFilaFormulaTinte());
});

// ── Llamadas genéricas ───────────────────────────────────────────────────────
async function llamar(url, accion, params = {}) {
    const body = new URLSearchParams({ accion, ...params });
    const resp = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body
    });
    const texto = await resp.text();
    try {
        return JSON.parse(texto);
    } catch (e) {
        console.error(`Respuesta no es JSON válido para accion=${accion}:`, texto);
        throw new Error(`El servidor no devolvió JSON válido (accion=${accion}). Revisa la consola.`);
    }
}

const llamarColores = (accion, params = {}) => llamar(CONTROLADOR_COLORES, accion, params);

function muestraColor(rgb) {
    const valor = (rgb && rgb.trim() !== '') ? rgb.trim() : '#e9ecef';
    return `<span style="display:inline-block;width:24px;height:24px;border-radius:4px;border:1px solid #ccc;background:${valor}" title="${valor}"></span>`;
}

function escaparColorHtml(valor) {
    return String(valor ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

async function cargarTintesColor() {
    const json = await llamarColores('LISTARTINTES');
    if (!json.success) throw new Error(json.message || 'No se pudieron cargar los tintes.');
    tintesColor = json.tintes || [];
}

function leerFormulaColor(valor) {
    try { const parsed = typeof valor === 'string' ? JSON.parse(valor) : valor; return Array.isArray(parsed) ? parsed : []; }
    catch { return []; }
}

function agregarFilaFormulaTinte(item = {}) {
    const cont = document.getElementById('colorFormulaLista');
    const row = document.createElement('div');
    row.className = 'color-formula-row d-grid gap-2 align-items-end';
    const seleccionado = tintesColor.find(t => Number(t.id) === Number(item.material_id));
    const nombreInicial = seleccionado?.nombre || item.tinte || '';
    row.dataset.tinteSnapshot = item.tinte || '';
    row.innerHTML = `<div><label class="form-label small mb-1">Tinte</label><div class="tinte-picker"><input type="hidden" class="formula-tinte" value="${Number(item.material_id) > 0 ? Number(item.material_id) : ''}"><button type="button" class="tinte-picker-trigger" aria-haspopup="listbox" aria-expanded="false"><span class="tinte-picker-label ${nombreInicial ? '' : 'tinte-picker-placeholder'}">${escaparColorHtml(nombreInicial || 'Busca y selecciona un tinte')}</span><i class="fa-solid fa-chevron-down small text-muted"></i></button><div class="tinte-picker-popover d-none"><input type="search" class="form-control tinte-picker-search" placeholder="Escribe para filtrar tintes..." autocomplete="off"><div class="tinte-picker-results" role="listbox"></div></div></div></div><div><label class="form-label small mb-1">Cantidad (g)</label><input class="form-control formula-cantidad" type="number" inputmode="decimal" min="0.0001" step="0.0001" value="${Number(item.cantidad) > 0 ? Number(item.cantidad) : ''}" placeholder="Ej. 30" required></div><button type="button" class="btn btn-outline-danger formula-quitar" aria-label="Quitar tinte" title="Quitar tinte"><i class="fa-solid fa-trash"></i></button>`;
    const picker = row.querySelector('.tinte-picker');
    const popover = picker.querySelector('.tinte-picker-popover');
    const trigger = picker.querySelector('.tinte-picker-trigger');
    const listaOpciones = popover.querySelector('.tinte-picker-results');
    const buscadorTinte = popover.querySelector('.tinte-picker-search');
    const posicionarPopover = () => {
        const rect = trigger.getBoundingClientRect();
        const footer = document.querySelector('#modalColor .modal-footer');
        const header = document.querySelector('#modalColor .modal-header');
        const limiteAbajo = Math.min(window.innerHeight - 12, footer?.getBoundingClientRect().top - 8 || window.innerHeight - 12);
        const limiteArriba = Math.max(12, header?.getBoundingClientRect().bottom + 8 || 12);
        const espacioAbajo = Math.max(0, limiteAbajo - rect.bottom - 6);
        const espacioArriba = Math.max(0, rect.top - limiteArriba - 6);
        const abrirArriba = espacioAbajo < 190 && espacioArriba > espacioAbajo;
        const alto = Math.max(120, Math.min(380, (abrirArriba ? espacioArriba : espacioAbajo) - 4, window.innerHeight * .7));
        const ancho = Math.min(Math.max(rect.width, 300), window.innerWidth - 24);
        const izquierda = Math.max(12, Math.min(rect.left, window.innerWidth - ancho - 12));
        popover.style.left = `${izquierda}px`;
        popover.style.width = `${ancho}px`;
        popover.style.maxHeight = `${alto}px`;
        popover.style.top = `${abrirArriba ? Math.max(limiteArriba, rect.top - alto - 6) : Math.min(limiteAbajo - alto, rect.bottom + 6)}px`;
        listaOpciones.style.maxHeight = `${Math.max(60, alto - 58)}px`;
    };
    picker._cerrarTintePicker = () => {
        picker.classList.remove('open');
        trigger.setAttribute('aria-expanded', 'false');
        popover.classList.add('d-none');
        popover.classList.remove('tinte-picker-portal');
        popover.removeAttribute('style');
        listaOpciones.removeAttribute('style');
        picker.appendChild(popover);
    };
    const renderOpciones = texto => {
        const q = texto.trim().toLocaleLowerCase('es');
        const resultados = tintesColor.filter(t => String(t.nombre).toLocaleLowerCase('es').includes(q));
        const lista = listaOpciones;
        lista.innerHTML = resultados.length ? resultados.map(t => {
            const swatch = /^#[0-9a-f]{6}$/i.test(String(t.rgb || '')) ? t.rgb : '#f2f4f7';
            return `<button type="button" class="tinte-option ${Number(t.id) === Number(item.material_id) ? 'selected' : ''}" role="option" aria-selected="${Number(t.id) === Number(item.material_id)}" data-id="${Number(t.id)}"><span class="tinte-option-swatch" style="background:${swatch}"></span><span>${escaparColorHtml(t.nombre)}</span></button>`;
        }).join('') : '<div class="tinte-option-empty">No hay tintes con ese nombre.</div>';
        lista.querySelectorAll('.tinte-option').forEach(option => option.addEventListener('click', () => {
            const tinte = tintesColor.find(t => Number(t.id) === Number(option.dataset.id));
            if (!tinte) return;
            row.querySelector('.formula-tinte').value = String(tinte.id);
            const label = picker.querySelector('.tinte-picker-label');
            label.textContent = tinte.nombre;
            label.classList.remove('tinte-picker-placeholder');
            picker._cerrarTintePicker();
            actualizarResumenFormulaTinte();
        }));
    };
    renderOpciones('');
    picker.querySelector('.tinte-picker-trigger').addEventListener('click', () => {
        document.querySelectorAll('.tinte-picker.open').forEach(other => { if (other !== picker) other._cerrarTintePicker?.(); });
        const abrir = popover.classList.contains('d-none');
        picker.classList.toggle('open', abrir);
        if (!abrir) { picker._cerrarTintePicker(); return; }
        popover.classList.remove('d-none');
        popover.classList.add('tinte-picker-portal');
        document.body.appendChild(popover);
        posicionarPopover();
        trigger.setAttribute('aria-expanded', 'true');
        buscadorTinte.value = ''; renderOpciones(''); buscadorTinte.focus();
    });
    buscadorTinte.addEventListener('input', event => renderOpciones(event.target.value));
    row.querySelector('.formula-quitar').addEventListener('click', () => { row.remove(); actualizarResumenFormulaTinte(); });
    row.querySelector('.formula-cantidad').addEventListener('input', actualizarResumenFormulaTinte);
    cont.appendChild(row);
    document.getElementById('colorFormulaVacia').classList.add('d-none');
    actualizarResumenFormulaTinte();
}

document.addEventListener('click', event => {
    if (event.target.closest('.tinte-picker, .tinte-picker-popover')) return;
    document.querySelectorAll('.tinte-picker.open').forEach(picker => {
        picker._cerrarTintePicker?.();
    });
});

function actualizarResumenFormulaTinte() {
    const rows = [...document.querySelectorAll('#colorFormulaLista .color-formula-row')];
    document.getElementById('colorFormulaVacia').classList.toggle('d-none', rows.length > 0);
    const total = rows.reduce((sum, row) => sum + (Number(row.querySelector('.formula-cantidad').value) || 0), 0);
    document.getElementById('colorFormulaTotal').textContent = rows.length ? `Total de mezcla: ${total.toLocaleString('es-PE', {maximumFractionDigits:4})} g` : '';
}

function obtenerFormulaColor() {
    return [...document.querySelectorAll('#colorFormulaLista .color-formula-row')].map(row => {
        const materialId = Number(row.querySelector('.formula-tinte').value);
        const tinte = tintesColor.find(t => Number(t.id) === materialId);
        return { material_id: materialId, tinte: tinte?.nombre || row.dataset.tinteSnapshot || '', cantidad: Number(row.querySelector('.formula-cantidad').value) };
    });
}

// ── Listado ──────────────────────────────────────────────────────────────────
async function cargarColores() {
    const texto  = document.getElementById('fcol_texto').value.trim();
    const estado = document.getElementById('fcol_estado').value;

    const json = await llamarColores('LISTARCOLORES', { texto, estado });
    const tbody = document.getElementById('tbodyColores');

    if (!json.success) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;">${json.message}</td></tr>`;
        return;
    }

    const colores = json.colores || [];
    if (colores.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;">No hay colores registrados.</td></tr>';
        return;
    }

    tbody.innerHTML = colores.map(c => `
    <tr id="fila-color-${c.id}">
        <td data-label="Color">
            <div style="display:flex;align-items:center;gap:8px;">
                ${muestraColor(c.rgb)}
                <span>${c.nombre}</span>
            </div>
        </td>
        <td data-label="Descripción">${c.descripcion ?? '-'}</td>
        <td data-label="RGB / HEX">${c.rgb ?? '-'}</td>
        <td data-label="Fórmula de tintes">${leerFormulaColor(c.js_formula_tinte).length ? leerFormulaColor(c.js_formula_tinte).map(x => `${escaparColorHtml(x.tinte || 'Tinte')} · ${Number(x.cantidad || 0).toLocaleString('es-PE',{maximumFractionDigits:4})} g`).join('<br>') : '<span class="text-muted">Sin fórmula</span>'}</td>
        <td data-label="Estado">${!c.deleted_at
            ? '<span class="badge bg-success">Activo</span>'
            : '<span class="badge bg-secondary">Inactivo</span>'}
        </td>
        <td data-label="Acciones" class="pc-td-acciones">
            <button class="pc-icon-btn" onclick="abrirModalEditarColor(${c.id})" title="Editar">
                <i class="fa-solid fa-pen"></i>
            </button>
            ${!c.deleted_at
                ? `<button class="pc-icon-btn" onclick="eliminarColor(${c.id})" title="Desactivar">
                       <i class="fa-solid fa-trash"></i></button>`
                : `<button class="pc-icon-btn" onclick="reactivarColor(${c.id})" title="Reactivar">
                       <i class="fa-solid fa-rotate-left"></i></button>`
            }
        </td>
    </tr>
`).join('');
}

// ── Crear / Editar ───────────────────────────────────────────────────────────
async function abrirModalCrearColor() {
    try { if (!tintesColor.length) await cargarTintesColor(); }
    catch (error) { Swal.fire('No se pudieron cargar los tintes', error.message, 'error'); return; }
    document.getElementById('formColor').reset();
    document.getElementById('color_id').value = '';
    document.getElementById('color_picker').value = '#000000';
    document.getElementById('colorFormulaLista').innerHTML = '';
    actualizarResumenFormulaTinte();
    document.getElementById('modalColorTitulo').textContent = 'Nuevo color';
    modalColor.show();
}

async function abrirModalEditarColor(id) {
    if (!tintesColor.length) await cargarTintesColor();
    const json = await llamarColores('OBTENERCOLOR', { id });
    if (!json.success) { Swal.fire('Error', json.message, 'error'); return; }

    const c = json.color;
    document.getElementById('modalColorTitulo').textContent = 'Editar color';
    document.getElementById('color_id').value = c.id;
    document.getElementById('color_nombre').value = c.nombre ?? '';
    document.getElementById('color_descripcion').value = c.descripcion ?? '';
    document.getElementById('color_rgb').value = c.rgb ?? '';
    document.getElementById('color_picker').value = /^#[0-9a-fA-F]{6}$/.test(c.rgb) ? c.rgb : '#000000';
    document.getElementById('colorFormulaLista').innerHTML = '';
    leerFormulaColor(c.js_formula_tinte).forEach(item => agregarFilaFormulaTinte(item));
    actualizarResumenFormulaTinte();

    modalColor.show();
}

document.getElementById('formColor').addEventListener('submit', async function (e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append('accion', 'GUARDARCOLOR');
    formData.set('js_formula_tinte', JSON.stringify(obtenerFormulaColor()));

    const resp = await fetch(CONTROLADOR_COLORES, { method: 'POST', body: formData });
    const json = await resp.json();

    if (json.success) {
        modalColor.hide();
        Swal.fire('Listo', json.message, 'success');
        cargarColores();
    } else {
        Swal.fire('Error', json.message, 'error');
    }
});

// ── Eliminar / Reactivar ─────────────────────────────────────────────────────
function eliminarColor(id) {
    Swal.fire({
        title: '¿Desactivar color?',
        text: 'Podrás reactivarlo luego desde el listado de inactivos.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, desactivar',
        cancelButtonText: 'Cancelar'
    }).then(async (result) => {
        if (!result.isConfirmed) return;
        const json = await llamarColores('ELIMINARCOLOR', { id });
        if (json.success) {
            Swal.fire('Listo', json.message, 'success');
            cargarColores();
        } else {
            Swal.fire('Error', json.message, 'error');
        }
    });
}

function reactivarColor(id) {
    llamarColores('REACTIVARCOLOR', { id }).then(json => {
        if (json.success) {
            Swal.fire('Listo', json.message, 'success');
            cargarColores();
        } else {
            Swal.fire('Error', json.message, 'error');
        }
    });
}
</script>

<?php require __DIR__ . '/footer.php'; ?>
