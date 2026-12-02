<?php
require_once __DIR__ . '/feature_flags.php';

/**
 * controllers/clssProduccion.php
 * Controlador del módulo de Producción (avances de producción)
 *
 * Tablas reales:
 *   operarios (id, nombre_completo, cargo, activo, created_at, updated_at)
 *   molde (id, nombre, forma, producto_id, js_producto, deleted_at, ...)
 *   color (id, nombre, descripcion, rgb, deleted_at, ...)
 *   producto (id, codigo, descripcion, peso_unitario_g, ...)
 *   produccion (id, orden_id -> orden_produccion [ya no se usa, siempre NULL],
 *               operario_id -> operarios, maquina_id -> maquina,
 *               molde_id -> molde, color_id -> color,
 *               cantidad, fecha, fecha_hora_inicio, fecha_hora_fin,
 *               observaciones, es_emergencia [ya no se usa, siempre false],
 *               categoria_material_id -> categoria_material,
 *               created_at, updated_at, deleted_at, js_session, js_historial)
 *   rel_produccion_material (id, produccion_id, material_id,
 *               rel_compra_material_id, cantidad, comentario,
 *               created_at, updated_at, deleted_at, js_session, js_historial)
 *   categoria_material (id, nombre, descripcion, created_at, update_at,
 *               deleted_at, js_session, js_historial)
 *   view_lotes_material_disponible (ver produccion_ddl_ajustado.sql)
 *
 * MODELO:
 *   Cada fila de `produccion` es un AVANCE puntual: quién, cuándo, en qué
 *   máquina, con qué molde y color. Ya NO se registra contra una orden de
 *   producción (la empresa no trabaja con ese flujo), por lo que los
 *   campos `orden_id` y `es_emergencia` se mantienen en la tabla por
 *   compatibilidad pero siempre se guardan como NULL / false.
 *
 *   IMPORTANTE (cambio de significado de `cantidad`): `cantidad` ya NO es
 *   el número de piezas (ganchos) producidas. Ahora representa los
 *   KILOGRAMOS de material insertados en la máquina en este avance. El
 *   número real de piezas se deriva después a partir de esos kg (por
 *   ahora fuera del alcance de este controlador).
 *
 *   CATEGORÍA DE MATERIAL: `categoria_material_id` es opcional y clasifica
 *   el avance (ej. "virgen", "reciclado", "mezcla"), independientemente de
 *   los materiales/lotes puntuales que se consuman en el detalle.
 *
 *   MERMA: se descartó por ahora — el campo `merma_total` ya no se pide
 *   ni se guarda desde este formulario.
 *
 *   REGISTRO DE MERMA (color libre, no ligado al avance): una merma NO
 *   siempre corresponde al color propio del avance donde se registra —
 *   típicamente ocurre en las primeras vueltas tras un cambio de molde o
 *   color, cuando sale una mezcla (ej. "combinado azul y rojo") que no es
 *   ni el color anterior ni el nuevo puro. Por eso `registrarMerma()` ya
 *   no obliga a usar `produccion.color_id`: el usuario elige 0, 1 o varios
 *   colores de la lista y/o escribe una nota libre describiendo la merma.
 *   `produccion_id` solo indica en qué avance se registró (trazabilidad de
 *   cuándo/dónde), no que el material perdido sea "del color de ese
 *   avance". El objetivo es simplemente contabilizar cuánto se perdió,
 *   sin forzar una atribución de color que no aplica.
 *
 *   Cada avance puede consumir uno o varios materiales. El USUARIO ya no
 *   elige el lote de origen: solo indica material + cantidad total, y el
 *   backend reparte esa cantidad automáticamente entre los lotes
 *   disponibles de ese material siguiendo FIFO (más antiguo primero),
 *   generando una o varias líneas en rel_produccion_material según haga
 *   falta. La trazabilidad por lote se conserva en la base de datos, solo
 *   se automatizó la elección para simplificar el formulario.
 *
 * PRODUCTO → MOLDE (selección en cascada):
 *   Un mismo molde puede fabricar más de un producto (por eso existía el
 *   identificador compuesto "unico_molde" tipo "{molde_id}-{producto_id}").
 *   Para no obligar al usuario a leer una lista larga de combinaciones
 *   "MOLDE — PRODUCTO" en un solo select, ahora se elige primero el
 *   PRODUCTO y luego, filtrado por ese producto, el MOLDE. Esto se arma
 *   leyendo `molde.js_producto` (jsonb), que ya lista los productos
 *   asociados a cada molde con la forma:
 *     [{"codigo":"CO","descripcion":"COLGADOR OSITO MULTIUSO","producto_id":3}, ...]
 *   Si en tu base ese JSON usa otras llaves, ajusta buscarProductosMolde()
 *   y buscarMoldesPorProducto() más abajo.
 *
 * DISPONIBILIDAD DE UN LOTE:
 *   disponible = lote.cantidad_base - SUM(cantidad consumida en avances
 *   activos de ese lote). Se calcula en vivo vía view_lotes_material_disponible.
 *
 * REGLAS DE STOCK (material.stock_actual):
 *   - Crear avance      -> RESTA cantidad de cada línea del stock del material.
 *   - Editar avance      -> se eliminan físicamente las líneas anteriores
 *                           (revirtiendo/sumando su cantidad de vuelta al stock)
 *                           y se insertan las líneas nuevas (restando de nuevo).
 *   - Desactivar avance  -> SUMA de vuelta cantidad de cada línea activa al
 *                           stock (revierte el consumo) y hace soft-delete
 *                           de esas líneas y del avance.
 *   - Reactivar avance   -> restaura las líneas y vuelve a RESTAR su
 *                           cantidad del stock.
 *
 * Este controlador NO crea/edita molde, color, producto ni categoria_material
 * (cada uno tiene su propio CRUD en su respectivo clss*.php); aquí solo se
 * listan/consultan para elegir contra qué avance se registra.
 *
 * bd.php y executeQuery.php viven en esta misma carpeta (controllers/).
 */

ob_start();

require_once __DIR__ . '/bd.php';
require_once __DIR__ . '/executeQuery.php';
require_once __DIR__ . '/auditoria.php';   
require_once __DIR__ . '/clssVerificarSession.php'; //esto agregar en todos los controladores que requieran sesión
require_once __DIR__ . '/cloudinaryHelper.php';
iniciarSesionSegura();

if (isset($_POST["accion"])) {
    try {
        controladorProduccion($_POST["accion"]);
    } catch (PDOException $e) {
        error_log("Error de base de datos en clssProduccion.php: " . $e->getMessage());
        responder(false, 'Error de base de datos: ' . $e->getMessage());
    } catch (Throwable $e) {
        error_log("Error inesperado en clssProduccion.php: " . $e->getMessage());
        responder(false, 'Error inesperado en el servidor: ' . $e->getMessage());
    }
}

function controladorProduccion(string $accion): void
{
    $accionesLectura = [
        'LISTARPRODUCCIONES',
        'OBTENERPRODUCCION',
        'BUSCAROPERARIOS',
        'BUSCARMAQUINAS',
        'BUSCARMATERIALESPRODUCCION',
        'BUSCARCATEGORIASMATERIAL',
        'BUSCARLOTESMATERIAL',
        'BUSCARPRODUCTOSMOLDE',
        'BUSCARMOLDESPORPRODUCTO',
        'OPCIONESREGULARIZACIONMOLDE',
    ];

    $accionesOperacion = [
        'GUARDARPRODUCCION',
        'AGREGARMATERIALPRODUCCION',
        'REGISTRARMERMA',
        'EDITARMERMA',
        'ELIMINARMERMA',
        'INICIARCORRIDA',
        'FINALIZARCORRIDA',
        'ENVIARAENSAMBLAJE',
        'REANUDARPRODUCCION',
        'REGULARIZARSTOCKMOLDE',
    ];

    $accionesSoloAdmin = [
        'ELIMINARPRODUCCION',
        'REACTIVARPRODUCCION',
    ];

    if (!empty($_SESSION['operario_id'])) {
        // La tablet autentica por operario_id, no por usuario_id. El alcance
        // de edición/avance se valida además dentro de cada acción.
        if (!in_array($accion, array_merge($accionesLectura, $accionesOperacion), true)) {
            responderAcceso(403, 'No tienes permiso para realizar esta acción.');
        }
    } else {
        $usuario = exigirSesion();
        if (in_array($accion, $accionesLectura, true)) {
            exigirRol($usuario, ['administrador', 'produccion', 'consulta']);
        } elseif (in_array($accion, $accionesOperacion, true)) {
            exigirRol($usuario, ['administrador', 'produccion']);
        } elseif (in_array($accion, $accionesSoloAdmin, true)) {
            exigirRol($usuario, ['administrador']);
        } else {
            responderAcceso(400, 'Acción no reconocida.');
        }
    }

    if (in_array($accion, array_merge($accionesOperacion, $accionesSoloAdmin), true)) {
        bloquearReenvioDuplicado($accion);
    }

    // Conserva $_SESSION en memoria para las validaciones/consultas de abajo,
    // pero libera su bloqueo antes de acceder a la base. El tablero consulta
    // periódicamente y puede coincidir con otras peticiones del mismo usuario.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    switch ($accion) {
        case 'LISTARPRODUCCIONES':
            listarProducciones();
            break;

        case 'OBTENERPRODUCCION':
            obtenerProduccion((int) ($_POST['id'] ?? 0));
            break;

        case 'GUARDARPRODUCCION':
            guardarProduccion();
            break;

        case 'AGREGARMATERIALPRODUCCION':
            agregarMaterialProduccion();
            break;

        case 'ELIMINARPRODUCCION':
            eliminarProduccion();
            break;

        case 'REACTIVARPRODUCCION':
            reactivarProduccion();
            break;

        case 'REGISTRARMERMA':
            registrarMerma();
            break;

        case 'EDITARMERMA':
            editarMerma();
            break;

        case 'ELIMINARMERMA':
            eliminarMerma();
            break;

        case 'BUSCAROPERARIOS':
            buscarOperarios();
            break;

        case 'BUSCARMAQUINAS':
            buscarMaquinas();
            break;

        case 'BUSCARMATERIALESPRODUCCION':
            buscarMaterialesProduccion();
            break;

        case 'BUSCARCATEGORIASMATERIAL':
            buscarCategoriasMaterial();
            break;

        case 'ENVIARAENSAMBLAJE':
            enviarAEnsamblaje();
            break;

        case 'REANUDARPRODUCCION':
            reanudarProduccion();
            break;

        case 'INICIARCORRIDA':
            iniciarCorrida((int) ($_POST['id'] ?? 0));
            break;

        case 'FINALIZARCORRIDA':
            finalizarCorrida((int) ($_POST['id'] ?? 0));
            break;

        case 'BUSCARLOTESMATERIAL':
            buscarLotesMaterial();
            break;

        case 'BUSCARPRODUCTOSMOLDE':
            buscarProductosMolde();
            break;

        case 'BUSCARMOLDESPORPRODUCTO':
            buscarMoldesPorProducto((int) ($_POST['producto_id'] ?? 0));
            break;

        case 'OPCIONESREGULARIZACIONMOLDE':
            opcionesRegularizacionStockMolde();
            break;

        case 'REGULARIZARSTOCKMOLDE':
            regularizarStockMoldeParaEnsamblaje();
            break;
    }
}
function controladorProduccionAntiguo($accion)
{
    switch ($accion) {
        case 'LISTARPRODUCCIONES':
            listarProducciones();
            break;
        case 'OBTENERPRODUCCION':
            obtenerProduccion(intval($_POST['id'] ?? 0));
            break;
        case 'GUARDARPRODUCCION':
            guardarProduccion();
            break;
        case 'AGREGARMATERIALPRODUCCION':
            agregarMaterialProduccion();
            break;
        case 'ELIMINARPRODUCCION':
            eliminarProduccion();
            break;
        case 'REACTIVARPRODUCCION':
            reactivarProduccion();
            break;
        case 'REGISTRARMERMA':
            registrarMerma();
            break;
        case 'BUSCAROPERARIOS':
            buscarOperarios();
            break;
        case 'BUSCARMAQUINAS':
            buscarMaquinas();
            break;
        case 'BUSCARMATERIALESPRODUCCION':
            buscarMaterialesProduccion();
            break;
        case 'BUSCARCATEGORIASMATERIAL':
            buscarCategoriasMaterial();
            break;
        case 'ENVIARAENSAMBLAJE':
            enviarAEnsamblaje();
            break;
        case 'REANUDARPRODUCCION':
            reanudarProduccion();
            break;
        case 'INICIARCORRIDA':
            iniciarCorrida(intval($_POST['id'] ?? 0));
            break;
        case 'FINALIZARCORRIDA':
            finalizarCorrida(intval($_POST['id'] ?? 0));
            break;
        case 'BUSCARLOTESMATERIAL':
            buscarLotesMaterial();
            break;
        case 'BUSCARPRODUCTOSMOLDE':
            buscarProductosMolde();
            break;
        case 'BUSCARMOLDESPORPRODUCTO':
            buscarMoldesPorProducto(intval($_POST['producto_id'] ?? 0));
            break;
        default:
            responder(false, 'Acción no reconocida: ' . htmlspecialchars($accion));
    }
}

// =============================================================================
// LISTADOS AUXILIARES (para los <select> / cards del modal)
// =============================================================================

function buscarOperarios()
{
    $conectar = conectar_oll_BD();
    $texto = trim($_POST['texto'] ?? '');

    // cargo ya no es columna de operario -> se resuelve con JOIN a cargo,
    // igual que en clssOperario.php (resolverOperariosEnsamblaje / listarOperarios).
    $where = [
        "o.activo = true",
        "EXISTS (
            SELECT 1 FROM jsonb_array_elements(COALESCE(o.js_etapas_relacionadas, '[]'::jsonb)) AS et
            WHERE et->>'nombre' ILIKE '%PRODUC%'
        )"
    ];
    $params = [];

    if ($texto !== '') {
        $where[] = "(LOWER(o.nombre_completo) LIKE LOWER(:texto) OR o.dni LIKE :texto)";
        $params['texto'] = "%$texto%";
    }

    $sql = "SELECT o.id, o.nombre_completo, c.nombre AS cargo, o.dni
            FROM operario o
            LEFT JOIN cargo c ON c.id = o.cargo_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY o.nombre_completo LIMIT 50";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['operario' => $result]);
}
function buscarMaquinas()
{
    $conectar = conectar_oll_BD();
    $sql = "SELECT id, nombre, alias FROM maquina WHERE deleted_at IS NULL ORDER BY nombre";
    $result = executeQuery($conectar, $sql, []);
    responder(true, 'OK', ['maquinas' => $result]);
}

// Primer selector de la cascada: lista los productos que tienen al menos
// un molde activo capaz de fabricarlos (leído desde molde.js_producto).
function buscarProductosMolde()
{
    $conectar = conectar_oll_BD();
    $sql = "
        SELECT DISTINCT
            (elem->>'producto_id')::int AS producto_id,
            elem->>'descripcion'        AS descripcion,
            elem->>'codigo'             AS codigo
        FROM molde m, jsonb_array_elements(m.js_producto) elem
        WHERE m.deleted_at IS NULL
          AND m.js_producto IS NOT NULL
        ORDER BY descripcion
    ";
    $result = executeQuery($conectar, $sql, []);
    responder(true, 'OK', ['productos' => $result]);
}

// Segundo selector de la cascada: dado un producto, lista los moldes
// activos que lo pueden fabricar. Devuelve también "unico_molde" (el
// identificador compuesto "{molde_id}-{producto_id}" que ya usa el resto
// del sistema) y una "etiqueta" con el formato "MOLDE — PRODUCTO" para
// guardarla tal cual en produccion.molde_producto.
function buscarMoldesPorProducto(int $productoId)
{
    $conectar = conectar_oll_BD();
    $filtro = $productoId > 0 ? "AND (elem->>'producto_id')::int = :producto_id" : '';
    $sql = "
        SELECT
            m.id AS molde_id,
            m.nombre AS molde_nombre,
            COUNT(*)::int AS cantidad_productos,
            CASE WHEN COUNT(*) = 1 THEN MIN((elem->>'producto_id')::int)::int ELSE 0 END AS producto_id,
            jsonb_agg(jsonb_build_object('producto_id', (elem->>'producto_id')::int, 'descripcion', elem->>'descripcion')) AS productos,
            (m.id::text || '-' || CASE WHEN COUNT(*) = 1 THEN MIN(elem->>'producto_id') ELSE '0' END) AS unico_molde,
            m.nombre AS etiqueta
        FROM molde m, jsonb_array_elements(m.js_producto) elem
        WHERE m.deleted_at IS NULL
          AND m.js_producto IS NOT NULL
          $filtro
        GROUP BY m.id, m.nombre
        ORDER BY m.nombre
    ";
    $result = executeQuery($conectar, $sql, $productoId > 0 ? ['producto_id' => $productoId] : []);
    foreach ($result as &$molde) $molde['productos'] = json_decode($molde['productos'] ?? '[]', true) ?: [];
    unset($molde);
    responder(true, 'OK', ['moldes' => $result]);
}

/** Datos para registrar stock preexistente de un molde y dejarlo disponible en Ensamblaje. */
function opcionesRegularizacionStockMolde(): void
{
    $conectar = conectar_oll_BD();
    $moldeId = (int)($_POST['molde_id'] ?? 0);
    if ($moldeId <= 0) responder(false, 'Molde inválido.');

    $molde = executeQuery($conectar, "SELECT id, nombre FROM molde WHERE id = :id AND deleted_at IS NULL", ['id' => $moldeId]);
    if (!$molde) responder(false, 'El molde no existe o está inactivo.');

    $categorias = listarCategoriasStockMolde($conectar, $moldeId);
    if (!$categorias) responder(false, 'Este molde no tiene categorías configuradas. Configúralas en Productos antes de regularizar stock.');
    $colores = executeQuery($conectar, "SELECT id, nombre, rgb FROM color WHERE deleted_at IS NULL ORDER BY nombre", []);
    $sucursales = executeQuery($conectar, "SELECT id, nombre FROM sucursal WHERE delete_at IS NULL ORDER BY nombre", []);
    responder(true, 'OK', [
        'molde' => $molde[0],
        'categorias' => $categorias,
        'colores' => $colores,
        'sucursales' => $sucursales,
    ]);
}

/** Categorías y unidades configuradas en los productos asociados a un molde. */
function listarCategoriasStockMolde($conectar, int $moldeId): array
{
    return executeQuery($conectar, "
        SELECT DISTINCT ON (cm.id)
               cm.id, cm.nombre,
               um.id AS unidad_medida_id,
               UPPER(COALESCE(um.nombre_corto, x.item->>'salida_produccion')) AS unidad_medida
        FROM molde m
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
        JOIN producto p ON p.id = NULLIF(rel->>'producto_id', '')::integer AND p.activo IS TRUE
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(p.js_configuracion, '[]'::jsonb)) x(item)
        JOIN categoria_material cm ON cm.id = NULLIF(x.item->>'categoria_material_id', '')::integer
                                  AND cm.deleted_at IS NULL
        LEFT JOIN unidad_medida um ON um.id = NULLIF(x.item->>'salida_produccion_unidad_medida_id', '')::integer
        WHERE m.id = :molde_id
          AND NULLIF(x.item->>'molde_id', '')::integer = m.id
          AND NULLIF(x.item->>'salida_produccion_unidad_medida_id', '') IS NOT NULL
        ORDER BY cm.id, p.id
    ", ['molde_id' => $moldeId]);
}

/** Resuelve el producto técnico y unidad del molde para la categoría elegida. */
function buscarProductoReferenciaMoldeStock($conectar, int $moldeId, int $categoriaId): ?array
{
    $rows = executeQuery($conectar, "
        SELECT p.id AS producto_id, p.codigo, p.descripcion,
               x.item AS configuracion,
               um.id AS unidad_medida_id, um.nombre_corto AS unidad_medida,
               NULLIF(x.item->>'categoria_material_id', '')::integer AS categoria_material_id
        FROM molde m
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
        JOIN producto p ON p.id = NULLIF(rel->>'producto_id', '')::integer AND p.activo IS TRUE
        LEFT JOIN LATERAL (
            SELECT cfg.item
            FROM jsonb_array_elements(COALESCE(p.js_configuracion, '[]'::jsonb)) cfg(item)
            WHERE NULLIF(cfg.item->>'molde_id', '')::integer = m.id
            LIMIT 1
        ) x ON TRUE
        LEFT JOIN unidad_medida um ON um.id = NULLIF(x.item->>'salida_produccion_unidad_medida_id', '')::integer
        WHERE m.id = :molde_id
          AND NULLIF(x.item->>'categoria_material_id', '')::integer = :categoria_id
          AND NULLIF(x.item->>'salida_produccion_unidad_medida_id', '') IS NOT NULL
        ORDER BY p.id
        LIMIT 1
    ", ['molde_id' => $moldeId, 'categoria_id' => $categoriaId]);
    if (!$rows) return null;
    $producto = $rows[0];
    $producto['configuracion'] = is_array($producto['configuracion'])
        ? $producto['configuracion']
        : (json_decode((string)($producto['configuracion'] ?? ''), true) ?: []);
    $producto['unidad_medida_id'] = (int)($producto['unidad_medida_id'] ?? $producto['configuracion']['salida_produccion_unidad_medida_id'] ?? 0);
    $producto['unidad_medida'] = strtoupper(trim((string)($producto['unidad_medida'] ?? $producto['configuracion']['salida_produccion'] ?? '')));
    $producto['categoria_material_id'] = (int)($producto['categoria_material_id'] ?? 0) ?: null;
    return $producto;
}

/**
 * Regulariza producción que ya existía: no registra ni descuenta materiales.
 * Crea un pase de producción trazable por producto/color/unidad y lo deja
 * como origen pendiente para que Ensamblaje pueda consumirlo.
 */
function regularizarStockMoldeParaEnsamblaje(): void
{
    $moldeId = (int)($_POST['molde_id'] ?? 0);
    $categoriaMaterialId = (int)($_POST['categoria_material_id'] ?? 0);
    $colorId = (int)($_POST['color_id'] ?? 0);
    $sucursalId = (int)($_POST['sucursal_id'] ?? 0);
    $cantidadRaw = trim((string)($_POST['cantidad'] ?? ''));
    if ($moldeId <= 0 || $categoriaMaterialId <= 0 || $colorId <= 0 || $sucursalId <= 0) {
        responder(false, 'Selecciona molde, categoría, color y sucursal.');
    }
    if ($cantidadRaw === '' || !is_numeric($cantidadRaw) || !is_finite((float)$cantidadRaw) || (float)$cantidadRaw <= 0 || (float)$cantidadRaw > 999999999) {
        responder(false, 'Ingresa una cantidad mayor a cero y dentro del límite del stock del molde.');
    }
    $cantidad = round((float)$cantidadRaw, 4);
    if ($cantidad <= 0) responder(false, 'La cantidad es menor a la precisión admitida.');

    $conectar = conectar_oll_BD();
    $conectar->beginTransaction();
    try {
        $molde = executeQuery($conectar, "SELECT id, nombre, js_producto, stock_actual, js_hs_stock FROM molde WHERE id = :id AND deleted_at IS NULL FOR UPDATE", ['id' => $moldeId]);
        if (!$molde) throw new RuntimeException('El molde no existe o está inactivo.');
        $producto = buscarProductoReferenciaMoldeStock($conectar, $moldeId, $categoriaMaterialId);
        if (!$producto) throw new RuntimeException('La categoría elegida no está configurada para este molde con una unidad de salida válida. Revísala en Productos.');
        $unidadId = (int)($producto['unidad_medida_id'] ?? 0);
        $unidadCodigo = strtoupper(trim((string)($producto['unidad_medida'] ?? '')));
        if ($unidadId <= 0 || $unidadCodigo === '') {
            throw new RuntimeException('Configura primero la unidad de salida en Productos para este molde.');
        }
        $productoReferenciaId = (int)($producto['producto_id'] ?? 0);
        if ($productoReferenciaId <= 0) {
            throw new RuntimeException('El molde no tiene un producto asociado válido para registrar la producción.');
        }
        if ($unidadCodigo !== 'KG' && floor($cantidad) != $cantidad) {
            throw new RuntimeException("La cantidad debe ser entera para la unidad configurada ($unidadCodigo).");
        }
        $color = executeQuery($conectar, "SELECT id, nombre, rgb FROM color WHERE id = :id AND deleted_at IS NULL", ['id' => $colorId]);
        if (!$color) throw new RuntimeException('El color seleccionado no existe o está inactivo.');
        $categoria = executeQuery($conectar, "SELECT id, nombre FROM categoria_material WHERE id = :id AND deleted_at IS NULL", ['id' => $categoriaMaterialId]);
        if (!$categoria) throw new RuntimeException('La categoría seleccionada no existe o está inactiva.');
        $sucursal = executeQuery($conectar, "SELECT id FROM sucursal WHERE id = :id AND delete_at IS NULL", ['id' => $sucursalId]);
        if (!$sucursal) throw new RuntimeException('La sucursal seleccionada no existe o está inactiva.');

        $config = $producto['configuracion'];
        $config['salida_produccion_unidad_medida_id'] = $unidadId;
        $config['salida_produccion'] = $unidadCodigo;
        $config['color_id'] = $colorId;
        $config['color'] = $color[0]['nombre'];
        $config['color_rgb'] = $color[0]['rgb'];
        $config['categoria_material_id'] = $categoriaMaterialId;
        $config['categoria_material'] = $categoria[0]['nombre'];
        $ahora = date('Y-m-d H:i:s');
        $unicoMoldeProducto = $moldeId . '-' . $productoReferenciaId;
        $etiquetaMoldeProducto = $molde[0]['nombre'] . ' — ' . $producto['descripcion'];
        $salida = [
            'pasada' => 1,
            'cantidad' => $cantidad,
            'cantidad_kg' => $cantidad,
            'unidad' => $unidadCodigo,
            'fecha' => $ahora,
            'destino_ensamblaje' => 'local',
            'origen_regularizacion' => true,
            'color_id' => $colorId,
            'color' => $color[0]['nombre'],
            'categoria_material_id' => $categoriaMaterialId,
            'categoria_material' => $categoria[0]['nombre'],
        ];
        $eventoRegularizacion = [
            'tipo' => 'REGULARIZACION_STOCK_MOLDE',
            'fecha' => $ahora,
            'molde_id' => $moldeId,
            'molde' => $molde[0]['nombre'],
            'producto_id' => $productoReferenciaId,
            'producto' => trim(($producto['codigo'] ?? '') . ' — ' . $producto['descripcion']),
            'color_id' => $colorId,
            'color' => $color[0]['nombre'],
            'categoria_material_id' => $categoriaMaterialId,
            'categoria_material' => $categoria[0]['nombre'],
            'cantidad' => $cantidad,
            'unidad_medida_id' => $unidadId,
            'unidad_medida' => $unidadCodigo,
            'sucursal_id' => $sucursalId,
            'usuario_id' => (int)($_SESSION['usuario_id'] ?? 0),
            'usuario' => (string)($_SESSION['nombre_usuario'] ?? 'Usuario'),
        ];
        $cambios = [[
            'campo' => 'Stock regularizado para Ensamblaje',
            'valor_antes' => '(sin registrar)',
            'valor_despues' => $cantidad . ' ' . $unidadCodigo . ' — ' . $color[0]['nombre'],
        ]];
        $auditoria = array_merge(obtenerMovimientoSesion('regularizar_stock_molde', $cambios), $eventoRegularizacion);
        $jsonAuditoria = json_encode($auditoria, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $jsonConfig = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $jsonSalida = json_encode([$salida], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $insertado = executeQuery($conectar, "
            INSERT INTO produccion (
                operario_id, maquina_id, molde_id, color_id, cantidad,
                categoria_material_id, sucursal, unico_molde_producto, molde_producto,
                fecha, fecha_hora_inicio, fecha_hora_fin, observaciones,
                cantidad_producida_kg, js_configuracion_moment, js_operarios,
                js_cantidades_salientes, completo, pases_finalizados,
                enviado_ensamblaje, fecha_envio_ensamblaje,
                created_at, updated_at, js_session, js_historial
            ) VALUES (
                NULL, NULL, :molde_id, :color_id, 0,
                :categoria_id, :sucursal_id, :unico, :molde_producto,
                CURRENT_DATE, NOW(), NOW(), :observaciones,
                :cantidad, CAST(:config AS jsonb), '[]'::jsonb,
                CAST(:salidas AS jsonb), TRUE, TRUE,
                TRUE, NOW(), NOW(), NOW(), CAST(:session AS jsonb), CAST(:historial AS jsonb)
            ) RETURNING id
        ", [
            'molde_id' => $moldeId,
            'color_id' => $colorId,
            'categoria_id' => $categoriaMaterialId,
            'sucursal_id' => $sucursalId,
            'unico' => $unicoMoldeProducto,
            'molde_producto' => $etiquetaMoldeProducto,
            'observaciones' => 'Regularización de stock preexistente; no consumió materiales.',
            'cantidad' => $cantidad,
            'config' => $jsonConfig,
            'salidas' => $jsonSalida,
            'session' => $jsonAuditoria,
            'historial' => json_encode([$auditoria], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
        $produccionId = (int)($insertado[0]['id'] ?? 0);
        if ($produccionId <= 0) throw new RuntimeException('No se pudo registrar el stock disponible.');

        $ensamblajeId = registrarProduccionEnEnsamblajePendiente($conectar, $produccionId, $cantidad, 1, $unidadCodigo);
        $historialMolde = json_decode((string)($molde[0]['js_hs_stock'] ?? '[]'), true);
        if (!is_array($historialMolde)) $historialMolde = [];
        $eventoRegularizacion['produccion_id'] = $produccionId;
        $eventoRegularizacion['ensamblaje_pendiente_id'] = $ensamblajeId;
        $historialMolde[] = $eventoRegularizacion;
        executeNonQuery($conectar, "
            UPDATE molde SET js_hs_stock = CAST(:historial AS jsonb), update_at = NOW()
            WHERE id = :id
        ", [
            'historial' => json_encode($historialMolde, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'id' => $moldeId,
        ]);

        $conectar->commit();
        responder(true, 'Stock regularizado y disponible para Ensamblaje. No se descontaron materiales.', [
            'produccion_id' => $produccionId,
            'ensamblaje_id' => $ensamblajeId,
        ]);
    } catch (Throwable $e) {
        if ($conectar->inTransaction()) $conectar->rollBack();
        if ($e instanceof RuntimeException) responder(false, $e->getMessage());
        throw $e;
    }
}

// Catálogo de materiales para el "menú" de tarjetas del modal. Trae también
// stock actual y unidad: es lo único que le importa al usuario ahora (ya
// no se muestra el detalle por lote/proveedor en el formulario).
function buscarMaterialesProduccion()
{
    $conectar = conectar_oll_BD();
    $texto      = trim($_POST['texto'] ?? '');
    $productoId = intval($_POST['producto_id'] ?? 0);
    $moldeId = intval($_POST['molde_id'] ?? 0);
    $categoriaMaterialId = intval($_POST['categoria_material_id'] ?? 0);
    $params = [];

    // En el registro de Producción, si aún no hay un SKU inequívoco (molde
    // compartido), limita el menú a los productos asociados al molde. Cuando
    // la categoría identifica una variante directa, se usa solo ese SKU.
    if ($productoId <= 0 && $moldeId > 0) {
        $variante = $categoriaMaterialId > 0
            ? obtenerProductoDirectoMoldeCompartidoPorCategoria($conectar, $moldeId, $categoriaMaterialId)
            : null;
        if ($variante) {
            $productoId = (int)$variante['producto_id'];
        } else {
            $relaciones = executeQuery($conectar, "
                SELECT DISTINCT NULLIF(rel->>'producto_id', '')::int AS producto_id
                FROM molde m
                CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
                WHERE m.id = :molde_id AND m.deleted_at IS NULL
                  AND NULLIF(rel->>'producto_id', '') IS NOT NULL
            ", ['molde_id' => $moldeId]);
            $idsPermitidos = array_values(array_unique(array_filter(array_map(
                static fn($fila) => (int)($fila['producto_id'] ?? 0),
                $relaciones
            ))));
            if (!$idsPermitidos) responder(true, 'OK', ['materiales' => []]);
            $placeholders = [];
            foreach ($idsPermitidos as $i => $idPermitido) {
                $key = 'producto_molde_' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $idPermitido;
            }
            $whereProducto = "EXISTS (
                SELECT 1 FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) AS jp
                WHERE (jp->>'producto_id')::int IN (" . implode(',', $placeholders) . ")
            )";
        }
    }

    $where  = ["m.deleted_at IS NULL"];
    if ($texto !== '') {
        $where[] = "LOWER(m.nombre) LIKE LOWER(:texto)";
        $params['texto'] = "%$texto%";
    }
    // NUEVO: si viene producto_id, solo trae materiales configurados
    // (via material.js_producto) para ese producto específico.
    if ($productoId > 0) {
        $where[] = "EXISTS (
            SELECT 1 FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) AS jp
            WHERE (jp->>'producto_id')::int = :producto_id
        )";
        $params['producto_id'] = $productoId;
    } elseif (!empty($whereProducto)) {
        $where[] = $whereProducto;
    } elseif ($moldeId > 0) {
        // El molde no existe, está inactivo o no tiene productos asociados.
        responder(true, 'OK', ['materiales' => []]);
    }

    $sql = "SELECT m.id, m.nombre, m.stock_actual, m.unidad_medida_id, m.color,
               COALESCE(NULLIF(TRIM(m.rgb), ''), co.rgb) AS rgb,
               co.id AS color_id,
               u.nombre_corto AS unidad_corto
        FROM material m
        LEFT JOIN unidad_medida u ON u.id = m.unidad_medida_id
        LEFT JOIN color co ON m.color = true
            AND co.deleted_at IS NULL
            AND UPPER(TRIM(co.nombre)) = UPPER(TRIM(REGEXP_REPLACE(m.nombre, '^TINTE\\s+', '', 'i')))
        WHERE " . implode(' AND ', $where) . " ORDER BY m.nombre LIMIT 100";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['materiales' => $result]);
}
// Ya no se usa desde el formulario (el usuario ya no elige lote), pero se
// mantiene disponible por si algún otro módulo/reporte la necesita para
// mostrar trazabilidad. El reparto FIFO automático al guardar consulta
// esta misma vista directamente (ver insertarLineasYRestarStock).
function buscarLotesMaterial()
{
    $conectar = conectar_oll_BD();
    $materialId = intval($_POST['material_id'] ?? 0);
    if (!$materialId) responder(false, 'Debes indicar un material.');

    $sql = "SELECT lote_id, compra_id, fecha_compra, proveedor_ruc, proveedor,
                   cantidad_base, consumido, disponible, unidad_base_corto, unidad_base_nombre
            FROM view_lotes_material_disponible
            WHERE material_id = :material_id
              AND disponible > 0.0001
            ORDER BY fecha_compra ASC, lote_id ASC";

    $result = executeQuery($conectar, $sql, ['material_id' => $materialId]);
    responder(true, 'OK', ['lotes' => $result]);
}

function crearEnsamblajeAutomaticoParaProduccion(
    $conectar,
    int $produccionId,
    int $productoId,
    float $cantidadProducida,
    ?int $unidadSalidaId,
    array $operariosParticipantes = [],
    string $unidadProducida = 'KG'
): int {
    $prodRow = executeQuery(
        $conectar,
        "SELECT operario_id FROM produccion WHERE id = :id",
        ['id' => $produccionId]
    );
    $operarioId = !empty($prodRow[0]['operario_id']) ? intval($prodRow[0]['operario_id']) : null;

    // El pase automático a empaquetado debe conservar el reparto que ya se
    // guardó en la producción; no reducir el equipo al responsable principal.
    $listaOperariosAuto = array_values(array_filter(
        $operariosParticipantes,
        static fn($op) => is_array($op) && (int)($op['operario_id'] ?? 0) > 0
    ));
    foreach ($listaOperariosAuto as &$operarioAuto) {
        $operarioAuto['cantidad_producida'] = (float)($operarioAuto['cantidad_producida'] ?? 0);
        $operarioAuto['unidad_producida'] = strtoupper($unidadProducida);
    }
    unset($operarioAuto);

    $idsAuto = array_map(static fn($op) => (int)$op['operario_id'], $listaOperariosAuto);
    if ($operarioId && !in_array($operarioId, $idsAuto, true)) {
        // cargo ya no es columna de operario -> se resuelve con JOIN a cargo.
        $op = executeQuery(
            $conectar,
            "SELECT o.id, o.nombre_completo, c.nombre AS cargo
             FROM operario o
             LEFT JOIN cargo c ON c.id = o.cargo_id
             WHERE o.id = :id",
            ['id' => $operarioId]
        );
        if (!empty($op)) {
            $listaOperariosAuto[] = [
                'operario_id'     => (int)$op[0]['id'],
                'nombre_completo' => $op[0]['nombre_completo'],
                'cargo'           => $op[0]['cargo'],
                'cantidad_producida' => (float)$cantidadProducida,
                'unidad_producida' => strtoupper($unidadProducida),
            ];
        }
    }
    $jsOperarios = json_encode($listaOperariosAuto, JSON_UNESCAPED_UNICODE);

    $cambios = [[
        'campo' => 'Ensamblaje automático',
        'valor_antes' => '(no aplica)',
        'valor_despues' => "Generado automáticamente desde producción #$produccionId (molde no requiere ensamblaje)",
    ]];
    $movimiento   = obtenerMovimientoSesion('crear_automatico', $cambios);
    $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

    $nuevo = executeQuery($conectar, "
        INSERT INTO ensamblaje (
            producto_id, js_derivados_utilizados, js_moldes_utilizados,
            js_operarios, operario_ortorgado,
            inicio, fin, cantidad_peso_kg, unidad_salida_id,
            enviado_empaquetado, fecha_envio_empaquetado,
            created_at, js_usuario, js_historial, proveniente
        ) VALUES (
            :producto_id, '[]'::jsonb, '[]'::jsonb,
            :js_operarios, :operario_id,
            NOW(), NOW(), :cantidad_peso_kg, :unidad_salida_id,
            TRUE, NOW(),
            NOW(), :js_usuario, :js_historial, :proveniente
        ) RETURNING id
    ", [
        'producto_id'       => $productoId,
        'js_operarios'      => $jsOperarios,
        'operario_id'       => $operarioId,
        'cantidad_peso_kg'  => $cantidadProducida,
        'unidad_salida_id'  => $unidadSalidaId,
        'js_usuario'        => $js_session,
        'js_historial'      => $js_historial,
        'proveniente'       => 'directo_empaquetado',
    ]);

    $ensamblajeId = $nuevo[0]['id'] ?? null;
    if (!$ensamblajeId) throw new Exception('No se pudo generar el ensamblaje automático.');

    // Línea de detalle: mismo snapshot que usaría insertarLineasEnsamblaje()
    // en clssEnsamblaje.php para una línea tipo 'produccion'.
    $snapshotRows = executeQuery(
        $conectar,
        "SELECT
             t1.id AS produccion_id,
             mo.nombre AS molde_nombre,
             t1.cantidad_producida_kg AS cantidad_kg,
             t1.fecha_hora_fin,
             split_part(t1.unico_molde_producto, '-', 2)::bigint AS producto_id,
             t1.color_id,
             co.nombre AS color_nombre_verif,
             cm.nombre AS categoria_material_nombre_verif
         FROM produccion t1
         LEFT JOIN molde mo ON mo.id = t1.molde_id
         LEFT JOIN color co ON co.id = t1.color_id
         LEFT JOIN categoria_material cm ON cm.id = t1.categoria_material_id
         WHERE t1.id = :id",
        ['id' => $produccionId]
    );
    $snapshot = json_encode($snapshotRows[0] ?? ['produccion_id' => $produccionId], JSON_UNESCAPED_UNICODE);
    $categoriaMaterialId = $snapshotRows[0]['categoria_material_id'] ?? null;

    executeNonQuery($conectar, "
        INSERT INTO rel_ensamblaje_producto (
            ensamblaje_id, molde_produccion_id, js_query_consulta_produccion, created_at
        ) VALUES (
            :ensamblaje_id, :produccion_id, :snapshot, NOW()
        )
    ", [
        'ensamblaje_id' => $ensamblajeId,
        'produccion_id' => $produccionId,
        'snapshot'      => $snapshot,
    ]);

    // Recalculo simplificado (una sola línea, sin ambigüedad de categoría):
    // no depende de recalcularResumenesEnsamblaje() de clssEnsamblaje.php
    // a propósito, para no acoplar ambos controladores.
    $moldeResumen = [[
        'produccion_id' => $produccionId,
        'molde_nombre'  => $snapshotRows[0]['molde_nombre'] ?? null,
        'cantidad_kg'   => $cantidadProducida,
        'categoria_material_id'     => $snapshotRows[0]['categoria_material_id'] ?? null,
        'categoria_material_nombre' => $snapshotRows[0]['categoria_material_nombre_verif'] ?? null,
    ]];

    executeNonQuery($conectar, "
        UPDATE ensamblaje SET
            js_moldes_utilizados  = :moldes,
            categoria_material_id = :categoria_material_id
        WHERE id = :id
    ", [
        'id'                     => $ensamblajeId,
        'moldes'                 => json_encode($moldeResumen, JSON_UNESCAPED_UNICODE),
        'categoria_material_id'  => $categoriaMaterialId,
    ]);

    return $ensamblajeId;
}

/**
 * Registra la salida de produccion2 como un ensamblaje pendiente. La relación
 * queda creada desde el primer pase y se actualiza con el acumulado en cada
 * pase posterior; el equipo puede continuar el armado desde ensamblaje2.
 */
function registrarProduccionEnEnsamblajePendiente(
    $conectar,
    int $produccionId,
    float $cantidadPasada,
    int $numeroPasada,
    string $unidadProduccion
): int {
    $produccion = executeQuery($conectar, "
        SELECT pd.id, pd.molde_id, pd.color_id, pd.categoria_material_id,
               pd.operario_id, pd.js_operarios,
               pd.unico_molde_producto, pd.js_configuracion_moment,
               m.nombre AS molde_nombre, co.nombre AS color_nombre,
               cm.nombre AS categoria_material_nombre,
               COALESCE(NULLIF(pd.unico_molde_producto, ''), '') AS producto_unico
        FROM produccion pd
        LEFT JOIN molde m ON m.id = pd.molde_id
        LEFT JOIN color co ON co.id = pd.color_id
        LEFT JOIN categoria_material cm ON cm.id = pd.categoria_material_id
        WHERE pd.id = :id
    ", ['id' => $produccionId]);
    if (empty($produccion)) throw new Exception('No se encontró la producción para vincularla a Ensamblaje.');

    $partes = explode('-', (string)($produccion[0]['producto_unico'] ?? ''));
    $productoId = (int)($partes[1] ?? 0);
    if ($productoId <= 0) {
        $productosMolde = executeQuery($conectar, "
            SELECT (rel->>'producto_id')::bigint AS producto_id
            FROM molde m
            CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
            WHERE m.id = :molde_id
            ORDER BY (rel->>'producto_id')::bigint
            LIMIT 1
        ", ['molde_id' => (int)$produccion[0]['molde_id']]);
        $productoId = (int)($productosMolde[0]['producto_id'] ?? 0);
    }
    if ($productoId <= 0) throw new Exception('No se pudo determinar el producto asociado a esta producción.');

    $existente = executeQuery($conectar, "
        SELECT rep.ensamblaje_id, e.proveniente
        FROM rel_ensamblaje_producto rep
        JOIN ensamblaje e ON e.id = rep.ensamblaje_id
        WHERE rep.molde_produccion_id = :produccion_id AND rep.deleted_at IS NULL
        LIMIT 1
    ", ['produccion_id' => $produccionId]);

    $movimiento = obtenerMovimientoSesion('recibir_produccion', [[
        'campo' => 'Producción recibida en Ensamblaje',
        'valor_antes' => '(pendiente)',
        'valor_despues' => "Producción #$produccionId · pasada $numeroPasada · $cantidadPasada " . strtoupper($unidadProduccion),
    ]]);
    $jsSesion = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $jsHistorial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);
    $operariosProduccion = json_decode($produccion[0]['js_operarios'] ?? '[]', true);
    if (!is_array($operariosProduccion)) $operariosProduccion = [];
    $jsOperariosProduccion = json_encode($operariosProduccion, JSON_UNESCAPED_UNICODE);

    if (!empty($existente)) {
        if (($existente[0]['proveniente'] ?? '') !== 'prod2_pendiente') {
            throw new Exception("La producción #$produccionId ya está vinculada a otro ensamblaje.");
        }
        $ensamblajeId = (int)$existente[0]['ensamblaje_id'];
    } else {
        $nuevo = executeQuery($conectar, "
            INSERT INTO ensamblaje (
                producto_id, color_id, categoria_material_id, operario_ortorgado,
                js_derivados_utilizados, js_moldes_utilizados, js_operarios,
                created_at, js_usuario, js_historial, proveniente
            ) VALUES (
                :producto_id, :color_id, :categoria_material_id, :operario_id,
                '[]'::jsonb, '[]'::jsonb, :js_operarios,
                NOW(), :js_usuario, :js_historial, 'prod2_pendiente'
            ) RETURNING id
        ", [
            'producto_id' => $productoId,
            'color_id' => $produccion[0]['color_id'],
            'categoria_material_id' => $produccion[0]['categoria_material_id'],
            'operario_id' => $produccion[0]['operario_id'],
            'js_operarios' => $jsOperariosProduccion,
            'js_usuario' => $jsSesion,
            'js_historial' => $jsHistorial,
        ]);
        $ensamblajeId = (int)($nuevo[0]['id'] ?? 0);
        if ($ensamblajeId <= 0) throw new Exception('No se pudo crear el ensamblaje pendiente.');
    }

    $snapshotRows = executeQuery($conectar, "
        SELECT pd.id AS produccion_id, m.nombre AS molde_nombre,
               :cantidad AS cantidad_kg, pd.fecha_hora_fin,
               :producto_id AS producto_id, pd.color_id,
               co.nombre AS color_nombre_verif, cm.nombre AS categoria_material_nombre_verif,
               UPPER(:unidad) AS unidad_produccion_codigo,
               :pasada AS pasada
        FROM produccion pd
        LEFT JOIN molde m ON m.id = pd.molde_id
        LEFT JOIN color co ON co.id = pd.color_id
        LEFT JOIN categoria_material cm ON cm.id = pd.categoria_material_id
        WHERE pd.id = :id
    ", [
        'cantidad' => $cantidadPasada,
        'producto_id' => $productoId,
        'unidad' => strtoupper($unidadProduccion),
        'pasada' => $numeroPasada,
        'id' => $produccionId,
    ]);
    $snapshot = json_encode($snapshotRows[0] ?? ['produccion_id' => $produccionId], JSON_UNESCAPED_UNICODE);
    $config = obtenerItemConfigProduccion($conectar, $produccionId);
    $unidadEntradaId = !empty($config['salida_produccion_unidad_medida_id'])
        ? (int)$config['salida_produccion_unidad_medida_id'] : null;

    $nuevaRelacion = executeQuery($conectar, "
        INSERT INTO rel_ensamblaje_producto (
            ensamblaje_id, molde_produccion_id, js_query_consulta_produccion,
            cantidad_entrada_produccion, unidad_entrada_id, created_at
        ) VALUES (
            :ensamblaje_id, :produccion_id, :snapshot,
            :cantidad, :unidad_id, NOW()
        ) RETURNING id
    ", [
        'ensamblaje_id' => $ensamblajeId,
        'produccion_id' => $produccionId,
        'snapshot' => $snapshot,
        'cantidad' => $cantidadPasada,
        'unidad_id' => $unidadEntradaId,
    ]);

    $resumenActual = executeQuery(
        $conectar,
        "SELECT js_moldes_utilizados FROM ensamblaje WHERE id = :id",
        ['id' => $ensamblajeId]
    );
    $moldesResumen = !empty($resumenActual[0]['js_moldes_utilizados'])
        ? json_decode($resumenActual[0]['js_moldes_utilizados'], true) : [];
    if (!is_array($moldesResumen)) $moldesResumen = [];
    $moldesResumen[] = [
        'relacion_id' => (int)($nuevaRelacion[0]['id'] ?? 0),
        'produccion_id' => $produccionId,
        'molde_nombre' => $produccion[0]['molde_nombre'],
        'cantidad_kg' => $cantidadPasada,
        'pasada' => $numeroPasada,
        'fecha' => date('Y-m-d H:i:s'),
        'color_id' => $produccion[0]['color_id'],
        'color_nombre' => $produccion[0]['color_nombre'],
        'categoria_material_id' => $produccion[0]['categoria_material_id'],
        'categoria_material_nombre' => $produccion[0]['categoria_material_nombre'],
        'unidad_produccion_codigo' => strtoupper($unidadProduccion),
        'cantidad_entrada_produccion' => $cantidadPasada,
        'unidad_entrada_codigo' => strtoupper($unidadProduccion),
    ];

    executeNonQuery($conectar, "
        UPDATE ensamblaje
        SET js_moldes_utilizados = :moldes,
            js_historial = COALESCE(js_historial, '[]'::jsonb) || :historial::jsonb,
            js_usuario = :js_usuario,
            update_at = NOW()
        WHERE id = :id
    ", [
        'moldes' => json_encode($moldesResumen, JSON_UNESCAPED_UNICODE),
        'historial' => $jsHistorial,
        'js_usuario' => $jsSesion,
        'id' => $ensamblajeId,
    ]);

    return $ensamblajeId;
}

// Construye el array [{operario_id, nombre_completo, cargo}, ...] a partir
// de una lista de IDs de operario, para guardarlo en produccion.js_operarios.
// Ignora IDs inválidos o inactivos y deduplica.
function construirJsOperarios($conectar, array $operarioIds): string
{
    $ids = array_values(array_unique(array_map('intval', array_filter($operarioIds))));
    if (empty($ids)) return '[]';

    $placeholders = [];
    $params = [];
    foreach ($ids as $i => $oid) {
        $key = "o$i";
        $placeholders[] = ":$key";
        $params[$key] = $oid;
    }

    $rows = executeQuery($conectar, "
        SELECT o.id, o.nombre_completo, c.nombre AS cargo
        FROM operario o
        LEFT JOIN cargo c ON c.id = o.cargo_id
        WHERE o.id IN (" . implode(',', $placeholders) . ")
    ", $params);

    $lista = array_map(fn($r) => [
        'operario_id'     => (int) $r['id'],
        'nombre_completo' => $r['nombre_completo'],
        'cargo'           => $r['cargo'],
    ], $rows);

    return json_encode($lista, JSON_UNESCAPED_UNICODE);
}

// =============================================================================
// PRODUCCIÓN (avances)
// =============================================================================
function cantidadMaterialRealKgSql(string $aliasProduccion): string
{
    return "COALESCE((
        SELECT SUM(rpm.cantidad * um.equivalencia / NULLIF(ukg.equivalencia, 0))
        FROM rel_produccion_material rpm
        JOIN material mt ON mt.id = rpm.material_id
        JOIN unidad_medida um ON um.id = mt.unidad_medida_id
        JOIN unidad_medida ukg ON COALESCE(ukg.unidad_base_id, ukg.id) = COALESCE(um.unidad_base_id, um.id)
            AND UPPER(TRIM(ukg.nombre_corto)) = 'KG'
        WHERE rpm.produccion_id = $aliasProduccion.id AND rpm.deleted_at IS NULL
    ), COALESCE($aliasProduccion.cantidad, 0))";
}

function listarProducciones()
{
    $conectar = conectar_oll_BD();
    $texto        = trim($_POST['texto'] ?? '');
    // En tablet cada operario consulta únicamente sus propios avances.
    if (!empty($_SESSION['operario_id'])) {
        $operario_id = (string) intval($_SESSION['operario_id']);
    } else {
        $operario_id = trim($_POST['operario_id'] ?? '');
    }

    $maquina_id   = trim($_POST['maquina_id'] ?? '');
    $molde_id     = trim($_POST['molde_id'] ?? '');
    $color_id     = trim($_POST['color_id'] ?? '');
    $estado       = trim($_POST['estado'] ?? '');
    $fecha_desde  = trim($_POST['fecha_desde'] ?? '');
    $fecha_hasta  = trim($_POST['fecha_hasta'] ?? '');

    $where  = ["1=1"];
    $params = [];

    if ($texto !== '') {
        $where[] = "(LOWER(pd.observaciones) LIKE LOWER(:texto) OR LOWER(mo.nombre) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }
        if ($operario_id !== '') {
        // Coincide si es el responsable principal (operario_id) O si aparece
        // como participante en js_operarios (avances con varios operarios).
        $where[] = "(pd.operario_id = :operario_id OR COALESCE(pd.js_operarios, '[]'::jsonb) @> jsonb_build_array(jsonb_build_object('operario_id', CAST(:operario_id_js AS integer))) OR pd.detenido IS NOT NULL)";
        $params['operario_id']    = $operario_id;
        $params['operario_id_js'] = $operario_id;
    }
    if ($maquina_id !== '') {
        $where[] = "pd.maquina_id = :maquina_id";
        $params['maquina_id'] = $maquina_id;
    }
    if ($molde_id !== '') {
        $where[] = "pd.molde_id = :molde_id";
        $params['molde_id'] = $molde_id;
    }
    if ($color_id !== '') {
        $where[] = "pd.color_id = :color_id";
        $params['color_id'] = $color_id;
    }
    if ($estado === 'activa') {
        $where[] = "pd.deleted_at IS NULL";
    } elseif ($estado === 'inactiva') {
        $where[] = "pd.deleted_at IS NOT NULL";
    }
    if ($fecha_desde !== '') {
        $where[] = "pd.fecha >= :fecha_desde";
        $params['fecha_desde'] = $fecha_desde;
    }
    if ($fecha_hasta !== '') {
        $where[] = "pd.fecha <= :fecha_hasta";
        $params['fecha_hasta'] = $fecha_hasta . ' 23:59:59';
    }

    $sql = "
        SELECT
            pd.id, pd.operario_id, pd.js_operarios, pd.maquina_id, pd.molde_id,
            pd.color_id, pd.categoria_material_id, pd.sucursal,
            CASE WHEN pd.js_session->>'tipo' = 'REGULARIZACION_STOCK_MOLDE'
                 THEN COALESCE(pd.cantidad_producida_kg, 0)
                 ELSE " . cantidadMaterialRealKgSql('pd') . " END AS cantidad,
            (pd.js_session->>'tipo' = 'REGULARIZACION_STOCK_MOLDE') AS regularizacion_stock_molde,
            CONCAT(LPAD(pd.id::varchar, 10, '0'), '-', LPAD(pd.sucursal::varchar, 5, '0'), '-', LPAD(pd.molde_id::varchar, 5, '0')) AS sticker_unico,
            CONCAT(pd.id, '/', pd.sucursal, '/', pd.molde_id) AS codigo_escribir_cinta,
            pd.fecha, pd.fecha_hora_inicio, pd.fecha_hora_fin,
            pd.fecha_envio_ensamblaje, pd.enviado_ensamblaje, pd.deleted_at,
            pd.js_cantidades_merma, pd.js_cantidades_salientes, pd.completo, pd.pases_finalizados,
            pd.realizado_por_fuera, pd.js_realizado_por_fuera,
            pd.detenido::text AS detenido_fecha,
            (SELECT evt FROM unnest(COALESCE(pd.js_casusticas, ARRAY[]::jsonb[])) WITH ORDINALITY AS ev(evt, ord)
             WHERE evt->>'tipo' = 'cierre_cambio_molde' ORDER BY ord DESC LIMIT 1) AS cierre_cambio_molde,
            (SELECT evt FROM unnest(COALESCE(pd.js_casusticas, ARRAY[]::jsonb[])) WITH ORDINALITY AS ev(evt, ord)
             WHERE evt->>'tipo' IN ('pausa', 'cierre_cambio_molde') ORDER BY ord DESC LIMIT 1) AS ultimo_evento_pausa,
            (SELECT evt FROM unnest(COALESCE(pd.js_casusticas, ARRAY[]::jsonb[])) WITH ORDINALITY AS ev(evt, ord)
             WHERE evt->>'tipo' = 'produccion_por_cambio_molde' ORDER BY ord DESC LIMIT 1) AS origen_cambio_molde_evento,
            (SELECT evt->>'produccion_destino_id' FROM unnest(COALESCE(pd.js_casusticas, ARRAY[]::jsonb[])) WITH ORDINALITY AS ev(evt, ord)
             WHERE evt->>'tipo' = 'vinculo_cambio_molde' ORDER BY ord DESC LIMIT 1) AS produccion_destino_cambio_molde,
            (SELECT evt->'operarios' FROM unnest(COALESCE(pd.js_casusticas, ARRAY[]::jsonb[])) WITH ORDINALITY AS ev(evt, ord)
             WHERE evt->>'tipo' = 'reanudacion' ORDER BY ord DESC LIMIT 1) AS operarios_ultimo_turno,
            pd.cantidad_producida_kg, pd.js_configuracion_moment, pd.js_images,
            pd.unico_molde_producto, pd.molde_producto,
            op.nombre_completo AS operario_nombre,
            COALESCE(NULLIF(ma.alias, ''), ma.nombre) AS maquina_nombre,
            ma.alias AS maquina_alias,
            mo.nombre AS molde_nombre,
            co.nombre AS color_nombre,
            co.rgb AS color_rgb,
            cm.nombre AS categoria_material_nombre,
            su.nombre AS sucursal_nombre,
            pr.descripcion AS producto_descripcion,
            pr.js_configuracion_empaquetado,
            COALESCE(rpm_count.items_count, 0) AS items_count,
            COALESCE(rpm_count.materiales_detalle, '[]'::jsonb) AS materiales_detalle,
            cfg.item,
            cfg.item->>'salida_produccion' AS unidad_salida_produccion,
            cfg.item->>'salida_merma'      AS unidad_salida_merma,
            x.item AS item_vivo

        FROM produccion pd
        LEFT JOIN operario op ON op.id = pd.operario_id
        LEFT JOIN maquina ma ON ma.id = pd.maquina_id
        LEFT JOIN molde mo ON mo.id = pd.molde_id
        LEFT JOIN color co ON co.id = pd.color_id
        LEFT JOIN categoria_material cm ON cm.id = pd.categoria_material_id
        LEFT JOIN sucursal su ON su.id = pd.sucursal
        LEFT JOIN producto pr ON NULLIF(split_part(pd.unico_molde_producto,'-', 2), '')::bigint = pr.id
        LEFT JOIN LATERAL jsonb_array_elements(pr.js_configuracion) AS x(item) ON (x.item->>'molde_id')::bigint = mo.id
        LEFT JOIN LATERAL (SELECT COALESCE(pd.js_configuracion_moment, x.item) AS item) cfg ON true
        LEFT JOIN (
            SELECT rpm.produccion_id,
                   COUNT(*) AS items_count,
                   jsonb_agg(jsonb_build_object(
                       'nombre', m.nombre,
                       'cantidad', rpm.cantidad,
                       'unidad', um.nombre_corto
                   ) ORDER BY m.nombre) AS materiales_detalle
            FROM rel_produccion_material rpm
            JOIN material m ON m.id = rpm.material_id
            LEFT JOIN unidad_medida um ON um.id = m.unidad_medida_id
            WHERE rpm.deleted_at IS NULL
            GROUP BY rpm.produccion_id
        ) rpm_count ON rpm_count.produccion_id = pd.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY pd.enviado_ensamblaje ASC, pd.id DESC
    ";
        $result = executeQuery($conectar, $sql, $params);

        $moldesCompartidosIds = [];
        foreach ($result as $fila) {
            if (empty($fila['item_vivo']) && empty($fila['producto_descripcion']) && !empty($fila['molde_id'])) {
                $moldesCompartidosIds[] = (int)$fila['molde_id'];
            }
        }
        $itemsCompartidosPorMolde = obtenerItemsConfigMoldesCompartidos($conectar, $moldesCompartidosIds);

        foreach ($result as &$fila) {
            $fila['materiales_detalle'] = !empty($fila['materiales_detalle'])
                ? (json_decode($fila['materiales_detalle'], true) ?: [])
                : [];
            $fila['cierre_cambio_molde'] = !empty($fila['cierre_cambio_molde'])
                ? (json_decode($fila['cierre_cambio_molde'], true) ?: null) : null;
            $fila['ultimo_evento_pausa'] = !empty($fila['ultimo_evento_pausa'])
                ? (json_decode($fila['ultimo_evento_pausa'], true) ?: null) : null;
            $fila['origen_cambio_molde_evento'] = !empty($fila['origen_cambio_molde_evento'])
                ? (json_decode($fila['origen_cambio_molde_evento'], true) ?: null) : null;
            $fila['produccion_destino_cambio_molde'] = !empty($fila['produccion_destino_cambio_molde'])
                ? (int)$fila['produccion_destino_cambio_molde'] : null;
            $fila['puede_registrar_emergencia'] = !empty($fila['cierre_cambio_molde'])
                && empty($fila['produccion_destino_cambio_molde']);
            $imagenes = !empty($fila['js_images']) ? json_decode($fila['js_images'], true) : [];
            $fila['fotos_pesaje'] = [];
            if (is_array($imagenes)) {
                foreach ($imagenes as $imagen) {
                    if (is_array($imagen) && ($imagen['tipo'] ?? '') === 'pesaje_produccion' && !empty($imagen['url'])) {
                        $rutaFoto = $imagen['ruta'] ?? $imagen['url'];
                        // Compatibilidad con las fotos ya guardadas como URL absoluta.
                        $rutaFoto = preg_replace('#^https?://res\.cloudinary\.com/#i', '', (string)$rutaFoto);
                        $fila['fotos_pesaje'][] = [
                            'url' => ltrim($rutaFoto, '/'),
                            'nombre' => $imagen['nombre'] ?? 'Foto del pesaje',
                        ];
                    }
                }
            }
            $operariosUltimoTurno = !empty($fila['operarios_ultimo_turno'])
                ? (json_decode($fila['operarios_ultimo_turno'], true) ?: [])
                : [];
            $fila['js_operarios_activos'] = $operariosUltimoTurno;
            $idsTurnoActual = array_values(array_filter(array_map(
                static fn($op) => (int)($op['operario_id'] ?? 0),
                $operariosUltimoTurno
            )));
            $operariosHistoricos = !empty($fila['js_operarios'])
                ? (json_decode($fila['js_operarios'], true) ?: [])
                : [];
            $idsHistoricos = array_map(
                static fn($op) => (int)($op['operario_id'] ?? 0),
                $operariosHistoricos
            );
            $idSesionOperario = (int)($_SESSION['operario_id'] ?? 0);
            $puedeOperarTurno = $idsTurnoActual
                ? in_array($idSesionOperario, $idsTurnoActual, true)
                : ((int)($fila['operario_id'] ?? 0) === $idSesionOperario
                    || in_array($idSesionOperario, $idsHistoricos, true));
            $fila['regularizacion_stock_molde'] = in_array($fila['regularizacion_stock_molde'] ?? null, [true, 1, '1', 't', 'true'], true);
            $fila['puede_gestionar'] = (empty($_SESSION['operario_id']) || $puedeOperarTurno)
                && !$fila['regularizacion_stock_molde'];
            // Una pausa queda disponible para que cualquier operario activo
            // pueda asumirla; al reanudar, solo el turno nuevo podrá avanzar.
            $fila['puede_reanudar'] = empty($_SESSION['operario_id']) || !empty($fila['detenido_fecha']);
            $fila['js_cantidades_merma'] = !empty($fila['js_cantidades_merma'])
                ? json_decode($fila['js_cantidades_merma'], true)
                : [];
            $fila['js_cantidades_salientes'] = !empty($fila['js_cantidades_salientes'])
                ? json_decode($fila['js_cantidades_salientes'], true)
                : [];
            $fila['js_realizado_por_fuera'] = !empty($fila['js_realizado_por_fuera'])
                ? json_decode($fila['js_realizado_por_fuera'], true)
                : [];
            $fila['realizado_por_fuera'] = in_array($fila['realizado_por_fuera'] ?? null, [true, 1, '1', 't', 'true'], true);
            $fila['completo'] = in_array($fila['completo'], [true, 1, '1', 't', 'true'], true);
            $fila['enviado_ensamblaje'] = in_array($fila['enviado_ensamblaje'], [true, 1, '1', 't', 'true'], true);
            $fila['pases_finalizados'] = in_array($fila['pases_finalizados'], [true, 1, '1', 't', 'true'], true)
                || $fila['enviado_ensamblaje'];
            // Conserva la fecha para mostrarla en las tarjetas y usa `detenido`
            // como indicador booleano en las reglas de interfaz.
            $fila['detenido'] = !empty($fila['detenido_fecha']);
            unset($fila['operarios_ultimo_turno']);

            $fila['js_operarios'] = !empty($fila['js_operarios'])   // <-- AGREGAR ESTO
                ? json_decode($fila['js_operarios'], true)
                : [];

            $itemFoto = !empty($fila['js_configuracion_moment']) ? json_decode($fila['js_configuracion_moment'], true) : null;
            $itemVivo = !empty($fila['item_vivo']) ? json_decode($fila['item_vivo'], true) : null;
            if (!$itemVivo && empty($fila['producto_descripcion'])) {
                $itemVivo = $itemsCompartidosPorMolde[(int)$fila['molde_id']] ?? null;
            }
            $forzarVigente = empty($fila['enviado_ensamblaje']);
            $fila['item'] = mergeItemConConfigVigente($itemFoto, $itemVivo, $forzarVigente);
            unset($fila['item_vivo']);
        }
        unset($fila);

        // Corrige/asegura 'salida_produccion' y 'salida_merma' desde el ID
        // real de unidad_medida, en una sola consulta batched.
        $result = resolverUnidadesEtapaLote($conectar, $result);
        $result = resolverConfigEmpaquetadoLote($conectar, $result); // <-- agregar
        responder(true, 'OK', ['producciones' => $result]);
    }
function buscarCategoriasMaterial()
{
    $conectar = conectar_oll_BD();
    $sql = "SELECT id, nombre FROM categoria_material WHERE deleted_at IS NULL ORDER BY nombre";
    $result = executeQuery($conectar, $sql, []);
    responder(true, 'OK', ['categorias' => $result]);
}

function obtenerProduccion($id)
{
    $conectar = conectar_oll_BD();
    if (!$id) responder(false, 'ID inválido.');

    $produccion = executeQuery(
        $conectar,
        "SELECT pd.*,
                op.nombre_completo AS operario_nombre, COALESCE(NULLIF(ma.alias, ''), ma.nombre) AS maquina_nombre,
                ma.alias AS maquina_alias,
                mo.nombre AS molde_nombre,
                co.nombre AS color_nombre, co.rgb AS color_rgb,
                cm.nombre AS categoria_material_nombre,
                cfg.item,
                cfg.item->>'salida_produccion' AS unidad_salida_produccion,
                cfg.item->>'salida_merma'      AS unidad_salida_merma,
                x.item AS item_vivo
         FROM produccion pd
         LEFT JOIN operario op ON op.id = pd.operario_id
         LEFT JOIN maquina ma ON ma.id = pd.maquina_id
         LEFT JOIN molde mo ON mo.id = pd.molde_id
         LEFT JOIN color co ON co.id = pd.color_id
         LEFT JOIN categoria_material cm ON cm.id = pd.categoria_material_id
         LEFT JOIN producto pr ON NULLIF(split_part(pd.unico_molde_producto,'-', 2), '')::bigint = pr.id
         LEFT JOIN LATERAL jsonb_array_elements(pr.js_configuracion) AS x(item) ON (x.item->>'molde_id')::bigint = mo.id
         LEFT JOIN LATERAL (SELECT COALESCE(pd.js_configuracion_moment, x.item) AS item) cfg ON true
         WHERE pd.id = :id",
        ['id' => $id]
    );

    // FIX: antes, por falta de llaves, el "responder(false, 'no encontrado')"
    // se ejecutaba SIEMPRE (existiera o no el registro), porque el `if` sin
    // llaves solo "adoptaba" la línea del json_decode, no la de responder().
    // Esto hacía fallar OBTENERPRODUCCION (usado al editar un avance) el
    // 100% de las veces. Ahora sí corta la ejecución únicamente cuando el
    // registro no existe.
    if (empty($produccion)) {
        responder(false, 'Registro de producción no encontrado.');
    }
    verificarPropietarioOperario($conectar, (int) $id);

    $produccion[0]['js_operarios'] = !empty($produccion[0]['js_operarios'])   // <-- AGREGAR ESTO
        ? json_decode($produccion[0]['js_operarios'], true)
        : [];

    $itemFoto = !empty($produccion[0]['js_configuracion_moment']) ? json_decode($produccion[0]['js_configuracion_moment'], true) : null;
    $itemVivo = !empty($produccion[0]['item_vivo']) ? json_decode($produccion[0]['item_vivo'], true) : null;
    $partesUnico = explode('-', (string) ($produccion[0]['unico_molde_producto'] ?? ''));
    if (!$itemVivo && (empty($partesUnico[1]) || (int) $partesUnico[1] <= 0)) {
        $itemVivo = obtenerItemConfigMoldeCompartido($conectar, (int) $produccion[0]['molde_id']);
    }
    $forzarVigente = empty($produccion[0]['enviado_ensamblaje']);
    $produccion[0]['item'] = mergeItemConConfigVigente($itemFoto, $itemVivo, $forzarVigente);
    unset($produccion[0]['item_vivo']);
    // Detalle con toda la info del lote de origen (se conserva para
    // trazabilidad interna, aunque el formulario ya no la muestre línea
    // por línea: el frontend agrupa estas filas por material_id).
        $detalle = executeQuery(
        $conectar,
        "SELECT rpm.id, rpm.produccion_id, rpm.material_id, rpm.cantidad, rpm.comentario,
                m.nombre AS material_nombre,
                ub.nombre_corto AS unidad_base_corto
        FROM rel_produccion_material rpm
        JOIN material m ON m.id = rpm.material_id
        LEFT JOIN unidad_medida ub ON ub.id = m.unidad_medida_id
        WHERE rpm.produccion_id = :id AND rpm.deleted_at IS NULL
        ORDER BY rpm.id",
        ['id' => $id]
    );

    responder(true, 'OK', ['produccion' => $produccion[0], 'detalle' => $detalle]);
}


function verificarPropietarioOperario($conectar, int $produccionId): void
{
    if (empty($_SESSION['operario_id'])) return; // request de admin, sin restricción

    $fila = executeQuery(
        $conectar,
        "SELECT operario_id, js_operarios FROM produccion WHERE id = :id",
        ['id' => $produccionId]
    );
    if (empty($fila)) return; // el propio flujo de cada acción ya valida "no encontrado"

    $participantes = json_decode($fila[0]['js_operarios'] ?? '[]', true) ?: [];
    $idsParticipantes = array_map(static fn($op) => (int)($op['operario_id'] ?? 0), $participantes);
    if ((int)($fila[0]['operario_id'] ?? 0) !== (int)$_SESSION['operario_id']
        && !in_array((int)$_SESSION['operario_id'], $idsParticipantes, true)) {
        responder(false, 'No puedes modificar un avance de producción que no es tuyo.');
    }
}

// Un operario (sesión operario_id) solo puede editar/eliminar un avance
// mientras no haya finalizado ni se haya enviado a la etapa siguiente.
function verificarNoEnviadoParaOperario($conectar, int $produccionId): void
{
    if (empty($_SESSION['operario_id'])) return; // admin, sin restricción

    $fila = executeQuery(
        $conectar,
        "SELECT fecha_hora_fin, enviado_ensamblaje, js_cantidades_salientes FROM produccion WHERE id = :id",
        ['id' => $produccionId]
    );
    if (empty($fila)) return; // el flujo normal ya valida "no encontrado"

    if (!empty($fila[0]['fecha_hora_fin']) || !empty($fila[0]['enviado_ensamblaje'])
        || !empty(json_decode($fila[0]['js_cantidades_salientes'] ?? '[]', true))) {
        responder(false, 'Esta producción ya finalizó. Solo un administrador puede editarla o eliminarla.');
    }
}


function mergeItemConConfigVigente(?array $itemFoto, ?array $itemVigente, bool $forzarVigente = false): ?array
{
    if ($itemVigente === null) return $itemFoto;
    if ($itemFoto === null) return $itemVigente;

    if ($forzarVigente) {
        // Avance aún NO enviado a ensamblaje/empaquetado: la config
        // vigente del molde/producto manda siempre (el usuario pudo
        // haber corregido las unidades después de crear el avance).
        // Solo se rellena desde la foto lo que ya no exista en la
        // config vigente (ej. si el campo fue eliminado del molde).
        foreach ($itemFoto as $campo => $valor) {
            if (!array_key_exists($campo, $itemVigente) || $itemVigente[$campo] === null || $itemVigente[$campo] === '') {
                $itemVigente[$campo] = $valor;
            }
        }
        return $itemVigente;
    }

    // Avance YA enviado: se respeta el histórico, solo se rellenan
    // campos que la foto nunca tuvo (compatibilidad con avances viejos).
    foreach ($itemVigente as $campo => $valor) {
        if (!array_key_exists($campo, $itemFoto) || $itemFoto[$campo] === null || $itemFoto[$campo] === '') {
            $itemFoto[$campo] = $valor;
        }
    }
    return $itemFoto;
}

/**
 * Resuelve (o corrige) el texto de unidad ('KG', 'UND', etc.) de un item
 * de configuración a partir de su *_unidad_medida_id real, en vez de
 * confiar en el campo de texto plano ('salida_produccion' / 'salida_merma')
 * que pudiera venir vacío o desactualizado desde el editor de producto.
 * Así 'salida_merma' SIEMPRE respeta lo configurado, igual que
 * 'salida_produccion' — mismo criterio, misma fuente de verdad (el ID).
 */
function resolverUnidadesEtapaItem($conectar, ?array $item): ?array
{
    if (!$item) return $item;

    $idProduccion = !empty($item['salida_produccion_unidad_medida_id']) ? intval($item['salida_produccion_unidad_medida_id']) : null;
    $idMerma      = !empty($item['salida_merma_unidad_medida_id']) ? intval($item['salida_merma_unidad_medida_id']) : null;

    $ids = array_values(array_unique(array_filter([$idProduccion, $idMerma])));
    if (empty($ids)) return $item;

    $placeholders = [];
    $params = [];
    foreach ($ids as $i => $uid) {
        $key = "u$i";
        $placeholders[] = ":$key";
        $params[$key] = $uid;
    }
    $rows = executeQuery(
        $conectar,
        "SELECT id, UPPER(nombre_corto) AS nombre_corto FROM unidad_medida WHERE id IN (" . implode(',', $placeholders) . ")",
        $params
    );
    $porId = [];
    foreach ($rows as $r) $porId[$r['id']] = $r['nombre_corto'];

    if ($idProduccion && isset($porId[$idProduccion])) {
        $item['salida_produccion'] = $porId[$idProduccion];
    }
    if ($idMerma && isset($porId[$idMerma])) {
        $item['salida_merma'] = $porId[$idMerma];
    }

    return $item;
}

function resolverConfigEmpaquetadoLote($conectar, array $filas): array
{
    $idsUnicos = [];
    foreach ($filas as $fila) {
        if (empty($fila['js_configuracion_empaquetado'])) continue;
        $cfg = json_decode($fila['js_configuracion_empaquetado'], true);
        if (!empty($cfg['salida_empaquetado_unidad_medida_id'])) {
            $idsUnicos[] = intval($cfg['salida_empaquetado_unidad_medida_id']);
        }
    }
    $idsUnicos = array_values(array_unique($idsUnicos));
    $porId = [];
    if (!empty($idsUnicos)) {
        $placeholders = [];
        $params = [];
        foreach ($idsUnicos as $i => $uid) {
            $key = "u$i";
            $placeholders[] = ":$key";
            $params[$key] = $uid;
        }
        $rows = executeQuery(
            $conectar,
            "SELECT id, UPPER(nombre_corto) AS nombre_corto FROM unidad_medida WHERE id IN (" . implode(',', $placeholders) . ")",
            $params
        );
        foreach ($rows as $r) $porId[$r['id']] = $r['nombre_corto'];
    }

    foreach ($filas as &$fila) {
        $cfg = !empty($fila['js_configuracion_empaquetado'])
            ? json_decode($fila['js_configuracion_empaquetado'], true)
            : [];
        $uid = !empty($cfg['salida_empaquetado_unidad_medida_id']) ? intval($cfg['salida_empaquetado_unidad_medida_id']) : null;
        $fila['config_empaquetado'] = [
            'salida_empaquetado_unidad_medida_id' => $uid,
            'salida_empaquetado' => $uid && isset($porId[$uid]) ? $porId[$uid] : 'KG',
        ];
        unset($fila['js_configuracion_empaquetado']); // ya no lo necesitas crudo
    }
    unset($fila);

    return $filas;
}
/**
 * Versión "batched" de resolverUnidadesEtapaItem() para listados: resuelve
 * los textos de unidad de TODAS las filas con una sola consulta a
 * unidad_medida (en vez de una consulta por fila -> evita N+1 en
 * listarProducciones()).
 */
function resolverUnidadesEtapaLote($conectar, array $filas): array
{
    $idsUnicos = [];
    foreach ($filas as $fila) {
        $item = $fila['item'] ?? null;
        if (!$item) continue;
        if (!empty($item['salida_produccion_unidad_medida_id'])) $idsUnicos[] = intval($item['salida_produccion_unidad_medida_id']);
        if (!empty($item['salida_merma_unidad_medida_id']))      $idsUnicos[] = intval($item['salida_merma_unidad_medida_id']);
    }
    $idsUnicos = array_values(array_unique($idsUnicos));
    if (empty($idsUnicos)) return $filas;

    $placeholders = [];
    $params = [];
    foreach ($idsUnicos as $i => $uid) {
        $key = "u$i";
        $placeholders[] = ":$key";
        $params[$key] = $uid;
    }
    $rows = executeQuery(
        $conectar,
        "SELECT id, UPPER(nombre_corto) AS nombre_corto FROM unidad_medida WHERE id IN (" . implode(',', $placeholders) . ")",
        $params
    );
    $porId = [];
    foreach ($rows as $r) $porId[$r['id']] = $r['nombre_corto'];

    foreach ($filas as &$fila) {
        $item = $fila['item'] ?? null;
        if (!$item) continue;
        $idProd  = !empty($item['salida_produccion_unidad_medida_id']) ? intval($item['salida_produccion_unidad_medida_id']) : null;
        $idMerma = !empty($item['salida_merma_unidad_medida_id']) ? intval($item['salida_merma_unidad_medida_id']) : null;
        if ($idProd && isset($porId[$idProd]))   $item['salida_produccion'] = $porId[$idProd];
        if ($idMerma && isset($porId[$idMerma])) $item['salida_merma']      = $porId[$idMerma];
        $fila['item'] = $item;
    }
    unset($fila);

    return $filas;
}

/**
 * Busca la única variante de salida directa de un molde compartido que
 * corresponde a la categoría de material seleccionada.
 */
function obtenerProductoDirectoMoldeCompartidoPorCategoria($conectar, int $moldeId, int $categoriaMaterialId): ?array
{
    if ($moldeId <= 0 || $categoriaMaterialId <= 0) return null;

    $rows = executeQuery($conectar, "
        SELECT DISTINCT pr.id AS producto_id, x.item AS configuracion
        FROM molde m
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
        JOIN producto pr ON pr.id = NULLIF(rel->>'producto_id', '')::bigint
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(pr.js_configuracion, '[]'::jsonb)) x(item)
        WHERE m.id = :molde_id
          AND NULLIF(x.item->>'molde_id', '')::bigint = m.id
          AND LOWER(TRIM(COALESCE(x.item->>'necesita_ensamblaje', ''))) = 'no'
          AND NULLIF(x.item->>'categoria_material_id', '')::int = :categoria_material_id
        ORDER BY pr.id
    ", [
        'molde_id' => $moldeId,
        'categoria_material_id' => $categoriaMaterialId,
    ]);

    // Si la categoría apunta a más de un SKU, no elegir uno arbitrariamente.
    if (count($rows) !== 1) return null;
    $configuracion = json_decode($rows[0]['configuracion'] ?? '', true);
    if (!is_array($configuracion)) return null;

    return [
        'producto_id' => (int)$rows[0]['producto_id'],
        'configuracion' => $configuracion,
    ];
}

function obtenerItemConfigProduccion($conectar, int $produccionId): ?array
{
    $rows = executeQuery($conectar, "
        SELECT js_configuracion_moment, molde_id, unico_molde_producto, enviado_ensamblaje
        FROM produccion
        WHERE id = :id
    ", ['id' => $produccionId]);

    if (empty($rows)) return null;

    $itemFoto = null;
    if (!empty($rows[0]['js_configuracion_moment'])) {
        $decoded = json_decode($rows[0]['js_configuracion_moment'], true);
        if (is_array($decoded)) $itemFoto = $decoded;
    }

    $partes     = explode('-', $rows[0]['unico_molde_producto'] ?? '');
    $productoId = isset($partes[1]) ? intval($partes[1]) : 0;
    $itemVivo   = obtenerItemConfigProductoMolde($conectar, $productoId, (int) $rows[0]['molde_id']);
    if (!$itemVivo && $productoId <= 0) $itemVivo = obtenerItemConfigMoldeCompartido($conectar, (int) $rows[0]['molde_id']);

    $forzarVigente = empty($rows[0]['enviado_ensamblaje']);
    $item = mergeItemConConfigVigente($itemFoto, $itemVivo, $forzarVigente);

    return resolverUnidadesEtapaItem($conectar, $item);
}
function obtenerUnidadEtapa(?array $item, string $campo): string
{
    if ($item && !empty($item[$campo])) {
        return strtoupper(trim($item[$campo]));
    }
    // Igual que en el frontend: si falta la unidad de merma puntual,
    // se hereda la unidad de producción del mismo molde en vez de
    // asumir KG por defecto.
    if ($campo === 'salida_merma' && $item && !empty($item['salida_produccion'])) {
        return strtoupper(trim($item['salida_produccion']));
    }
    return 'KG';
}

function guardarProduccion()
{
    $conectar = conectar_oll_BD();

    $id = intval($_POST['id'] ?? 0);
    if ($id > 0) {
        $regularizada = executeQuery($conectar, "SELECT js_session->>'tipo' AS tipo FROM produccion WHERE id = :id", ['id' => $id]);
        if (($regularizada[0]['tipo'] ?? '') === 'REGULARIZACION_STOCK_MOLDE') {
            responder(false, 'Este registro es una regularización de stock; no se edita como una producción normal.');
        }
    }

    // Lista de operarios participantes. En tablet se incluye siempre al
    // usuario de sesión y también los adicionales seleccionados; en admin se
    // usa operario_id como principal más el array recibido en "operarios".
    $operariosParticipantesIds = [];   // <-- NUEVO

    if (!empty($_SESSION['operario_id'])) {
        $operario_id = intval($_SESSION['operario_id']);
        $chk = executeQuery($conectar, "
            SELECT id FROM operario
            WHERE id = :id AND activo = true
              AND EXISTS (
                  SELECT 1 FROM jsonb_array_elements(COALESCE(js_etapas_relacionadas, '[]'::jsonb)) AS et
                  WHERE et->>'nombre' ILIKE '%PRODUC%'
              )
        ", ['id' => $operario_id]);
        if (empty($chk)) {
            responder(false, 'Tu usuario ya no tiene acceso al módulo de Producción. Contacta a un administrador.');
        }
        $operariosParticipantesIds[] = $operario_id;   // <-- NUEVO
    } else {
        $operario_id = !empty($_POST['operario_id']) ? intval($_POST['operario_id']) : null;
        if ($operario_id) $operariosParticipantesIds[] = $operario_id;   // <-- NUEVO
    }

    // Operarios adicionales enviados desde tablet o admin (opcional).
    $operariosExtraRaw = json_decode($_POST['operarios'] ?? '[]', true);
    if (is_array($operariosExtraRaw)) {
        foreach ($operariosExtraRaw as $oid) {
            $oid = intval($oid);
            if ($oid > 0) $operariosParticipantesIds[] = $oid;
        }
    }
    $operariosParticipantesIds = array_values(array_unique($operariosParticipantesIds));
    // --- fin bloque nuevo ---

    $sucursal_id = !empty($_POST['sucursal_id']) ? intval($_POST['sucursal_id']) : null;
    $maquina_id  = !empty($_POST['maquina_id']) ? intval($_POST['maquina_id']) : null;
    $categoria_material_id = !empty($_POST['categoria_material_id']) ? intval($_POST['categoria_material_id']) : null;
    $molde_id           = intval($_POST['molde_id'] ?? 0);
    $unico_molde        = trim($_POST['unico_molde'] ?? '');    // "{molde_id}-{producto_id}"
    $molde_producto     = trim($_POST['molde_producto'] ?? ''); // "MOLDE — PRODUCTO"
    $relacionesProducto = [];

    if ($molde_id > 0) {
        $moldeFila = executeQuery($conectar, "SELECT nombre, js_producto FROM molde WHERE id = :id AND deleted_at IS NULL", ['id' => $molde_id]);
        if (empty($moldeFila)) responder(false, 'El molde seleccionado no existe o está inactivo.');
        $relacionesProducto = json_decode($moldeFila[0]['js_producto'] ?? '[]', true) ?: [];
        if (empty($relacionesProducto)) responder(false, 'El molde seleccionado no está asociado a ningún producto. Configúralo primero en Moldes.');
        $molde_producto = $moldeFila[0]['nombre'];
        if (count($relacionesProducto) > 1) {
            // Para moldes compartidos, solo se asigna producto en Producción
            // cuando su configuración directa a Empaquetado declara la
            // categoría de material que identifica ese SKU. Los flujos
            // compartidos que pasan por Ensamblaje mantienen producto 0.
            $partesProductoSolicitado = explode('-', $unico_molde);
            $productoSolicitadoId = (int)($partesProductoSolicitado[1] ?? 0);
            $configSolicitada = $productoSolicitadoId > 0
                ? obtenerItemConfigProductoMolde($conectar, $productoSolicitadoId, $molde_id)
                : null;

            // Cuando un molde compartido tiene variantes directas (como
            // Colgador Adulto de Primera y Segunda), la categoría elegida en
            // Producción identifica cuál producto terminado corresponde.
            if ($productoSolicitadoId <= 0 && $categoria_material_id) {
                $variantePorCategoria = obtenerProductoDirectoMoldeCompartidoPorCategoria(
                    $conectar,
                    $molde_id,
                    $categoria_material_id
                );
                if ($variantePorCategoria) {
                    $productoSolicitadoId = (int)$variantePorCategoria['producto_id'];
                    $configSolicitada = $variantePorCategoria['configuracion'];
                }
            }
            $esSalidaDirectaConfigurada = is_array($configSolicitada)
                && strtolower(trim((string)($configSolicitada['necesita_ensamblaje'] ?? ''))) === 'no';

            if ($esSalidaDirectaConfigurada) {
                $categoriaConfigurada = (int)($configSolicitada['categoria_material_id'] ?? 0);
                if ($categoriaConfigurada <= 0 || !$categoria_material_id) {
                    responder(false, 'Este producto comparte molde y requiere que selecciones su categoría de material configurada antes de registrarlo.');
                }
                if ($categoriaConfigurada !== $categoria_material_id) {
                    responder(false, 'La categoría de material no corresponde al producto seleccionado para este molde compartido.');
                }
                $unico_molde = $molde_id . '-' . $productoSolicitadoId;
            } else {
                $unico_molde = $molde_id . '-0';
            }
        } else {
            $unico_molde = $molde_id . '-' . (int) ($relacionesProducto[0]['producto_id'] ?? 0);
        }
    }

    $partesUnico = explode('-', $unico_molde);
    $productoIdParaConfig = isset($partesUnico[1]) ? intval($partesUnico[1]) : 0;

    // En una producción por cambio de molde, la categoría pertenece a la
    // variante de destino. Usa su configuración cuando la define, no la
    // categoría de la producción que se cerró.
    if ($id === 0 && (int)($_POST['origen_cambio_molde_id'] ?? 0) > 0 && $productoIdParaConfig > 0) {
        $configDestino = obtenerItemConfigProductoMolde($conectar, $productoIdParaConfig, $molde_id);
        $categoriaDestino = (int)($configDestino['categoria_material_id'] ?? 0);
        if ($categoriaDestino > 0) $categoria_material_id = $categoriaDestino;
    }

    $jsConfigMoment = null;
    if ($id === 0) {
        $itemConfigMoment = $productoIdParaConfig > 0
            ? obtenerItemConfigProductoMolde($conectar, $productoIdParaConfig, $molde_id)
            : obtenerItemConfigMoldeCompartido($conectar, $molde_id);
        $jsConfigMoment = $itemConfigMoment ? json_encode($itemConfigMoment, JSON_UNESCAPED_UNICODE) : null;
    } else {
        $registroActualParaFoto = executeQuery(
            $conectar,
            "SELECT molde_id, unico_molde_producto, js_configuracion_moment FROM produccion WHERE id = :id",
            ['id' => $id]
        );
        $sinFotoPrevia = empty($registroActualParaFoto) || empty($registroActualParaFoto[0]['js_configuracion_moment']);
        $moldeCambio    = !empty($registroActualParaFoto) && (
            (int) $registroActualParaFoto[0]['molde_id'] !== $molde_id
            || (string) $registroActualParaFoto[0]['unico_molde_producto'] !== $unico_molde
        );

        if ($sinFotoPrevia || $moldeCambio) {
            $itemConfigMoment = $productoIdParaConfig > 0
                ? obtenerItemConfigProductoMolde($conectar, $productoIdParaConfig, $molde_id)
                : obtenerItemConfigMoldeCompartido($conectar, $molde_id);
            $jsConfigMoment = $itemConfigMoment ? json_encode($itemConfigMoment, JSON_UNESCAPED_UNICODE) : null;
        } else {
            $jsConfigMoment = $registroActualParaFoto[0]['js_configuracion_moment'];
        }
    }
    $cantidad           = intval($_POST['cantidad'] ?? 0); // kg insertados en máquina en este avance
    $fecha              = trim($_POST['fecha'] ?? '');
    $observaciones      = trim($_POST['observaciones'] ?? '');
    $detalleJson        = trim($_POST['detalle'] ?? '[]');

    $orden_id     = null;
    $esEmergencia = false;
    $origenCambioMoldeId = (int)($_POST['origen_cambio_molde_id'] ?? 0);
    $productoDestinoEmergenciaId = (int)($_POST['producto_destino_emergencia_id'] ?? 0);
    $esAltaPorEmergencia = $id === 0 && $origenCambioMoldeId > 0;

    // ── Validaciones básicas ─────────────────────────────────────────────────
    if ($cantidad < 0 || ($cantidad === 0 && !$esAltaPorEmergencia)) {
        responder(false, 'La cantidad de kg insertados debe ser mayor a 0.');
    }
    if ($molde_id <= 0) responder(false, 'Debes seleccionar el molde usado en este avance.');
    if (empty($unico_molde) || empty($molde_producto)) {
        responder(false, 'Debes seleccionar un producto y su molde asociado.');
    }

    if (!$maquina_id) responder(false, 'Debes seleccionar la máquina utilizada.');
    $maq = executeQuery($conectar, "SELECT id FROM maquina WHERE id = :id AND deleted_at IS NULL", ['id' => $maquina_id]);
    if (empty($maq)) responder(false, 'La máquina seleccionada no existe o está inactiva.');

    if (!$categoria_material_id) responder(false, 'Debes seleccionar la categoría de material.');
    $cat = executeQuery($conectar, "SELECT id FROM categoria_material WHERE id = :id AND deleted_at IS NULL", ['id' => $categoria_material_id]);
    if (empty($cat)) responder(false, 'La categoría de material seleccionada no existe o está inactiva.');

    if (!$sucursal_id) responder(false, 'Debes seleccionar la sucursal.');
    $suc = executeQuery($conectar, "SELECT id FROM sucursal WHERE id = :id AND delete_at IS NULL", ['id' => $sucursal_id]);
    if (empty($suc)) responder(false, 'La sucursal seleccionada no existe o está inactiva.');
    
    // Validar que los operarios participantes existan y estén activos.  <-- NUEVO
    if (!empty($operariosParticipantesIds)) {
        $placeholders = [];
        $params = [];
        foreach ($operariosParticipantesIds as $i => $oid) {
            $key = "op$i";
            $placeholders[] = ":$key";
            $params[$key] = $oid;
        }
        $filasOp = executeQuery(
            $conectar,
            "SELECT id FROM operario WHERE id IN (" . implode(',', $placeholders) . ") AND activo = true",
            $params
        );
        if (count($filasOp) !== count($operariosParticipantesIds)) {
            responder(false, 'Uno o más operarios seleccionados no existen o están inactivos.');
        }
    }
    $jsOperarios = construirJsOperarios($conectar, $operariosParticipantesIds);   // <-- NUEVO

    $detalleEntrada = json_decode($detalleJson, true);
    if (!is_array($detalleEntrada)) $detalleEntrada = [];

    $detalle = [];
    foreach ($detalleEntrada as $linea) {
        $materialId = intval($linea['material_id'] ?? 0);
        $cant       = floatval($linea['cantidad'] ?? 0);
        $comentario = trim($linea['comentario'] ?? '');

        if ($materialId <= 0 || $cant <= 0) continue;

        $detalle[] = [
            'material_id' => $materialId,
            'cantidad'    => $cant,
            'comentario'  => $comentario ?: null,
        ];
    }

    // NUEVO: ya no se permite un avance sin materiales/tintes consumidos.
    if (empty($detalle) && !$esAltaPorEmergencia) {
        responder(false, 'Debes agregar al menos un material o tinte consumido en este avance.');
    }

    // El cliente filtra el menú por el molde/producto, pero también se valida
    // aquí para impedir que una petición manipulada descuente insumos ajenos.
    if (!empty($detalle)) {
        $productosPermitidos = $productoIdParaConfig > 0
            ? [$productoIdParaConfig]
            : array_values(array_unique(array_filter(array_map(
                static fn($relacion) => (int)($relacion['producto_id'] ?? 0),
                $relacionesProducto
            ))));
        if (!$productosPermitidos) {
            responder(false, 'No se pudieron determinar los productos asociados al molde para validar los materiales.');
        }

        $idsMaterial = array_values(array_unique(array_map(static fn($linea) => (int)$linea['material_id'], $detalle)));
        $phMateriales = [];
        $phProductos = [];
        $paramsValidacion = [];
        foreach ($idsMaterial as $i => $materialId) {
            $key = 'material_' . $i;
            $phMateriales[] = ':' . $key;
            $paramsValidacion[$key] = $materialId;
        }
        foreach ($productosPermitidos as $i => $productoPermitido) {
            $key = 'producto_' . $i;
            $phProductos[] = ':' . $key;
            $paramsValidacion[$key] = $productoPermitido;
        }
        $materialesValidos = executeQuery($conectar, "
            SELECT DISTINCT m.id
            FROM material m
            WHERE m.id IN (" . implode(',', $phMateriales) . ")
              AND m.deleted_at IS NULL
              AND EXISTS (
                  SELECT 1 FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) jp
                  WHERE (jp->>'producto_id')::int IN (" . implode(',', $phProductos) . ")
              )
        ", $paramsValidacion);
        if (count($materialesValidos) !== count($idsMaterial)) {
            responder(false, 'Uno o más materiales no están configurados para el producto o molde seleccionado. Actualiza la lista y vuelve a intentarlo.');
        }
    }

    // El color final puede obtenerse mezclando varios tintes, por lo que se
    // registra por separado del detalle de materiales consumidos.
    $color_id = intval($_POST['color_id'] ?? 0);
    if ($color_id > 0) {
        $colorActivo = executeQuery($conectar, "SELECT id FROM color WHERE id = :id AND deleted_at IS NULL", ['id' => $color_id]);
        if (empty($colorActivo)) responder(false, 'El color final seleccionado no existe o está inactivo.');
    } else {
        // Compatibilidad con clientes anteriores que todavía no envían color_id.
        $color_id = determinarColorDesdeDetalle($conectar, $detalle);
    }

    $conectar->beginTransaction();
    try {
        if ($id === 0) {
            // ── CREACIÓN ─────────────────────────────────────────────────────
            $cambios = [[
                'campo' => 'Producción', 'valor_antes' => '(nuevo)',
                'valor_despues' => "Avance de $cantidad kg, " . count($detalle) . ' material(es) consumido(s)',
            ]];
            $movimiento   = obtenerMovimientoSesion('crear', $cambios);
            $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
            $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

            $nuevaProduccion = executeQuery($conectar, "
                INSERT INTO produccion (
                    operario_id, maquina_id, molde_id, color_id, cantidad,
                    categoria_material_id, sucursal, unico_molde_producto, molde_producto,
                    fecha, observaciones, js_configuracion_moment, js_operarios,
                    created_at, updated_at, js_session, js_historial
                ) VALUES (
                    :operario_id, :maquina_id, :molde_id, :color_id, :cantidad,
                    :categoria_material_id, :sucursal_id, :unico_molde, :molde_producto,
                    :fecha, :observaciones, :js_config_moment, :js_operarios,
                    NOW(), NOW(), :js_session, :js_historial
                ) RETURNING id
            ", [
                'operario_id'            => $operario_id,
                'maquina_id'             => $maquina_id,
                'molde_id'               => $molde_id,
                'color_id'               => $color_id,
                'cantidad'               => $cantidad,
                'categoria_material_id'  => $categoria_material_id,
                'sucursal_id'            => $sucursal_id,
                'unico_molde'            => $unico_molde,
                'molde_producto'         => $molde_producto,
                'fecha'                  => $fecha,
                'observaciones'          => $observaciones ?: null,
                'js_config_moment'       => $jsConfigMoment,
                'js_operarios'           => $jsOperarios,   // <-- NUEVO
                'js_session'             => $js_session,
                'js_historial'           => $js_historial,
            ]);
            $produccionId = $nuevaProduccion[0]['id'] ?? null;
            if (!$produccionId) throw new Exception('No se pudo crear el registro de producción.');

            if ($origenCambioMoldeId > 0) {
                $origen = executeQuery($conectar, "SELECT id,
                    (SELECT evt FROM unnest(COALESCE(js_casusticas, ARRAY[]::jsonb[])) WITH ORDINALITY AS ev(evt, ord)
                     WHERE evt->>'tipo' = 'cierre_cambio_molde' ORDER BY ord DESC LIMIT 1) AS cierre_cambio_molde,
                    EXISTS (SELECT 1 FROM unnest(COALESCE(js_casusticas, ARRAY[]::jsonb[])) evt
                            WHERE evt->>'tipo' = 'vinculo_cambio_molde') AS ya_vinculada
                    FROM produccion WHERE id = :id FOR UPDATE", ['id' => $origenCambioMoldeId]);
                if (empty($origen)) throw new Exception('No se encontró la producción que originó el cambio de molde.');
                $cierreOrigen = is_array($origen[0]['cierre_cambio_molde'] ?? null)
                    ? $origen[0]['cierre_cambio_molde'] : (json_decode($origen[0]['cierre_cambio_molde'] ?? '', true) ?: null);
                $yaVinculada = in_array($origen[0]['ya_vinculada'] ?? false, [true, 1, '1', 't', 'true'], true);
                if (!$cierreOrigen || $yaVinculada) throw new Exception('Esta producción ya no tiene un cambio de molde pendiente de registrar.');
                if ((int)($cierreOrigen['molde_destino_id'] ?? 0) !== $molde_id
                    || (int)($cierreOrigen['producto_destino_id'] ?? 0) !== $productoDestinoEmergenciaId
                    || ($productoIdParaConfig > 0 && $productoDestinoEmergenciaId !== $productoIdParaConfig)) {
                    throw new Exception('El producto y molde de la nueva producción no coinciden con la emergencia registrada.');
                }
                $eventoOrigen = [
                    'evento_id' => bin2hex(random_bytes(12)), 'tipo' => 'vinculo_cambio_molde',
                    'fecha' => date('Y-m-d H:i:s'), 'produccion_origen_id' => $origenCambioMoldeId,
                    'produccion_destino_id' => (int)$produccionId,
                    'user_id' => (int)($_SESSION['operario_id'] ?? $_SESSION['usuario_id'] ?? 0),
                    'usuario' => (string)($_SESSION['operario_nombre'] ?? $_SESSION['nombre_usuario'] ?? $_SESSION['user_usuario'] ?? 'Sistema'),
                    'materiales_nuevos_registrados' => $detalle,
                ];
                executeNonQuery($conectar, "UPDATE produccion SET js_casusticas = array_append(COALESCE(js_casusticas, ARRAY[]::jsonb[]), CAST(:evento AS jsonb)), updated_at = NOW() WHERE id = :id", [
                    'evento' => json_encode($eventoOrigen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'id' => $origenCambioMoldeId,
                ]);
                $eventoDestino = [
                    'evento_id' => bin2hex(random_bytes(12)), 'tipo' => 'produccion_por_cambio_molde',
                    'fecha' => date('Y-m-d H:i:s'), 'produccion_origen_id' => $origenCambioMoldeId,
                    'molde_destino_id' => $molde_id, 'producto_destino_id' => $productoDestinoEmergenciaId,
                    'remanente_origen' => ['estado' => 'no_medido', 'cantidad' => null, 'unidad' => null],
                    'nota' => 'El remanente de la corrida anterior no se pesó. Los materiales de esta producción son los registrados como nuevos.',
                ];
                executeNonQuery($conectar, "UPDATE produccion SET js_casusticas = array_append(COALESCE(js_casusticas, ARRAY[]::jsonb[]), CAST(:evento AS jsonb)) WHERE id = :id", [
                    'evento' => json_encode($eventoDestino, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'id' => $produccionId,
                ]);
            }

            if (!empty($detalle)) {
                insertarLineasYRestarStock($conectar, $produccionId, $detalle);
            }

            $conectar->commit();
            responder(true, 'Producción registrada correctamente.', [
                'id' => $produccionId, 'modo' => 'crear',
            ]);
        } else {
            // ── EDICIÓN ──────────────────────────────────────────────────────
            $actual = executeQuery($conectar, "SELECT * FROM produccion WHERE id = :id", ['id' => $id]);
            if (empty($actual)) throw new Exception('Registro de producción no encontrado.');
            if (!empty($_SESSION['operario_id'])) {
                verificarPropietarioOperario($conectar, $id);
                if (!empty($actual[0]['fecha_hora_fin']) || !empty($actual[0]['enviado_ensamblaje'])
                    || !empty(json_decode($actual[0]['js_cantidades_salientes'] ?? '[]', true))) {
                    throw new Exception('Esta producción ya finalizó. Solo un administrador puede editarla.');
                }
            }
            if (!empty($actual[0]['deleted_at'])) {
                throw new Exception('No puedes editar un registro inactivo. Reactívalo primero.');
            }
            $produccionAnterior = $actual[0];

            $lineasAnteriores = executeQuery(
                $conectar,
                "SELECT * FROM rel_produccion_material WHERE produccion_id = :id AND deleted_at IS NULL",
                ['id' => $id]
            );
            foreach ($lineasAnteriores as $linea) {
                executeNonQuery(
                    $conectar,
                    "UPDATE material SET stock_actual = stock_actual + :cantidad WHERE id = :mid",
                    ['cantidad' => $linea['cantidad'], 'mid' => $linea['material_id']]
                );
            }
            executeNonQuery($conectar, "DELETE FROM rel_produccion_material WHERE produccion_id = :id", ['id' => $id]);

            if (!empty($detalle)) {
                insertarLineasYRestarStock($conectar, $id, $detalle);
            }

            $cambios = [[
                'campo' => 'Producción',
                'valor_antes' => $produccionAnterior['cantidad'] . ' kg',
                'valor_despues' => "$cantidad kg, " . count($detalle) . ' material(es)',
            ]];
            $movimiento   = obtenerMovimientoSesion('editar', $cambios);
            $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
            $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

            executeNonQuery($conectar, "
                UPDATE produccion SET
                    operario_id            = :operario_id,
                    maquina_id             = :maquina_id,
                    molde_id               = :molde_id,
                    color_id               = :color_id,
                    cantidad               = :cantidad,
                    categoria_material_id  = :categoria_material_id,
                    sucursal            = :sucursal_id,
                    unico_molde_producto   = :unico_molde,
                    molde_producto         = :molde_producto,
                    fecha                  = :fecha,
                    observaciones          = :observaciones,
                    js_configuracion_moment = :js_config_moment,
                    js_operarios           = :js_operarios,
                    updated_at             = NOW(),
                    js_session             = :js_session,
                    js_historial           = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
                WHERE id = :id
            ", [
                'operario_id'            => $operario_id,
                'maquina_id'             => $maquina_id,
                'molde_id'               => $molde_id,
                'color_id'               => $color_id,
                'cantidad'               => $cantidad,
                'categoria_material_id'  => $categoria_material_id,
                'sucursal_id'            => $sucursal_id,
                'unico_molde'            => $unico_molde,
                'molde_producto'         => $molde_producto,
                'fecha'                  => $fecha,
                'observaciones'          => $observaciones ?: null,
                'js_config_moment'       => $jsConfigMoment,
                'js_operarios'           => $jsOperarios,   // <-- NUEVO
                'js_session'             => $js_session,
                'js_historial'           => $js_historial,
                'id'                     => $id,
            ]);
            $conectar->commit();
            responder(true, 'Producción actualizada correctamente.', [
                'id' => $id, 'modo' => 'editar',
            ]);
        }
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error guardando producción: " . $e->getMessage());
        responder(false, 'No se pudo guardar la producción: ' . $e->getMessage());
    }
}

// Deriva el color del avance a partir de los tintes consumidos en él — ya
// no se pide un selector de color aparte porque el nombre del tinte ya lo
// dice ("TINTE AZUL" -> color "AZUL"). Si el ticket trae varios tintes de
// distinto color, gana el de mayor cantidad consumida. Si ningún material
// del detalle es un tinte reconocido, el avance queda sin color (NULL) —
// ej. material natural, sin tinte agregado.
function determinarColorDesdeDetalle($conectar, array $detalle): ?int
{
    $materialIds = array_values(array_unique(array_map(fn($l) => intval($l['material_id']), $detalle)));
    if (empty($materialIds)) return null;

    $placeholders = [];
    $params = [];
    foreach ($materialIds as $i => $mid) {
        $key = "m$i";
        $placeholders[] = ":$key";
        $params[$key] = $mid;
    }

    $rows = executeQuery($conectar, "
        SELECT m.id AS material_id, co.id AS color_id
        FROM material m
        JOIN color co ON co.deleted_at IS NULL
            AND UPPER(TRIM(co.nombre)) = UPPER(TRIM(REGEXP_REPLACE(m.nombre, '^TINTE\\s+', '', 'i')))
        WHERE m.color = true AND m.id IN (" . implode(',', $placeholders) . ")
    ", $params);

    if (empty($rows)) return null;

    $colorPorMaterial = [];
    foreach ($rows as $r) $colorPorMaterial[$r['material_id']] = (int) $r['color_id'];

    $cantidadPorColor = [];
    foreach ($detalle as $linea) {
        $mid = intval($linea['material_id']);
        if (!isset($colorPorMaterial[$mid])) continue;
        $cid = $colorPorMaterial[$mid];
        $cantidadPorColor[$cid] = ($cantidadPorColor[$cid] ?? 0) + floatval($linea['cantidad']);
    }
    if (empty($cantidadPorColor)) return null;

    arsort($cantidadPorColor);
    return array_key_first($cantidadPorColor);
}
/**
 * Valida y descuenta cada línea del detalle directamente contra
 * material.stock_actual. Ya NO reparte por lotes/FIFO: se inserta una
 * sola línea por material en rel_produccion_material, sin
 * rel_compra_material_id (queda NULL — ya no hay lote de origen puntual).
 * La trazabilidad por lote de compra queda descontinuada para avances de
 * producción; el stock_actual del material es ahora la única fuente de
 * verdad de disponibilidad.
 */
function insertarLineasYRestarStock($conectar, int $produccionId, array $detalle): void
{
    foreach ($detalle as $linea) {
        $materialId = $linea['material_id'];
        $cantidad   = round((float) $linea['cantidad'], 4);
        $comentario = $linea['comentario'];

        descontarStockMaterial($conectar, (int)$materialId, $cantidad);

        $movimiento   = obtenerMovimientoSesion('crear_linea');
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        executeNonQuery($conectar, "
            INSERT INTO rel_produccion_material (
                produccion_id, material_id, rel_compra_material_id, cantidad, comentario,
                created_at, updated_at, js_session, js_historial
            ) VALUES (
                :produccion_id, :material_id, NULL, :cantidad, :comentario,
                NOW(), NOW(), :js_session, :js_historial
            )
        ", [
            'produccion_id' => $produccionId,
            'material_id'   => $materialId,
            'cantidad'      => $cantidad,
            'comentario'    => $comentario,
            'js_session'    => $js_session,
            'js_historial'  => $js_historial,
        ]);

    }
}
function agregarMaterialProduccion(): void
{
    $conectar = conectar_oll_BD();
    $id = (int)($_POST['id'] ?? 0);
    $detalleEntrada = json_decode($_POST['detalle'] ?? '[]', true);
    if ($id <= 0 || !is_array($detalleEntrada) || empty($detalleEntrada)) {
        responder(false, 'Selecciona al menos un material y su cantidad.');
    }

    verificarPropietarioOperario($conectar, $id);
    $detalle = [];
    foreach ($detalleEntrada as $linea) {
        $materialId = (int)($linea['material_id'] ?? 0);
        $cantidad = (float)($linea['cantidad'] ?? 0);
        if ($materialId <= 0 || $cantidad <= 0) continue;
        $detalle[] = ['material_id' => $materialId, 'cantidad' => $cantidad,
            'comentario' => trim((string)($linea['comentario'] ?? '')) ?: null];
    }
    if (empty($detalle)) responder(false, 'Ingresa una cantidad válida para el material.');

    $conectar->beginTransaction();
    try {
        $produccion = executeQuery($conectar, "SELECT id, deleted_at, fecha_hora_inicio, fecha_hora_fin, detenido,
            enviado_ensamblaje, pases_finalizados, unico_molde_producto,
            (SELECT evt FROM unnest(COALESCE(js_casusticas, ARRAY[]::jsonb[])) WITH ORDINALITY AS ev(evt, ord)
             WHERE evt->>'tipo' = 'produccion_por_cambio_molde' ORDER BY ord DESC LIMIT 1) AS evento_emergencia
            FROM produccion WHERE id = :id FOR UPDATE", ['id' => $id]);
        if (empty($produccion)) throw new Exception('Producción no encontrada.');
        $p = $produccion[0];
        $enviado = in_array($p['enviado_ensamblaje'] ?? null, [true, 1, '1', 't', 'true'], true);
        $pasesFinalizados = in_array($p['pases_finalizados'] ?? null, [true, 1, '1', 't', 'true'], true);
        if (!empty($p['deleted_at']) || empty($p['fecha_hora_inicio']) || !empty($p['fecha_hora_fin'])
            || !empty($p['detenido']) || $enviado || $pasesFinalizados) {
            throw new Exception('Solo puedes añadir material a una producción activa y en curso.');
        }

        $partes = explode('-', (string)($p['unico_molde_producto'] ?? ''));
        $eventoEmergencia = !empty($p['evento_emergencia']) ? json_decode($p['evento_emergencia'], true) : null;
        $productoId = (int)($eventoEmergencia['producto_destino_id'] ?? ($partes[1] ?? 0));
        foreach ($detalle as $linea) {
            $params = ['id' => $linea['material_id']];
            $sqlMaterial = "SELECT id FROM material WHERE id = :id AND deleted_at IS NULL";
            if ($productoId > 0) {
                $sqlMaterial .= " AND EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(js_producto, '[]'::jsonb)) jp WHERE (jp->>'producto_id')::int = :producto_id)";
                $params['producto_id'] = $productoId;
            }
            if (empty(executeQuery($conectar, $sqlMaterial, $params))) {
                throw new Exception('Uno de los materiales no está activo o no corresponde al producto de esta corrida.');
            }
        }

        insertarLineasYRestarStock($conectar, $id, $detalle);
        $materialIds = array_values(array_unique(array_map(static fn($linea) => (int)$linea['material_id'], $detalle)));
        $placeholdersMaterial = [];
        $paramsMaterial = [];
        foreach ($materialIds as $i => $materialId) {
            $clave = 'material_agregado_' . $i;
            $placeholdersMaterial[] = ':' . $clave;
            $paramsMaterial[$clave] = $materialId;
        }
        $unidadesMateriales = executeQuery($conectar, "SELECT mt.id, um.equivalencia AS equivalencia_material,
                ukg.equivalencia AS equivalencia_kg
            FROM material mt
            JOIN unidad_medida um ON um.id = mt.unidad_medida_id
            LEFT JOIN unidad_medida ukg ON COALESCE(ukg.unidad_base_id, ukg.id) = COALESCE(um.unidad_base_id, um.id)
                AND UPPER(TRIM(ukg.nombre_corto)) = 'KG'
            WHERE mt.id IN (" . implode(',', $placeholdersMaterial) . ")", $paramsMaterial);
        $unidadPorMaterial = [];
        foreach ($unidadesMateriales as $unidadMaterial) $unidadPorMaterial[(int)$unidadMaterial['id']] = $unidadMaterial;
        $cantidadMaterialAgregadaKg = 0.0;
        foreach ($detalle as $linea) {
            $unidadMaterial = $unidadPorMaterial[(int)$linea['material_id']] ?? null;
            $equivalenciaKg = (float)($unidadMaterial['equivalencia_kg'] ?? 0);
            if ($unidadMaterial && $equivalenciaKg > 0) {
                $cantidadMaterialAgregadaKg += (float)$linea['cantidad']
                    * (float)$unidadMaterial['equivalencia_material'] / $equivalenciaKg;
            }
        }
        $evento = ['tipo' => 'material_agregado_a_produccion', 'fecha' => date('Y-m-d H:i:s'),
            'materiales' => $detalle, 'cantidad_agregada_kg' => $cantidadMaterialAgregadaKg,
            'cantidad_reflejada_en_total' => false,
            'user_id' => (int)($_SESSION['operario_id'] ?? $_SESSION['usuario_id'] ?? 0),
            'usuario' => (string)($_SESSION['operario_nombre'] ?? $_SESSION['nombre_usuario'] ?? 'Sistema')];
        $cambios = [['campo' => 'Material agregado', 'valor_antes' => '—', 'valor_despues' => count($detalle) . ' material(es)']];
        $mov = obtenerMovimientoSesion('agregar_material', $cambios);
        executeNonQuery($conectar, "UPDATE produccion SET js_casusticas = array_append(COALESCE(js_casusticas, ARRAY[]::jsonb[]), CAST(:evento AS jsonb)),
            updated_at = NOW(), js_session = :sesion,
            js_historial = COALESCE(js_historial, '[]'::jsonb) || :historial::jsonb WHERE id = :id", [
            'evento' => json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'sesion' => json_encode($mov, JSON_UNESCAPED_UNICODE),
            'historial' => json_encode([$mov], JSON_UNESCAPED_UNICODE), 'id' => $id,
        ]);
        $conectar->commit();
        responder(true, 'Material agregado a la producción.');
    } catch (Throwable $e) {
        if ($conectar->inTransaction()) $conectar->rollBack();
        responder(false, $e->getMessage());
    }
}

// Soft delete: revierte el stock (devuelve la cantidad consumida) de las
// líneas activas y desactiva el avance + sus líneas.
function eliminarProduccion()
{
    $conectar = conectar_oll_BD();
    $id = intval($_POST['id'] ?? 0);
    if (!$id) responder(false, 'ID inválido.');

    verificarPropietarioOperario($conectar, $id);
    verificarNoEnviadoParaOperario($conectar, $id);

    $existe = executeQuery($conectar, "SELECT id, deleted_at, js_session->>'tipo' AS tipo FROM produccion WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de producción no encontrado.');
    if (($existe[0]['tipo'] ?? '') === 'REGULARIZACION_STOCK_MOLDE') responder(false, 'No se puede desactivar una regularización desde Producción porque podría estar consumida en Ensamblaje.');
    if (!empty($existe[0]['deleted_at'])) responder(false, 'Este registro ya estaba inactivo.');

    $conectar->beginTransaction();
    try {
        $lineas = executeQuery(
            $conectar,
            "SELECT * FROM rel_produccion_material WHERE produccion_id = :id AND deleted_at IS NULL",
            ['id' => $id]
        );

        foreach ($lineas as $linea) {
            executeNonQuery(
                $conectar,
                "UPDATE material SET stock_actual = stock_actual + :cantidad WHERE id = :mid",
                ['cantidad' => $linea['cantidad'], 'mid' => $linea['material_id']]
            );
        }

        executeNonQuery(
            $conectar,
            "UPDATE rel_produccion_material SET deleted_at = NOW(), updated_at = NOW() WHERE produccion_id = :id AND deleted_at IS NULL",
            ['id' => $id]
        );

        $cambios = [[
            'campo' => 'Estado', 'valor_antes' => 'Activo', 'valor_despues' => 'Inactivo (stock revertido)',
        ]];
        $movimiento   = obtenerMovimientoSesion('desactivar', $cambios);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        executeNonQuery(
            $conectar,
            "UPDATE produccion SET
                deleted_at   = NOW(),
                updated_at   = NOW(),
                js_session   = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id",
            ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]
        );

        $conectar->commit();
        responder(true, 'Producción desactivada y stock revertido correctamente.');
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error desactivando producción: " . $e->getMessage());
        responder(false, 'No se pudo desactivar la producción: ' . $e->getMessage());
    }
}

// Restaura las líneas que fueron desactivadas junto con el avance y vuelve
// a restar su cantidad del stock.
function reactivarProduccion()
{
    if (!empty($_SESSION['operario_id'])) responder(false, 'Solo un administrador puede reactivar producciones.');
    $conectar = conectar_oll_BD();
    $id = intval($_POST['id'] ?? 0);
    if (!$id) responder(false, 'ID inválido.');

    $existe = executeQuery($conectar, "SELECT id, deleted_at, js_session->>'tipo' AS tipo FROM produccion WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de producción no encontrado.');
    if (($existe[0]['tipo'] ?? '') === 'REGULARIZACION_STOCK_MOLDE') responder(false, 'No se puede reactivar una regularización desde Producción; registra el ajuste desde Moldes.');
    if (empty($existe[0]['deleted_at'])) responder(false, 'Este registro ya estaba activo.');

    $conectar->beginTransaction();
    try {
        $lineas = executeQuery(
            $conectar,
            "SELECT * FROM rel_produccion_material WHERE produccion_id = :id AND deleted_at IS NOT NULL",
            ['id' => $id]
        );

        foreach ($lineas as $linea) {
            descontarStockMaterial($conectar, (int)$linea['material_id'], (float)$linea['cantidad']);
        }

        executeNonQuery(
            $conectar,
            "UPDATE rel_produccion_material SET deleted_at = NULL, updated_at = NOW() WHERE produccion_id = :id AND deleted_at IS NOT NULL",
            ['id' => $id]
        );

        $cambios = [[
            'campo' => 'Estado', 'valor_antes' => 'Inactivo', 'valor_despues' => 'Activo (stock vuelto a descontar)',
        ]];
        $movimiento   = obtenerMovimientoSesion('reactivar', $cambios);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        executeNonQuery(
            $conectar,
            "UPDATE produccion SET
                deleted_at   = NULL,
                updated_at   = NOW(),
                js_session   = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id",
            ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]
        );

        $conectar->commit();
        responder(true, 'Producción reactivada y stock actualizado correctamente.');
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error reactivando producción: " . $e->getMessage());
        responder(false, 'No se pudo reactivar la producción: ' . $e->getMessage());
    }
}

function enviarAEnsamblaje()
{
    $conectar = conectar_oll_BD();
    $id = intval($_POST['id'] ?? 0);
    $cantidadProducida = floatval($_POST['cantidad_producida'] ?? 0);
    $realizadoPorFueraRaw = strtolower(trim((string)($_POST['realizado_por_fuera'] ?? 'false')));
    if (!in_array($realizadoPorFueraRaw, ['true', 'false', '1', '0'], true)) {
        responder(false, 'Indica si esta pasada se enviará a un servicio externo.');
    }
    $realizadoPorFuera = HABILITAR_ENSAMBLAJE_EXTERNO && in_array($realizadoPorFueraRaw, ['true', '1'], true);
    $enviadoA = trim((string)($_POST['enviado_a'] ?? ''));
    if ($realizadoPorFuera && $enviadoA === '') {
        responder(false, 'Indica a quién se enviará esta pasada externa.');
    }
    if (mb_strlen($enviadoA) > 160) responder(false, 'El destinatario no puede superar 160 caracteres.');
    $completoRaw = strtolower(trim($_POST['completo'] ?? ''));
    $ultimaPasadaRaw = strtolower(trim($_POST['ultima_pasada'] ?? 'false'));
    if (!in_array($completoRaw, ['true', 'false', '1', '0'], true)) {
        responder(false, 'Indica si la producción está completa.');
    }
    if (!in_array($ultimaPasadaRaw, ['true', 'false', '1', '0'], true)) {
        responder(false, 'Indica si esta es la última pasada.');
    }
    $completo = in_array($completoRaw, ['true', '1'], true);
    $ultimaPasada = $completo || in_array($ultimaPasadaRaw, ['true', '1'], true);
    $pausarDespues = in_array(strtolower(trim($_POST['pausar_despues'] ?? 'false')), ['true', '1'], true);
    $motivoPausa = trim($_POST['motivo_pausa'] ?? 'cambio_turno');
    if ($pausarDespues && !in_array($motivoPausa, ['cambio_turno', 'emergencia_molde', 'otro'], true)) {
        responder(false, 'Selecciona un motivo válido para detener la producción.');
    }
    $motivoPausaDetalle = trim((string)($_POST['motivo_pausa_detalle'] ?? ''));
    $observacionesPausa = trim((string)($_POST['comentario_pausa'] ?? ''));
    if ($pausarDespues && $motivoPausa === 'otro' && $motivoPausaDetalle === '') {
        responder(false, 'Especifica el motivo del paro.');
    }
    if (mb_strlen($motivoPausaDetalle) > 160 || mb_strlen($observacionesPausa) > 1000) {
        responder(false, 'El motivo u observaciones del paro superan la longitud permitida.');
    }
    $pausaDetalleRaw = json_decode($_POST['pausa_materiales'] ?? '[]', true);
    if ($pausarDespues && $motivoPausa === 'cambio_turno' && ($completo || $ultimaPasada)) {
        responder(false, 'Una producción no puede pausarse y finalizarse en el mismo avance.');
    }
    $cierrePorCambioMolde = $pausarDespues && $motivoPausa === 'emergencia_molde';
    if ($cierrePorCambioMolde) {
        // El cierre administrativo por cambio de molde no significa que se
        // haya consumido toda la cantidad de la producción original.
        $completo = false;
        $ultimaPasada = in_array($ultimaPasadaRaw, ['true', '1'], true);
    }
    $finalizarCorrida = $ultimaPasada || $cierrePorCambioMolde;
    if ($pausarDespues && !is_array($pausaDetalleRaw)) {
        responder(false, 'El detalle de materiales sobrantes no tiene un formato válido.');
    }

    // Desglose opcional: cuánto produjo cada operario cuando el avance
    // tiene varios participantes. Si viene vacío (avance de un solo
    // operario), simplemente no se toca js_operarios.
    $desgloseRaw = json_decode($_POST['desglose_operarios'] ?? '[]', true);
    $unidadesMixtasRaw = json_decode($_POST['unidades_mixtas_operarios'] ?? '[]', true);
    $esSalidaMixta = isset($_POST['unidades_mixtas_operarios']);
    if ($esSalidaMixta && !is_array($unidadesMixtasRaw)) responder(false, 'El detalle de docenas y unidades no tiene un formato válido.');
    $desgloseUnidadesPorOperario = [];
    $desglosePorOperario = [];
    if (is_array($desgloseRaw)) {
        foreach ($desgloseRaw as $item) {
            if (!is_array($item)) {
                responder(false, 'El desglose por operario tiene un formato inválido.');
            }
            $oid  = intval($item['operario_id'] ?? 0);
            $cantRaw = $item['cantidad'] ?? null;
            if ($oid <= 0 || !is_numeric($cantRaw) || (float)$cantRaw < 0 || isset($desglosePorOperario[$oid])) {
                responder(false, 'El desglose por operario contiene una cantidad inválida o repetida.');
            }
            $desglosePorOperario[$oid] = (float)$cantRaw;
        }
    } elseif (isset($_POST['desglose_operarios'])) {
        responder(false, 'El desglose por operario no tiene un formato válido.');
    }

    if (!$id) responder(false, 'ID inválido.');
    if (!$esSalidaMixta && $cantidadProducida <= 0) responder(false, 'La cantidad producida debe ser mayor a 0.');

    // La evidencia de pesaje es obligatoria tanto para el admin como para el
    // operario. Ambos flujos capturan desde cámara en vivo (sin galería).
    $requiereFotoPesaje = true;
    $fotosPesaje = [];
    $totalBytesFotos = 0;
    $archivosSubidos = $_FILES['fotos_pesaje'] ?? null;
    if (is_array($archivosSubidos) && isset($archivosSubidos['name']) && is_array($archivosSubidos['name'])) {
        foreach ($archivosSubidos['name'] as $i => $nombreOriginal) {
            $errorArchivo = (int) ($archivosSubidos['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($errorArchivo === UPLOAD_ERR_NO_FILE) continue;
            if ($errorArchivo !== UPLOAD_ERR_OK) {
                responder(false, 'No se pudo recibir una de las fotos. Revisa el tamaño y vuelve a intentarlo.');
            }
            $fotosPesaje[] = [
                'name' => $nombreOriginal,
                'tmp_name' => $archivosSubidos['tmp_name'][$i] ?? '',
                'size' => (int) ($archivosSubidos['size'][$i] ?? 0),
            ];
        }
    }
    if (count($fotosPesaje) > 3) responder(false, 'Puedes adjuntar como máximo 3 fotos del pesaje.');
    if ($requiereFotoPesaje && count($fotosPesaje) === 0) {
        responder(false, 'Debes tomar al menos una foto de la balanza con la cámara antes de enviar la producción.');
    }
    foreach ($fotosPesaje as $foto) {
        if ($foto['size'] <= 0 || $foto['size'] > 4 * 1024 * 1024) {
            responder(false, 'Cada foto del pesaje debe pesar como máximo 4 MB.');
        }
        $totalBytesFotos += $foto['size'];
        // getimagesize identifica el formato real sin depender de Fileinfo.
        $infoImagen = @getimagesize($foto['tmp_name']);
        if ($infoImagen === false || ($infoImagen[2] ?? null) !== IMAGETYPE_JPEG) {
            responder(false, 'Todas las evidencias deben ser fotos JPEG válidas tomadas con la cámara.');
        }
    }
    if ($totalBytesFotos > 7 * 1024 * 1024) {
        responder(false, 'El conjunto de fotos del pesaje supera el límite de 7 MB.');
    }

    verificarPropietarioOperario($conectar, $id);

    $existe = executeQuery(
        $conectar,
        "SELECT id, sucursal, deleted_at, fecha_hora_inicio, fecha_hora_fin, enviado_ensamblaje, molde_id, categoria_material_id, unico_molde_producto, js_operarios, maquina_id,
                js_cantidades_salientes, js_cantidades_merma, pases_finalizados, cantidad_producida_kg, js_casusticas, detenido,
                realizado_por_fuera, js_realizado_por_fuera,
                (SELECT evt->'operarios_ids' FROM unnest(COALESCE(js_casusticas, ARRAY[]::jsonb[])) WITH ORDINALITY AS ev(evt, ord)
                 WHERE evt->>'tipo' = 'reanudacion' ORDER BY ord DESC LIMIT 1) AS ultimo_turno_ids
         FROM produccion WHERE id = :id",
        ['id' => $id]
    );
    if (empty($existe)) responder(false, 'Registro de producción no encontrado.');

    $item = obtenerItemConfigProduccion($conectar, $id);
    $parteProductoProduccion = explode('-', (string) ($existe[0]['unico_molde_producto'] ?? ''));
    $productoIdProduccion = (int)($parteProductoProduccion[1] ?? 0);
    $unicoMoldeProduccion = (string)($existe[0]['unico_molde_producto'] ?? '');

    // Corrige avances compartidos antiguos que se guardaron sin SKU, usando
    // su categoría para identificar la variante directa de empaquetado.
    if ($productoIdProduccion <= 0) {
        $variantePorCategoria = obtenerProductoDirectoMoldeCompartidoPorCategoria(
            $conectar,
            (int)$existe[0]['molde_id'],
            (int)$existe[0]['categoria_material_id']
        );
        if ($variantePorCategoria) {
            $productoIdProduccion = (int)$variantePorCategoria['producto_id'];
            $unicoMoldeProduccion = (int)$existe[0]['molde_id'] . '-' . $productoIdProduccion;
            $item = resolverUnidadesEtapaItem($conectar, $variantePorCategoria['configuracion']);
        }
    }

    // Sin una variante inequívoca, el molde compartido sigue hacia Ensamblaje.
    $necesitaEnsamblaje = $productoIdProduccion <= 0
        || empty($item['necesita_ensamblaje'])
        || strtolower(trim((string)$item['necesita_ensamblaje'])) !== 'no';
    if ($realizadoPorFuera && !$necesitaEnsamblaje) {
        responder(false, 'Solo se puede enviar a un servicio externo una producción que requiere ensamblaje.');
    }
    if (!$necesitaEnsamblaje && $enviadoA !== '') {
        responder(false, 'El destinatario externo solo aplica a producciones que requieren ensamblaje.');
    }
    $destino = $necesitaEnsamblaje ? 'ensamblaje' : 'empaquetado';

    $unidadProduccion = obtenerUnidadEtapa($item, 'salida_produccion');

    if ($esSalidaMixta) {
        $productoNombre = '';
        if ($productoIdProduccion > 0) {
            $productoInfo = executeQuery($conectar, "SELECT descripcion FROM producto WHERE id = :id", ['id' => $productoIdProduccion]);
            $productoNombre = strtoupper((string)($productoInfo[0]['descripcion'] ?? ''));
        }
        if (!str_contains($productoNombre, 'COLGADOR ADULTO') || strtoupper($unidadProduccion) !== 'DOC') {
            responder(false, 'El registro en docenas y unidades solo está habilitado para Colgador Adulto (Primera y Segunda).');
        }
        $unidades = executeQuery($conectar, "SELECT UPPER(nombre_corto) AS codigo, equivalencia, COALESCE(unidad_base_id,id) AS familia FROM unidad_medida WHERE UPPER(nombre_corto) IN ('DOC','UND') AND deleted_at IS NULL");
        $equivalencias = [];
        foreach ($unidades as $u) $equivalencias[$u['codigo']] = $u;
        if (empty($equivalencias['DOC']) || empty($equivalencias['UND'])
            || (int)$equivalencias['DOC']['familia'] !== (int)$equivalencias['UND']['familia']) {
            responder(false, 'Configura DOC y UND en la misma familia de unidades de medida antes de registrar esta producción.');
        }
        $factorUndEnDoc = (float)$equivalencias['UND']['equivalencia'] / max((float)$equivalencias['DOC']['equivalencia'], 0.0000001);
        if ($factorUndEnDoc <= 0) responder(false, 'La equivalencia configurada entre DOC y UND no es válida.');
        $desglosePorOperario = [];
        foreach ($unidadesMixtasRaw as $filaMixta) {
            $oid = (int)($filaMixta['operario_id'] ?? 0);
            $cantidades = $filaMixta['cantidades'] ?? null;
            $doc = is_array($cantidades) ? ($cantidades['DOC'] ?? null) : null;
            $und = is_array($cantidades) ? ($cantidades['UND'] ?? null) : null;
            if ($oid <= 0 || !is_numeric($doc) || !is_numeric($und) || (float)$doc < 0 || (float)$und < 0
                || floor((float)$doc) != (float)$doc || floor((float)$und) != (float)$und || isset($desglosePorOperario[$oid])) {
                responder(false, 'Ingresa cantidades enteras válidas de docenas y unidades para cada operario.');
            }
            $desgloseUnidadesPorOperario[$oid] = ['DOC' => (float)$doc, 'UND' => (float)$und];
            $desglosePorOperario[$oid] = (float)$doc + (float)$und * $factorUndEnDoc;
        }
        $cantidadProducida = array_sum($desglosePorOperario);
        if ($cantidadProducida <= 0) responder(false, 'La cantidad producida debe ser mayor a 0.');
    }

    if (!$esSalidaMixta && $unidadProduccion !== 'KG' && floor($cantidadProducida) != $cantidadProducida) {
        responder(false, "La cantidad producida debe ser un número entero (unidad configurada: $unidadProduccion).");
    }

    if (!empty($existe[0]['deleted_at'])) responder(false, "No puedes enviar a $destino un registro inactivo.");
    if (empty($existe[0]['fecha_hora_inicio'])) responder(false, 'Primero debes iniciar la producción.');
    if (!empty($existe[0]['detenido'])) responder(false, 'Esta producción está pausada. Reanúdala antes de registrar otro avance.');
    $salidasPrevias = !empty($existe[0]['js_cantidades_salientes'])
        ? json_decode($existe[0]['js_cantidades_salientes'], true) : [];
    if (!is_array($salidasPrevias)) $salidasPrevias = [];
    if ($completo && !empty($salidasPrevias)) {
        responder(false, 'La producción solo puede marcarse completa en una sola pasada inicial.');
    }
    $pasesFinalizadosAntes = in_array($existe[0]['pases_finalizados'] ?? null, [true, 1, '1', 't', 'true'], true);
    $yaEnviado = in_array($existe[0]['enviado_ensamblaje'] ?? null, [true, 1, '1', 't', 'true'], true);
    if ($pasesFinalizadosAntes || $yaEnviado) {
        responder(false, "Las pasadas de este avance ya fueron finalizadas para $destino.");
    }

    $eventoPausa = null;
    $materialesPausa = [];
    $destinoMolde = 0;
    $moldeDestino = null;
    if ($cierrePorCambioMolde) {
        $destinoMolde = (int)($_POST['molde_destino_id'] ?? 0);
        $productoDestinoId = (int)($_POST['producto_destino_id'] ?? 0);
        if ($destinoMolde <= 0 || $productoDestinoId <= 0) responder(false, 'Selecciona el producto y molde que atenderán la emergencia.');
        $moldeDestino = executeQuery($conectar, "SELECT id, nombre FROM molde WHERE id = :id AND deleted_at IS NULL", ['id' => $destinoMolde]);
        if (empty($moldeDestino)) responder(false, 'El molde de emergencia no existe o está inactivo.');
        $relacion = executeQuery($conectar, "SELECT 1 FROM molde m CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) elem WHERE m.id = :molde_id AND (elem->>'producto_id')::int = :producto_id LIMIT 1", ['molde_id' => $destinoMolde, 'producto_id' => $productoDestinoId]);
        if (empty($relacion)) responder(false, 'El producto no corresponde al molde de emergencia seleccionado.');
    }
    if ($pausarDespues) {
        $eventoPausa = [
            'evento_id' => bin2hex(random_bytes(12)), 'tipo' => $cierrePorCambioMolde ? 'cierre_cambio_molde' : 'pausa',
            'motivo' => $motivoPausa,
            'motivo_detalle' => $motivoPausaDetalle ?: null,
            'fecha' => date('Y-m-d H:i:s'), 'detener' => !$cierrePorCambioMolde,
            'pasa_otro_molde' => $destinoMolde > 0,
            'molde_id' => $destinoMolde ?: null,
            'molde' => $moldeDestino[0]['nombre'] ?? null,
            'molde_destino_id' => $destinoMolde ?: null,
            'producto_destino_id' => $productoDestinoId ?? null,
            'remanente' => $cierrePorCambioMolde ? ['estado' => 'no_medido', 'cantidad' => null, 'unidad' => null] : null,
            'comentario' => $observacionesPausa,
            'maquina_id' => (int)$existe[0]['maquina_id'],
            // La sesión rápida del operario no tiene user_id ni nombre_completo:
            // su identidad válida es operario_id / operario_nombre.
            'actor_tipo' => !empty($_SESSION['operario_id']) ? 'operario' : 'usuario',
            'user_id' => (int)($_SESSION['operario_id'] ?? $_SESSION['usuario_id'] ?? 0),
            'operario_id' => !empty($_SESSION['operario_id']) ? (int)$_SESSION['operario_id'] : null,
            'usuario_id' => !empty($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null,
            'usuario' => (string)($_SESSION['operario_nombre'] ?? $_SESSION['nombre_usuario'] ?? $_SESSION['user_usuario'] ?? 'Sistema'),
            'operarios' => json_decode($existe[0]['js_operarios'] ?? '[]', true) ?: [],
        ];
    }

    // Si vino desglose, se inyecta 'cantidad_producida' dentro de cada
    // entrada de js_operarios que ya existía (id, nombre, cargo).
    $listaOperarios = json_decode($existe[0]['js_operarios'] ?? '[]', true) ?: [];

    $ultimoTurnoIds = !empty($existe[0]['ultimo_turno_ids']) ? json_decode($existe[0]['ultimo_turno_ids'], true) : null;
    $operariosQueProducenEstaPasada = is_array($ultimoTurnoIds)
        ? array_values(array_filter(array_map('intval', $ultimoTurnoIds), static fn($oid) => $oid > 0))
        : array_map(static fn($op) => (int)($op['operario_id'] ?? 0), $listaOperarios);
    if (!empty($_SESSION['operario_id']) && is_array($ultimoTurnoIds)
        && !in_array((int)$_SESSION['operario_id'], $operariosQueProducenEstaPasada, true)) {
        responder(false, 'Esta producción fue reasignada a otro turno. No puedes registrar avances.');
    }
    if ($esSalidaMixta || count($operariosQueProducenEstaPasada) > 1) {
        $idsParticipantes = $operariosQueProducenEstaPasada;
        $idsParticipantes = array_values(array_unique(array_filter($idsParticipantes, static fn($id) => $id > 0)));
        $idsConCantidad = array_keys($desglosePorOperario);
        sort($idsParticipantes);
        sort($idsConCantidad);
        if ($idsParticipantes !== $idsConCantidad) {
            responder(false, 'Asigna una cantidad a cada operario participante antes de enviar la producción.');
        }
        foreach ($desglosePorOperario as $cantidadIndividual) {
            if (!$esSalidaMixta && $unidadProduccion !== 'KG' && floor($cantidadIndividual) != $cantidadIndividual) {
                responder(false, "Las cantidades individuales deben ser enteras (unidad configurada: $unidadProduccion).");
            }
        }
        $sumaDesglose = array_sum($desglosePorOperario);
        if (abs($sumaDesglose - $cantidadProducida) > 0.0001) {
            responder(false, 'La suma del desglose debe coincidir con la cantidad producida total.');
        }
    }

    if (empty($desglosePorOperario) && count($operariosQueProducenEstaPasada) === 1) {
        $unicoId = (int)$operariosQueProducenEstaPasada[0];
        if ($unicoId > 0) {
            $desglosePorOperario[$unicoId] = $cantidadProducida;
        }
    }

    $jsOperariosActualizado = $existe[0]['js_operarios'];
    if (!empty($desglosePorOperario)) {
        foreach ($listaOperarios as &$op) {
            $oid = intval($op['operario_id'] ?? 0);
            if (isset($desglosePorOperario[$oid])) {
                $op['cantidad_producida'] = $desglosePorOperario[$oid];
                $op['unidad_producida'] = $unidadProduccion;
            }
        }
        unset($op);
        $jsOperariosActualizado = json_encode($listaOperarios, JSON_UNESCAPED_UNICODE);
    }

    $cambios = [[
        'campo' => "Envío a $destino",
        'valor_antes' => '(no enviado)',
        'valor_despues' => 'Pasada ' . (count($salidasPrevias) + 1) . ': '
            . $cantidadProducida . ' ' . strtolower($unidadProduccion)
            . ($completo ? ' (producción completa)' : ($ultimaPasada ? ' (última pasada)' : ' (pendiente de más pasadas)'))
            . (!empty($desglosePorOperario) ? ' (con desglose por operario)' : ''),
    ]];
    $movimiento   = obtenerMovimientoSesion('enviar_' . $destino, $cambios);
    $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

    $fotosCloudinary = [];
    $urlsFotosSubidas = [];
    foreach ($fotosPesaje as $i => $foto) {
        $subida = subirImagenACloudinary($foto['tmp_name'], 'pesaje_produccion_' . $id . '_' . ($i + 1) . '.jpg', 'produccion/pesajes');
        $urlsFotosSubidas[] = $subida['url'];
        $fotosCloudinary[] = [
            'tipo' => 'pesaje_produccion',
            'ruta' => preg_replace('#^https?://res\.cloudinary\.com/#i', '', $subida['url']),
            'nombre' => 'Foto del pesaje ' . ($i + 1),
            'public_id' => $subida['public_id'] ?? null,
        ];
    }
    $jsonFotoPesaje = !empty($fotosCloudinary)
        ? json_encode($fotosCloudinary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : null;

    // Cada envío es un registro inmutable de una pasada. Además de la
    // cantidad, se guarda quién produjo cuánto y la ruta de Cloudinary de
    // las fotos (sin repetir el dominio) para mantener la trazabilidad.
    $salidaActual = [
        'pasada' => count($salidasPrevias) + 1,
        'fecha' => date('Y-m-d H:i:s'),
        'cantidad' => $cantidadProducida,
        'unidad' => strtoupper($unidadProduccion),
        'completo' => $completo,
        'ultima_pasada' => $finalizarCorrida,
        'desglose_operarios' => array_values(array_map(
            static fn($operarioId, $cantidad) => [
                'operario_id' => (int)$operarioId,
                'cantidad' => (float)$cantidad,
                'unidad' => strtoupper($unidadProduccion),
            ],
            array_keys($desglosePorOperario),
            array_values($desglosePorOperario)
        )),
        'fotos_pesaje' => $fotosCloudinary,
        'destino_ensamblaje' => $necesitaEnsamblaje ? ($realizadoPorFuera ? 'externo' : 'local') : 'empaquetado',
        'enviado_a' => $realizadoPorFuera ? $enviadoA : null,
    ];
    // QR alfanumérico compacto: producción, sucursal, molde y pasada.
    // Las cantidades siguen siendo validadas en el servidor al escanear.
    $salidaActual['codigo_qr'] = sprintf(
        'PR-%010d-%05d-%05d-%05d',
        $id,
        (int)($existe[0]['sucursal'] ?? 0),
        (int)($existe[0]['molde_id'] ?? 0),
        (int)$salidaActual['pasada']
    );
    if ($esSalidaMixta) {
        $salidaActual['desglose_unidades_operarios'] = [];
        foreach ($desgloseUnidadesPorOperario as $operarioId => $cantidades) {
            $salidaActual['desglose_unidades_operarios'][] = [
                'operario_id' => (int)$operarioId,
                'cantidades' => ['DOC' => $cantidades['DOC'], 'UND' => $cantidades['UND']],
                'cantidad_base_doc' => (float)$desglosePorOperario[$operarioId],
            ];
        }
        $salidaActual['cantidades_por_unidad'] = [
            'DOC' => array_sum(array_column($desgloseUnidadesPorOperario, 'DOC')),
            'UND' => array_sum(array_column($desgloseUnidadesPorOperario, 'UND')),
        ];
    }
    $salidasActualizadas = $salidasPrevias;
    $mermasPreviasIds = [];
    foreach ($salidasPrevias as $salidaPrevia) {
        foreach (($salidaPrevia['mermas'] ?? []) as $mermaPrevia) {
            if (isset($mermaPrevia['id'])) $mermasPreviasIds[] = (int)$mermaPrevia['id'];
        }
    }
    $mermasRegistradas = !empty($existe[0]['js_cantidades_merma'])
        ? json_decode($existe[0]['js_cantidades_merma'], true) : [];
    if (!is_array($mermasRegistradas)) $mermasRegistradas = [];
    $mermasDeEstaPasada = array_values(array_filter(
        $mermasRegistradas,
        static fn($merma) => is_array($merma)
            && isset($merma['id'])
            && !in_array((int)$merma['id'], $mermasPreviasIds, true)
    ));
    $salidaActual['mermas'] = $mermasDeEstaPasada;
    $salidasActualizadas[] = $salidaActual;
    $enviosExternosPrevios = json_decode($existe[0]['js_realizado_por_fuera'] ?? '[]', true);
    if (!is_array($enviosExternosPrevios)) $enviosExternosPrevios = [];
    if ($realizadoPorFuera) {
        $enviosExternosPrevios[] = [
            'envio_id' => $id . ':' . $salidaActual['pasada'],
            'pasada' => (int)$salidaActual['pasada'],
            'destino' => 'externo',
            'enviado_a' => $enviadoA,
            'fecha_envio' => $salidaActual['fecha'],
            'cantidad_enviada' => (float)$cantidadProducida,
            'unidad' => strtoupper($unidadProduccion),
            'recepcion' => null,
        ];
    }
    $teniaPaseExterno = in_array($existe[0]['realizado_por_fuera'] ?? null, [true, 1, '1', 't', 'true'], true);
    $cantidadSalidaAcumulada = array_sum(array_map(
        static fn($salida) => (float)($salida['cantidad'] ?? 0),
        $salidasActualizadas
    ));
    $cantidadAcumuladaPorOperario = [];
    $unidadesAcumuladasPorOperario = [];
    foreach ($salidasActualizadas as $salida) {
        foreach (($salida['desglose_operarios'] ?? []) as $operarioSalida) {
            $operarioId = (int)($operarioSalida['operario_id'] ?? 0);
            if ($operarioId > 0) {
                $cantidadAcumuladaPorOperario[$operarioId] = ($cantidadAcumuladaPorOperario[$operarioId] ?? 0)
                    + (float)($operarioSalida['cantidad'] ?? 0);
            }
        }
        foreach (($salida['desglose_unidades_operarios'] ?? []) as $aporteMixto) {
            $operarioIdMixto = (int)($aporteMixto['operario_id'] ?? 0);
            if ($operarioIdMixto <= 0) continue;
            foreach (($aporteMixto['cantidades'] ?? []) as $codigoUnidad => $cantidadUnidad) {
                $codigoUnidad = strtoupper((string)$codigoUnidad);
                if (!in_array($codigoUnidad, ['DOC', 'UND'], true)) continue;
                $unidadesAcumuladasPorOperario[$operarioIdMixto][$codigoUnidad] = ($unidadesAcumuladasPorOperario[$operarioIdMixto][$codigoUnidad] ?? 0) + (float)$cantidadUnidad;
            }
        }
    }
    foreach ($listaOperarios as &$operarioResumen) {
        $operarioId = (int)($operarioResumen['operario_id'] ?? 0);
        if (isset($cantidadAcumuladaPorOperario[$operarioId])) {
            $operarioResumen['cantidad_producida'] = $cantidadAcumuladaPorOperario[$operarioId];
            $operarioResumen['unidad_producida'] = strtoupper($unidadProduccion);
        }
        if (isset($unidadesAcumuladasPorOperario[$operarioId])) {
            $operarioResumen['cantidades_producidas_por_unidad'] = $unidadesAcumuladasPorOperario[$operarioId];
        }
    }
    unset($operarioResumen);
    $jsOperariosActualizado = json_encode($listaOperarios, JSON_UNESCAPED_UNICODE);

    $conectar->beginTransaction();
    try {
        executeNonQuery($conectar, "
            UPDATE produccion SET
                cantidad_producida_kg   = :cantidad_producida,
                js_casusticas           = CASE WHEN :guardar_evento THEN array_append(COALESCE(js_casusticas, ARRAY[]::jsonb[]), CAST(:evento_pausa AS jsonb)) ELSE js_casusticas END,
                detenido                = CASE WHEN :marcar_pausa THEN NOW() WHEN :cierre_cambio_molde THEN NULL ELSE detenido END,
                fecha_hora_fin          = CASE WHEN :marcar_fin_corrida THEN COALESCE(fecha_hora_fin, NOW()) ELSE fecha_hora_fin END,
                js_cantidades_salientes = :js_cantidades_salientes::jsonb,
                realizado_por_fuera     = :realizado_por_fuera,
                js_realizado_por_fuera  = :js_realizado_por_fuera::jsonb,
                completo                = :completo,
                pases_finalizados       = :pases_finalizados,
                js_images               = CASE
                    WHEN :guardar_fotos_pesaje = FALSE THEN js_images
                    WHEN js_images IS NULL THEN CAST(:foto_pesaje_array_empty AS jsonb)
                    WHEN jsonb_typeof(js_images) = 'array' THEN js_images || CAST(:foto_pesaje_array_append AS jsonb)
                    ELSE jsonb_build_array(js_images) || CAST(:foto_pesaje_array_wrap AS jsonb)
                END,
                fecha_envio_ensamblaje  = CASE WHEN :marcar_fecha_envio THEN NOW() ELSE fecha_envio_ensamblaje END,
                enviado_ensamblaje      = :enviado_ensamblaje,
                js_configuracion_moment = :js_config_final,
                unico_molde_producto   = :unico_molde_producto,
                js_operarios            = :js_operarios,
                updated_at              = NOW(),
                js_session              = :js_session,
                js_historial            = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id
        ", [
            'id'                 => $id,
            'cantidad_producida' => $cantidadSalidaAcumulada,
            'marcar_pausa' => $pausarDespues && !$cierrePorCambioMolde,
            'cierre_cambio_molde' => $cierrePorCambioMolde,
            'guardar_evento' => $pausarDespues,
            'evento_pausa' => $eventoPausa === null ? null : json_encode($eventoPausa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'marcar_fin_corrida' => $finalizarCorrida,
            'js_cantidades_salientes' => json_encode($salidasActualizadas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'realizado_por_fuera' => $teniaPaseExterno || $realizadoPorFuera,
            'js_realizado_por_fuera' => json_encode($enviosExternosPrevios, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'completo' => $completo,
            'pases_finalizados' => $finalizarCorrida,
            'marcar_fecha_envio' => $finalizarCorrida,
            'enviado_ensamblaje' => $finalizarCorrida,
            'guardar_fotos_pesaje'     => !empty($fotosCloudinary),
            'foto_pesaje_array_empty'  => $jsonFotoPesaje,
            'foto_pesaje_array_append' => $jsonFotoPesaje,
            'foto_pesaje_array_wrap'   => $jsonFotoPesaje,
            'js_config_final'    => json_encode($item, JSON_UNESCAPED_UNICODE),
            'unico_molde_producto' => $unicoMoldeProduccion,
            'js_operarios'       => $jsOperariosActualizado,
            'js_session'         => $js_session,
            'js_historial'       => $js_historial,
        ]);

        $ensamblajeAutoId = null;
        if ($destino === 'empaquetado') {
            // La pasada directa queda disponible desde la producción misma.
            // Empaquetado descuenta lo consumido de cantidad_producida_kg,
            // por lo que una pasada pausada puede empaquetarse y las
            // siguientes se suman sin volver a contar las anteriores.
        } elseif ($destino === 'ensamblaje') {
            // Crear o actualizar el ensamblaje pendiente en cada pasada. La
            // relación apunta al acumulado y queda lista para continuar en
            // las copias de Ensamblaje cuando el pase se confirme.
            $ensamblajeAutoId = registrarProduccionEnEnsamblajePendiente(
                $conectar,
                $id,
                $cantidadProducida,
                (int)$salidaActual['pasada'],
                $unidadProduccion
            );
        }

        $conectar->commit();
        $mensajeEnvio = $pausarDespues
            ? ($motivoPausa === 'cambio_turno'
                ? "Avance registrado y disponible para $destino. La producción quedó detenida por cambio de turno y puede reanudarla el siguiente operario."
                : ($cierrePorCambioMolde
                    ? "Avance registrado y enviado a $destino. La producción anterior quedó finalizada por cambio de molde; su remanente quedó registrado como no medido. Registra una producción nueva para el molde de emergencia."
                    : "Avance registrado y disponible para $destino. La producción quedó detenida por el motivo indicado."))
            : ($ultimaPasada
            ? "Avance " . count($salidasActualizadas) . " registrado y producción finalizada para $destino."
            : "Avance " . count($salidasActualizadas) . " registrado. La producción sigue en curso; puedes registrar otro avance.");
        responder(true, $mensajeEnvio, [
            'id' => $id, 'unidad' => $unidadProduccion, 'destino' => $destino,
            'pasada' => $salidaActual['pasada'], 'cantidad_acumulada' => $cantidadSalidaAcumulada,
            'pases_finalizados' => $ultimaPasada,
            'ensamblaje_id_automatico' => $ensamblajeAutoId,
            'fotos_pesaje_guardadas' => count($fotosCloudinary),
        ]);
    } catch (Throwable $e) {
        $conectar->rollBack();
        foreach ($urlsFotosSubidas as $urlFotoSubida) {
            borrarImagenCloudinary($urlFotoSubida);
        }
        error_log("Error enviando a $destino: " . $e->getMessage());
        responder(false, "No se pudo enviar a $destino: " . $e->getMessage());
    }
}

function registrarMerma()
{
    $conectar = conectar_oll_BD();
    $id = intval($_POST['id'] ?? 0);
    $cantidadMerma = floatval($_POST['cantidad_merma'] ?? 0);
    $coloresRaw = json_decode($_POST['colores'] ?? '[]', true);
    $coloresIds = is_array($coloresRaw) ? array_values(array_unique(array_map('intval', $coloresRaw))) : [];
    $mermaTexto = trim($_POST['nota'] ?? '');

    if (!$id) responder(false, 'ID inválido.');

    verificarPropietarioOperario($conectar, $id);

    $item = obtenerItemConfigProduccion($conectar, $id);

    $unidadMedida = obtenerUnidadEtapa($item, 'salida_merma');

    if ($cantidadMerma <= 0) {
        responder(false, 'La cantidad de merma debe ser mayor a 0.');
    }
    if ($unidadMedida !== 'KG' && floor($cantidadMerma) != $cantidadMerma) {
        responder(false, "La cantidad de merma debe ser un número entero (unidad configurada: $unidadMedida).");
    }
    if (empty($coloresIds) && $mermaTexto === '') {
        responder(false, 'Selecciona al menos un color o describe la merma (ej. "combinación de ambos colores", "purga").');
    }

    $actual = executeQuery($conectar, "SELECT id, deleted_at, fecha_hora_fin, enviado_ensamblaje FROM produccion WHERE id = :id", ['id' => $id]);
    if (empty($actual)) responder(false, 'Registro de producción no encontrado.');
    if (!empty($actual[0]['deleted_at'])) responder(false, 'No puedes registrar merma en un avance inactivo.');
    if (!empty($_SESSION['operario_id']) && !empty($actual[0]['enviado_ensamblaje'])) {
        responder(false, 'Esta producción ya pasó a la siguiente etapa. Solo un administrador puede corregir su merma.');
    }

    $colores = [];
    if (!empty($coloresIds)) {
        $placeholders = [];
        $params = [];
        foreach ($coloresIds as $i => $cid) {
            $key = "c$i";
            $placeholders[] = ":$key";
            $params[$key] = $cid;
        }
        $sql = "SELECT id, nombre, rgb FROM color WHERE id IN (" . implode(',', $placeholders) . ") AND deleted_at IS NULL";
        $filas = executeQuery($conectar, $sql, $params);
        if (count($filas) !== count($coloresIds)) {
            responder(false, 'Uno o más colores seleccionados no existen o están inactivos.');
        }
        foreach ($filas as $f) {
            $colores[] = ['color_id' => (int)$f['id'], 'nombre' => $f['nombre'], 'rgb' => $f['rgb']];
        }
    }

    $colorRefTexto = !empty($colores) ? implode(', ', array_column($colores, 'nombre')) : 'Sin color definido';
    if ($mermaTexto !== '') $colorRefTexto .= " — $mermaTexto";

    $conectar->beginTransaction();
    try {
        $nuevaMerma = executeQuery($conectar, "
            INSERT INTO merma (producion_id, color_ref, cantidad, js_merma, created_at, update_at)
            VALUES (:produccion_id, :color_ref, :cantidad, '{}'::jsonb, NOW(), NOW())
            RETURNING id
        ", ['produccion_id' => $id, 'color_ref' => $colorRefTexto, 'cantidad' => $cantidadMerma]);
        $mermaId = $nuevaMerma[0]['id'] ?? null;
        if (!$mermaId) throw new Exception('No se pudo registrar la merma.');

        $nuevaEntrada = [
            'id'            => $mermaId,
            'merma'         => $mermaTexto ?: null,
            'fecha'         => date('Y-m-d H:i:s'),
            'usuario'       => $_SESSION['nombre_usuario'] ?? 'Sistema',
            'cantidad'      => $cantidadMerma,
            'unidad_medida' => $unidadMedida,
            'colores'       => $colores,
        ];
        $jsNuevaEntrada = json_encode($nuevaEntrada, JSON_UNESCAPED_UNICODE);

        executeNonQuery($conectar, "UPDATE merma SET js_merma = :js_merma WHERE id = :id",
            ['js_merma' => $jsNuevaEntrada, 'id' => $mermaId]);

        $cambios = [[
            'campo' => 'Merma registrada', 'valor_antes' => '-',
            'valor_despues' => "{$cantidadMerma} {$unidadMedida} — {$colorRefTexto}",
        ]];
        $movimiento   = obtenerMovimientoSesion('registrar_merma', $cambios);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        executeNonQuery($conectar, "
            UPDATE produccion SET
                js_cantidades_merma = COALESCE(js_cantidades_merma, '[]'::jsonb) || jsonb_build_array(:nueva::jsonb),
                updated_at = NOW(), js_session = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id
        ", ['id' => $id, 'nueva' => $jsNuevaEntrada, 'js_session' => $js_session, 'js_historial' => $js_historial]);

        $conectar->commit();
        responder(true, 'Merma registrada correctamente.', ['id' => $id, 'merma' => $nuevaEntrada]);
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error registrando merma: " . $e->getMessage());
        responder(false, 'No se pudo registrar la merma: ' . $e->getMessage());
    }
}

function obtenerColoresMermaSeleccionados(PDO $conectar, array $coloresIds): array
{
    if (!$coloresIds) return [];
    $placeholders = [];
    $params = [];
    foreach ($coloresIds as $i => $cid) {
        $key = "color_$i";
        $placeholders[] = ":$key";
        $params[$key] = $cid;
    }
    $filas = executeQuery($conectar,
        "SELECT id, nombre, rgb FROM color WHERE id IN (" . implode(',', $placeholders) . ") AND deleted_at IS NULL",
        $params
    );
    if (count($filas) !== count($coloresIds)) {
        responder(false, 'Uno o más colores seleccionados no existen o están inactivos.');
    }
    return array_map(static fn($f) => [
        'color_id' => (int)$f['id'], 'nombre' => $f['nombre'], 'rgb' => $f['rgb'],
    ], $filas);
}

function validarDatosEdicionMerma(PDO $conectar): array
{
    $id = (int)($_POST['id'] ?? 0);
    $mermaId = (int)($_POST['merma_id'] ?? 0);
    $cantidad = (float)($_POST['cantidad_merma'] ?? 0);
    $coloresRaw = json_decode($_POST['colores'] ?? '[]', true);
    $coloresIds = is_array($coloresRaw) ? array_values(array_unique(array_filter(array_map('intval', $coloresRaw), static fn($v) => $v > 0))) : [];
    $nota = trim((string)($_POST['nota'] ?? ''));
    if ($id <= 0 || $mermaId <= 0) responder(false, 'No se identificó la merma que quieres modificar.');
    $item = obtenerItemConfigProduccion($conectar, $id);
    $unidad = obtenerUnidadEtapa($item, 'salida_merma');
    if ($cantidad <= 0) responder(false, 'La cantidad de merma debe ser mayor a 0.');
    if ($unidad !== 'KG' && floor($cantidad) != $cantidad) {
        responder(false, "La cantidad debe ser un número entero (unidad configurada: $unidad).");
    }
    if (!$coloresIds && $nota === '') responder(false, 'Selecciona al menos un color o describe la merma.');
    return [$id, $mermaId, $cantidad, $unidad, $coloresIds, $nota];
}

function editarMerma(): void
{
    $conectar = conectar_oll_BD();
    [$id, $mermaId, $cantidad, $unidad, $coloresIds, $nota] = validarDatosEdicionMerma($conectar);
    verificarPropietarioOperario($conectar, $id);
    verificarNoEnviadoParaOperario($conectar, $id);
    $colores = obtenerColoresMermaSeleccionados($conectar, $coloresIds);
    $colorRef = $colores ? implode(', ', array_column($colores, 'nombre')) : 'Sin color definido';
    if ($nota !== '') $colorRef .= " — $nota";

    $conectar->beginTransaction();
    try {
        $filas = executeQuery($conectar, "SELECT id, js_cantidades_merma, deleted_at, enviado_ensamblaje FROM produccion WHERE id = :id FOR UPDATE", ['id' => $id]);
        if (!$filas || !empty($filas[0]['deleted_at'])) throw new RuntimeException('El avance no está activo.');
        if (!empty($_SESSION['operario_id']) && !empty($filas[0]['enviado_ensamblaje'])) {
            throw new RuntimeException('Esta producción ya pasó a la siguiente etapa. Solo un administrador puede corregir su merma.');
        }
        $mermas = json_decode($filas[0]['js_cantidades_merma'] ?? '[]', true) ?: [];
        $idx = null;
        foreach ($mermas as $i => $m) if ((int)($m['id'] ?? 0) === $mermaId) { $idx = $i; break; }
        if ($idx === null) throw new RuntimeException('La merma ya no existe en este avance.');
        $antes = $mermas[$idx];
        $actualizada = array_merge($antes, [
            'merma' => $nota !== '' ? $nota : null,
            'cantidad' => $cantidad,
            'unidad_medida' => $unidad,
            'colores' => $colores,
            'fecha_edicion' => date('Y-m-d H:i:s'),
            'usuario_edicion' => $_SESSION['nombre_usuario'] ?? ($_SESSION['operario_nombre'] ?? 'Operario'),
        ]);
        $mermas[$idx] = $actualizada;
        $jsMerma = json_encode($actualizada, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $mermaActualizada = executeNonQuery($conectar, "UPDATE merma SET color_ref = :color_ref, cantidad = :cantidad, js_merma = :js_merma, update_at = NOW() WHERE id = :merma_id AND producion_id = :id",
            ['color_ref' => $colorRef, 'cantidad' => $cantidad, 'js_merma' => $jsMerma, 'merma_id' => $mermaId, 'id' => $id]);
        if ($mermaActualizada !== 1) throw new RuntimeException('No se encontró el registro de merma que intentas editar.');
        $cambios = [[
            'campo' => 'Merma editada',
            'valor_antes' => (string)($antes['cantidad'] ?? '') . ' ' . ($antes['unidad_medida'] ?? $unidad) . ' — ' . ($antes['merma'] ?? implode(', ', array_column($antes['colores'] ?? [], 'nombre'))),
            'valor_despues' => $cantidad . ' ' . $unidad . ' — ' . ($nota ?: implode(', ', array_column($colores, 'nombre'))),
        ]];
        $mov = obtenerMovimientoSesion('editar_merma', $cambios);
        $jsSesion = json_encode($mov, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $jsHistorial = json_encode([$mov], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        executeNonQuery($conectar, "UPDATE produccion SET js_cantidades_merma = :mermas::jsonb, updated_at = NOW(), js_session = :js_session, js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb WHERE id = :id",
            ['mermas' => json_encode(array_values($mermas), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'js_session' => $jsSesion, 'js_historial' => $jsHistorial, 'id' => $id]);
        $conectar->commit();
        responder(true, 'Merma actualizada correctamente.', ['merma' => $actualizada]);
    } catch (Throwable $e) {
        if ($conectar->inTransaction()) $conectar->rollBack();
        responder(false, 'No se pudo actualizar la merma: ' . $e->getMessage());
    }
}

function eliminarMerma(): void
{
    $conectar = conectar_oll_BD();
    $id = (int)($_POST['id'] ?? 0);
    $mermaId = (int)($_POST['merma_id'] ?? 0);
    if ($id <= 0 || $mermaId <= 0) responder(false, 'No se identificó la merma que quieres eliminar.');
    verificarPropietarioOperario($conectar, $id);
    verificarNoEnviadoParaOperario($conectar, $id);
    $conectar->beginTransaction();
    try {
        $filas = executeQuery($conectar, "SELECT id, js_cantidades_merma, deleted_at, enviado_ensamblaje FROM produccion WHERE id = :id FOR UPDATE", ['id' => $id]);
        if (!$filas || !empty($filas[0]['deleted_at'])) throw new RuntimeException('El avance no está activo.');
        if (!empty($_SESSION['operario_id']) && !empty($filas[0]['enviado_ensamblaje'])) {
            throw new RuntimeException('Esta producción ya pasó a la siguiente etapa. Solo un administrador puede corregir su merma.');
        }
        $mermas = json_decode($filas[0]['js_cantidades_merma'] ?? '[]', true) ?: [];
        $idx = null;
        foreach ($mermas as $i => $m) if ((int)($m['id'] ?? 0) === $mermaId) { $idx = $i; break; }
        if ($idx === null) throw new RuntimeException('La merma ya fue eliminada.');
        $eliminada = $mermas[$idx];
        array_splice($mermas, $idx, 1);
        executeNonQuery($conectar, "DELETE FROM merma WHERE id = :merma_id AND producion_id = :id", ['merma_id' => $mermaId, 'id' => $id]);
        $mov = obtenerMovimientoSesion('eliminar_merma', [[
            'campo' => 'Merma eliminada',
            'valor_antes' => (string)($eliminada['cantidad'] ?? '') . ' ' . ($eliminada['unidad_medida'] ?? 'KG') . ' — ' . ($eliminada['merma'] ?? implode(', ', array_column($eliminada['colores'] ?? [], 'nombre'))),
            'valor_despues' => 'Eliminada',
        ]]);
        $jsSesion = json_encode($mov, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $jsHistorial = json_encode([$mov], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        executeNonQuery($conectar, "UPDATE produccion SET js_cantidades_merma = :mermas::jsonb, updated_at = NOW(), js_session = :js_session, js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb WHERE id = :id",
            ['mermas' => json_encode(array_values($mermas), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'js_session' => $jsSesion, 'js_historial' => $jsHistorial, 'id' => $id]);
        $conectar->commit();
        responder(true, 'Merma eliminada correctamente.', ['mermas' => array_values($mermas)]);
    } catch (Throwable $e) {
        if ($conectar->inTransaction()) $conectar->rollBack();
        responder(false, 'No se pudo eliminar la merma: ' . $e->getMessage());
    }
}

// Marca el inicio real de la corrida con la hora del servidor (no la del
// navegador, para que todos los operarios queden sincronizados igual).
function reanudarProduccion(): void
{
    $conectar = conectar_oll_BD();
    $id = (int)($_POST['id'] ?? 0);
    $maquinaId = (int)($_POST['maquina_id'] ?? 0);
    $operariosRaw = json_decode($_POST['operarios_ids'] ?? '[]', true);
    if ($id <= 0 || $maquinaId <= 0 || !is_array($operariosRaw)) responder(false, 'Completa la máquina y los operarios para reanudar.');
    $fila = executeQuery($conectar, "SELECT * FROM produccion WHERE id = :id", ['id' => $id]);
    if (empty($fila) || !empty($fila[0]['deleted_at'])) responder(false, 'Producción inexistente o inactiva.');
    if (empty($fila[0]['detenido'])) responder(false, 'La producción no está pausada.');
    $maq = executeQuery($conectar, "SELECT id, COALESCE(NULLIF(alias, ''), nombre) AS nombre FROM maquina WHERE id = :id AND deleted_at IS NULL", ['id' => $maquinaId]);
    if (empty($maq)) responder(false, 'Selecciona una máquina activa.');
    $ids = array_values(array_unique(array_filter(array_map('intval', $operariosRaw), static fn($v) => $v > 0)));
    if (!$ids) responder(false, 'Selecciona al menos un operario para continuar.');
    if (!empty($_SESSION['operario_id']) && !in_array((int)$_SESSION['operario_id'], $ids, true)) {
        responder(false, 'Incluye tu usuario entre los operarios que continuarán la producción.');
    }
    $params = [];
    $marks = [];
    foreach ($ids as $i => $oid) { $key = 'op' . $i; $marks[] = ':' . $key; $params[$key] = $oid; }
    $ops = executeQuery($conectar, "SELECT o.id AS operario_id, o.nombre_completo, c.nombre AS cargo
        FROM operario o LEFT JOIN cargo c ON c.id = o.cargo_id
        WHERE o.activo = true AND o.id IN (" . implode(',', $marks) . ")", $params);
    if (count($ops) !== count($ids)) responder(false, 'Uno o más operarios están inactivos o no existen.');
    $participantesAntes = json_decode($fila[0]['js_operarios'] ?? '[]', true) ?: [];
    $porId = [];
    foreach ($participantesAntes as $op) { $opId = (int)($op['operario_id'] ?? 0); if ($opId > 0) $porId[$opId] = $op; }
    foreach ($ops as $op) {
        $opId = (int)$op['operario_id'];
        if (!isset($porId[$opId])) $porId[$opId] = $op;
    }
    $eventoReanudacion = [
        'evento_id' => bin2hex(random_bytes(12)), 'tipo' => 'reanudacion', 'fecha' => date('Y-m-d H:i:s'),
        'maquina_anterior_id' => (int)$fila[0]['maquina_id'], 'maquina_id' => $maquinaId,
        'maquina' => $maq[0]['nombre'], 'operarios_ids' => $ids, 'operarios' => $ops,
        'actor_tipo' => !empty($_SESSION['operario_id']) ? 'operario' : 'usuario',
        'user_id' => (int)($_SESSION['operario_id'] ?? $_SESSION['usuario_id'] ?? 0),
        'operario_id' => !empty($_SESSION['operario_id']) ? (int)$_SESSION['operario_id'] : null,
        'usuario_id' => !empty($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null,
        'usuario' => (string)($_SESSION['operario_nombre'] ?? $_SESSION['nombre_usuario'] ?? $_SESSION['user_usuario'] ?? 'Sistema'),
    ];
    $cambios = [['campo' => 'Reanudación', 'valor_antes' => 'Pausada', 'valor_despues' => 'Máquina ' . $maq[0]['nombre'] . ', ' . count($ids) . ' operario(s)']];
    $mov = obtenerMovimientoSesion('reanudar_produccion', $cambios);
    executeNonQuery($conectar, "UPDATE produccion SET detenido = NULL, maquina_id = :maquina_id,
        js_operarios = :operarios::jsonb, js_casusticas = array_append(COALESCE(js_casusticas, ARRAY[]::jsonb[]), CAST(:casusticas AS jsonb)), updated_at = NOW(),
        js_session = :sesion, js_historial = COALESCE(js_historial, '[]'::jsonb) || :historial::jsonb
        WHERE id = :id", [
        'id' => $id, 'maquina_id' => $maquinaId,
        'operarios' => json_encode(array_values($porId), JSON_UNESCAPED_UNICODE),
        'casusticas' => json_encode($eventoReanudacion, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'sesion' => json_encode($mov, JSON_UNESCAPED_UNICODE),
        'historial' => json_encode([$mov], JSON_UNESCAPED_UNICODE),
    ]);
    responder(true, 'Producción reanudada. El cambio de máquina y los operarios quedaron en el historial.');
}

function iniciarCorrida(int $id)
{
    $conectar = conectar_oll_BD();
    if (!$id) responder(false, 'ID inválido.');

    verificarPropietarioOperario($conectar, $id);

    $existe = executeQuery($conectar, "SELECT id, deleted_at, fecha_hora_inicio FROM produccion WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de producción no encontrado.');
    if (!empty($existe[0]['deleted_at'])) responder(false, 'No puedes iniciar la corrida de un registro inactivo.');
    if (!empty($existe[0]['fecha_hora_inicio'])) responder(false, 'Esta corrida ya fue iniciada.');

    $cambios = [[
        'campo' => 'Inicio de corrida', 'valor_antes' => '(sin iniciar)', 'valor_despues' => 'Iniciada ahora',
    ]];
    $movimiento   = obtenerMovimientoSesion('iniciar_corrida', $cambios);
    $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

    executeNonQuery($conectar, "
        UPDATE produccion SET
            fecha_hora_inicio = NOW(),
            updated_at        = NOW(),
            js_session        = :js_session,
            js_historial      = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
        WHERE id = :id
    ", ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]);

    responder(true, 'Corrida iniciada.');
}
// Marca el fin real de la corrida con la hora del servidor.
function finalizarCorrida(int $id)
{
    $conectar = conectar_oll_BD();
    if (!$id) responder(false, 'ID inválido.');

    verificarPropietarioOperario($conectar, $id);

    $existe = executeQuery($conectar, "SELECT id, deleted_at, fecha_hora_inicio, fecha_hora_fin FROM produccion WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de producción no encontrado.');
    if (!empty($existe[0]['deleted_at'])) responder(false, 'No puedes finalizar la corrida de un registro inactivo.');
    if (empty($existe[0]['fecha_hora_inicio'])) responder(false, 'Primero debes iniciar la corrida.');
    if (!empty($existe[0]['fecha_hora_fin'])) responder(false, 'Esta corrida ya fue finalizada.');

    $cambios = [[
        'campo' => 'Fin de corrida', 'valor_antes' => '(en curso)', 'valor_despues' => 'Finalizada ahora',
    ]];
    $movimiento   = obtenerMovimientoSesion('finalizar_corrida', $cambios);
    $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

    executeNonQuery($conectar, "
        UPDATE produccion SET
            fecha_hora_fin = NOW(),
            updated_at     = NOW(),
            js_session     = :js_session,
            js_historial   = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
        WHERE id = :id
    ", ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]);

    responder(true, 'Corrida finalizada.');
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

/**
 * Busca el item de configuración (producto.js_configuracion) para un
 * producto+molde puntual, directamente contra la tabla producto — sin
 * depender de que ya exista una fila en `produccion`. Se usa al GUARDAR
 * un avance para tomar la "foto" que se persiste en
 * produccion.js_configuracion_moment.
 */
function obtenerItemConfigProductoMolde($conectar, int $productoId, int $moldeId): ?array
{
    if (!$productoId || !$moldeId) return null;

    $rows = executeQuery($conectar, "
        SELECT x.item
        FROM producto pr
        LEFT JOIN LATERAL jsonb_array_elements(pr.js_configuracion) AS x(item)
            ON (x.item->>'molde_id')::bigint = :molde_id
        WHERE pr.id = :producto_id
    ", ['producto_id' => $productoId, 'molde_id' => $moldeId]);

    if (empty($rows) || empty($rows[0]['item'])) return null;
    $item = json_decode($rows[0]['item'], true);
    return is_array($item) ? $item : null;
}

/**
 * Usa una configuración asociada al molde como referencia para la salida
 * común registrada en Producción. Ensamblaje resuelve después la configuración
 * específica del producto elegido para armar.
 */
function obtenerItemConfigMoldeCompartido($conectar, int $moldeId): ?array
{
    if (!$moldeId) return null;
    $rows = executeQuery($conectar, "
        SELECT x.item
        FROM molde m
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
        JOIN producto pr ON pr.id = (rel->>'producto_id')::bigint
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(pr.js_configuracion, '[]'::jsonb)) x(item)
        WHERE m.id = :molde_id
          AND (x.item->>'molde_id')::bigint = m.id
        ORDER BY pr.id
        LIMIT 1
    ", ['molde_id' => $moldeId]);
    if (empty($rows) || empty($rows[0]['item'])) return null;
    $item = json_decode($rows[0]['item'], true);
    return is_array($item) ? $item : null;
}

/** Resuelve en una sola consulta las configuraciones de salida de moldes compartidos. */
function obtenerItemsConfigMoldesCompartidos($conectar, array $moldeIds): array
{
    $moldeIds = array_values(array_unique(array_filter(array_map('intval', $moldeIds))));
    if (empty($moldeIds)) return [];

    $params = [];
    $placeholders = [];
    foreach ($moldeIds as $i => $moldeId) {
        $key = "molde{$i}";
        $placeholders[] = ":{$key}";
        $params[$key] = $moldeId;
    }
    $rows = executeQuery($conectar, "
        SELECT DISTINCT ON (m.id) m.id AS molde_id, x.item
        FROM molde m
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
        JOIN producto pr ON pr.id = NULLIF(rel->>'producto_id', '')::bigint
        CROSS JOIN LATERAL jsonb_array_elements(COALESCE(pr.js_configuracion, '[]'::jsonb)) x(item)
        WHERE m.id IN (" . implode(',', $placeholders) . ")
          AND NULLIF(x.item->>'molde_id', '')::bigint = m.id
        ORDER BY m.id, pr.id
    ", $params);

    $porMolde = [];
    foreach ($rows as $row) {
        $item = json_decode($row['item'] ?? '', true);
        if (is_array($item)) $porMolde[(int)$row['molde_id']] = $item;
    }
    return $porMolde;
}
