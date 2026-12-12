<?php
require_once __DIR__ . '/controllers/clssVerificarSession.php';
$usuarioFichaWeb = exigirSesion();
if (!usuarioTieneRol($usuarioFichaWeb, 'administrador')) {
    http_response_code(403);
    exit('Solo administración puede editar las fichas de productos.');
}
$pageTitle = 'Fichas para la web';
$pageSubtitle = 'Administra imágenes, colores y características del catálogo público.';
$activePage = 'fichas_productos';
include 'header.php';
?>

<style>
.fw-layout{display:grid;grid-template-columns:minmax(250px,320px) minmax(0,1fr);gap:18px;align-items:start}
.fw-panel{background:#fff;border:1px solid #e5eaf1;border-radius:16px;box-shadow:0 5px 18px rgba(16,24,40,.05);overflow:hidden}
.fw-panel-head{padding:17px 18px;border-bottom:1px solid #edf0f5;background:#fbfcfe}
.fw-panel-head h2{font-size:1.06rem;font-weight:750;color:#172b4d;margin:0}
.fw-panel-body{padding:18px}
.fw-product-list{display:grid;gap:8px;max-height:68vh;overflow:auto;padding:10px}
.fw-product-item{display:flex;align-items:center;gap:11px;width:100%;text-align:left;padding:10px;border:1px solid #edf0f5;border-radius:12px;background:#fff;color:#24334b;transition:.15s}
.fw-product-item:hover,.fw-product-item.active{border-color:#8db5ff;background:#f0f6ff}
.fw-product-item img,.fw-product-placeholder{width:52px;height:52px;flex:0 0 52px;border-radius:10px;object-fit:cover;background:#f2f4f7;color:#98a2b3;display:grid;place-items:center}
.fw-product-copy{min-width:0}.fw-product-copy strong,.fw-product-copy small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.fw-product-copy strong{font-size:.88rem}.fw-product-copy small{color:#667085;margin-top:3px}
.fw-empty{padding:48px 20px;text-align:center;color:#7b8794}.fw-empty i{font-size:2.2rem;color:#a7b5c8;margin-bottom:12px}
.fw-selected-head{display:flex;align-items:center;gap:14px;margin-bottom:18px}.fw-selected-head img,.fw-selected-head .fw-product-placeholder{width:68px;height:68px;flex-basis:68px;border-radius:14px;object-fit:cover}.fw-selected-head h2{font-size:1.25rem;font-weight:800;color:#172b4d;margin:0}.fw-selected-head p{color:#667085;margin:4px 0 0}
.fw-section{padding:17px;border:1px solid #e7ecf3;border-radius:14px;background:#fff;margin-top:14px}.fw-section-title{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:12px}.fw-section-title h3{font-size:1rem;font-weight:750;color:#24334b;margin:0}.fw-section-title p{font-size:.83rem;color:#667085;margin:5px 0 0}
.fw-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(135px,1fr));gap:11px}.fw-image-card{position:relative;border:2px solid #e4e9f0;border-radius:12px;padding:7px;background:#fff;cursor:pointer}.fw-image-card.primary{border-color:#1769e0;box-shadow:0 0 0 3px #e8f1ff}.fw-image-card img{display:block;width:100%;height:115px;object-fit:cover;border-radius:8px;background:#f2f4f7}.fw-image-card label{display:flex;align-items:center;gap:6px;margin:7px 2px 1px;font-size:.76rem;color:#475467;cursor:pointer}.fw-image-card .fw-remove-image{position:absolute;top:12px;right:12px;width:29px;height:29px;border:0;border-radius:50%;background:#fff;color:#b42318;box-shadow:0 2px 8px #0002}.fw-drop{border:1px dashed #9db7d7;border-radius:12px;background:#f8fbff;min-height:96px;display:grid;place-items:center;text-align:center;padding:15px;color:#52657e;cursor:pointer}.fw-drop:hover{background:#eff6ff;border-color:#1769e0}.fw-drop i{font-size:1.35rem;color:#1769e0;margin-bottom:4px}
.fw-colors{display:grid;grid-template-columns:repeat(auto-fill,minmax(145px,1fr));gap:9px}.fw-color{display:flex;align-items:center;gap:9px;min-height:48px;border:1px solid #e5eaf1;border-radius:11px;padding:8px 10px;cursor:pointer}.fw-color:has(input:checked){background:#eff6ff;border-color:#82afff}.fw-color input{accent-color:#1769e0}.fw-swatch{width:25px;height:25px;border:1px solid #d0d5dd;border-radius:50%;flex:0 0 25px}.fw-color span:last-child{font-size:.84rem;font-weight:650;overflow-wrap:anywhere}
.fw-char-list{display:grid;gap:8px}.fw-char-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) 42px;gap:8px}.fw-char-row .form-control{min-width:0}.fw-empty-note{padding:14px;border-radius:10px;background:#f8fafc;color:#7b8794;font-size:.88rem;text-align:center}
.fw-featured-card{display:flex;align-items:center;justify-content:space-between;gap:12px;background:linear-gradient(110deg,#fff9e8,#fff);border:1px solid #f5df9e;border-radius:13px;padding:14px 16px}
.fw-featured-copy strong{display:block;color:#563b00}.fw-featured-copy small{display:block;color:#7b6a47;margin-top:3px}
.fw-featured-card .form-check-input{width:2.7rem;height:1.45rem;cursor:pointer}
.fw-featured-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border-radius:99px;background:#fff3c4;color:#795600;font-size:.7rem;font-weight:750}
.fw-actions{position:sticky;bottom:0;z-index:2;padding:13px 18px;background:rgba(255,255,255,.96);border-top:1px solid #e8edf4;display:flex;justify-content:flex-end;gap:9px;backdrop-filter:blur(8px)}
#fwFooter[hidden]{display:none!important}
@media(max-width:900px){.fw-layout{grid-template-columns:1fr}.fw-product-list{display:flex;max-height:none;overflow-x:auto}.fw-product-item{min-width:240px;max-width:280px}.fw-product-list-wrap .fw-panel-body{padding:8px}}
@media(max-width:575px){.fw-panel-body{padding:12px}.fw-section{padding:12px}.fw-section-title{align-items:stretch;flex-direction:column}.fw-section-title .btn{width:100%}.fw-char-row{grid-template-columns:minmax(0,1fr) 42px}.fw-char-row .fw-char-value{grid-column:1;grid-row:2}.fw-char-row .fw-char-remove{grid-column:2;grid-row:1 / span 2}.fw-gallery{grid-template-columns:repeat(2,minmax(0,1fr))}.fw-actions{display:grid;grid-template-columns:1fr}.fw-selected-head h2{font-size:1.05rem}}
</style>

<div class="fw-layout">
  <section class="fw-panel fw-product-list-wrap">
    <div class="fw-panel-head"><h2><i class="fa-solid fa-boxes-stacked me-2"></i>Productos</h2></div>
    <div class="fw-panel-body">
      <input id="fwBuscar" type="search" class="form-control" placeholder="Buscar producto..." autocomplete="off">
    </div>
    <div id="fwProductos" class="fw-product-list"><div class="fw-empty">Cargando productos…</div></div>
  </section>

  <section class="fw-panel">
    <div class="fw-panel-head"><h2><i class="fa-solid fa-wand-magic-sparkles me-2"></i>Ficha comercial</h2></div>
    <div id="fwEditor" class="fw-panel-body">
      <div class="fw-empty"><i class="fa-regular fa-hand-pointer d-block"></i>Selecciona un producto para editar lo que se mostrará en su ficha web.</div>
    </div>
    <div id="fwFooter" class="fw-actions" hidden>
      <button class="btn btn-primary" id="fwGuardar"><i class="fa-solid fa-floppy-disk me-2"></i>Guardar ficha</button>
    </div>
  </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/js/device-tracking.js"></script>
<script src="assets/js/app-common.js"></script>
<script>
const FW_API = 'controllers/clssProductos.php';
let fwProductos = [];
let fwColores = [];
let fwProductoActual = null;
let fwImagenes = [];
let fwArchivos = [];
let fwCaracteristicas = [];
let fwPrincipalToken = '';

async function fwLlamar(accion, params = {}) {
  const result = await llamar(FW_API, accion, params);
  if (!result.success) throw new Error(result.message || 'No se pudo completar la solicitud.');
  return result;
}
function fwEsc(texto) { const el=document.createElement('span'); el.textContent=String(texto??''); return el.innerHTML; }
function fwNormFicha(valor) {
  if (typeof valor === 'string') { try { valor=JSON.parse(valor); } catch (_) { valor=[]; } }
  if (Array.isArray(valor)) return {imagenes:[],colores:[],caracteristicas:valor,destacado:false};
  return {imagenes:Array.isArray(valor?.imagenes)?valor.imagenes:[],colores:Array.isArray(valor?.colores)?valor.colores:[],caracteristicas:Array.isArray(valor?.caracteristicas)?valor.caracteristicas:[],destacado:!!valor?.destacado};
}
function fwFoto(url, cls='') { return url ? `<img class="${cls}" src="${fwEsc(url)}" alt="">` : `<span class="fw-product-placeholder ${cls}"><i class="fa-regular fa-image"></i></span>`; }

async function fwCargarProductos() {
  const cont=document.getElementById('fwProductos');
  try {
    const json=await fwLlamar('LISTARFICHASWEB'); fwProductos=json.productos||[];
    fwFiltrarProductos();
  } catch(e) { cont.innerHTML=`<div class="fw-empty text-danger">${fwEsc(e.message)}</div>`; }
}
function fwFiltrarProductos() {
  const q=document.getElementById('fwBuscar').value.trim().toLocaleLowerCase();
  const items=fwProductos.filter(p=>`${p.codigo} ${p.descripcion}`.toLocaleLowerCase().includes(q));
  document.getElementById('fwProductos').innerHTML=items.length ? items.map(p=>`
    <button type="button" class="fw-product-item ${fwProductoActual?.id==p.id?'active':''}" onclick="fwAbrirProducto(${Number(p.id)})">
      ${fwFoto(p.img_ruta)}<span class="fw-product-copy"><strong>${fwEsc(p.codigo)} ${p.js_caracteristicas?.destacado?'<span class="fw-featured-badge"><i class="fa-solid fa-star"></i> Destacado</span>':''}</strong><small>${fwEsc(p.descripcion)}</small></span>
    </button>`).join('') : '<div class="fw-empty">No hay productos que coincidan.</div>';
}
document.getElementById('fwBuscar').addEventListener('input',fwFiltrarProductos);

async function fwAbrirProducto(id) {
  try {
    const json=await fwLlamar('OBTENEFICHAWEB',{id});
    fwProductoActual=json.producto; fwColores=json.colores||[];
    const ficha=fwNormFicha(json.producto.js_caracteristicas);
    fwImagenes=ficha.imagenes.map(im=>({url:im.url,source:'saved'})).filter(im=>im.url);
    if(json.producto.img_ruta&&!fwImagenes.some(im=>im.url===json.producto.img_ruta)) fwImagenes.unshift({url:json.producto.img_ruta,source:'saved'});
    if(json.producto.img_ruta) fwImagenes.sort((a,b)=>(a.url===json.producto.img_ruta?-1:0)-(b.url===json.producto.img_ruta?-1:0));
    fwPrincipalToken=json.producto.img_ruta||fwImagenes[0]?.url||'';
    fwArchivos=[]; fwCaracteristicas=ficha.caracteristicas.map(x=>({nombre:x.nombre??'',valor:x.valor??''}));
    fwRenderEditor(ficha.colores.map(c=>Number(c.color_id)));
    fwFiltrarProductos();
  } catch(e) { Swal.fire('No se pudo cargar la ficha',e.message,'error'); }
}

function fwRenderEditor(colorIds=[]) {
  const p=fwProductoActual;
  document.getElementById('fwEditor').innerHTML=`
    <div class="fw-selected-head">${fwFoto(p.img_ruta)}<div><h2>${fwEsc(p.codigo)} · ${fwEsc(p.descripcion)}</h2><p>Estas imágenes, colores y datos describirán el producto en el catálogo.</p></div></div>
    <section class="fw-section fw-featured-card">
      <div class="fw-featured-copy"><strong><i class="fa-solid fa-star me-1"></i>Producto destacado</strong><small>Señala si quieres darle más visibilidad en el catálogo.</small></div>
      <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="fwDestacado" ${p.js_caracteristicas?.destacado?'checked':''} aria-label="Producto destacado"></div>
    </section>
    <section class="fw-section">
      <div class="fw-section-title"><div><h3><i class="fa-regular fa-images me-2"></i>Fotos del producto</h3><p>Elige una imagen principal y agrega fotos adicionales. Máximo 12 imágenes, 5 MB cada una.</p></div>
        <label class="btn btn-outline-primary mb-0" for="fwArchivos"><i class="fa-solid fa-camera me-2"></i>Agregar fotos</label></div>
      <input id="fwArchivos" class="d-none" type="file" accept="image/jpeg,image/png,image/webp" multiple>
      <div id="fwGaleria" class="fw-gallery"></div>
    </section>
    <section class="fw-section"><div class="fw-section-title"><div><h3><i class="fa-solid fa-palette me-2"></i>Colores disponibles</h3><p>Selecciona los colores en los que se ofrece este producto.</p></div></div>
      <div class="fw-colors">${fwColores.length?fwColores.map(c=>`<label class="fw-color"><input class="fw-color-check" type="checkbox" value="${Number(c.id)}" ${colorIds.includes(Number(c.id))?'checked':''}><span class="fw-swatch" style="background:${/^#[0-9a-f]{6}$/i.test(c.rgb||'')?c.rgb:'#f1f2f4'}"></span><span>${fwEsc(c.nombre)}</span></label>`).join(''):'<div class="fw-empty-note">No hay colores activos en el catálogo.</div>'}</div>
    </section>
    <section class="fw-section"><div class="fw-section-title"><div><h3><i class="fa-solid fa-list-check me-2"></i>Características</h3><p>Por ejemplo: alto · 23 cm, diámetro · 17 cm, capacidad · 5 litros. “Colores” se guarda como “Gama de colores”.</p></div><button type="button" class="btn btn-outline-primary" onclick="fwAgregarCaracteristica()"><i class="fa-solid fa-plus me-1"></i>Agregar característica</button></div>
      <div id="fwCaracteristicas" class="fw-char-list"></div><div id="fwSinCaracteristicas" class="fw-empty-note" hidden>Aún no se agregaron características.</div>
    </section>`;
  document.getElementById('fwFooter').hidden=false;
  document.getElementById('fwArchivos').addEventListener('change',fwAgregarArchivos);
  fwRenderGaleria(); fwRenderCaracteristicas();
}

function fwRenderGaleria() {
  const target=document.getElementById('fwGaleria'); if(!target)return;
  const actuales=fwImagenes.map(im=>({token:im.url,url:im.url,source:'saved',principal:im.url===fwPrincipalToken}));
  const nuevos=fwArchivos.map((file,i)=>({token:`new:${i}`,url:URL.createObjectURL(file),source:'new',principal:`new:${i}`===fwPrincipalToken}));
  const images=[...actuales,...nuevos];
  target.innerHTML=images.length?images.map(im=>`<div class="fw-image-card ${im.principal?'primary':''}">
    <img src="${im.url}" alt="Foto del producto"><label><input type="radio" name="fwPrincipal" value="${fwEsc(im.token)}" ${im.principal?'checked':''}>Imagen principal</label>
    <button type="button" class="fw-remove-image" aria-label="Quitar imagen" onclick="fwQuitarImagen('${fwEsc(im.token)}')"><i class="fa-solid fa-xmark"></i></button>
  </div>`).join(''):'<div class="fw-drop" onclick="document.getElementById(\'fwArchivos\').click()"><div><i class="fa-solid fa-cloud-arrow-up d-block"></i>Sube fotos del producto</div></div>';
  target.querySelectorAll('input[name="fwPrincipal"]').forEach(r=>r.addEventListener('change',()=>{fwPrincipalToken=r.value;fwRenderGaleria();}));
}
function fwAgregarArchivos(e) {
  const nuevos=[...e.target.files];
  if(fwImagenes.length+fwArchivos.length+nuevos.length>12){Swal.fire('Límite de imágenes','Cada producto admite hasta 12 fotos.','warning');e.target.value='';return;}
  const validos=nuevos.filter(f=>f.size<=5*1024*1024&&['image/jpeg','image/png','image/webp'].includes(f.type));
  if(validos.length!==nuevos.length)Swal.fire('Revisa las fotos','Solo se admiten JPG, PNG o WEBP de hasta 5 MB.','warning');
  const sinFotos=fwImagenes.length===0&&fwArchivos.length===0;
  fwArchivos.push(...validos);if(sinFotos&&validos.length)fwPrincipalToken=`new:${fwArchivos.length-validos.length}`;fwRenderGaleria();e.target.value='';
}
function fwQuitarImagen(url) {
  if(url.startsWith('new:')) {
    const quitado=Number(url.slice(4));
    fwArchivos.splice(quitado,1);
    if(fwPrincipalToken===url)fwPrincipalToken=fwImagenes[0]?.url||(fwArchivos.length?'new:0':'');
    else if(fwPrincipalToken.startsWith('new:')&&Number(fwPrincipalToken.slice(4))>quitado)fwPrincipalToken=`new:${Number(fwPrincipalToken.slice(4))-1}`;
  } else {
    fwImagenes=fwImagenes.filter(im=>im.url!==url);
    if(fwPrincipalToken===url)fwPrincipalToken=fwImagenes[0]?.url||(fwArchivos.length?'new:0':'');
  }
  fwRenderGaleria();
}

function fwRenderCaracteristicas() {
  const target=document.getElementById('fwCaracteristicas');if(!target)return;
  target.innerHTML=fwCaracteristicas.map((item,i)=>`<div class="fw-char-row">
    <input class="form-control" maxlength="80" placeholder="Nombre (ej. Alto)" value="${fwEsc(item.nombre)}" oninput="fwCaracteristicas[${i}].nombre=this.value">
    <input class="form-control fw-char-value" maxlength="120" placeholder="Valor (ej. 23 cm)" value="${fwEsc(item.valor)}" oninput="fwCaracteristicas[${i}].valor=this.value">
    <button type="button" class="btn btn-outline-danger fw-char-remove" title="Quitar" onclick="fwQuitarCaracteristica(${i})"><i class="fa-solid fa-trash"></i></button>
  </div>`).join('');
  document.getElementById('fwSinCaracteristicas').hidden=fwCaracteristicas.length>0;
}
function fwAgregarCaracteristica(){fwCaracteristicas.push({nombre:'',valor:''});fwRenderCaracteristicas();document.querySelector('#fwCaracteristicas .fw-char-row:last-child input')?.focus();}
function fwQuitarCaracteristica(i){fwCaracteristicas.splice(i,1);fwRenderCaracteristicas();}

document.getElementById('fwGuardar').addEventListener('click',async()=>{
  const rows=fwCaracteristicas.map(x=>({nombre:x.nombre.trim(),valor:x.valor.trim()})).filter(x=>x.nombre||x.valor);
  if(rows.some(x=>!x.nombre||!x.valor)){Swal.fire('Características incompletas','Completa el nombre y el valor de cada fila.','warning');return;}
  const form=new FormData();form.append('id',fwProductoActual.id);
  form.append('ficha',JSON.stringify({destacado:document.getElementById('fwDestacado').checked,caracteristicas:rows,color_ids:[...document.querySelectorAll('.fw-color-check:checked')].map(x=>Number(x.value))}));
  form.append('imagenes_mantener',JSON.stringify(fwImagenes.map(x=>x.url)));
  const selected=document.querySelector('input[name="fwPrincipal"]:checked')?.value||fwPrincipalToken;form.append('imagen_principal',selected);
  fwArchivos.forEach(f=>form.append('imagenes[]',f,f.name));
  try{await prepararFormDataConDevice(form,'GUARDARFICHAWEB');const resp=await fetch(FW_API,{method:'POST',body:form});const data=await resp.json();if(!data.success)throw new Error(data.message||'No se pudo guardar.');
    Swal.fire('Ficha guardada','Las imágenes, colores y características se actualizaron.','success');
    await fwCargarProductos();await fwAbrirProducto(fwProductoActual.id);
  }catch(e){Swal.fire('No se pudo guardar',e.message,'error');}
});

fwCargarProductos();
</script>

<?php require __DIR__ . '/footer.php'; ?>
