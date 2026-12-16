<?php


ob_start();

require_once __DIR__ . '/bd.php';
require_once __DIR__ . '/executeQuery.php';
require_once __DIR__ . '/auditoria.php';
require_once __DIR__ . '/clssVerificarSession.php';
require_once __DIR__ . '/pushHelper.php';

iniciarSesionSegura();

function esSesionTabletEmpaquetado(): bool
{
    return empty($_SESSION['usuario_id']) && !empty($_SESSION['operario_id']);
}

if (isset($_POST["accion"])) {
    try {
        controladorEmpaquetado($_POST["accion"]);
    } catch (PDOException $e) {
        error_log("Error de base de datos en clssEmpaquetado.php: " . $e->getMessage());
        responder(false, 'Error de base de datos: ' . $e->getMessage());
    } catch (Throwable $e) {
        error_log("Error inesperado en clssEmpaquetado.php: " . $e->getMessage());
        responder(false, 'Error inesperado en el servidor: ' . $e->getMessage());
    }
}

function controladorEmpaquetado(string $accion): void
{
    $accionesLectura = [
        'LISTARENSAMBLAJESPARAEMPAQUETADO',
        'LISTARPRODUCCIONESPARAEMPAQUETADO',
        'BUSCARORIGENESDISPONIBLES',
        'LISTAREMPAQUETADOSPORPRODUCTO',
        'LISTAREMPAQUETADOS',
        'LISTARTODOSEMPAQUETADOS',
        'OBTENEREMPAQUETADO',
        'BUSCARUNIDADESMEDIDA',
        'BUSCAROPERARIOS',
        'BUSCARMAQUINAS',
    ];

    $accionesOperacion = [
        'CREAREMPAQUETADO',
    ];

    $accionesSoloAdmin = [
        'REPORTEEMPAQUETADODASHBOARD',
        'EDITAREMPAQUETADO',
        'ELIMINAREMPAQUETADO',
        'REACTIVAREMPAQUETADO',
    ];

    // La tablet identifica al operario mediante operario_id, no usuario_id.
    // Puede consultar y registrar empaquetados, pero no modificarlos ni revertirlos.
    if (esSesionTabletEmpaquetado()) {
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

    // Libera el bloqueo exclusivo de la sesión antes de ejecutar consultas.
    // La tablet hace varias llamadas AJAX concurrentes con la misma sesión;
    // si la primera tarda, las demás quedan esperando session_start() hasta
    // alcanzar el límite de ejecución de PHP.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    switch ($accion) {
        case 'LISTARENSAMBLAJESPARAEMPAQUETADO':
            listarEnsamblajesParaEmpaquetado();
            break;
        case 'LISTARPRODUCCIONESPARAEMPAQUETADO':
            listarProduccionesParaEmpaquetado();
            break;
        case 'BUSCARORIGENESDISPONIBLES':
            buscarOrigenesDisponiblesParaEmpaquetar(intval($_POST['producto_id'] ?? 0));
            break;
        case 'LISTAREMPAQUETADOSPORPRODUCTO':
            listarEmpaquetadosPorProducto(intval($_POST['producto_id'] ?? 0));
            break;
        case 'LISTAREMPAQUETADOS': // LEGACY: solo encuentra registros viejos de un único origen
            listarEmpaquetadosPorOrigen(intval($_POST['ensamblaje_id'] ?? 0), intval($_POST['produccion_id'] ?? 0));
            break;
        case 'LISTARTODOSEMPAQUETADOS':
            listarTodosEmpaquetados();
            break;
        case 'REPORTEEMPAQUETADODASHBOARD':
            reporteEmpaquetadoDashboard();
            break;
        case 'OBTENEREMPAQUETADO':
            obtenerEmpaquetado(intval($_POST['id'] ?? 0));
            break;
        case 'CREAREMPAQUETADO':
            crearEmpaquetado();
            break;
        case 'EDITAREMPAQUETADO':
            editarEmpaquetado();
            break;
        case 'ELIMINAREMPAQUETADO':
            eliminarEmpaquetado(intval($_POST['id'] ?? 0));
            break;
        case 'REACTIVAREMPAQUETADO':
            reactivarEmpaquetado(intval($_POST['id'] ?? 0));
            break;
        case 'BUSCARUNIDADESMEDIDA':
            buscarUnidadesMedida();
            break;
        case 'BUSCAROPERARIOS':
            buscarOperarios();
            break;
        case 'BUSCARMAQUINAS':
            buscarMaquinasEmpaquetado();
            break;
        default:
            responder(false, 'Acción no reconocida: ' . htmlspecialchars($accion));
    }
}

function buscarOperarios()
{
    $conectar = conectar_oll_BD();
    $texto = trim($_POST['texto'] ?? '');

    // id fijo de la etapa de empaquetado (tabla etapa: nombre = "EPAQUETADO", id = 3)
    $etapaId = 3;

    $where = [
        "o.activo = true",
        "EXISTS (
            SELECT 1 FROM jsonb_array_elements(COALESCE(o.js_etapas_relacionadas, '[]'::jsonb)) AS et
            WHERE (et->>'etapa_id')::int = :etapa_id
        )"
    ];
    $params = ['etapa_id' => $etapaId];

    if ($texto !== '') {
        $where[] = "LOWER(o.nombre_completo) LIKE LOWER(:texto)";
        $params['texto'] = "%$texto%";
    }

    // 'cargo' ya no es columna de operario -> se resuelve con LEFT JOIN a cargo,
    // mismo patrón que resolverOperariosEnsamblaje() en clssOperario.php.
    $sql = "SELECT o.id, o.nombre_completo, c.nombre AS cargo
            FROM operario o
            LEFT JOIN cargo c ON c.id = o.cargo_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY o.nombre_completo";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['operario' => $result]);
}


function buscarUnidadesMedida()
{
    $conectar = conectar_oll_BD();
    $texto = trim($_POST['texto'] ?? '');

    $where  = ["deleted_at IS NULL"];
    $params = [];
    if ($texto !== '') {
        $where[] = "LOWER(nombre) LIKE LOWER(:texto)";
        $params['texto'] = "%$texto%";
    }

    $sql = "SELECT id, nombre, nombre_corto, unidad_base_id, equivalencia
            FROM unidad_medida
            WHERE " . implode(' AND ', $where) . " ORDER BY nombre LIMIT 100";
    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['unidades' => $result]);
}

/** Reconoce armados multi-molde completos en Empaquetado, incluidos los
 * finalizados antes del pase automático y los que completan un molde con un
 * ensamblaje de Primera Categoría vinculado como complemento. */
function sqlEsMultiMoldeListoParaEmpaquetar(string $aliasEnsamblaje = 'e', string $aliasProducto = 'p'): string
{
    $config = "jsonb_array_elements(COALESCE($aliasProducto.js_configuracion, '[]'::jsonb)) AS cfg(item)";
    return "(
        (SELECT COUNT(DISTINCT cfg.item->>'molde_id') FROM $config
         WHERE cfg.item->>'necesita_ensamblaje' = 'sí') > 1
        AND NOT EXISTS (
            SELECT 1 FROM $config
            WHERE cfg.item->>'necesita_ensamblaje' = 'sí'
              AND NOT EXISTS (
                  SELECT 1 FROM rel_ensamblaje_producto rep
                  JOIN produccion pd ON pd.id = rep.molde_produccion_id
                  WHERE rep.ensamblaje_id = $aliasEnsamblaje.id
                    AND rep.deleted_at IS NULL
                    AND pd.deleted_at IS NULL
                    AND pd.molde_id = NULLIF(cfg.item->>'molde_id', '')::bigint
              )
              AND NOT EXISTS (
                  SELECT 1 FROM ensamblaje ec
                  JOIN categoria_material cmc ON cmc.id = ec.categoria_material_id
                  WHERE ec.ensamblaje_id_referido = $aliasEnsamblaje.id
                    AND ec.deleted_at IS NULL
                    AND ec.fin IS NOT NULL
                    AND LOWER(COALESCE(cmc.nombre, '')) LIKE '%primera%'
                    AND EXISTS (
                        SELECT 1 FROM rel_ensamblaje_producto repc
                        JOIN produccion pdc ON pdc.id = repc.molde_produccion_id
                        WHERE repc.ensamblaje_id = ec.id
                          AND repc.deleted_at IS NULL
                          AND pdc.deleted_at IS NULL
                          AND pdc.molde_id = NULLIF(cfg.item->>'molde_id', '')::bigint
                    )
              )
        )
    )";
}

// FIX: ahora también trae orígenes tipo "producción" para productos que van
// directo de producción a empaquetado (necesita_ensamblaje = 'no', ej.
// COLGADOR ADULTO, MATAMOSCA CUADRADA). Antes esta función solo miraba la
// tabla ensamblaje, así que esos productos nunca tenían sacos disponibles
// para armar un paquete.
//
// FIX (unidad de origen): ahora devuelve unidad_salida_codigo (DOC, KG, etc.)
// por origen — no necesariamente es la misma unidad del paquete final
// (empaquetado), así que el frontend la muestra por separado en cada saco.
function buscarOrigenesDisponiblesParaEmpaquetar(int $productoId)
{
    if (!$productoId) responder(false, 'Debes indicar el producto.');
    $conectar = conectar_oll_BD();

    $sql = "
        SELECT * FROM (
            SELECT
                'ensamblaje' AS origen_tipo,
                e.id AS origen_id,
                e.sucursal AS origen_sucursal,
                NULL::bigint AS origen_molde_id,
                e.producto_id AS origen_producto_id,
                e.cantidad_peso_kg AS cantidad_total,
                e.unidad_salida_id,
                us.nombre_corto AS unidad_salida_codigo,
                col.color_id, col.color_nombre, col.color_hex,
                GREATEST(0, e.cantidad_peso_kg - COALESCE((
                    SELECT SUM(reo.cantidad) FROM rel_empaquetado_origen reo
                    WHERE reo.ensamblaje_id = e.id AND reo.deleted_at IS NULL
                ), 0)) AS disponible
            FROM ensamblaje e
            LEFT JOIN producto pr_ens ON pr_ens.id = e.producto_id
            LEFT JOIN unidad_medida us ON us.id = e.unidad_salida_id
            LEFT JOIN LATERAL (
                SELECT COALESCE(e.color_id, own.color_id) AS color_id,
                       CASE WHEN COALESCE((pr_ens.js_configuracion_empaquetado->>'permitir_colores_mixtos_ensamblaje')::boolean, FALSE)
                                  AND (SELECT COUNT(DISTINCT pdm.color_id) FROM rel_ensamblaje_producto repm
                                       JOIN produccion pdm ON pdm.id = repm.molde_produccion_id
                                       JOIN molde mm ON mm.id = pdm.molde_id
                                       LEFT JOIN color cm ON cm.id = pdm.color_id
                                       WHERE repm.ensamblaje_id = e.id AND repm.deleted_at IS NULL
                                         AND NOT (UPPER(COALESCE(mm.nombre, '')) LIKE '%CADENITA%' AND UPPER(COALESCE(cm.nombre, '')) = 'BLANCO')) > 1
                            THEN 'Multicolor' ELSE co.nombre END AS color_nombre,
                       CASE WHEN COALESCE((pr_ens.js_configuracion_empaquetado->>'permitir_colores_mixtos_ensamblaje')::boolean, FALSE)
                                  AND (SELECT COUNT(DISTINCT pdm.color_id) FROM rel_ensamblaje_producto repm
                                       JOIN produccion pdm ON pdm.id = repm.molde_produccion_id
                                       JOIN molde mm ON mm.id = pdm.molde_id
                                       LEFT JOIN color cm ON cm.id = pdm.color_id
                                       WHERE repm.ensamblaje_id = e.id AND repm.deleted_at IS NULL
                                         AND NOT (UPPER(COALESCE(mm.nombre, '')) LIKE '%CADENITA%' AND UPPER(COALESCE(cm.nombre, '')) = 'BLANCO')) > 1
                            THEN '#7c3aed' ELSE co.rgb END AS color_hex
                FROM (SELECT 1) seed
                LEFT JOIN LATERAL (
                    SELECT pd.color_id
                    FROM rel_ensamblaje_producto rep
                    JOIN produccion pd ON pd.id = rep.molde_produccion_id
                    WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
                    LIMIT 1
                ) own ON true
                LEFT JOIN color co ON co.id = COALESCE(e.color_id, own.color_id)
            ) col ON true
            WHERE e.producto_id = :producto_id
              AND e.deleted_at IS NULL AND e.fin IS NOT NULL
              AND (e.enviado_empaquetado IS TRUE OR " . sqlEsMultiMoldeListoParaEmpaquetar('e', 'pr_ens') . ")
              AND e.ensamblaje_id_referido IS NULL
              AND (e.js_producto_emsamblado IS NULL OR " . sqlEsMultiMoldeListoParaEmpaquetar('e', 'pr_ens') . ")

            UNION ALL

            SELECT
                'produccion' AS origen_tipo,
                pd.id AS origen_id,
                pd.sucursal AS origen_sucursal,
                pd.molde_id AS origen_molde_id,
                pr.id AS origen_producto_id,
                pd.cantidad_producida_kg AS cantidad_total,
                cfgu.uid AS unidad_salida_id,
                umx.nombre_corto AS unidad_salida_codigo,
                pd.color_id, co.nombre AS color_nombre, co.rgb AS color_hex,
                GREATEST(0, pd.cantidad_producida_kg - COALESCE((
                    SELECT SUM(reo.cantidad) FROM rel_empaquetado_origen reo
                    WHERE reo.produccion_id = pd.id AND reo.deleted_at IS NULL
                ), 0)) AS disponible
            FROM produccion pd
            INNER JOIN producto pr ON pr.id = :producto_id2
            LEFT JOIN molde mo ON mo.id = pd.molde_id
            LEFT JOIN color co ON co.id = pd.color_id
            LEFT JOIN LATERAL (
                SELECT elem.item
                FROM jsonb_array_elements(pr.js_configuracion) AS elem(item)
                WHERE (elem.item->>'molde_id')::bigint = mo.id
                LIMIT 1
            ) x ON true
            LEFT JOIN LATERAL (SELECT COALESCE(pd.js_configuracion_moment, x.item) AS item) cfg ON true
            LEFT JOIN LATERAL (SELECT NULLIF(cfg.item->>'salida_produccion_unidad_medida_id','')::bigint AS uid) cfgu ON true
            LEFT JOIN unidad_medida umx ON umx.id = cfgu.uid
            WHERE split_part(pd.unico_molde_producto, '-', 2)::bigint = :producto_id3
              AND pd.deleted_at IS NULL
              AND jsonb_array_length(COALESCE(pd.js_cantidades_salientes, '[]'::jsonb)) > 0
              AND COALESCE(cfg.item->>'necesita_ensamblaje', 'no') = 'no'
              AND NOT EXISTS (
                  SELECT 1 FROM rel_ensamblaje_producto rep_chk
                  WHERE rep_chk.molde_produccion_id = pd.id AND rep_chk.deleted_at IS NULL
              )
        ) t
    ";
    $result = executeQuery($conectar, $sql, [
        'producto_id'  => $productoId,
        'producto_id2' => $productoId,
        'producto_id3' => $productoId,
    ]);

    // Filtra los que ya no tienen nada disponible (redondeo)
    $result = array_values(array_filter($result, fn($r) => (float)$r['disponible'] > 0.0001));

    $unidadEmpaquetado = obtenerUnidadEmpaquetadoProducto($conectar, $productoId);
    $reglas = obtenerReglasEmpaquetadoProducto($conectar, $productoId);

    // NUEVO: capacidad real del paquete, expresada en la unidad de los
    // orígenes (ej. DOC), no en la unidad base del sistema.
    $unidadOrigenCodigo = $result[0]['unidad_salida_codigo'] ?? null;
    $capacidadEnUnidadOrigen = obtenerCapacidadPaqueteEnUnidadOrigen($conectar, $unidadEmpaquetado, $unidadOrigenCodigo);

    if ($reglas['conversion_peso_a_unidad'] && $reglas['peso_unitario_g']) {
        foreach ($result as &$r) {
            $r['disponible_kg'] = $r['disponible'];
            $r['disponible'] = floor(($r['disponible'] * 1000) / $reglas['peso_unitario_g']);
        }
        unset($r);
        $result = array_values(array_filter($result, fn($r) => (float)$r['disponible'] > 0.0001));
    }

    responder(true, 'OK', [
        'origenes' => $result,
        'unidad_empaquetado' => $unidadEmpaquetado,
        'reglas_empaquetado' => $reglas,
        'capacidad_en_unidad_origen' => $capacidadEnUnidadOrigen, // <-- NUEVO
    ]);
}
// FIX: excluir "ya empaquetados" ahora se calcula contra
// rel_empaquetado_origen (fuente de verdad real del consumo), no contra
// empaquetado.emsamblaje_id (columna legacy que ya no se llena desde
// crearEmpaquetado). El filtro de disponibilidad reemplaza al viejo
// LEFT JOIN empaquetado ee ... WHERE ee.emsamblaje_id IS NULL.
function listarEnsamblajesParaEmpaquetado()
{
    $conectar          = conectar_oll_BD();
    $texto             = trim($_POST['texto'] ?? '');
    $productoId        = trim($_POST['producto_id'] ?? '');
    $soloSinEmpaquetar = ($_POST['solo_sin_empaquetar'] ?? '0') === '1';

    $where  = [
        "e.deleted_at IS NULL",
        "e.fin IS NOT NULL",
        "(e.enviado_empaquetado IS TRUE OR " . sqlEsMultiMoldeListoParaEmpaquetar('e', 'p') . ")",
        "e.ensamblaje_id_referido IS NULL",
        "(e.js_producto_emsamblado IS NULL OR " . sqlEsMultiMoldeListoParaEmpaquetar('e', 'p') . ")",
        "(e.cantidad_peso_kg - COALESCE((
            SELECT SUM(reo.cantidad) FROM rel_empaquetado_origen reo
            WHERE reo.ensamblaje_id = e.id AND reo.deleted_at IS NULL
        ), 0)) > 0.0001",
    ];
    $params = [];

    if ($texto !== '') {
        $where[] = "(LOWER(p.codigo) LIKE LOWER(:texto) OR LOWER(p.descripcion) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }
    if ($productoId !== '') {
        $where[] = "e.producto_id = :producto_id";
        $params['producto_id'] = $productoId;
    }
    if ($soloSinEmpaquetar) {
        $where[] = "NOT EXISTS (
            SELECT 1 FROM rel_empaquetado_origen reo2
            WHERE reo2.ensamblaje_id = e.id AND reo2.deleted_at IS NULL
        )";
    }

    $sql = "SELECT
                e.id AS ensamblaje_id,
                e.producto_id,
                p.codigo AS producto_codigo,
                p.descripcion AS producto_descripcion,
                e.cantidad_peso_kg,
                e.unidad_salida_id,
                us.nombre_corto AS unidad_salida_codigo,
                us.nombre AS unidad_salida_nombre,
                e.fin,
                o.nombre_completo AS operario_ensamblaje_nombre,
                (
                    SELECT COUNT(DISTINCT reo.empaquetado_id) FROM rel_empaquetado_origen reo
                    WHERE reo.ensamblaje_id = e.id AND reo.deleted_at IS NULL
                ) AS empaquetados_count,
                COALESCE((
                    SELECT SUM(reo.cantidad) FROM rel_empaquetado_origen reo
                    WHERE reo.ensamblaje_id = e.id AND reo.deleted_at IS NULL
                ), 0) AS cantidad_total_empaquetada,
                e.cantidad_peso_kg - COALESCE((
                    SELECT SUM(reo.cantidad) FROM rel_empaquetado_origen reo
                    WHERE reo.ensamblaje_id = e.id AND reo.deleted_at IS NULL
                ), 0) AS cantidad_disponible
            FROM ensamblaje e
            LEFT JOIN producto p ON p.id = e.producto_id
            LEFT JOIN operario o ON o.id = e.operario_ortorgado
            LEFT JOIN unidad_medida us ON us.id = e.unidad_salida_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY e.fin DESC";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['ensamblajes' => $result]);
}
function listarProduccionesParaEmpaquetado()
{
    $conectar          = conectar_oll_BD();
    $texto             = trim($_POST['texto'] ?? '');
    $productoId        = trim($_POST['producto_id'] ?? '');
    $soloSinEmpaquetar = ($_POST['solo_sin_empaquetar'] ?? '0') === '1';

    $where = [
        "pd.deleted_at IS NULL",
        "jsonb_array_length(COALESCE(pd.js_cantidades_salientes, '[]'::jsonb)) > 0",
        "COALESCE(cfg.item->>'necesita_ensamblaje', 'no') = 'no'",
        "NOT EXISTS (
            SELECT 1 FROM rel_ensamblaje_producto rep_chk
            WHERE rep_chk.molde_produccion_id = pd.id AND rep_chk.deleted_at IS NULL
        )",
        "(pd.cantidad_producida_kg - COALESCE((
            SELECT SUM(reo.cantidad) FROM rel_empaquetado_origen reo
            WHERE reo.produccion_id = pd.id AND reo.deleted_at IS NULL
        ), 0)) > 0.0001",
    ];
    $params = [];

    if ($texto !== '') {
        $where[] = "(LOWER(pr.codigo) LIKE LOWER(:texto) OR LOWER(pr.descripcion) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }
    if ($productoId !== '') {
        $where[] = "pr.id = :producto_id";
        $params['producto_id'] = $productoId;
    }
    if ($soloSinEmpaquetar) {
        $where[] = "NOT EXISTS (
            SELECT 1 FROM rel_empaquetado_origen reo2
            WHERE reo2.produccion_id = pd.id AND reo2.deleted_at IS NULL
        )";
    }

    $sql = "
        SELECT
            pd.id AS produccion_id,
            pr.id AS producto_id,
            pr.codigo AS producto_codigo,
            pr.descripcion AS producto_descripcion,
            pd.cantidad_producida_kg,
            pd.fecha_hora_fin,
            mo.nombre AS molde_nombre,
            co.nombre AS color_nombre,
            op.nombre_completo AS operario_produccion_nombre,
            umx.nombre_corto AS unidad_salida_codigo,
            (
                SELECT COUNT(DISTINCT reo.empaquetado_id) FROM rel_empaquetado_origen reo
                WHERE reo.produccion_id = pd.id AND reo.deleted_at IS NULL
            ) AS empaquetados_count,
            COALESCE((
                SELECT SUM(reo.cantidad) FROM rel_empaquetado_origen reo
                WHERE reo.produccion_id = pd.id AND reo.deleted_at IS NULL
            ), 0) AS cantidad_total_empaquetada,
            pd.cantidad_producida_kg - COALESCE((
                SELECT SUM(reo.cantidad) FROM rel_empaquetado_origen reo
                WHERE reo.produccion_id = pd.id AND reo.deleted_at IS NULL
            ), 0) AS cantidad_disponible
        FROM produccion pd
        INNER JOIN producto pr ON pr.id = split_part(pd.unico_molde_producto, '-', 2)::bigint
        LEFT JOIN molde mo ON mo.id = pd.molde_id
        LEFT JOIN color co ON co.id = pd.color_id
        LEFT JOIN operario op ON op.id = pd.operario_id
        LEFT JOIN LATERAL (
            SELECT elem.item
            FROM jsonb_array_elements(pr.js_configuracion) AS elem(item)
            WHERE (elem.item->>'molde_id')::bigint = mo.id
            LIMIT 1
        ) x ON true
        LEFT JOIN LATERAL (SELECT COALESCE(pd.js_configuracion_moment, x.item) AS item) cfg ON true
        LEFT JOIN LATERAL (SELECT NULLIF(cfg.item->>'salida_produccion_unidad_medida_id','')::bigint AS uid) cfgu ON true
        LEFT JOIN unidad_medida umx ON umx.id = cfgu.uid
        WHERE " . implode(' AND ', $where) . "
        ORDER BY pd.updated_at DESC, pd.id DESC
    ";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['producciones' => $result]);
}


// =============================================================================
// OPERARIOS (múltiples por registro de empaquetado)
// =============================================================================

// Valida los ids de operario contra la tabla operario: deben estar activos y
// pertenecer a la etapa de empaquetado (id 3, mismo id fijo que usa
// buscarOperarios()). Devuelve el array denormalizado listo para js_operarios.
// Lanza Exception si algún id no existe / está inactivo / no pertenece a la etapa.
function resolverOperariosEmpaquetado($conectar, array $idsOperario): array
{
    $idsOperario = array_values(array_unique(array_map('intval', $idsOperario)));
    $idsOperario = array_filter($idsOperario, fn($id) => $id > 0);
    if (empty($idsOperario)) return [];

    $placeholders = [];
    $params = [];
    foreach ($idsOperario as $i => $id) {
        $key = "op{$i}";
        $placeholders[] = ":{$key}";
        $params[$key] = $id;
    }

    $etapaId = 3; // EPAQUETADO
    $sql = "SELECT id, nombre_completo FROM operario
            WHERE id IN (" . implode(',', $placeholders) . ")
              AND activo = true
              AND EXISTS (
                  SELECT 1 FROM jsonb_array_elements(COALESCE(js_etapas_relacionadas, '[]'::jsonb)) AS et
                  WHERE (et->>'etapa_id')::int = {$etapaId}
              )";
    $result = executeQuery($conectar, $sql, $params);

    if (count($result) !== count($idsOperario)) {
        throw new Exception('Uno o más operarios seleccionados no existen, están inactivos o no están asignados a la etapa de empaquetado.');
    }
    if (!empty($_SESSION['operario_id']) && !in_array((int)$_SESSION['operario_id'], array_map('intval', array_column($result, 'id')), true)) {
        throw new Exception('El empaquetado debe quedar asociado al operario que inició sesión.');
    }

    return array_map(fn($o) => [
        'operario_id'     => (int)$o['id'],
        'nombre_completo' => $o['nombre_completo'],
    ], $result);
}

// executeQuery devuelve columnas jsonb como string JSON crudo, no como
// arreglo PHP. Mismo patrón que decodificarJsonFilas() en clssOperario.php.
// Se aplica a cualquier resultado que incluya emp.js_operarios en el SELECT.
function decodificarJsOperarios(array $filas): array
{
    foreach ($filas as &$fila) {
        if (isset($fila['js_operarios']) && is_string($fila['js_operarios'])) {
            $fila['js_operarios'] = json_decode($fila['js_operarios'], true) ?: [];
        } elseif (!isset($fila['js_operarios'])) {
            $fila['js_operarios'] = [];
        }
    }
    unset($fila);
    return $filas;
}

// =============================================================================
// EMPAQUETADO
// =============================================================================

// LEGACY: solo encuentra registros viejos de un único origen (los que
// tenían emsamblaje_id/produccion_id llenos en la cabecera). Con el modelo
// de mezcla, un registro nuevo puede consumir de varios orígenes a la vez
// y NO aparecerá aquí. Usa LISTAREMPAQUETADOSPORPRODUCTO para el flujo
// actual; esta se conserva solo para auditar un origen puntual.
function listarEmpaquetadosPorOrigen(int $ensamblajeId, int $produccionId)
{
    if (!$ensamblajeId && !$produccionId) responder(false, 'Debes indicar el ensamblaje o la producción de origen.');
    $conectar = conectar_oll_BD();

    $condicion = $ensamblajeId ? "emp.emsamblaje_id = :origen_id" : "emp.produccion_id = :origen_id";
    $origenId  = $ensamblajeId ?: $produccionId;

    $result = executeQuery($conectar, "
        SELECT
            emp.id, emp.producto_id, emp.emsamblaje_id, emp.produccion_id, emp.unidad_medida,
            emp.cantidad_tota, emp.js_cantidades,
            emp.operario_id, emp.js_operarios, emp.pasado_venta, emp.venta_id_ref,
            emp.created_at, emp.update_at,
            um.nombre AS unidad_nombre, um.nombre_corto AS unidad_corto,
            um.equivalencia, um.unidad_base_id,
            ub.nombre_corto AS unidad_base_corto,
            CASE WHEN um.unidad_base_id IS NOT NULL
                 THEN emp.cantidad_tota * um.equivalencia
                 ELSE NULL END AS cantidad_tota_en_base,
            op.nombre_completo AS operario_nombre,
            (
                SELECT jsonb_agg(jsonb_build_object(
                    'origen_tipo', CASE WHEN reo.ensamblaje_id IS NOT NULL THEN 'ensamblaje' ELSE 'produccion' END,
                    'origen_id', COALESCE(reo.ensamblaje_id, reo.produccion_id),
                    'color_id', reo.color_id, 'color_nombre', co2.nombre, 'color_hex', co2.rgb,
                    'cantidad', reo.cantidad
                ))
                FROM rel_empaquetado_origen reo
                LEFT JOIN color co2 ON co2.id = reo.color_id
                WHERE reo.empaquetado_id = emp.id AND reo.deleted_at IS NULL
            ) AS js_origenes
        FROM empaquetado emp
        LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
        LEFT JOIN unidad_medida ub ON ub.id = um.unidad_base_id
        LEFT JOIN operario op ON op.id = emp.operario_id
        WHERE $condicion AND emp.deleted_at IS NULL
        ORDER BY emp.created_at DESC
    ", ['origen_id' => $origenId]);

    responder(true, 'OK', ['empaquetados' => decodificarJsOperarios($result)]);
}

// Historial real de un PRODUCTO (fuente de verdad del flujo actual): trae
// todos los registros de empaquetado sin importar de cuántos/cuáles
// orígenes tomó cada uno.
function listarEmpaquetadosPorProducto(int $productoId)
{
    if (!$productoId) responder(false, 'ID de producto inválido.');
    $conectar = conectar_oll_BD();

    $result = executeQuery($conectar, "
        SELECT
            emp.id, emp.producto_id, emp.unidad_medida,
            p.unidad_venta_id, p.cant_equivale, p.unidad_equivale_id,
            uv.nombre_corto AS unidad_venta_corto,
            (p.unidad_equivale_id = emp.unidad_medida AND COALESCE(p.cant_equivale, 0) > 0) AS desglose_conversion_venta,
            emp.cantidad_tota, emp.js_cantidades,
            emp.operario_id, emp.js_operarios, emp.pasado_venta, emp.venta_id_ref,
            emp.created_at, emp.update_at,
            um.nombre AS unidad_nombre, um.nombre_corto AS unidad_corto,
            um.equivalencia, um.unidad_base_id,
            ub.nombre_corto AS unidad_base_corto,
            CASE WHEN um.unidad_base_id IS NOT NULL
                 THEN emp.cantidad_tota * um.equivalencia
                 ELSE NULL END AS cantidad_tota_en_base,
            op.nombre_completo AS operario_nombre,
            (
                SELECT jsonb_agg(jsonb_build_object(
                    'origen_tipo', CASE WHEN reo.ensamblaje_id IS NOT NULL THEN 'ensamblaje' ELSE 'produccion' END,
                    'origen_id', COALESCE(reo.ensamblaje_id, reo.produccion_id),
                    'color_id', reo.color_id, 'color_nombre', co2.nombre, 'color_hex', co2.rgb,
                    'cantidad', reo.cantidad
                ))
                FROM rel_empaquetado_origen reo
                LEFT JOIN color co2 ON co2.id = reo.color_id
                WHERE reo.empaquetado_id = emp.id AND reo.deleted_at IS NULL
            ) AS js_origenes
        FROM empaquetado emp
        LEFT JOIN producto p ON p.id = emp.producto_id
        LEFT JOIN unidad_medida uv ON uv.id = p.unidad_venta_id
        LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
        LEFT JOIN unidad_medida ub ON ub.id = um.unidad_base_id
        LEFT JOIN operario op ON op.id = emp.operario_id
        WHERE emp.producto_id = :producto_id AND emp.deleted_at IS NULL
        ORDER BY emp.created_at DESC
    ", ['producto_id' => $productoId]);

    responder(true, 'OK', ['empaquetados' => decorarConDesgloseEmp(decodificarJsOperarios($result))]);

    }

// Listado GENERAL para la tabla que vive debajo de los grids.
// FIX: origen_tipo ahora se deriva de rel_empaquetado_origen (soporta
// 'mixto' cuando un registro combina ensamblaje + producción), con
// fallback a las columnas legacy solo para registros sin filas nuevas.
function listarTodosEmpaquetados()
{
    $conectar   = conectar_oll_BD();
    $texto      = trim($_POST['texto'] ?? '');
    $estado     = trim($_POST['estado'] ?? ''); // '', 'disponible', 'vendido'
    $fechaDesde = trim($_POST['fecha_desde'] ?? '');
    $fechaHasta = trim($_POST['fecha_hasta'] ?? '');

    $where  = ["emp.deleted_at IS NULL"];
    $params = [];

    // La tablet consulta solo los empaquetados en los que participa el
    // operario autenticado. El panel administrativo conserva el listado global.
    if (esSesionTabletEmpaquetado()) {
        $where[] = "(emp.operario_id = :operario_id OR EXISTS (
            SELECT 1 FROM jsonb_array_elements(COALESCE(emp.js_operarios, '[]'::jsonb)) AS op
            WHERE (op->>'operario_id')::bigint = :operario_id_js
        ))";
        $params['operario_id'] = (int)$_SESSION['operario_id'];
        $params['operario_id_js'] = (int)$_SESSION['operario_id'];
    }

    if ($texto !== '') {
        $where[] = "(LOWER(p.codigo) LIKE LOWER(:texto) OR LOWER(p.descripcion) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }
    if ($estado === 'disponible') {
        $where[] = "emp.pasado_venta IS NULL";
    } elseif ($estado === 'vendido') {
        $where[] = "emp.pasado_venta IS NOT NULL";
    }
    if ($fechaDesde !== '') {
        $where[] = "emp.created_at >= :fecha_desde";
        $params['fecha_desde'] = $fechaDesde;
    }
    if ($fechaHasta !== '') {
        $where[] = "emp.created_at <= :fecha_hasta";
        $params['fecha_hasta'] = $fechaHasta . ' 23:59:59';
    }

    $limiteListado = esSesionTabletEmpaquetado() ? '' : ' LIMIT 300';
    $sql = "SELECT
            emp.id, emp.emsamblaje_id, emp.produccion_id, emp.producto_id, emp.sucursal,
            CONCAT(LPAD(emp.id::varchar, 10, '0'), '-', LPAD(emp.sucursal::varchar, 5, '0'), '-', LPAD(emp.producto_id::varchar, 5, '0'), '-', COALESCE(LPAD(emp.emsamblaje_id::varchar, 10, '0'), '0000000000')) AS sticker_unico,
            CONCAT(emp.id, '/', emp.sucursal, '/', emp.producto_id) AS codigo_escribir_cinta,
            emp.unidad_medida,
            p.codigo AS producto_codigo, p.descripcion AS producto_descripcion,
            p.unidad_venta_id, p.cant_equivale, p.unidad_equivale_id,
            uv.nombre_corto AS unidad_venta_corto,
            (p.unidad_equivale_id = emp.unidad_medida AND COALESCE(p.cant_equivale, 0) > 0) AS desglose_conversion_venta,
            emp.cantidad_tota, emp.js_cantidades,
            emp.operario_id, emp.js_operarios, op.nombre_completo AS operario_nombre,
            su.nombre AS sucursal_nombre,
            emp.pasado_venta, emp.venta_id_ref,
            emp.created_at, emp.update_at,
            um.nombre_corto AS unidad_corto, um.equivalencia, um.unidad_base_id,
            ub.nombre_corto AS unidad_base_corto,
            CASE WHEN um.unidad_base_id IS NOT NULL
                THEN emp.cantidad_tota * um.equivalencia
                ELSE NULL END AS cantidad_tota_en_base,
            (
                SELECT jsonb_agg(jsonb_build_object(
                    'origen_tipo', CASE WHEN reo.ensamblaje_id IS NOT NULL THEN 'ensamblaje' ELSE 'produccion' END,
                    'origen_id', COALESCE(reo.ensamblaje_id, reo.produccion_id),
                    'color_id', reo.color_id, 'color_nombre', co2.nombre, 'color_hex', co2.rgb,
                    'cantidad', reo.cantidad
                ))
                FROM rel_empaquetado_origen reo
                LEFT JOIN color co2 ON co2.id = reo.color_id
                WHERE reo.empaquetado_id = emp.id AND reo.deleted_at IS NULL
            ) AS js_origenes,
            COALESCE((
                SELECT CASE
                    WHEN COUNT(*) FILTER (WHERE reo.ensamblaje_id IS NOT NULL) > 0
                     AND COUNT(*) FILTER (WHERE reo.produccion_id IS NOT NULL) > 0
                        THEN 'mixto'
                    WHEN COUNT(*) FILTER (WHERE reo.ensamblaje_id IS NOT NULL) > 0
                        THEN 'ensamblaje'
                    WHEN COUNT(*) FILTER (WHERE reo.produccion_id IS NOT NULL) > 0
                        THEN 'produccion'
                    ELSE NULL
                END
                FROM rel_empaquetado_origen reo
                WHERE reo.empaquetado_id = emp.id AND reo.deleted_at IS NULL
            ), CASE WHEN emp.emsamblaje_id IS NOT NULL THEN 'ensamblaje'
                    WHEN emp.produccion_id IS NOT NULL THEN 'produccion'
                    ELSE NULL END) AS origen_tipo
        FROM empaquetado emp
        LEFT JOIN producto p ON p.id = emp.producto_id
        LEFT JOIN operario op ON op.id = emp.operario_id
        LEFT JOIN sucursal su ON su.id = emp.sucursal
        LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
        LEFT JOIN unidad_medida uv ON uv.id = p.unidad_venta_id
        LEFT JOIN unidad_medida ub ON ub.id = um.unidad_base_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY emp.created_at DESC" . $limiteListado;

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['empaquetados' => decorarConDesgloseEmp(decodificarJsOperarios($result))]);

    }

/** Reporte administrativo con filtros completos y resumen calculado sobre el
 * mismo conjunto de registros que se devuelve en el detalle. */
function reporteEmpaquetadoDashboard(): void
{
    if (esSesionTabletEmpaquetado()) {
        responderAcceso(403, 'Este reporte está disponible para administración.');
    }

    $conectar = conectar_oll_BD();
    $desde = trim($_POST['fecha_desde'] ?? '');
    $hasta = trim($_POST['fecha_hasta'] ?? '');
    $texto = trim($_POST['texto'] ?? '');
    $estado = trim($_POST['estado'] ?? '');
    $operarioId = (int)($_POST['operario_id'] ?? 0);
    $where = ['emp.deleted_at IS NULL'];
    $params = [];

    foreach (['fecha_desde' => $desde, 'fecha_hasta' => $hasta] as $campo => $fecha) {
        if ($fecha !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            responder(false, 'El rango de fechas no es válido.');
        }
    }
    if ($desde !== '') { $where[] = 'emp.created_at >= :desde'; $params['desde'] = $desde . ' 00:00:00'; }
    if ($hasta !== '') { $where[] = 'emp.created_at < :hasta'; $params['hasta'] = date('Y-m-d', strtotime($hasta . ' +1 day')) . ' 00:00:00'; }
    if ($texto !== '') {
        $where[] = "(LOWER(p.codigo) LIKE LOWER(:texto) OR LOWER(p.descripcion) LIKE LOWER(:texto))";
        $params['texto'] = '%' . $texto . '%';
    }
    if ($estado === 'disponible') $where[] = 'emp.pasado_venta IS NULL';
    elseif ($estado === 'vendido') $where[] = 'emp.pasado_venta IS NOT NULL';
    if ($operarioId > 0) {
        $where[] = "(emp.operario_id = :operario_id OR EXISTS (
            SELECT 1 FROM jsonb_array_elements(COALESCE(emp.js_operarios, '[]'::jsonb)) AS op_filtro
            WHERE (op_filtro->>'operario_id')::bigint = :operario_id_js
        ))";
        $params['operario_id'] = $operarioId;
        $params['operario_id_js'] = $operarioId;
    }

    $sql = "SELECT emp.id, emp.emsamblaje_id, emp.produccion_id, emp.producto_id,
                   p.codigo AS producto_codigo, p.descripcion AS producto_descripcion,
                   emp.cantidad_tota, emp.js_cantidades, emp.js_operarios,
                   emp.operario_id, op.nombre_completo AS operario_nombre,
                   su.nombre AS sucursal_nombre, emp.pasado_venta, emp.created_at,
                   um.nombre_corto AS unidad_corto,
                   CASE WHEN emp.emsamblaje_id IS NOT NULL THEN 'ensamblaje'
                        WHEN emp.produccion_id IS NOT NULL THEN 'produccion' ELSE NULL END AS origen_tipo
            FROM empaquetado emp
            LEFT JOIN producto p ON p.id = emp.producto_id
            LEFT JOIN operario op ON op.id = emp.operario_id
            LEFT JOIN sucursal su ON su.id = emp.sucursal
            LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
            WHERE " . implode(' AND ', $where) . "
            ORDER BY emp.created_at DESC, emp.id DESC";
    $rows = decorarConDesgloseEmp(decodificarJsOperarios(executeQuery($conectar, $sql, $params)));
    $resumen = ['registros' => count($rows), 'cantidad_por_unidad' => [], 'disponibles' => 0, 'vendidos' => 0];
    foreach ($rows as $row) {
        $unidad = trim((string)($row['unidad_corto'] ?? 'Unidad')) ?: 'Unidad';
        $resumen['cantidad_por_unidad'][$unidad] = ($resumen['cantidad_por_unidad'][$unidad] ?? 0) + (float)($row['cantidad_tota'] ?? 0);
        if (empty($row['pasado_venta'])) $resumen['disponibles']++;
        else $resumen['vendidos']++;
    }
    responder(true, 'OK', ['resumen' => $resumen, 'empaquetados' => $rows]);
}

function obtenerEmpaquetado(int $id)
{
    if (!$id) responder(false, 'ID inválido.');
    $conectar = conectar_oll_BD();

    $result = executeQuery($conectar, "
        SELECT emp.*,
            um.nombre_corto AS unidad_corto,
            um.equivalencia, um.unidad_base_id,
            ub.nombre_corto AS unidad_base_corto,
            (
                SELECT jsonb_agg(jsonb_build_object(
                    'origen_tipo', CASE WHEN reo.ensamblaje_id IS NOT NULL THEN 'ensamblaje' ELSE 'produccion' END,
                    'origen_id', COALESCE(reo.ensamblaje_id, reo.produccion_id),
                    'color_id', reo.color_id, 'color_nombre', co2.nombre, 'color_hex', co2.rgb,
                    'cantidad', reo.cantidad
                ))
                FROM rel_empaquetado_origen reo
                LEFT JOIN color co2 ON co2.id = reo.color_id
                WHERE reo.empaquetado_id = emp.id AND reo.deleted_at IS NULL
            ) AS js_origenes
        FROM empaquetado emp
        LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
        LEFT JOIN unidad_medida ub ON ub.id = um.unidad_base_id
        WHERE emp.id = :id AND emp.deleted_at IS NULL
    ", ['id' => $id]);

    if (empty($result)) responder(false, 'Registro de empaquetado no encontrado o inactivo.');
    if (!empty($_SESSION['operario_id'])) {
        $participantes = json_decode($result[0]['js_operarios'] ?? '[]', true) ?: [];
        $ids = array_map(static fn($op) => (int)($op['operario_id'] ?? 0), $participantes);
        if ((int)($result[0]['operario_id'] ?? 0) !== (int)$_SESSION['operario_id']
            && !in_array((int)$_SESSION['operario_id'], $ids, true)) {
            responder(false, 'No puedes consultar un empaquetado en el que no participaste.');
        }
    }
    $filas = decorarConDesgloseEmp(decodificarJsOperarios($result));
    responder(true, 'OK', ['empaquetado' => $filas[0]]);
}

// Trae la conversión de VENTA configurada en el producto (unidad_venta_id,
// cant_equivale, unidad_equivale_id) — ej. PI: 1 PK24 = 24 GRU.
// OJO: esto es DISTINTO de unidad_medida.equivalencia/unidad_base_id (que es
// una jerarquía global de unidades). Esta conversión es propia del producto
// y vive en columnas de la tabla producto, no en json de configuración.
function obtenerConversionVentaProducto($conectar, int $productoId): ?array
{
    $rows = executeQuery($conectar, "
        SELECT p.unidad_venta_id, p.cant_equivale, p.unidad_equivale_id,
               uv.nombre_corto AS unidad_venta_corto,
               ue.nombre_corto AS unidad_equivale_corto
        FROM producto p
        LEFT JOIN unidad_medida uv ON uv.id = p.unidad_venta_id
        LEFT JOIN unidad_medida ue ON ue.id = p.unidad_equivale_id
        WHERE p.id = :id
    ", ['id' => $productoId]);

    if (empty($rows) || empty($rows[0]['cant_equivale']) || empty($rows[0]['unidad_equivale_id'])) {
        return null;
    }
    return [
        'unidad_venta_id'       => (int)$rows[0]['unidad_venta_id'],
        'unidad_venta_corto'    => $rows[0]['unidad_venta_corto'],
        'cant_equivale'         => (float)$rows[0]['cant_equivale'],
        'unidad_equivale_id'    => (int)$rows[0]['unidad_equivale_id'],
        'unidad_equivale_corto' => $rows[0]['unidad_equivale_corto'],
    ];
}
// Convierte la capacidad de la unidad de empaquetado (ej. 600, expresada
// en la unidad BASE del sistema) a la unidad real en la que reportan los
// orígenes (ej. DOC), dividiendo entre la equivalencia de esa unidad.
// Ambas equivalencias deben estar expresadas respecto a la MISMA unidad
// base (ej. UND) para que la división tenga sentido.
function obtenerCapacidadPaqueteEnUnidadOrigen($conectar, ?array $unidadEmpaquetado, ?string $unidadOrigenCodigo): ?float
{
    if (!$unidadEmpaquetado || empty($unidadEmpaquetado['equivalencia']) || !$unidadOrigenCodigo) {
        return null;
    }

    $unidadOrigen = executeQuery($conectar, "
        SELECT equivalencia, unidad_base_id
        FROM unidad_medida
        WHERE nombre_corto = :codigo AND deleted_at IS NULL
        LIMIT 1
    ", ['codigo' => $unidadOrigenCodigo]);

    if (empty($unidadOrigen) || empty($unidadOrigen[0]['equivalencia'])) {
        return null;
    }

    // Si son la misma unidad (ej. ambas ya en DOC), no hace falta convertir.
    if ($unidadOrigenCodigo === ($unidadEmpaquetado['nombre_corto'] ?? null)) {
        return (float)$unidadEmpaquetado['equivalencia'];
    }

    return (float)$unidadEmpaquetado['equivalencia'] / (float)$unidadOrigen[0]['equivalencia'];
}

function validarCodigoQrOrigenEmpaquetado($conectar, string $tipo, int $origenId, array $lectura): void
{
    $codigo = trim((string)($lectura['codigo_qr'] ?? ''));
    if ($codigo === '') return;
    if ($tipo === 'produccion') {
        if (!preg_match('/^PR-(\d{10})-(\d{5})-(\d{5})-(\d{5})$/', $codigo, $m) || (int)$m[1] !== $origenId) {
            throw new Exception('El QR no corresponde a la producción seleccionada.');
        }
        $fila = executeQuery($conectar, 'SELECT sucursal, molde_id, js_cantidades_salientes FROM produccion WHERE id = :id AND deleted_at IS NULL FOR UPDATE', ['id' => $origenId]);
        if (!$fila || (int)$fila[0]['sucursal'] !== (int)$m[2] || (int)$fila[0]['molde_id'] !== (int)$m[3]) {
            throw new Exception('El QR de producción no coincide con los datos registrados.');
        }
        $pasada = (int)$m[4];
        $salidas = json_decode((string)($fila[0]['js_cantidades_salientes'] ?? '[]'), true) ?: [];
        $coincide = false;
        foreach ($salidas as $salida) if ((int)($salida['pasada'] ?? 0) === $pasada) { $coincide = true; break; }
        if (!$coincide) throw new Exception('La pasada indicada por el QR ya no existe.');
        return;
    }
    if (!preg_match('/^E-(\d{10})-(\d{5})-(\d{5})$/', $codigo, $m) || (int)$m[1] !== $origenId) {
        throw new Exception('El QR no corresponde al ensamblaje seleccionado.');
    }
    $fila = executeQuery($conectar, 'SELECT sucursal, producto_id FROM ensamblaje WHERE id = :id AND deleted_at IS NULL FOR UPDATE', ['id' => $origenId]);
    if (!$fila || (int)$fila[0]['sucursal'] !== (int)$m[2] || (int)$fila[0]['producto_id'] !== (int)$m[3]) {
        throw new Exception('El QR del ensamblaje no coincide con los datos registrados.');
    }
}

function registrarLecturasQrEmpaquetado($conectar, int $empaquetadoId, array $bultos): void
{
    foreach ($bultos as $bulto) foreach (($bulto['colores'] ?? []) as $detalle) {
        $tipo = ($detalle['origen_tipo'] ?? '') === 'produccion' ? 'produccion' : 'ensamblaje';
        $id = (int)($detalle['origen_id'] ?? 0);
        foreach (($detalle['qr_scans'] ?? []) as $lectura) {
            if (!is_array($lectura) || empty($lectura['codigo_qr'])) continue;
            $tabla = $tipo === 'produccion' ? 'produccion' : 'ensamblaje';
            $evento = json_encode([
                'codigo' => (string)$lectura['codigo_qr'], 'etapa' => 'empaquetado',
                'empaquetado_id' => $empaquetadoId, 'pasada' => $lectura['pasada'] ?? null,
                'cantidad' => (float)($lectura['cantidad'] ?? $detalle['cantidad'] ?? $detalle['cantidad_kg'] ?? 0), 'fecha' => date('c'),
                'usuario_id' => (int)($_SESSION['usuario_id'] ?? 0),
                'operario_id' => (int)($_SESSION['operario_id'] ?? 0),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            executeNonQuery($conectar, "UPDATE {$tabla}
                SET js_codigo_qr_escaneado = COALESCE(js_codigo_qr_escaneado, '[]'::jsonb) || jsonb_build_array(CAST(:evento AS jsonb))
                WHERE id = :id", ['evento' => $evento, 'id' => $id]);
        }
    }
}

function crearEmpaquetado()
{
    $conectar = conectar_oll_BD();
    $productoId   = intval($_POST['producto_id'] ?? 0);
    $sucursalId   = intval($_POST['sucursal_id'] ?? 0);

    if (!$productoId) responder(false, 'Debes indicar el producto.');
    if (!$sucursalId) responder(false, 'Debes indicar la sucursal.');
    // Varios operarios pueden participar en un mismo registro de empaquetado.
    // Llega como JSON: "[3,7,12]" (ids seleccionados en la estación de armado).
    $operariosInput = json_decode($_POST['operarios'] ?? '[]', true);
    if (!is_array($operariosInput) || empty($operariosInput)) {
        responder(false, 'Debes indicar al menos un operario.');
    }
    try {
        $operariosResueltos = resolverOperariosEmpaquetado($conectar, $operariosInput);
    } catch (Throwable $e) {
        responder(false, $e->getMessage());
    }
    $operarioIdPrimario = $operariosResueltos[0]['operario_id']; // legacy: columna operario_id sigue NOT NULL

    $producto = executeQuery($conectar, "SELECT id FROM producto WHERE id = :id AND activo = true", ['id' => $productoId]);
    if (empty($producto)) responder(false, 'El producto indicado no existe o está inactivo.');

    $unidadEmpaquetado = obtenerUnidadEmpaquetadoProducto($conectar, $productoId);
    if (!$unidadEmpaquetado) {
        responder(false, 'Este producto no tiene configurada su unidad de empaquetado ("Salida en Empaquetado"). Configúrala en el módulo de Productos antes de empaquetar.');
    }
    $unidadMedida = (int) $unidadEmpaquetado['id'];
    $origenesRef = executeQuery($conectar, "
        SELECT unidad_salida_codigo FROM (
            SELECT us.nombre_corto AS unidad_salida_codigo
            FROM ensamblaje e
            LEFT JOIN unidad_medida us ON us.id = e.unidad_salida_id
            WHERE e.producto_id = :pid AND e.deleted_at IS NULL

            UNION ALL

            -- Productos sin ensamblaje (necesita_ensamblaje = 'no'): la unidad
            -- de origen sale directo de producción, resuelta vía la
            -- configuración por molde en producto.js_configuracion (mismo
            -- patrón que buscarOrigenesDisponiblesParaEmpaquetar()).
            SELECT umx.nombre_corto AS unidad_salida_codigo
            FROM produccion pd
            INNER JOIN producto pr ON pr.id = :pid2
            LEFT JOIN molde mo ON mo.id = pd.molde_id
            LEFT JOIN LATERAL (
                SELECT elem.item
                FROM jsonb_array_elements(pr.js_configuracion) AS elem(item)
                WHERE (elem.item->>'molde_id')::bigint = mo.id
                LIMIT 1
            ) x ON true
            LEFT JOIN LATERAL (SELECT COALESCE(pd.js_configuracion_moment, x.item) AS item) cfg ON true
            LEFT JOIN LATERAL (SELECT NULLIF(cfg.item->>'salida_produccion_unidad_medida_id','')::bigint AS uid) cfgu ON true
            LEFT JOIN unidad_medida umx ON umx.id = cfgu.uid
            WHERE split_part(pd.unico_molde_producto, '-', 2)::bigint = :pid3
            AND pd.deleted_at IS NULL
            AND pd.enviado_ensamblaje = TRUE
            AND pd.fecha_hora_fin IS NOT NULL
            AND COALESCE(cfg.item->>'necesita_ensamblaje', 'no') = 'no'
        ) t
        WHERE unidad_salida_codigo IS NOT NULL
        LIMIT 1
    ", ['pid' => $productoId, 'pid2' => $productoId, 'pid3' => $productoId]);
    $unidadOrigenCodigo = $origenesRef[0]['unidad_salida_codigo'] ?? null;
    $equivalenciaCapacidad = obtenerCapacidadPaqueteEnUnidadOrigen($conectar, $unidadEmpaquetado, $unidadOrigenCodigo) ?? 0;
    $suc = executeQuery($conectar, "SELECT id FROM sucursal WHERE id = :id AND delete_at IS NULL", ['id' => $sucursalId]);
    if (empty($suc)) responder(false, 'La sucursal indicada no existe o está inactiva.');

    $reglas = obtenerReglasEmpaquetadoProducto($conectar, $productoId);
    $maquinaId = intval($_POST['maquina_id'] ?? 0) ?: null;
    if ($reglas['requiere_maquina_empaquetado'] && !$maquinaId) {
        responder(false, 'Este producto requiere seleccionar la máquina utilizada en Empaquetado.');
    }
    if ($maquinaId) {
        $maquina = executeQuery($conectar, "SELECT id FROM maquina WHERE id = :id AND deleted_at IS NULL", ['id' => $maquinaId]);
        if (empty($maquina)) responder(false, 'La máquina seleccionada no existe o está inactiva.');
    }
    if ($reglas['conversion_peso_a_unidad'] && empty($reglas['peso_unitario_g'])) {
        responder(false, 'Este producto requiere conversión de kg a unidades para empaquetar, pero no tiene configurado el "Peso unitario (g)". Complétalo en el módulo de Productos antes de continuar.');
    }

    // Productos con mezcla al azar (ej. Pinza Palanita): flujo distinto,
    // ver crearEmpaquetadoMezcla(). No usan bultos con color manual porque
    // la máquina mezcla los colores sin que el operario pueda controlarlo.
    if ($reglas['conversion_peso_a_unidad']) {
        crearEmpaquetadoMezcla($conectar, $productoId, $operarioIdPrimario, $operariosResueltos, $sucursalId, $unidadMedida, $unidadEmpaquetado, $reglas, $maquinaId);
        return;
    }

    $bultosJson = trim($_POST['bultos'] ?? '[]');
    $bultosEntrada = json_decode($bultosJson, true);
    if (!is_array($bultosEntrada) || empty($bultosEntrada)) {
        responder(false, 'Debes registrar al menos un bulto.');
    }

    $conectar->beginTransaction();
    try {
        $bultosLimpios    = [];
        $consumoPorOrigen = [];
        $cantidadTotal    = 0;

        foreach ($bultosEntrada as $idxBulto => $b) {
            $detalle = is_array($b['colores'] ?? null) ? $b['colores'] : [];
            $totalBulto = 0;
            $detalleLimpio = [];

            foreach ($detalle as $d) {
                $cant = floatval($d['cantidad'] ?? 0);
                if ($cant <= 0) continue;

                $tipo = ($d['origen_tipo'] ?? '') === 'produccion' ? 'produccion' : 'ensamblaje';
                $oid  = intval($d['origen_id'] ?? 0);
                if (!$oid) continue;

                $totalBulto += $cant;

                $detalleLimpio[] = [
                    'origen_tipo' => $tipo, 'origen_id' => $oid,
                    'color_id' => $d['color_id'] ?? null, 'color_nombre' => $d['color_nombre'] ?? null,
                    'cantidad' => $cant,
                    'qr_scans' => is_array($d['qr_scans'] ?? null) ? array_values($d['qr_scans']) : [],
                ];
                foreach (($d['qr_scans'] ?? []) as $lecturaQr) {
                    if (is_array($lecturaQr)) validarCodigoQrOrigenEmpaquetado($conectar, $tipo, $oid, $lecturaQr);
                }
                $clave = "$tipo:$oid";
                if (!isset($consumoPorOrigen[$clave])) {
                    $consumoPorOrigen[$clave] = ['cantidad' => 0, 'color_id' => $d['color_id'] ?? null];
                }
                $consumoPorOrigen[$clave]['cantidad'] += $cant;
            }
            if ($totalBulto <= 0) continue;


            if ($equivalenciaCapacidad > 0 && $totalBulto > $equivalenciaCapacidad + 0.0001) {
                throw new Exception(
                    "El bulto " . ($idxBulto + 1) . " suma " . $totalBulto
                    . ", pero la capacidad de {$unidadEmpaquetado['nombre']} es {$equivalenciaCapacidad}. "
                    . "Divide el excedente en otro bulto."
                );
            }

            $bultosLimpios[] = ['cantidad' => $totalBulto, 'colores' => $detalleLimpio];
            $cantidadTotal += $totalBulto;
        }
        if (empty($bultosLimpios)) throw new Exception('No hay bultos válidos: agrega al menos un color con cantidad mayor a 0 en cada bulto.');

        $cantidadTotalEnUnidad = $equivalenciaCapacidad > 0
            ? round($cantidadTotal / $equivalenciaCapacidad, 4)
            : $cantidadTotal;

        foreach ($consumoPorOrigen as $clave => $info) {
            [$tipo, $oid] = explode(':', $clave);
            if ($tipo === 'ensamblaje') {
                // Serializa el cálculo del saldo frente a otros empaquetados
                // que consuman el mismo origen al mismo tiempo.
                executeQuery($conectar, "SELECT id FROM ensamblaje WHERE id = :id AND deleted_at IS NULL AND fin IS NOT NULL FOR UPDATE", ['id' => $oid]);
                $fila = executeQuery($conectar, "
                    SELECT GREATEST(0, e.cantidad_peso_kg - COALESCE((SELECT SUM(cantidad) FROM rel_empaquetado_origen
                        WHERE ensamblaje_id = e.id AND deleted_at IS NULL), 0)) AS disponible
                    FROM ensamblaje e WHERE e.id = :id AND e.deleted_at IS NULL AND e.fin IS NOT NULL
                ", ['id' => $oid]);
            } else {
                executeQuery($conectar, "SELECT id FROM produccion WHERE id = :id AND deleted_at IS NULL FOR UPDATE", ['id' => $oid]);
                $fila = executeQuery($conectar, "
                    SELECT GREATEST(0, pd.cantidad_producida_kg - COALESCE((SELECT SUM(cantidad) FROM rel_empaquetado_origen
                        WHERE produccion_id = pd.id AND deleted_at IS NULL), 0)) AS disponible
                    FROM produccion pd WHERE pd.id = :id AND pd.deleted_at IS NULL
                ", ['id' => $oid]);
            }
            if (empty($fila)) throw new Exception("El origen $tipo #$oid ya no existe, está inactivo o no ha finalizado.");
            $disponibleReal = max(0, (float)$fila[0]['disponible']);
            if ($info['cantidad'] > $disponibleReal + 0.0001) {
                throw new Exception("No queda suficiente disponible en $tipo #$oid (disponible: $disponibleReal, pedido: {$info['cantidad']}). Actualiza los disponibles y ajusta el paquete.");
            }
        }

        $operariosTexto = implode(', ', array_column($operariosResueltos, 'nombre_completo'));
        $movimiento   = obtenerMovimientoSesion('crear', [[
            'campo' => 'Empaquetado', 'valor_antes' => '(nuevo)',
            'valor_despues' => count($bultosLimpios) . " bulto(s), total $cantidadTotal, " . count($consumoPorOrigen) . " origen(es), operarios: $operariosTexto",
        ]]);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        $nuevo = executeQuery($conectar, "
            INSERT INTO empaquetado (producto_id, unidad_medida, maquina_id, operario_id, js_operarios, sucursal,
                cantidad_tota, cantidad_disponible_tmp, js_cantidades, created_at, js_session, js_historial)
            VALUES (:producto_id, :unidad_medida, :maquina_id, :operario_id, :js_operarios, :sucursal_id,
                :cantidad_tota, :cantidad_tota, :js_cantidades, NOW(), :js_session, :js_historial)
            RETURNING id
        ", [
            'producto_id'   => $productoId, 'unidad_medida' => $unidadMedida, 'maquina_id' => $maquinaId,
            'operario_id'   => $operarioIdPrimario,
            'js_operarios'  => json_encode($operariosResueltos, JSON_UNESCAPED_UNICODE),
            'sucursal_id'   => $sucursalId,
            'cantidad_tota' => $cantidadTotalEnUnidad,
            'js_cantidades' => json_encode($bultosLimpios, JSON_UNESCAPED_UNICODE),
            'js_session'    => $js_session,
            'js_historial'  => $js_historial,
        ]);
        $empaquetadoId = $nuevo[0]['id'] ?? null;
        if (!$empaquetadoId) throw new Exception('No se pudo crear el registro de empaquetado.');

        registrarEntradaStockProducto($conectar, $productoId, $empaquetadoId, $unidadMedida, $cantidadTotalEnUnidad);

        foreach ($consumoPorOrigen as $clave => $info) {
            [$tipo, $oid] = explode(':', $clave);
            executeNonQuery($conectar, "
                INSERT INTO rel_empaquetado_origen
                    (empaquetado_id, ensamblaje_id, produccion_id, color_id, cantidad, created_at)
                VALUES (:eid, :ens, :prod, :color_id, :cant, NOW())
            ", [
                'eid'      => $empaquetadoId,
                'ens'      => $tipo === 'ensamblaje' ? $oid : null,
                'prod'     => $tipo === 'produccion' ? $oid : null,
                'color_id' => $info['color_id'],
                'cant'     => $info['cantidad'],
            ]);
        }

        registrarLecturasQrEmpaquetado($conectar, (int)$empaquetadoId, $bultosLimpios);

        $conectar->commit();
        notificarEmpaquetadoCreado($conectar, (int)$empaquetadoId);
        responder(true, 'Empaquetado registrado correctamente.', ['id' => $empaquetadoId]);
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error creando empaquetado: " . $e->getMessage());
        responder(false, 'No se pudo guardar -----: ' . $e->getMessage());
    }
}

/**
 * Flujo de empaquetado para productos que se mezclan al azar en máquina
 * (ej. Pinza Palanita): el operario registra cuántos KG de cada
 * saco/color entraron a la mezcla (consumo real, exacto) y cuántas
 * bolsas salieron de la máquina. NO se inventa un reparto de colores por
 * bolsa — eso lo decide la máquina y nadie lo cuenta a mano.
 *
 * $operarioIdPrimario y $operariosResueltos vienen ya resueltos desde
 * crearEmpaquetado() (múltiples operarios pueden participar).
 */
function crearEmpaquetadoMezcla($conectar, int $productoId, int $operarioIdPrimario, array $operariosResueltos, ?int $sucursalId, int $unidadMedida, array $unidadEmpaquetado, array $reglas, ?int $maquinaId = null): void
{
    $origenesJson     = trim($_POST['mezcla_origenes'] ?? '[]');
    $bolsasProducidas = floatval($_POST['bolsas_producidas'] ?? 0);

    if ($bolsasProducidas <= 0) responder(false, 'Debes indicar cuántas bolsas se produjeron.');
    if (floor($bolsasProducidas) != $bolsasProducidas) responder(false, 'La cantidad de bolsas debe ser un número entero.');

    $origenesEntrada = json_decode($origenesJson, true);
    if (!is_array($origenesEntrada) || empty($origenesEntrada)) {
        responder(false, 'Debes indicar al menos un saco/color usado en la mezcla, con su cantidad en kg.');
    }

    $conectar->beginTransaction();
    try {
        $consumoPorOrigen = []; // "tipo:id" => ['cantidad_kg', 'color_id', 'color_nombre']
        $kgTotal = 0;

        foreach ($origenesEntrada as $o) {
            $cantKg = floatval($o['cantidad_kg'] ?? 0);
            if ($cantKg <= 0) continue;
            $tipo = ($o['origen_tipo'] ?? '') === 'produccion' ? 'produccion' : 'ensamblaje';
            $oid  = intval($o['origen_id'] ?? 0);
            if (!$oid) continue;

            $clave = "$tipo:$oid";
            if (!isset($consumoPorOrigen[$clave])) {
                $consumoPorOrigen[$clave] = [
                    'cantidad_kg'  => 0,
                    'color_id'     => $o['color_id'] ?? null,
                    'color_nombre' => $o['color_nombre'] ?? null,
                    'qr_scans'     => [],
                ];
            }
            foreach (($o['qr_scans'] ?? []) as $lecturaQr) {
                if (!is_array($lecturaQr)) continue;
                validarCodigoQrOrigenEmpaquetado($conectar, $tipo, $oid, $lecturaQr);
                $consumoPorOrigen[$clave]['qr_scans'][] = $lecturaQr;
            }
            $consumoPorOrigen[$clave]['cantidad_kg'] += $cantKg;
            $kgTotal += $cantKg;
        }
        if (empty($consumoPorOrigen)) throw new Exception('No hay orígenes válidos en la mezcla: agrega al menos un color con kg mayor a 0.');

        // Revalida disponibilidad real en KG (unidad nativa del origen —
        // sin conversión, porque el operario ya ingresó directo en kg).
        foreach ($consumoPorOrigen as $clave => $info) {
            [$tipo, $oid] = explode(':', $clave);
            if ($tipo === 'ensamblaje') {
                $fila = executeQuery($conectar, "
                    SELECT e.cantidad_peso_kg - COALESCE((SELECT SUM(cantidad) FROM rel_empaquetado_origen
                        WHERE ensamblaje_id = e.id AND deleted_at IS NULL), 0) AS disponible
                    FROM ensamblaje e WHERE e.id = :id AND e.deleted_at IS NULL AND e.fin IS NOT NULL
                ", ['id' => $oid]);
            } else {
                $fila = executeQuery($conectar, "
                    SELECT pd.cantidad_producida_kg - COALESCE((SELECT SUM(cantidad) FROM rel_empaquetado_origen
                        WHERE produccion_id = pd.id AND deleted_at IS NULL), 0) AS disponible
                    FROM produccion pd WHERE pd.id = :id AND pd.deleted_at IS NULL
                ", ['id' => $oid]);
            }
            if (empty($fila)) throw new Exception("El origen $tipo #$oid ya no existe, está inactivo o no ha finalizado.");
            if ($info['cantidad_kg'] > (float)$fila[0]['disponible'] + 0.0001) {
                throw new Exception("No queda suficiente disponible en $tipo #$oid (disponible: {$fila[0]['disponible']} kg, pedido: {$info['cantidad_kg']} kg).");
            }
        }

        // Cálculo teórico (informativo, no bloqueante): sirve para
        // detectar mermas anormales de la máquina, no para invalidar el registro.
        $unidadesTeoricas = ($kgTotal * 1000) / $reglas['peso_unitario_g'];
        $unidadesPorBolsa = max(1, (int)($reglas['unidades_por_bolsa'] ?? 144));
        $bolsasTeoricas   = $unidadesTeoricas / $unidadesPorBolsa;
        $diferenciaPct    = $bolsasTeoricas > 0 ? abs($bolsasProducidas - $bolsasTeoricas) / $bolsasTeoricas * 100 : null;

        $operariosTexto = implode(', ', array_column($operariosResueltos, 'nombre_completo'));
        $movimiento = obtenerMovimientoSesion('crear_mezcla', [[
            'campo' => 'Empaquetado (mezcla)', 'valor_antes' => '(nuevo)',
            'valor_despues' => "$bolsasProducidas bolsas producidas, {$kgTotal} kg mezclados de " . count($consumoPorOrigen) . " origen(es), operarios: $operariosTexto"
                . ($diferenciaPct !== null ? " — teórico: " . round($bolsasTeoricas, 1) . " bolsas, diferencia: " . round($diferenciaPct, 1) . "%" : ""),
        ]]);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        $mezclaDetalle = [[
            'cantidad' => $bolsasProducidas,
            'colores'  => array_values(array_map(function ($clave, $info) {
                [$tipo, $oid] = explode(':', $clave);
                return [
                    'origen_tipo' => $tipo, 'origen_id' => (int)$oid,
                    'color_id' => $info['color_id'], 'color_nombre' => $info['color_nombre'],
                    'cantidad_kg' => $info['cantidad_kg'],
                    'qr_scans' => $info['qr_scans'],
                ];
            }, array_keys($consumoPorOrigen), $consumoPorOrigen)),
            'kg_total_mezclados'        => $kgTotal,
            'bolsas_teoricas_estimadas' => round($bolsasTeoricas, 2),
        ]];

        $nuevo = executeQuery($conectar, "
            INSERT INTO empaquetado (producto_id, unidad_medida, maquina_id, operario_id, js_operarios, sucursal,
                cantidad_tota, cantidad_disponible_tmp, js_cantidades, created_at, js_session, js_historial)
            VALUES (:producto_id, :unidad_medida, :maquina_id, :operario_id, :js_operarios, :sucursal_id,
                :cantidad_tota, :cantidad_tota, :js_cantidades, NOW(), :js_session, :js_historial)
            RETURNING id
        ", [
            'producto_id'   => $productoId, 'unidad_medida' => $unidadMedida, 'maquina_id' => $maquinaId,
            'operario_id'   => $operarioIdPrimario,
            'js_operarios'  => json_encode($operariosResueltos, JSON_UNESCAPED_UNICODE),
            'sucursal_id'   => $sucursalId,
            'cantidad_tota' => $bolsasProducidas,
            'js_cantidades' => json_encode($mezclaDetalle, JSON_UNESCAPED_UNICODE),
            'js_session'    => $js_session,
            'js_historial'  => $js_historial,
        ]);
        $empaquetadoId = $nuevo[0]['id'] ?? null;
        if (!$empaquetadoId) throw new Exception('No se pudo crear el registro de empaquetado.');

        registrarEntradaStockProducto($conectar, $productoId, $empaquetadoId, $unidadMedida, $bolsasProducidas);

        registrarLecturasQrEmpaquetado($conectar, (int)$empaquetadoId, $mezclaDetalle);

        foreach ($consumoPorOrigen as $clave => $info) {
            [$tipo, $oid] = explode(':', $clave);
            executeNonQuery($conectar, "
                INSERT INTO rel_empaquetado_origen
                    (empaquetado_id, ensamblaje_id, produccion_id, color_id, cantidad, created_at)
                VALUES (:eid, :ens, :prod, :color_id, :cant, NOW())
            ", [
                'eid'      => $empaquetadoId,
                'ens'      => $tipo === 'ensamblaje' ? $oid : null,
                'prod'     => $tipo === 'produccion' ? $oid : null,
                'color_id' => $info['color_id'],
                'cant'     => $info['cantidad_kg'], // en KG, unidad real del origen
            ]);
        }

        $conectar->commit();
        notificarEmpaquetadoCreado($conectar, (int)$empaquetadoId);
        responder(true, 'Empaquetado (mezcla) registrado correctamente.', [
            'id' => $empaquetadoId,
            'bolsas_teoricas_estimadas' => round($bolsasTeoricas, 2),
            'diferencia_pct' => $diferenciaPct !== null ? round($diferenciaPct, 1) : null,
        ]);
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error creando empaquetado (mezcla): " . $e->getMessage());
        responder(false, 'No se pudo guardar: ' . $e->getMessage());
    }
}

/**
 * Descompone una cantidad expresada en su unidad "principal" (ej. Paquete)
 * en unidades intermedias que comparten la misma unidad base, en vez de
 * dejar un número fraccionario como "9.83 Paquetes".
 *
 * Ej: 9.83 Paquetes (equivalencia 3456 UND, base UND), con "Bolsa"
 * (equivalencia 144 UND, misma base) en el catálogo
 * -> [ {nombre_corto:'PAQ', cantidad:9}, {nombre_corto:'BOL', cantidad:20}, {nombre_corto:'UND', cantidad:X} ]
 */
function descomponerCantidadUnidad($conectar, float $cantidad, array $unidadPrincipal, ?float $equivalenciaMinima = null, ?array $conversionVenta = null, ?array $unidadesBaseCache = null): array
{
    $desglose = [];
    $restante = $cantidad;

    // 1) AGRUPAR HACIA ARRIBA: si la unidad en la que está registrado el
    //    empaquetado (ej. GRU) coincide con la "unidad_equivale" configurada
    //    en el producto para su unidad de venta (ej. PK24 = 24 GRU), primero
    //    se extraen cuántas unidades de venta completas entran.
    if (
        $conversionVenta
        && (int)($unidadPrincipal['id'] ?? 0) === $conversionVenta['unidad_equivale_id']
        && $conversionVenta['cant_equivale'] > 0
    ) {
        $unidadesGrandes = floor(($restante + 0.0001) / $conversionVenta['cant_equivale']);
        if ($unidadesGrandes > 0) {
            $desglose[] = [
                'unidad_id'    => $conversionVenta['unidad_venta_id'],
                'nombre_corto' => $conversionVenta['unidad_venta_corto'],
                'cantidad'     => (int)$unidadesGrandes,
            ];
            $restante = round($restante - ($unidadesGrandes * $conversionVenta['cant_equivale']), 4);
        }
    }

    if ($restante <= 0.0001) {
        return $desglose;
    }

    // 2) Con lo que sobra en la unidad principal (o toda la cantidad si el
    //    paso 1 no aplicó), se sigue el desglose hacia unidades más chicas
    //    que compartan la misma unidad base — comportamiento original.
    if (empty($unidadPrincipal['unidad_base_id']) || empty($unidadPrincipal['equivalencia'])) {
        $desglose[] = [
            'unidad_id'    => $unidadPrincipal['id'],
            'nombre_corto' => $unidadPrincipal['nombre_corto'],
            'cantidad'     => round($restante, 2),
        ];
        return $desglose;
    }

    $baseId         = (int)$unidadPrincipal['unidad_base_id'];
    $equivPrincipal = (float)$unidadPrincipal['equivalencia'];
    $totalBase      = round($restante * $equivPrincipal, 4);

    if ($unidadesBaseCache === null) {
        $paramsCand = ['base_id' => $baseId, 'equiv_principal' => $equivPrincipal];
        $condMinima = '';
        if ($equivalenciaMinima !== null && $equivalenciaMinima > 0) {
            $condMinima = " AND COALESCE(equivalencia, 1) >= :equiv_minima";
            $paramsCand['equiv_minima'] = $equivalenciaMinima;
        }

        $candidatas = executeQuery($conectar, "
            SELECT id, nombre_corto, COALESCE(equivalencia, 1) AS equivalencia
            FROM unidad_medida
            WHERE deleted_at IS NULL
              AND (unidad_base_id = :base_id OR id = :base_id)
              AND COALESCE(equivalencia, 1) <= :equiv_principal
              $condMinima
            ORDER BY COALESCE(equivalencia, 1) DESC
        ", $paramsCand);
    } else {
        $candidatas = array_values(array_filter($unidadesBaseCache, function ($u) use ($equivPrincipal, $equivalenciaMinima) {
            $equiv = (float)($u['equivalencia'] ?? 1);
            return $equiv <= $equivPrincipal
                && ($equivalenciaMinima === null || $equivalenciaMinima <= 0 || $equiv >= $equivalenciaMinima);
        }));
        usort($candidatas, fn($a, $b) => (float)$b['equivalencia'] <=> (float)$a['equivalencia']);
    }
    $restanteBase = $totalBase;
    foreach ($candidatas as $u) {
        $equiv = (float)$u['equivalencia'];
        if ($equiv <= 0) continue;

        $esUltimaPermitida = $equivalenciaMinima !== null && abs($equiv - $equivalenciaMinima) < 0.0001;
        $cant = $esUltimaPermitida
            ? round(($restanteBase + 0.0001) / $equiv, 2)
            : floor(($restanteBase + 0.0001) / $equiv);

        if ($cant <= 0) continue;
        $desglose[] = [
            'unidad_id'    => (int)$u['id'],
            'nombre_corto' => $u['nombre_corto'],
            'cantidad'     => $esUltimaPermitida ? $cant : (int)$cant,
        ];
        $restanteBase = round($restanteBase - ($cant * $equiv), 4);
        if ($restanteBase <= 0.0001) break;
    }

    if (empty($desglose)) {
        $desglose[] = ['unidad_id' => $unidadPrincipal['id'], 'nombre_corto' => $unidadPrincipal['nombre_corto'], 'cantidad' => 0];
    }

    return $desglose;
}
// Agrega el campo 'desglose' a cada fila usando su propia unidad de empaquetado.
function decorarConDesgloseEmp(array $filas): array
{
    $conectar = conectar_oll_BD();
    $cacheReglas = [];
    $cacheConversion = [];
    $cacheUnidadesBase = [];
    foreach ($filas as &$fila) {
        if (empty($fila['cantidad_tota'])) continue;
        $unidadPrincipal = [
            'id'             => $fila['unidad_medida'] ?? null,
            'nombre_corto'   => $fila['unidad_corto'] ?? null,
            'equivalencia'   => $fila['equivalencia'] ?? null,
            'unidad_base_id' => $fila['unidad_base_id'] ?? null,
        ];

        $equivalenciaMinima = null;
        $conversionVenta    = null;
        $pid = $fila['producto_id'] ?? null;
        if ($pid) {
            if (!array_key_exists($pid, $cacheReglas)) {
                $cacheReglas[$pid] = obtenerReglasEmpaquetadoProducto($conectar, (int)$pid);
            }
            $equivalenciaMinima = $cacheReglas[$pid]['unidad_minima_desglose_equivalencia'] ?? null;

            if (!array_key_exists($pid, $cacheConversion)) {
                $cacheConversion[$pid] = obtenerConversionVentaProducto($conectar, (int)$pid);
            }
            $conversionVenta = $cacheConversion[$pid];
        }

        // La equivalencia global de unidad (p. ej. GRU -> UND) puede no
        // representar la conversión comercial configurada para este producto
        // (p. ej. 1 PK24 = 24 GRU). Marca los casos donde el desglose usa esa
        // conversión para que el listado no presente ambas equivalencias como
        // si fueran acumulables.
        $fila['desglose_conversion_venta'] = !empty($fila['desglose_conversion_venta'])
            || ($conversionVenta
                && (int)($unidadPrincipal['id'] ?? 0) === (int)$conversionVenta['unidad_equivale_id']);

        $baseId = (int)($unidadPrincipal['unidad_base_id'] ?? 0);
        $unidadesBase = null;
        if ($baseId > 0) {
            if (!array_key_exists($baseId, $cacheUnidadesBase)) {
                $cacheUnidadesBase[$baseId] = executeQuery($conectar, "
                    SELECT id, nombre_corto, COALESCE(equivalencia, 1) AS equivalencia
                    FROM unidad_medida
                    WHERE deleted_at IS NULL
                      AND (unidad_base_id = :base_id OR id = :base_id)
                    ORDER BY COALESCE(equivalencia, 1) DESC
                ", ['base_id' => $baseId]);
            }
            $unidadesBase = $cacheUnidadesBase[$baseId];
        }

        $fila['js_desglose'] = descomponerCantidadUnidad($conectar, (float)$fila['cantidad_tota'], $unidadPrincipal, $equivalenciaMinima, $conversionVenta, $unidadesBase);
    }
    unset($fila);
    return $filas;
}
// Edición LIMITADA a cabecera (unidad_medida, operarios, sucursal). NUNCA
// toca rel_empaquetado_origen ni la mezcla de colores. Corregir la mezcla
// = eliminar este registro (libera el consumo) y crear uno nuevo.
function editarEmpaquetado()
{
    if (!empty($_SESSION['operario_id'])) {
        responder(false, 'Los operarios no pueden editar registros de empaquetado. Comunícate con el administrador.');
    }
    $conectar = conectar_oll_BD();

    $id           = intval($_POST['id'] ?? 0);
    $sucursalId   = !empty($_POST['sucursal_id']) ? intval($_POST['sucursal_id']) : null;
    $unidadMedida = intval($_POST['unidad_medida'] ?? 0);

    if (!$id) responder(false, 'ID inválido.');
    if (!$sucursalId) responder(false, 'Debes indicar la sucursal.');
    if (!$unidadMedida) responder(false, 'Debes indicar la unidad de medida.');

    // Varios operarios pueden participar en un mismo registro de empaquetado.
    // Llega como JSON: "[3,7,12]" (ids seleccionados en el modal de edición).
    $operariosInput = json_decode($_POST['operarios'] ?? '[]', true);
    if (!is_array($operariosInput) || empty($operariosInput)) {
        responder(false, 'Debes indicar al menos un operario.');
    }
    try {
        $operariosResueltos = resolverOperariosEmpaquetado($conectar, $operariosInput);
    } catch (Throwable $e) {
        responder(false, $e->getMessage());
    }
    $operarioIdPrimario = $operariosResueltos[0]['operario_id']; // legacy: columna operario_id sigue NOT NULL

    $actual = executeQuery($conectar, "SELECT * FROM empaquetado WHERE id = :id AND deleted_at IS NULL", ['id' => $id]);
    if (empty($actual)) responder(false, 'Registro de empaquetado no encontrado o inactivo.');
    if (!empty($actual[0]['pasado_venta'])) {
        responder(false, 'Este registro ya pasó a venta y no se puede editar.');
    }

    if ($unidadMedida != $actual[0]['unidad_medida']) {
        $tieneConsumo = executeQuery(
            $conectar,
            "SELECT id FROM rel_empaquetado_origen WHERE empaquetado_id = :id AND deleted_at IS NULL LIMIT 1",
            ['id' => $id]
        );
        if (!empty($tieneConsumo)) {
            responder(false, 'No puedes cambiar la unidad de medida de un registro con material ya consumido. Elimina este registro y créalo de nuevo con la unidad correcta.');
        }
    }

    $unidad = executeQuery($conectar, "SELECT id FROM unidad_medida WHERE id = :id AND deleted_at IS NULL", ['id' => $unidadMedida]);
    if (empty($unidad)) responder(false, 'La unidad de medida indicada no existe o está inactiva.');

    $suc = executeQuery($conectar, "SELECT id FROM sucursal WHERE id = :id AND delete_at IS NULL", ['id' => $sucursalId]);
    if (empty($suc)) responder(false, 'La sucursal indicada no existe o está inactiva.');

    // Texto legible para el log de auditoría: nombres de operarios antes/después
    // en vez de un solo id como se hacía antes con operario_id.
    $operariosAntesArr = json_decode($actual[0]['js_operarios'] ?? '[]', true) ?: [];
    $operariosAntesTexto = !empty($operariosAntesArr)
        ? implode(', ', array_column($operariosAntesArr, 'nombre_completo'))
        : "operario #{$actual[0]['operario_id']}"; // fallback para registros legacy sin js_operarios
    $operariosDespuesTexto = implode(', ', array_column($operariosResueltos, 'nombre_completo'));

    $cambios = [[
        'campo' => 'Empaquetado (cabecera)',
        'valor_antes' => "unidad #{$actual[0]['unidad_medida']}, operarios: $operariosAntesTexto, sucursal #{$actual[0]['sucursal']}",
        'valor_despues' => "unidad #$unidadMedida, operarios: $operariosDespuesTexto, sucursal #$sucursalId",
    ]];
    $movimiento   = obtenerMovimientoSesion('editar', $cambios);
    $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

    executeNonQuery($conectar, "
        UPDATE empaquetado SET
            unidad_medida = :unidad_medida,
            operario_id   = :operario_id,
            js_operarios  = :js_operarios,
            sucursal      = :sucursal_id,
            update_at     = NOW(),
            js_session    = :js_session,
            js_historial  = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
        WHERE id = :id
    ", [
        'unidad_medida' => $unidadMedida,
        'operario_id'   => $operarioIdPrimario,
        'js_operarios'  => json_encode($operariosResueltos, JSON_UNESCAPED_UNICODE),
        'sucursal_id'   => $sucursalId,
        'js_session'    => $js_session,
        'js_historial'  => $js_historial,
        'id'            => $id,
    ]);

    responder(true, 'Empaquetado actualizado correctamente. La composición de colores no se modifica: para corregirla, elimina este registro y crea uno nuevo.', ['id' => $id]);
}

function eliminarEmpaquetado(int $id)
{
    if (!empty($_SESSION['operario_id'])) {
        responder(false, 'Los operarios no pueden eliminar registros de empaquetado. Comunícate con el administrador.');
    }
    if (!$id) responder(false, 'ID inválido.');
    $conectar = conectar_oll_BD();

    $existe = executeQuery($conectar, "SELECT id, pasado_venta FROM empaquetado WHERE id = :id AND deleted_at IS NULL", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de empaquetado no encontrado o ya inactivo.');
    if (!empty($existe[0]['pasado_venta'])) {
        responder(false, 'Este registro ya pasó a venta y no se puede eliminar.');
    }

    $conectar->beginTransaction();
    try {
        executeNonQuery(
            $conectar,
            "UPDATE rel_empaquetado_origen SET deleted_at = NOW(), update_at = NOW()
             WHERE empaquetado_id = :id AND deleted_at IS NULL",
            ['id' => $id]
        );

        $cambios = [['campo' => 'Estado', 'valor_antes' => 'Activo', 'valor_despues' => 'Inactivo']];
        $movimiento   = obtenerMovimientoSesion('desactivar', $cambios);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        executeNonQuery($conectar, "
            UPDATE empaquetado SET
                deleted_at = NOW(), update_at = NOW(),
                js_session = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id
        ", ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]);

        $conectar->commit();
        responder(true, 'Empaquetado eliminado correctamente. El material vinculado quedó disponible de nuevo.');
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error eliminando empaquetado: " . $e->getMessage());
        responder(false, 'No se pudo eliminar: ' . $e->getMessage());
    }
}

// FIX: antes no restauraba rel_empaquetado_origen ni revalidaba
// disponibilidad — reactivar dejaba el consumo "perdido" (el material no
// se volvía a descontar). Ahora: 1) restaura las líneas de consumo,
// revalidando antes que nadie más haya tomado ese material mientras
// estaba inactivo; 2) si algo ya no alcanza, aborta con mensaje claro.
function reactivarEmpaquetado(int $id)
{
    if (!$id) responder(false, 'ID inválido.');
    $conectar = conectar_oll_BD();

    $existe = executeQuery($conectar, "SELECT id, deleted_at FROM empaquetado WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de empaquetado no encontrado.');
    if (empty($existe[0]['deleted_at'])) responder(false, 'Este registro ya estaba activo.');

    $conectar->beginTransaction();
    try {
        $lineas = executeQuery(
            $conectar,
            "SELECT * FROM rel_empaquetado_origen WHERE empaquetado_id = :id AND deleted_at IS NOT NULL",
            ['id' => $id]
        );

        foreach ($lineas as $linea) {
            if (!empty($linea['ensamblaje_id'])) {
                $fila = executeQuery($conectar, "
                    SELECT e.cantidad_peso_kg - COALESCE((
                        SELECT SUM(cantidad) FROM rel_empaquetado_origen
                        WHERE ensamblaje_id = e.id AND deleted_at IS NULL
                    ), 0) AS disponible
                    FROM ensamblaje e WHERE e.id = :id
                ", ['id' => $linea['ensamblaje_id']]);
                $origenTxt = "ensamblaje #{$linea['ensamblaje_id']}";
            } else {
                $fila = executeQuery($conectar, "
                    SELECT pd.cantidad_producida_kg - COALESCE((
                        SELECT SUM(cantidad) FROM rel_empaquetado_origen
                        WHERE produccion_id = pd.id AND deleted_at IS NULL
                    ), 0) AS disponible
                    FROM produccion pd WHERE pd.id = :id
                ", ['id' => $linea['produccion_id']]);
                $origenTxt = "producción #{$linea['produccion_id']}";
            }
            if (empty($fila) || (float)$fila[0]['disponible'] < (float)$linea['cantidad'] - 0.0001) {
                throw new Exception("No se puede reactivar: ya no queda suficiente disponible en $origenTxt (fue consumido por otro empaquetado mientras este estaba inactivo).");
            }
        }

        executeNonQuery(
            $conectar,
            "UPDATE rel_empaquetado_origen SET deleted_at = NULL, update_at = NOW() WHERE empaquetado_id = :id AND deleted_at IS NOT NULL",
            ['id' => $id]
        );

        $cambios = [['campo' => 'Estado', 'valor_antes' => 'Inactivo', 'valor_despues' => 'Activo']];
        $movimiento   = obtenerMovimientoSesion('reactivar', $cambios);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        executeNonQuery($conectar, "
            UPDATE empaquetado SET
                deleted_at   = NULL,
                update_at    = NOW(),
                js_session   = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id
        ", ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]);

        $conectar->commit();
        responder(true, 'Empaquetado reactivado correctamente.');
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error reactivando empaquetado: " . $e->getMessage());
        responder(false, 'No se pudo reactivar: ' . $e->getMessage());
    }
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
// Unidad de empaquetado configurada para el producto
// (producto.js_configuracion_empaquetado.salida_empaquetado_unidad_medida_id).
// Es la fuente de verdad: la secuencia producción -> ensamblaje -> empaquetado
// ya usa este mismo patrón para sus respectivas "unidades de salida".
// Devuelve también 'equivalencia' (capacidad de la unidad en unidades base),
// usada tanto para convertir cantidad_tota como para validar que un bulto
// no exceda esa capacidad.
function obtenerUnidadEmpaquetadoProducto($conectar, int $productoId): ?array
{
    $rows = executeQuery($conectar, "
        SELECT NULLIF(p.js_configuracion_empaquetado->>'salida_empaquetado_unidad_medida_id','')::bigint AS unidad_id
        FROM producto p WHERE p.id = :id
    ", ['id' => $productoId]);
    if (empty($rows) || empty($rows[0]['unidad_id'])) return null;

    $unidad = executeQuery($conectar, "
        SELECT id, nombre, nombre_corto, unidad_base_id, equivalencia
        FROM unidad_medida WHERE id = :id AND deleted_at IS NULL
    ", ['id' => $rows[0]['unidad_id']]);
    return $unidad[0] ?? null;
}

/**
 * Suma a producto.stock lo empaquetado, expresado en la unidad de venta
 * configurada para ese producto, y registra el movimiento en la misma
 * transacción que crea el empaquetado.
 */
function registrarEntradaStockProducto($conectar, int $productoId, int $empaquetadoId, int $unidadEmpaquetadoId, float $cantidadEmpaquetada): void
{
    $stmt = $conectar->prepare("
        SELECT p.stock, p.unidad_venta_id, p.cant_equivale, p.unidad_equivale_id,
               ue.equivalencia AS equivalencia_unidad_equivale,
               ue.unidad_base_id AS base_unidad_equivale,
               uemp.equivalencia AS equivalencia_unidad_empaquetado,
               uemp.unidad_base_id AS base_unidad_empaquetado
        FROM producto p
        JOIN unidad_medida uemp ON uemp.id = :unidad_empaquetado_id
        LEFT JOIN unidad_medida ue ON ue.id = p.unidad_equivale_id
        WHERE p.id = :producto_id AND p.activo IS TRUE
        FOR UPDATE OF p
    ");
    $stmt->execute([
        'unidad_empaquetado_id' => $unidadEmpaquetadoId,
        'producto_id' => $productoId,
    ]);
    $producto = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$producto) throw new RuntimeException('No se pudo resolver el producto o la unidad del empaquetado.');

    $cantEquivale = (float)($producto['cant_equivale'] ?? 0);
    $equivalenciaEquivale = (float)($producto['equivalencia_unidad_equivale'] ?? 0);
    $equivalenciaEmpaquetado = (float)($producto['equivalencia_unidad_empaquetado'] ?? 0);
    if ((int)$producto['unidad_venta_id'] <= 0 || (int)$producto['unidad_equivale_id'] <= 0
        || $cantEquivale <= 0 || $equivalenciaEquivale <= 0 || $equivalenciaEmpaquetado <= 0) {
        throw new RuntimeException('Configura la unidad de venta y su equivalencia antes de registrar empaquetado.');
    }

    
    /*
    $baseEmpaquetado = $producto['base_unidad_empaquetado'] !== null ? (int)$producto['base_unidad_empaquetado'] : null;
    $baseEquivale = $producto['base_unidad_equivale'] !== null ? (int)$producto['base_unidad_equivale'] : null;
    if ($unidadEmpaquetadoId !== (int)$producto['unidad_equivale_id']
        && ($baseEmpaquetado === null || $baseEquivale === null || $baseEmpaquetado !== $baseEquivale)) {
        throw new RuntimeException('La unidad de empaquetado y la unidad equivalente del producto no comparten una unidad base compatible.');
    }
    */
    

    $capacidadUnidadVenta = $cantEquivale * $equivalenciaEquivale;
    $cantidadStock = round($cantidadEmpaquetada * $equivalenciaEmpaquetado / $capacidadUnidadVenta, 2);
    if ($cantidadStock <= 0) throw new RuntimeException('La cantidad empaquetada es menor a la precisión admitida para el stock (0.01 unidad de venta).');

    $stockAnterior = round((float)($producto['stock'] ?? 0), 2);
    $stockPosterior = round($stockAnterior + $cantidadStock, 2);
    $actualizar = $conectar->prepare("UPDATE producto SET stock = :stock, updated_at = NOW() WHERE id = :id");
    $actualizar->execute(['stock' => $stockPosterior, 'id' => $productoId]);

    $movimiento = $conectar->prepare("
        INSERT INTO movimiento_inventario
            (producto_id, empaquetado_id, fecha, tipo, es_traslado, cantidad, cantidad_anterior, cantidad_posterior, created_at)
        VALUES
            (:producto_id, :empaquetado_id, CURRENT_DATE, 'ENTRADA', FALSE, :cantidad, :anterior, :posterior, NOW())
    ");
    $movimiento->execute([
        'producto_id' => $productoId,
        'empaquetado_id' => $empaquetadoId,
        'cantidad' => $cantidadStock,
        'anterior' => $stockAnterior,
        'posterior' => $stockPosterior,
    ]);
}

// Reglas de empaquetado configuradas por producto (ver clssProductos.php ->
// guardarConfigProducto()). Viven en el mismo js_configuracion_empaquetado.
function obtenerReglasEmpaquetadoProducto($conectar, int $productoId): array
{
    $rows = executeQuery($conectar, "
        SELECT js_configuracion_empaquetado, peso_unitario_g
        FROM producto WHERE id = :id
    ", ['id' => $productoId]);

    $cfg = !empty($rows[0]['js_configuracion_empaquetado'])
        ? json_decode($rows[0]['js_configuracion_empaquetado'], true)
        : [];

    $unidadMinimaId = !empty($cfg['unidad_minima_desglose_id']) ? intval($cfg['unidad_minima_desglose_id']) : null;
    $equivalenciaMinima = null;
    if ($unidadMinimaId) {
        $um = executeQuery($conectar, "SELECT equivalencia FROM unidad_medida WHERE id = :id AND deleted_at IS NULL", ['id' => $unidadMinimaId]);
        $equivalenciaMinima = !empty($um[0]['equivalencia']) ? floatval($um[0]['equivalencia']) : null;
    }

    return [
        'modo_distribucion_color'             => $cfg['modo_distribucion_color'] ?? 'libre',
        'granularidad_color'                  => intval($cfg['granularidad_color'] ?? 1),
        'conversion_peso_a_unidad'             => !empty($cfg['conversion_peso_a_unidad']),
        'unidades_por_bolsa'                   => max(1, intval($cfg['unidades_por_bolsa'] ?? 144)),
        'bolsas_por_paquete'                   => max(1, intval($cfg['bolsas_por_paquete'] ?? 24)),
        'requiere_maquina_empaquetado'          => !empty($cfg['requiere_maquina_empaquetado']),
        'peso_unitario_g'                     => !empty($rows[0]['peso_unitario_g']) ? floatval($rows[0]['peso_unitario_g']) : null,
        'unidad_minima_desglose_id'            => $unidadMinimaId,
        'unidad_minima_desglose_equivalencia'  => $equivalenciaMinima,
    ];
}

function buscarMaquinasEmpaquetado(): void
{
    $conectar = conectar_oll_BD();
    $maquinas = executeQuery($conectar, "
        SELECT id, nombre, alias
        FROM maquina
        WHERE deleted_at IS NULL
        ORDER BY nombre
    ");
    responder(true, 'OK', ['maquinas' => $maquinas]);
}
