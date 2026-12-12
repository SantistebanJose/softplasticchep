<?php
ob_start();

// Evita que notices/warnings/deprecated se impriman en el output y rompan el JSON
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/bd.php';
require_once __DIR__ . '/executeQuery.php';
require_once __DIR__ . '/auditoria.php';
require_once __DIR__ . '/cloudinaryHelper.php';
require_once __DIR__ . '/clssVerificarSession.php';

// Carpeta donde se guardan las fotos de producto.
define('CARPETA_IMAGENES_PRODUCTO', __DIR__ . '/../uploads/productos/');
define('RUTA_WEB_IMAGENES_PRODUCTO', 'uploads/productos/');

if (isset($_POST['accion'])) {
    try {
        controladorProductos((string) $_POST['accion']);
    } catch (PDOException $e) {
        error_log('Error de base de datos en clssProducto.php: ' . $e->getMessage());
        responder(false, 'Error de base de datos.');
    } catch (Throwable $e) {
        error_log('Error inesperado en clssProducto.php: ' . $e->getMessage());
        responder(false, 'Error inesperado en el servidor.');
    }
}

function controladorProductos(string $accion): void
{
    $usuario = exigirSesion();

    $accionesLectura = [
        'LISTARUNIDADES',
        'LISTARPRODUCTOS',
        'OBTENERPRODUCTO',
        'LISTARCATEGORIASMATERIAL',
    ];

    $accionesAdministracion = [
        'GUARDARPRODUCTO',
        'ELIMINARPRODUCTO',
        'REACTIVARPRODUCTO',
        'GUARDARCONFIGPRODUCTO',
        'GUARDARCONFIGARMADO',
        'AGREGARSTOCKPRODUCTO',
        'AJUSTARSTOCKPRODUCTO',
        'LISTARFICHASWEB',
        'OBTENEFICHAWEB',
        'GUARDARFICHAWEB',
    ];

    if (in_array($accion, $accionesLectura, true)) {
        exigirRol($usuario, ['administrador', 'produccion', 'ventas', 'consulta']);

    } elseif (in_array($accion, $accionesAdministracion, true)) {
        exigirRol($usuario, ['administrador']);

    } else {
        responderAcceso(400, 'Acción no reconocida.');
    }

    switch ($accion) {
        case 'LISTARUNIDADES':
            listarUnidades();
            break;

        case 'LISTARPRODUCTOS':
            listarProductos();
            break;

        case 'OBTENERPRODUCTO':
            obtenerProducto((int) ($_POST['id'] ?? 0));
            break;

        case 'LISTARCATEGORIASMATERIAL':
            listarCategoriasMaterialConfiguracion();
            break;

        case 'LISTARFICHASWEB':
            listarFichasWeb();
            break;

        case 'OBTENEFICHAWEB':
            obtenerFichaWeb((int)($_POST['id'] ?? 0));
            break;

        case 'GUARDARFICHAWEB':
            guardarFichaWeb();
            break;

        case 'GUARDARPRODUCTO':
            guardarProducto();
            break;

        case 'ELIMINARPRODUCTO':
            eliminarProducto();
            break;

        case 'REACTIVARPRODUCTO':
            reactivarProducto();
            break;

        case 'GUARDARCONFIGPRODUCTO':
            guardarConfigProducto();
            break;
        case 'GUARDARCONFIGARMADO':
            guardarConfigArmadoProducto();
            break;
        case 'AGREGARSTOCKPRODUCTO':
            agregarStockProducto();
            break;
        case 'AJUSTARSTOCKPRODUCTO':
            ajustarStockProducto();
            break;
    }
}

function listarCategoriasMaterialConfiguracion(): void
{
    $conectar = conectar_oll_BD();
    $result = executeQuery($conectar, "
        SELECT id, nombre
        FROM categoria_material
        WHERE deleted_at IS NULL
        ORDER BY nombre
    ");
    responder(true, 'OK', ['categorias' => $result]);
}
// =============================================================================
// CATÁLOGOS
// =============================================================================

function listarUnidades()
{
    $conectar = conectar_oll_BD();
    $result   = executeQuery(
        $conectar,
        "SELECT id, nombre_corto AS codigo, nombre 
         FROM unidad_medida 
         WHERE deleted_at IS NULL
         ORDER BY nombre"
    );
    responder(true, 'OK', ['unidades' => $result]);
}
// =============================================================================
// PRODUCTOS
// =============================================================================

function listarProductos()
{
    $conectar = conectar_oll_BD();

    $texto  = trim($_POST['texto']  ?? '');
    $estado = trim($_POST['estado'] ?? ''); // '', 'activo', 'inactivo'

    $where  = ["1=1"];
    $params = [];

    if ($texto !== '') {
        $where[] = "(LOWER(p.codigo) LIKE LOWER(:texto) OR LOWER(p.descripcion) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }
    if ($estado === 'activo') {
        $where[] = "p.activo = TRUE";
    } elseif ($estado === 'inactivo') {
        $where[] = "p.activo = FALSE";
    }

    $sql = "
        SELECT p.*,
            uv.nombre_corto AS unidad_venta_codigo,
            uv.nombre AS unidad_venta_nombre,
            ue.nombre_corto AS unidad_equivale_codigo,
            ue.nombre AS unidad_equivale_nombre
        FROM producto p
        LEFT JOIN unidad_medida uv ON uv.id = p.unidad_venta_id
        LEFT JOIN unidad_medida ue ON ue.id = p.unidad_equivale_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY p.codigo
    ";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['productos' => $result]);
}


function obtenerProducto($id)
{
    $conectar = conectar_oll_BD();
    if (!$id) responder(false, 'ID inválido.');

    $result = executeQuery(
        $conectar,
        "SELECT p.*, to_json(p.js_configuracion_armado) AS js_configuracion_armado_json,
            uv.nombre_corto AS unidad_venta_codigo,
            uv.nombre AS unidad_venta_nombre,
            ue.nombre_corto AS unidad_equivale_codigo,
            ue.nombre AS unidad_equivale_nombre
         FROM producto p
         LEFT JOIN unidad_medida uv ON uv.id = p.unidad_venta_id
         LEFT JOIN unidad_medida ue ON ue.id = p.unidad_equivale_id
         WHERE p.id = :id",
        ['id' => $id]
    );
    if (empty($result)) responder(false, 'Producto no encontrado.');

    $producto = $result[0];
    $producto['js_configuracion'] = json_decode($producto['js_configuracion'] ?? '[]', true) ?: [];
    $producto['js_configuracion_empaquetado'] = json_decode($producto['js_configuracion_empaquetado'] ?? '{}', true) ?: [];
    $producto['js_configuracion_armado'] = json_decode($producto['js_configuracion_armado_json'] ?? '[]', true) ?: [];
    unset($producto['js_configuracion_armado_json']);

    // 1) Recolectar TODOS los ids de unidad usados, tanto por molde
    //    (js_configuracion) como a nivel producto (js_configuracion_empaquetado),
    //    para resolverlos en una sola consulta.
    $unidadIds = [];
    foreach ($producto['js_configuracion'] as $c) {
        foreach (['salida_produccion_unidad_medida_id', 'salida_merma_unidad_medida_id'] as $campo) {
            if (!empty($c[$campo])) $unidadIds[] = (int) $c[$campo];
        }
    }
    foreach ([
        'se_vende_por_unidad_medida_id',
        'salida_empaquetado_unidad_medida_id',
        'salida_ensamblaje_unidad_medida_id',
    ] as $campo) {
        if (!empty($producto['js_configuracion_empaquetado'][$campo])) {
            $unidadIds[] = (int) $producto['js_configuracion_empaquetado'][$campo];
        }
    }
    $unidadIds = array_unique($unidadIds);

    // 2) Resolverlos todos en una sola consulta
    $unidadesDetalle = [];
    if (!empty($unidadIds)) {
        $placeholders = [];
        $params = [];
        foreach ($unidadIds as $i => $uid) {
            $key = "u$i";
            $placeholders[] = ":$key";
            $params[$key] = $uid;
        }
        $rowsUnidades = executeQuery(
            $conectar,
            "SELECT id, nombre_corto, nombre FROM unidad_medida WHERE id IN (" . implode(',', $placeholders) . ")",
            $params
        );
        foreach ($rowsUnidades as $u) {
            $unidadesDetalle[$u['id']] = $u;
        }
    }

    $detalleLegible = function ($uid) use ($unidadesDetalle) {
        if ($uid === null || $uid === '') return null;
        return isset($unidadesDetalle[$uid])
            ? $unidadesDetalle[$uid]['nombre_corto'] . ' - ' . $unidadesDetalle[$uid]['nombre']
            : null;
    };

    // 3a) Adjuntar detalle legible a cada fila de js_configuracion (por molde)
    if (!empty($producto['js_configuracion'])) {
        foreach ($producto['js_configuracion'] as &$c) {
            foreach ([
                'salida_produccion_unidad_medida_id' => 'salida_produccion_detalle',
                'salida_merma_unidad_medida_id'      => 'salida_merma_detalle',
            ] as $campoId => $campoDetalle) {
                $uid = $c[$campoId] ?? null;
                $c[$campoDetalle] = $detalleLegible($uid);
            }
        }
        unset($c);
    }

    // 3b) Adjuntar detalle legible a js_configuracion_empaquetado (a nivel producto)
    if (!empty($producto['js_configuracion_empaquetado'])) {
        foreach ([
            'se_vende_por_unidad_medida_id'       => 'se_vende_por_detalle',
            'salida_empaquetado_unidad_medida_id' => 'salida_empaquetado_detalle',
            'salida_ensamblaje_unidad_medida_id'  => 'salida_ensamblaje_detalle',
        ] as $campoId => $campoDetalle) {
            $uid = $producto['js_configuracion_empaquetado'][$campoId] ?? null;
            $producto['js_configuracion_empaquetado'][$campoDetalle] = $detalleLegible($uid);
        }
    }

    responder(true, 'OK', ['producto' => $producto]);
}

/** Lista los productos activos para administrar su ficha pública. */
function listarFichasWeb(): void
{
    $productos = executeQuery(conectar_oll_BD(), "
        SELECT id, codigo, descripcion, img_ruta, js_caracteristicas
        FROM producto
        WHERE activo IS TRUE
        ORDER BY codigo
    ");
    foreach ($productos as &$producto) {
        $producto['js_caracteristicas'] = decodificarFichaWeb($producto['js_caracteristicas'] ?? null);
    }
    unset($producto);
    responder(true, 'OK', ['productos' => $productos]);
}

function obtenerFichaWeb(int $id): void
{
    if ($id <= 0) responder(false, 'Producto inválido.');
    $resultado = executeQuery(conectar_oll_BD(), "
        SELECT id, codigo, descripcion, img_ruta, js_caracteristicas
        FROM producto WHERE id = :id AND activo IS TRUE
    ", ['id' => $id]);
    if (!$resultado) responder(false, 'No se encontró el producto.');
    $producto = $resultado[0];
    $producto['js_caracteristicas'] = decodificarFichaWeb($producto['js_caracteristicas'] ?? null);
    $colores = executeQuery(conectar_oll_BD(), "
        SELECT id, nombre, rgb FROM color WHERE deleted_at IS NULL ORDER BY nombre
    ");
    responder(true, 'OK', ['producto' => $producto, 'colores' => $colores]);
}

/** Convierte tanto el formato anterior (arreglo de características) como el nuevo objeto de ficha. */
function decodificarFichaWeb($valor): array
{
    if (is_string($valor)) $valor = json_decode($valor, true);
    if (!is_array($valor)) $valor = [];
    if (isset($valor['caracteristicas']) && is_array($valor['caracteristicas'])) {
        $caracteristicas = $valor['caracteristicas'];
        if (!array_is_list($caracteristicas)) {
            $caracteristicas = array_map(
                static fn($nombre, $dato) => ['nombre' => (string)$nombre, 'valor' => is_scalar($dato) ? (string)$dato : json_encode($dato, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
                array_keys($caracteristicas),
                array_values($caracteristicas)
            );
        }
        return [
            'imagenes' => is_array($valor['imagenes'] ?? null) ? $valor['imagenes'] : [],
            'colores' => is_array($valor['colores'] ?? null) ? $valor['colores'] : [],
            'caracteristicas' => $caracteristicas,
            'destacado' => filter_var($valor['destacado'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }
    if (array_is_list($valor)) {
        $mapa = [];
        foreach ($valor as $item) {
            if (is_array($item) && trim((string)($item['nombre'] ?? '')) !== '') {
                $mapa[trim((string)$item['nombre'])] = (string)($item['valor'] ?? '');
            }
        }
        return ['imagenes' => [], 'colores' => [], 'caracteristicas' => $mapa, 'destacado' => false];
    }
    // Formato del catálogo: atributos como claves directas y metadatos especiales en el mismo JSONB.
    $imagenes = $valor['imagenes'] ?? $valor['images'] ?? $valor['fotos'] ?? [];
    $colores = $valor['colores'] ?? $valor['COLORES'] ?? $valor['colores_disponibles'] ?? [];
    $mapa = [];
    $reservadas = ['version','imagenes','images','fotos','colores','colores_disponibles','caracteristicas','destacado'];
    foreach ($valor as $clave => $dato) {
        if (in_array(strtolower((string)$clave), $reservadas, true)) continue;
        if (is_scalar($dato)) $mapa[] = ['nombre' => (string)$clave, 'valor' => (string)$dato];
        elseif (is_array($dato)) $mapa[] = ['nombre' => (string)$clave, 'valor' => json_encode($dato, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }
    return [
        'imagenes' => is_array($imagenes) ? $imagenes : [],
        'colores' => is_array($colores) ? $colores : [],
        'caracteristicas' => $mapa,
        'destacado' => filter_var($valor['destacado'] ?? false, FILTER_VALIDATE_BOOLEAN),
    ];
}

function codificarFichaWeb(array $imagenes, array $colores, array $caracteristicas, bool $destacado = false): string
{
    $ficha = ['imagenes' => array_values($imagenes), 'colores' => array_values($colores), 'destacado' => $destacado];
    foreach ($caracteristicas as $item) {
        $nombre = trim((string)($item['nombre'] ?? ''));
        $valor = trim((string)($item['valor'] ?? ''));
        if ($nombre === '' || $valor === '') continue;
        $reservado = mb_strtolower($nombre);
        $aliasReservados = [
            'colores' => 'Gama de colores',
            'colores disponibles' => 'Gama de colores',
            'colores_disponibles' => 'Gama de colores',
            'imagenes' => 'Galería de imágenes',
            'images' => 'Galería de imágenes',
            'fotos' => 'Galería de imágenes',
            'destacado' => 'Visibilidad en catálogo',
            'version' => 'Versión del producto',
            'caracteristicas' => 'Detalles adicionales',
        ];
        if (isset($aliasReservados[$reservado])) $nombre = $aliasReservados[$reservado];
        $ficha[$nombre] = $valor;
    }
    return json_encode($ficha, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function guardarFichaWeb(): void
{
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) responder(false, 'Producto inválido.');
    $datos = json_decode((string)($_POST['ficha'] ?? ''), true);
    if (!is_array($datos) || json_last_error() !== JSON_ERROR_NONE) responder(false, 'Los datos de la ficha no tienen un formato válido.');
    if (!is_array($datos['caracteristicas'] ?? [] ) || !is_array($datos['color_ids'] ?? [])) responder(false, 'Las características o los colores tienen un formato inválido.');
    $destacado = filter_var($datos['destacado'] ?? false, FILTER_VALIDATE_BOOLEAN);

    $caracteristicas = [];
    foreach (($datos['caracteristicas'] ?? []) as $item) {
        if (!is_array($item)) continue;
        $nombre = trim((string)($item['nombre'] ?? ''));
        $valor = trim((string)($item['valor'] ?? ''));
        if ($nombre === '' && $valor === '') continue;
        if ($nombre === '' || $valor === '') responder(false, 'Completa el nombre y valor de cada característica.');
        if (mb_strlen($nombre) > 80 || mb_strlen($valor) > 120) responder(false, 'Una característica supera el límite de caracteres permitido.');
        $caracteristicas[] = ['nombre' => $nombre, 'valor' => $valor];
    }
    if (count($caracteristicas) > 40) responder(false, 'Puedes registrar hasta 40 características por producto.');

    $conectar = conectar_oll_BD();
    $actual = executeQuery($conectar, "
        SELECT img_ruta, js_caracteristicas FROM producto WHERE id = :id AND activo IS TRUE
    ", ['id' => $id]);
    if (!$actual) responder(false, 'No se encontró el producto activo.');
    $fichaAnterior = decodificarFichaWeb($actual[0]['js_caracteristicas'] ?? null);
    $imagenesAnteriores = $fichaAnterior['imagenes'];
    $principalActual = trim((string)($actual[0]['img_ruta'] ?? ''));
    $imagenesPermitidas = [];
    if ($principalActual !== '') $imagenesPermitidas[] = ['url' => $principalActual];
    foreach ($imagenesAnteriores as $imagen) {
        $url = trim((string)($imagen['url'] ?? ''));
        if ($url !== '' && !in_array($url, array_column($imagenesPermitidas, 'url'), true)) $imagenesPermitidas[] = ['url' => $url];
    }

    $mantenerRaw = json_decode((string)($_POST['imagenes_mantener'] ?? '[]'), true);
    if (!is_array($mantenerRaw)) responder(false, 'La selección de imágenes no es válida.');
    $mantener = array_values(array_unique(array_filter(array_map('strval', $mantenerRaw))));
    $imagenes = array_values(array_filter($imagenesPermitidas, static fn($img) => in_array($img['url'], $mantener, true)));

    $nuevasImagenes = [];
    if (isset($_FILES['imagenes']) && is_array($_FILES['imagenes']['name'])) {
        $cantidadNuevas = count(array_filter($_FILES['imagenes']['name'], static fn($n) => $n !== ''));
        if (count($imagenes) + $cantidadNuevas > 12) responder(false, 'Cada producto puede tener hasta 12 imágenes.');
        foreach ($_FILES['imagenes']['name'] as $i => $nombreArchivo) {
            if ($nombreArchivo === '') continue;
            $error = $_FILES['imagenes']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            $tmp = $_FILES['imagenes']['tmp_name'][$i] ?? '';
            $size = (int)($_FILES['imagenes']['size'][$i] ?? 0);
            if ($error !== UPLOAD_ERR_OK || !$tmp || $size > 5 * 1024 * 1024 || @getimagesize($tmp) === false) {
                responder(false, 'Una imagen no es válida o supera los 5 MB. Usa JPG, PNG o WEBP.');
            }
            $mime = mime_content_type($tmp) ?: '';
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) responder(false, 'Usa imágenes JPG, PNG o WEBP.');
            $subida = subirImagenACloudinary($tmp, basename((string)$nombreArchivo), 'productos/fichas');
            $nuevasImagenes[] = ['url' => $subida['url']];
        }
    }
    $imagenes = array_merge($imagenes, $nuevasImagenes);
    if (count($imagenes) > 12) responder(false, 'Cada producto puede tener hasta 12 imágenes.');

    $principalToken = (string)($_POST['imagen_principal'] ?? '');
    $principalUrl = '';
    if (str_starts_with($principalToken, 'new:')) {
        $indice = (int)substr($principalToken, 4);
        $principalUrl = $nuevasImagenes[$indice]['url'] ?? '';
    } elseif ($principalToken !== '') {
        foreach ($imagenes as $imagen) if (hash_equals($imagen['url'], $principalToken)) { $principalUrl = $imagen['url']; break; }
    }
    if ($principalUrl === '' && $imagenes) $principalUrl = $imagenes[0]['url'];
    if ($principalUrl !== '') {
        usort($imagenes, static fn($a, $b) => ($a['url'] === $principalUrl ? 0 : 1) <=> ($b['url'] === $principalUrl ? 0 : 1));
    }

    $idsColor = array_values(array_unique(array_filter(array_map('intval', $datos['color_ids'] ?? []), static fn($n) => $n > 0)));
    $colores = [];
    if ($idsColor) {
        $placeholders = [];
        $params = [];
        foreach ($idsColor as $i => $colorId) { $key = 'c' . $i; $placeholders[] = ':' . $key; $params[$key] = $colorId; }
        $colores = executeQuery($conectar, 'SELECT id, nombre, rgb FROM color WHERE deleted_at IS NULL AND id IN (' . implode(',', $placeholders) . ') ORDER BY nombre', $params);
        if (count($colores) !== count($idsColor)) responder(false, 'Uno de los colores seleccionados ya no está disponible.');
        $colores = array_map(static fn($c) => ['color_id' => (int)$c['id'], 'nombre' => $c['nombre'], 'rgb' => $c['rgb']], $colores);
    }

    $jsonFicha = codificarFichaWeb($imagenes, $colores, $caracteristicas, $destacado);
    $ficha = ['imagenes' => $imagenes, 'colores' => $colores, 'caracteristicas' => $caracteristicas, 'destacado' => $destacado];
    executeQuery($conectar, "
        UPDATE producto SET img_ruta = :principal,
            js_caracteristicas = CAST(:ficha AS jsonb),
            updated_at = NOW()
        WHERE id = :id
    ", ['principal' => $principalUrl !== '' ? $principalUrl : null, 'ficha' => $jsonFicha, 'id' => $id]);

    foreach ($imagenesPermitidas as $imagen) {
        if (!in_array($imagen['url'], array_column($imagenes, 'url'), true)) borrarImagenProductoArchivo($imagen['url']);
    }
    responder(true, 'Ficha del producto guardada.', ['ficha' => $ficha, 'img_ruta' => $principalUrl]);
}

/**
 * Sube la foto del producto (si vino una en $_FILES['imagen']) y devuelve la
 * ruta relativa (RUTA_WEB_IMAGENES_PRODUCTO . nombre) a guardar en
 * producto.img_ruta. Devuelve null si no vino archivo nuevo.
 * Mismo patrón que subirComprobante() en clssCompra.php.
 */
function subirImagenProducto(): ?string
{
    if (empty($_FILES['imagen']) || $_FILES['imagen']['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $archivo = $_FILES['imagen'];

    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        responder(false, 'Error al subir la imagen (código ' . $archivo['error'] . ').');
    }
    if ($archivo['size'] > 5 * 1024 * 1024) {
        responder(false, 'La imagen no puede pesar más de 5MB.');
    }

    $extension = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    $permitidas = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($extension, $permitidas, true)) {
        responder(false, 'Formato de imagen no permitido. Usa JPG, PNG o WEBP.');
    }
    if (@getimagesize($archivo['tmp_name']) === false) {
        responder(false, 'El archivo subido no es una imagen válida.');
    }

    $subida = subirImagenACloudinary($archivo['tmp_name'], $archivo['name'], 'productos');
    return $subida['url'];
}

/** Suma stock al producto y registra el ingreso en historial y kardex. */
function agregarStockProducto(): void
{
    $productoId = (int)($_POST['producto_id'] ?? 0);
    $cantidadInput = trim((string)($_POST['cantidad_ingreso'] ?? ''));
    $stockMinimoInput = trim((string)($_POST['stock_minimo'] ?? ''));
    $stockMaximoInput = trim((string)($_POST['stock_maximo'] ?? ''));

    if ($productoId <= 0) responder(false, 'Producto inválido.');
    if ($cantidadInput === '' || !is_numeric($cantidadInput) || !is_finite((float)$cantidadInput) || (float)$cantidadInput <= 0 || (float)$cantidadInput > 999999.99) {
        responder(false, 'La cantidad a ingresar debe ser mayor a cero y no superar 999999.99.');
    }
    foreach (['stock_minimo' => $stockMinimoInput, 'stock_maximo' => $stockMaximoInput] as $campo => $valor) {
        if ($valor === '' || !is_numeric($valor) || !is_finite((float)$valor) || (float)$valor < 0 || (float)$valor > 999999.99) responder(false, 'Ingresa cantidades válidas entre 0 y 999999.99.');
    }

    $cantidadIngreso = round((float)$cantidadInput, 2);
    $stockMinimo = round((float)$stockMinimoInput, 2);
    $stockMaximo = round((float)$stockMaximoInput, 2);
    if ($cantidadIngreso <= 0) responder(false, 'La cantidad ingresada es menor a la precisión admitida para el stock (0.01).');
    if ($stockMaximo > 0 && $stockMaximo < $stockMinimo) {
        responder(false, 'El stock máximo debe ser mayor o igual al mínimo, o 0 para no definir máximo.');
    }

    $conectar = conectar_oll_BD();
    try {
        $conectar->beginTransaction();
        $stmt = $conectar->prepare('SELECT id, codigo, descripcion, stock, js_hs_stock FROM producto WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $productoId]);
        $producto = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$producto) throw new RuntimeException('Producto no encontrado.');

        $stockAnterior = round((float)($producto['stock'] ?? 0), 2);
        $stockNuevo = round($stockAnterior + $cantidadIngreso, 2);
        $historial = json_decode((string)($producto['js_hs_stock'] ?? '[]'), true);
        if (!is_array($historial)) $historial = [];
        $eventoHistorial = [
            'tipo' => 'INGRESO_MANUAL',
            'cantidad' => $cantidadIngreso,
            'stock_anterior' => $stockAnterior,
            'stock_posterior' => $stockNuevo,
            'fecha' => date(DATE_ATOM),
            'usuario_id' => (int)($_SESSION['usuario_id'] ?? 0),
            'usuario' => (string)($_SESSION['nombre_usuario'] ?? $_SESSION['usuario'] ?? ''),
        ];
        $historial[] = $eventoHistorial;
        $actualizar = $conectar->prepare('
            UPDATE producto
            SET stock = :stock, stock_minimo = :minimo, stock_maximo = :maximo,
                js_hs_stock = CAST(:historial AS jsonb), updated_at = NOW()
            WHERE id = :id
        ');
        $actualizar->execute([
            'stock' => $stockNuevo,
            'minimo' => $stockMinimo,
            'maximo' => $stockMaximo,
            'historial' => json_encode($historial, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'id' => $productoId,
        ]);

        $movimiento = $conectar->prepare('
            INSERT INTO movimiento_inventario
                (producto_id, empaquetado_id, fecha, tipo, es_traslado, cantidad, cantidad_anterior, cantidad_posterior, js_venta_id, created_at)
            VALUES
                (:producto_id, NULL, CURRENT_DATE, \'ENTRADA\', FALSE, :cantidad, :anterior, :posterior, CAST(:evento AS jsonb), NOW())
        ');
        $movimiento->execute([
            'producto_id' => $productoId,
            'cantidad' => $cantidadIngreso,
            'anterior' => $stockAnterior,
            'posterior' => $stockNuevo,
            'evento' => json_encode([[
                'tipo' => 'ingreso_manual_producto',
                'cantidad' => $cantidadIngreso,
                'stock_anterior' => $stockAnterior,
                'stock_posterior' => $stockNuevo,
                'fecha' => $eventoHistorial['fecha'],
                'usuario_id' => $eventoHistorial['usuario_id'],
                'usuario' => $eventoHistorial['usuario'],
            ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $conectar->commit();
        responder(true, 'Stock aumentado y movimiento registrado correctamente.', ['stock' => $stockNuevo, 'cantidad_ingreso' => $cantidadIngreso]);
    } catch (Throwable $e) {
        if ($conectar->inTransaction()) $conectar->rollBack();
        error_log('Error agregando stock de producto: ' . $e->getMessage());
        responder(false, $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo agregar stock.');
    }
}

/** Corrige el saldo según conteo físico y deja la diferencia trazada. */
function ajustarStockProducto(): void
{
    $productoId = (int)($_POST['producto_id'] ?? 0);
    $stockFinalInput = trim((string)($_POST['stock_final'] ?? ''));
    if ($productoId <= 0) responder(false, 'Producto inválido.');
    if ($stockFinalInput === '' || !is_numeric($stockFinalInput) || !is_finite((float)$stockFinalInput) || (float)$stockFinalInput < 0 || (float)$stockFinalInput > 999999.99) {
        responder(false, 'Ingresa un conteo final válido entre 0 y 999999.99.');
    }

    $stockFinal = round((float)$stockFinalInput, 2);
    $conectar = conectar_oll_BD();
    try {
        $conectar->beginTransaction();
        $stmt = $conectar->prepare('SELECT id, stock, js_hs_stock FROM producto WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $productoId]);
        $producto = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$producto) throw new RuntimeException('Producto no encontrado.');

        $stockAnterior = round((float)($producto['stock'] ?? 0), 2);
        $diferencia = round($stockFinal - $stockAnterior, 2);
        if (abs($diferencia) < 0.005) {
            $conectar->commit();
            responder(true, 'El conteo coincide con el stock actual; no hubo cambios.', ['stock' => $stockAnterior]);
        }

        $historial = json_decode((string)($producto['js_hs_stock'] ?? '[]'), true);
        if (!is_array($historial)) $historial = [];
        $eventoHistorial = [
            'tipo' => 'AJUSTE_CONTEO_FISICO',
            'cantidad' => abs($diferencia),
            'diferencia' => $diferencia,
            'stock_anterior' => $stockAnterior,
            'stock_posterior' => $stockFinal,
            'fecha' => date(DATE_ATOM),
            'usuario_id' => (int)($_SESSION['usuario_id'] ?? 0),
            'usuario' => (string)($_SESSION['nombre_usuario'] ?? $_SESSION['usuario'] ?? ''),
        ];
        $historial[] = $eventoHistorial;
        $actualizar = $conectar->prepare('UPDATE producto SET stock = :stock, js_hs_stock = CAST(:historial AS jsonb), updated_at = NOW() WHERE id = :id');
        $actualizar->execute([
            'stock' => $stockFinal,
            'historial' => json_encode($historial, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'id' => $productoId,
        ]);

        $movimiento = $conectar->prepare('
            INSERT INTO movimiento_inventario
                (producto_id, empaquetado_id, fecha, tipo, es_traslado, cantidad, cantidad_anterior, cantidad_posterior, js_venta_id, created_at)
            VALUES
                (:producto_id, NULL, CURRENT_DATE, :tipo, FALSE, :cantidad, :anterior, :posterior, CAST(:evento AS jsonb), NOW())
        ');
        $movimiento->execute([
            'producto_id' => $productoId,
            'tipo' => $diferencia > 0 ? 'ENTRADA' : 'SALIDA',
            'cantidad' => abs($diferencia),
            'anterior' => $stockAnterior,
            'posterior' => $stockFinal,
            'evento' => json_encode([[
                'tipo' => 'ajuste_conteo_producto',
                'cantidad' => abs($diferencia),
                'diferencia' => $diferencia,
                'stock_anterior' => $stockAnterior,
                'stock_posterior' => $stockFinal,
                'fecha' => $eventoHistorial['fecha'],
                'usuario_id' => $eventoHistorial['usuario_id'],
                'usuario' => $eventoHistorial['usuario'],
            ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $conectar->commit();
        responder(true, 'Conteo ajustado y diferencia registrada en el kardex.', ['stock' => $stockFinal, 'diferencia' => $diferencia]);
    } catch (Throwable $e) {
        if ($conectar->inTransaction()) $conectar->rollBack();
        error_log('Error ajustando conteo de stock de producto: ' . $e->getMessage());
        responder(false, $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo ajustar el conteo de stock.');
    }
}

function borrarImagenProductoArchivo(?string $url): void
{
    borrarImagenCloudinary($url);
}
function guardarProducto()
{
    $conectar           = conectar_oll_BD();
    $id                 = intval($_POST['id'] ?? 0);
    $codigo             = strtoupper(trim($_POST['codigo'] ?? ''));
    $descripcion        = strtoupper(trim($_POST['descripcion'] ?? ''));
    $unidad_venta_id    = intval($_POST['unidad_venta_id'] ?? 0);
    $cant_equivale      = is_numeric($_POST['cant_equivale'] ?? '') ? floatval($_POST['cant_equivale']) : null;
    $unidad_equivale_id = intval($_POST['unidad_equivale_id'] ?? 0) ?: null;
    $peso_unitario_g    = is_numeric($_POST['peso_unitario_g'] ?? '') ? floatval($_POST['peso_unitario_g']) : null;
    $eliminarImagen     = ($_POST['eliminar_imagen'] ?? '') === '1';

    // ── Validaciones ──────────────────────────────────────────────────────────
    if (empty($codigo))          responder(false, 'El código es obligatorio.');
    if (empty($descripcion))     responder(false, 'La descripción es obligatoria.');
    if ($unidad_venta_id <= 0)   responder(false, 'Selecciona la unidad de venta.');

    // Código único (excluyendo el propio registro si es edición)
    $chk = executeQuery(
        $conectar,
        "SELECT id FROM producto WHERE LOWER(codigo) = LOWER(:cod) AND id <> :id",
        ['cod' => $codigo, 'id' => $id]
    );
    if (!empty($chk)) responder(false, 'Ya existe un producto con ese código.');

    // Se procesa la imagen ANTES del insert/update: si algo falla en la
    // validación del archivo, subirImagenProducto() corta con responder()
    // y no se llega a tocar la fila del producto.
    $rutaNuevaImagen = subirImagenProducto(); // null si no vino archivo nuevo

    if ($id === 0) {
        $result = executeQuery($conectar, "
            INSERT INTO producto
                (codigo, descripcion, unidad_venta_id, cant_equivale, unidad_equivale_id, peso_unitario_g, img_ruta, activo)
            VALUES (:cod, :desc, :uv, :ceq, :ueq, :peso, :img, TRUE)
            RETURNING id
        ", [
            'cod'  => $codigo,
            'desc' => $descripcion,
            'uv'   => $unidad_venta_id,
            'ceq'  => $cant_equivale,
            'ueq'  => $unidad_equivale_id,
            'peso' => $peso_unitario_g,
            'img'  => $rutaNuevaImagen,
        ]);
        $nuevo_id = $result[0]['id'] ?? null;
        responder(true, 'Producto creado correctamente.', ['id' => $nuevo_id, 'modo' => 'crear']);
    } else {
        // Se necesita la imagen actual para poder borrar el archivo físico
        // viejo si se reemplaza o se elimina.
        $actual = executeQuery($conectar, "SELECT img_ruta, js_caracteristicas FROM producto WHERE id = :id", ['id' => $id]);
        if (empty($actual)) {
            if ($rutaNuevaImagen !== null) borrarImagenProductoArchivo($rutaNuevaImagen);
            responder(false, 'Producto no encontrado.');
        }
        $imagenActual = $actual[0]['img_ruta'] ?? null;

        $imagenFinal = $imagenActual;
        if ($rutaNuevaImagen !== null) {
            // Subieron una foto nueva: reemplaza a la anterior.
            borrarImagenProductoArchivo($imagenActual);
            $imagenFinal = $rutaNuevaImagen;
        } elseif ($eliminarImagen) {
            // Pidieron quitar la foto sin reemplazarla.
            borrarImagenProductoArchivo($imagenActual);
            $imagenFinal = null;
        }

        // Mantiene la imagen principal del formulario básico sincronizada con
        // la galería administrada desde Fichas para la web.
        $fichaWeb = decodificarFichaWeb($actual[0]['js_caracteristicas'] ?? null);
        $galeria = $fichaWeb['imagenes'];
        if ($rutaNuevaImagen !== null || $eliminarImagen) {
            $galeria = array_values(array_filter($galeria, static function ($imagen) use ($imagenActual) {
                return is_array($imagen) && !empty($imagen['url']) && $imagen['url'] !== $imagenActual;
            }));
            if ($rutaNuevaImagen !== null) array_unshift($galeria, ['url' => $imagenFinal]);
        }
        $fichaWeb['imagenes'] = $galeria;
        $fichaWebJson = codificarFichaWeb($fichaWeb['imagenes'], $fichaWeb['colores'], $fichaWeb['caracteristicas'], $fichaWeb['destacado']);

        executeQuery($conectar, "
            UPDATE producto SET
                codigo = :cod,
                descripcion = :desc,
                unidad_venta_id = :uv,
                cant_equivale = :ceq,
                unidad_equivale_id = :ueq,
                peso_unitario_g = :peso,
                img_ruta = :img,
                js_caracteristicas = CAST(:ficha_web AS jsonb),
                updated_at = NOW()
            WHERE id = :id
        ", [
            'cod'  => $codigo,
            'desc' => $descripcion,
            'uv'   => $unidad_venta_id,
            'ceq'  => $cant_equivale,
            'ueq'  => $unidad_equivale_id,
            'peso' => $peso_unitario_g,
            'img'  => $imagenFinal,
            'ficha_web' => $fichaWebJson,
            'id'   => $id,
        ]);
        responder(true, 'Producto actualizado correctamente.', ['id' => $id, 'modo' => 'editar']);
    }
}

/**
 * Guarda la configuración de un producto por cada molde asociado.
 * Se recibe un JSON (string) con un array de objetos:
 * [
 *   {
 *     "molde_id": 2,
 *     "molde": "molde 1",
 *     "necesita_ensamblaje": "sí" | "no",
 *     "categoria_material_id": 1, (requerido para un molde compartido que va directo a empaquetado)
 *     "salida_produccion_unidad_medida_id": 1,   "salida_produccion": "unidades",
 *     "salida_merma_unidad_medida_id": 1,        "salida_merma": "unidades"
 *   },
 *   ...
 * ]
 * Se sobreescribe por completo el arreglo (siempre se manda el set completo
 * de moldes del producto desde el front).
 *
 * Además se recibe un JSON (string) con la configuración a nivel PRODUCTO
 * (no por molde), guardado en producto.js_configuracion_empaquetado:
 * {
 *   "se_vende_por_unidad_medida_id": 5,
 *   "salida_empaquetado_unidad_medida_id": 1,
 *   "salida_ensamblaje_unidad_medida_id": 1   (solo si algún molde necesita ensamblaje)
 * }
 */
function guardarConfigProducto()
{
    $conectar        = conectar_oll_BD();
    $producto_id     = intval($_POST['producto_id'] ?? 0);
    $configJson      = $_POST['configuraciones'] ?? '[]';
    $empaquetadoJson = $_POST['configuracion_venta'] ?? '{}';

    if (!$producto_id) responder(false, 'Producto inválido.');

    $configuraciones = json_decode($configJson, true);
    if (!is_array($configuraciones)) responder(false, 'Formato de configuración inválido.');

    // Un mismo molde no puede aparecer dos veces en la config del producto.
    $moldeIdsVistos = [];
    foreach ($configuraciones as $c) {
        $mid = $c['molde_id'] ?? null;
        if ($mid === null) continue;
        if (in_array($mid, $moldeIdsVistos, true)) {
            responder(false, 'El molde "' . ($c['molde'] ?? $mid) . '" aparece más de una vez en la configuración.');
        }
        $moldeIdsVistos[] = $mid;
    }

    $configuracionEmpaquetado = json_decode($empaquetadoJson, true);
    if (!is_array($configuracionEmpaquetado)) responder(false, 'Formato de configuración de empaquetado inválido.');
    $configuracionEmpaquetado['requiere_maquina_ensamblaje']  = !empty($configuracionEmpaquetado['requiere_maquina_ensamblaje']);
    $configuracionEmpaquetado['requiere_maquina_empaquetado'] = !empty($configuracionEmpaquetado['requiere_maquina_empaquetado']);
    $configuracionEmpaquetado['permitir_colores_mixtos_ensamblaje'] = !empty($configuracionEmpaquetado['permitir_colores_mixtos_ensamblaje']);
    $configuracionEmpaquetado['conversion_peso_a_unidad'] = !empty($configuracionEmpaquetado['conversion_peso_a_unidad']);
    if ($configuracionEmpaquetado['conversion_peso_a_unidad']) {
        $configuracionEmpaquetado['unidades_por_bolsa'] = intval($configuracionEmpaquetado['unidades_por_bolsa'] ?? 0);
        $configuracionEmpaquetado['bolsas_por_paquete'] = intval($configuracionEmpaquetado['bolsas_por_paquete'] ?? 0);
        if ($configuracionEmpaquetado['unidades_por_bolsa'] <= 0 || $configuracionEmpaquetado['bolsas_por_paquete'] <= 0) {
            responder(false, 'Configura las unidades por bolsa y las bolsas por paquete.');
        }
    }

    $existe = executeQuery($conectar, "SELECT id FROM producto WHERE id = :id", ['id' => $producto_id]);
    if (empty($existe)) responder(false, 'Producto no encontrado.');

    if (empty($configuracionEmpaquetado['se_vende_por_unidad_medida_id'])) {
        responder(false, 'Falta "Se vende por" para el producto.');
    }
    if (empty($configuracionEmpaquetado['salida_empaquetado_unidad_medida_id'])) {
        responder(false, 'Falta "Salida en Empaquetado" para el producto.');
    }

    // Reglas de empaquetado por producto
    $modoDistribucion = $configuracionEmpaquetado['modo_distribucion_color'] ?? 'libre';
    if (!in_array($modoDistribucion, ['libre', 'uniforme'], true)) {
        responder(false, 'Modo de distribución de colores inválido.');
    }
    $granularidadColor = intval($configuracionEmpaquetado['granularidad_color'] ?? 1);
    if (!in_array($granularidadColor, [1, 12], true)) {
        responder(false, 'Granularidad de color inválida (debe ser 1 o 12).');
    }
    $requiereConversionPeso = !empty($configuracionEmpaquetado['conversion_peso_a_unidad']);
    if ($requiereConversionPeso) {
        $prodPeso = executeQuery($conectar, "SELECT peso_unitario_g FROM producto WHERE id = :id", ['id' => $producto_id]);
        if (empty($prodPeso[0]['peso_unitario_g'])) {
            responder(false, 'Este producto requiere conversión de peso a unidad en Empaquetado, pero no tiene "Peso unitario (g)" configurado. Complétalo en los datos generales del producto primero.');
        }
    }

    // "Salida en Ensamblaje" solo es obligatoria si algún molde necesita ensamblaje.
    $algunMoldeNecesitaEnsamblaje = false;
    foreach ($configuraciones as $c) {
        if (($c['necesita_ensamblaje'] ?? 'no') === 'sí') {
            $algunMoldeNecesitaEnsamblaje = true;
            break;
        }
    }
    if ($algunMoldeNecesitaEnsamblaje && empty($configuracionEmpaquetado['salida_ensamblaje_unidad_medida_id'])) {
        responder(false, 'Falta "Salida en Ensamblaje" para el producto.');
    }

    // Validación de cada fila (una por molde)
    $moldesCompartidos = []; // ids de moldes que comparten varios productos
    foreach ($configuraciones as $c) {
        if (empty($c['molde_id'])) responder(false, 'Falta el molde en una de las configuraciones.');
        if (empty($c['salida_produccion_unidad_medida_id'])) responder(false, 'Falta "Salida en Producción" para el molde "' . ($c['molde'] ?? '') . '".');
        if (empty($c['salida_merma_unidad_medida_id']))      responder(false, 'Falta "Salida de Merma" para el molde "' . ($c['molde'] ?? '') . '".');

        $relacionMolde = executeQuery($conectar, "
            SELECT COUNT(*)::int AS productos
            FROM molde m, jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
            WHERE m.id = :molde_id
        ", ['molde_id' => (int) $c['molde_id']]);
        $esMoldeCompartido = (int) ($relacionMolde[0]['productos'] ?? 0) > 1;

        if ($esMoldeCompartido && ($c['necesita_ensamblaje'] ?? 'no') !== 'sí') {
            $categoriaMapeoId = (int)($c['categoria_material_id'] ?? 0);
            if ($categoriaMapeoId <= 0) {
                responder(false, 'El molde compartido "' . ($c['molde'] ?? '') . '" necesita una categoría de material para identificar el producto final que irá directo a Empaquetado.');
            }
            $categoriaValida = executeQuery($conectar, "
                SELECT id FROM categoria_material
                WHERE id = :id AND deleted_at IS NULL
            ", ['id' => $categoriaMapeoId]);
            if (empty($categoriaValida)) {
                responder(false, 'La categoría de material configurada para el molde compartido no existe o está inactiva.');
            }
        }
        if ($esMoldeCompartido) {
            $moldesCompartidos[] = (int) $c['molde_id'];
        }
    }

    // Se conserva el created_at de cada fila si ya existía antes (misma molde_id)
    $actual = executeQuery($conectar, "SELECT js_configuracion FROM producto WHERE id = :id", ['id' => $producto_id]);
    $configAnterior = json_decode($actual[0]['js_configuracion'] ?? '[]', true) ?: [];
    $creadosPorMolde = [];
    foreach ($configAnterior as $prev) {
        if (!empty($prev['molde_id'])) {
            $creadosPorMolde[$prev['molde_id']] = $prev['created_at'] ?? null;
        }
    }

    $ahora = date('Y-m-d H:i:s');
    foreach ($configuraciones as &$c) {
        $c['created_at'] = $creadosPorMolde[$c['molde_id']] ?? $ahora;
        $c['updated_at'] = $ahora;
        $c['complementa_a'] = is_array($c['complementa_a'] ?? null)
            ? array_values(array_filter($c['complementa_a'], fn($p) => !empty($p['producto_id'])))
            : [];
    }
    unset($c);

    $jsConfiJson       = json_encode($configuraciones, JSON_UNESCAPED_UNICODE);
    $jsEmpaquetadoJson = json_encode($configuracionEmpaquetado, JSON_UNESCAPED_UNICODE);

    executeQuery($conectar, "
        UPDATE producto SET
            js_configuracion             = :js_configuracion,
            js_configuracion_empaquetado = :js_configuracion_empaquetado,
            updated_at = NOW()
        WHERE id = :id
    ", [
        'js_configuracion'             => $jsConfiJson,
        'js_configuracion_empaquetado' => $jsEmpaquetadoJson,
        'id'                           => $producto_id,
    ]);

    // Sincroniza Salida en Producción y Salida de Merma en los demás productos
    // que comparten cada molde compartido de esta configuración.
    foreach ($configuraciones as $c) {
        if (!in_array((int) $c['molde_id'], $moldesCompartidos, true)) continue;

        executeQuery($conectar, "
            UPDATE producto pr
            SET js_configuracion = (
                    SELECT jsonb_agg(
                        CASE WHEN (item->>'molde_id')::bigint = :molde_id
                            THEN item || jsonb_build_object(
                                'salida_produccion_unidad_medida_id', CAST(:prod_id AS integer),
                                'salida_produccion',                  CAST(:prod_nom AS text),
                                'salida_merma_unidad_medida_id',      CAST(:merma_id AS integer),
                                'salida_merma',                       CAST(:merma_nom AS text),
                                'updated_at',                         CAST(:ahora AS text)
                            )
                            ELSE item END
                    )
                    FROM jsonb_array_elements(pr.js_configuracion) AS item
                ),
                updated_at = NOW()
            WHERE pr.id <> :producto_id
              AND EXISTS (
                  SELECT 1 FROM jsonb_array_elements(COALESCE(pr.js_configuracion, '[]'::jsonb)) i
                  WHERE (i->>'molde_id')::bigint = :molde_id
              )
        ", [
            'molde_id'    => (int) $c['molde_id'],
            'prod_id'     => (int) $c['salida_produccion_unidad_medida_id'],
            'prod_nom'    => $c['salida_produccion'] ?? '',
            'merma_id'    => (int) $c['salida_merma_unidad_medida_id'],
            'merma_nom'   => $c['salida_merma'] ?? '',
            'ahora'       => $ahora,
            'producto_id' => $producto_id,
        ]);
    }

    responder(true, 'Configuración guardada correctamente.', ['producto_id' => $producto_id]);
}

/** Guarda la receta de armado en producto.js_configuracion_armado (jsonb[]). */
function guardarConfigArmadoProducto(): void
{
    $conectar = conectar_oll_BD();
    $productoId = (int)($_POST['producto_id'] ?? 0);
    $config = json_decode($_POST['configuracion_armado'] ?? '[]', true);
    if ($productoId <= 0 || !is_array($config)) responder(false, 'Producto o configuración de armado inválidos.');

    $producto = executeQuery($conectar, 'SELECT id FROM producto WHERE id = :id AND activo = TRUE', ['id' => $productoId]);
    if (empty($producto)) responder(false, 'El producto no existe o está inactivo.');

    $normalizada = [];
    $componentesVistos = [];
    foreach ($config as $fila) {
        if (!is_array($fila)) responder(false, 'Hay una configuración de componente con formato incorrecto.');
        $tipo = strtolower(trim((string)($fila['tipo_componente'] ?? (isset($fila['producto_id']) ? 'producto' : 'molde'))));
        $moldeId = (int)($fila['molde_id'] ?? 0);
        $componenteProductoId = (int)($fila['producto_id'] ?? 0);
        $unidadId = (int)($fila['unidad_id'] ?? 0);
        $cantidad = $fila['cantidad_a_utilizar'] ?? null;
        $peso = $fila['peso_molde'] ?? null;
        $unidadPeso = strtoupper(trim((string)($fila['unidad_peso_molde'] ?? '')));
        if (!in_array($tipo, ['molde', 'producto'], true) || ($tipo === 'molde' && $moldeId <= 0) || ($tipo === 'producto' && ($componenteProductoId <= 0 || $componenteProductoId === $productoId)) || $unidadId <= 0 || !is_numeric($cantidad) || (float)$cantidad <= 0 || ($peso !== null && $peso !== '' && (!is_numeric($peso) || (float)$peso <= 0))) {
            responder(false, 'Cada componente debe tener molde o producto, unidad y cantidad válidos. El peso es opcional, pero si se indica debe ser mayor a cero.');
        }
        $tienePeso = $peso !== null && $peso !== '';
        if ($tienePeso && !in_array($unidadPeso, ['GRAMOS', 'KILOGRAMOS'], true)) responder(false, 'La unidad del peso del componente debe ser gramos o kilogramos.');
        $componenteId = $tipo === 'molde' ? $moldeId : $componenteProductoId;
        $claveComponente = $tipo . ':' . $componenteId;
        if (isset($componentesVistos[$claveComponente])) responder(false, 'No repitas el mismo componente; agrega sus cantidades en una sola configuración.');
        $componentesVistos[$claveComponente] = true;

        if ($tipo === 'molde') {
            $componente = executeQuery($conectar, "
                SELECT m.id, m.nombre
                FROM molde m
                WHERE m.id = :molde_id AND m.deleted_at IS NULL
                  AND EXISTS (
                    SELECT 1 FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
                    WHERE NULLIF(rel->>'producto_id','')::bigint = :producto_id
                  )
            ", ['molde_id' => $moldeId, 'producto_id' => $productoId]);
            if (empty($componente)) responder(false, 'El molde seleccionado no está activo o no está asociado a este producto.');
            $nombreComponente = $componente[0]['nombre'];
        } else {
            $componente = executeQuery($conectar, 'SELECT id, descripcion FROM producto WHERE id = :id AND activo = TRUE', ['id' => $componenteProductoId]);
            if (empty($componente)) responder(false, 'El producto componente no existe o está inactivo.');
            $nombreComponente = $componente[0]['descripcion'];
        }

        $unidad = executeQuery($conectar, 'SELECT id, nombre_corto FROM unidad_medida WHERE id = :id AND deleted_at IS NULL', ['id' => $unidadId]);
        if (empty($unidad)) responder(false, 'La unidad de cantidad seleccionada no está activa.');
        $normalizada[] = array_merge([
            'tipo_componente' => $tipo,
            'componente' => $nombreComponente,
            'unidad_me' => $unidad[0]['nombre_corto'],
            'unidad_id' => $unidadId,
            'cantidad_a_utilizar' => (float)$cantidad,
            'unidad_peso_molde' => $tienePeso ? $unidadPeso : null,
            'peso_molde' => $tienePeso ? (float)$peso : null,
        ], $tipo === 'molde'
            ? ['molde' => $nombreComponente, 'molde_id' => $moldeId]
            : ['producto' => $nombreComponente, 'producto_id' => $componenteProductoId]);
    }

    $json = json_encode($normalizada, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    executeQuery($conectar, "
        UPDATE producto
        SET js_configuracion_armado = ARRAY(
                SELECT item FROM jsonb_array_elements(CAST(:config AS jsonb)) AS cfg(item)
            ),
            updated_at = NOW()
        WHERE id = :id
    ", ['config' => $json, 'id' => $productoId]);

    responder(true, 'Configuración de armado guardada.', ['producto_id' => $productoId, 'configuracion_armado' => $normalizada]);
}
// Soft delete: no se borra físicamente, solo se marca activo = FALSE.
function eliminarProducto()
{
    $conectar = conectar_oll_BD();
    $id       = intval($_POST['id'] ?? 0);
    if (!$id) responder(false, 'ID inválido.');

    $existe = executeQuery($conectar, "SELECT id, activo FROM producto WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Producto no encontrado.');
    if ($existe[0]['activo'] === false) responder(false, 'Este producto ya estaba inactivo.');

    executeQuery(
        $conectar,
        "UPDATE producto SET activo = FALSE, updated_at = NOW() WHERE id = :id",
        ['id' => $id]
    );
    responder(true, 'Producto desactivado correctamente.');
}

function reactivarProducto()
{
    $conectar = conectar_oll_BD();
    $id       = intval($_POST['id'] ?? 0);
    if (!$id) responder(false, 'ID inválido.');

    $existe = executeQuery($conectar, "SELECT id, activo FROM producto WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Producto no encontrado.');
    if ($existe[0]['activo'] === true) responder(false, 'Este producto ya estaba activo.');

    executeQuery(
        $conectar,
        "UPDATE producto SET activo = TRUE, updated_at = NOW() WHERE id = :id",
        ['id' => $id]
    );
    responder(true, 'Producto reactivado correctamente.');
}

// =============================================================================
// HELPER
// =============================================================================

function responder(bool $ok, string $msg, array $extra = []): void
{
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $extra));
    exit;
}
