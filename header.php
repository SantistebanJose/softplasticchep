<?php
date_default_timezone_set('America/Lima');
/**
 * header.php
 * Recibe (opcionalmente) $pageTitle, $pageSubtitle y $activePage
 * desde la página que lo incluye, ANTES del require de este archivo.
 *
 * Se encarga de arrancar la sesión y exigir login en TODAS las páginas
 * que lo incluyan. login.php NO debe incluir este header.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
if (strtolower(trim((string)($_SESSION['rol_usuario'] ?? ''))) === 'operario') {
    http_response_code(403);
    ?>
    <!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso de Operario</title><body style="font-family:Arial,sans-serif;background:#f3f5f9;display:grid;place-items:center;min-height:100vh;margin:0;color:#17233a">
    <main style="background:white;padding:32px;border-radius:16px;max-width:480px;text-align:center;box-shadow:0 8px 30px #14213d18">
    <h1 style="font-size:1.4rem">Acceso no disponible</h1><p>Las cuentas de Operario deben ingresar desde el acceso de operarios.</p>
    <a href="tablet/loginoperarios.php">Ir al acceso de operarios</a><br><br><a href="logout.php">Cerrar esta sesión</a></main></body></html>
    <?php
    exit;
}
require_once __DIR__ . '/controllers/clssVerificarSession.php';
$usuarioMenu = exigirSesion();
$puedeVerVentasMenu = usuarioTieneRol($usuarioMenu, 'administrador', 'ventas')
    || usuarioTieneRol($usuarioMenu, 'ventas', 'ventas')
    || usuarioTieneRol($usuarioMenu, 'consulta', 'ventas');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . ' — ' : '' ?>Plásticos Chepito</title>
    <link rel="icon" type="image/png" href="assets/img/logo.png?v=20261028">
    <link rel="apple-touch-icon" href="assets/img/logo.png?v=20261028">
    <link rel="manifest" href="manifest.webmanifest">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/responsive.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
</head>
<body>
<div class="pc-app">

<?php require __DIR__ . '/sidebar.php'; ?>

<div class="pc-content">
    <header class="pc-topbar">
        <div style="display:flex;align-items:center;gap:14px;">
            <i class="fa-solid fa-bars pc-menu-toggle" onclick="pcToggleSidebar()"></i>
            <div class="pc-topbar-info">
                <div class="pc-info-pill">
                    <i class="fa-regular fa-clock"></i>
                    <span>7:00 A.M. – 9:00 P.M.</span>
                </div>
                <div class="pc-info-pill">
                    <i class="fa-solid fa-location-dot"></i>
                    <span>Av. San Juan 1 Mza. L Lote. 08, San Juan de Lurigancho - Lima</span>
                </div>
                <div class="pc-info-pill pc-info-whatsapp">
                    <i class="fa-brands fa-whatsapp"></i>
                    <span>+51 929 441 260</span>
                </div>
                <div class="pc-social-icons">
                    <a href="https://www.facebook.com/profile.php?id=100066605900510" class="pc-social-btn fb" title="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="https://www.instagram.com/plasticoschepito/" class="pc-social-btn ig" title="Instagram"><i class="fa-brands fa-instagram"></i></a>
                    <a href="https://www.tiktok.com/@chepitoplastic" class="pc-social-btn tt" title="TikTok"><i class="fa-brands fa-tiktok"></i></a>

                </div>
            </div>
        </div>
        <div class="pc-topbar-right">
            <a href="perfil.php" class="pc-icon-btn" title="Mi perfil">
                <i class="fa-regular fa-user"></i>
            </a>
            <?php if (usuarioTieneRol($usuarioMenu, 'administrador')): ?>
            <div class="pc-notif-wrap" id="pcNotifWrap">
                <button type="button" class="pc-icon-btn pc-notif-toggle" id="pcNotifToggle" aria-label="Notificaciones" aria-expanded="false">
                    <i class="fa-regular fa-bell"></i><span class="pc-notif-count" id="pcNotifCount" hidden>0</span>
                </button>
                <div class="pc-notif-menu" id="pcNotifMenu" hidden>
                <div class="pc-notif-head"><div><strong>Actividad reciente</strong><span id="pcNotifSummary">Revisando actividad…</span></div><div class="pc-notif-actions"><button type="button" class="pc-notif-enable" id="pcNotifVoice" aria-pressed="false">Voz desactivada</button><button type="button" class="pc-notif-enable" id="pcNotifEnable">Activar avisos Push</button></div></div>
                    <div id="pcNotifList" class="pc-notif-list"><div class="pc-notif-empty">Cargando alertas…</div></div>
                </div>
            </div>
            <?php endif; ?>
            <div style="width:1px;height:20px;background:var(--pc-border);"></div>
            <span><?= date('d \d\e F, Y') ?></span>
        </div>

<?php if (usuarioTieneRol($usuarioMenu, 'administrador')): ?>
<style>
.pc-notif-wrap{position:relative}.pc-notif-toggle{border:0;background:transparent;cursor:pointer;width:38px;height:38px;display:grid;place-items:center;border-radius:10px}.pc-notif-toggle:hover{background:#f2f5fa}.pc-notif-count{position:absolute;top:-3px;right:-2px;min-width:18px;height:18px;padding:0 5px;border:2px solid #fff;border-radius:99px;background:#e11d48;color:#fff;font:700 10px/14px Inter,sans-serif;text-align:center}.pc-notif-menu{position:absolute;z-index:1200;right:0;top:calc(100% + 10px);width:min(430px,calc(100vw - 28px));background:white;border:1px solid #e5eaf1;border-radius:14px;box-shadow:0 14px 40px #172b4d25;overflow:hidden}.pc-notif-head{padding:14px 16px;border-bottom:1px solid #edf0f5;display:flex;gap:12px;justify-content:space-between;align-items:center;color:#172b4d}.pc-notif-head span{display:block;font-size:11px;color:#667085;margin-top:3px}.pc-notif-actions{display:flex;gap:6px;align-items:center}.pc-notif-enable{border:1px solid #dbe5f2;background:#f7faff;color:#174ea6;border-radius:8px;padding:7px 9px;font:600 11px Inter,sans-serif;white-space:nowrap}.pc-notif-enable[aria-pressed="true"]{background:#e8f7ef;border-color:#b8e4cb;color:#167044}.pc-notif-list{max-height:380px;overflow:auto}.pc-notif-item{display:block;padding:12px 15px;color:#26364d;text-decoration:none;border-bottom:1px solid #f0f2f5}.pc-notif-item:hover{background:#f7faff}.pc-notif-item strong{display:block;font-size:13px}.pc-notif-item small{display:block;color:#667085;margin-top:4px;line-height:1.45}.pc-notif-empty{padding:24px 15px;text-align:center;color:#667085;font-size:13px}.pc-live-toast{position:fixed;z-index:2000;right:20px;top:82px;width:min(360px,calc(100vw - 32px));padding:14px 16px;border:1px solid #d8e3f0;border-left:4px solid #1769e0;border-radius:12px;background:#fff;box-shadow:0 12px 36px #172b4d30;color:#172b4d;animation:pcToastIn .25s ease-out}.pc-live-toast strong{display:block;font-size:14px}.pc-live-toast span{display:block;color:#667085;font-size:12px;margin-top:4px}.pc-live-toast a{display:block;text-align:right;color:#1769e0;font-size:12px;font-weight:700;margin-top:7px}@keyframes pcToastIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}@media(max-width:576px){.pc-live-toast{right:12px;top:72px}.pc-notif-head{align-items:flex-start;flex-direction:column}.pc-notif-actions{width:100%;flex-wrap:wrap}.pc-notif-enable{white-space:normal}}
@media(max-width:576px){.pc-notif-menu:not([hidden]){position:fixed;z-index:99999;top:calc(env(safe-area-inset-top,0px) + 66px);right:10px;left:10px;width:auto;max-width:none;max-height:calc(100dvh - env(safe-area-inset-top,0px) - 80px);display:flex;flex-direction:column}.pc-notif-head{width:100%;box-sizing:border-box;align-items:flex-start;flex-direction:column}.pc-notif-actions{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);width:100%}.pc-notif-enable{min-width:0;width:100%;white-space:normal;line-height:1.25}.pc-notif-list{max-height:none;min-height:0;overflow-y:auto}}
</style>
<script>
(()=>{
 const btn=document.getElementById('pcNotifToggle'), menu=document.getElementById('pcNotifMenu'), list=document.getElementById('pcNotifList'), badge=document.getElementById('pcNotifCount'), summary=document.getElementById('pcNotifSummary'), enable=document.getElementById('pcNotifEnable'), voice=document.getElementById('pcNotifVoice');
 if(!btn)return;
 const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const appBase=new URL('./',location.href).pathname;
 const seenKey='pc_notificaciones_vistas_hasta', seenPauseKey='pc_notificaciones_pausas_vistas',historyKey='pc_notificaciones_historial_push';let eventos=[],eventosConocidos=null,audioContext=null,colaVoz=[],vozEnCurso=false,vozTemporizador=null;
 const iconos={venta:'fa-cash-register text-success',despacho:'fa-truck-fast text-info',produccion:'fa-industry text-warning',ensamblaje:'fa-screwdriver-wrench text-primary',empaquetado:'fa-box-open text-primary',pausa:'fa-pause-circle text-warning'};
 function fechaLocal(v){const d=new Date(String(v).replace(' ','T'));return Number.isNaN(d.getTime())?'':d.toLocaleString('es-PE',{dateStyle:'short',timeStyle:'short'});}
 async function reproducirTono(){try{audioContext=audioContext||new(window.AudioContext||window.webkitAudioContext)();if(audioContext.state==='suspended')await audioContext.resume();if(audioContext.state!=='running')return;const ahora=audioContext.currentTime;[0,.16].forEach((delay,i)=>{const osc=audioContext.createOscillator(),gain=audioContext.createGain();osc.type='sine';osc.frequency.value=i?1046:784;gain.gain.setValueAtTime(.0001,ahora+delay);gain.gain.exponentialRampToValueAtTime(.12,ahora+delay+.015);gain.gain.exponentialRampToValueAtTime(.0001,ahora+delay+.19);osc.connect(gain);gain.connect(audioContext.destination);osc.start(ahora+delay);osc.stop(ahora+delay+.2);});}catch(e){console.warn('No se pudo reproducir el tono de notificación:',e);}}
 function detenerVoz(){clearTimeout(vozTemporizador);vozTemporizador=null;colaVoz=[];vozEnCurso=false;if('speechSynthesis'in window)window.speechSynthesis.cancel();}
 function reproducirSiguienteVoz(){if(vozEnCurso||!colaVoz.length||localStorage.getItem('pc_notificaciones_voz')!=='1'||!('speechSynthesis'in window))return;const sintesis=window.speechSynthesis,texto=colaVoz.shift();vozEnCurso=true;const voz=new SpeechSynthesisUtterance(texto);voz.lang='es-PE';voz.rate=.9;const vozEspanol=sintesis.getVoices().find(v=>/^es([-_]|$)/i.test(v.lang));if(vozEspanol)voz.voice=vozEspanol;let terminada=false;const terminar=()=>{if(terminada)return;terminada=true;clearTimeout(vozTemporizador);vozTemporizador=null;vozEnCurso=false;setTimeout(reproducirSiguienteVoz,180);};voz.onend=terminar;voz.onerror=terminar;sintesis.speak(voz);vozTemporizador=setTimeout(()=>{sintesis.cancel();terminar();},18000);}
 function hablar(x,porInteraccion=false){if(localStorage.getItem('pc_notificaciones_voz')!=='1'||!('speechSynthesis'in window))return;window.speechSynthesis.getVoices();const detalle=String(x.detalle||'');const texto=`${x.titulo||'Aviso'}. ${detalle.length>115?detalle.slice(0,115)+'…':detalle}`;if(porInteraccion){detenerVoz();colaVoz.push(texto);reproducirSiguienteVoz();return;}if(colaVoz.length>=5)colaVoz.shift();colaVoz.push(texto);setTimeout(reproducirSiguienteVoz,450);}
 function actualizarBotonVoz(){if(!voice)return;const activo=localStorage.getItem('pc_notificaciones_voz')==='1';voice.textContent=activo?'Voz activada':'Voz desactivada';voice.setAttribute('aria-pressed',String(activo));}
 function avisar(x,notificacionNativa=true){reproducirTono();hablar(x);const toast=document.createElement('div');toast.className='pc-live-toast';toast.innerHTML=`<strong>${esc(x.titulo)}</strong><span>${esc(x.detalle)}</span><a href="${esc(x.enlace||'#')}">Ver actividad</a>`;document.body.appendChild(toast);setTimeout(()=>toast.remove(),7000);if(notificacionNativa&&'Notification'in window&&Notification.permission==='granted'){const n=new Notification(x.titulo,{body:x.detalle,icon:new URL(appBase+'assets/img/logo.png',location.origin).href,tag:x.evento_id});n.onclick=()=>{window.focus();location.href=x.enlace||location.href;n.close();};}}
 function actualizarBotonAvisos(){if(!enable)return;if(!('Notification'in window)){enable.textContent='Sonido al recibir avisos';return;}enable.textContent=Notification.permission==='granted'?'Sonido y avisos activados':Notification.permission==='denied'?'Avisos bloqueados · sonido disponible':'Activar sonido y avisos';}
 function render(){const seen=Number(localStorage.getItem(seenKey)||0), pausasVistas=new Set(JSON.parse(localStorage.getItem(seenPauseKey)||'[]'));const nuevas=eventos.filter(x=>new Date(String(x.fecha).replace(' ','T')).getTime()>seen||(x.tipo==='pausa'&&!pausasVistas.has(x.evento_id))).length;badge.hidden=!nuevas;badge.textContent=nuevas>99?'99+':nuevas;summary.textContent=eventos.length?`${eventos.length} avisos recientes`:'Todo al día';list.innerHTML=eventos.length?eventos.map(x=>`<a class="pc-notif-item" href="${esc(x.enlace||'#')}"><strong><i class="fa-solid ${iconos[x.tipo]||'fa-circle-info'} me-1"></i>${esc(x.titulo)}</strong><small>${esc(x.detalle)}<br>${esc(fechaLocal(x.fecha))}</small></a>`).join(''):'<div class="pc-notif-empty"><i class="fa-regular fa-circle-check me-1"></i>No hay actividad reciente.</div>';}
 function normalizarEvento(x){if(!x||!x.evento_id)return null;return {evento_id:String(x.evento_id),tipo:String(x.tipo||'actividad'),fecha:String(x.fecha||new Date().toISOString()),titulo:String(x.titulo||'Actividad del sistema'),detalle:String(x.detalle||''),enlace:String(x.enlace||'#')};}
 function fusionar(...grupos){const mapa=new Map();grupos.flat().forEach(raw=>{const x=normalizarEvento(raw);if(x)mapa.set(x.evento_id,{...(mapa.get(x.evento_id)||{}),...x});});return [...mapa.values()].sort((a,b)=>(Date.parse(b.fecha)||0)-(Date.parse(a.fecha)||0)).slice(0,50);}
 function guardarHistorialLocal(items){try{localStorage.setItem(historyKey,JSON.stringify(fusionar(items)));}catch(_){}}
 function historialLocal(){try{return fusionar(JSON.parse(localStorage.getItem(historyKey)||'[]'));}catch(_){return [];}}
 async function obtenerHistorialPush(){const reg=await navigator.serviceWorker?.ready;if(!reg?.active)return [];return new Promise(resolve=>{const canal=new MessageChannel(),temporizador=setTimeout(()=>resolve([]),1500);canal.port1.onmessage=e=>{clearTimeout(temporizador);resolve(Array.isArray(e.data?.events)?e.data.events:[]);};reg.active.postMessage({type:'PC_GET_PUSH_HISTORY'},[canal.port2]);});}
 async function cargar(){const local=historialLocal();if(local.length){eventos=fusionar(eventos,local);render();}try{const body=new URLSearchParams({accion:'LISTARNOTIFICACIONES'});const r=await fetch(appBase+'controllers/clssPush.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});const texto=await r.text();let j;try{j=JSON.parse(texto);}catch(_){throw Error(`El servidor respondió HTTP ${r.status} sin JSON válido.`);}if(!r.ok||!j.success)throw Error(j.message||`El servidor respondió HTTP ${r.status}.`);const recibidas=Array.isArray(j.notificaciones)?j.notificaciones:[];const pushCache=fusionar(local,await obtenerHistorialPush());const combinadas=fusionar(recibidas,pushCache);if(eventosConocidos===null){eventosConocidos=new Set(combinadas.map(x=>x.evento_id));if(localStorage.getItem(seenKey)===null)localStorage.setItem(seenKey,String(Date.now()));}else{const nuevas=combinadas.filter(x=>!eventosConocidos.has(x.evento_id));nuevas.slice(0,3).forEach(x=>avisar(x,false));combinadas.forEach(x=>eventosConocidos.add(x.evento_id));}eventos=combinadas;guardarHistorialLocal(eventos);summary.textContent='';render();}catch(e){console.error('No se pudo consultar la actividad:',e);const pushCache=fusionar(local,await obtenerHistorialPush().catch(()=>[]));eventos=fusionar(eventos,pushCache);guardarHistorialLocal(eventos);summary.textContent=eventos.length?'Historial guardado en este dispositivo':'No se pudo consultar';render();if(!eventos.length)list.innerHTML=`<div class="pc-notif-empty">No se pudo consultar el servidor (${esc(e.message||'sin conexión')}).<br>Las notificaciones Push nuevas aparecerán aquí cuando lleguen.</div>`;}}
 navigator.serviceWorker?.addEventListener('message',event=>{if(event.data?.type==='PC_PUSH_ACTIVITY'){const x=normalizarEvento(event.data.activity);if(x){const eraNueva=!eventos.some(v=>v.evento_id===x.evento_id);eventos=fusionar(eventos,[x]);guardarHistorialLocal(eventos);if(eventosConocidos===null)eventosConocidos=new Set();eventosConocidos.add(x.evento_id);if(eraNueva)avisar(x,false);else render();}else cargar();}});
 async function pushCall(accion,datos={}){const body=new URLSearchParams({accion,...datos});const r=await fetch(appBase+'controllers/clssPush.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});const j=await r.json();if(!j.success)throw Error(j.message||'No se pudo activar Push.');return j;}
 function urlBase64ToUint8Array(value){const padding='='.repeat((4-value.length%4)%4),base64=(value+padding).replace(/-/g,'+').replace(/_/g,'/'),raw=atob(base64);return Uint8Array.from([...raw].map(c=>c.charCodeAt(0)));}
 async function activarPush(){
   reproducirTono();
   if(!('serviceWorker'in navigator)||!('PushManager'in window)||!('Notification'in window)){throw Error('Este navegador no permite notificaciones Push. Usa Chrome, Edge o Safari actualizado.');}
   if(Notification.permission==='denied')throw Error('Las notificaciones están bloqueadas en los permisos de este sitio.');
   if(Notification.permission!=='granted'&&await Notification.requestPermission()!=='granted')throw Error('No se concedió permiso para mostrar notificaciones.');
   const config=await pushCall('CONFIG');if(!config.publicKey)throw Error('Falta configurar las claves VAPID del servidor.');
   const base=new URL(appBase,location.origin),registro=await navigator.serviceWorker.register(new URL('service-worker.js',base),{scope:base.pathname});
   let suscripcion=await registro.pushManager.getSubscription();
   if(!suscripcion)suscripcion=await registro.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:urlBase64ToUint8Array(config.publicKey)});
   await pushCall('SUSCRIBIR',{subscription:JSON.stringify(suscripcion)});
   enable.textContent='Avisos activados en este dispositivo';
 }
 enable?.addEventListener('click',async()=>{try{await activarPush();}catch(e){enable.textContent='No se pudo activar';setTimeout(actualizarBotonAvisos,3500);window.alert(e.message);}});
 voice?.addEventListener('click',()=>{const activo=localStorage.getItem('pc_notificaciones_voz')==='1';localStorage.setItem('pc_notificaciones_voz',activo?'0':'1');actualizarBotonVoz();if(activo){detenerVoz();}else{reproducirTono();hablar({titulo:'Avisos de voz activados',detalle:''},true);}});
 actualizarBotonVoz();
 actualizarBotonAvisos();if('serviceWorker'in navigator){const base=new URL(appBase,location.origin);navigator.serviceWorker.register(new URL('service-worker.js',base),{scope:base.pathname}).then(reg=>reg.pushManager.getSubscription()).then(s=>{if(s&&enable)enable.textContent='Avisos activados en este dispositivo';}).catch(()=>{});}btn.addEventListener('click',()=>{menu.hidden=!menu.hidden;btn.setAttribute('aria-expanded',String(!menu.hidden));if(!menu.hidden){cargar().then(()=>{localStorage.setItem(seenKey,String(Date.now()));localStorage.setItem(seenPauseKey,JSON.stringify([...new Set([...JSON.parse(localStorage.getItem(seenPauseKey)||'[]'),...eventos.filter(x=>x.tipo==='pausa').map(x=>x.evento_id)])]));render();});}});document.addEventListener('click',e=>{if(!e.target.closest('#pcNotifWrap'))menu.hidden=true;});window.addEventListener('focus',cargar);document.addEventListener('visibilitychange',()=>{if(!document.hidden)cargar();});document.addEventListener('pointerdown',()=>{if(audioContext?.state==='suspended')audioContext.resume().catch(()=>{});},{passive:true});eventos=historialLocal();render();cargar();setInterval(cargar,30000);
})();
</script>
<?php endif; ?>
    </header>

    <main class="pc-main">
        <?php if (!empty($pageTitle)): ?>
        <div class="pc-page-title">
            <h1><?= htmlspecialchars($pageTitle) ?></h1>
            <?php if (!empty($pageSubtitle)): ?>
                <p class="pc-page-subtitle"><?= htmlspecialchars($pageSubtitle) ?></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
