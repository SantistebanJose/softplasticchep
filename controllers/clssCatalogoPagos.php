<?php
ob_start();
require_once __DIR__ . '/bd.php';
require_once __DIR__ . '/executeQuery.php';
require_once __DIR__ . '/clssVerificarSession.php';

if (isset($_POST['accion'])) {
    try {
        $usuario = exigirSesion();
        $accion = strtoupper(trim((string)$_POST['accion']));
        exigirRol($usuario, ['administrador'], 'ventas');
        controladorCatalogoPagos($accion);
    } catch (PDOException $e) {
        error_log('Error catálogo de pagos: ' . $e->getMessage());
        $estado = (string)($e->errorInfo[0] ?? $e->getCode());
        if ($estado === '42501') responderCatalogoPagos(false, 'El usuario de la aplicación no tiene permisos sobre los catálogos de pago. Ejecuta sql/grant_catalogos_pago_pos.sql.');
        if ($estado === '23505') responderCatalogoPagos(false, 'Ya existe un registro con ese nombre para la selección indicada.');
        responderCatalogoPagos(false, 'Error de base de datos al guardar el catálogo de pagos.');
    } catch (Throwable $e) {
        error_log('Error catálogo de pagos: ' . $e->getMessage());
        responderCatalogoPagos(false, $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo completar la operación.');
    }
}

function controladorCatalogoPagos(string $accion): void
{
    switch ($accion) {
        case 'LISTAR': listarCatalogoPagos(); break;
        case 'GUARDAR_MEDIO': guardarMedioPago(); break;
        case 'GUARDAR_FORMA': guardarFormaPago(); break;
        case 'GUARDAR_CUENTA': guardarCuentaPago(); break;
        case 'CAMBIAR_ESTADO': cambiarEstadoCatalogoPago(); break;
        default: responderCatalogoPagos(false, 'Acción no reconocida.');
    }
}

function responderCatalogoPagos(bool $success, string $message, array $extra = []): void
{
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => $success, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function listarCatalogoPagos(): void
{
    $db = conectar_oll_BD();
    $medios = executeQuery($db, 'SELECT id,nombre,descripcion,created_at,updated_at,deleted_at FROM medio_pago ORDER BY nombre');
    $formas = executeQuery($db, 'SELECT fp.id,fp.medio_pago_id,fp.nombre,fp.descripcion,fp.created_at,fp.updated_at,fp.deleted_at,mp.nombre AS medio_nombre FROM forma_pago fp JOIN medio_pago mp ON mp.id=fp.medio_pago_id ORDER BY mp.nombre,fp.nombre');
    $cuentas = executeQuery($db, "SELECT cp.id,cp.forma_pago_id,cp.moneda_id,cp.nombre,cp.titular,cp.numero_referencia,cp.saldo_inicial,cp.descripcion,cp.created_at,cp.updated_at,cp.deleted_at,fp.nombre AS forma_nombre,fp.medio_pago_id,mp.nombre AS medio_nombre,m.codigo AS moneda_codigo,m.nombre AS moneda_nombre,m.simbolo AS moneda_simbolo FROM cuenta_pago cp JOIN forma_pago fp ON fp.id=cp.forma_pago_id JOIN medio_pago mp ON mp.id=fp.medio_pago_id LEFT JOIN moneda m ON m.id=cp.moneda_id ORDER BY mp.nombre,fp.nombre,cp.nombre");
    $monedas = executeQuery($db, 'SELECT id,codigo,nombre,simbolo FROM moneda WHERE COALESCE(estado,TRUE)=TRUE AND deleted_at IS NULL ORDER BY codigo');
    responderCatalogoPagos(true, 'OK', ['medios'=>$medios,'formas'=>$formas,'cuentas'=>$cuentas,'monedas'=>$monedas]);
}

function textoCatalogoPago(string $key, int $max, string $label): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    if ($value === '') throw new RuntimeException("El campo {$label} es obligatorio.");
    if (function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') > $max : strlen($value) > $max) throw new RuntimeException("{$label} admite hasta {$max} caracteres.");
    return $value;
}

function guardarMedioPago(): void
{
    $db=conectar_oll_BD();$id=(int)($_POST['id']??0);$nombre=mb_strtoupper(textoCatalogoPago('nombre',50,'El nombre'), 'UTF-8');$descripcion=trim((string)($_POST['descripcion']??''));
    if($id>0){$actual=executeQuery($db,'SELECT id,deleted_at FROM medio_pago WHERE id=:id',['id'=>$id]);if(!$actual)throw new RuntimeException('No se encontró el medio de pago.');if($actual[0]['deleted_at']!==null)throw new RuntimeException('Reactiva el medio antes de editarlo.');executeNonQuery($db,'UPDATE medio_pago SET nombre=:nombre,descripcion=:descripcion,updated_at=NOW() WHERE id=:id',['nombre'=>$nombre,'descripcion'=>$descripcion?:null,'id'=>$id]);}
    else executeNonQuery($db,'INSERT INTO medio_pago(nombre,descripcion) VALUES(:nombre,:descripcion)',['nombre'=>$nombre,'descripcion'=>$descripcion?:null]);
    responderCatalogoPagos(true,$id?'Medio actualizado.':'Medio creado.');
}

function guardarFormaPago(): void
{
    $db=conectar_oll_BD();$id=(int)($_POST['id']??0);$medio=(int)($_POST['medio_pago_id']??0);$nombre=mb_strtoupper(textoCatalogoPago('nombre',50,'El nombre'), 'UTF-8');$descripcion=trim((string)($_POST['descripcion']??''));
    $valido=executeQuery($db,'SELECT id FROM medio_pago WHERE id=:id AND deleted_at IS NULL',['id'=>$medio]);if(!$valido)throw new RuntimeException('Selecciona un medio de pago activo.');
    if($id>0){$actual=executeQuery($db,'SELECT id,deleted_at FROM forma_pago WHERE id=:id',['id'=>$id]);if(!$actual)throw new RuntimeException('No se encontró la forma de pago.');if($actual[0]['deleted_at']!==null)throw new RuntimeException('Reactiva la forma antes de editarla.');executeNonQuery($db,'UPDATE forma_pago SET medio_pago_id=:medio,nombre=:nombre,descripcion=:descripcion,updated_at=NOW() WHERE id=:id',['medio'=>$medio,'nombre'=>$nombre,'descripcion'=>$descripcion?:null,'id'=>$id]);}
    else executeNonQuery($db,'INSERT INTO forma_pago(medio_pago_id,nombre,descripcion) VALUES(:medio,:nombre,:descripcion)',['medio'=>$medio,'nombre'=>$nombre,'descripcion'=>$descripcion?:null]);
    responderCatalogoPagos(true,$id?'Forma actualizada.':'Forma creada.');
}

function guardarCuentaPago(): void
{
    $db=conectar_oll_BD();$id=(int)($_POST['id']??0);$forma=(int)($_POST['forma_pago_id']??0);$moneda=(int)($_POST['moneda_id']??0);$nombre=textoCatalogoPago('nombre',100,'El nombre de la cuenta');$titular=trim((string)($_POST['titular']??''));$numero=trim((string)($_POST['numero_referencia']??''));$descripcion=trim((string)($_POST['descripcion']??''));
    if($titular!==''&&(function_exists('mb_strlen')?mb_strlen($titular,'UTF-8'):strlen($titular))>150)throw new RuntimeException('El titular admite hasta 150 caracteres.');if($numero!==''&&(function_exists('mb_strlen')?mb_strlen($numero,'UTF-8'):strlen($numero))>100)throw new RuntimeException('El número o referencia admite hasta 100 caracteres.');
    $formaActiva=executeQuery($db,'SELECT id FROM forma_pago WHERE id=:id AND deleted_at IS NULL',['id'=>$forma]);if(!$formaActiva)throw new RuntimeException('Selecciona una forma de pago activa.');
    if($moneda>0){$monedaActiva=executeQuery($db,'SELECT id FROM moneda WHERE id=:id AND COALESCE(estado,TRUE)=TRUE AND deleted_at IS NULL',['id'=>$moneda]);if(!$monedaActiva)throw new RuntimeException('Selecciona una moneda activa.');}else $moneda=null;
    if($id>0){$actual=executeQuery($db,'SELECT id,deleted_at FROM cuenta_pago WHERE id=:id',['id'=>$id]);if(!$actual)throw new RuntimeException('No se encontró la cuenta.');if($actual[0]['deleted_at']!==null)throw new RuntimeException('Reactiva la cuenta antes de editarla.');executeNonQuery($db,'UPDATE cuenta_pago SET forma_pago_id=:forma,moneda_id=:moneda,nombre=:nombre,titular=:titular,numero_referencia=:numero,descripcion=:descripcion,updated_at=NOW() WHERE id=:id',['forma'=>$forma,'moneda'=>$moneda,'nombre'=>$nombre,'titular'=>$titular?:null,'numero'=>$numero?:null,'descripcion'=>$descripcion?:null,'id'=>$id]);}
    else{ $saldo=trim((string)($_POST['saldo_inicial']??'0'));if(!is_numeric($saldo)||(float)$saldo<0)throw new RuntimeException('El saldo inicial debe ser cero o mayor.');executeNonQuery($db,'INSERT INTO cuenta_pago(forma_pago_id,moneda_id,nombre,titular,numero_referencia,saldo_inicial,descripcion) VALUES(:forma,:moneda,:nombre,:titular,:numero,:saldo,:descripcion)',['forma'=>$forma,'moneda'=>$moneda,'nombre'=>$nombre,'titular'=>$titular?:null,'numero'=>$numero?:null,'saldo'=>round((float)$saldo,2),'descripcion'=>$descripcion?:null]);}
    responderCatalogoPagos(true,$id?'Cuenta actualizada.':'Cuenta creada.');
}

function cambiarEstadoCatalogoPago(): void
{
    $tipo=strtolower(trim((string)($_POST['tipo']??'')));$id=(int)($_POST['id']??0);$activar=($_POST['activar']??'0')==='1';$tablas=['medio'=>'medio_pago','forma'=>'forma_pago','cuenta'=>'cuenta_pago'];if(!isset($tablas[$tipo])||$id<=0)throw new RuntimeException('Registro inválido.');
    $db=conectar_oll_BD();$tabla=$tablas[$tipo];$actual=executeQuery($db,"SELECT id,deleted_at FROM {$tabla} WHERE id=:id",['id'=>$id]);if(!$actual)throw new RuntimeException('No se encontró el registro.');if($activar&&$actual[0]['deleted_at']===null)throw new RuntimeException('El registro ya está activo.');if(!$activar&&$actual[0]['deleted_at']!==null)throw new RuntimeException('El registro ya está inactivo.');
    executeNonQuery($db,"UPDATE {$tabla} SET deleted_at=:deleted,updated_at=NOW() WHERE id=:id",['deleted'=>$activar?null:date('Y-m-d H:i:s'),'id'=>$id]);responderCatalogoPagos(true,$activar?'Registro reactivado.':'Registro desactivado.');
}
