<?php

/**
 * controllers/clssEnsamblaje.php
 * Controlador del módulo de Ensamblaje
 *
 * Tablas reales:
 *   ensamblaje (id, producto_id -> producto, operario_ortorgado -> operario,
 *               js_derivados_utilizados, js_moldes_utilizados,
 *               js_producto_emsamblado [a qué producto complementa ESTE
 *               ensamblaje, una vez marcado con COMPLEMENTAR],
 *               ensamblaje_id_referido [NUEVO 2026-07-25 v2: referencia
 *               "suave" a ensamblaje.id, SIN FK, mismo criterio que
 *               molde_produccion_id. Se llena cuando ESTE ensamblaje (ya
 *               marcado como complemento de algún producto) es TOMADO/
 *               vinculado dentro de otro armado. NULL = libre/disponible],
 *               inicio, fin, cantidad_peso_kg,
 *               js_usuario, js_historial, created_at, update_at, deleted_at)
 *   rel_ensamblaje_producto (id, ensamblaje_id -> ensamblaje,
 *               molde_produccion_id [referencia "suave" a produccion.id, SIN FK],
 *               js_query_consulta_produccion [snapshot jsonb de la fila de
 *               produccion al momento de vincularla],
 *               derivado_id -> material.id [ver nota abajo],
 *               created_at, update_at, deleted_at)
 *
 * REESCRITO (2026-07-25 v2): módulo "Complemento", esquema simplificado.
 * Confirmado por el usuario que la ocupación de un ensamblaje-complemento
 * ya NO se registra como una fila más en rel_ensamblaje_producto. En vez de
 * eso se usa una sola columna en la propia tabla ensamblaje:
 *
 *   ensamblaje.ensamblaje_id_referido (bigint, NULL por defecto)
 *
 * Semántica: en la fila del ensamblaje-complemento (el que YA fue marcado
 * con js_producto_emsamblado), ensamblaje_id_referido = NULL significa
 * "disponible para usarse"; si tiene un valor, significa "ya fue tomado
 * por el ensamblaje con ese id como una de sus líneas".
 *
 *   - Disponibles para complementar a un producto X:
 *       fin IS NOT NULL
 *       AND deleted_at IS NULL
 *       AND (js_producto_emsamblado->>'producto_id')::bigint = X
 *       AND ensamblaje_id_referido IS NULL
 *   - Vincular uno (guardarEnsamblaje, tipo 'complemento'): UPDATE atómico
 *       UPDATE ensamblaje SET ensamblaje_id_referido = :padre
 *       WHERE id = :complementoId AND ensamblaje_id_referido IS NULL
 *     Si rowCount() = 0, alguien más lo tomó primero -> error.
 *   - Liberar uno (se quita del ticket en edición, o se desactiva el
 *     ensamblaje padre): UPDATE ensamblaje SET ensamblaje_id_referido = NULL
 *     WHERE id = :complementoId.
 *   - Resumen de complementos usados por un ensamblaje X (antes vivía en
 *     una columna js_complementos_utilizados que NO existe en la tabla):
 *     se calcula al vuelo con una subquery en listarEnsamblajes() /
 *     obtenerEnsamblaje() sobre `ensamblaje WHERE ensamblaje_id_referido = X`.
 *     No hay columna de cache que mantener sincronizada para esto.
 *
 * Con este esquema, rel_ensamblaje_producto.ensamblaje_complemento_id y
 * js_query_consulta_complemento YA NO SE USAN (no hace falta agregarlas).
 * Cada línea de detalle sigue siendo de UN solo tipo: 'produccion',
 * 'derivado' o 'complemento'. Las dos primeras siguen viviendo en
 * rel_ensamblaje_producto; la de tipo 'complemento' NO genera fila ahí,
 * solo mueve ensamblaje.ensamblaje_id_referido.
 *
 * LIMPIEZA (2026-07-25 v3): se retiró por completo el tipo 'insumo' que
 * había quedado de un intento anterior (permitía vincular directo un
 * ensamblaje terminado SIN pasar por COMPLEMENTAR). Confirmado por el
 * usuario: solo existen tres tipos de línea -> 'produccion', 'derivado' y
 * 'complemento'. Todo ensamblaje-complemento SIEMPRE debe pasar primero
 * por la acción COMPLEMENTAR (que llena js_producto_emsamblado) antes de
 * poder vincularse dentro de otro armado.
 *
 * CORREGIDO (2026-07-24, confirmado por el usuario): los "derivados" del
 * módulo de ensamblaje NO viven en una tabla `derivado` aparte. El
 * verdadero derivado es una fila de la tabla `material` con
 * material.derivado = TRUE (columna que ya existe en el módulo de Materia
 * Prima, ver clssMaterial.php). rel_ensamblaje_producto.derivado_id sigue
 * llamándose igual por compatibilidad con datos existentes, pero ahora
 * apunta a material.id, no a una tabla "derivado".
 *
 * NUEVO (2026-07-24): `material.js_producto` (jsonb, patrón similar a
 * molde.js_producto) lista los productos FINALES que consumen ese material
 * derivado como insumo. buscarDerivados() lo usa para FILTRAR los
 * derivados relevantes al producto que se está ensamblando cuando se pasa
 * producto_id.
 *
 * SUPUESTO SIN CONFIRMAR (heredado, no tocado en esta pasada): no tengo la
 * definición real de `view_ensamblaje_detalle`. Este controlador ya NO
 * depende de ninguna vista: todo se resuelve con SELECT directos sobre
 * ensamblaje / rel_ensamblaje_producto / produccion / material / producto.
 *
 * IMPORTANTE (heredado): `molde` sigue sin tener columna producto_id
 * (molde -> producto es MANY-TO-MANY vía `molde.js_producto`). El
 * producto_id de un avance de producción concreto se resuelve directo con
 * `split_part(produccion.unico_molde_producto, '-', 2)::bigint`.
 *
 * MODELO:
 *   Cada fila de `ensamblaje` es un armado de un `producto` final. Ese
 *   armado consume, línea por línea, uno de tres tipos: un AVANCE DE
 *   PRODUCCIÓN finalizado (molde_produccion_id -> produccion.id, vía
 *   rel_ensamblaje_producto), un DERIVADO preexistente (derivado_id ->
 *   material.id con material.derivado = TRUE, vía rel_ensamblaje_producto),
 *   o un ENSAMBLAJE-COMPLEMENTO ya finalizado y marcado con COMPLEMENTAR
 *   (se refleja directo en ensamblaje.ensamblaje_id_referido, SIN fila en
 *   rel_ensamblaje_producto).
 *
 * REGLA DE CONSUMO:
 *   Una producción o pasada puede alimentar varios armados: cada fila activa
 *   registra la cantidad realmente usada y la disponibilidad se calcula
 *   restando esos consumos de la cantidad original. Los ensamblajes no pueden
 *   consumir más que el saldo disponible. Un mismo ensamblaje-complemento solo puede
 *   estar tomado por UN ensamblaje a la vez (ensamblaje_id_referido IS NULL
 *   como condición del UPDATE atómico).
 *
 * REGLA DE PRODUCTO ÚNICO POR ARMADO:
 *   Un ensamblaje se arma para UN solo producto+color a la vez (columna
 *   `producto_id` en `ensamblaje`). El frontend se encarga del filtro
 *   visual; este controlador no lo re-valida porque `producto_id` ya viene
 *   fijo desde el formulario.
 *
 * EDICIÓN (diff-based, NO borrar-y-reinsertar):
 *   Se compara el detalle activo actual (producciones/derivados desde
 *   rel_ensamblaje_producto + complementos desde ensamblaje.ensamblaje_id_referido)
 *   contra el nuevo: las líneas que se mantienen no se tocan, las que ya no
 *   están se liberan (soft-delete para producción/derivado, o
 *   ensamblaje_id_referido = NULL para complemento), las nuevas se insertan/vinculan.
 *
 * PERMISOS ADMIN vs OPERARIO (NUEVO 2026-09-04):
 *   Un ensamblaje con enviado_empaquetado = TRUE ya no puede editarse ni
 *   desactivarse... PERO solo desde la tablet de operario. Confirmado por
 *   el usuario: el admin (panel de escritorio) SÍ debe conservar la
 *   posibilidad de editar o eliminar un ensamblaje aunque ya esté en
 *   Empaquetado, para poder corregir errores. El operario, en cambio,
 *   solo puede registrar (crear) y ver sus propios ensamblajes: una vez
 *   que un armado pasó a Empaquetado, la tablet lo muestra en modo
 *   solo-lectura (ver ensamblaje.php de la tablet, soloLecturaEns) y
 *   ahora el backend también lo bloquea si de todos modos llega la
 *   petición. La detección de "sesión de operario" usa el mismo criterio
 *   que loginoperarios.php / clssAuthOperario.php: presencia de
 *   $_SESSION['operario_id']. El panel de admin nunca setea esa variable
 *   de sesión, así que para él esImplica esOperarioSesion() = false y las
 *   validaciones de enviado_empaquetado simplemente no aplican.
 *
 * Este controlador NO crea/edita producto, operario, material ni produccion
 * (cada uno tiene su propio CRUD); aquí solo se listan/consultan para elegir
 * contra qué se arma el ensamblaje.
 *
 * bd.php y executeQuery.php viven en esta misma carpeta (controllers/).
 */

ob_start();

require_once __DIR__ . '/bd.php';
require_once __DIR__ . '/featureFlags.php';
require_once __DIR__ . '/executeQuery.php';
require_once __DIR__ . '/auditoria.php';
require_once __DIR__ . '/clssVerificarSession.php';
require_once __DIR__ . '/pushHelper.php';

iniciarSesionSegura();

if (isset($_POST["accion"])) {
    try {
        controladorEnsamblaje($_POST["accion"]);
    } catch (PDOException $e) {
        error_log("Error de base de datos en clssEnsamblaje.php: " . $e->getMessage());
        responder(false, 'Error de base de datos: ' . $e->getMessage());
    } catch (Throwable $e) {
        error_log("Error inesperado en clssEnsamblaje.php: " . $e->getMessage());
        responder(false, 'Error inesperado en el servidor: ' . $e->getMessage());
    }
}

function controladorEnsamblaje(string $accion): void
{
    $accionesLectura = [
        'LISTARENSAMBLAJES',
        'OBTENERENSAMBLAJE',
        'BUSCARPRODUCTOS',
        'BUSCAROPERARIOS',
        'BUSCARDERIVADOS',
        'BUSCARCOMPLEMENTOS',
        'BUSCARPRODUCTOSPARACOMPLEMENTAR',
        'BUSCARPRODUCCIONESDISPONIBLES',
        'BUSCARPRODUCTOSDISPONIBLESENSAMBLAJE',
        'BUSCARPRODUCTOSCONFIGURADOSENSAMBLAJE',
        'BUSCARCOLORESENSAMBLAJE',
        'BUSCARMAQUINASENSAMBLAJE',
        'OBTENERDATOSPRODUCCIONPARAENSAMBLAJE',
        'BUSCARUNIDADESAVANCEENSAMBLAJE',
        'BUSCARCOMPONENTESAVANCEENSAMBLAJE',
    ];

    $accionesOperacion = [
        'GUARDARENSAMBLAJE',
        'INICIARENSAMBLAJE',
        'FINALIZARENSAMBLAJE',
        'REGISTRARAVANCEENSAMBLAJE',
        'REGISTRARUNIDADESTERMINADASENSAMBLAJE',
        'PASARAEMPAQUETADO',
        'COMPLEMENTAR',
        'ENVIARCOMPONENTEEXTERNO',
        'SELECCIONARRUTACOMPONENTELOCAL',
    ];

    $accionesSoloAdmin = [
        'ELIMINARENSAMBLAJE',
        'REACTIVARENSAMBLAJE',
    ];

    // La tablet autentica operarios con operario_id, no con usuario_id.
    // Conserva ese flujo, pero no les permite desactivar ni reactivar registros.
    if (esOperarioSesion()) {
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

    // Libera el bloqueo de sesión antes de las consultas y operaciones. Las
    // sesiones concurrentes de las vistas de etapas no deben quedar esperando
    // mientras una consulta a la base de datos termina.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    switch ($accion) {
        case 'LISTARENSAMBLAJES':
            listarEnsamblajes();
            break;
        case 'OBTENERENSAMBLAJE':
            obtenerEnsamblaje(intval($_POST['id'] ?? 0));
            break;
        case 'GUARDARENSAMBLAJE':
            guardarEnsamblaje();
            break;
        //case 'FUSIONARENSAMBLAJE':
          //  fusionarEnsamblaje();
            //break;
        case 'ELIMINARENSAMBLAJE':
            eliminarEnsamblaje();
            break;
        case 'REACTIVARENSAMBLAJE':
            reactivarEnsamblaje();
            break;
        case 'INICIARENSAMBLAJE':
            iniciarEnsamblaje(intval($_POST['id'] ?? 0));
            break;
        case 'FINALIZARENSAMBLAJE':
            finalizarEnsamblaje(intval($_POST['id'] ?? 0));
            break;
        case 'REGISTRARAVANCEENSAMBLAJE':
            registrarAvanceEnsamblaje(intval($_POST['id'] ?? 0));
            break;
        case 'REGISTRARUNIDADESTERMINADASENSAMBLAJE':
            registrarUnidadesTerminadasEnsamblaje(intval($_POST['id'] ?? 0));
            break;
        case 'BUSCARUNIDADESAVANCEENSAMBLAJE':
            buscarUnidadesAvanceEnsamblaje(intval($_POST['id'] ?? 0));
            break;
        case 'BUSCARCOMPONENTESAVANCEENSAMBLAJE':
            buscarComponentesAvanceEnsamblaje(intval($_POST['id'] ?? 0));
            break;
        case 'PASARAEMPAQUETADO':
            pasarAEmpaquetado(intval($_POST['id'] ?? 0));
            break;
        case 'COMPLEMENTAR':
            marcarComplemento();
            break;
        case 'ENVIARCOMPONENTEEXTERNO':
            enviarComponenteEnsambladoAlExterior();
            break;
        case 'SELECCIONARRUTACOMPONENTELOCAL':
            seleccionarComponenteEnsambladoLocal();
            break;
        case 'BUSCARPRODUCTOS':
            buscarProductos();
            break;
        case 'BUSCAROPERARIOS':
            buscarOperarios();
            break;
        case 'BUSCARDERIVADOS':
            buscarDerivados();
            break;
        case 'BUSCARCOMPLEMENTOS':
            buscarComplementos();
            break;
        case 'BUSCARPRODUCTOSPARACOMPLEMENTAR':
            buscarProductosParaComplementar();
            break;
        case 'BUSCARPRODUCCIONESDISPONIBLES':
            buscarProduccionesDisponibles();
            break;
        case 'BUSCARPRODUCTOSDISPONIBLESENSAMBLAJE':
            buscarProductosDisponiblesEnsamblaje();
            break;
        case 'BUSCARPRODUCTOSCONFIGURADOSENSAMBLAJE':
            buscarProductosConfiguradosEnsamblaje();
            break;
        case 'BUSCARCOLORESENSAMBLAJE':
            buscarColoresEnsamblaje();
            break;
        case 'BUSCARMAQUINASENSAMBLAJE':
            buscarMaquinasEnsamblaje();
            break;
        case 'OBTENERDATOSPRODUCCIONPARAENSAMBLAJE':
            obtenerDatosProduccionParaEnsamblaje(intval($_POST['produccion_id'] ?? 0));
            break;
        default:
            responder(false, 'Acción no reconocida: ' . htmlspecialchars($accion));
    }
}

// =============================================================================
// PERMISOS: admin (panel de escritorio) vs operario (tablet)
// =============================================================================

/**
 * true si la petición viene de una sesión de operario (tablet), es decir,
 * pasó por loginoperarios.php / clssAuthOperario.php y tiene
 * $_SESSION['operario_id'] seteado. El panel de admin nunca setea esa
 * variable, así que para admin esto siempre es false.
 *
 * Se usa para las restricciones de "no editar/eliminar si ya está en
 * Empaquetado": esa restricción es solo para la tablet. El admin conserva
 * la posibilidad de corregir errores editando o eliminando un ensamblaje
 * aunque ya haya sido enviado a Empaquetado.
 */
function esOperarioSesion(): bool
{
    return !empty($_SESSION['operario_id']);
}

function esAdministradorSesionEnsamblaje(): bool
{
    return !esOperarioSesion() && usuarioTieneRol(exigirSesion(), 'administrador');
}

/** Busca el registro de envío externo correspondiente a una pasada. */
function obtenerEnvioExternoProduccion($conectar, int $produccionId, ?int $pasada): ?array
{
    if ($produccionId <= 0 || !$pasada) return null;
    $filas = executeQuery($conectar,
        "SELECT js_realizado_por_fuera FROM produccion WHERE id = :id",
        ['id' => $produccionId]
    );
    $envios = json_decode($filas[0]['js_realizado_por_fuera'] ?? '[]', true);
    if (!is_array($envios)) return null;
    foreach ($envios as $envio) {
        if ((int)($envio['pasada'] ?? 0) === $pasada && strtolower((string)($envio['destino'] ?? '')) === 'externo') {
            // Después del retorno, un sobrante vuelve a ser material local.
            if (!empty($envio['recepcion'])) return null;
            return $envio;
        }
    }
    return null;
}

function verificarPropiedadEnsamblaje($conectar, int $ensamblajeId): array
{
    if (!esOperarioSesion()) return [];
    $filas = executeQuery($conectar,
        "SELECT operario_ortorgado, js_operarios, fin, deleted_at, enviado_empaquetado
         FROM ensamblaje WHERE id = :id",
        ['id' => $ensamblajeId]
    );
    if (empty($filas)) responder(false, 'Registro de ensamblaje no encontrado.');
    $fila = $filas[0];
    $participantes = json_decode($fila['js_operarios'] ?? '[]', true) ?: [];
    $ids = array_map(static fn($op) => (int)($op['operario_id'] ?? 0), $participantes);
    if ((int)($fila['operario_ortorgado'] ?? 0) !== (int)$_SESSION['operario_id']
        && !in_array((int)$_SESSION['operario_id'], $ids, true)) {
        responder(false, 'No puedes modificar un ensamblaje en el que no participaste.');
    }
    return $fila;
}

// =============================================================================
// LISTADOS AUXILIARES (para los <select> / cards del modal)
// =============================================================================

function buscarProductos()
{
    $conectar = conectar_oll_BD();
    $texto = trim($_POST['texto'] ?? '');

    $where  = ["activo = true"];
    $params = [];
    if ($texto !== '') {
        $where[] = "(LOWER(codigo) LIKE LOWER(:texto) OR LOWER(descripcion) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }

    $sql = "SELECT id, codigo, descripcion, peso_unitario_g FROM producto
            WHERE " . implode(' AND ', $where) . " ORDER BY descripcion LIMIT 100";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['productos' => $result]);
}

function buscarProductosConfiguradosEnsamblaje(): void
{
    $conectar = conectar_oll_BD();
    $result = executeQuery($conectar, "
        SELECT DISTINCT p.id AS producto_id, p.codigo, p.descripcion,
            CASE WHEN p.js_configuracion_empaquetado->>'requiere_maquina_ensamblaje' = 'true' THEN 1 ELSE 0 END AS requiere_maquina_ensamblaje,
            CASE WHEN COALESCE((p.js_configuracion_empaquetado->>'permitir_colores_mixtos_ensamblaje')::boolean, FALSE) THEN 1 ELSE 0 END AS permitir_colores_mixtos_ensamblaje
        FROM producto p
        LEFT JOIN LATERAL jsonb_array_elements(COALESCE(p.js_configuracion, '[]'::jsonb)) cfg(item) ON TRUE
        LEFT JOIN molde m ON m.id = NULLIF(cfg.item->>'molde_id', '')::bigint
        WHERE p.activo = TRUE AND (
            (m.id IS NOT NULL AND m.deleted_at IS NULL
             AND LOWER(TRIM(COALESCE(cfg.item->>'necesita_ensamblaje', 'sí'))) <> 'no')
            OR (
                cardinality(COALESCE(p.js_configuracion_armado, ARRAY[]::jsonb[])) > 0
                AND NOT EXISTS (
                    SELECT 1
                    FROM jsonb_array_elements(COALESCE(p.js_configuracion, '[]'::jsonb)) cfg_directo(item)
                    WHERE LOWER(TRIM(COALESCE(cfg_directo.item->>'necesita_ensamblaje', ''))) = 'no'
                )
            )
        )
        ORDER BY p.descripcion
    ");
    responder(true, 'OK', ['productos' => $result]);
}

function buscarColoresEnsamblaje(): void
{
    $conectar = conectar_oll_BD();
    $result = executeQuery($conectar, "SELECT id, nombre, rgb FROM color WHERE deleted_at IS NULL ORDER BY nombre");
    responder(true, 'OK', ['colores' => $result]);
}

function buscarMaquinasEnsamblaje(): void
{
    $conectar = conectar_oll_BD();
    $result = executeQuery($conectar, "SELECT id, nombre, alias FROM maquina WHERE deleted_at IS NULL ORDER BY nombre");
    responder(true, 'OK', ['maquinas' => $result]);
}

// Combinaciones producto+color con avances ya enviados a ensamblaje y aún
// libres. El <select> del modal usa como value "producto_id_color_id".
function buscarProductosDisponiblesEnsamblaje()
{
    $conectar = conectar_oll_BD();
    $texto = trim($_POST['texto'] ?? '');
    $incluirEnsamblajeId = intval($_POST['incluir_ensamblaje_id'] ?? 0);

    $condicionLibre = "NOT EXISTS (
        SELECT 1
        FROM rel_ensamblaje_producto rep
        LEFT JOIN ensamblaje er ON er.id = rep.ensamblaje_id
        WHERE rep.molde_produccion_id = t1.id
          AND rep.deleted_at IS NULL
          AND COALESCE(er.proveniente, '') <> 'prod2_pendiente'
    )";
    if ($incluirEnsamblajeId > 0) {
        $condicionLibre = "(" . $condicionLibre . " OR EXISTS (
            SELECT 1 FROM rel_ensamblaje_producto rep2
            WHERE rep2.molde_produccion_id = t1.id AND rep2.deleted_at IS NULL
              AND rep2.ensamblaje_id = :incluir_ensamblaje_id
        ))";
    }

    $where = [
        "(t1.enviado_ensamblaje = TRUE OR t1.pases_finalizados = TRUE
          OR jsonb_array_length(COALESCE(t1.js_cantidades_salientes, '[]'::jsonb)) > 0 OR EXISTS (
            SELECT 1 FROM rel_ensamblaje_producto rep_p
            JOIN ensamblaje ep ON ep.id = rep_p.ensamblaje_id
            WHERE rep_p.molde_produccion_id = t1.id
              AND rep_p.deleted_at IS NULL
              AND ep.deleted_at IS NULL
              AND ep.proveniente = 'prod2_pendiente'
        ))",
        "t1.deleted_at IS NULL",
        "(t1.fecha_hora_fin IS NOT NULL OR EXISTS (
            SELECT 1 FROM rel_ensamblaje_producto rep_p
            JOIN ensamblaje ep ON ep.id = rep_p.ensamblaje_id
            WHERE rep_p.molde_produccion_id = t1.id
              AND rep_p.deleted_at IS NULL
              AND ep.deleted_at IS NULL
              AND ep.proveniente = 'prod2_pendiente'
        ))",
        // NUEVO: solo moldes que SÍ necesitan pasar por Ensamblaje. Si el
        // avance no tiene foto de configuración guardada (viejo) ni molde
        // configurado, se asume 'sí' por compatibilidad (comportamiento
        // previo a que existiera esta bandera).
        "(receta.item IS NOT NULL OR COALESCE(cfg.item->>'necesita_ensamblaje', 'sí') <> 'no')",
        "(x.item IS NOT NULL OR receta.item IS NOT NULL)",
        $condicionLibre,
    ];
    $params = [];
    if ($incluirEnsamblajeId > 0) $params['incluir_ensamblaje_id'] = $incluirEnsamblajeId;
    if ($texto !== '') {
        $where[] = "LOWER(UPPER(CONCAT(t4.descripcion, ' (', t3.nombre, ')'))) LIKE LOWER(:texto)";
        $params['texto'] = "%$texto%";
    }

    $sql = "SELECT DISTINCT
                t4.id AS producto_id,
                t1.color_id,
                UPPER(CONCAT(t4.descripcion, ' (', t3.nombre, ')')) AS productoformato,
                COUNT(*) OVER (PARTITION BY t4.id, t1.color_id) AS disponibles
            FROM produccion t1
            LEFT JOIN molde t2 ON t2.id = t1.molde_id
            LEFT JOIN color t3 ON t3.id = t1.color_id
            CROSS JOIN LATERAL jsonb_array_elements(COALESCE(t2.js_producto, '[]'::jsonb)) assoc
            INNER JOIN producto t4 ON t4.id = (assoc->>'producto_id')::bigint
            LEFT JOIN LATERAL jsonb_array_elements(t4.js_configuracion) AS x(item)
                ON (x.item->>'molde_id')::bigint = t2.id
            LEFT JOIN LATERAL (SELECT CASE
                WHEN split_part(t1.unico_molde_producto, '-', 2) = t4.id::text THEN COALESCE(t1.js_configuracion_moment, x.item)
                ELSE x.item END AS item) cfg ON true
            WHERE " . implode(' AND ', $where) . "
            ORDER BY productoformato
            LIMIT 200";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['productos' => $result]);
}
function buscarOperarios()
{
    $conectar = conectar_oll_BD();
    $texto = trim($_POST['texto'] ?? '');

    $where = [
        "o.activo = true",
        "EXISTS (
            SELECT 1 FROM jsonb_array_elements(COALESCE(o.js_etapas_relacionadas, '[]'::jsonb)) AS et
            WHERE et->>'nombre' ILIKE '%ENSAMBLA%'
        )"
    ];
    $params = [];
    if ($texto !== '') {
        $where[] = "LOWER(o.nombre_completo) LIKE LOWER(:texto)";
        $params['texto'] = "%$texto%";
    }

    $sql = "SELECT o.id, o.nombre_completo, c.nombre AS cargo
            FROM operario o
            LEFT JOIN cargo c ON c.id = o.cargo_id
            WHERE " . implode(' AND ', $where) . " ORDER BY o.nombre_completo";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['operario' => $result]);
}
// Los derivados reales son filas de `material` con derivado = TRUE.
// Si se pasa producto_id, se FILTRA de verdad usando material.js_producto
// vía jsonb_array_elements + INNER JOIN LATERAL. Sin producto_id, se listan
// todos los derivados activos.
function buscarDerivados()
{
    $conectar   = conectar_oll_BD();
    $texto      = trim($_POST['texto'] ?? '');
    $productoId = intval($_POST['producto_id'] ?? 0);

    $where  = ["m.derivado = TRUE", "m.deleted_at IS NULL"];
    $params = [];
    if ($texto !== '') {
        $where[] = "LOWER(m.nombre) LIKE LOWER(:texto)";
        $params['texto'] = "%$texto%";
    }

    $joinProducto = "";
    if ($productoId > 0) {
        $joinProducto = "INNER JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) elem
                          ON (elem->>'producto_id')::bigint = :producto_id_filtro";
        $params['producto_id_filtro'] = $productoId;
    }

    $sql = "SELECT DISTINCT
               m.id, m.nombre, m.js_producto,
               m.stock_actual, u.nombre_corto AS unidad_corto
        FROM material m
        LEFT JOIN unidad_medida u ON u.id = m.unidad_medida_id
        $joinProducto
        WHERE " . implode(' AND ', $where) . "
        ORDER BY m.nombre
        LIMIT 100";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['derivados' => $result]);
}

// Ensamblajes finalizados de Primera Categoría, mismo color y aún libres.
// Se ofrecen directamente al elegir producto/color; no requieren marcarlos antes.
function buscarComplementos()
{
    $conectar   = conectar_oll_BD();
    $texto      = trim($_POST['texto'] ?? '');
    $productoId = intval($_POST['producto_id'] ?? 0);
    $colorId    = intval($_POST['color_id'] ?? 0) ?: null;
    $excluirId  = intval($_POST['excluir_id'] ?? 0);
    $destino = strtolower(trim((string)($_POST['destino_ensamblaje'] ?? 'local')));
    $soloHabilitaciones = filter_var($_POST['solo_habilitaciones'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $paraHabilitacionGancho = filter_var($_POST['para_habilitacion_gancho'] ?? false, FILTER_VALIDATE_BOOLEAN);
    if (!in_array($destino, ['local', 'externo'], true)) $destino = 'local';
    if ($destino === 'externo' && !esAdministradorSesionEnsamblaje()) {
        responder(false, 'Solo un administrador puede seleccionar componentes enviados al exterior.');
    }
    if ($productoId <= 0) {
        responder(true, 'OK', ['complementos' => []]);
    }

    $cantidadBaseComplementoSql = "CASE
        WHEN e.proveniente = 'habilitacion_gancho' AND e.fin IS NULL THEN (
            SELECT COALESCE(SUM(NULLIF(avance->>'cantidad_salida', '')::numeric), 0)
            FROM unnest(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS habilitacion_avances(avance)
            WHERE avance->>'tipo' = 'habilitacion'
              AND UPPER(COALESCE(avance->>'unidad_salida_codigo', 'KG')) IN ('KG','KGS','KILOGRAMO','KILOGRAMOS')
        )
        ELSE COALESCE(e.cantidad_peso_kg, 0)
    END";
    $consumosComplementoSql = "COALESCE((SELECT SUM(NULLIF(ev->>'cantidad', '')::numeric)
        FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev
        JOIN ensamblaje eus ON eus.id = NULLIF(ev->>'ensamblaje_id', '')::bigint
        WHERE ev->>'tipo' = 'consumo_complemento'
          AND COALESCE(ev->>'anulado','false') <> 'true' AND eus.deleted_at IS NULL), 0)";
    $stockComplementoSql = "GREATEST(0, ($cantidadBaseComplementoSql) - ($consumosComplementoSql)
        - COALESCE((SELECT SUM(NULLIF(ev_m->>'cantidad', '')::numeric)
            FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_m
            WHERE ev_m->>'tipo' = 'merma_componente_externo'
              AND COALESCE(ev_m->>'anulado','false') <> 'true'), 0))";
    $where = [
        "e.deleted_at IS NULL",
        "e.ensamblaje_id_referido IS NULL",
        "$stockComplementoSql > 0",
        "LOWER(COALESCE(cm.nombre, '')) LIKE '%primera%'",
    ];
    $where[] = $soloHabilitaciones
        ? "(e.fin IS NOT NULL OR (e.proveniente = 'habilitacion_gancho' AND EXISTS (
            SELECT 1 FROM unnest(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS habilitacion_avances(av)
            WHERE av->>'tipo' = 'habilitacion' AND UPPER(COALESCE(av->>'unidad_salida_codigo', 'KG')) IN ('KG','KGS','KILOGRAMO','KILOGRAMOS')
        )))"
        : "e.fin IS NOT NULL";
    if ($paraHabilitacionGancho) {
        // Fuente de la habilitación: Pinza Palanita completa de Primera.
        // La regla genérica de multi-molde no reconoce la receta propia de PI,
        // que se completa con el molde Gancho Pinza y el derivado Click de Gancho.
        $pinzaCompleta = "(" . sqlEsMultiMoldeCompleto('e', 'p') . " OR (
            EXISTS (
                SELECT 1 FROM rel_ensamblaje_producto rep_pi
                JOIN produccion pd_pi ON pd_pi.id = rep_pi.molde_produccion_id
                JOIN molde m_pi ON m_pi.id = pd_pi.molde_id
                WHERE rep_pi.ensamblaje_id = e.id
                  AND rep_pi.deleted_at IS NULL
                  AND pd_pi.deleted_at IS NULL
                  AND LOWER(COALESCE(m_pi.nombre, '')) LIKE '%gancho pinza%'
            )
            AND EXISTS (
                SELECT 1 FROM rel_ensamblaje_producto rep_click
                JOIN material click ON click.id = rep_click.derivado_id
                WHERE rep_click.ensamblaje_id = e.id
                  AND rep_click.deleted_at IS NULL
                  AND rep_click.derivado_id IS NOT NULL
                  AND LOWER(COALESCE(click.nombre, '')) LIKE '%click de gancho%'
            )
        ))";
        $where[] = "(UPPER(COALESCE(p.codigo, '')) = 'PI' AND COALESCE(e.enviado_empaquetado, FALSE) = FALSE AND $pinzaCompleta)";
    } else {
        $where[] = "((e.proveniente = 'habilitacion_gancho' AND UPPER(COALESCE(p.codigo, '')) = 'PI' AND UPPER(COALESCE(pt.codigo, '')) IN ('COS', 'COV')) OR (COALESCE(e.proveniente, '') <> 'habilitacion_gancho' AND NOT " . sqlEsMultiMoldeCompleto('e', 'p') . " AND " . sqlEsComplementoCompatible('e', 'p', 'pt') . "))";
    }
    $where[] = $soloHabilitaciones ? "e.proveniente = 'habilitacion_gancho'" : "COALESCE(e.proveniente, '') <> 'habilitacion_gancho'";
    $eventoEnvioExterno = "EXISTS (
        SELECT 1 FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_ext
        WHERE ev_ext->>'tipo' = 'envio_componente_externo'
          AND COALESCE(ev_ext->>'anulado', 'false') <> 'true'
    )";
    $where[] = $destino === 'externo' ? $eventoEnvioExterno : "NOT ($eventoEnvioExterno)";
    $params = ['producto_id' => $productoId, 'producto_objetivo_id' => $productoId, 'destino_complemento' => $destino];
    if ($colorId !== null) {
        $where[] = "COALESCE(e.color_id, (
            SELECT pd.color_id FROM rel_ensamblaje_producto rep
            JOIN produccion pd ON pd.id = rep.molde_produccion_id
            JOIN molde m ON m.id = pd.molde_id LEFT JOIN color c ON c.id = pd.color_id
            WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
              AND NOT (UPPER(COALESCE(c.nombre, '')) = 'BLANCO'
                AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint) FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) assoc) > 1)
            ORDER BY rep.id LIMIT 1
        )) = :color_id";
        $params['color_id'] = $colorId;
        $where[] = "(UPPER(COALESCE(p.codigo, '')) = 'PI' OR e.js_producto_emsamblado IS NULL OR (
            (e.js_producto_emsamblado->>'producto_id')::bigint = :producto_id
            AND (e.js_producto_emsamblado->>'color_id')::bigint = :marker_color_id
        ))";
        $params['marker_color_id'] = $colorId;
    } else {
        $where[] = "(UPPER(COALESCE(p.codigo, '')) = 'PI' OR e.js_producto_emsamblado IS NULL OR
            (e.js_producto_emsamblado->>'producto_id')::bigint = :producto_id)";
    }
    if ($excluirId > 0) {
        $where[] = 'e.id <> :excluir_id';
        $params['excluir_id'] = $excluirId;
    }
    if ($texto !== '') {
        $where[] = "(LOWER(p.codigo) LIKE LOWER(:texto) OR LOWER(p.descripcion) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }

    $sql = "SELECT
            e.id AS ensamblaje_id,
            e.producto_id,
            (e.proveniente = 'habilitacion_gancho') AS es_habilitacion_gancho,
            e.categoria_material_id,
            p.codigo AS producto_codigo,
            p.descripcion AS producto_descripcion,
            COALESCE(e.color_id, (
                SELECT pd.color_id FROM rel_ensamblaje_producto rep
                JOIN produccion pd ON pd.id = rep.molde_produccion_id
                JOIN molde m ON m.id = pd.molde_id LEFT JOIN color c ON c.id = pd.color_id
                WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
                  AND NOT (UPPER(COALESCE(c.nombre, '')) = 'BLANCO'
                    AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint) FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) assoc) > 1)
                ORDER BY rep.id LIMIT 1
            )) AS complemento_color_id,
            COALESCE(e.color_id, (
                SELECT pd.color_id FROM rel_ensamblaje_producto rep
                JOIN produccion pd ON pd.id = rep.molde_produccion_id
                JOIN molde m ON m.id = pd.molde_id LEFT JOIN color c ON c.id = pd.color_id
                WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
                  AND NOT (UPPER(COALESCE(c.nombre, '')) = 'BLANCO'
                    AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint) FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) assoc) > 1)
                ORDER BY rep.id LIMIT 1
            )) AS color_id,
            $stockComplementoSql AS cantidad_peso_kg,
            e.fin,
            :destino_complemento AS destino_ensamblaje,
            (SELECT ev_ext->>'enviado_a' FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_ext WHERE ev_ext->>'tipo' = 'envio_componente_externo' AND COALESCE(ev_ext->>'anulado', 'false') <> 'true' ORDER BY ev_ext->>'fecha' DESC LIMIT 1) AS enviado_a,
            co.nombre AS complemento_color_nombre,
            cm.nombre AS categoria_material_nombre,
            COALESCE(
                (SELECT string_agg(DISTINCT (m->>'molde_nombre'), ', ' ORDER BY (m->>'molde_nombre'))
                 FROM jsonb_array_elements(COALESCE(e.js_moldes_utilizados,'[]'::jsonb)) m),
                (SELECT string_agg(DISTINCT (d->>'derivado_nombre'), ', ' ORDER BY (d->>'derivado_nombre'))
                 FROM jsonb_array_elements(COALESCE(e.js_derivados_utilizados,'[]'::jsonb)) d)
            ) AS moldes_nombres,
            COALESCE(
                ue.nombre_corto,
                (SELECT (m->>'unidad_produccion_codigo')
                 FROM jsonb_array_elements(COALESCE(e.js_moldes_utilizados,'[]'::jsonb)) m LIMIT 1),
                'kg'
            ) AS unidad_salida_codigo
        FROM ensamblaje e
        LEFT JOIN producto p ON p.id = e.producto_id
        LEFT JOIN unidad_medida ue ON ue.id = e.unidad_salida_id
        INNER JOIN producto pt ON pt.id = :producto_objetivo_id
        LEFT JOIN color co ON co.id = COALESCE(e.color_id, (
            SELECT pd.color_id FROM rel_ensamblaje_producto rep
            JOIN produccion pd ON pd.id = rep.molde_produccion_id
            JOIN molde m ON m.id = pd.molde_id LEFT JOIN color c ON c.id = pd.color_id
            WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
              AND NOT (UPPER(COALESCE(c.nombre, '')) = 'BLANCO'
                AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint) FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) assoc) > 1)
            ORDER BY rep.id LIMIT 1
        ))
        LEFT JOIN categoria_material cm ON cm.id = e.categoria_material_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY e.fin DESC
        LIMIT 100";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['complementos' => $result]);
}
// Productos válidos como OBJETIVO al marcar un ensamblaje con COMPLEMENTAR
// (select del modal "Marcar como complemento"). NO es el catálogo completo
// de producto: son solo los productos que AÚN SIGUEN "vivos" dentro del
// módulo de ensamblaje -> tienen al menos un ensamblaje propio finalizado
// y todavía libre (fin IS NOT NULL AND ensamblaje_id_referido IS NULL),
// es decir, que aún no salió del todo del módulo. Se excluye tanto el
// propio ensamblaje que se está marcando (excluir_id) COMO su producto
// (producto_propio_id) -- esto último es lo que faltaba: sin esto, otro
// ensamblaje distinto pero del MISMO producto colaba como objetivo válido,
// permitiendo que un producto se complementara "a sí mismo" por otra vía.
function buscarProductosParaComplementar()
{
    $conectar  = conectar_oll_BD();
    $excluirId = intval($_POST['excluir_id'] ?? 0);
    $texto     = trim($_POST['texto'] ?? '');

    $productoPropioId = 0;
    $categoriaMaterialIdPropio = null;
    $categoriaMaterialNombrePropio = null;
    if ($excluirId > 0) {
        $propio = executeQuery(
            $conectar,
            "SELECT e.producto_id, e.categoria_material_id, cm.nombre AS categoria_material_nombre
             FROM ensamblaje e
             LEFT JOIN categoria_material cm ON cm.id = e.categoria_material_id
             WHERE e.id = :id",
            ['id' => $excluirId]
        );
        $productoPropioId = !empty($propio) ? intval($propio[0]['producto_id']) : 0;
        $categoriaMaterialIdPropio = !empty($propio) ? $propio[0]['categoria_material_id'] : null;
        $categoriaMaterialNombrePropio = !empty($propio) ? $propio[0]['categoria_material_nombre'] : null;
    }

    if ($categoriaMaterialIdPropio === null || strpos(strtolower(trim($categoriaMaterialNombrePropio ?? '')), 'primera') === false) {
        responder(true, 'OK', ['productos' => []]);
    }

    $where = [
        "t1.deleted_at IS NULL",
        "t1.fin IS NOT NULL",
        "t1.ensamblaje_id_referido IS NULL",
        "t1.categoria_material_id = :categoria_material_id_propio",
        "t1.id != :excluir_id",
        "NOT " . sqlEsMultiMoldeCompleto('t1', 't2'),
        sqlEsComplementoCompatible('origen', 'producto_origen', 't2'),
    ];
    $params = [
        'categoria_material_id_propio' => $categoriaMaterialIdPropio,
        'excluir_id' => $excluirId,
        'origen_id' => $excluirId,
    ];
    // YA NO se excluye t2.id != producto_propio_id: el mismo producto es un
    // destino válido (auto-complemento).
    if ($texto !== '') {
        $where[] = "(LOWER(t2.codigo) LIKE LOWER(:texto) OR LOWER(t2.descripcion) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }

    $sql = "SELECT DISTINCT ON (t2.id, col.color_id)
                t1.id AS ensamblaje_id,
                t2.id AS producto_id,
                t2.codigo,
                t2.descripcion AS producto,
                col.color_id,
                col.color_nombre
            FROM ensamblaje t1
            JOIN producto t2 ON t1.producto_id = t2.id
            JOIN ensamblaje origen ON origen.id = :origen_id
            JOIN producto producto_origen ON producto_origen.id = origen.producto_id
            LEFT JOIN LATERAL (
                SELECT COALESCE(t1.color_id, pd.color_id) AS color_id, co.nombre AS color_nombre
                FROM rel_ensamblaje_producto rep
                JOIN produccion pd ON pd.id = rep.molde_produccion_id
                LEFT JOIN color co ON co.id = COALESCE(t1.color_id, pd.color_id)
                WHERE rep.ensamblaje_id = t1.id AND rep.deleted_at IS NULL
                LIMIT 1
            ) col ON true
            WHERE " . implode(' AND ', $where) . "
            ORDER BY t2.id, col.color_id, t1.fin DESC";

    $result = executeQuery($conectar, $sql, $params);

    // Siempre se ofrece primero la opción "auto-complemento": el mismo
    // producto+color que ya trae ESTE ensamblaje desde su producción.
    if ($excluirId > 0 && $productoPropioId > 0) {
        $colorPropio = executeQuery($conectar, "
            SELECT COALESCE(e.color_id, pd.color_id) AS color_id, co.nombre AS color_nombre
            FROM ensamblaje e
            LEFT JOIN rel_ensamblaje_producto rep ON rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
            JOIN produccion pd ON pd.id = rep.molde_produccion_id
            LEFT JOIN color co ON co.id = COALESCE(e.color_id, pd.color_id)
            WHERE e.id = :id
            LIMIT 1
        ", ['id' => $excluirId]);
        $propioProducto = executeQuery($conectar, "SELECT codigo, descripcion FROM producto WHERE id = :id", ['id' => $productoPropioId]);
        if (!empty($propioProducto) && !empty($colorPropio)) {
            array_unshift($result, [
                'ensamblaje_id'      => null,
                'producto_id'        => $productoPropioId,
                'codigo'             => $propioProducto[0]['codigo'],
                'producto'           => $propioProducto[0]['descripcion'],
                'color_id'           => $colorPropio[0]['color_id'],
                'color_nombre'       => $colorPropio[0]['color_nombre'],
                'es_mismo_producto'  => true,
            ]);
        }
    }

    responder(true, 'OK', ['productos' => $result]);
}
// Avances de producción finalizados y aún no consumidos por ningún
// ensamblaje activo. Resuelto directo sobre `produccion` (sin vista).
function buscarProduccionesDisponibles()
{
    $conectar = conectar_oll_BD();
    $productoId    = intval($_POST['producto_id'] ?? 0);
    $colorId       = intval($_POST['color_id'] ?? 0);
    $categoriaMaterialId = intval($_POST['categoria_material_id'] ?? 0);
    $produccionId  = intval($_POST['produccion_id'] ?? 0);
    $texto         = trim($_POST['texto'] ?? '');
    $destinoFiltro = strtolower(trim((string)($_POST['destino_ensamblaje'] ?? 'local')));
    if (!in_array($destinoFiltro, ['local', 'externo'], true)) $destinoFiltro = 'local';
    $soloCadenitaChicaPrimera = filter_var($_POST['solo_cadenita_chica_primera'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $esAdminExterno = !esOperarioSesion() && usuarioTieneRol(exigirSesion(), 'administrador');
    if ($destinoFiltro === 'externo' && !$esAdminExterno) {
        responder(false, 'Solo un administrador puede consultar producciones enviadas a externo.');
    }

    $where  = [
        "t1.deleted_at IS NULL",
        "(t1.fecha_hora_fin IS NOT NULL
          OR jsonb_array_length(COALESCE(t1.js_cantidades_salientes, '[]'::jsonb)) > 0
          OR ep.id IS NOT NULL)",
        "(t1.enviado_ensamblaje = TRUE OR t1.pases_finalizados = TRUE OR ep.id IS NOT NULL
          OR jsonb_array_length(COALESCE(t1.js_cantidades_salientes, '[]'::jsonb)) > 0)",
        "(rep.id IS NULL OR ep.proveniente = 'prod2_pendiente')",
    ];
    if (!$soloCadenitaChicaPrimera) {
        $where[] = "x.item IS NOT NULL";
        $where[] = "COALESCE(cfg.item->>'necesita_ensamblaje', 'sí') <> 'no'";
        // En el flujo normal, si la producción ya forma parte de un
        // complemento de Primera, se ofrece el armado como complemento y no
        // su producción cruda. La cadenita neutra se filtra por su stock libre.
        $where[] = "NOT EXISTS (
            SELECT 1 FROM ensamblaje ec
            JOIN producto pc ON pc.id = ec.producto_id
            JOIN categoria_material cmc ON cmc.id = ec.categoria_material_id
            WHERE ec.deleted_at IS NULL
              AND ec.fin IS NOT NULL
              AND ec.ensamblaje_id_referido IS NULL
              AND LOWER(COALESCE(cmc.nombre, '')) LIKE '%primera%'
              AND NOT " . sqlEsMultiMoldeCompleto('ec', 'pc') . "
              AND " . sqlEsComplementoCompatible('ec', 'pc', 't4') . "
              AND (ec.js_producto_emsamblado IS NULL OR
                   (ec.js_producto_emsamblado->>'producto_id')::bigint = t4.id)
              AND EXISTS (
                  SELECT 1 FROM rel_ensamblaje_producto rep_comp
                  JOIN produccion pd_comp ON pd_comp.id = rep_comp.molde_produccion_id
                  WHERE rep_comp.ensamblaje_id = ec.id
                    AND rep_comp.deleted_at IS NULL
                    AND pd_comp.deleted_at IS NULL
                    AND pd_comp.molde_id = t1.molde_id
              )
        )";
    }
    if ($soloCadenitaChicaPrimera) {
        $where[] = "LOWER(COALESCE(t2.nombre, '')) LIKE '%cadenita chica%'";
        $where[] = "LOWER(COALESCE(cm.nombre, '')) LIKE '%primera%'";
        // La cadenita chica es blanca y sirve para cualquier color de pinza.
        $where[] = "UPPER(COALESCE(t3.nombre, '')) = 'BLANCO'";
    }
    // El formulario filtra exactamente las producciones del destino elegido.
    // Operarios y otros roles quedan limitados a producciones locales.
    $where[] = "LOWER(COALESCE(pase.item->>'destino_ensamblaje', 'local')) = :destino_ensamblaje";
    $params = ['destino_ensamblaje' => $destinoFiltro];
    $joinProducto = "INNER JOIN producto t4 ON t4.id = split_part(t1.unico_molde_producto, '-', 2)::bigint";

    if ($soloCadenitaChicaPrimera && $productoId > 0) {
        // La habilitación usa un inventario compartido, independiente de qué
        // producto final esté asociado a la producción de cadenita.
        $joinProducto = "INNER JOIN producto t4 ON t4.id = :target_producto";
        $params['target_producto'] = $productoId;
    }

    if ($produccionId > 0) {
        $where[] = "t1.id = :produccion_id";
        $params['produccion_id'] = $produccionId;
    } else {
        if ($productoId > 0 && !$soloCadenitaChicaPrimera) {
            $joinProducto = "INNER JOIN producto t4 ON t4.id = :target_producto";
            $where[] = "(EXISTS (
                SELECT 1 FROM jsonb_array_elements(COALESCE(t2.js_producto, '[]'::jsonb)) assoc
                WHERE (assoc->>'producto_id')::bigint = t4.id
            ) OR EXISTS (
                SELECT 1 FROM unnest(COALESCE(t4.js_configuracion_armado, ARRAY[]::jsonb[])) receta0(item)
                WHERE (COALESCE(receta0.item->>'tipo_componente', 'molde') = 'molde'
                       AND NULLIF(receta0.item->>'molde_id', '')::bigint = t2.id)
                   OR (receta0.item->>'tipo_componente' = 'producto'
                       AND EXISTS (
                           SELECT 1 FROM jsonb_array_elements(COALESCE(t2.js_producto, '[]'::jsonb)) assoc_producto
                           WHERE NULLIF(assoc_producto->>'producto_id', '')::bigint = NULLIF(receta0.item->>'producto_id', '')::bigint
                       ))
            ))";
            $params['target_producto'] = $productoId;
        }
    }
    $permiteColoresMixtos = false;
    if ($productoId > 0) {
        $configColor = executeQuery($conectar, "
            SELECT COALESCE((js_configuracion_empaquetado->>'permitir_colores_mixtos_ensamblaje')::boolean, FALSE) AS permite
            FROM producto WHERE id = :id AND activo = TRUE
        ", ['id' => $productoId]);
        $permiteColoresMixtos = !empty($configColor) && valorBooleanoEnsamblaje($configColor[0]['permite'] ?? false);
    }
    if ($colorId > 0 && !$permiteColoresMixtos && !$soloCadenitaChicaPrimera) {
        // Componentes compartidos conservan su color de producción;
        // solo las cadenitas blancas son compatibles con cualquier color final.
        $where[] = "(t1.color_id = :color_id OR (
            UPPER(COALESCE(t3.nombre, '')) = 'BLANCO'
            AND (SELECT COUNT(DISTINCT (assoc_color->>'producto_id')::bigint)
                 FROM jsonb_array_elements(COALESCE(t2.js_producto, '[]'::jsonb)) assoc_color) > 1
        ))";
        $params['color_id'] = $colorId;
    }
    if ($categoriaMaterialId > 0 && !$permiteColoresMixtos) {
        $where[] = "t1.categoria_material_id = :categoria_material_id";
        $params['categoria_material_id'] = $categoriaMaterialId;
    }
    $condicionColorNeutro = $soloCadenitaChicaPrimera
        ? 'TRUE'
        : "(SELECT COUNT(DISTINCT (assoc_color->>'producto_id')::bigint)
            FROM jsonb_array_elements(COALESCE(t2.js_producto, '[]'::jsonb)) assoc_color) > 1";
    if ($texto !== '') {
        $where[] = "(LOWER(COALESCE(t2.nombre, '')) LIKE LOWER(:texto_molde)
                    OR LOWER(COALESCE(t3.nombre, '')) LIKE LOWER(:texto_color))";
        $params['texto_molde'] = "%$texto%";
        $params['texto_color'] = "%$texto%";
    }

    $sql = "SELECT
            t1.id AS produccion_id,
            t1.sucursal AS qr_sucursal,
            t1.molde_id AS qr_molde_id,
            rep.id AS relacion_id,
            rep.ensamblaje_id AS ensamblaje_pendiente_id,
            t1.fecha_envio_ensamblaje,
            t2.nombre AS molde_nombre,
            COALESCE(
                rep.cantidad_entrada_produccion,
                NULLIF(pase.item->>'cantidad', '')::numeric,
                NULLIF(pase.item->>'cantidad_kg', '')::numeric,
                t1.cantidad_producida_kg
            ) AS cantidad_producida,
            GREATEST(0, COALESCE(
                rep.cantidad_entrada_produccion,
                NULLIF(pase.item->>'cantidad', '')::numeric,
                NULLIF(pase.item->>'cantidad_kg', '')::numeric,
                t1.cantidad_producida_kg
            ) - COALESCE(consumo.cantidad_usada, 0)) AS cantidad_kg,
            COALESCE(rep.created_at, NULLIF(pase.item->>'fecha', '')::timestamp, t1.fecha_hora_fin) AS fecha_hora_fin,
            NULLIF(pase.item->>'pasada', '')::integer AS pasada,
            COALESCE(pase.item->>'destino_ensamblaje', 'local') AS destino_ensamblaje,
            pase.item->>'enviado_a' AS enviado_a,
            t4.id AS producto_id,
            COALESCE(psrc.producto_id, t4.id) AS producto_fuente_id,
            receta.item AS componente_configuracion,
            NULLIF(receta.item->>'cantidad_a_utilizar', '')::numeric AS cantidad_por_unidad_armada,
            receta.item->>'unidad_me' AS unidad_componente_configurada,
            t1.color_id,
            t3.nombre AS color_nombre_verif,
            (UPPER(COALESCE(t3.nombre, '')) = 'BLANCO'
             AND ($condicionColorNeutro)) AS es_color_neutro,
            t3.rgb AS color_rgb,
            t1.categoria_material_id,
            cm.nombre AS categoria_material_nombre_verif,
            COALESCE(upv.nombre_corto, 'KG') AS unidad_produccion_codigo
        FROM produccion t1
        LEFT JOIN molde t2 ON t2.id = t1.molde_id
        LEFT JOIN color t3 ON t3.id = t1.color_id
        LEFT JOIN LATERAL (
            SELECT salida AS item
            FROM jsonb_array_elements(COALESCE(t1.js_cantidades_salientes, '[]'::jsonb)) salida
            UNION ALL
            SELECT jsonb_build_object(
                'cantidad', t1.cantidad_producida_kg,
                'fecha', t1.fecha_hora_fin,
                'pasada', NULL
            )
            WHERE jsonb_array_length(COALESCE(t1.js_cantidades_salientes, '[]'::jsonb)) = 0
        ) pase ON TRUE
        LEFT JOIN LATERAL (
            SELECT rep0.*
            FROM rel_ensamblaje_producto rep0
            JOIN ensamblaje origen0 ON origen0.id = rep0.ensamblaje_id
            WHERE rep0.molde_produccion_id = t1.id
              AND rep0.deleted_at IS NULL
              AND origen0.deleted_at IS NULL
              AND origen0.proveniente = 'prod2_pendiente'
              AND rep0.js_query_consulta_produccion->>'pasada'
                    IS NOT DISTINCT FROM pase.item->>'pasada'
            ORDER BY rep0.id DESC
            LIMIT 1
        ) rep ON TRUE
        LEFT JOIN ensamblaje ep ON ep.id = rep.ensamblaje_id AND ep.deleted_at IS NULL
        LEFT JOIN LATERAL (
            SELECT COALESCE(SUM(COALESCE(rep_usado.cantidad_entrada_produccion, NULLIF(rep_usado.js_query_consulta_produccion->>'cantidad_kg', '')::numeric, NULLIF(rep_usado.js_query_consulta_produccion->>'cantidad', '')::numeric, pd_usado.cantidad_producida_kg, 0)), 0)
                 + COALESCE((
                    SELECT SUM(COALESCE(NULLIF(envio->'recepcion'->>'cantidad_merma', '')::numeric, 0))
                    FROM jsonb_array_elements(COALESCE(t1.js_realizado_por_fuera, '[]'::jsonb)) envio
                    WHERE envio->>'pasada' IS NOT DISTINCT FROM pase.item->>'pasada'
                      AND envio->>'destino' = 'externo'
                 ), 0) AS cantidad_usada
            FROM rel_ensamblaje_producto rep_usado
            JOIN ensamblaje e_usado ON e_usado.id = rep_usado.ensamblaje_id
            JOIN produccion pd_usado ON pd_usado.id = rep_usado.molde_produccion_id
            WHERE rep_usado.molde_produccion_id = t1.id
              AND rep_usado.deleted_at IS NULL AND e_usado.deleted_at IS NULL
              AND COALESCE(e_usado.proveniente, '') <> 'prod2_pendiente'
              AND rep_usado.js_query_consulta_produccion->>'pasada'
                    IS NOT DISTINCT FROM pase.item->>'pasada'
        ) consumo ON TRUE
        $joinProducto
        LEFT JOIN LATERAL (
            SELECT NULLIF(assoc_fuente->>'producto_id', '')::bigint AS producto_id
            FROM jsonb_array_elements(COALESCE(t2.js_producto, '[]'::jsonb)) assoc_fuente
            WHERE (NULLIF(assoc_fuente->>'producto_id', '')::bigint = t4.id)
               OR EXISTS (
                    SELECT 1 FROM unnest(COALESCE(t4.js_configuracion_armado, ARRAY[]::jsonb[])) rec_fuente(item)
                    WHERE (rec_fuente.item->>'tipo_componente' = 'producto'
                           AND NULLIF(rec_fuente.item->>'producto_id', '')::bigint = NULLIF(assoc_fuente->>'producto_id', '')::bigint)
                       OR (COALESCE(rec_fuente.item->>'tipo_componente', 'molde') = 'molde'
                           AND NULLIF(rec_fuente.item->>'molde_id', '')::bigint = t2.id)
               )
            ORDER BY CASE WHEN NULLIF(assoc_fuente->>'producto_id', '')::bigint = t4.id THEN 0 ELSE 1 END
            LIMIT 1
        ) psrc ON TRUE
        LEFT JOIN producto producto_fuente ON producto_fuente.id = psrc.producto_id
        LEFT JOIN categoria_material cm ON cm.id = t1.categoria_material_id
        LEFT JOIN LATERAL jsonb_array_elements(COALESCE(producto_fuente.js_configuracion, t4.js_configuracion, '[]'::jsonb)) AS x(item)
            ON (x.item->>'molde_id')::bigint = t2.id
        LEFT JOIN LATERAL (
            SELECT receta1.item
            FROM unnest(COALESCE(t4.js_configuracion_armado, ARRAY[]::jsonb[])) receta1(item)
            WHERE (COALESCE(receta1.item->>'tipo_componente', 'molde') = 'molde'
                   AND NULLIF(receta1.item->>'molde_id', '')::bigint = t2.id)
               OR (receta1.item->>'tipo_componente' = 'producto'
                   AND EXISTS (
                       SELECT 1 FROM jsonb_array_elements(COALESCE(t2.js_producto, '[]'::jsonb)) assoc_producto
                       WHERE NULLIF(assoc_producto->>'producto_id', '')::bigint = NULLIF(receta1.item->>'producto_id', '')::bigint
                   ))
            LIMIT 1
        ) receta ON TRUE
        LEFT JOIN LATERAL (SELECT CASE
            WHEN split_part(t1.unico_molde_producto, '-', 2) = COALESCE(psrc.producto_id, t4.id)::text THEN COALESCE(t1.js_configuracion_moment, x.item)
            ELSE x.item END AS item) cfg ON true
        LEFT JOIN unidad_medida upv ON upv.id = NULLIF(cfg.item->>'salida_produccion_unidad_medida_id','')::bigint
        WHERE " . implode(' AND ', $where) . "
          AND COALESCE(
                rep.cantidad_entrada_produccion,
                NULLIF(pase.item->>'cantidad', '')::numeric,
                NULLIF(pase.item->>'cantidad_kg', '')::numeric,
                t1.cantidad_producida_kg
              ) > COALESCE(consumo.cantidad_usada, 0)
        ORDER BY t1.fecha_hora_fin DESC";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['producciones' => $result]);
}
// Usado por el botón "Pasar a ensamblaje" desde la card de producción.
function obtenerDatosProduccionParaEnsamblaje(int $produccionId)
{
    $conectar = conectar_oll_BD();
    if (!$produccionId) responder(false, 'ID de producción inválido.');

    $data = executeQuery(
        $conectar,
        "SELECT
             t1.id AS produccion_id,
             t1.fecha_envio_ensamblaje,
             t2.nombre AS molde_nombre,
             t1.cantidad_producida_kg AS cantidad_kg,
             t1.fecha_hora_fin,
             t4.id AS producto_id,
             t1.color_id,
             t3.nombre AS color_nombre_verif,
             cm.nombre AS categoria_material_nombre_verif,
             COALESCE(cfg.item->>'necesita_ensamblaje', 'sí') AS necesita_ensamblaje,
             COALESCE(upv.nombre_corto, 'KG') AS unidad_produccion_codigo
         FROM produccion t1
         LEFT JOIN molde t2 ON t2.id = t1.molde_id
         LEFT JOIN color t3 ON t3.id = t1.color_id
         CROSS JOIN LATERAL jsonb_array_elements(COALESCE(t2.js_producto, '[]'::jsonb)) assoc
         INNER JOIN producto t4 ON t4.id = (assoc->>'producto_id')::bigint
         LEFT JOIN categoria_material cm ON cm.id = t1.categoria_material_id
         LEFT JOIN LATERAL jsonb_array_elements(t4.js_configuracion) AS x(item)
             ON (x.item->>'molde_id')::bigint = t2.id
         LEFT JOIN LATERAL (SELECT CASE
             WHEN split_part(t1.unico_molde_producto, '-', 2) = t4.id::text THEN COALESCE(t1.js_configuracion_moment, x.item)
             ELSE x.item END AS item) cfg ON true
         LEFT JOIN unidad_medida upv ON upv.id = NULLIF(cfg.item->>'salida_produccion_unidad_medida_id','')::bigint
         WHERE t1.id = :id
           AND t1.deleted_at IS NULL
           AND t1.fecha_hora_fin IS NOT NULL
           AND (t1.enviado_ensamblaje = TRUE OR t1.pases_finalizados = TRUE)
           AND x.item IS NOT NULL
           AND NOT EXISTS (
               SELECT 1 FROM rel_ensamblaje_producto rep
               WHERE rep.molde_produccion_id = t1.id AND rep.deleted_at IS NULL
           )
         ORDER BY t4.id
         LIMIT 1",
        ['id' => $produccionId]
    );

    if (empty($data)) {
        responder(false, 'Esta producción no está disponible para ensamblaje (no existe, no está finalizada, no tiene producto vinculado, o ya fue usada en otro ensamblaje).');
    }
    if (strtolower(trim($data[0]['necesita_ensamblaje'])) === 'no') {
        responder(false, 'Este molde/producto no requiere ensamblaje: pasa directo a empaquetado.');
    }

    responder(true, 'OK', ['produccion' => $data[0]]);
}

// =============================================================================
// ENSAMBLAJE
// =============================================================================

function subquerySelectComplementosUtilizados(string $aliasEnsamblaje = 'e'): string
{
    $cantidadBaseHabilitacionSql = "CASE
        WHEN ec.proveniente = 'habilitacion_gancho' AND ec.fin IS NULL THEN (
            SELECT COALESCE(SUM(NULLIF(av->>'cantidad_salida', '')::numeric), 0)
            FROM unnest(COALESCE(ec.js_avances_operarios, ARRAY[]::jsonb[])) AS habilitacion_avances(av)
            WHERE av->>'tipo' = 'habilitacion'
              AND UPPER(COALESCE(av->>'unidad_salida_codigo', 'KG')) IN ('KG','KGS','KILOGRAMO','KILOGRAMOS')
        )
        ELSE COALESCE(ec.cantidad_peso_kg, 0)
    END";
    return "(
        SELECT jsonb_agg(complemento.item)
        FROM (
            SELECT jsonb_build_object(
                'ensamblaje_complemento_id', ec.id,
                'es_habilitacion_gancho', ec.proveniente = 'habilitacion_gancho',
                'color_id', COALESCE(ec.color_id, (SELECT pd.color_id FROM rel_ensamblaje_producto r0 JOIN produccion pd ON pd.id = r0.molde_produccion_id WHERE r0.ensamblaje_id = ec.id AND r0.deleted_at IS NULL LIMIT 1)),
                'color_nombre', co.nombre, 'categoria_material_id', ec.categoria_material_id,
                'producto_codigo', pc.codigo, 'producto_descripcion', pc.descripcion,
                'cantidad_peso_kg', GREATEST(0, ($cantidadBaseHabilitacionSql)
                    - COALESCE((SELECT SUM(NULLIF(ev0->>'cantidad', '')::numeric) FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev0 JOIN ensamblaje eu0 ON eu0.id = NULLIF(ev0->>'ensamblaje_id', '')::bigint WHERE ev0->>'tipo' = 'consumo_complemento' AND COALESCE(ev0->>'anulado','false') <> 'true' AND eu0.deleted_at IS NULL), 0)
                    - COALESCE((SELECT SUM(NULLIF(ev1->>'cantidad', '')::numeric) FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev1 WHERE ev1->>'tipo' = 'merma_componente_externo' AND COALESCE(ev1->>'anulado','false') <> 'true'), 0)),
                'es_componente_externo', EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_ext WHERE ev_ext->>'tipo' = 'envio_componente_externo' AND COALESCE(ev_ext->>'anulado','false') <> 'true'),
                'enviado_a', (SELECT ev_ext->>'enviado_a' FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_ext WHERE ev_ext->>'tipo' = 'envio_componente_externo' AND COALESCE(ev_ext->>'anulado','false') <> 'true' ORDER BY ev_ext->>'fecha' DESC LIMIT 1),
                'moldes_nombres', COALESCE((SELECT string_agg(DISTINCT (m->>'molde_nombre'), ', ' ORDER BY (m->>'molde_nombre')) FROM jsonb_array_elements(COALESCE(ec.js_moldes_utilizados,'[]'::jsonb)) m), (SELECT string_agg(DISTINCT (d->>'derivado_nombre'), ', ' ORDER BY (d->>'derivado_nombre')) FROM jsonb_array_elements(COALESCE(ec.js_derivados_utilizados,'[]'::jsonb)) d)),
                'unidad_salida_codigo', COALESCE(ue.nombre_corto, (SELECT (m->>'unidad_produccion_codigo') FROM jsonb_array_elements(COALESCE(ec.js_moldes_utilizados,'[]'::jsonb)) m LIMIT 1), 'kg')
            ) AS item
            FROM ensamblaje ec
            LEFT JOIN producto pc ON pc.id = ec.producto_id
            LEFT JOIN unidad_medida ue ON ue.id = ec.unidad_salida_id
            LEFT JOIN color co ON co.id = ec.color_id
            WHERE ec.deleted_at IS NULL AND (
                ec.ensamblaje_id_referido = $aliasEnsamblaje.id
                OR (ec.proveniente = 'habilitacion_gancho' AND EXISTS (
                    SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_link
                    WHERE ev_link->>'tipo' = 'vinculo_habilitacion'
                      AND ev_link->>'ensamblaje_id' = $aliasEnsamblaje.id::text
                      AND COALESCE(ev_link->>'anulado','false') <> 'true'
                ))
            )
            UNION ALL
            SELECT jsonb_build_object(
                'ensamblaje_complemento_id', ec.id,
                'es_habilitacion_gancho', ec.proveniente = 'habilitacion_gancho',
                'color_id', COALESCE(ec.color_id, (SELECT pd.color_id FROM rel_ensamblaje_producto r0 JOIN produccion pd ON pd.id = r0.molde_produccion_id WHERE r0.ensamblaje_id = ec.id AND r0.deleted_at IS NULL LIMIT 1)),
                'color_nombre', co.nombre, 'categoria_material_id', ec.categoria_material_id,
                'producto_codigo', pc.codigo, 'producto_descripcion', pc.descripcion,
                'cantidad_peso_kg', NULLIF(ev->>'cantidad', '')::numeric,
                'es_componente_externo', EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_ext WHERE ev_ext->>'tipo' = 'envio_componente_externo' AND COALESCE(ev_ext->>'anulado','false') <> 'true'),
                'enviado_a', (SELECT ev_ext->>'enviado_a' FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_ext WHERE ev_ext->>'tipo' = 'envio_componente_externo' AND COALESCE(ev_ext->>'anulado','false') <> 'true' ORDER BY ev_ext->>'fecha' DESC LIMIT 1),
                'moldes_nombres', COALESCE((SELECT string_agg(DISTINCT (m->>'molde_nombre'), ', ' ORDER BY (m->>'molde_nombre')) FROM jsonb_array_elements(COALESCE(ec.js_moldes_utilizados,'[]'::jsonb)) m), (SELECT string_agg(DISTINCT (d->>'derivado_nombre'), ', ' ORDER BY (d->>'derivado_nombre')) FROM jsonb_array_elements(COALESCE(ec.js_derivados_utilizados,'[]'::jsonb)) d)),
                'unidad_salida_codigo', COALESCE(ev->>'unidad_codigo', ue.nombre_corto, (SELECT (m->>'unidad_produccion_codigo') FROM jsonb_array_elements(COALESCE(ec.js_moldes_utilizados,'[]'::jsonb)) m LIMIT 1), 'kg')
            ) AS item
            FROM ensamblaje ec
            JOIN LATERAL jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev ON TRUE
            LEFT JOIN producto pc ON pc.id = ec.producto_id
            LEFT JOIN unidad_medida ue ON ue.id = ec.unidad_salida_id
            LEFT JOIN color co ON co.id = ec.color_id
            WHERE ec.deleted_at IS NULL AND ev->>'tipo' = 'consumo_complemento'
              AND ev->>'ensamblaje_id' = $aliasEnsamblaje.id::text
              AND COALESCE(ev->>'anulado','false') <> 'true'
              AND NOT (ec.proveniente = 'habilitacion_gancho' AND EXISTS (
                  SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_l
                  WHERE ev_l->>'tipo' = 'vinculo_habilitacion'
                    AND ev_l->>'ensamblaje_id' = $aliasEnsamblaje.id::text
                    AND COALESCE(ev_l->>'anulado','false') <> 'true'
              ))
        ) complemento
    ) AS js_complementos_utilizados";
}

/** True when every required mold is present directly or through a linked complement. */
function sqlEsMultiMoldeCompleto(string $aliasEnsamblaje = 'e', string $aliasProducto = 'p'): string
{
    $config = "jsonb_array_elements(COALESCE($aliasProducto.js_configuracion, '[]'::jsonb)) AS cfg(item)";
    return "(
        $aliasEnsamblaje.ensamblaje_id_referido IS NULL
        AND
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

/**
 * A first-category assembly can complement a target only when the target
 * product actually uses its source mold. The explicit complementa_a mapping
 * takes precedence; for existing product data without that mapping, allow a
 * single-mold source product only when every mold in the assembly is part of
 * the target product configuration. This keeps unrelated items (e.g. PI for
 * MMA) out while allowing PI to complement COS/COV through shared mold 1.
 */
function sqlEsComplementoCompatible(string $aliasEnsamblaje, string $aliasFuente, string $aliasDestino): string
{
    $fuenteConfig = "jsonb_array_elements(COALESCE($aliasFuente.js_configuracion, '[]'::jsonb)) AS cfg_fuente(item)";
    $destinoConfig = "jsonb_array_elements(COALESCE($aliasDestino.js_configuracion, '[]'::jsonb)) AS cfg_destino(item)";
    $moldesDestino = "jsonb_array_elements(COALESCE($aliasDestino.js_configuracion, '[]'::jsonb)) AS cfg_destino(item)";

    return "(
        EXISTS (
            SELECT 1 FROM $fuenteConfig
            CROSS JOIN LATERAL jsonb_array_elements(COALESCE(cfg_fuente.item->'complementa_a', '[]'::jsonb)) AS destino(item)
            WHERE NULLIF(destino.item->>'producto_id', '')::bigint = $aliasDestino.id
        )
        OR (
            $aliasFuente.id <> $aliasDestino.id
            AND (SELECT COUNT(DISTINCT cfg_fuente.item->>'molde_id') FROM $fuenteConfig
                 WHERE cfg_fuente.item->>'necesita_ensamblaje' = 'sí') = 1
            AND EXISTS (
                SELECT 1 FROM rel_ensamblaje_producto rep_fuente
                JOIN produccion pd_fuente ON pd_fuente.id = rep_fuente.molde_produccion_id
                WHERE rep_fuente.ensamblaje_id = $aliasEnsamblaje.id
                  AND rep_fuente.deleted_at IS NULL
                  AND pd_fuente.deleted_at IS NULL
                  AND EXISTS (
                      SELECT 1 FROM $moldesDestino
                      WHERE cfg_destino.item->>'necesita_ensamblaje' = 'sí'
                        AND NULLIF(cfg_destino.item->>'molde_id', '')::bigint = pd_fuente.molde_id
                  )
            )
            AND NOT EXISTS (
                SELECT 1 FROM rel_ensamblaje_producto rep_fuente
                JOIN produccion pd_fuente ON pd_fuente.id = rep_fuente.molde_produccion_id
                WHERE rep_fuente.ensamblaje_id = $aliasEnsamblaje.id
                  AND rep_fuente.deleted_at IS NULL
                  AND pd_fuente.deleted_at IS NULL
                  AND NOT EXISTS (
                      SELECT 1 FROM $destinoConfig
                      WHERE cfg_destino.item->>'necesita_ensamblaje' = 'sí'
                        AND NULLIF(cfg_destino.item->>'molde_id', '')::bigint = pd_fuente.molde_id
                  )
            )
        )
    )";
}

function valorBooleanoEnsamblaje($valor): bool
{
    return $valor === true || $valor === 1 || in_array(strtolower((string)$valor), ['1', 't', 'true', 'yes', 'on'], true);
}

function listarEnsamblajes()
{
    $conectar = conectar_oll_BD();

    $texto        = trim($_POST['texto'] ?? '');
    $producto_id  = trim($_POST['producto_id'] ?? '');
    $operario_id  = esOperarioSesion() ? (string)(int)$_SESSION['operario_id'] : trim($_POST['operario_id'] ?? '');
    $estado       = trim($_POST['estado'] ?? ''); // '', 'activa', 'inactiva'
    $fecha_desde  = trim($_POST['fecha_desde'] ?? '');
    $fecha_hasta  = trim($_POST['fecha_hasta'] ?? '');

    // Los ensamblajes temporales solo reservan las pasadas que Producción
    // envía. Se ofrecen en el selector de "Registrar ensamblaje", pero no
    // son armados reales y no deben aparecer en el listado ni en sus contadores.
    $where  = ["COALESCE(e.proveniente, '') <> 'prod2_pendiente'"];
    $params = [];

    if ($texto !== '') {
        $where[] = "(LOWER(p.codigo) LIKE LOWER(:texto) OR LOWER(p.descripcion) LIKE LOWER(:texto))";
        $params['texto'] = "%$texto%";
    }
    if ($producto_id !== '') {
    $where[] = "e.producto_id = :producto_id";
    $params['producto_id'] = $producto_id;
    }
    if ($operario_id !== '') {
        $where[] = "(e.operario_ortorgado = :operario_id_legacy OR EXISTS (
            SELECT 1 FROM jsonb_array_elements(COALESCE(e.js_operarios, '[]'::jsonb)) AS op
            WHERE (op->>'operario_id')::bigint = :operario_id
        ))";
        $params['operario_id'] = $operario_id;
        $params['operario_id_legacy'] = $operario_id;
    }
    if ($estado === 'activa') {
        $where[] = "e.deleted_at IS NULL";
    } elseif ($estado === 'inactiva') {
        $where[] = "e.deleted_at IS NOT NULL";
    }
    if ($fecha_desde !== '') {
        $where[] = "e.inicio >= :fecha_desde";
        $params['fecha_desde'] = $fecha_desde;
    }
    if ($fecha_hasta !== '') {
        $where[] = "e.inicio <= :fecha_hasta";
        $params['fecha_hasta'] = $fecha_hasta . ' 23:59:59';
    }

    $sql = "SELECT
        e.id AS ensamblaje_id,
        e.producto_id,
        CONCAT(LPAD(e.id::varchar, 10, '0'), '-', COALESCE(LPAD(e.sucursal::varchar, 5, '0'), '0'), '-', LPAD(e.producto_id::varchar, 5, '0')) AS sticker_unico,
        CONCAT(e.id, '/', e.sucursal, '/', e.producto_id) AS codigo_escribir_cinta,
        e.maquina_id,
        COALESCE(NULLIF(maq.alias, ''), maq.nombre) AS maquina_nombre,
        p.codigo AS producto_codigo,
        p.descripcion AS producto_descripcion,
        COALESCE(e.color_id, (
            SELECT pd.color_id FROM rel_ensamblaje_producto rep
            JOIN produccion pd ON pd.id = rep.molde_produccion_id
            JOIN molde m ON m.id = pd.molde_id
            LEFT JOIN color c ON c.id = pd.color_id
            WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
              AND NOT (UPPER(COALESCE(c.nombre, '')) = 'BLANCO'
                AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint)
                     FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) assoc) > 1)
            ORDER BY rep.id LIMIT 1
        )) AS color_id_actual,
        CASE WHEN COALESCE((p.js_configuracion_empaquetado->>'permitir_colores_mixtos_ensamblaje')::boolean, FALSE)
                  AND (SELECT COUNT(DISTINCT pdm.color_id) FROM rel_ensamblaje_producto repm
                       JOIN produccion pdm ON pdm.id = repm.molde_produccion_id
                       JOIN molde mm ON mm.id = pdm.molde_id
                       LEFT JOIN color cm ON cm.id = pdm.color_id
                       WHERE repm.ensamblaje_id = e.id AND repm.deleted_at IS NULL
                         AND NOT (UPPER(COALESCE(cm.nombre, '')) = 'BLANCO'
                           AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint)
                                FROM jsonb_array_elements(COALESCE(mm.js_producto, '[]'::jsonb)) assoc) > 1)) > 1
             THEN 'Multicolor'
             ELSE COALESCE(co.nombre, (
            SELECT co2.nombre FROM rel_ensamblaje_producto rep
            JOIN produccion pd ON pd.id = rep.molde_produccion_id
            JOIN molde m ON m.id = pd.molde_id
            LEFT JOIN color co2 ON co2.id = pd.color_id
            WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
              AND NOT (UPPER(COALESCE(co2.nombre, '')) = 'BLANCO'
                AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint)
                     FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) assoc) > 1)
            ORDER BY rep.id LIMIT 1
        )) END AS color_nombre_actual,
        e.operario_ortorgado AS operario_id,
        e.js_operarios,
        o.nombre_completo AS operario_nombre,
        su.nombre AS sucursal_nombre,
        e.inicio,
        e.fin,
        e.cantidad_peso_kg,
        e.unidad_salida_id,
        us.nombre_corto AS unidad_salida_codigo,
        us.nombre AS unidad_salida_nombre,
        NULLIF(p.js_configuracion_empaquetado->>'salida_ensamblaje_unidad_medida_id','')::bigint AS producto_unidad_ensamblaje_id,
        CASE WHEN e.proveniente = 'habilitacion_gancho' THEN 'KG' ELSE upe.nombre_corto END AS producto_unidad_ensamblaje_codigo,
        CASE WHEN e.proveniente = 'habilitacion_gancho' THEN 'kilogramos' ELSE upe.nombre END AS producto_unidad_ensamblaje_nombre,
        e.deleted_at,
        e.proveniente,
        e.js_historial,
        array_to_json(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS js_avances_operarios,
        e.js_moldes_utilizados,
        e.js_derivados_utilizados,
        e.categoria_material_id,
        cmm.nombre AS categoria_material_nombre,
        " . sqlEsMultiMoldeCompleto('e', 'p') . " AS es_multi_molde_completo,
        " . subquerySelectComplementosUtilizados('e') . ",
        e.js_producto_emsamblado,
        e.ensamblaje_id_referido,
        e.enviado_empaquetado,
        e.fecha_envio_empaquetado
    FROM ensamblaje e
    LEFT JOIN producto p ON p.id = e.producto_id
    LEFT JOIN maquina maq ON maq.id = e.maquina_id
    LEFT JOIN color co ON co.id = e.color_id
    LEFT JOIN operario o ON o.id = e.operario_ortorgado
    LEFT JOIN sucursal su ON su.id = e.sucursal
    LEFT JOIN categoria_material cmm ON cmm.id = e.categoria_material_id
    LEFT JOIN unidad_medida us ON us.id = e.unidad_salida_id
    LEFT JOIN unidad_medida upe ON upe.id = NULLIF(p.js_configuracion_empaquetado->>'salida_ensamblaje_unidad_medida_id','')::bigint
    WHERE " . implode(' AND ', $where) . "
    ORDER BY e.id DESC";

    $result = executeQuery($conectar, $sql, $params);
    responder(true, 'OK', ['ensamblajes' => $result]);
}

function obtenerEnsamblaje($id)
{
    $conectar = conectar_oll_BD();
    if (!$id) responder(false, 'ID inválido.');

    $ensamblaje = executeQuery(
        $conectar,
        "SELECT
            e.id AS ensamblaje_id,
            e.producto_id,
            e.color_id,
            e.maquina_id,
            p.codigo AS producto_codigo,
            p.descripcion AS producto_descripcion,
            e.operario_ortorgado AS operario_id,
            e.js_operarios,
            o.nombre_completo AS operario_nombre,
            e.sucursal,
            e.inicio,
            e.fin,
            e.cantidad_peso_kg,
            e.deleted_at,
            e.proveniente,
            array_to_json(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS js_avances_operarios,
            e.js_moldes_utilizados,
            e.js_derivados_utilizados,
            e.enviado_empaquetado, 
            e.fecha_envio_empaquetado,
            " . subquerySelectComplementosUtilizados('e') . ",
            e.js_producto_emsamblado,
            e.ensamblaje_id_referido,
            COALESCE(e.color_id, (
                SELECT pd.color_id
                FROM rel_ensamblaje_producto rep
                JOIN produccion pd ON pd.id = rep.molde_produccion_id
                JOIN molde m ON m.id = pd.molde_id
                LEFT JOIN color c ON c.id = pd.color_id
                WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL
                  AND NOT (UPPER(COALESCE(c.nombre, '')) = 'BLANCO'
                    AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint)
                         FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) assoc) > 1)
                ORDER BY rep.id
                LIMIT 1
            )) AS color_id_actual
        FROM ensamblaje e
        LEFT JOIN producto p ON p.id = e.producto_id
        LEFT JOIN operario o ON o.id = e.operario_ortorgado
        LEFT JOIN categoria_material cmm ON cmm.id = e.categoria_material_id
        WHERE e.id = :id",
        ['id' => $id]
    );
    if (empty($ensamblaje)) responder(false, 'Registro de ensamblaje no encontrado.');
    verificarPropiedadEnsamblaje($conectar, (int)$id);

    responder(true, 'OK', ['ensamblaje' => $ensamblaje[0]]);
}
// Valida y resuelve el equipo de operarios que participó en el armado.
// Mismo patrón que resolverSucursales()/resolverEtapas() en
// clssOperario.php: recibe ids, valida que existan y estén activos, y
// devuelve el arreglo denormalizado listo para guardar en js_operarios.
function resolverOperariosEnsamblaje($conectar, array $idsOperario): array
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

    $sql = "SELECT o.id, o.nombre_completo, c.nombre AS cargo
        FROM operario o
        LEFT JOIN cargo c ON c.id = o.cargo_id
        WHERE o.id IN (" . implode(',', $placeholders) . ") AND o.activo = true";
    $result = executeQuery($conectar, $sql, $params);

    if (count($result) !== count($idsOperario)) {
        throw new Exception('Uno o más operarios seleccionados no existen o están inactivos.');
    }

    return array_map(fn($o) => [
        'operario_id'     => (int)$o['id'],
        'nombre_completo' => $o['nombre_completo'],
        'cargo'           => $o['cargo'],
    ], $result);
}
function guardarEnsamblaje()
{
    $conectar = conectar_oll_BD();

    $id                  = intval($_POST['id'] ?? 0);
    $sucursal_id = intval($_POST['sucursal_id'] ?? 0);
    $producto_id         = intval($_POST['producto_id'] ?? 0);
    $color_id            = intval($_POST['color_id'] ?? 0);
    $destinoSeleccionado = strtolower(trim((string)($_POST['destino_ensamblaje'] ?? 'local')));
    if (!in_array($destinoSeleccionado, ['local', 'externo'], true)) {
        responder(false, 'El destino del ensamblaje no es válido.');
    }
    if ($destinoSeleccionado === 'externo' && !esAdministradorSesionEnsamblaje()) {
        responder(false, 'Solo un administrador puede registrar un retorno externo.');
    }
    $operariosInput = json_decode($_POST['operarios'] ?? '[]', true);
    if (!is_array($operariosInput)) $operariosInput = [];
    $detalleJson         = trim($_POST['detalle'] ?? '[]');

    // ── Validaciones básicas ─────────────────────────────────────────────────
    if ($producto_id <= 0) responder(false, 'Debes seleccionar el producto a ensamblar.');
    if ($color_id <= 0) responder(false, 'Vincula una producción con color o un complemento para determinar el color final automáticamente.');
    $color = executeQuery($conectar, "SELECT id FROM color WHERE id = :id AND deleted_at IS NULL", ['id' => $color_id]);
    if (empty($color)) responder(false, 'El color seleccionado no existe o está inactivo.');

    $producto = executeQuery($conectar, "SELECT id, codigo, js_configuracion_empaquetado FROM producto WHERE id = :id AND activo = true", ['id' => $producto_id]);
    if (empty($producto)) responder(false, 'El producto seleccionado no existe o está inactivo.');

    $tipoEnsamblaje = trim((string)($_POST['tipo_ensamblaje'] ?? 'producto'));
    $esHabilitacionGancho = $tipoEnsamblaje === 'habilitacion_gancho';
    if ($esHabilitacionGancho && strtoupper(trim((string)$producto[0]['codigo'])) !== 'PI') {
        responder(false, 'La habilitación de gancho + cadenita debe registrarse con Pinza Palanita (PI).');
    }
    if ($esHabilitacionGancho && $destinoSeleccionado !== 'local') {
        responder(false, 'La habilitación compartida de gancho + cadenita se registra como proceso local.');
    }

    $productoConfig = json_decode($producto[0]['js_configuracion_empaquetado'] ?? '{}', true) ?: [];
    // La habilitación gancho + cadenita es una unión intermedia manual;
    // Pinza Palanita solo se usa como referencia técnica del registro.
    $requiereMaquina = !$esHabilitacionGancho && !empty($productoConfig['requiere_maquina_ensamblaje']);
    $maquinaId = intval($_POST['maquina_id'] ?? 0) ?: null;
    if ($esHabilitacionGancho) $maquinaId = null;
    if ($destinoSeleccionado === 'externo') $maquinaId = null;
    if ($maquinaId) {
        $maquina = executeQuery($conectar, "SELECT id FROM maquina WHERE id = :id AND deleted_at IS NULL", ['id' => $maquinaId]);
        if (empty($maquina)) responder(false, 'La máquina seleccionada no existe o está inactiva.');
    }

    if ($sucursal_id <= 0) {
        responder(false, 'Debes seleccionar la sucursal donde se realizó este armado.');
    }
    $suc = executeQuery($conectar, "SELECT id FROM sucursal WHERE id = :id AND delete_at IS NULL", ['id' => $sucursal_id]);
    if (empty($suc)) responder(false, 'La sucursal seleccionada no existe o está inactiva.');

    $detalleEntrada = json_decode($detalleJson, true);
    if (!is_array($detalleEntrada)) $detalleEntrada = [];

    // Normaliza y valida cada línea (tipo produccion / derivado / complemento,
    // mutuamente excluyentes).
    $detalle = [];
    foreach ($detalleEntrada as $linea) {
        $tipo = trim($linea['tipo'] ?? '');
        if ($tipo === 'produccion') {
            $prodId = intval($linea['molde_produccion_id'] ?? 0);
            if ($prodId <= 0) continue;
            $cantidadEntrada = isset($linea['cantidad_entrada_produccion']) && $linea['cantidad_entrada_produccion'] !== ''
                ? floatval($linea['cantidad_entrada_produccion']) : null;
            $relacionId = intval($linea['relacion_id'] ?? 0);
            $pasada = intval($linea['pasada'] ?? 0);
            if ($cantidadEntrada === null || (!$esHabilitacionGancho && $cantidadEntrada <= 0) || $cantidadEntrada < 0) {
                responder(false, "Debes indicar la cantidad que estás recibiendo de la producción #$prodId antes de guardar.");
            }
            $detalle[] = [
                'tipo' => 'produccion', 'molde_produccion_id' => $prodId,
                'derivado_id' => null, 'ensamblaje_complemento_id' => null,
                'relacion_id' => $relacionId > 0 ? $relacionId : null,
                'pasada' => $pasada > 0 ? $pasada : null,
                'codigo_qr' => trim((string)($linea['codigo_qr'] ?? '')),
                'cantidad_entrada_produccion' => $cantidadEntrada,
            ];
        } elseif ($tipo === 'derivado') {
            $derId = intval($linea['derivado_id'] ?? 0);
            if ($derId <= 0) continue;
            $detalle[] = [
                'tipo' => 'derivado', 'molde_produccion_id' => null,
                'derivado_id' => $derId, 'ensamblaje_complemento_id' => null,
            ];
        } elseif ($tipo === 'complemento') {
            $compId = intval($linea['ensamblaje_complemento_id'] ?? 0);
            if ($compId <= 0) continue;
            $detalle[] = [
                'tipo' => 'complemento', 'molde_produccion_id' => null,
                'derivado_id' => null, 'ensamblaje_complemento_id' => $compId,
            ];
        }
        // tipos desconocidos se ignoran silenciosamente
    }

    if (empty($detalle)) {
        responder(false, 'Debes vincular al menos una producción finalizada, un derivado o un complemento a este ensamblaje.');
    }
    if ($esHabilitacionGancho) {
        if (count($detalle) !== 2) {
            responder(false, 'La habilitación requiere exactamente una Pinza Palanita completa de Primera y una producción de cadenita chica de Primera.');
        }
        $categoriaHabilitacionId = 0;
        $tienePinzaPrimera = false;
        foreach ($detalle as $linea) {
            if ($linea['tipo'] !== 'complemento') continue;
            $pinza = executeQuery($conectar, "
                SELECT UPPER(COALESCE(p.codigo, '')) AS codigo, LOWER(COALESCE(cm.nombre, '')) AS categoria,
                       e.categoria_material_id,
                       (" . sqlEsMultiMoldeCompleto('e', 'p') . " OR (
                           EXISTS (
                               SELECT 1 FROM rel_ensamblaje_producto rep_pi
                               JOIN produccion pd_pi ON pd_pi.id = rep_pi.molde_produccion_id
                               JOIN molde m_pi ON m_pi.id = pd_pi.molde_id
                               WHERE rep_pi.ensamblaje_id = e.id AND rep_pi.deleted_at IS NULL
                                 AND pd_pi.deleted_at IS NULL
                                 AND LOWER(COALESCE(m_pi.nombre, '')) LIKE '%gancho pinza%'
                           )
                           AND EXISTS (
                               SELECT 1 FROM rel_ensamblaje_producto rep_click
                               JOIN material click ON click.id = rep_click.derivado_id
                               WHERE rep_click.ensamblaje_id = e.id AND rep_click.deleted_at IS NULL
                                 AND rep_click.derivado_id IS NOT NULL
                                 AND LOWER(COALESCE(click.nombre, '')) LIKE '%click de gancho%'
                           )
                       )) AS armado_completo
                FROM ensamblaje e
                JOIN producto p ON p.id = e.producto_id
                LEFT JOIN categoria_material cm ON cm.id = e.categoria_material_id
                WHERE e.id = :id AND e.deleted_at IS NULL AND e.fin IS NOT NULL
                  AND COALESCE(e.enviado_empaquetado, FALSE) = FALSE
            ", ['id' => $linea['ensamblaje_complemento_id']]);
            if (($pinza[0]['codigo'] ?? '') === 'PI'
                && str_contains((string)($pinza[0]['categoria'] ?? ''), 'primera')
                && valorBooleanoEnsamblaje($pinza[0]['armado_completo'] ?? false)) {
                $tienePinzaPrimera = true;
                $categoriaHabilitacionId = (int)($pinza[0]['categoria_material_id'] ?? 0);
                break;
            }
        }
        $tieneCadenitaPrimera = false;
        foreach ($detalle as $linea) {
            if ($linea['tipo'] !== 'produccion') continue;
            $cadenita = executeQuery($conectar, "
                SELECT LOWER(COALESCE(m.nombre, '')) AS nombre, LOWER(COALESCE(cm.nombre, '')) AS categoria
                FROM produccion pd
                JOIN molde m ON m.id = pd.molde_id
                LEFT JOIN categoria_material cm ON cm.id = pd.categoria_material_id
                WHERE pd.id = :id AND pd.deleted_at IS NULL
            ", ['id' => $linea['molde_produccion_id']]);
            if (str_contains((string)($cadenita[0]['nombre'] ?? ''), 'cadenita chica')
                && str_contains((string)($cadenita[0]['categoria'] ?? ''), 'primera')) {
                $tieneCadenitaPrimera = true;
                break;
            }
        }
        if (!$tienePinzaPrimera || !$tieneCadenitaPrimera) {
            responder(false, 'Vincula una Pinza Palanita completa de Primera (gancho + clip) y una producción de cadenita chica de Primera.');
        }
    }
    $recetaHabilitacion = [];
    if ($esHabilitacionGancho) {
        $idCadenita = 0;
        foreach ($detalle as $linea) if ($linea['tipo'] === 'produccion') { $idCadenita = (int)$linea['molde_produccion_id']; break; }
        $recetaHabilitacion = construirRecetaHabilitacionGancho($conectar, $producto_id, $idCadenita);
        if (count($recetaHabilitacion) !== 2) {
            responder(false, 'Configura en la receta de Colgador Ovalado u Osito el peso de Pinza Palanita y Cadenita Chica para calcular esta habilitación.');
        }
    }

    $detalleTieneExterno = false;
    $detalleTieneLocal = false;
    foreach ($detalle as $linea) {
        if ($linea['tipo'] === 'complemento') {
            if (componenteEnsamblajeEnviadoExterior($conectar, (int)$linea['ensamblaje_complemento_id'])) {
                $detalleTieneExterno = true;
            } else {
                $detalleTieneLocal = true;
            }
            continue;
        }
        if ($linea['tipo'] !== 'produccion') {
            $detalleTieneLocal = true;
            continue;
        }
        $envioExterno = obtenerEnvioExternoProduccion(
            $conectar,
            (int)$linea['molde_produccion_id'],
            isset($linea['pasada']) ? (int)$linea['pasada'] : null
        );
        if ($envioExterno !== null) $detalleTieneExterno = true;
        else $detalleTieneLocal = true;
    }
    if ($detalleTieneExterno && $detalleTieneLocal) {
        responder(false, 'Registra por separado los armados externos y los armados locales; no mezcles sus componentes.');
    }
    if ($destinoSeleccionado === 'externo' && !$detalleTieneExterno) {
        responder(false, 'Para registrar un retorno externo, vincula producciones o componentes enviados a externo.');
    }
    if ($destinoSeleccionado === 'local' && $detalleTieneExterno) {
        responder(false, 'El destino seleccionado es Local; quita las producciones enviadas a externo o cambia el destino.');
    }
    if ($detalleTieneExterno && !esAdministradorSesionEnsamblaje()) {
        responder(false, 'Solo un administrador puede recibir producciones enviadas a un servicio externo.');
    }
    if ($detalleTieneExterno) {
        $recetaExterna = executeQuery($conectar, "
            SELECT cardinality(COALESCE(js_configuracion_armado, ARRAY[]::jsonb[])) AS componentes
            FROM producto WHERE id = :id
        ", ['id' => $producto_id]);
        if ((int)($recetaExterna[0]['componentes'] ?? 0) <= 0) {
            responder(false, 'Configura la receta de componentes del producto antes de registrar un retorno externo.');
        }
    }
    if ($detalleTieneExterno && count(array_filter($detalle, static fn($linea) => $linea['tipo'] === 'derivado')) > 0) {
        responder(false, 'Los derivados no se pueden mezclar en el retorno externo; vincula producciones y componentes de primera enviados al exterior.');
    }
    if ($requiereMaquina && !$maquinaId && !$detalleTieneExterno) {
        responder(false, 'Este producto requiere seleccionar la máquina utilizada en Ensamblaje.');
    }

    if ($detalleTieneExterno) {
        // La mano de obra fue realizada fuera. El admin solo registra el
        // retorno; no se atribuye el ensamblaje a operarios de fábrica.
        $operariosResueltos = [];
    } else {
        try {
            $operariosResueltos = resolverOperariosEnsamblaje($conectar, $operariosInput);
        } catch (Throwable $e) {
            responder(false, $e->getMessage());
        }
        if (empty($operariosResueltos)) responder(false, 'Debes indicar al menos un operario que participó en este armado.');
    }
    if (esOperarioSesion() && !in_array((int)$_SESSION['operario_id'], array_column($operariosResueltos, 'operario_id'), true)) {
        responder(false, 'El ensamblaje debe quedar asociado al operario que inició sesión.');
    }
    $jsOperariosJson  = json_encode($operariosResueltos, JSON_UNESCAPED_UNICODE);
    $operarioRegistro = $operariosResueltos[0]['operario_id'] ?? null;

    $conectar->beginTransaction();
    try {
        if ($id === 0) {
            // ── CREACIÓN ─────────────────────────────────────────────────────
            $cambios = [[
                'campo' => 'Ensamblaje', 'valor_antes' => '(nuevo)',
                'valor_despues' => count($detalle) . ' ítem(s) vinculado(s)',
            ]];
            $movimiento   = obtenerMovimientoSesion('crear', $cambios);
            $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
            $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);
            $proveniente = $detalleTieneExterno ? 'externo' : ($esHabilitacionGancho ? 'habilitacion_gancho' : 'produccion');

            $nuevoEnsamblaje = executeQuery($conectar, " 
                INSERT INTO ensamblaje (
                    producto_id, color_id, categoria_material_id, maquina_id, operario_ortorgado, sucursal,
                    js_derivados_utilizados, js_moldes_utilizados, js_operarios,
                    created_at, js_usuario, js_historial, proveniente
                ) VALUES (
                    :producto_id, :color_id, :categoria_material_id, :maquina_id, :operario_ortorgado, :sucursal_id,
                    '[]'::jsonb, '[]'::jsonb, :js_operarios,
                    NOW(), :js_usuario, :js_historial, :proveniente
                ) RETURNING id
            ", [
                'producto_id'        => $producto_id,
                'color_id'           => $color_id,
                'categoria_material_id' => $esHabilitacionGancho ? $categoriaHabilitacionId : null,
                'maquina_id'         => $maquinaId,
                'operario_ortorgado' => $operarioRegistro,
                'sucursal_id'        => $sucursal_id,
                'js_operarios'       => $jsOperariosJson,
                'js_usuario'         => $js_session,
                'js_historial'       => $js_historial,
                'proveniente'        => $proveniente,
            ]);
            $ensamblajeId = $nuevoEnsamblaje[0]['id'] ?? null;
            if (!$ensamblajeId) throw new Exception('No se pudo crear el registro de ensamblaje.');

            if ($esHabilitacionGancho) {
                $eventoRecetaHabilitacion = json_encode([
                    'tipo' => 'configuracion_habilitacion_gancho',
                    'receta' => $recetaHabilitacion,
                    'fecha' => date('c'),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                executeNonQuery($conectar, "
                    UPDATE ensamblaje
                    SET js_historial = COALESCE(js_historial, '[]'::jsonb) || jsonb_build_array(:evento::jsonb),
                        update_at = NOW()
                    WHERE id = :id
                ", ['evento' => $eventoRecetaHabilitacion, 'id' => $ensamblajeId]);
            }

            insertarLineasEnsamblaje($conectar, $ensamblajeId, $detalle);
            foreach ($detalle as $lineaQr) {
                $codigoQr = $lineaQr['codigo_qr'] ?? '';
                if ($lineaQr['tipo'] !== 'produccion' || $codigoQr === '') continue;
                $fuenteQr = executeQuery($conectar, "
                    SELECT sucursal, molde_id, js_cantidades_salientes
                    FROM produccion WHERE id = :id AND deleted_at IS NULL FOR UPDATE
                ", ['id' => $lineaQr['molde_produccion_id']]);
                if (!$fuenteQr) throw new Exception('La producción del QR ya no está disponible.');
                $esperadoQr = sprintf('PR-%010d-%05d-%05d-%05d',
                    (int)$lineaQr['molde_produccion_id'], (int)$fuenteQr[0]['sucursal'],
                    (int)$fuenteQr[0]['molde_id'], (int)$lineaQr['pasada']);
                if (!hash_equals($esperadoQr, $codigoQr)) throw new Exception('El QR no corresponde a la pasada seleccionada.');
                $eventoQr = json_encode([
                    'codigo' => $codigoQr, 'etapa' => 'ensamblaje', 'ensamblaje_id' => (int)$ensamblajeId,
                    'pasada' => (int)$lineaQr['pasada'], 'fecha' => date('c'),
                    'usuario_id' => (int)($_SESSION['usuario_id'] ?? 0),
                    'operario_id' => (int)($_SESSION['operario_id'] ?? 0),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                executeNonQuery($conectar, "
                    UPDATE produccion
                    SET js_codigo_qr_escaneado = COALESCE(js_codigo_qr_escaneado, '[]'::jsonb) || jsonb_build_array(CAST(:evento AS jsonb)), updated_at = NOW()
                    WHERE id = :id
                ", ['evento' => $eventoQr, 'id' => $lineaQr['molde_produccion_id']]);
            }
            recalcularResumenesEnsamblaje($conectar, $ensamblajeId);

            $conectar->commit();
            responder(true, 'Ensamblaje registrado correctamente.', [
                'id' => $ensamblajeId, 'modo' => 'crear',
            ]);
        } else {
            // ── EDICIÓN (diff-based) ────────────────────────────────────────
            $actual = executeQuery($conectar, "SELECT * FROM ensamblaje WHERE id = :id FOR UPDATE", ['id' => $id]);
            if (empty($actual)) throw new Exception('Registro de ensamblaje no encontrado.');
            if (($actual[0]['proveniente'] === 'habilitacion_gancho') !== $esHabilitacionGancho) {
                throw new Exception('No puedes cambiar el tipo de un ensamblaje existente. Registra una habilitación nueva desde el modo correspondiente.');
            }
            $avancesPreviosRows = executeQuery($conectar, "SELECT array_to_json(COALESCE(js_avances_operarios, ARRAY[]::jsonb[])) AS avances_json FROM ensamblaje WHERE id = :id", ['id' => $id]);
            $avancesPrevios = json_decode((string)($avancesPreviosRows[0]['avances_json'] ?? '[]'), true) ?: [];
            if ($avancesPrevios && (int)$actual[0]['producto_id'] !== $producto_id) {
                throw new Exception('No puedes cambiar el producto de un ensamblaje que ya tiene avances registrados.');
            }
            if (!empty($actual[0]['deleted_at'])) {
                throw new Exception('No puedes editar un ensamblaje inactivo. Reactívalo primero.');
            }
            if (!empty($actual[0]['js_producto_emsamblado'])) {
                throw new Exception('Este ensamblaje ya fue marcado como complemento y no puede editarse.');
            }

            if (esOperarioSesion()) {
                $actualOperario = verificarPropiedadEnsamblaje($conectar, $id);
                if (!empty($actualOperario['fin']) || !empty($actualOperario['enviado_empaquetado'])) {
                    throw new Exception('Este ensamblaje ya finalizó. Solo un administrador puede editarlo.');
                }
            }

            // NUEVO: la restricción de "ya enviado a Empaquetado, no se
            // puede editar" solo aplica a la tablet de operario. El admin
            // (panel de escritorio) SÍ puede seguir editando para corregir
            // errores; esa edición queda registrada en js_historial con una
            // nota especial para que quede claro que fue una corrección
            // posterior al envío a empaquetado.
            $eraEnviadoEmpaquetado = !empty($actual[0]['enviado_empaquetado']);
            if ($eraEnviadoEmpaquetado && esOperarioSesion()) {
                throw new Exception('Este ensamblaje ya fue enviado a Empaquetado y no puede editarse desde la tablet. Solo puedes visualizarlo.');
            }

            // Producción / derivado: siguen viviendo en rel_ensamblaje_producto.
            $lineasActuales = executeQuery(
                $conectar,
                "SELECT * FROM rel_ensamblaje_producto WHERE ensamblaje_id = :id AND deleted_at IS NULL",
                ['id' => $id]
            );

            // Los complementos completos antiguos se reservan en el puntero;
            // los consumos parciales de recetas quedan como líneas del padre.
            $complementosActuales = executeQuery(
                $conectar,
                "SELECT ec.id AS ensamblaje_complemento_id, NULL::bigint AS rel_id,
                        EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_c
                                WHERE ev_c->>'tipo' = 'consumo_complemento' AND ev_c->>'ensamblaje_id' = :id_c::text
                                  AND COALESCE(ev_c->>'anulado','false') <> 'true') AS es_consumo,
                        EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_l
                                WHERE ev_l->>'tipo' = 'vinculo_habilitacion' AND ev_l->>'ensamblaje_id' = :id_l::text
                                  AND COALESCE(ev_l->>'anulado','false') <> 'true') AS es_link
                 FROM ensamblaje ec
                 WHERE ec.deleted_at IS NULL AND (
                    ec.ensamblaje_id_referido = :id_ref
                    OR EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_c
                               WHERE ev_c->>'tipo' = 'consumo_complemento' AND ev_c->>'ensamblaje_id' = :id_rel::text
                                 AND COALESCE(ev_c->>'anulado','false') <> 'true')
                    OR (ec.proveniente = 'habilitacion_gancho' AND EXISTS (
                        SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_l
                        WHERE ev_l->>'tipo' = 'vinculo_habilitacion' AND ev_l->>'ensamblaje_id' = :id_l_sel::text
                          AND COALESCE(ev_l->>'anulado','false') <> 'true'))
                 )",
                ['id_ref' => $id, 'id_rel' => $id, 'id_c' => $id, 'id_l' => $id, 'id_l_sel' => $id]
            );

            // Claves de comparación: "p:123" producción, "d:45" derivado,
            // "c:78" complemento.
            $clave = function ($tipo, $prodId, $derId, $compId, $relacionId = null) {
                if ($tipo === 'produccion')  return !empty($relacionId) ? "r:$relacionId" : "p:$prodId";
                if ($tipo === 'derivado')    return "d:$derId";
                return "c:$compId";
            };

            $actualesPorClave = [];
            foreach ($lineasActuales as $l) {
                if ($l['molde_produccion_id'] !== null) {
                    $tipo = 'produccion';
                } else {
                    $tipo = 'derivado';
                }
                $k = $clave($tipo, $l['molde_produccion_id'], $l['derivado_id'], null, $l['id'] ?? null);
                $actualesPorClave[$k] = [
                    'tipo' => $tipo,
                    'rel_id' => $l['id'],
                    'cantidad_entrada_produccion' => $l['cantidad_entrada_produccion'] ?? null,
                    'molde_produccion_id' => $l['molde_produccion_id'] ?? null,
                    'js_query_consulta_produccion' => $l['js_query_consulta_produccion'] ?? null,
                ];
            }
            foreach ($complementosActuales as $c) {
                $k = $clave('complemento', null, null, $c['ensamblaje_complemento_id']);
                $actualesPorClave[$k] = [
                    'tipo' => 'complemento',
                    'ensamblaje_complemento_id' => $c['ensamblaje_complemento_id'],
                    'rel_id' => $c['rel_id'] ?? null,
                    'es_consumo' => valorBooleanoEnsamblaje($c['es_consumo'] ?? false),
                    'es_link' => valorBooleanoEnsamblaje($c['es_link'] ?? false),
                ];
            }

            $nuevasPorClave = [];
            foreach ($detalle as &$detalleLinea) {
                $relacionSolicitada = intval($detalleLinea['relacion_id'] ?? 0);
                if ($relacionSolicitada > 0 && !isset($actualesPorClave["r:$relacionSolicitada"])) {
                    $detalleLinea['relacion_id'] = null;
                }
            }
            unset($detalleLinea);
            foreach ($detalle as $d) {
                $k = $clave($d['tipo'], $d['molde_produccion_id'], $d['derivado_id'], $d['ensamblaje_complemento_id'], $d['relacion_id'] ?? null);
                $nuevasPorClave[$k] = $d;
            }

            // Líneas que ya no están -> liberar (según su tipo).
            $clavesAEliminar = array_diff(array_keys($actualesPorClave), array_keys($nuevasPorClave));
            foreach ($clavesAEliminar as $k) {
                $linea = $actualesPorClave[$k];
                if ($linea['tipo'] === 'complemento') {
                    if (!empty($linea['rel_id'])) {
                        executeNonQuery($conectar, "UPDATE rel_ensamblaje_producto SET deleted_at = NOW(), update_at = NOW() WHERE id = :id", ['id' => $linea['rel_id']]);
                    } elseif (!empty($linea['es_consumo'])) {
                        executeNonQuery($conectar, "
                            UPDATE ensamblaje ec SET js_historial = (
                                SELECT COALESCE(jsonb_agg(CASE
                                    WHEN ev->>'tipo' IN ('consumo_complemento', 'vinculo_habilitacion')
                                     AND ev->>'ensamblaje_id' = :padre::text
                                    THEN ev || '{\"anulado\":true}'::jsonb ELSE ev END), '[]'::jsonb)
                                FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev
                            ), update_at = NOW()
                            WHERE ec.id = :id
                        ", ['id' => $linea['ensamblaje_complemento_id'], 'padre' => $id]);
                    } elseif (!empty($linea['es_link'])) {
                        executeNonQuery($conectar, "
                            UPDATE ensamblaje ec SET js_historial = (
                                SELECT COALESCE(jsonb_agg(CASE
                                    WHEN ev->>'tipo' = 'vinculo_habilitacion'
                                     AND ev->>'ensamblaje_id' = :padre::text
                                    THEN ev || '{\"anulado\":true}'::jsonb ELSE ev END), '[]'::jsonb)
                                FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev
                            ), update_at = NOW()
                            WHERE ec.id = :id
                        ", ['id' => $linea['ensamblaje_complemento_id'], 'padre' => $id]);
                    } else {
                        executeNonQuery(
                            $conectar,
                            "UPDATE ensamblaje SET ensamblaje_id_referido = NULL, update_at = NOW()
                             WHERE id = :id AND ensamblaje_id_referido = :padre",
                            ['id' => $linea['ensamblaje_complemento_id'], 'padre' => $id]
                        );
                    }
                } else {
                    executeNonQuery(
                        $conectar,
                        "UPDATE rel_ensamblaje_producto SET deleted_at = NOW(), update_at = NOW() WHERE id = :id",
                        ['id' => $linea['rel_id']]
                    );
                }
            }

            // Líneas nuevas -> insertar/vincular (con su validación correspondiente).
            $clavesAInsertar = array_diff(array_keys($nuevasPorClave), array_keys($actualesPorClave));
            $detalleNuevo = array_values(array_filter(
                $detalle,
                fn($d) => in_array($clave($d['tipo'], $d['molde_produccion_id'], $d['derivado_id'], $d['ensamblaje_complemento_id'], $d['relacion_id'] ?? null), $clavesAInsertar)
            ));
            if (!empty($detalleNuevo)) {
                insertarLineasEnsamblaje($conectar, $id, $detalleNuevo);
            }
            // Las líneas que se mantienen (intersección) no se tocan, EXCEPTO
            // la cantidad_entrada_produccion de las de tipo 'producción': si
            // el usuario corrigió la cantidad recibida en edición, se actualiza
            // in place (sin tocar el vínculo molde_produccion_id).
            $clavesQueSeMantienen = array_intersect(array_keys($actualesPorClave), array_keys($nuevasPorClave));
            foreach ($clavesQueSeMantienen as $k) {
                $lineaActual = $actualesPorClave[$k];
                if ($lineaActual['tipo'] !== 'produccion') continue;
                $lineaNueva = $nuevasPorClave[$k];
                $nuevaCantidad = $lineaNueva['cantidad_entrada_produccion'] ?? null;
                $cantidadActual = $lineaActual['cantidad_entrada_produccion'] ?? null;
                if ($nuevaCantidad !== null && (float)$nuevaCantidad !== (float)($cantidadActual ?? -1)) {
                    $snapshotActual = json_decode($lineaActual['js_query_consulta_produccion'] ?? '{}', true) ?: [];
                    $snapshotActual['cantidad_reservada_original'] = (float)$nuevaCantidad;
                    $pasadaActual = $snapshotActual['pasada'] ?? null;
                    $produccionActual = executeQuery($conectar, "
                        SELECT cantidad_producida_kg, js_cantidades_salientes
                        FROM produccion WHERE id = :id FOR UPDATE
                    ", ['id' => $lineaActual['molde_produccion_id']]);
                    if (empty($produccionActual)) throw new Exception('No se encontró la producción que intentas ajustar.');
                    $cantidadBaseActual = (float)($produccionActual[0]['cantidad_producida_kg'] ?? 0);
                    $salidasActuales = json_decode($produccionActual[0]['js_cantidades_salientes'] ?? '[]', true) ?: [];
                    foreach ($salidasActuales as $salidaActual) {
                        if ((string)($salidaActual['pasada'] ?? '') === (string)($pasadaActual ?? '')) {
                            $cantidadBaseActual = (float)($salidaActual['cantidad'] ?? $salidaActual['cantidad_kg'] ?? $cantidadBaseActual);
                            break;
                        }
                    }
                    $otrosConsumos = executeQuery($conectar, "
                    SELECT COALESCE(SUM(COALESCE(rep_u.cantidad_entrada_produccion, NULLIF(rep_u.js_query_consulta_produccion->>'cantidad_kg', '')::numeric, NULLIF(rep_u.js_query_consulta_produccion->>'cantidad', '')::numeric, pd_u.cantidad_producida_kg, 0)), 0)
                         + COALESCE(MAX((SELECT SUM(COALESCE(NULLIF(envio->'recepcion'->>'cantidad_merma', '')::numeric, 0))
                             FROM jsonb_array_elements(COALESCE(pd_u.js_realizado_por_fuera, '[]'::jsonb)) envio
                             WHERE envio->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
                               AND envio->>'destino' = 'externo')), 0) AS cantidad
                    FROM rel_ensamblaje_producto rep_u
                        JOIN ensamblaje e_u ON e_u.id = rep_u.ensamblaje_id
                    JOIN produccion pd_u ON pd_u.id = rep_u.molde_produccion_id
                        WHERE rep_u.molde_produccion_id = :produccion_id
                          AND rep_u.deleted_at IS NULL AND e_u.deleted_at IS NULL
                          AND COALESCE(e_u.proveniente, '') <> 'prod2_pendiente'
                          AND rep_u.js_query_consulta_produccion->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
                          AND rep_u.id <> :rel_id
                    ", [
                        'produccion_id' => $lineaActual['molde_produccion_id'],
                        'pasada' => $pasadaActual === null ? null : (string)$pasadaActual,
                        'rel_id' => $lineaActual['rel_id'],
                    ]);
                    $cantidadDisponibleEditar = max(0, $cantidadBaseActual - (float)($otrosConsumos[0]['cantidad'] ?? 0));
                    if ((float)$nuevaCantidad > $cantidadDisponibleEditar + 0.000001) {
                        throw new Exception('La nueva cantidad supera el saldo disponible de esa producción/pasada (' . number_format($cantidadDisponibleEditar, 4, '.', '') . ').');
                    }
                    executeNonQuery(
                        $conectar,
                        "UPDATE rel_ensamblaje_producto SET cantidad_entrada_produccion = :cantidad, js_query_consulta_produccion = :snapshot::jsonb, update_at = NOW() WHERE id = :id",
                        ['cantidad' => $nuevaCantidad, 'snapshot' => json_encode($snapshotActual, JSON_UNESCAPED_UNICODE), 'id' => $lineaActual['rel_id']]
                    );
                }
            }

            $cambios = [[
                'campo' => 'Ensamblaje',
                'valor_antes' => count($lineasActuales) + count($complementosActuales) . ' ítem(s)',
                'valor_despues' => count($detalle) . ' ítem(s)'
                    . ($eraEnviadoEmpaquetado ? ' (corrección de admin: el ensamblaje ya estaba enviado a Empaquetado)' : ''),
            ]];
            $movimiento   = obtenerMovimientoSesion('editar', $cambios);
            $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
            $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

            executeNonQuery($conectar, "
                UPDATE ensamblaje SET
                    producto_id         = :producto_id,
                    color_id            = :color_id,
                    maquina_id          = :maquina_id,
                    operario_ortorgado  = :operario_ortorgado,
                    sucursal             = :sucursal_id,
                    js_operarios         = :js_operarios,
                    update_at           = NOW(),
                    js_usuario          = :js_usuario,
                    js_historial        = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
                WHERE id = :id
            ", [
                'producto_id'        => $producto_id,
                'color_id'           => $color_id,
                'maquina_id'         => $maquinaId,
                'operario_ortorgado' => $operarioRegistro,
                'sucursal_id'        => $sucursal_id,
                'js_operarios'       => $jsOperariosJson,
                'js_usuario'         => $js_session,
                'js_historial'       => $js_historial,
                'id'                 => $id,
            ]);

            recalcularResumenesEnsamblaje($conectar, $id);
            if ($avancesPrevios && !empty($actual[0]['fin'])) {
                $productoAvance = executeQuery($conectar, "
                    SELECT js_configuracion_empaquetado, to_json(js_configuracion_armado) AS configuracion_armado_json
                    FROM producto WHERE id = :id
                ", ['id' => $producto_id]);
                $configSalidaAvance = json_decode((string)($productoAvance[0]['js_configuracion_empaquetado'] ?? '{}'), true) ?: [];
                $configArmadoAvance = json_decode((string)($productoAvance[0]['configuracion_armado_json'] ?? '[]'), true) ?: [];
                if (!$configArmadoAvance) throw new Exception('El producto ya tiene avances; no se puede quitar su receta de armado.');
                $unidadAvanceId = !empty($actual[0]['fin']) && !empty($actual[0]['unidad_salida_id'])
                    ? (int)$actual[0]['unidad_salida_id']
                    : (!empty($configSalidaAvance['salida_ensamblaje_unidad_medida_id'])
                        ? (int)$configSalidaAvance['salida_ensamblaje_unidad_medida_id'] : null);
                $unidadAvanceCodigo = 'kg';
                if ($unidadAvanceId) {
                    $unidadAvance = executeQuery($conectar, "SELECT nombre_corto FROM unidad_medida WHERE id = :id", ['id' => $unidadAvanceId]);
                    if ($unidadAvance) $unidadAvanceCodigo = (string)$unidadAvance[0]['nombre_corto'];
                }
                $cantidadAvanceAcumulada = !empty($actual[0]['fin'])
                    ? (float)($actual[0]['cantidad_peso_kg'] ?? 0)
                    : array_sum(array_map(static fn($avance) => (float)($avance['cantidad_salida'] ?? 0), $avancesPrevios));
                $unidadesAvance = cantidadUnidadesParaReceta($conectar, $cantidadAvanceAcumulada, $unidadAvanceId, $unidadAvanceCodigo);
                aplicarConsumoConfiguracionArmado($conectar, $id, $unidadesAvance, $configArmadoAvance, true);
            }

            $conectar->commit();
            $mensajeEdicion = $eraEnviadoEmpaquetado
                ? 'Ensamblaje actualizado correctamente. Nota: este armado ya estaba enviado a Empaquetado; revisa si el stock de empaquetado necesita ajustarse también.'
                : 'Ensamblaje actualizado correctamente.';
            responder(true, $mensajeEdicion, [
                'id' => $id, 'modo' => 'editar',
            ]);
        }
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error guardando ensamblaje: " . $e->getMessage());
        responder(false, 'No se pudo guardar el ensamblaje: ' . $e->getMessage());
    }
}
/**
 * Valida e inserta/vincula cada línea nueva:
 *   - 'produccion' y 'derivado': insertan una fila en rel_ensamblaje_producto
 *     (igual que antes).
 *   - 'complemento': NO inserta fila en rel_ensamblaje_producto. En vez de
 *     eso, hace un UPDATE atómico sobre ensamblaje.ensamblaje_id_referido
 *     del ensamblaje-complemento, condicionado a que siga libre
 *     (ensamblaje_id_referido IS NULL). Si otra transacción lo tomó
 *     primero, rowCount() = 0 y se aborta con un mensaje claro.
 */
function insertarLineasEnsamblaje($conectar, int $ensamblajeId, array $detalle): void
{
    $ensamblaje = executeQuery($conectar, "SELECT producto_id, color_id, proveniente, js_historial FROM ensamblaje WHERE id = :id", ['id' => $ensamblajeId]);
    $productoObjetivoId = intval($ensamblaje[0]['producto_id'] ?? 0);
    $colorObjetivoId = intval($ensamblaje[0]['color_id'] ?? 0);
    $contieneExterno = ($ensamblaje[0]['proveniente'] ?? '') === 'externo';
    $esHabilitacionGancho = ($ensamblaje[0]['proveniente'] ?? '') === 'habilitacion_gancho';
    $contieneLocal = false;
    if (!$contieneExterno) {
        $lineasExistentes = executeQuery($conectar, "
            SELECT 1 FROM rel_ensamblaje_producto
            WHERE ensamblaje_id = :id AND deleted_at IS NULL LIMIT 1
        ", ['id' => $ensamblajeId]);
        $contieneLocal = !empty($lineasExistentes);
    }
    foreach ($detalle as $linea) {
        if ($linea['tipo'] === 'produccion') {
            $produccionId = $linea['molde_produccion_id'];
            $relacionIdPendiente = intval($linea['relacion_id'] ?? 0);

            // Las pasadas recibidas desde Producción 2 ya tienen su fila.
            // Al guardar este armado se mueve esa misma fila desde el armado
            // temporal, sin crear un duplicado ni esperar la última pasada.
            if ($relacionIdPendiente > 0) {
                $relacionPendiente = executeQuery($conectar, "
                    SELECT rep.id, rep.ensamblaje_id AS origen_id,
                           rep.molde_produccion_id, rep.cantidad_entrada_produccion,
                           rep.unidad_entrada_id, rep.js_query_consulta_produccion,
                           origen.proveniente,
                           origen.producto_id AS producto_origen_id,
                           origen.deleted_at AS origen_deleted_at
                    FROM rel_ensamblaje_producto rep
                    JOIN ensamblaje origen ON origen.id = rep.ensamblaje_id
                    WHERE rep.id = :relacion_id
                      AND rep.molde_produccion_id = :produccion_id
                      AND rep.deleted_at IS NULL
                    FOR UPDATE OF rep, origen
                ", [
                    'relacion_id' => $relacionIdPendiente,
                    'produccion_id' => $produccionId,
                ]);
                if (empty($relacionPendiente)
                    || ($relacionPendiente[0]['proveniente'] ?? '') !== 'prod2_pendiente'
                    || !empty($relacionPendiente[0]['origen_deleted_at'])) {
                    throw new Exception("La pasada de la producción #$produccionId ya no está disponible para vincular.");
                }
                $esCadenitaCompartida = false;
                if ($esHabilitacionGancho) {
                    $origenCadenita = executeQuery($conectar, "
                        SELECT LOWER(COALESCE(m.nombre, '')) AS molde,
                               LOWER(COALESCE(cm.nombre, '')) AS categoria
                        FROM produccion pd
                        JOIN molde m ON m.id = pd.molde_id
                        LEFT JOIN categoria_material cm ON cm.id = pd.categoria_material_id
                        WHERE pd.id = :id AND pd.deleted_at IS NULL
                    ", ['id' => $produccionId]);
                    $esCadenitaCompartida = str_contains((string)($origenCadenita[0]['molde'] ?? ''), 'cadenita chica')
                        && str_contains((string)($origenCadenita[0]['categoria'] ?? ''), 'primera');
                    if (!$esCadenitaCompartida) {
                        throw new Exception('Para habilitar gancho + cadenita, vincula una pasada de cadenita chica de Primera.');
                    }
                } elseif ((int)$relacionPendiente[0]['producto_origen_id'] !== $productoObjetivoId) {
                    throw new Exception("La pasada de la producción #$produccionId pertenece a otro producto.");
                }
                $origenId = (int)$relacionPendiente[0]['origen_id'];
                $produccionBloqueada = executeQuery($conectar, "SELECT id FROM produccion WHERE id = :id FOR UPDATE", ['id' => $produccionId]);
                if (empty($produccionBloqueada)) throw new Exception("La producción #$produccionId ya no existe.");
                $snapshotOrigen = json_decode($relacionPendiente[0]['js_query_consulta_produccion'] ?? '{}', true) ?: [];
                $pasadaOrigen = $snapshotOrigen['pasada'] ?? null;
                $envioExterno = obtenerEnvioExternoProduccion($conectar, $produccionId, $pasadaOrigen === null ? null : (int)$pasadaOrigen);
                if ($envioExterno !== null) {
                    if (!esAdministradorSesionEnsamblaje()) throw new Exception('Solo un administrador puede recibir producciones enviadas a un servicio externo.');
                    if (!empty($envioExterno['recepcion'])) throw new Exception("La pasada externa de la producción #$produccionId ya fue recibida.");
                    $contieneExterno = true;
                } else {
                    $contieneLocal = true;
                }
                if ($contieneExterno && $contieneLocal) {
                    throw new Exception('No se pueden mezclar componentes de ensamblaje local y externo en el mismo armado.');
                }
                $baseDisponible = (float)($relacionPendiente[0]['cantidad_entrada_produccion']
                    ?? $snapshotOrigen['cantidad_kg'] ?? $snapshotOrigen['cantidad'] ?? $snapshotOrigen['cantidad_kg'] ?? 0);
                $consumido = executeQuery($conectar, "
                    SELECT COALESCE(SUM(COALESCE(rep_u.cantidad_entrada_produccion, NULLIF(rep_u.js_query_consulta_produccion->>'cantidad_kg', '')::numeric, NULLIF(rep_u.js_query_consulta_produccion->>'cantidad', '')::numeric, pd_u.cantidad_producida_kg, 0)), 0)
                         + COALESCE(MAX((SELECT SUM(COALESCE(NULLIF(envio->'recepcion'->>'cantidad_merma', '')::numeric, 0))
                             FROM jsonb_array_elements(COALESCE(pd_u.js_realizado_por_fuera, '[]'::jsonb)) envio
                             WHERE envio->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
                               AND envio->>'destino' = 'externo')), 0) AS cantidad
                    FROM rel_ensamblaje_producto rep_u
                    JOIN ensamblaje e_u ON e_u.id = rep_u.ensamblaje_id
                    JOIN produccion pd_u ON pd_u.id = rep_u.molde_produccion_id
                    WHERE rep_u.molde_produccion_id = :produccion_id
                      AND rep_u.deleted_at IS NULL AND e_u.deleted_at IS NULL
                      AND COALESCE(e_u.proveniente, '') <> 'prod2_pendiente'
                      AND rep_u.js_query_consulta_produccion->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
                ", ['produccion_id' => $produccionId, 'pasada' => $pasadaOrigen === null ? null : (string)$pasadaOrigen]);
                $cantidadYaUsada = (float)($consumido[0]['cantidad'] ?? 0);
                $cantidadDisponible = max(0, $baseDisponible - $cantidadYaUsada);
                $cantidadUsar = (float)$linea['cantidad_entrada_produccion'];
                if ($esCadenitaCompartida) {
                    if ($cantidadDisponible <= 0.000001) throw new Exception("La pasada de cadenita chica #$produccionId ya no tiene saldo disponible.");
                    // La pasada de Producción 2 pertenece a un producto de origen,
                    // pero la cadenita es inventario neutro compartible. Se crea
                    // un vínculo de capacidad sin consumir; los avances pesados
                    // registrarán el consumo real de forma incremental.
                    $snapshotOrigen['produccion_id'] = $produccionId;
                    $snapshotOrigen['pasada'] = $pasadaOrigen;
                    $snapshotOrigen['cantidad_kg'] = 0;
                    $snapshotOrigen['cantidad_consumida'] = 0;
                    $snapshotOrigen['cantidad_reservada_original'] = $cantidadDisponible;
                    $snapshotOrigen['cantidad_producida_original'] = $baseDisponible;
                    executeNonQuery($conectar, "
                        INSERT INTO rel_ensamblaje_producto (
                            ensamblaje_id, molde_produccion_id, js_query_consulta_produccion,
                            cantidad_entrada_produccion, unidad_entrada_id, created_at
                        ) VALUES (
                            :ensamblaje_id, :produccion_id, :snapshot,
                            0, :unidad_id, NOW()
                        )
                    ", [
                        'ensamblaje_id' => $ensamblajeId,
                        'produccion_id' => $produccionId,
                        'snapshot' => json_encode($snapshotOrigen, JSON_UNESCAPED_UNICODE),
                        'unidad_id' => $relacionPendiente[0]['unidad_entrada_id'],
                    ]);
                    continue;
                }
                if ($cantidadUsar > $cantidadDisponible + 0.000001) {
                    throw new Exception("La producción #$produccionId solo tiene " . number_format($cantidadDisponible, 4, '.', '') . ' disponible para esta pasada.');
                }
                $tieneReceta = executeQuery($conectar, "
                    SELECT EXISTS (
                        SELECT 1 FROM ensamblaje e
                        JOIN producto p ON p.id = e.producto_id
                        JOIN produccion pd ON pd.id = :produccion_id
                        JOIN molde m ON m.id = pd.molde_id
                        WHERE e.id = :ensamblaje_id AND EXISTS (
                            SELECT 1 FROM unnest(COALESCE(p.js_configuracion_armado, ARRAY[]::jsonb[])) r(item)
                            WHERE (COALESCE(r.item->>'tipo_componente', 'molde') = 'molde'
                                   AND NULLIF(r.item->>'molde_id', '')::bigint = m.id)
                               OR (r.item->>'tipo_componente' = 'producto'
                                   AND EXISTS (
                                       SELECT 1 FROM jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) a
                                       WHERE NULLIF(a->>'producto_id', '')::bigint = NULLIF(r.item->>'producto_id', '')::bigint
                                   ))
                        )
                    ) AS valor
                ", ['produccion_id' => $produccionId, 'ensamblaje_id' => $ensamblajeId]);
                if (!valorBooleanoEnsamblaje($tieneReceta[0]['valor'] ?? false) && abs($cantidadUsar - $cantidadDisponible) > 0.000001) {
                    throw new Exception('Este producto no tiene configuración de armado para consumo parcial; se debe usar toda la producción/pasada.');
                }

                $snapshotOrigen['produccion_id'] = $produccionId;
                $snapshotOrigen['pasada'] = $pasadaOrigen;
                $snapshotOrigen['cantidad_kg'] = $cantidadUsar;
                $snapshotOrigen['cantidad_consumida'] = $cantidadUsar;
                $snapshotConsumo = json_encode($snapshotOrigen, JSON_UNESCAPED_UNICODE);
                executeNonQuery($conectar, "
                    INSERT INTO rel_ensamblaje_producto (
                        ensamblaje_id, molde_produccion_id, js_query_consulta_produccion,
                        cantidad_entrada_produccion, unidad_entrada_id, created_at
                    ) VALUES (
                        :ensamblaje_id, :produccion_id, :snapshot,
                        :cantidad, :unidad_id, NOW()
                    )
                ", [
                    'ensamblaje_id' => $ensamblajeId,
                    'produccion_id' => $produccionId,
                    'snapshot' => $snapshotConsumo,
                    'cantidad' => $cantidadUsar,
                    'unidad_id' => $relacionPendiente[0]['unidad_entrada_id'],
                ]);

                if ($cantidadUsar >= $cantidadDisponible - 0.000001) {
                    executeNonQuery($conectar, "UPDATE rel_ensamblaje_producto SET deleted_at = NOW(), update_at = NOW() WHERE id = :id", ['id' => $relacionIdPendiente]);
                    $restantesOrigen = executeQuery($conectar, "
                        SELECT id FROM rel_ensamblaje_producto
                        WHERE ensamblaje_id = :origen_id AND deleted_at IS NULL LIMIT 1
                    ", ['origen_id' => $origenId]);
                    if (empty($restantesOrigen)) {
                        executeNonQuery($conectar, "UPDATE ensamblaje SET deleted_at = NOW(), update_at = NOW() WHERE id = :origen_id AND proveniente = 'prod2_pendiente'", ['origen_id' => $origenId]);
                    } else {
                        recalcularResumenesEnsamblaje($conectar, $origenId);
                    }
                }
                continue;
            }

            $prod = executeQuery(
                $conectar,
                "SELECT id, fecha_hora_fin, deleted_at, enviado_ensamblaje, pases_finalizados, js_cantidades_salientes, js_realizado_por_fuera, cantidad_producida_kg FROM produccion WHERE id = :id FOR UPDATE",
                ['id' => $produccionId]
            );
            if (empty($prod)) {
                throw new Exception("La producción #$produccionId ya no existe.");
            }
            $configObjetivo = executeQuery($conectar, "
                SELECT x.item, receta.item AS receta_item
                FROM produccion pd
                JOIN molde m ON m.id = pd.molde_id
                CROSS JOIN LATERAL jsonb_array_elements(COALESCE(m.js_producto, '[]'::jsonb)) rel
                JOIN producto pr ON pr.id = :producto_id
                JOIN producto fuente ON fuente.id = NULLIF(rel->>'producto_id', '')::bigint
                LEFT JOIN LATERAL jsonb_array_elements(COALESCE(fuente.js_configuracion, '[]'::jsonb)) x(item)
                  ON NULLIF(x.item->>'molde_id', '')::bigint = m.id
                LEFT JOIN LATERAL unnest(COALESCE(pr.js_configuracion_armado, ARRAY[]::jsonb[])) receta(item)
                  ON (COALESCE(receta.item->>'tipo_componente', 'molde') = 'molde'
                      AND NULLIF(receta.item->>'molde_id', '')::bigint = m.id)
                  OR (receta.item->>'tipo_componente' = 'producto'
                      AND NULLIF(rel->>'producto_id', '')::bigint = NULLIF(receta.item->>'producto_id', '')::bigint)
                WHERE pd.id = :produccion_id
                  AND ((NULLIF(rel->>'producto_id', '')::bigint = pr.id AND x.item IS NOT NULL)
                       OR receta.item IS NOT NULL)
                LIMIT 1
            ", ['produccion_id' => $produccionId, 'producto_id' => $productoObjetivoId]);
            if (empty($configObjetivo) && $esHabilitacionGancho) {
                $recetaIntermedia = recetaHabilitacionDesdeHistorial($ensamblaje[0]['js_historial'] ?? '[]');
                $moldeRows = executeQuery($conectar, "SELECT molde_id FROM produccion WHERE id = :id", ['id' => $produccionId]);
                $moldeId = (int)($moldeRows[0]['molde_id'] ?? 0);
                foreach ($recetaIntermedia as $parte) {
                    if (($parte['tipo_componente'] ?? 'molde') === 'molde' && (int)($parte['molde_id'] ?? 0) === $moldeId) {
                        $parteJson = json_encode($parte, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        $configObjetivo = [['item' => $parteJson, 'receta_item' => $parteJson]];
                        break;
                    }
                }
            }
            if (empty($configObjetivo)) {
                throw new Exception("El molde de la producción #$produccionId no está configurado para el producto que intentas ensamblar.");
            }
            $configObjetivoItem = json_decode($configObjetivo[0]['receta_item'] ?? '[]', true)
                ?: (json_decode($configObjetivo[0]['item'] ?? '[]', true) ?: []);
            $configProduccionItem = json_decode($configObjetivo[0]['item'] ?? '[]', true) ?: [];
            if (strtolower(trim($configObjetivoItem['necesita_ensamblaje'] ?? 'sí')) === 'no') {
                throw new Exception("El molde de la producción #$produccionId está configurado para pasar directo a empaquetado.");
            }
            if (!empty($prod[0]['deleted_at'])) {
                throw new Exception("La producción #$produccionId está inactiva.");
            }
            if (empty($prod[0]['fecha_hora_fin'])) {
                throw new Exception("La producción #$produccionId aún no ha finalizado su corrida.");
            }
            $pasadaSolicitada = intval($linea['pasada'] ?? 0);
            $salidas = json_decode($prod[0]['js_cantidades_salientes'] ?? '[]', true);
            if (!is_array($salidas)) $salidas = [];
            $salidaSolicitada = null;
            if ($pasadaSolicitada > 0) {
                foreach ($salidas as $salida) {
                    if (intval($salida['pasada'] ?? 0) === $pasadaSolicitada) {
                        $salidaSolicitada = $salida;
                        break;
                    }
                }
                if ($salidaSolicitada === null) {
                    throw new Exception("La pasada $pasadaSolicitada de la producción #$produccionId ya no existe.");
                }
            }
            $enviosExternos = json_decode($prod[0]['js_realizado_por_fuera'] ?? '[]', true) ?: [];
            $envioExterno = null;
            foreach ($enviosExternos as $registroEnvio) {
                if ((int)($registroEnvio['pasada'] ?? 0) === $pasadaSolicitada
                    && strtolower((string)($registroEnvio['destino'] ?? '')) === 'externo') {
                    $envioExterno = $registroEnvio;
                    break;
                }
            }
            if ($envioExterno !== null) {
                if (!esAdministradorSesionEnsamblaje()) throw new Exception('Solo un administrador puede recibir producciones enviadas a un servicio externo.');
                if (!empty($envioExterno['recepcion'])) throw new Exception("La pasada externa de la producción #$produccionId ya fue recibida.");
                $contieneExterno = true;
            } else {
                $contieneLocal = true;
            }
            if ($contieneExterno && $contieneLocal) {
                throw new Exception('No se pueden mezclar componentes de ensamblaje local y externo en el mismo armado.');
            }
            if (empty($prod[0]['enviado_ensamblaje']) && empty($prod[0]['pases_finalizados']) && $salidaSolicitada === null) {
                throw new Exception("La producción #$produccionId aún no fue pasada a ensamblaje desde Producción.");
            }

            $cantidadBase = (float)($salidaSolicitada['cantidad'] ?? $salidaSolicitada['cantidad_kg'] ?? $prod[0]['cantidad_producida_kg'] ?? 0);
            $consumoExistente = executeQuery($conectar, "
                SELECT COALESCE(SUM(COALESCE(rep_u.cantidad_entrada_produccion, NULLIF(rep_u.js_query_consulta_produccion->>'cantidad_kg', '')::numeric, NULLIF(rep_u.js_query_consulta_produccion->>'cantidad', '')::numeric, pd_u.cantidad_producida_kg, 0)), 0)
                     + COALESCE(MAX((SELECT SUM(COALESCE(NULLIF(envio->'recepcion'->>'cantidad_merma', '')::numeric, 0))
                         FROM jsonb_array_elements(COALESCE(pd_u.js_realizado_por_fuera, '[]'::jsonb)) envio
                         WHERE envio->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
                           AND envio->>'destino' = 'externo')), 0) AS cantidad
                FROM rel_ensamblaje_producto rep_u
                JOIN ensamblaje e_u ON e_u.id = rep_u.ensamblaje_id
                JOIN produccion pd_u ON pd_u.id = rep_u.molde_produccion_id
                WHERE rep_u.molde_produccion_id = :produccion_id
                  AND rep_u.deleted_at IS NULL AND e_u.deleted_at IS NULL
                  AND COALESCE(e_u.proveniente, '') <> 'prod2_pendiente'
                  AND rep_u.js_query_consulta_produccion->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
                  AND e_u.id <> :ensamblaje_id
            ", [
                'produccion_id' => $produccionId,
                'pasada' => $pasadaSolicitada > 0 ? (string)$pasadaSolicitada : null,
                'ensamblaje_id' => $ensamblajeId,
            ]);
            $disponibleActual = max(0, $cantidadBase - (float)($consumoExistente[0]['cantidad'] ?? 0));
            $cantidadSolicitada = (float)$linea['cantidad_entrada_produccion'];
            if ($cantidadSolicitada > $disponibleActual + 0.000001) {
                throw new Exception("La producción #$produccionId solo tiene " . number_format($disponibleActual, 4, '.', '') . ' disponible para esta pasada.');
            }
            if (!$esHabilitacionGancho && empty($configObjetivo[0]['receta_item']) && abs($cantidadSolicitada - $disponibleActual) > 0.000001) {
                throw new Exception('Este producto no tiene configuración de armado para consumo parcial; se debe usar toda la producción/pasada.');
            }

            $snapshotRows = executeQuery(
                $conectar,
                "SELECT
                     t1.id AS produccion_id,
                     mo.nombre AS molde_nombre,
                     t1.cantidad_producida_kg AS cantidad_kg,
                     t1.fecha_hora_fin,
                     (SELECT producto_id FROM ensamblaje WHERE id = :ensamblaje_id) AS producto_id,
                     t1.color_id,
                     co.nombre AS color_nombre_verif,
                     cm.nombre AS categoria_material_nombre_verif
                 FROM produccion t1
                 LEFT JOIN molde mo ON mo.id = t1.molde_id
                 LEFT JOIN color co ON co.id = t1.color_id
                 LEFT JOIN categoria_material cm ON cm.id = t1.categoria_material_id
                 WHERE t1.id = :id",
                ['id' => $produccionId, 'ensamblaje_id' => $ensamblajeId]
            );
            $snapshot = json_encode($snapshotRows[0] ?? ['produccion_id' => $produccionId], JSON_UNESCAPED_UNICODE);
            if ($pasadaSolicitada > 0) {
                $snapshotData = json_decode($snapshot, true) ?: [];
                $snapshotData['pasada'] = $pasadaSolicitada;
                $snapshotData['cantidad_producida_original'] = $salidaSolicitada['cantidad'] ?? $salidaSolicitada['cantidad_kg'] ?? null;
                $snapshotData['cantidad_kg'] = $linea['cantidad_entrada_produccion'] ?? null;
                if ($esHabilitacionGancho) $snapshotData['cantidad_reservada_original'] = $disponibleActual;
                $snapshotData['fecha'] = $salidaSolicitada['fecha'] ?? ($snapshotData['fecha_hora_fin'] ?? null);
                $snapshot = json_encode($snapshotData, JSON_UNESCAPED_UNICODE);
            }
            if ($pasadaSolicitada <= 0) {
                $snapshotData = json_decode($snapshot, true) ?: [];
                $snapshotData['cantidad_producida_original'] = $prod[0]['cantidad_producida_kg'] ?? null;
                $snapshotData['cantidad_kg'] = $linea['cantidad_entrada_produccion'] ?? null;
                if ($esHabilitacionGancho) $snapshotData['cantidad_reservada_original'] = $disponibleActual;
                $snapshot = json_encode($snapshotData, JSON_UNESCAPED_UNICODE);
            }

            // La cantidad recibida se expresa en la MISMA unidad configurada
            // como salida de esa producción para este producto (la que ya
            // se usa para mostrar "cantidad_kg" en el modal), así la
            // comparación contra pd.cantidad_producida_kg tiene sentido.
            $unidadEntradaId = !empty($configProduccionItem['salida_produccion_unidad_medida_id'])
                ? intval($configProduccionItem['salida_produccion_unidad_medida_id'])
                : (!empty($configObjetivoItem['unidad_id']) ? intval($configObjetivoItem['unidad_id']) : null);
            $cantidadEntradaProduccion = $linea['cantidad_entrada_produccion'] ?? null;

            executeNonQuery($conectar, "
                INSERT INTO rel_ensamblaje_producto (
                    ensamblaje_id, molde_produccion_id, js_query_consulta_produccion,
                    cantidad_entrada_produccion, unidad_entrada_id,
                    created_at
                ) VALUES (
                    :ensamblaje_id, :molde_produccion_id, :snapshot,
                    :cantidad_entrada_produccion, :unidad_entrada_id,
                    NOW()
                )
            ", [
                'ensamblaje_id'        => $ensamblajeId,
                'molde_produccion_id'  => $produccionId,
                'snapshot'             => $snapshot,
                'cantidad_entrada_produccion' => $cantidadEntradaProduccion,
                'unidad_entrada_id'    => $unidadEntradaId,
            ]);
        } elseif ($linea['tipo'] === 'derivado') {
            // derivado_id apunta a material.id (material.derivado = TRUE)
            $derivadoId = $linea['derivado_id'];
            $derivado = executeQuery(
                $conectar,
                "SELECT id FROM material WHERE id = :id AND derivado = TRUE AND deleted_at IS NULL",
                ['id' => $derivadoId]
            );
            if (empty($derivado)) {
                throw new Exception("El derivado #$derivadoId no existe, está inactivo, o ya no es un material de tipo derivado.");
            }

            executeNonQuery($conectar, "
                INSERT INTO rel_ensamblaje_producto (
                    ensamblaje_id, derivado_id, created_at
                ) VALUES (
                    :ensamblaje_id, :derivado_id, NOW()
                )
            ", [
                'ensamblaje_id' => $ensamblajeId,
                'derivado_id'   => $derivadoId,
            ]);
        } elseif ($linea['tipo'] === 'complemento') {
            // tipo === 'complemento' -> se marca directo en
            // ensamblaje.ensamblaje_id_referido del ensamblaje-complemento.
            $complementoId = $linea['ensamblaje_complemento_id'];

            if ($complementoId == $ensamblajeId) {
                throw new Exception("Un ensamblaje no puede complementarse a sí mismo.");
            }

            $comp = executeQuery(
                $conectar,
                "SELECT ec.id, ec.fin, ec.deleted_at, ec.proveniente, ec.js_producto_emsamblado, ec.js_historial, ec.ensamblaje_id_referido,
                        array_to_json(COALESCE(ec.js_avances_operarios, ARRAY[]::jsonb[])) AS avances_json,
                        pc.codigo AS producto_codigo,
                        " . sqlEsMultiMoldeCompleto('ec', 'pc') . " AS es_multi_molde_completo,
                        ec.categoria_material_id, cm.nombre AS categoria_material_nombre,
                        COALESCE(ec.color_id, own.color_id) AS color_id
                 FROM ensamblaje ec
                 LEFT JOIN producto pc ON pc.id = ec.producto_id
                 LEFT JOIN categoria_material cm ON cm.id = ec.categoria_material_id
                 LEFT JOIN LATERAL (
                    SELECT pd.color_id
                    FROM rel_ensamblaje_producto rep
                    JOIN produccion pd ON pd.id = rep.molde_produccion_id
                    WHERE rep.ensamblaje_id = ec.id AND rep.deleted_at IS NULL
                    LIMIT 1
                 ) own ON true
                 WHERE ec.id = :id
                 FOR UPDATE OF ec",
                ['id' => $complementoId]
            );
            if (empty($comp)) {
                throw new Exception("El ensamblaje complemento #$complementoId ya no existe.");
            }
            if (!empty($comp[0]['deleted_at'])) {
                throw new Exception("El ensamblaje complemento #$complementoId está inactivo.");
            }
            $esHabilitacionCompartida = ($comp[0]['proveniente'] ?? '') === 'habilitacion_gancho';
            if (empty($comp[0]['fin']) && !$esHabilitacionCompartida) {
                throw new Exception("El ensamblaje complemento #$complementoId aún no ha finalizado.");
            }
            if (empty($comp[0]['fin']) && $esHabilitacionCompartida) {
                $avancesHabilitacion = json_decode((string)($comp[0]['avances_json'] ?? '[]'), true) ?: [];
                $kgHabilitados = 0.0;
                foreach ($avancesHabilitacion as $avanceHabilitacion) {
                    if (($avanceHabilitacion['tipo'] ?? '') === 'habilitacion'
                        && in_array(strtoupper((string)($avanceHabilitacion['unidad_salida_codigo'] ?? 'KG')), ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true)) {
                        $kgHabilitados += (float)($avanceHabilitacion['cantidad_salida'] ?? 0);
                    }
                }
                $consumidoHabilitacion = executeQuery($conectar, "
                    SELECT COALESCE(SUM(NULLIF(ev->>'cantidad', '')::numeric), 0) AS cantidad
                    FROM jsonb_array_elements(COALESCE((SELECT js_historial FROM ensamblaje WHERE id = :id), '[]'::jsonb)) ev
                    JOIN ensamblaje destino ON destino.id = NULLIF(ev->>'ensamblaje_id', '')::bigint
                    WHERE ev->>'tipo' = 'consumo_complemento'
                      AND COALESCE(ev->>'anulado', 'false') <> 'true' AND destino.deleted_at IS NULL
                ", ['id' => $complementoId]);
                $saldoHabilitacion = max(0, $kgHabilitados - (float)($consumidoHabilitacion[0]['cantidad'] ?? 0));
                if ($saldoHabilitacion <= 0.000001) {
                    throw new Exception("La habilitación #$complementoId aún no tiene avances pesados disponibles para usar.");
                }
            }
            $esPinzaParaHabilitar = $esHabilitacionGancho && $productoObjetivoId > 0
                && strtoupper((string)($comp[0]['producto_codigo'] ?? '')) === 'PI';
            if (!$esPinzaParaHabilitar && valorBooleanoEnsamblaje($comp[0]['es_multi_molde_completo'] ?? false)) {
                throw new Exception("El ensamblaje #$complementoId ya reúne todos los moldes de su producto y debe pasar a Empaquetado.");
            }
            if (stripos((string)($comp[0]['categoria_material_nombre'] ?? ''), 'primera') === false) {
                throw new Exception("El ensamblaje complemento #$complementoId no es de Primera Categoría.");
            }
            $componenteMarcadoExterior = componenteEnsamblajeEnviadoExterior($conectar, $complementoId);
            if ($contieneExterno && !$componenteMarcadoExterior) {
                throw new Exception("El complemento #$complementoId no está marcado para enviarse al exterior.");
            }
            if (!$contieneExterno && $componenteMarcadoExterior) {
                throw new Exception("El complemento #$complementoId está destinado al exterior; cambia el destino del armado a Externo.");
            }
            $esHabilitacionSql = $esHabilitacionGancho ? 'TRUE' : 'FALSE';
            $compatibilidad = executeQuery($conectar, "
                SELECT (($esHabilitacionSql
                        AND UPPER(COALESCE(pc.codigo, '')) = 'PI'
                        AND UPPER(COALESCE(pt.codigo, '')) = 'PI')
                       OR (ec.proveniente = 'habilitacion_gancho'
                        AND UPPER(COALESCE(pc.codigo, '')) = 'PI'
                        AND UPPER(COALESCE(pt.codigo, '')) IN ('COS', 'COV'))
                       OR " . sqlEsComplementoCompatible('ec', 'pc', 'pt') . ") AS compatible
                FROM ensamblaje ec
                JOIN producto pc ON pc.id = ec.producto_id
                JOIN producto pt ON pt.id = :producto_objetivo_id
                WHERE ec.id = :complemento_id
            ", ['producto_objetivo_id' => $productoObjetivoId, 'complemento_id' => $complementoId]);
            if (empty($compatibilidad) || !valorBooleanoEnsamblaje($compatibilidad[0]['compatible'] ?? false)) {
                throw new Exception("El ensamblaje #$complementoId no está configurado como complemento para el producto que intentas armar.");
            }
            if ($colorObjetivoId <= 0 || intval($comp[0]['color_id'] ?? 0) !== $colorObjetivoId) {
                throw new Exception("El color del ensamblaje complemento #$complementoId no coincide con el color del producto que se está armando.");
            }
            if (!empty($comp[0]['js_producto_emsamblado']) && strtoupper((string)($comp[0]['producto_codigo'] ?? '')) !== 'PI') {
                $marcadoPara = json_decode($comp[0]['js_producto_emsamblado'], true) ?: [];
                if (intval($marcadoPara['producto_id'] ?? 0) !== $productoObjetivoId
                    || intval($marcadoPara['color_id'] ?? 0) !== $colorObjetivoId) {
                    throw new Exception("El ensamblaje complemento #$complementoId está reservado para otro producto o color.");
                }
            }
            if (!$esHabilitacionCompartida && !empty($comp[0]['ensamblaje_id_referido']) && intval($comp[0]['ensamblaje_id_referido']) !== $ensamblajeId) {
                throw new Exception("El ensamblaje complemento #$complementoId ya está vinculado a otro armado activo.");
            }

            if ($esHabilitacionCompartida) {
                $eventoVinculo = json_encode([
                    'tipo' => 'vinculo_habilitacion',
                    'ensamblaje_id' => $ensamblajeId,
                    'fecha' => date('c'),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                executeNonQuery($conectar, "
                    UPDATE ensamblaje
                    SET js_historial = COALESCE(js_historial, '[]'::jsonb) || :evento::jsonb, update_at = NOW()
                    WHERE id = :complemento_id AND deleted_at IS NULL
                ", ['evento' => $eventoVinculo, 'complemento_id' => $complementoId]);
            } else {
                // Para los complementos ordinarios, el puntero conserva la
                // exclusividad histórica. Las habilitaciones usan el ledger
                // de consumos para permitir saldo compartido entre armados.
                $filas = executeNonQuery($conectar, "
                    UPDATE ensamblaje
                    SET ensamblaje_id_referido = :ensamblaje_id, update_at = NOW()
                    WHERE id = :complemento_id AND ensamblaje_id_referido IS NULL
                ", [
                    'ensamblaje_id'  => $ensamblajeId,
                    'complemento_id' => $complementoId,
                ]);
                if ($filas === 0) {
                    throw new Exception("El ensamblaje complemento #$complementoId ya fue tomado por otro armado justo ahora. Vuelve a intentarlo.");
                }
            }
        }
    }
    if ($contieneExterno) {
        if (!esAdministradorSesionEnsamblaje()) throw new Exception('Solo un administrador puede registrar la recepción de un ensamblaje externo.');
        executeNonQuery($conectar, "UPDATE ensamblaje SET proveniente = 'externo', update_at = NOW() WHERE id = :id", ['id' => $ensamblajeId]);
    }
}
/**
 * Recalcula js_moldes_utilizados / js_derivados_utilizados como resúmenes
 * de conveniencia a partir del detalle activo real en
 * rel_ensamblaje_producto. El resumen de complementos YA NO se guarda como
 * columna (no existe js_complementos_utilizados en la tabla): se calcula
 * al vuelo en listarEnsamblajes()/obtenerEnsamblaje() vía
 * subquerySelectComplementosUtilizados().
 */
function recalcularResumenesEnsamblaje($conectar, int $ensamblajeId): void
{
    $moldes = executeQuery($conectar, "
        SELECT rep.id AS relacion_id,
            rep.molde_produccion_id AS produccion_id, mo.nombre AS molde_nombre,
            COALESCE(
                NULLIF(rep.js_query_consulta_produccion->>'cantidad_kg', '')::numeric,
                rep.cantidad_entrada_produccion,
                pd.cantidad_producida_kg
            ) AS cantidad_kg,
            NULLIF(rep.js_query_consulta_produccion->>'pasada', '')::integer AS pasada,
            pd.fecha, pd.color_id,
            co.nombre AS color_nombre,
            pd.categoria_material_id,
            cm.nombre AS categoria_material_nombre,
            COALESCE(upv.nombre_corto, 'KG') AS unidad_produccion_codigo,
            rep.cantidad_entrada_produccion,
            COALESCE(ue.nombre_corto, upv.nombre_corto, 'KG') AS unidad_entrada_codigo
        FROM rel_ensamblaje_producto rep
        JOIN produccion pd ON pd.id = rep.molde_produccion_id
        JOIN ensamblaje e ON e.id = rep.ensamblaje_id
        LEFT JOIN molde mo ON mo.id = pd.molde_id
        LEFT JOIN categoria_material cm ON cm.id = pd.categoria_material_id
        LEFT JOIN color co ON co.id = pd.color_id
        LEFT JOIN producto pr ON pr.id = e.producto_id
        LEFT JOIN LATERAL jsonb_array_elements(pr.js_configuracion) AS x(item)
            ON (x.item->>'molde_id')::bigint = mo.id
        LEFT JOIN LATERAL (SELECT CASE
            WHEN split_part(pd.unico_molde_producto, '-', 2) = pr.id::text THEN COALESCE(pd.js_configuracion_moment, x.item)
            ELSE x.item END AS item) cfg ON true
        LEFT JOIN unidad_medida upv ON upv.id = NULLIF(cfg.item->>'salida_produccion_unidad_medida_id','')::bigint
        LEFT JOIN unidad_medida ue ON ue.id = rep.unidad_entrada_id
        WHERE rep.ensamblaje_id = :id AND rep.deleted_at IS NULL AND rep.molde_produccion_id IS NOT NULL
        ORDER BY rep.id
    ", ['id' => $ensamblajeId]);

    $derivados = executeQuery($conectar, "
        SELECT rep.derivado_id, dv.nombre AS derivado_nombre
        FROM rel_ensamblaje_producto rep
        LEFT JOIN material dv ON dv.id = rep.derivado_id
        WHERE rep.ensamblaje_id = :id AND rep.deleted_at IS NULL AND rep.derivado_id IS NOT NULL
    ", ['id' => $ensamblajeId]);

    // La categoría del ARMADO es la categoría de sus producciones vinculadas,
    // solo si todas coinciden. Si hay categorías mixtas (o ninguna
    // producción, ej. armado hecho solo con derivados), queda NULL: ese
    // armado no puede complementar ni recibir complementos hasta que la
    // categoría quede definida sin ambigüedad.
    $categoriasDistintas = array_unique(array_filter(
        array_column($moldes, 'categoria_material_id'),
        fn($v) => $v !== null
    ));
    $categoriaMaterialId = count($categoriasDistintas) === 1 ? reset($categoriasDistintas) : null;

    executeNonQuery($conectar, "
        UPDATE ensamblaje SET
            js_moldes_utilizados    = :moldes,
            js_derivados_utilizados = :derivados,
            categoria_material_id   = :categoria_material_id
        WHERE id = :id
    ", [
        'id'        => $ensamblajeId,
        'moldes'    => json_encode($moldes, JSON_UNESCAPED_UNICODE),
        'derivados' => json_encode($derivados, JSON_UNESCAPED_UNICODE),
        'categoria_material_id' => $categoriaMaterialId,
    ]);
}
// Soft delete: desactiva el ensamblaje, sus líneas activas de
// rel_ensamblaje_producto (producción/derivado) Y libera los complementos
// que tuviera tomados (ensamblaje_id_referido = NULL en esos otros
// ensamblajes).
//
// NUEVO: la restricción de "ya está en Empaquetado, no se puede
// desactivar" solo aplica a la tablet de operario. El admin sí puede
// desactivar un ensamblaje aunque ya haya sido enviado a Empaquetado
// (por ejemplo, para corregir un error), y recibe un aviso extra
// recordándole revisar el stock de empaquetado, ya que desactivar el
// ensamblaje NO revierte automáticamente lo que ya se generó allá.
function eliminarEnsamblaje()
{
    $conectar = conectar_oll_BD();
    $id = intval($_POST['id'] ?? 0);
    if (!$id) responder(false, 'ID inválido.');

    $existe = executeQuery($conectar, "SELECT id, deleted_at, fin, enviado_empaquetado, js_producto_emsamblado FROM ensamblaje WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de ensamblaje no encontrado.');
    if (!empty($existe[0]['deleted_at'])) responder(false, 'Este registro ya estaba inactivo.');

    if (esOperarioSesion()) {
        verificarPropiedadEnsamblaje($conectar, $id);
        if (!empty($existe[0]['fin']) || !empty($existe[0]['enviado_empaquetado'])) {
            responder(false, 'Este ensamblaje ya finalizó. Solo un administrador puede eliminarlo.');
        }
    }

    if (!empty($existe[0]['js_producto_emsamblado'])) {
        responder(false, 'Este ensamblaje ya fue marcado como complemento y no puede desactivarse.');
    }
    $eraEnviadoEmpaquetado = !empty($existe[0]['enviado_empaquetado']);
    if ($eraEnviadoEmpaquetado && esOperarioSesion()) {
        responder(false, 'Este ensamblaje ya fue enviado a Empaquetado y no puede desactivarse desde la tablet.');
    }

    $conectar->beginTransaction();
    try {
        executeNonQuery(
            $conectar,
            "UPDATE rel_ensamblaje_producto SET deleted_at = NOW(), update_at = NOW()
             WHERE ensamblaje_id = :id AND deleted_at IS NULL",
            ['id' => $id]
        );

        // Libera los ensamblajes-complemento que este armado tenía tomados.
        executeNonQuery(
            $conectar,
            "UPDATE ensamblaje SET ensamblaje_id_referido = NULL, update_at = NOW() WHERE ensamblaje_id_referido = :id",
            ['id' => $id]
        );

        $cambios = [[
            'campo' => 'Estado', 'valor_antes' => 'Activo',
            'valor_despues' => 'Inactivo (producciones/complementos liberados)'
                . ($eraEnviadoEmpaquetado ? ' — corrección de admin: ya estaba enviado a Empaquetado' : ''),
        ]];
        $movimiento   = obtenerMovimientoSesion('desactivar', $cambios);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        executeNonQuery(
            $conectar,
            "UPDATE ensamblaje SET
                deleted_at   = NOW(),
                update_at    = NOW(),
                js_usuario   = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id",
            ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]
        );

        $conectar->commit();
        $mensajeFinal = $eraEnviadoEmpaquetado
            ? 'Ensamblaje desactivado correctamente. Nota: este registro ya había sido enviado a Empaquetado; revisa si el stock de empaquetado generado a partir de él necesita corregirse también.'
            : 'Ensamblaje desactivado correctamente. Las producciones y complementos vinculados quedaron libres.';
        responder(true, $mensajeFinal);
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error desactivando ensamblaje: " . $e->getMessage());
        responder(false, 'No se pudo desactivar el ensamblaje: ' . $e->getMessage());
    }
}

// Restaura el ensamblaje y las líneas que fueron desactivadas junto con él.
// Si alguna producción ya fue "atrapada" por otro ensamblaje mientras
// tanto, se aborta para no duplicar el uso.
//
// NOTA: los complementos que este ensamblaje tenía tomados se liberaron
// (ensamblaje_id_referido = NULL) al desactivar y NO se re-vinculan
// automáticamente al reactivar, porque no queda registro de cuáles eran
// (a diferencia de rel_ensamblaje_producto, que preserva la fila con
// deleted_at). Si necesitas conservar ese historial para poder
// re-vincularlos automáticamente, dímelo y lo resolvemos guardando ese
// dato en js_historial o en una columna aparte.
function reactivarEnsamblaje()
{
    if (esOperarioSesion()) responder(false, 'Solo un administrador puede reactivar ensamblajes.');
    $conectar = conectar_oll_BD();
    $id = intval($_POST['id'] ?? 0);
    if (!$id) responder(false, 'ID inválido.');

    $existe = executeQuery($conectar, "SELECT id, deleted_at FROM ensamblaje WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de ensamblaje no encontrado.');
    if (empty($existe[0]['deleted_at'])) responder(false, 'Este registro ya estaba activo.');

    $conectar->beginTransaction();
    try {
        $lineas = executeQuery(
            $conectar,
            "SELECT * FROM rel_ensamblaje_producto WHERE ensamblaje_id = :id AND deleted_at IS NOT NULL",
            ['id' => $id]
        );

        foreach ($lineas as $linea) {
            if (!empty($linea['molde_produccion_id'])) {
                $pid = (int)$linea['molde_produccion_id'];
                $produccionRestaurar = executeQuery($conectar, "
                    SELECT cantidad_producida_kg, js_cantidades_salientes
                    FROM produccion WHERE id = :id FOR UPDATE
                ", ['id' => $pid]);
                if (empty($produccionRestaurar)) throw new Exception("No se puede reactivar: la producción #$pid ya no existe.");
                $snapshotRestaurar = json_decode($linea['js_query_consulta_produccion'] ?? '{}', true) ?: [];
                $pasadaRestaurar = $snapshotRestaurar['pasada'] ?? null;
                $cantidadBaseRestaurar = (float)($snapshotRestaurar['cantidad_producida_original'] ?? $produccionRestaurar[0]['cantidad_producida_kg'] ?? 0);
                $salidasRestaurar = json_decode($produccionRestaurar[0]['js_cantidades_salientes'] ?? '[]', true) ?: [];
                foreach ($salidasRestaurar as $salidaRestaurar) {
                    if ((string)($salidaRestaurar['pasada'] ?? '') === (string)($pasadaRestaurar ?? '')) {
                        $cantidadBaseRestaurar = (float)($salidaRestaurar['cantidad'] ?? $salidaRestaurar['cantidad_kg'] ?? $cantidadBaseRestaurar);
                        break;
                    }
                }
                $otrosRestaurados = executeQuery($conectar, "
                    SELECT COALESCE(SUM(COALESCE(rep_o.cantidad_entrada_produccion,
                        NULLIF(rep_o.js_query_consulta_produccion->>'cantidad_kg', '')::numeric,
                        NULLIF(rep_o.js_query_consulta_produccion->>'cantidad', '')::numeric,
                        pd_o.cantidad_producida_kg, 0)), 0) AS cantidad
                    FROM rel_ensamblaje_producto rep_o
                    JOIN ensamblaje e_o ON e_o.id = rep_o.ensamblaje_id
                    JOIN produccion pd_o ON pd_o.id = rep_o.molde_produccion_id
                    WHERE rep_o.molde_produccion_id = :pid AND rep_o.deleted_at IS NULL
                      AND e_o.deleted_at IS NULL AND rep_o.ensamblaje_id <> :eid
                      AND COALESCE(e_o.proveniente, '') <> 'prod2_pendiente'
                      AND rep_o.js_query_consulta_produccion->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
                ", ['pid' => $pid, 'eid' => $id, 'pasada' => $pasadaRestaurar === null ? null : (string)$pasadaRestaurar]);
                $cantidadRestaurar = (float)($linea['cantidad_entrada_produccion'] ?? $snapshotRestaurar['cantidad_kg'] ?? $cantidadBaseRestaurar);
                $saldoRestaurar = max(0, $cantidadBaseRestaurar - (float)($otrosRestaurados[0]['cantidad'] ?? 0));
                if ($cantidadRestaurar > $saldoRestaurar + 0.000001) {
                    throw new Exception("No se puede reactivar: la producción #$pid solo tiene " . number_format($saldoRestaurar, 4, '.', '') . ' disponible para esta pasada.');
                }
            }
        }

        executeNonQuery(
            $conectar,
            "UPDATE rel_ensamblaje_producto SET deleted_at = NULL, update_at = NOW() WHERE ensamblaje_id = :id AND deleted_at IS NOT NULL",
            ['id' => $id]
        );

        $cambios = [[
            'campo' => 'Estado', 'valor_antes' => 'Inactivo', 'valor_despues' => 'Activo',
        ]];
        $movimiento   = obtenerMovimientoSesion('reactivar', $cambios);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        executeNonQuery(
            $conectar,
            "UPDATE ensamblaje SET
                deleted_at   = NULL,
                update_at    = NOW(),
                js_usuario   = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id",
            ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]
        );

        $conectar->commit();
        responder(true, 'Ensamblaje reactivado correctamente. Nota: si tenía complementos vinculados, deberás volver a agregarlos manualmente en edición.');
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error reactivando ensamblaje: " . $e->getMessage());
        responder(false, 'No se pudo reactivar el ensamblaje: ' . $e->getMessage());
    }
}

/** Un avance se pesa en las unidades de sus componentes vinculados, que
 * pueden ser distintas de la unidad de salida del producto final. */
function buscarUnidadesAvanceEnsamblaje(int $id): void
{
    if ($id <= 0) responder(false, 'ID inválido.');
    $conectar = conectar_oll_BD();
    $ensamblaje = executeQuery($conectar, "SELECT id FROM ensamblaje WHERE id = :id AND deleted_at IS NULL", ['id' => $id]);
    if (!$ensamblaje) responder(false, 'Registro de ensamblaje no encontrado.');
    verificarPropiedadEnsamblaje($conectar, $id);

    $unidades = executeQuery($conectar, "
        SELECT DISTINCT u.id, u.nombre_corto AS codigo, u.nombre
        FROM rel_ensamblaje_producto rep
        JOIN unidad_medida u ON u.id = rep.unidad_entrada_id AND u.deleted_at IS NULL
        WHERE rep.ensamblaje_id = :id_produccion AND rep.deleted_at IS NULL
          AND rep.molde_produccion_id IS NOT NULL
        UNION
        SELECT DISTINCT u.id, u.nombre_corto AS codigo, u.nombre
        FROM ensamblaje ec
        JOIN unidad_medida u ON u.id = ec.unidad_salida_id AND u.deleted_at IS NULL
        WHERE ec.ensamblaje_id_referido = :id_complemento AND ec.deleted_at IS NULL
        ORDER BY codigo
    ", ['id_produccion' => $id, 'id_complemento' => $id]);

    if (!$unidades) {
        $salida = executeQuery($conectar, "
            SELECT u.id, u.nombre_corto AS codigo, u.nombre
            FROM ensamblaje e
            JOIN producto p ON p.id = e.producto_id
            JOIN unidad_medida u ON u.id = NULLIF(p.js_configuracion_empaquetado->>'salida_ensamblaje_unidad_medida_id', '')::bigint
            WHERE e.id = :id AND u.deleted_at IS NULL
        ", ['id' => $id]);
        $unidades = $salida;
    }
    if (!$unidades) responder(false, 'Vincula componentes con unidad de medida antes de registrar un avance.');
    responder(true, 'OK', ['unidades_avance' => $unidades]);
}

function claveRecetaEnsamblaje(string $tipo, int $id): string
{
    return ($tipo === 'producto' ? 'producto:' : 'molde:') . $id;
}

function pesoRecetaComponenteGramos(array $componente): float
{
    $cantidad = (float)($componente['cantidad_a_utilizar'] ?? 0);
    $unidad = strtoupper(trim((string)($componente['unidad_me'] ?? '')));
    if ($cantidad <= 0) return 0;
    if (in_array($unidad, ['KG', 'KGS', 'KILOGRAMO', 'KILOGRAMOS'], true)) return $cantidad * 1000;
    if (in_array($unidad, ['G', 'GR', 'GRAMO', 'GRAMOS'], true)) return $cantidad;
    $peso = (float)($componente['peso_molde'] ?? 0);
    if ($peso <= 0) return 0;
    if (in_array(strtoupper((string)($componente['unidad_peso_molde'] ?? 'GRAMOS')), ['KG', 'KILOGRAMO', 'KILOGRAMOS'], true)) $peso *= 1000;
    return $cantidad * $peso;
}

/** Devuelve la receta compartida (Pinza + cadenita chica) guardada en el historial. */
function recetaHabilitacionDesdeHistorial($historial): array
{
    $eventos = is_array($historial) ? $historial : (json_decode((string)$historial, true) ?: []);
    foreach (array_reverse($eventos) as $evento) {
        if (($evento['tipo'] ?? '') === 'configuracion_habilitacion_gancho'
            && is_array($evento['receta'] ?? null)) return $evento['receta'];
    }
    return [];
}

/** Toma las dos piezas comunes de la receta final de Ovalado/Osito. */
function construirRecetaHabilitacionGancho(PDO $conectar, int $productoPinzaId, int $produccionCadenitaId): array
{
    $fuente = executeQuery($conectar, "
        SELECT pd.molde_id, to_json(p.js_configuracion_armado) AS js_configuracion_armado
        FROM produccion pd
        JOIN producto p ON UPPER(p.codigo) IN ('COS', 'COV') AND p.activo = TRUE
        WHERE pd.id = :produccion_id AND pd.deleted_at IS NULL
    ", ['produccion_id' => $produccionCadenitaId]);
    foreach ($fuente as $fila) {
        $moldeCadenitaId = (int)$fila['molde_id'];
        $recetaFinal = is_string($fila['js_configuracion_armado'] ?? null)
            ? (json_decode($fila['js_configuracion_armado'], true) ?: []) : ($fila['js_configuracion_armado'] ?? []);
        if (!is_array($recetaFinal)) continue;
        $pinza = null;
        $cadenita = null;
        foreach ($recetaFinal as $parte) {
            if (!is_array($parte)) continue;
            $tipo = ($parte['tipo_componente'] ?? 'molde') === 'producto' ? 'producto' : 'molde';
            $id = (int)($tipo === 'producto' ? ($parte['producto_id'] ?? 0) : ($parte['molde_id'] ?? 0));
            if ($tipo === 'producto' && $id === $productoPinzaId) $pinza = $parte;
            if ($tipo === 'molde' && $id === $moldeCadenitaId) $cadenita = $parte;
        }
        if ($pinza && $cadenita
            && pesoRecetaComponenteGramos($pinza) > 0
            && pesoRecetaComponenteGramos($cadenita) > 0) return [$pinza, $cadenita];
    }
    return [];
}

function cantidadComponenteParaAvance(array $componente, float $equivalentes, string $unidadFuente): float
{
    $cantidad = (float)($componente['cantidad_receta'] ?? 0) * $equivalentes;
    $unidadReceta = strtoupper(trim((string)($componente['unidad_receta'] ?? 'UND')));
    $unidadFuente = strtoupper(trim($unidadFuente));
    $esKg = static fn(string $u): bool => in_array($u, ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true);
    $esGr = static fn(string $u): bool => in_array($u, ['G','GR','GRAMO','GRAMOS'], true);
    $esPesoReceta = $esKg($unidadReceta) || $esGr($unidadReceta);
    $esPesoFuente = $esKg($unidadFuente) || $esGr($unidadFuente);
    if ($esPesoReceta) {
        $gramos = $esKg($unidadReceta) ? $cantidad * 1000 : $cantidad;
        if ($esKg($unidadFuente)) return $gramos / 1000;
        if ($esGr($unidadFuente)) return $gramos;
        $pesoPieza = (float)($componente['peso_por_pieza_g'] ?? 0);
        if ($pesoPieza <= 0) throw new RuntimeException('Configura el peso por pieza para convertir la receta a unidades.');
        return $gramos / $pesoPieza;
    }
    if (in_array($unidadReceta, ['DOC','DOCENA','DOCENAS'], true)) $cantidad *= 12;
    if (!$esPesoFuente) return $cantidad;
    $pesoPieza = (float)($componente['peso_por_pieza_g'] ?? 0);
    if ($pesoPieza <= 0) throw new RuntimeException('Configura el peso por pieza para convertir las unidades a peso.');
    $gramos = $cantidad * $pesoPieza;
    return $esKg($unidadFuente) ? $gramos / 1000 : $gramos;
}

function buscarComponenteEnRecetaAvance(array $receta, string $tipo, int $componenteId): ?array
{
    foreach ($receta as $componente) {
        $tipoReceta = ($componente['tipo_componente'] ?? 'molde') === 'producto' ? 'producto' : 'molde';
        $idReceta = (int)($tipoReceta === 'producto' ? ($componente['producto_id'] ?? 0) : ($componente['molde_id'] ?? 0));
        if ($tipoReceta === $tipo && $idReceta === $componenteId) return $componente;
    }
    return null;
}

/** Devuelve las materias reservadas y las salidas parciales todavía disponibles
 * para crear el siguiente prearmado. */
function obtenerComponentesDisponiblesParaAvance(PDO $conectar, int $ensamblajeId, array $avances, bool $bloquear = false): array
{
    $padre = executeQuery($conectar, "
        SELECT e.producto_id, e.proveniente, e.js_historial, UPPER(COALESCE(p.codigo, '')) AS producto_codigo,
               to_json(p.js_configuracion_armado) AS receta_json
        FROM ensamblaje e JOIN producto p ON p.id = e.producto_id
        WHERE e.id = :id
    ", ['id' => $ensamblajeId]);
    if (!$padre) throw new RuntimeException('No se encontró la receta del producto.');
    $receta = json_decode((string)($padre[0]['receta_json'] ?? '[]'), true) ?: [];
    if (($padre[0]['proveniente'] ?? '') === 'habilitacion_gancho') {
        $receta = recetaHabilitacionDesdeHistorial($padre[0]['js_historial'] ?? '[]');
    }
    if (!$receta) {
        if (($padre[0]['proveniente'] ?? '') !== 'habilitacion_gancho'
            && ($padre[0]['producto_codigo'] ?? '') === 'PI') return [];
        throw new RuntimeException('Configura la receta de armado del producto para calcular los consumos por peso.');
    }
    $componentes = [];

    $lineas = executeQuery($conectar, "
        SELECT rep.id AS relacion_id, rep.molde_produccion_id, rep.cantidad_entrada_produccion,
               rep.unidad_entrada_id, rep.js_query_consulta_produccion,
               pd.molde_id, pd.cantidad_producida_kg, pd.js_cantidades_salientes,
               mo.nombre AS componente_nombre, u.nombre_corto AS unidad_codigo,
               u.nombre AS unidad_nombre, mo.js_producto
        FROM rel_ensamblaje_producto rep
        JOIN produccion pd ON pd.id = rep.molde_produccion_id
        LEFT JOIN molde mo ON mo.id = pd.molde_id
        LEFT JOIN unidad_medida u ON u.id = rep.unidad_entrada_id
        WHERE rep.ensamblaje_id = :id AND rep.deleted_at IS NULL
          AND rep.molde_produccion_id IS NOT NULL
        ORDER BY rep.id
        " . ($bloquear ? 'FOR UPDATE OF rep, pd' : ''), ['id' => $ensamblajeId]);

    foreach ($lineas as $linea) {
        $config = buscarComponenteEnRecetaAvance($receta, 'molde', (int)$linea['molde_id']);
        $tipoComponente = 'molde';
        $idComponente = (int)$linea['molde_id'];
        if (!$config) {
            $asociaciones = json_decode((string)($linea['js_producto'] ?? '[]'), true) ?: [];
            foreach ($asociaciones as $asociacion) {
                $productoAsociado = (int)($asociacion['producto_id'] ?? 0);
                $configAsociado = buscarComponenteEnRecetaAvance($receta, 'producto', $productoAsociado);
                if ($configAsociado) { $config = $configAsociado; $tipoComponente = 'producto'; $idComponente = $productoAsociado; break; }
            }
        }
        if (!$config) continue;
        $pesoGramos = pesoRecetaComponenteGramos($config);
        $snapshot = json_decode((string)($linea['js_query_consulta_produccion'] ?? '{}'), true) ?: [];
        $pasada = $snapshot['pasada'] ?? null;
        $base = (float)($linea['cantidad_producida_kg'] ?? 0);
        $salidas = json_decode((string)($linea['js_cantidades_salientes'] ?? '[]'), true) ?: [];
        foreach ((array)$salidas as $salida) {
            if ((string)($salida['pasada'] ?? '') === (string)($pasada ?? '')) {
                $base = (float)($salida['cantidad'] ?? $salida['cantidad_kg'] ?? $base);
                break;
            }
        }
        $reservado = (float)($snapshot['cantidad_reservada_original'] ?? $linea['cantidad_entrada_produccion'] ?? $base);
        $otros = executeQuery($conectar, "
            SELECT COALESCE(SUM(COALESCE(rep2.cantidad_entrada_produccion,
                    NULLIF(rep2.js_query_consulta_produccion->>'cantidad_kg', '')::numeric,
                    NULLIF(rep2.js_query_consulta_produccion->>'cantidad', '')::numeric,
                    pd2.cantidad_producida_kg, 0)), 0) AS cantidad
            FROM rel_ensamblaje_producto rep2
            JOIN ensamblaje e2 ON e2.id = rep2.ensamblaje_id
            JOIN produccion pd2 ON pd2.id = rep2.molde_produccion_id
            WHERE rep2.molde_produccion_id = :produccion_id AND rep2.id <> :rel_id
              AND rep2.deleted_at IS NULL AND e2.deleted_at IS NULL
              AND COALESCE(e2.proveniente, '') <> 'prod2_pendiente'
              AND rep2.js_query_consulta_produccion->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
        ", ['produccion_id' => (int)$linea['molde_produccion_id'], 'rel_id' => (int)$linea['relacion_id'], 'pasada' => $pasada === null ? null : (string)$pasada]);
        $capacidad = min($reservado, max(0, $base - (float)($otros[0]['cantidad'] ?? 0)));
        $clave = 'p:' . (int)$linea['relacion_id'];
        $usadoPropio = 0.0;
        foreach ($avances as $avance) foreach ((array)($avance['componentes_consumidos'] ?? []) as $uso) {
            if (($uso['source_key'] ?? '') === $clave) $usadoPropio += (float)($uso['cantidad'] ?? 0);
        }
        $componentes[] = [
            'source_key' => $clave, 'source_type' => 'produccion', 'relacion_id' => (int)$linea['relacion_id'],
            'componente_key' => claveRecetaEnsamblaje($tipoComponente, $idComponente),
            'componente_nombre' => (string)($config['componente'] ?? $config['molde'] ?? $linea['componente_nombre']),
            'peso_g_por_unidad' => $pesoGramos, 'peso_por_pieza_g' => (float)($config['peso_molde'] ?? 0)
                * (in_array(strtoupper((string)($config['unidad_peso_molde'] ?? 'GRAMOS')), ['KG', 'KILOGRAMO', 'KILOGRAMOS'], true) ? 1000 : 1),
            'cantidad_receta' => (float)($config['cantidad_a_utilizar'] ?? 0),
            'unidad_receta' => (string)($config['unidad_me'] ?? ''),
            'cantidad_reservada_original' => $reservado,
            'cantidad_consumida_ensamblaje' => $usadoPropio,
            'cantidad_disponible' => max(0, $capacidad - $usadoPropio),
            'unidad_codigo' => (string)($linea['unidad_codigo'] ?? ''), 'unidad_nombre' => (string)($linea['unidad_nombre'] ?? ''),
            'nombre' => ($linea['componente_nombre'] ?? 'Molde') . ' · Producción #' . (int)$linea['molde_produccion_id']
                . (!empty($snapshot['pasada']) ? ' · Pasada ' . (int)$snapshot['pasada'] : ''),
            'detalle' => number_format(max(0, $capacidad - $usadoPropio), 4, '.', '') . ' ' . ($linea['unidad_codigo'] ?? ''),
            'disabled' => $capacidad - $usadoPropio <= 0.000001,
            'motivo' => $capacidad - $usadoPropio <= 0.000001 ? 'Sin saldo disponible.' : ($pesoGramos <= 0 ? 'Sin peso para avance en kg; puedes registrar el avance en UND si corresponde.' : ''),
        ];
    }

    $complementos = executeQuery($conectar, "
        SELECT ec.id, ec.producto_id, ec.cantidad_peso_kg, ec.unidad_salida_id, ec.fin,
               ec.js_historial, ec.proveniente,
               array_to_json(COALESCE(ec.js_avances_operarios, ARRAY[]::jsonb[])) AS avances_json,
               to_json(p.js_configuracion_armado) AS receta_json,
               p.codigo, p.descripcion,
               COALESCE(u.nombre_corto, 'kg') AS unidad_codigo,
               COALESCE(u.nombre, 'kilogramos') AS unidad_nombre
        FROM ensamblaje ec
        JOIN producto p ON p.id = ec.producto_id
        LEFT JOIN unidad_medida u ON u.id = ec.unidad_salida_id
        WHERE ec.deleted_at IS NULL AND (
            ec.ensamblaje_id_referido = :id_ref
            OR (ec.ensamblaje_id_referido IS NULL AND EXISTS (
                SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev
                WHERE ev->>'tipo' = 'consumo_complemento' AND ev->>'ensamblaje_id' = :id_hist::text
                  AND COALESCE(ev->>'anulado','false') <> 'true'
            ))
            OR (ec.proveniente = 'habilitacion_gancho' AND EXISTS (
                SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_v
                JOIN ensamblaje destino ON destino.id = NULLIF(ev_v->>'ensamblaje_id', '')::bigint
                WHERE ev_v->>'tipo' = 'vinculo_habilitacion' AND ev_v->>'ensamblaje_id' = :id_vinculo::text
                  AND COALESCE(ev_v->>'anulado','false') <> 'true' AND destino.deleted_at IS NULL
            ))
        )
        ORDER BY ec.id
        " . ($bloquear ? 'FOR UPDATE OF ec' : ''), ['id_ref' => $ensamblajeId, 'id_hist' => $ensamblajeId, 'id_vinculo' => $ensamblajeId]);
    foreach ($complementos as $comp) {
        if (($comp['proveniente'] ?? '') === 'habilitacion_gancho') {
            $configFuente = recetaHabilitacionDesdeHistorial($comp['js_historial'] ?? '[]');
            if (!$configFuente) $configFuente = json_decode((string)($comp['receta_json'] ?? '[]'), true) ?: [];
            $avancesFuente = json_decode((string)($comp['avances_json'] ?? '[]'), true) ?: [];
            $componentesPeso = [];
            $composicion = [];
            foreach ($configFuente as $parte) {
                if (!is_array($parte) || (float)($parte['cantidad_a_utilizar'] ?? 0) <= 0) continue;
                $tipoParte = ($parte['tipo_componente'] ?? 'molde') === 'producto' ? 'producto' : 'molde';
                $idParte = (int)($tipoParte === 'producto' ? ($parte['producto_id'] ?? 0) : ($parte['molde_id'] ?? 0));
                if ($idParte <= 0) continue;
                $claveParte = claveRecetaEnsamblaje($tipoParte, $idParte);
                $pesoParte = pesoRecetaComponenteGramos($parte);
                if ($pesoParte <= 0) continue;
                $componentesPeso[$claveParte] = $pesoParte;
                $composicion[] = $claveParte;
            }
            $composicionAvances = [];
            $pesoSalidaGramos = 0.0;
            foreach ($avancesFuente as $avanceFuente) {
                if (($avanceFuente['tipo'] ?? '') !== 'habilitacion') continue;
                $composicionAvances = array_merge($composicionAvances, (array)($avanceFuente['composicion'] ?? []));
                if ((float)($avanceFuente['peso_g_por_unidad'] ?? 0) > 0) $pesoSalidaGramos = (float)$avanceFuente['peso_g_por_unidad'];
            }
            if ($composicionAvances) $composicion = array_values(array_intersect(array_unique($composicionAvances), array_keys($componentesPeso)));
            $pesoComponentes = array_intersect_key($componentesPeso, array_flip($composicion));
            $pesoTotalComposicion = array_sum($pesoComponentes);
            if ($pesoSalidaGramos <= 0) $pesoSalidaGramos = $pesoTotalComposicion;
            $historialFuente = json_decode((string)($comp['js_historial'] ?? '[]'), true) ?: [];
            $usadoTotal = 0.0;
            $usadoPropio = 0.0;
            $estadoPadres = [];
            foreach ($historialFuente as $eventoFuente) {
                if (($eventoFuente['tipo'] ?? '') !== 'consumo_complemento' || !empty($eventoFuente['anulado'])) continue;
                $idPadreFuente = (int)($eventoFuente['ensamblaje_id'] ?? 0);
                if ($idPadreFuente <= 0) continue;
                if (!array_key_exists($idPadreFuente, $estadoPadres)) {
                    $padreActivo = executeQuery($conectar, "SELECT deleted_at FROM ensamblaje WHERE id = :id", ['id' => $idPadreFuente]);
                    $estadoPadres[$idPadreFuente] = !empty($padreActivo) && empty($padreActivo[0]['deleted_at']);
                }
                if (!$estadoPadres[$idPadreFuente]) continue;
                $usadoTotal += (float)($eventoFuente['cantidad'] ?? 0);
                if ($idPadreFuente === $ensamblajeId) $usadoPropio += (float)($eventoFuente['cantidad'] ?? 0);
            }
            $cantidadBaseHabilitacion = (float)($comp['cantidad_peso_kg'] ?? 0);
            if (empty($comp['fin'])) {
                $cantidadBaseHabilitacion = 0.0;
                foreach ($avancesFuente as $avanceFuente) {
                    if (($avanceFuente['tipo'] ?? '') === 'habilitacion'
                        && in_array(strtoupper((string)($avanceFuente['unidad_salida_codigo'] ?? 'KG')), ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true)) {
                        $cantidadBaseHabilitacion += (float)($avanceFuente['cantidad_salida'] ?? 0);
                    }
                }
            }
            $disponibleHabilitacion = max(0, $cantidadBaseHabilitacion - $usadoTotal);
            $componentes[] = [
                'source_key' => 'h:' . (int)$comp['id'], 'source_type' => 'habilitacion',
                'habilitacion_id' => (int)$comp['id'], 'composicion' => $composicion,
                'pesos_componentes_g' => $pesoComponentes, 'peso_g_por_unidad' => $pesoSalidaGramos,
                'peso_por_pieza_g' => $pesoSalidaGramos,
                'equivalentes_disponibles' => $pesoSalidaGramos > 0 ? $disponibleHabilitacion * 1000 / $pesoSalidaGramos : 0,
                'cantidad_disponible' => $disponibleHabilitacion,
                'cantidad_receta' => 1, 'unidad_receta' => 'UND',
                'unidad_codigo' => 'KG', 'unidad_nombre' => 'kilogramos',
                'nombre' => 'Habilitación gancho + cadenita · Armado #' . (int)$comp['id'],
                'detalle' => number_format($disponibleHabilitacion, 4, '.', '') . ' kg disponibles',
                'disabled' => $disponibleHabilitacion <= 0.000001 || $pesoSalidaGramos <= 0 || !$composicion,
                'motivo' => !$composicion || $pesoSalidaGramos <= 0 ? 'La habilitación no tiene una receta con pesos completos.' : ($disponibleHabilitacion <= 0.000001 ? 'Sin saldo disponible.' : ''),
                'usado_propio' => $usadoPropio,
            ];
            continue;
        }
        $config = buscarComponenteEnRecetaAvance($receta, 'producto', (int)$comp['producto_id']);
        if (!$config) continue;
        $pesoGramos = pesoRecetaComponenteGramos($config);
        $historial = json_decode((string)($comp['js_historial'] ?? '[]'), true) ?: [];
        $usadoTotal = 0.0;
        $usadoPropio = 0.0;
        $estadoPadres = [];
        foreach ($historial as $evento) {
            if (($evento['tipo'] ?? '') !== 'consumo_complemento' || !empty($evento['anulado'])) continue;
            $cantidadUsada = (float)($evento['cantidad'] ?? 0);
            $idPadre = (int)($evento['ensamblaje_id'] ?? 0);
            if ($idPadre <= 0) continue;
            if (!array_key_exists($idPadre, $estadoPadres)) {
                $padreActivo = executeQuery($conectar, "SELECT deleted_at FROM ensamblaje WHERE id = :id", ['id' => $idPadre]);
                $estadoPadres[$idPadre] = !empty($padreActivo) && empty($padreActivo[0]['deleted_at']);
            }
            if (!$estadoPadres[$idPadre]) continue;
            $usadoTotal += $cantidadUsada;
            if ($idPadre === $ensamblajeId) $usadoPropio += $cantidadUsada;
        }
        $cantidadDisponible = max(0, (float)$comp['cantidad_peso_kg'] - $usadoTotal);
        $componentes[] = [
            'source_key' => 'c:' . (int)$comp['id'], 'source_type' => 'complemento', 'complemento_id' => (int)$comp['id'],
            'componente_key' => claveRecetaEnsamblaje('producto', (int)$comp['producto_id']),
            'componente_nombre' => (string)($config['componente'] ?? $config['producto'] ?? $comp['descripcion']),
            'peso_g_por_unidad' => $pesoGramos, 'peso_por_pieza_g' => (float)($config['peso_molde'] ?? 0)
                * (in_array(strtoupper((string)($config['unidad_peso_molde'] ?? 'GRAMOS')), ['KG', 'KILOGRAMO', 'KILOGRAMOS'], true) ? 1000 : 1),
            'cantidad_receta' => (float)($config['cantidad_a_utilizar'] ?? 0), 'unidad_receta' => (string)($config['unidad_me'] ?? ''),
            'cantidad_disponible' => $cantidadDisponible, 'unidad_codigo' => (string)$comp['unidad_codigo'],
            'unidad_nombre' => (string)$comp['unidad_nombre'],
            'nombre' => trim((string)$comp['codigo'] . ' - ' . (string)$comp['descripcion']) . ' · Armado #' . (int)$comp['id'],
            'detalle' => number_format($cantidadDisponible, 4, '.', '') . ' ' . $comp['unidad_codigo'],
            'disabled' => $cantidadDisponible <= 0.000001, 'motivo' => $cantidadDisponible <= 0.000001 ? 'Sin saldo disponible.' : ($pesoGramos <= 0 ? 'Sin peso para avance en kg; puedes registrar el avance en UND si corresponde.' : ''),
            'usado_propio' => $usadoPropio,
        ];
    }

    foreach ($avances as $avance) {
        $secuencia = (int)($avance['secuencia'] ?? 0);
        $masaPorUnidad = (float)($avance['peso_g_por_unidad'] ?? 0);
        if ($secuencia <= 0 || $masaPorUnidad <= 0) continue;
        $usado = 0.0;
        foreach ($avances as $otro) foreach ((array)($otro['componentes_consumidos'] ?? []) as $uso) {
            if (($uso['source_key'] ?? '') === 'a:' . $secuencia) $usado += (float)($uso['cantidad'] ?? 0);
        }
        $disponible = max(0, (float)($avance['cantidad_salida'] ?? 0) - $usado);
        if ($disponible <= 0.000001) continue;
        $unidadAvance = strtoupper((string)($avance['unidad_salida_codigo'] ?? 'KG'));
        $equivalentesAvance = (float)($avance['unidades_equivalentes'] ?? 0);
        $kgPorEquivalente = $unidadAvance === 'UND'
            ? ($masaPorUnidad > 0 ? $masaPorUnidad / 1000 : 0)
            : ($equivalentesAvance > 0 ? (float)$avance['cantidad_salida'] / $equivalentesAvance : 0);
        $composicion = array_values(array_unique((array)($avance['composicion'] ?? [])));
        $componentes[] = [
            'source_key' => 'a:' . $secuencia, 'source_type' => 'avance', 'avance_secuencia' => $secuencia,
            'componente_key' => 'avance:' . implode('|', $composicion), 'composicion' => $composicion,
            'peso_g_por_unidad' => $masaPorUnidad, 'cantidad_disponible' => $disponible,
            'cantidad_receta' => 1, 'unidad_receta' => 'UND', 'peso_por_pieza_g' => $kgPorEquivalente * 1000,
            'equivalentes_disponibles' => $unidadAvance === 'UND' ? $disponible : ($kgPorEquivalente > 0 ? $disponible / $kgPorEquivalente : 0),
            'unidad_codigo' => $unidadAvance, 'unidad_nombre' => $unidadAvance === 'UND' ? 'unidades' : 'kilogramos',
            'nombre' => 'Prearmado · Avance #' . $secuencia . ' (' . number_format((float)$avance['cantidad_salida'], 4, '.', '') . ' ' . $unidadAvance . ')',
            'detalle' => number_format($disponible, 4, '.', '') . ' ' . $unidadAvance . ' disponibles',
            'disabled' => $unidadAvance !== 'UND' && $unidadAvance !== 'KG', 'motivo' => $unidadAvance !== 'UND' && $unidadAvance !== 'KG' ? 'Unidad de prearmado no compatible.' : '',
        ];
    }
    return $componentes;
}

function buscarComponentesAvanceEnsamblaje(int $id): void
{
    if ($id <= 0) responder(false, 'ID inválido.');
    $conectar = conectar_oll_BD();
    $ensamblaje = executeQuery($conectar, "
        SELECT array_to_json(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS avances_json,
               UPPER(COALESCE(p.codigo, '')) AS producto_codigo, e.proveniente,
               (p.js_configuracion_armado IS NULL OR cardinality(p.js_configuracion_armado) = 0) AS sin_receta
        FROM ensamblaje e JOIN producto p ON p.id = e.producto_id
        WHERE e.id = :id AND e.deleted_at IS NULL
    ", ['id' => $id]);
    if (!$ensamblaje) responder(false, 'Registro de ensamblaje no encontrado.');
    verificarPropiedadEnsamblaje($conectar, $id);
    $avances = json_decode((string)($ensamblaje[0]['avances_json'] ?? '[]'), true) ?: [];
    try {
        $componentes = obtenerComponentesDisponiblesParaAvance($conectar, $id, $avances);
    } catch (Throwable $e) {
        responder(false, $e->getMessage());
    }
    $modoSimpleKg = !$componentes
        && ($ensamblaje[0]['producto_codigo'] ?? '') === 'PI'
        && ($ensamblaje[0]['proveniente'] ?? '') !== 'habilitacion_gancho'
        && valorBooleanoEnsamblaje($ensamblaje[0]['sin_receta'] ?? false);
    responder(true, 'OK', ['componentes' => $componentes, 'modo_simple_kg' => $modoSimpleKg]);
}

/** Registra un pesado parcial en la unidad de los componentes vinculados. */
function registrarAvanceEnsamblaje(int $id): void
{
    if ($id <= 0) responder(false, 'ID inválido.');
    $cantidad = isset($_POST['cantidad']) ? (float)$_POST['cantidad'] : 0;
    if (!is_finite($cantidad) || $cantidad <= 0) responder(false, 'Ingresa una cantidad pesada mayor que cero.');
    $sourceKeys = json_decode((string)($_POST['componentes'] ?? '[]'), true);
    if (!is_array($sourceKeys)) responder(false, 'La lista de componentes no es válida.');
    $unidadAvance = strtoupper(trim((string)($_POST['unidad_avance'] ?? 'KG')));
    if (!in_array($unidadAvance, ['KG', 'UND'], true)) responder(false, 'La unidad del avance debe ser KG o UND.');
    if ($unidadAvance === 'UND' && abs($cantidad - round($cantidad)) > 0.000001) responder(false, 'Los avances registrados en UND deben ser números enteros.');

    $idsOperario = json_decode((string)($_POST['operarios'] ?? '[]'), true);
    if (!is_array($idsOperario)) $idsOperario = [];
    if (esOperarioSesion()) $idsOperario = [(int)$_SESSION['operario_id']];

    $conectar = conectar_oll_BD();
    $conectar->beginTransaction();
    try {
        $filas = executeQuery($conectar, "
            SELECT e.id, e.producto_id, e.color_id, e.inicio, e.fin, e.deleted_at, e.proveniente,
                   e.js_operarios,
                   array_to_json(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS avances_json,
                   p.codigo, p.js_configuracion_empaquetado,
                   (COALESCE(cardinality(p.js_configuracion_armado), 0) = 0) AS sin_receta,
                   to_json(p.js_configuracion_armado) AS configuracion_armado_json
            FROM ensamblaje e
            JOIN producto p ON p.id = e.producto_id
            WHERE e.id = :id
            FOR UPDATE OF e
        ", ['id' => $id]);
        if (!$filas) throw new RuntimeException('Registro de ensamblaje no encontrado.');
        $ensamblaje = $filas[0];
        if (!empty($ensamblaje['deleted_at'])) throw new RuntimeException('No puedes registrar avances en un ensamblaje inactivo.');
        if (empty($ensamblaje['inicio'])) throw new RuntimeException('Primero debes iniciar el ensamblaje.');
        if (!empty($ensamblaje['fin'])) throw new RuntimeException('Este ensamblaje ya fue finalizado.');
        if (($ensamblaje['proveniente'] ?? '') === 'externo') throw new RuntimeException('Los retornos externos se registran al recibir el armado completo.');
        verificarPropiedadEnsamblaje($conectar, $id);

        $avances = json_decode((string)($ensamblaje['avances_json'] ?? '[]'), true) ?: [];
        if (!$sourceKeys) {
            $configProducto = json_decode((string)($ensamblaje['js_configuracion_empaquetado'] ?? '{}'), true) ?: [];
            $unidadSalidaId = (int)($configProducto['salida_ensamblaje_unidad_medida_id'] ?? 0);
            $unidadSalida = $unidadSalidaId > 0
                ? executeQuery($conectar, "SELECT UPPER(nombre_corto) AS codigo FROM unidad_medida WHERE id = :id AND deleted_at IS NULL", ['id' => $unidadSalidaId])
                : [];
            $unidadCodigo = (string)($unidadSalida[0]['codigo'] ?? 'KG');
            if (strtoupper((string)($ensamblaje['codigo'] ?? '')) !== 'PI'
                || ($ensamblaje['proveniente'] ?? '') === 'habilitacion_gancho'
                || !valorBooleanoEnsamblaje($ensamblaje['sin_receta'] ?? false)
                || !in_array($unidadAvance, ['KG'], true)) {
                throw new RuntimeException('Selecciona los componentes que forman este avance.');
            }
            if (!in_array($unidadCodigo, ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true)) {
                throw new RuntimeException('El registro de avance solo por kg está disponible cuando la salida de Pinza Palanita está configurada en kilogramos.');
            }
            $operarios = resolverOperariosEnsamblaje($conectar, $idsOperario);
            if (!$operarios) throw new RuntimeException('Selecciona la persona que realizó este pesado.');
            if (count($operarios) !== 1) throw new RuntimeException('Registra cada pesado para una sola persona.');
            if (esOperarioSesion() && !in_array((int)$_SESSION['operario_id'], array_column($operarios, 'operario_id'), true)) {
                throw new RuntimeException('El avance debe quedar asociado al operario que inició sesión.');
            }
            $secuencia = count($avances) + 1;
            $avanceSimple = [
                'tipo' => 'avance_peso', 'secuencia' => $secuencia,
                'fecha_hora' => date('c'), 'color_id' => (int)($ensamblaje['color_id'] ?? 0) ?: null,
                'cantidad_salida' => $cantidad, 'unidad_salida_id' => $unidadSalidaId ?: null,
                'unidad_salida_codigo' => 'kg', 'operarios' => $operarios,
                'componentes_consumidos' => [],
            ];
            $cambios = [[
                'campo' => 'Avance de ensamblaje', 'valor_antes' => 'Etapa #' . $secuencia,
                'valor_despues' => number_format($cantidad, 4, '.', '') . ' kg',
            ]];
            $movimiento = json_encode(obtenerMovimientoSesion('registrar_avance_ensamblaje', $cambios), JSON_UNESCAPED_UNICODE);
            executeNonQuery($conectar, "
                UPDATE ensamblaje SET
                    js_avances_operarios = array_append(COALESCE(js_avances_operarios, ARRAY[]::jsonb[]), :avance::jsonb),
                    js_usuario = :movimiento::jsonb,
                    js_historial = COALESCE(js_historial, '[]'::jsonb) || jsonb_build_array(:movimiento::jsonb),
                    update_at = NOW()
                WHERE id = :id
            ", ['avance' => json_encode($avanceSimple, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'movimiento' => $movimiento, 'id' => $id]);
            $conectar->commit();
            notificarAvanceEnsamblaje($conectar, $id, $avanceSimple);
            responder(true, 'Pesaje registrado en kg. Puedes agregar más avances y finalizar cuando corresponda.', [
                'avance' => $avanceSimple, 'unidad_salida_codigo' => 'kg',
            ]);
        }
        $disponibles = obtenerComponentesDisponiblesParaAvance($conectar, $id, $avances, true);
        $seleccionados = [];
        foreach ($sourceKeys as $key) {
            foreach ($disponibles as $componente) {
                if ((string)$componente['source_key'] === (string)$key) {
                    if (!empty($componente['disabled'])) throw new RuntimeException($componente['motivo'] ?: 'Componente sin peso configurado.');
                    $seleccionados[] = $componente;
                    break;
                }
            }
        }
        if (count($seleccionados) !== count(array_unique(array_map('strval', $sourceKeys)))) throw new RuntimeException('Uno o más componentes seleccionados ya no están disponibles. Actualiza la pantalla.');
        $clavesReceta = [];
        $pesosDirectos = [];
        $pesoPorUnidadGramos = 0.0;
        $pesoCompleto = true;
        foreach ($seleccionados as $componente) {
            if (in_array(($componente['source_type'] ?? ''), ['avance', 'habilitacion'], true)) {
                foreach ((array)($componente['composicion'] ?? []) as $clave) {
                    if (isset($clavesReceta[$clave])) throw new RuntimeException('El prearmado se superpone con otro componente seleccionado.');
                    $clavesReceta[$clave] = 'avance';
                }
                if ((float)$componente['peso_g_por_unidad'] <= 0) $pesoCompleto = false;
                $pesoPorUnidadGramos += (float)$componente['peso_g_por_unidad'];
                continue;
            }
            $clave = (string)$componente['componente_key'];
            if (isset($clavesReceta[$clave]) && $clavesReceta[$clave] === 'avance') throw new RuntimeException('El prearmado ya contiene el componente ' . $componente['componente_nombre'] . '.');
            $clavesReceta[$clave] = 'directo';
            $pesosDirectos[$clave] = (float)$componente['peso_g_por_unidad'];
            if ((float)$componente['peso_g_por_unidad'] <= 0) $pesoCompleto = false;
        }
        foreach ($pesosDirectos as $peso) $pesoPorUnidadGramos += $peso;
        if ($unidadAvance === 'KG' && (!$pesoCompleto || $pesoPorUnidadGramos <= 0)) throw new RuntimeException('Para registrar este avance en kg, configura el peso de cada componente en la receta. También puedes elegir UND si el avance se controla contando unidades.');
        if (!$pesoCompleto) $pesoPorUnidadGramos = 0.0;
        $masaTotalGramos = $unidadAvance === 'KG' ? $cantidad * 1000 : 0;
        $unidadesEquivalentes = $unidadAvance === 'UND' ? $cantidad : $masaTotalGramos / $pesoPorUnidadGramos;

        $operarios = resolverOperariosEnsamblaje($conectar, $idsOperario);
        if (!$operarios) throw new RuntimeException('Selecciona al menos un operario que participó en este avance.');
        if (count($operarios) !== 1) throw new RuntimeException('Registra cada habilitación por separado para una sola persona.');
        if (esOperarioSesion() && !in_array((int)$_SESSION['operario_id'], array_column($operarios, 'operario_id'), true)) {
            throw new RuntimeException('El avance debe quedar asociado al operario que inició sesión.');
        }

        $consumos = [];
        $composicion = [];
        $masaRestantePorClave = [];
        $cantidadRestantePorClave = [];
        foreach ($pesosDirectos as $clave => $peso) {
            if ($unidadAvance === 'KG') $masaRestantePorClave[$clave] = $masaTotalGramos * $peso / $pesoPorUnidadGramos;
            else {
                $ejemplo = null;
                foreach ($seleccionados as $item) if (!in_array(($item['source_type'] ?? ''), ['avance', 'habilitacion'], true) && ($item['componente_key'] ?? '') === $clave) { $ejemplo = $item; break; }
                if (!$ejemplo) throw new RuntimeException('No se pudo calcular la cantidad de receta.');
                $cantidadRestantePorClave[$clave] = cantidadComponenteParaAvance($ejemplo, $unidadesEquivalentes, (string)$ejemplo['unidad_codigo']);
            }
        }
        $masaObjetivoPorClave = $masaRestantePorClave;
        foreach ($seleccionados as $componente) {
            $clave = (string)$componente['source_key'];
            $unidad = strtoupper(trim((string)($componente['unidad_codigo'] ?? 'KG')));
            if (in_array(($componente['source_type'] ?? ''), ['avance', 'habilitacion'], true)) {
                if ($unidadAvance === 'KG') {
                    $cantidadMasa = $masaTotalGramos * (float)$componente['peso_g_por_unidad'] / $pesoPorUnidadGramos;
                    if (in_array($unidad, ['UND','UNID','UNIDAD','UNIDADES','PZA','PIEZA'], true)) {
                        $pesoPieza = (float)($componente['peso_por_pieza_g'] ?? 0);
                        if ($pesoPieza <= 0) throw new RuntimeException('Configura el peso por pieza del prearmado para usarlo en una etapa pesada en kg.');
                        $cantidadConsumida = $cantidadMasa / $pesoPieza;
                    } else $cantidadConsumida = $cantidadMasa / 1000;
                } else {
                    $cantidadConsumida = cantidadComponenteParaAvance($componente, $unidadesEquivalentes, $unidad);
                }
                // La lectura de balanza puede variar ligeramente. Se admite
                // hasta 2% sobre el consumo calculado para ESTE componente,
                // pero el inventario nunca se descuenta por encima del saldo.
                if ($unidadAvance === 'KG'
                    && in_array($unidad, ['KG','KGS','KILOGRAMO','KILOGRAMOS','G','GR','GRAMO','GRAMOS'], true)) {
                    $disponibleFuente = (float)$componente['cantidad_disponible'];
                    $exceso = $cantidadConsumida - $disponibleFuente;
                    if ($exceso > 0) {
                        $tolerancia = abs($cantidadConsumida) * 0.02;
                        if ($exceso > $tolerancia + 0.000001) {
                            throw new RuntimeException($componente['nombre'] . ': el consumo calculado supera el saldo por más de la tolerancia permitida (2%).');
                        }
                        $cantidadConsumida = $disponibleFuente;
                    }
                }
                $composicion = array_merge($composicion, (array)($componente['composicion'] ?? []));
            } else {
                $claveComponente = (string)$componente['componente_key'];
                if ($unidadAvance === 'UND') {
                    $cantidadObjetivo = (float)$cantidadRestantePorClave[$claveComponente];
                    $cantidadConsumida = min($cantidadObjetivo, (float)$componente['cantidad_disponible']);
                    $cantidadRestantePorClave[$claveComponente] = max(0, $cantidadObjetivo - $cantidadConsumida);
                } else {
                    $cantidadObjetivo = (float)$masaRestantePorClave[$claveComponente];
                    if (in_array($unidad, ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true)) {
                        $cantidadConsumida = min($cantidadObjetivo, (float)$componente['cantidad_disponible'] * 1000) / 1000;
                        $masaConsumida = $cantidadConsumida * 1000;
                    } elseif (in_array($unidad, ['G','GR','GRAMO','GRAMOS'], true)) {
                        $cantidadConsumida = min($cantidadObjetivo, (float)$componente['cantidad_disponible']);
                        $masaConsumida = $cantidadConsumida;
                    } else {
                        $pesoPieza = (float)($componente['peso_por_pieza_g'] ?? 0);
                        if ($pesoPieza <= 0) throw new RuntimeException('Configura peso por pieza para el componente medido en unidades: ' . $componente['nombre']);
                        $cantidadConsumida = min($cantidadObjetivo / $pesoPieza, (float)$componente['cantidad_disponible']);
                        $masaConsumida = $cantidadConsumida * $pesoPieza;
                    }
                    $masaRestantePorClave[$claveComponente] = max(0, $cantidadObjetivo - $masaConsumida);
                }
                $composicion[] = $claveComponente;
            }
            if (in_array(($componente['source_type'] ?? ''), ['avance', 'habilitacion'], true) && $cantidadConsumida > (float)$componente['cantidad_disponible'] + 0.000001) throw new RuntimeException($componente['nombre'] . ': solo quedan ' . number_format((float)$componente['cantidad_disponible'], 4, '.', '') . ' ' . $unidad . '.');
            $uso = ['source_key' => $clave, 'source_type' => $componente['source_type'], 'cantidad' => round($cantidadConsumida, 6), 'unidad_codigo' => $componente['unidad_codigo'], 'componente_nombre' => $componente['componente_nombre'] ?? $componente['nombre']];
            if (($componente['source_type'] ?? '') === 'habilitacion') {
                $pesoComposicionTotal = (float)($componente['peso_g_por_unidad'] ?? 0);
                $equivalentesConsumidos = $pesoComposicionTotal > 0 ? $cantidadConsumida * 1000 / $pesoComposicionTotal : 0;
                $uso['componentes_receta_gramos'] = [];
                foreach ((array)($componente['pesos_componentes_g'] ?? []) as $claveReceta => $pesoRecetaG) {
                    $uso['componentes_receta_gramos'][$claveReceta] = round($equivalentesConsumidos * (float)$pesoRecetaG, 6);
                }
            }
            $consumos[] = $uso;
        }
        foreach ($masaRestantePorClave as $clave => $masaPendiente) {
            $toleranciaGramos = max(0.001, abs((float)($masaObjetivoPorClave[$clave] ?? 0)) * 0.02);
            if ($masaPendiente > $toleranciaGramos) throw new RuntimeException('No hay suficiente producción/complemento disponible para cubrir el peso de receta de ' . $clave . '.');
        }
        foreach ($cantidadRestantePorClave as $clave => $cantidadPendiente) if ($cantidadPendiente > 0.000001) throw new RuntimeException('No hay suficiente producción/complemento disponible para cubrir la receta de ' . $clave . '.');
        $composicion = array_values(array_unique($composicion));
        foreach ($consumos as $uso) {
            if ($uso['source_type'] === 'produccion') {
                $relId = (int)substr($uso['source_key'], 2);
                $original = 0.0;
                $consumoPrevio = 0.0;
                foreach ($seleccionados as $seleccion) if ($seleccion['source_key'] === $uso['source_key']) {
                    $original = (float)$seleccion['cantidad_reservada_original'];
                    $consumoPrevio = (float)$seleccion['cantidad_consumida_ensamblaje'];
                }
                executeNonQuery($conectar, "UPDATE rel_ensamblaje_producto SET cantidad_entrada_produccion = :cantidad_actual, js_query_consulta_produccion = COALESCE(js_query_consulta_produccion, '{}'::jsonb) || jsonb_build_object('cantidad_reservada_original', CAST(:original AS numeric)), update_at = NOW() WHERE id = :id", ['cantidad_actual' => $consumoPrevio + $uso['cantidad'], 'original' => $original, 'id' => $relId]);
            } elseif ($uso['source_type'] === 'complemento') {
                $compId = (int)substr($uso['source_key'], 2);
                $hist = json_encode([['tipo'=>'consumo_complemento','ensamblaje_id'=>$id,'avance_secuencia'=>count($avances)+1,'cantidad'=>$uso['cantidad'],'unidad_codigo'=>$uso['unidad_codigo'],'fecha_hora'=>date('c')]], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                executeNonQuery($conectar, "UPDATE ensamblaje SET js_historial = COALESCE(js_historial,'[]'::jsonb) || :hist::jsonb, ensamblaje_id_referido = NULL, update_at = NOW() WHERE id = :id", ['hist'=>$hist,'id'=>$compId]);
            } elseif ($uso['source_type'] === 'habilitacion') {
                $habilitacionId = (int)substr($uso['source_key'], 2);
                $hist = json_encode([[
                    'tipo' => 'consumo_complemento', 'origen' => 'habilitacion_compartida',
                    'ensamblaje_id' => $id, 'avance_secuencia' => count($avances) + 1,
                    'cantidad' => $uso['cantidad'], 'unidad_codigo' => 'kg',
                    'source_key' => $uso['source_key'], 'fecha_hora' => date('c'),
                ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                executeNonQuery($conectar, "
                    UPDATE ensamblaje SET js_historial = COALESCE(js_historial, '[]'::jsonb) || :hist::jsonb,
                        update_at = NOW()
                    WHERE id = :id AND proveniente = 'habilitacion_gancho' AND deleted_at IS NULL
                ", ['hist' => $hist, 'id' => $habilitacionId]);
            }
        }
        $secuencia = count($avances) + 1;
        $avance = [
            'tipo' => 'habilitacion',
            'secuencia' => $secuencia,
            'fecha_hora' => date('c'),
            'color_id' => (int)($ensamblaje['color_id'] ?? 0) ?: null,
            'cantidad_salida' => $cantidad,
            'unidad_salida_id' => null,
            'unidad_salida_codigo' => strtolower($unidadAvance),
            'operarios' => $operarios,
            'peso_g_por_unidad' => $pesoPorUnidadGramos,
            'unidades_equivalentes' => $unidadesEquivalentes,
            'composicion' => $composicion,
            'componentes_consumidos' => $consumos,
            'tolerancia_consumo_porcentaje' => 2,
        ];
        $eventoJson = json_encode($avance, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $cambios = [[
            'campo' => 'Avance de ensamblaje',
            'valor_antes' => 'Etapa #' . $secuencia,
            'valor_despues' => number_format($cantidad, 4, '.', '') . ' ' . strtolower($unidadAvance),
        ]];
        $movimiento = json_encode(obtenerMovimientoSesion('registrar_avance_ensamblaje', $cambios), JSON_UNESCAPED_UNICODE);
        executeNonQuery($conectar, "
            UPDATE ensamblaje SET
                js_avances_operarios = array_append(COALESCE(js_avances_operarios, ARRAY[]::jsonb[]), :avance::jsonb),
                js_usuario = :movimiento::jsonb,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || jsonb_build_array(:movimiento::jsonb),
                update_at = NOW()
            WHERE id = :id
        ", ['avance' => $eventoJson, 'movimiento' => $movimiento, 'id' => $id]);

        $conectar->commit();
        notificarAvanceEnsamblaje($conectar, $id, $avance);
        responder(true, 'Avance registrado y componentes descontados según la receta.', [
            'avance' => $avance,
            'unidad_salida_codigo' => strtolower($unidadAvance),
        ]);
    } catch (Throwable $e) {
        if ($conectar->inTransaction()) $conectar->rollBack();
        error_log('Error registrando avance de ensamblaje #' . $id . ': ' . $e->getMessage());
        responder(false, $e->getMessage());
    }
}

/** Registra el conteo de producto terminado por operario y color (unidades). */
function registrarUnidadesTerminadasEnsamblaje(int $id): void
{
    if ($id <= 0) responder(false, 'ID inválido.');
    $cantidad = isset($_POST['cantidad']) ? (float)$_POST['cantidad'] : 0;
    if (!is_finite($cantidad) || $cantidad <= 0 || abs($cantidad - round($cantidad)) > 0.000001) responder(false, 'Ingresa una cantidad entera de unidades mayor que cero.');
    $operarioId = (int)($_POST['operario_id'] ?? 0);
    if (esOperarioSesion()) $operarioId = (int)$_SESSION['operario_id'];
    if ($operarioId <= 0) responder(false, 'Selecciona la persona que terminó estas unidades.');

    $conectar = conectar_oll_BD();
    $conectar->beginTransaction();
    try {
        $filas = executeQuery($conectar, "
            SELECT e.id, e.color_id, e.inicio, e.fin, e.deleted_at, e.proveniente,
                   e.js_operarios, array_to_json(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS avances_json,
                   p.js_configuracion_empaquetado
            FROM ensamblaje e JOIN producto p ON p.id = e.producto_id
            WHERE e.id = :id FOR UPDATE OF e
        ", ['id' => $id]);
        if (!$filas) throw new RuntimeException('Registro de ensamblaje no encontrado.');
        $e = $filas[0];
        if (!empty($e['deleted_at']) || !empty($e['fin']) || empty($e['inicio'])) throw new RuntimeException('El ensamblaje debe estar activo y en curso para registrar unidades terminadas.');
        if (($e['proveniente'] ?? '') === 'externo') throw new RuntimeException('Los retornos externos se registran al recibir el armado completo.');
        verificarPropiedadEnsamblaje($conectar, $id);
        $config = json_decode((string)($e['js_configuracion_empaquetado'] ?? '{}'), true) ?: [];
        $unidadId = !empty($config['salida_ensamblaje_unidad_medida_id']) ? (int)$config['salida_ensamblaje_unidad_medida_id'] : 0;
        $unidad = $unidadId ? executeQuery($conectar, "SELECT UPPER(nombre_corto) AS codigo FROM unidad_medida WHERE id = :id AND deleted_at IS NULL", ['id' => $unidadId]) : [];
        $codigo = (string)($unidad[0]['codigo'] ?? 'UND');
        if (!in_array($codigo, ['UND','UNID','UNIDAD','UNIDADES','PZA','PIEZA'], true)) throw new RuntimeException('Configura la salida del producto en UND antes de llevar el conteo de unidades terminadas.');
        $operarios = resolverOperariosEnsamblaje($conectar, [$operarioId]);
        if (!$operarios) throw new RuntimeException('La persona seleccionada no está activa.');
        if (esOperarioSesion() && $operarioId !== (int)$_SESSION['operario_id']) throw new RuntimeException('Solo puedes registrar tus propias unidades terminadas.');
        $avances = json_decode((string)($e['avances_json'] ?? '[]'), true) ?: [];
        $terminadoHoy = 0.0;
        foreach ($avances as $evento) if (($evento['tipo'] ?? '') === 'producto_terminado'
            && (int)($evento['operarios'][0]['operario_id'] ?? 0) === $operarioId
            && (string)($evento['fecha'] ?? substr((string)($evento['fecha_hora'] ?? ''), 0, 10)) === date('Y-m-d')) $terminadoHoy += (float)($evento['cantidad_salida'] ?? 0);
        $evento = [
            'tipo' => 'producto_terminado', 'secuencia' => count($avances) + 1,
            'fecha_hora' => date('c'), 'fecha' => date('Y-m-d'),
            'cantidad_salida' => $cantidad, 'unidad_salida_id' => $unidadId ?: null, 'unidad_salida_codigo' => 'UND',
            'color_id' => (int)($e['color_id'] ?? 0) ?: null,
            'operarios' => $operarios, 'total_operario_color_dia' => $terminadoHoy + $cantidad,
        ];
        $jsonEvento = json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $movimiento = json_encode(obtenerMovimientoSesion('registrar_unidades_terminadas', [[
            'campo' => 'Unidades terminadas', 'valor_antes' => number_format($terminadoHoy, 0, '.', '') . ' UND',
            'valor_despues' => number_format($terminadoHoy + $cantidad, 0, '.', '') . ' UND',
        ]]), JSON_UNESCAPED_UNICODE);
        executeNonQuery($conectar, "UPDATE ensamblaje SET js_avances_operarios = array_append(COALESCE(js_avances_operarios, ARRAY[]::jsonb[]), :evento::jsonb), js_usuario = :movimiento::jsonb, js_historial = COALESCE(js_historial, '[]'::jsonb) || jsonb_build_array(:movimiento::jsonb), update_at = NOW() WHERE id = :id", ['evento' => $jsonEvento, 'movimiento' => $movimiento, 'id' => $id]);
        $conectar->commit();
        notificarAvanceEnsamblaje($conectar, $id, $evento);
        responder(true, 'Conteo de unidades guardado por persona, color y día.', ['evento' => $evento]);
    } catch (Throwable $e) {
        if ($conectar->inTransaction()) $conectar->rollBack();
        error_log('Error registrando unidades terminadas del ensamblaje #' . $id . ': ' . $e->getMessage());
        responder(false, $e->getMessage());
    }
}

// Marca el inicio real del armado con la hora del servidor.
function iniciarEnsamblaje(int $id)
{
    $conectar = conectar_oll_BD();
    if (!$id) responder(false, 'ID inválido.');

    $existe = executeQuery($conectar, "SELECT id, deleted_at, inicio, proveniente FROM ensamblaje WHERE id = :id", ['id' => $id]);
    if (empty($existe)) responder(false, 'Registro de ensamblaje no encontrado.');
    if (($existe[0]['proveniente'] ?? '') === 'externo' && !esAdministradorSesionEnsamblaje()) {
        responder(false, 'Solo un administrador puede registrar la recepción de un ensamblaje externo.');
    }
    verificarPropiedadEnsamblaje($conectar, $id);
    if (!empty($existe[0]['deleted_at'])) responder(false, 'No puedes iniciar un ensamblaje inactivo.');
    if (!empty($existe[0]['inicio'])) responder(false, 'Este ensamblaje ya fue iniciado.');

    $cambios = [[
        'campo' => 'Inicio de ensamblaje', 'valor_antes' => '(sin iniciar)', 'valor_despues' => 'Iniciado ahora',
    ]];
    $movimiento   = obtenerMovimientoSesion('iniciar_ensamblaje', $cambios);
    $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

    executeNonQuery($conectar, "
        UPDATE ensamblaje SET
            inicio       = NOW(),
            update_at    = NOW(),
            js_usuario   = :js_session,
            js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
        WHERE id = :id
    ", ['id' => $id, 'js_session' => $js_session, 'js_historial' => $js_historial]);

    responder(true, 'Ensamblaje iniciado.');
}

/**
 * Al cerrar un armado configurado, ajusta las cantidades reservadas desde
 * Producción a lo realmente requerido por el número de unidades armadas.
 * Cualquier excedente de las líneas vuelve a quedar disponible para otros
 * armados; las producciones no incluidas en la receta no se modifican.
 */
function cantidadRequeridaRecetaEnUnidad(array $componente, float $unidadesArmadas, string $unidad): float
{
    $requerido = (float)$componente['cantidad'] * $unidadesArmadas;
    $unidad = strtoupper(trim($unidad));
    $unidadReceta = strtoupper(trim((string)($componente['unidad_me'] ?? 'UND')));
    $esPeso = static fn(string $u): bool => in_array($u, ['KG','KGS','KILOGRAMO','KILOGRAMOS','G','GR','GRAMO','GRAMOS'], true);
    if ($esPeso($unidadReceta) && $esPeso($unidad)) {
        $recetaEnGramos = in_array($unidadReceta, ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true) ? $requerido * 1000 : $requerido;
        return in_array($unidad, ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true) ? $recetaEnGramos / 1000 : $recetaEnGramos;
    }
    if ($esPeso($unidadReceta) && !$esPeso($unidad)) {
        $pesoPieza = (float)($componente['peso'] ?? 0);
        if ($pesoPieza <= 0) throw new Exception("La receta de {$componente['nombre']} está expresada en peso y necesita peso por pieza para descontar unidades.");
        $pesoPiezaGramos = $pesoPieza * (in_array(strtoupper((string)($componente['unidad_peso'] ?? 'GRAMOS')), ['KG','KILOGRAMO','KILOGRAMOS'], true) ? 1000 : 1);
        $totalGramos = in_array($unidadReceta, ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true) ? $requerido * 1000 : $requerido;
        return $totalGramos / $pesoPiezaGramos;
    }
    if (in_array($unidad, ['DOC', 'DOCENA'], true)) return $requerido / 12;
    if (in_array($unidad, ['UND', 'UNID', 'UNIDAD', 'UNIDADES', 'PZA', 'PIEZA'], true)) return $requerido;
    if ((float)($componente['peso'] ?? 0) <= 0) {
        throw new Exception("La receta de {$componente['nombre']} necesita indicar el peso por pieza para descontar producción en $unidad.");
    }
    $pesoGramos = (float)$componente['peso'] * (in_array(strtoupper((string)$componente['unidad_peso']), ['KG', 'KILOGRAMO', 'KILOGRAMOS'], true) ? 1000 : 1);
    $gramosPorUnidad = in_array($unidad, ['KG', 'KILOGRAMO', 'KILOGRAMOS'], true) ? 1000 : 1;
    return $requerido * $pesoGramos / $gramosPorUnidad;
}

/** Convierte la salida configurada del armado a unidades individuales para
 * aplicar una receta expresada por cada unidad del producto final. Usa la
 * equivalencia del catálogo cuando la unidad pertenece a la base UND. */
function cantidadUnidadesParaReceta($conectar, float $cantidadSalida, ?int $unidadSalidaId, string $unidadSalida): float
{
    $unidadSalida = strtoupper(trim($unidadSalida));
    if (in_array($unidadSalida, ['UND', 'UNID', 'UNIDAD', 'UNIDADES', 'PZA', 'PIEZA'], true)) {
        return $cantidadSalida;
    }

    if ($unidadSalidaId) {
        $unidad = executeQuery($conectar, "
            SELECT u.equivalencia, u.unidad_base_id,
                   UPPER(COALESCE(base.nombre_corto, '')) AS unidad_base_codigo,
                   base.equivalencia AS equivalencia_base
            FROM unidad_medida u
            LEFT JOIN unidad_medida base ON base.id = u.unidad_base_id
            WHERE u.id = :id AND u.deleted_at IS NULL
        ", ['id' => $unidadSalidaId]);
        if (!empty($unidad) && !empty($unidad[0]['unidad_base_id'])
            && in_array($unidad[0]['unidad_base_codigo'], ['UND', 'UNID', 'UNIDAD', 'UNIDADES', 'PZA', 'PIEZA'], true)) {
            $equivalencia = (float)($unidad[0]['equivalencia'] ?? 0);
            $equivalenciaBase = (float)($unidad[0]['equivalencia_base'] ?? 1);
            if ($equivalencia > 0 && $equivalenciaBase > 0) {
                return $cantidadSalida * $equivalencia / $equivalenciaBase;
            }
        }
    }

    // Compatibilidad para catálogos antiguos que nombran la docena pero
    // todavía no tienen equivalencia/base configurada.
    if (in_array($unidadSalida, ['DOC', 'DOCENA', 'DOCENAS'], true)) return $cantidadSalida * 12;
    return $cantidadSalida;
}

function aplicarConsumoConfiguracionArmado($conectar, int $ensamblajeId, float $unidadesArmadas, array $configuracion, bool $conservarVinculosParciales = false): void
{
    $receta = [];
    foreach ($configuracion as $componente) {
        if (!is_array($componente) || (float)($componente['cantidad_a_utilizar'] ?? 0) <= 0) continue;
        $tipo = ($componente['tipo_componente'] ?? 'molde') === 'producto' ? 'producto' : 'molde';
        $id = (int)($tipo === 'producto' ? ($componente['producto_id'] ?? 0) : ($componente['molde_id'] ?? 0));
        if ($id <= 0) continue;
        $clave = $tipo . ':' . $id;
        $receta[$clave] = [
            'tipo' => $tipo,
            'id' => $id,
            // Se guarda la cantidad por unidad; cantidadRequeridaRecetaEnUnidad
            // aplica el número de unidades armadas una sola vez.
            'cantidad' => (float)$componente['cantidad_a_utilizar'],
            'unidad_me' => (string)($componente['unidad_me'] ?? 'UND'),
            'peso' => (float)($componente['peso_molde'] ?? 0),
            'unidad_peso' => strtoupper((string)($componente['unidad_peso_molde'] ?? 'GRAMOS')),
            'peso_total_gramos' => pesoRecetaComponenteGramos($componente),
            'nombre' => (string)($componente['componente'] ?? $componente['molde'] ?? $componente['producto'] ?? 'componente'),
        ];
    }
    if (!$receta) return;
    $grupos = [];

    // Los avances que consumieron una habilitación compartida ya descontaron
    // el lote origen. Su composición satisface proporcionalmente cada línea
    // de receta al finalizar el producto, sin volver a descontarla.
    $avanceRows = executeQuery($conectar, "
        SELECT array_to_json(COALESCE(js_avances_operarios, ARRAY[]::jsonb[])) AS avances_json
        FROM ensamblaje WHERE id = :id AND deleted_at IS NULL
    ", ['id' => $ensamblajeId]);
    $avancesDestino = json_decode((string)($avanceRows[0]['avances_json'] ?? '[]'), true) ?: [];
    $gramosPreconsumidos = [];
    foreach ($avancesDestino as $avanceDestino) {
        foreach ((array)($avanceDestino['componentes_consumidos'] ?? []) as $usoDestino) {
            foreach ((array)($usoDestino['componentes_receta_gramos'] ?? []) as $claveAportada => $gramosAportados) {
                $gramosPreconsumidos[$claveAportada] = ($gramosPreconsumidos[$claveAportada] ?? 0) + (float)$gramosAportados;
            }
        }
    }
    foreach ($gramosPreconsumidos as $clave => $gramos) {
        if (!isset($receta[$clave]) || $gramos <= 0) continue;
        $componente = $receta[$clave];
        $pesoTotalGramos = (float)($componente['peso_total_gramos'] ?? 0);
        if ($pesoTotalGramos <= 0) continue;
        $cantidadAportada = $gramos / $pesoTotalGramos * (float)$componente['cantidad'];
        $requerido = cantidadRequeridaRecetaEnUnidad($componente, $unidadesArmadas, (string)$componente['unidad_me']);
        $grupos[$clave][] = [
            'tipo' => 'preconsumido', 'cantidad' => $cantidadAportada,
            'requerido' => $requerido, 'usado_este' => $cantidadAportada,
        ];
    }

    $lineas = executeQuery($conectar, "
        SELECT rep.id, rep.molde_produccion_id, rep.cantidad_entrada_produccion,
               rep.unidad_entrada_id, rep.js_query_consulta_produccion,
               pd.molde_id, pd.unico_molde_producto, pd.js_configuracion_moment, pd.js_cantidades_salientes,
               pd.cantidad_producida_kg, up.nombre_corto AS unidad_codigo,
               mo.nombre AS molde_nombre, mo.js_producto, e.proveniente
        FROM rel_ensamblaje_producto rep
        JOIN produccion pd ON pd.id = rep.molde_produccion_id
        LEFT JOIN unidad_medida up ON up.id = rep.unidad_entrada_id
        LEFT JOIN molde mo ON mo.id = pd.molde_id
        JOIN ensamblaje e ON e.id = rep.ensamblaje_id
        WHERE rep.ensamblaje_id = :ensamblaje_id AND rep.deleted_at IS NULL
          AND e.deleted_at IS NULL AND COALESCE(e.proveniente, '') <> 'prod2_pendiente'
          AND rep.molde_produccion_id IS NOT NULL
        ORDER BY rep.id
        FOR UPDATE OF rep, pd
    ", ['ensamblaje_id' => $ensamblajeId]);

    foreach ($lineas as $linea) {
        $asociaciones = json_decode($linea['js_producto'] ?? '[]', true) ?: [];
        $claveComponente = null;
        foreach ($receta as $clave => $componente) {
            if ($componente['tipo'] === 'molde' && (int)$linea['molde_id'] === $componente['id']) {
                $claveComponente = $clave;
                break;
            }
            if ($componente['tipo'] === 'producto') {
                foreach ($asociaciones as $asociacion) {
                    if ((int)($asociacion['producto_id'] ?? 0) === $componente['id']) {
                        $claveComponente = $clave;
                        break 2;
                    }
                }
            }
        }
        if ($claveComponente === null) continue;

        $unidad = strtoupper(trim((string)($linea['unidad_codigo'] ?? 'KG')));
        $componente = $receta[$claveComponente];
        $requerido = cantidadRequeridaRecetaEnUnidad($componente, $unidadesArmadas, $unidad);
        $snapshot = json_decode($linea['js_query_consulta_produccion'] ?? '{}', true) ?: [];
        $pasada = $snapshot['pasada'] ?? null;
        $cantidadBase = (float)($linea['cantidad_producida_kg'] ?? 0);
        $salidas = json_decode($linea['js_cantidades_salientes'] ?? '[]', true) ?: [];
        if (is_array($salidas)) {
            foreach ($salidas as $salida) {
                if ((string)($salida['pasada'] ?? '') === (string)($pasada ?? '')) {
                    $cantidadBase = (float)($salida['cantidad'] ?? $salida['cantidad_kg'] ?? $cantidadBase);
                    break;
                }
            }
        }
        $reservadoOriginal = (float)($snapshot['cantidad_reservada_original']
            ?? $linea['cantidad_entrada_produccion'] ?? $snapshot['cantidad_kg'] ?? $cantidadBase);
        $otrosConsumos = executeQuery($conectar, "
            SELECT COALESCE(SUM(COALESCE(rep_u.cantidad_entrada_produccion,
                       NULLIF(rep_u.js_query_consulta_produccion->>'cantidad_kg', '')::numeric,
                       NULLIF(rep_u.js_query_consulta_produccion->>'cantidad', '')::numeric,
                       pd_u.cantidad_producida_kg, 0)), 0) AS cantidad
            FROM rel_ensamblaje_producto rep_u
            JOIN ensamblaje e_u ON e_u.id = rep_u.ensamblaje_id
            JOIN produccion pd_u ON pd_u.id = rep_u.molde_produccion_id
            WHERE rep_u.molde_produccion_id = :produccion_id
              AND rep_u.deleted_at IS NULL AND e_u.deleted_at IS NULL
              AND COALESCE(e_u.proveniente, '') <> 'prod2_pendiente'
              AND rep_u.id <> :rel_id
              AND rep_u.js_query_consulta_produccion->>'pasada' IS NOT DISTINCT FROM CAST(:pasada AS text)
        ", [
            'produccion_id' => (int)$linea['molde_produccion_id'],
            'rel_id' => (int)$linea['id'],
            'pasada' => $pasada === null ? null : (string)$pasada,
        ]);
        $capacidadDisponible = max(0, $cantidadBase - (float)($otrosConsumos[0]['cantidad'] ?? 0));
        $capacidadVinculada = min($reservadoOriginal, $capacidadDisponible);
        $cantidadConsumidaActual = (float)($linea['cantidad_entrada_produccion'] ?? 0);
        $snapshot['cantidad_reservada_original'] = $reservadoOriginal;
        $linea['js_query_consulta_produccion'] = json_encode($snapshot, JSON_UNESCAPED_UNICODE);
        $grupos[$claveComponente][] = [
            'tipo' => 'produccion', 'linea' => $linea, 'cantidad' => $capacidadVinculada,
            'consumido_actual' => $cantidadConsumidaActual, 'requerido' => $requerido,
        ];
    }

    // Un producto también puede llegar como un armado terminado marcado
    // como complemento (p. ej. Pinza Palanita). Se trata igual que otro lote:
    // se registra el consumo real en rel_ensamblaje_producto y se libera el
    // saldo para que pueda alimentar otro armado.
    $complementos = executeQuery($conectar, "
        SELECT ec.id, ec.producto_id, ec.cantidad_peso_kg, ec.unidad_salida_id,
               ec.js_producto_emsamblado, ec.js_moldes_utilizados, ec.proveniente,
               COALESCE(ue.nombre_corto, (SELECT m->>'unidad_produccion_codigo'
                   FROM jsonb_array_elements(COALESCE(ec.js_moldes_utilizados, '[]'::jsonb)) m LIMIT 1), 'kg') AS unidad_codigo
        FROM ensamblaje ec
        LEFT JOIN unidad_medida ue ON ue.id = ec.unidad_salida_id
        WHERE ec.deleted_at IS NULL AND (
            ec.ensamblaje_id_referido = :ensamblaje_id
            OR (ec.ensamblaje_id_referido IS NULL AND EXISTS (
                SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev
                WHERE ev->>'tipo' = 'consumo_complemento'
                  AND ev->>'ensamblaje_id' = :ensamblaje_id_hist::text
                  AND COALESCE(ev->>'anulado','false') <> 'true'
            ))
            OR (ec.proveniente = 'habilitacion_gancho' AND EXISTS (
                SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_l
                WHERE ev_l->>'tipo' = 'vinculo_habilitacion'
                  AND ev_l->>'ensamblaje_id' = :ensamblaje_id_link::text
                  AND COALESCE(ev_l->>'anulado','false') <> 'true'
            ))
        )
        ORDER BY ec.id
        FOR UPDATE OF ec
    ", ['ensamblaje_id' => $ensamblajeId, 'ensamblaje_id_hist' => $ensamblajeId, 'ensamblaje_id_link' => $ensamblajeId]);
    foreach ($complementos as $comp) {
        if (($comp['proveniente'] ?? '') === 'habilitacion_gancho') continue;
        $marcado = json_decode($comp['js_producto_emsamblado'] ?? '{}', true) ?: [];
        foreach ($receta as $clave => $componente) {
            if ($componente['tipo'] !== 'producto') continue;
            if ((int)($marcado['producto_id'] ?? 0) !== $componente['id'] && (int)$comp['producto_id'] !== $componente['id']) continue;
            $unidad = strtoupper(trim((string)$comp['unidad_codigo']));
            $requerido = cantidadRequeridaRecetaEnUnidad($componente, $unidadesArmadas, $unidad);
            $usosComplemento = executeQuery($conectar, "
                SELECT
                    COALESCE((SELECT SUM(NULLIF(ev->>'cantidad', '')::numeric)
                        FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev
                        JOIN ensamblaje e ON e.id = NULLIF(ev->>'ensamblaje_id', '')::bigint
                        WHERE ev->>'tipo' = 'consumo_complemento'
                          AND COALESCE(ev->>'anulado','false') <> 'true' AND e.deleted_at IS NULL), 0)
                    + COALESCE((SELECT SUM(NULLIF(ev_m->>'cantidad', '')::numeric)
                        FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_m
                        WHERE ev_m->>'tipo' = 'merma_componente_externo'
                          AND COALESCE(ev_m->>'anulado','false') <> 'true'), 0) AS usado_total,
                    COALESCE((SELECT SUM(NULLIF(ev_p->>'cantidad', '')::numeric)
                        FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_p
                        WHERE ev_p->>'tipo' = 'consumo_complemento'
                          AND ev_p->>'ensamblaje_id' = :ensamblaje_id::text
                          AND COALESCE(ev_p->>'anulado','false') <> 'true'), 0) AS usado_este
                FROM ensamblaje ec WHERE ec.id = :id
            ", ['id' => $comp['id'], 'ensamblaje_id' => $ensamblajeId]);
            $usadoTotal = (float)($usosComplemento[0]['usado_total'] ?? 0);
            $usadoEste = (float)($usosComplemento[0]['usado_este'] ?? 0);
            $disponible = max(0, (float)$comp['cantidad_peso_kg'] - $usadoTotal + $usadoEste);
            $grupos[$clave][] = [
                'tipo' => 'complemento', 'complemento_id' => (int)$comp['id'],
                'unidad_id' => $comp['unidad_salida_id'], 'cantidad' => $disponible,
                'usado_este' => $usadoEste, 'requerido' => $requerido,
            ];
        }
    }

    foreach ($receta as $clave => $componente) {
        $lotes = $grupos[$clave] ?? [];
        if (!$lotes) throw new Exception("Falta vincular producción o complemento de {$componente['nombre']} antes de finalizar el armado.");
        $requerido = $lotes[0]['requerido'];
        $disponibleVinculado = array_sum(array_column($lotes, 'cantidad'));
        if ($disponibleVinculado + 0.000001 < $requerido) {
            throw new Exception("{$componente['nombre']}: vinculaste " . number_format($disponibleVinculado, 4, '.', '') . ' y la receta requiere ' . number_format($requerido, 4, '.', '') . '. Vincula más producción para finalizar.');
        }
        $restante = $requerido;
        foreach ($lotes as $lote) {
            $usar = min($lote['cantidad'], $restante);
            if ($lote['tipo'] === 'complemento') {
                $deltaComplemento = max(0, $usar - (float)($lote['usado_este'] ?? 0));
                if ($deltaComplemento > 0.000001) {
                    $eventoConsumo = json_encode([
                        'tipo' => 'consumo_complemento',
                        'ensamblaje_id' => $ensamblajeId,
                        'cantidad' => $deltaComplemento,
                        'unidad_id' => $lote['unidad_id'],
                        'unidad_codigo' => $lote['unidad_codigo'],
                        'componente_receta' => $componente['nombre'],
                        'componente_tipo' => $componente['tipo'],
                        'componente_id' => $componente['id'],
                        'fecha' => date('c'),
                    ], JSON_UNESCAPED_UNICODE);
                    executeNonQuery($conectar, "
                        UPDATE ensamblaje
                        SET js_historial = COALESCE(js_historial, '[]'::jsonb) || :evento::jsonb,
                            ensamblaje_id_referido = NULL,
                            update_at = NOW()
                        WHERE id = :id AND (
                            ensamblaje_id_referido = :padre
                            OR EXISTS (
                                SELECT 1 FROM jsonb_array_elements(COALESCE(ensamblaje.js_historial, '[]'::jsonb)) ev_padre
                                WHERE ev_padre->>'tipo' = 'consumo_complemento'
                                  AND ev_padre->>'ensamblaje_id' = :padre_hist::text
                                  AND COALESCE(ev_padre->>'anulado','false') <> 'true'
                            )
                        )
                    ", ['evento' => $eventoConsumo, 'id' => $lote['complemento_id'], 'padre' => $ensamblajeId, 'padre_hist' => $ensamblajeId]);
                } else {
                    executeNonQuery($conectar, "UPDATE ensamblaje SET ensamblaje_id_referido = NULL, update_at = NOW() WHERE id = :id AND ensamblaje_id_referido = :padre", [
                        'id' => $lote['complemento_id'], 'padre' => $ensamblajeId,
                    ]);
                }
                $restante -= $usar;
                continue;
            }
            if ($lote['tipo'] === 'preconsumido') {
                $restante -= $usar;
                continue;
            }
            // Si este lote no hizo falta porque otro lote cubrió la receta,
            // desvincúlalo del armado. Mantener una relación activa con 0
            // podía hacer que otros flujos trataran la producción como usada.
            if ($usar <= 0.000001) {
                if ($conservarVinculosParciales && ($lote['linea']['proveniente'] ?? '') !== 'externo') {
                    $snapshot = json_decode($lote['linea']['js_query_consulta_produccion'] ?? '{}', true) ?: [];
                    $snapshot['cantidad_reservada_original'] = (float)($snapshot['cantidad_reservada_original'] ?? $lote['linea']['cantidad_entrada_produccion'] ?? 0);
                    $snapshot['cantidad_consumida'] = 0;
                    executeNonQuery($conectar, "UPDATE rel_ensamblaje_producto SET cantidad_entrada_produccion = 0, js_query_consulta_produccion = :snapshot::jsonb, update_at = NOW() WHERE id = :id AND deleted_at IS NULL", [
                        'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'id' => $lote['linea']['id'],
                    ]);
                    continue;
                }
                if (($lote['linea']['proveniente'] ?? '') === 'externo') {
                    $snapshot = json_decode($lote['linea']['js_query_consulta_produccion'] ?? '{}', true) ?: [];
                    $snapshot['cantidad_kg'] = 0;
                    $snapshot['cantidad_consumida'] = 0;
                    $snapshot['cantidad_requerida_receta'] = $requerido;
                    $snapshot['componente_receta'] = $componente['nombre'];
                    executeNonQuery($conectar, "
                        UPDATE rel_ensamblaje_producto
                        SET cantidad_entrada_produccion = 0,
                            js_query_consulta_produccion = :snapshot::jsonb,
                            update_at = NOW()
                        WHERE id = :id AND deleted_at IS NULL
                    ", ['snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'id' => $lote['linea']['id']]);
                    continue;
                }
                executeNonQuery($conectar, "
                    UPDATE rel_ensamblaje_producto
                    SET deleted_at = NOW(), update_at = NOW()
                    WHERE id = :id AND deleted_at IS NULL
                ", ['id' => $lote['linea']['id']]);
                continue;
            }
            $snapshot = json_decode($lote['linea']['js_query_consulta_produccion'] ?? '{}', true) ?: [];
            $snapshot['cantidad_reservada_original'] = (float)($snapshot['cantidad_reservada_original'] ?? $lote['linea']['cantidad_entrada_produccion'] ?? 0);
            $snapshot['cantidad_kg'] = $usar;
            $snapshot['cantidad_consumida'] = $usar;
            $snapshot['cantidad_requerida_receta'] = $requerido;
            $snapshot['componente_receta'] = $componente['nombre'];
            executeNonQuery($conectar, "
                UPDATE rel_ensamblaje_producto
                SET cantidad_entrada_produccion = :cantidad,
                    js_query_consulta_produccion = :snapshot::jsonb,
                    update_at = NOW()
                WHERE id = :id
            ", ['cantidad' => $usar, 'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'id' => $lote['linea']['id']]);
            $restante -= $usar;
        }
    }
    recalcularResumenesEnsamblaje($conectar, $ensamblajeId);
}

/** Registra en cada pasada externa el producto recibido y el sobrante real
 * del componente, calculado después de aplicar la receta del armado. */
function guardarRecepcionExternaEnProducciones($conectar, int $ensamblajeId, float $cantidadFinal, ?int $unidadFinalId, string $unidadFinalCodigo, array $mermas): void
{
    $lineas = executeQuery($conectar, "
        SELECT rep.molde_produccion_id AS produccion_id,
               rep.cantidad_entrada_produccion AS cantidad_usada,
               rep.unidad_entrada_id,
               rep.js_query_consulta_produccion,
               pd.js_realizado_por_fuera, pd.js_cantidades_salientes,
               pd.operario_id, pd.js_operarios, pd.color_id, pd.categoria_material_id,
               pd.molde_id, pd.unico_molde_producto,
               up.nombre_corto AS unidad_codigo
        FROM rel_ensamblaje_producto rep
        JOIN produccion pd ON pd.id = rep.molde_produccion_id
        LEFT JOIN unidad_medida up ON up.id = rep.unidad_entrada_id
        WHERE rep.ensamblaje_id = :id AND rep.deleted_at IS NULL
          AND rep.molde_produccion_id IS NOT NULL
        FOR UPDATE OF pd, rep
    ", ['id' => $ensamblajeId]);

    $detallesPorProduccion = [];
    $salidasPorProduccion = [];
    $sobrantesPendientes = [];
    $productoFinal = executeQuery($conectar, "SELECT producto_id FROM ensamblaje WHERE id = :id", ['id' => $ensamblajeId]);
    $productoFinalId = (int)($productoFinal[0]['producto_id'] ?? 0);
    foreach ($lineas as $linea) {
        $snapshot = json_decode($linea['js_query_consulta_produccion'] ?? '{}', true) ?: [];
        $pasada = (int)($snapshot['pasada'] ?? 0);
        if ($pasada <= 0) continue;
        $produccionId = (int)$linea['produccion_id'];
        if (!isset($detallesPorProduccion[$produccionId])) {
            $detallesPorProduccion[$produccionId] = json_decode($linea['js_realizado_por_fuera'] ?? '[]', true) ?: [];
            $salidasPorProduccion[$produccionId] = json_decode($linea['js_cantidades_salientes'] ?? '[]', true) ?: [];
        }
        $envios = &$detallesPorProduccion[$produccionId];
        if (!is_array($envios)) { unset($envios); continue; }
        foreach ($envios as &$envio) {
            if ((int)($envio['pasada'] ?? 0) !== $pasada || strtolower((string)($envio['destino'] ?? '')) !== 'externo') continue;
            $cantidadEnviada = (float)($envio['cantidad_enviada'] ?? 0);
            $cantidadUsada = (float)($linea['cantidad_usada'] ?? 0);
            $claveMerma = $produccionId . ':' . $pasada;
            $mermaInfo = $mermas[$claveMerma] ?? [];
            $cantidadMerma = max(0, (float)($mermaInfo['cantidad'] ?? 0));
            $motivoMerma = trim((string)($mermaInfo['motivo'] ?? ''));
            if ($cantidadUsada > $cantidadEnviada + 0.000001) {
                throw new Exception("La receta requiere más de lo enviado para la producción #{$linea['produccion_id']} (pasada $pasada).");
            }
            if ($cantidadMerma > $cantidadEnviada - $cantidadUsada + 0.000001) {
                throw new Exception("La merma de la producción #{$produccionId} (pasada $pasada) supera la cantidad no consumida.");
            }
            $leftover = max(0, $cantidadEnviada - $cantidadUsada - $cantidadMerma);
            $envio['recepcion'] = [
                'ensamblaje_id' => $ensamblajeId,
                'fecha_recepcion' => date('Y-m-d H:i:s'),
                'cantidad_producto_armado' => $cantidadFinal,
                'unidad_producto_id' => $unidadFinalId,
                'unidad_producto' => $unidadFinalCodigo,
                'cantidad_componente_utilizada' => $cantidadUsada,
                'cantidad_merma' => $cantidadMerma,
                'motivo_merma' => $motivoMerma,
                'cantidad_sobrante' => $leftover,
                'unidad_componente' => $linea['unidad_codigo'] ?: ($envio['unidad'] ?? 'UND'),
            ];
            if ($leftover > 0.000001) {
                $sobrantesPendientes[] = [
                    'produccion_id' => $produccionId,
                    'pasada' => $pasada,
                    'cantidad_enviada' => $cantidadEnviada,
                    'unidad_id' => $linea['unidad_entrada_id'] ? (int)$linea['unidad_entrada_id'] : null,
                    'unidad_codigo' => $linea['unidad_codigo'] ?: ($envio['unidad'] ?? 'UND'),
                    'producto_id' => $productoFinalId,
                    'operario_id' => (int)($linea['operario_id'] ?? 0) ?: null,
                    'js_operarios' => $linea['js_operarios'] ?? '[]',
                    'color_id' => (int)($linea['color_id'] ?? 0) ?: null,
                    'categoria_material_id' => (int)($linea['categoria_material_id'] ?? 0) ?: null,
                    'molde_id' => (int)($linea['molde_id'] ?? 0),
                    'molde_nombre' => $snapshot['molde_nombre'] ?? ('Producción #' . $produccionId),
                    'fecha' => $snapshot['fecha'] ?? null,
                    'retorno_externo_id' => $ensamblajeId,
                ];
            }
            foreach ($salidasPorProduccion[$produccionId] as &$salida) {
                if ((int)($salida['pasada'] ?? 0) === $pasada) {
                    // El sobrante ya regresó a fábrica y vuelve a estar
                    // disponible para la ruta local, sin perder la trazabilidad
                    // original guardada en js_realizado_por_fuera.
                    $salida['destino_ensamblaje'] = 'local';
                    $salida['retorno_externo_id'] = $ensamblajeId;
                    break;
                }
            }
            unset($salida);
            break;
        }
        unset($envio);
        unset($envios);
    }
    foreach ($detallesPorProduccion as $produccionId => $envios) {
        executeNonQuery($conectar, "
            UPDATE produccion SET js_realizado_por_fuera = :detalle::jsonb,
                js_cantidades_salientes = :salidas::jsonb, updated_at = NOW()
            WHERE id = :id
        ", [
            'detalle' => json_encode($envios, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'salidas' => json_encode($salidasPorProduccion[$produccionId] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'id' => (int)$produccionId,
        ]);
    }
    foreach ($sobrantesPendientes as $sobrante) {
        registrarSobranteExternoDisponible($conectar, $sobrante);
    }
}

/** Registra la merma y el saldo que regresó de cada ensamblaje usado como componente externo. */
function guardarRecepcionExternaEnComplementos($conectar, int $ensamblajeId, array $mermas): void
{
    $componentes = executeQuery($conectar, "
        SELECT ec.id, ec.cantidad_peso_kg, ec.js_historial,
               COALESCE((SELECT SUM(NULLIF(ev->>'cantidad', '')::numeric)
                   FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev
                   JOIN ensamblaje padre ON padre.id = NULLIF(ev->>'ensamblaje_id', '')::bigint
                   WHERE ev->>'tipo' = 'consumo_complemento' AND COALESCE(ev->>'anulado','false') <> 'true'
                     AND padre.deleted_at IS NULL), 0) AS consumido_total,
               COALESCE((SELECT SUM(NULLIF(ev->>'cantidad', '')::numeric)
                   FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev
                   WHERE ev->>'tipo' = 'merma_componente_externo' AND COALESCE(ev->>'anulado','false') <> 'true'), 0) AS merma_previa,
               COALESCE((SELECT SUM(NULLIF(ev->>'cantidad', '')::numeric)
                   FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev
                   WHERE ev->>'tipo' = 'consumo_complemento'
                     AND ev->>'ensamblaje_id' = :ensamblaje_id_usado::text
                     AND COALESCE(ev->>'anulado','false') <> 'true'), 0) AS usado_en_este_armado
        FROM ensamblaje ec
        WHERE ec.deleted_at IS NULL
          AND EXISTS (
              SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_ext
              WHERE ev_ext->>'tipo' = 'envio_componente_externo'
                AND COALESCE(ev_ext->>'anulado','false') <> 'true'
          )
          AND EXISTS (
              SELECT 1 FROM jsonb_array_elements(COALESCE(ec.js_historial, '[]'::jsonb)) ev_use
              WHERE ev_use->>'tipo' = 'consumo_complemento'
                AND ev_use->>'ensamblaje_id' = :ensamblaje_id_filtro::text
                AND COALESCE(ev_use->>'anulado','false') <> 'true'
          )
        FOR UPDATE OF ec
    ", [
        'ensamblaje_id_usado' => $ensamblajeId,
        'ensamblaje_id_filtro' => $ensamblajeId,
    ]);

    foreach ($componentes as $componente) {
        $complementoId = (int)$componente['id'];
        $clave = 'complemento:' . $complementoId;
        $mermaInfo = $mermas[$clave] ?? [];
        $cantidadMerma = max(0, (float)($mermaInfo['cantidad'] ?? 0));
        $motivo = trim((string)($mermaInfo['motivo'] ?? ''));
        $saldoAntesMerma = max(0, (float)$componente['cantidad_peso_kg']
            - (float)$componente['consumido_total'] - (float)$componente['merma_previa']);
        if ($cantidadMerma > $saldoAntesMerma + 0.000001) {
            throw new Exception("La merma del componente ensamblado #$complementoId supera el saldo que regresó.");
        }
        $sobrante = max(0, $saldoAntesMerma - $cantidadMerma);
        $evento = [
            'tipo' => 'merma_componente_externo',
            'ensamblaje_id' => $ensamblajeId,
            'cantidad' => $cantidadMerma,
            'motivo' => $motivo,
            'fecha' => date('c'),
        ];
        $retorno = [
            'tipo' => 'retorno_componente_externo',
            'ensamblaje_id' => $ensamblajeId,
            'cantidad_utilizada' => (float)$componente['usado_en_este_armado'],
            'cantidad_merma' => $cantidadMerma,
            'motivo_merma' => $motivo,
            'cantidad_sobrante' => $sobrante,
            'fecha' => date('c'),
        ];
        executeNonQuery($conectar, "
            UPDATE ensamblaje
            SET js_historial = COALESCE(js_historial, '[]'::jsonb)
                    || CAST(:evento_merma AS jsonb) || CAST(:evento_retorno AS jsonb),
                update_at = NOW()
            WHERE id = :id
        ", [
            'evento_merma' => json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'evento_retorno' => json_encode($retorno, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'id' => $complementoId,
        ]);
    }
}

function registrarSobranteExternoDisponible($conectar, array $sobrante): void
{
    $produccionId = (int)$sobrante['produccion_id'];
    $pasada = (int)$sobrante['pasada'];
    $existente = executeQuery($conectar, "
        SELECT rep.id
        FROM rel_ensamblaje_producto rep
        JOIN ensamblaje e ON e.id = rep.ensamblaje_id
        WHERE rep.molde_produccion_id = :produccion_id
          AND rep.deleted_at IS NULL AND e.deleted_at IS NULL
          AND e.proveniente = 'prod2_pendiente'
          AND rep.js_query_consulta_produccion->>'pasada' = :pasada
        LIMIT 1
    ", ['produccion_id' => $produccionId, 'pasada' => (string)$pasada]);
    if (!empty($existente)) return;

    $operarios = json_decode($sobrante['js_operarios'] ?? '[]', true);
    if (!is_array($operarios)) $operarios = [];
    $jsOperarios = json_encode($operarios, JSON_UNESCAPED_UNICODE);
    $evento = obtenerMovimientoSesion('retorno_externo_sobrante', [[
        'campo' => 'Sobrante externo devuelto a ensamblaje local',
        'valor_antes' => '(no disponible)',
        'valor_despues' => "Producción #$produccionId · pasada $pasada",
    ]]);
    $jsEvento = json_encode($evento, JSON_UNESCAPED_UNICODE);
    $ensamblaje = executeQuery($conectar, "
        INSERT INTO ensamblaje (
            producto_id, color_id, categoria_material_id, operario_ortorgado,
            js_derivados_utilizados, js_moldes_utilizados, js_operarios,
            created_at, js_usuario, js_historial, proveniente
        ) VALUES (
            :producto_id, :color_id, :categoria_material_id, :operario_id,
            '[]'::jsonb, '[]'::jsonb, :js_operarios,
            NOW(), :js_usuario, jsonb_build_array(CAST(:js_evento AS jsonb)), 'prod2_pendiente'
        ) RETURNING id
    ", [
        'producto_id' => (int)$sobrante['producto_id'],
        'color_id' => $sobrante['color_id'],
        'categoria_material_id' => $sobrante['categoria_material_id'],
        'operario_id' => $sobrante['operario_id'],
        'js_operarios' => $jsOperarios,
        'js_usuario' => $jsEvento,
        'js_evento' => $jsEvento,
    ]);
    $pendienteId = (int)($ensamblaje[0]['id'] ?? 0);
    if ($pendienteId <= 0) throw new Exception("No se pudo dejar disponible el sobrante de la producción #$produccionId.");

    $snapshot = json_encode([
        'produccion_id' => $produccionId,
        'molde_nombre' => $sobrante['molde_nombre'],
        'producto_id' => (int)$sobrante['producto_id'],
        'pasada' => $pasada,
        'cantidad' => (float)$sobrante['cantidad_enviada'],
        'cantidad_kg' => (float)$sobrante['cantidad_enviada'],
        'cantidad_producida_original' => (float)$sobrante['cantidad_enviada'],
        'unidad_produccion_codigo' => strtoupper((string)$sobrante['unidad_codigo']),
        'fecha' => $sobrante['fecha'],
        'retorno_externo_id' => (int)$sobrante['retorno_externo_id'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    executeNonQuery($conectar, "
        INSERT INTO rel_ensamblaje_producto (
            ensamblaje_id, molde_produccion_id, js_query_consulta_produccion,
            cantidad_entrada_produccion, unidad_entrada_id, created_at
        ) VALUES (
            :ensamblaje_id, :produccion_id, :snapshot::jsonb,
            :cantidad, :unidad_id, NOW()
        )
    ", [
        'ensamblaje_id' => $pendienteId,
        'produccion_id' => $produccionId,
        'snapshot' => $snapshot,
        'cantidad' => (float)$sobrante['cantidad_enviada'],
        'unidad_id' => $sobrante['unidad_id'],
    ]);
}

// Marca el fin real del armado con la hora del servidor. Exige el peso
// (kg) de salida del armado ('peso_kg'), que se guarda en
// ensamblaje.cantidad_peso_kg.
// Marca el fin real del armado con la hora del servidor. Exige la cantidad
// de salida del armado ('peso_kg', nombre del parámetro conservado por
// compatibilidad con el frontend, aunque ahora puede representar kg,
// unidades, u otra unidad configurada en producto.js_configuracion_empaquetado
// .salida_ensamblaje_unidad_medida_id). Se guarda en
// ensamblaje.cantidad_peso_kg (columna conservada por compatibilidad) +
// ensamblaje.unidad_salida_id (snapshot de qué unidad se usó). Si el
// producto no tiene esa config definida, se asume kg (comportamiento
// previo a este cambio, para no romper productos ya configurados solo
// parcialmente).
function finalizarEnsamblaje(int $id)
{
    $conectar = conectar_oll_BD();
    if (!$id) responder(false, 'ID inválido.');
    $conectar->beginTransaction();

    $cantidadSalida = isset($_POST['peso_kg']) && $_POST['peso_kg'] !== '' ? floatval($_POST['peso_kg']) : null;
    $mermasExterno = json_decode((string)($_POST['mermas'] ?? '{}'), true);
    if (!is_array($mermasExterno)) $mermasExterno = [];

    $existe = executeQuery(
        $conectar,
        "SELECT e.id, e.deleted_at, e.inicio, e.fin, e.producto_id, e.js_producto_emsamblado, e.proveniente, e.js_historial,
                array_to_json(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS avances_json,
                " . sqlEsMultiMoldeCompleto('e', 'p') . " AS es_multi_molde_completo,
                p.js_configuracion_empaquetado,
                to_json(p.js_configuracion_armado) AS js_configuracion_armado_json
         FROM ensamblaje e
         LEFT JOIN producto p ON p.id = e.producto_id
         WHERE e.id = :id
         FOR UPDATE OF e",
        ['id' => $id]
    );
    if (empty($existe)) responder(false, 'Registro de ensamblaje no encontrado.');
    $ensamblaje = $existe[0];
    $esRecepcionExterna = ($ensamblaje['proveniente'] ?? '') === 'externo';
    if ($esRecepcionExterna && !esAdministradorSesionEnsamblaje()) {
        responder(false, 'Solo un administrador puede confirmar el retorno de un ensamblaje externo.');
    }
    verificarPropiedadEnsamblaje($conectar, $id);
    $enviarAutomaticamenteEmpaquetado = $esRecepcionExterna
        || (($ensamblaje['proveniente'] ?? '') !== 'habilitacion_gancho'
            && valorBooleanoEnsamblaje($ensamblaje['es_multi_molde_completo'] ?? false));

    $configEmpaquetado = json_decode($ensamblaje['js_configuracion_empaquetado'] ?? '{}', true) ?: [];
    $unidadSalidaId = !empty($configEmpaquetado['salida_ensamblaje_unidad_medida_id'])
        ? intval($configEmpaquetado['salida_ensamblaje_unidad_medida_id'])
        : null;

    $unidadLabel = 'kg';
    if ($unidadSalidaId) {
        $u = executeQuery($conectar, "SELECT nombre_corto FROM unidad_medida WHERE id = :id", ['id' => $unidadSalidaId]);
        if (!empty($u)) $unidadLabel = $u[0]['nombre_corto'];
    }
    if (($ensamblaje['proveniente'] ?? '') === 'habilitacion_gancho') {
        $unidadSalidaId = null;
        $unidadLabel = 'kg';
    }
    $avancesRegistrados = json_decode((string)($ensamblaje['avances_json'] ?? '[]'), true) ?: [];
    $avancePesoAcumulado = array_sum(array_map(static fn($evento): float => ($evento['tipo'] ?? '') === 'avance_peso'
        && strtoupper((string)($evento['unidad_salida_codigo'] ?? '')) === 'KG'
        ? (float)($evento['cantidad_salida'] ?? 0) : 0.0, $avancesRegistrados));
    $unidadesTerminadas = array_sum(array_map(static fn($evento): float => ($evento['tipo'] ?? '') === 'producto_terminado'
        ? (float)($evento['cantidad_salida'] ?? 0) : 0.0, $avancesRegistrados));
    if ($unidadesTerminadas > 0) {
        if (!in_array(strtoupper(trim($unidadLabel)), ['UND','UNID','UNIDAD','UNIDADES','PZA','PIEZA'], true)) {
            responder(false, 'Hay conteos de producto terminado en UND, pero la salida del producto no está configurada en unidades.');
        }
        $cantidadSalida = $unidadesTerminadas;
    }

    if (!empty($ensamblaje['deleted_at'])) responder(false, 'No puedes finalizar un ensamblaje inactivo.');
    if (!$esRecepcionExterna && empty($ensamblaje['inicio'])) responder(false, 'Primero debes iniciar el ensamblaje.');
    if (!empty($ensamblaje['fin'])) responder(false, 'Este ensamblaje ya fue finalizado.');
    if ($cantidadSalida === null || $cantidadSalida <= 0) {
        responder(false, "Debes indicar la cantidad de salida ($unidadLabel) de este armado para poder finalizarlo.");
    }
    // En los armados de Pinza Palanita sin receta de reparto, cada avance es
    // un pesaje acumulable; el número ingresado al finalizar es lo producido
    // desde el último control, no reemplaza los kg ya registrados.
    if ($avancePesoAcumulado > 0 && $unidadesTerminadas <= 0
        && in_array(strtoupper(trim($unidadLabel)), ['KG','KGS','KILOGRAMO','KILOGRAMOS'], true)) {
        $cantidadSalida += $avancePesoAcumulado;
    }
    $cantidadAvanzada = array_sum(array_map(static function ($avance) use ($unidadSalidaId, $unidadLabel): float {
        // Los avances por etapa son pesos intermedios y pueden volver a
        // incluir el prearmado de etapas anteriores; no se suman como salida final.
        if (($avance['tipo'] ?? '') === 'producto_terminado' || !empty($avance['componentes_consumidos'])) return 0.0;
        $unidadAvanceId = (int)($avance['unidad_salida_id'] ?? 0);
        $mismaUnidad = $unidadSalidaId
            ? $unidadAvanceId === $unidadSalidaId
            : strtoupper(trim((string)($avance['unidad_salida_codigo'] ?? ''))) === strtoupper(trim($unidadLabel));
        return $mismaUnidad ? (float)($avance['cantidad_salida'] ?? 0) : 0.0;
    }, $avancesRegistrados));
    if ($cantidadSalida + 0.000001 < $cantidadAvanzada) {
        responder(false, 'La salida final no puede ser menor que la suma de los avances ya registrados ('
            . number_format($cantidadAvanzada, 4, '.', '') . " $unidadLabel).");
    }

    try {
        $cambios = [[
            'campo' => $esRecepcionExterna ? 'Retorno externo recibido' : 'Fin de ensamblaje',
            'valor_antes' => $esRecepcionExterna ? '(pendiente de recepción)' : '(en curso)',
            'valor_despues' => ($esRecepcionExterna ? 'Recibido ahora' : 'Finalizado ahora') . " · {$cantidadSalida} {$unidadLabel}",
        ]];
        if ($enviarAutomaticamenteEmpaquetado) {
            $cambios[] = ['campo' => 'Envío a empaquetado', 'valor_antes' => '(no enviado)', 'valor_despues' => 'Enviado automáticamente al finalizar el colgador multi-molde'];
            if (!empty($ensamblaje['js_producto_emsamblado'])) {
                $cambios[] = ['campo' => 'Complemento', 'valor_antes' => 'Marcado como complemento', 'valor_despues' => 'Liberado para empaquetado como colgador multi-molde completo'];
            }
        }
        $movimiento   = obtenerMovimientoSesion($esRecepcionExterna ? 'registrar_retorno_externo' : 'finalizar_ensamblaje', $cambios);
        $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
        $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

        $configArmado = ($ensamblaje['proveniente'] ?? '') === 'habilitacion_gancho'
            ? recetaHabilitacionDesdeHistorial($ensamblaje['js_historial'] ?? '[]')
            : (json_decode($ensamblaje['js_configuracion_armado_json'] ?? '[]', true) ?: []);
        if (!empty($configArmado)) {
            if (($ensamblaje['proveniente'] ?? '') === 'habilitacion_gancho') {
                $pesoUnidad = array_sum(array_map('pesoRecetaComponenteGramos', $configArmado));
                if ($pesoUnidad <= 0) throw new Exception('La habilitación no tiene pesos configurados para calcular el consumo de sus componentes.');
                $unidadesParaReceta = $cantidadSalida * 1000 / $pesoUnidad;
            } else {
                $unidadesParaReceta = cantidadUnidadesParaReceta($conectar, $cantidadSalida, $unidadSalidaId, $unidadLabel);
            }
            aplicarConsumoConfiguracionArmado($conectar, $id, $unidadesParaReceta, $configArmado);
        }
        if ($esRecepcionExterna) {
            if (empty($configArmado)) throw new Exception('El producto no tiene receta de armado configurada; no se pueden calcular los sobrantes externos.');
            guardarRecepcionExternaEnProducciones($conectar, $id, $cantidadSalida, $unidadSalidaId, $unidadLabel, $mermasExterno);
            guardarRecepcionExternaEnComplementos($conectar, $id, $mermasExterno);
        }

        executeNonQuery($conectar, "
            UPDATE ensamblaje SET
                fin              = NOW(),
                cantidad_peso_kg = :cantidad_salida,
                unidad_salida_id = :unidad_salida_id,
                enviado_empaquetado = CASE WHEN :auto_enviar THEN TRUE ELSE enviado_empaquetado END,
                fecha_envio_empaquetado = CASE WHEN :auto_fecha THEN NOW() ELSE fecha_envio_empaquetado END,
                js_producto_emsamblado = CASE WHEN :auto_liberar_complemento THEN NULL ELSE js_producto_emsamblado END,
                update_at        = NOW(),
                js_usuario       = :js_session,
                js_historial     = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id
        ", [
            'id'               => $id,
            'cantidad_salida'  => $cantidadSalida,
            'unidad_salida_id' => $unidadSalidaId,
            'auto_enviar'      => $enviarAutomaticamenteEmpaquetado,
            'auto_fecha'       => $enviarAutomaticamenteEmpaquetado,
            'auto_liberar_complemento' => $enviarAutomaticamenteEmpaquetado,
            'js_session'       => $js_session,
            'js_historial'     => $js_historial,
        ]);

        $conectar->commit();
        notificarEnsamblajeFinalizado(
            $conectar,
            $id,
            (float)$cantidadSalida,
            $unidadLabel,
            $esRecepcionExterna,
            $enviarAutomaticamenteEmpaquetado
        );
        responder(true, $esRecepcionExterna
            ? 'Retorno externo registrado y enviado automáticamente a Empaquetado.'
            : ($enviarAutomaticamenteEmpaquetado
                ? 'Ensamblaje finalizado y enviado automáticamente a Empaquetado.'
                : 'Ensamblaje finalizado.'));
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error finalizando ensamblaje: " . $e->getMessage());
        responder(false, 'No se pudo finalizar el ensamblaje: ' . $e->getMessage());
    }
}
// Marca un ensamblaje YA FINALIZADO como complemento de otro producto
// ($producto_objetivo_id). Solo guarda la intención en
// ensamblaje.js_producto_emsamblado; NO toca ensamblaje_id_referido — ese
// campo se llena después, cuando alguien lo VINCULA de verdad dentro de
// otro armado (vía guardarEnsamblaje / insertarLineasEnsamblaje).
function marcarComplemento()
{
    $conectar = conectar_oll_BD();
    $id = intval($_POST['id'] ?? 0);
    $productoObjetivoId = intval($_POST['producto_objetivo_id'] ?? 0);
    $colorObjetivoId = intval($_POST['color_objetivo_id'] ?? 0) ?: null;

    if (!$id) responder(false, 'ID inválido.');
    if ($productoObjetivoId <= 0) responder(false, 'Debes elegir el producto (y color) al que va a complementar.');

    $existe = executeQuery(
        $conectar,
        "SELECT e.id, e.deleted_at, e.fin, e.producto_id, p.codigo AS producto_codigo, e.js_producto_emsamblado, e.ensamblaje_id_referido, e.categoria_material_id, e.enviado_empaquetado,
                " . sqlEsMultiMoldeCompleto('e', 'p') . " AS es_multi_molde_completo,
                cm.nombre AS categoria_material_nombre
         FROM ensamblaje e
         LEFT JOIN producto p ON p.id = e.producto_id
         LEFT JOIN categoria_material cm ON cm.id = e.categoria_material_id
         WHERE e.id = :id",
        ['id' => $id]
    );
    if (empty($existe)) responder(false, 'Registro de ensamblaje no encontrado.');
    $e = $existe[0];
    verificarPropiedadEnsamblaje($conectar, $id);

    if (strtoupper((string)($e['producto_codigo'] ?? '')) === 'PI') {
        responder(false, 'La Pinza Palanita queda disponible localmente por su receta. Se asigna al Osito o al Ovalado al seleccionarla en el ensamblaje, sin marcar un producto de destino aquí.');
    }

    if (!empty($e['deleted_at'])) responder(false, 'No puedes marcar como complemento un ensamblaje inactivo.');
    if (empty($e['fin'])) responder(false, 'Solo puedes marcar como complemento un ensamblaje ya finalizado.');
    if (componenteEnsamblajeEnviadoExterior($conectar, $id)) responder(false, 'Este ensamblaje ya está destinado al exterior y no puede cambiarse a componente local.');
    if (!empty($e['js_producto_emsamblado'])) responder(false, 'Este ensamblaje ya fue marcado como complemento.');
    if (!empty($e['ensamblaje_id_referido'])) responder(false, 'Este ensamblaje ya está siendo utilizado como complemento.');
    if (!empty($e['enviado_empaquetado'])) responder(false, 'Este ensamblaje ya fue enviado a empaquetado; no puede marcarse como complemento.');
    if (valorBooleanoEnsamblaje($e['es_multi_molde_completo'] ?? false)) {
        responder(false, 'Este producto ya reúne todos sus moldes de ensamblaje y debe pasar a Empaquetado, no quedar como complemento.');
    }
    if ($e['categoria_material_id'] === null) {
        responder(false, 'Este armado no tiene una categoría de material definida (o mezcla varias): no puede complementar. Envíalo a Empaquetado en su lugar.');
    }
    if (stripos((string)($e['categoria_material_nombre'] ?? ''), 'primera') === false) {
        responder(false, 'Solo los armados de Primera Categoría pueden pasar como complemento a los colgadores. Los de Segunda Categoría siguen como producto propio hacia Empaquetado.');
    }
    // Unidad de salida del PROPIO producto de este ensamblaje (misma lógica
// que finalizarEnsamblaje).
    $productoInfoConfig = executeQuery($conectar, "SELECT js_configuracion_empaquetado FROM producto WHERE id = :id", ['id' => $e['producto_id']]);
    $configEmpaquetado = json_decode($productoInfoConfig[0]['js_configuracion_empaquetado'] ?? '{}', true) ?: [];
    $unidadSalidaId = !empty($configEmpaquetado['salida_ensamblaje_unidad_medida_id'])
        ? intval($configEmpaquetado['salida_ensamblaje_unidad_medida_id'])
        : null;
    $unidadLabel = 'kg';
    if ($unidadSalidaId) {
        $u = executeQuery($conectar, "SELECT nombre_corto FROM unidad_medida WHERE id = :id", ['id' => $unidadSalidaId]);
        if (!empty($u)) $unidadLabel = $u[0]['nombre_corto'];
    }

    $cantidadEnsamblada = isset($_POST['cantidad_ensamblada']) && $_POST['cantidad_ensamblada'] !== ''
        ? floatval($_POST['cantidad_ensamblada']) : null;
    if ($cantidadEnsamblada === null || $cantidadEnsamblada <= 0) {
        responder(false, "Debes indicar la cantidad ensamblada ($unidadLabel) que va a complementar.");
    }

    // Color propio de ESTE ensamblaje, resuelto vía sus producciones vinculadas.
    $colorPropioRow = executeQuery($conectar, "
        SELECT COALESCE(e.color_id, own.color_id) AS color_id, coalesce(cfinal.nombre, co.nombre) AS color_nombre
        FROM ensamblaje e
        LEFT JOIN color cfinal ON cfinal.id = e.color_id
        LEFT JOIN LATERAL (
            SELECT p0.color_id FROM rel_ensamblaje_producto rep0
            JOIN produccion p0 ON p0.id = rep0.molde_produccion_id
            JOIN molde m0 ON m0.id = p0.molde_id
            LEFT JOIN color c0 ON c0.id = p0.color_id
            WHERE rep0.ensamblaje_id = e.id AND rep0.deleted_at IS NULL
              AND NOT (UPPER(COALESCE(c0.nombre, '')) = 'BLANCO'
                AND (SELECT COUNT(DISTINCT (assoc->>'producto_id')::bigint)
                     FROM jsonb_array_elements(COALESCE(m0.js_producto, '[]'::jsonb)) assoc) > 1)
            ORDER BY rep0.id LIMIT 1
        ) own ON true
        LEFT JOIN color co ON co.id = own.color_id
        WHERE e.id = :id
    ", ['id' => $id]);
    $colorPropioId = $colorPropioRow[0]['color_id'] ?? null;
    $colorPropioNombre = $colorPropioRow[0]['color_nombre'] ?? null;

    $esAutoComplemento = ($productoObjetivoId == $e['producto_id']);

    if ($esAutoComplemento) {
        // Auto-complemento: el color SIEMPRE es el propio (heredado de su
        // producción). No requiere que exista ya otro armado abierto: el
        // producto+color ya se conocen por definición.
        if ($colorPropioId === null) {
            responder(false, 'No se pudo determinar el color de este armado (no tiene producciones vinculadas con color). No se puede auto-complementar.');
        }
        $colorFinalId = $colorPropioId;
        $colorFinalNombre = $colorPropioNombre;
    } else {
        // Complemento hacia OTRO producto: exige color EXACTO y que ese
        // producto+color+categoría siga con al menos un armado propio,
        // finalizado y libre (sigue "vivo" en el módulo).
        if ($colorObjetivoId === null) {
            responder(false, 'Debes elegir también el color del producto objetivo.');
        }
        if ($colorPropioId !== null && intval($colorPropioId) !== intval($colorObjetivoId)) {
            responder(false, 'El color de este armado no coincide con el color del producto objetivo. Deben ser exactamente el mismo color.');
        }

        $objetivoConMismaCategoria = executeQuery(
            $conectar,
            "SELECT t1.id
             FROM ensamblaje t1
             JOIN producto objetivo_pr ON objetivo_pr.id = t1.producto_id
             WHERE t1.producto_id = :producto_id AND t1.deleted_at IS NULL AND t1.fin IS NOT NULL
               AND t1.ensamblaje_id_referido IS NULL AND t1.categoria_material_id = :categoria_material_id
               AND NOT " . sqlEsMultiMoldeCompleto('t1', 'objetivo_pr') . "
               AND t1.id != :propio_id
               AND COALESCE(t1.color_id, (
                    SELECT pd.color_id FROM rel_ensamblaje_producto rep
                    JOIN produccion pd ON pd.id = rep.molde_produccion_id
                    WHERE rep.ensamblaje_id = t1.id AND rep.deleted_at IS NULL LIMIT 1
               )) = :color_id
             LIMIT 1",
            [
                'producto_id' => $productoObjetivoId,
                'categoria_material_id' => $e['categoria_material_id'],
                'propio_id' => $id,
                'color_id' => $colorObjetivoId,
            ]
        );
        if (empty($objetivoConMismaCategoria)) {
            responder(false, 'El producto/color objetivo no tiene un armado propio, de la misma categoría de material y mismo color, para complementar.');
        }
        $colorFinalId = $colorObjetivoId;
        $colorRow = executeQuery($conectar, "SELECT nombre FROM color WHERE id = :id", ['id' => $colorObjetivoId]);
        $colorFinalNombre = $colorRow[0]['nombre'] ?? null;
    }

    $productoObjetivo = executeQuery(
        $conectar,
        "SELECT id, codigo, descripcion FROM producto WHERE id = :id AND activo = true",
        ['id' => $productoObjetivoId]
    );
    if (empty($productoObjetivo)) responder(false, 'El producto objetivo no existe o está inactivo.');
    $p = $productoObjetivo[0];

    if (!$esAutoComplemento) {
        $compatibilidad = executeQuery($conectar, "
            SELECT " . sqlEsComplementoCompatible('e', 'origen', 'destino') . " AS compatible
            FROM ensamblaje e
            JOIN producto origen ON origen.id = e.producto_id
            JOIN producto destino ON destino.id = :producto_objetivo_id
            WHERE e.id = :ensamblaje_id
        ", ['producto_objetivo_id' => $productoObjetivoId, 'ensamblaje_id' => $id]);
        if (empty($compatibilidad) || !valorBooleanoEnsamblaje($compatibilidad[0]['compatible'] ?? false)) {
            responder(false, 'Este producto ensamblado no es un complemento configurado ni comparte moldes con el producto elegido.');
        }
    }

    $jsProductoEmsamblado = json_encode([
        'producto_id'  => $p['id'],
        'codigo'       => $p['codigo'],
        'descripcion'  => $p['descripcion'],
        'color_id'     => $colorFinalId,
        'color_nombre' => $colorFinalNombre,
    ], JSON_UNESCAPED_UNICODE);

    $cambios = [[
        'campo' => 'Complemento', 'valor_antes' => '(sin marcar)',
        'valor_despues' => "Complementa a {$p['codigo']} - {$p['descripcion']}" . ($colorFinalNombre ? " ({$colorFinalNombre})" : '')
            . ($esAutoComplemento ? ' [auto-complemento, mismo producto]' : ''),
    ]];
    $movimiento   = obtenerMovimientoSesion('marcar_complemento', $cambios);
    $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

    executeNonQuery($conectar, "
        UPDATE ensamblaje SET
            js_producto_emsamblado = :js_producto_emsamblado,
            cantidad_peso_kg       = :cantidad_ensamblada,
            unidad_salida_id       = :unidad_salida_id,
            update_at              = NOW(),
            js_usuario              = :js_session,
            js_historial            = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
        WHERE id = :id
    ", [
        'id'                     => $id,
        'js_producto_emsamblado' => $jsProductoEmsamblado,
        'cantidad_ensamblada'    => $cantidadEnsamblada,
        'unidad_salida_id'       => $unidadSalidaId,
        'js_session'             => $js_session,
        'js_historial'           => $js_historial,
    ]);

    responder(true, "Ensamblaje marcado como complemento de {$p['codigo']} - {$p['descripcion']}" . ($colorFinalNombre ? " ({$colorFinalNombre})" : '') . ".");
}

/** Marca un ensamblaje local de primera como componente que puede salir a un servicio externo. */
function componenteEnsamblajeEnviadoExterior($db, int $id): bool
{
    if ($id <= 0) return false;
    $r = executeQuery($db, "
        SELECT EXISTS (
            SELECT 1 FROM ensamblaje e
            CROSS JOIN LATERAL jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev
            WHERE e.id = :id AND ev->>'tipo' = 'envio_componente_externo'
              AND COALESCE(ev->>'anulado', 'false') <> 'true'
        ) AS enviado
    ", ['id' => $id]);
    return !empty($r) && valorBooleanoEnsamblaje($r[0]['enviado'] ?? false);
}

function enviarComponenteEnsambladoAlExterior(): void
{
    if (!esAdministradorSesionEnsamblaje() && !esOperarioSesion()) {
        responderAcceso(403, 'Solo un administrador o el operario asignado puede registrar el envío del componente.');
    }
    $id = (int)($_POST['id'] ?? 0);
    $destinatario = trim((string)($_POST['enviado_a'] ?? ''));
    if ($id <= 0) responder(false, 'ID de ensamblaje inválido.');
    if ($destinatario === '' || mb_strlen($destinatario) > 160) responder(false, 'Indica el nombre del destinatario (máximo 160 caracteres).');

    $db = conectar_oll_BD();
    $db->beginTransaction();
    try {
        $filas = executeQuery($db, "
            SELECT e.id, e.fin, e.deleted_at, e.enviado_empaquetado, e.ensamblaje_id_referido, e.proveniente,
                   p.codigo AS producto_codigo,
                   e.js_producto_emsamblado, e.js_historial, cm.nombre AS categoria_material_nombre,
                   " . sqlEsMultiMoldeCompleto('e', 'p') . " AS es_multi_molde_completo,
                   GREATEST(0, COALESCE(e.cantidad_peso_kg, 0)
                     - COALESCE((SELECT SUM(NULLIF(ev->>'cantidad', '')::numeric)
                         FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev
                         JOIN ensamblaje eus ON eus.id = NULLIF(ev->>'ensamblaje_id', '')::bigint
                         WHERE ev->>'tipo' = 'consumo_complemento' AND COALESCE(ev->>'anulado','false') <> 'true'
                           AND eus.deleted_at IS NULL), 0)
                     - COALESCE((SELECT SUM(NULLIF(ev_m->>'cantidad', '')::numeric)
                         FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_m
                         WHERE ev_m->>'tipo' = 'merma_componente_externo' AND COALESCE(ev_m->>'anulado','false') <> 'true'), 0)) AS disponible,
                   EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_ext
                           WHERE ev_ext->>'tipo' = 'envio_componente_externo'
                             AND COALESCE(ev_ext->>'anulado','false') <> 'true') AS ya_enviado,
                   EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_local
                           WHERE ev_local->>'tipo' = 'ruta_componente_local'
                             AND COALESCE(ev_local->>'anulado','false') <> 'true') AS ya_local
            FROM ensamblaje e
            LEFT JOIN producto p ON p.id = e.producto_id
            LEFT JOIN categoria_material cm ON cm.id = e.categoria_material_id
            WHERE e.id = :id
            FOR UPDATE OF e
        ", ['id' => $id]);
        if (!$filas) throw new RuntimeException('No se encontró el ensamblaje.');
        $e = $filas[0];
        if (esOperarioSesion()) verificarPropiedadEnsamblaje($db, $id);
        if (!FEATURE_RUTA_EXTERIOR_PINZA_PALANITA && strtoupper((string)($e['producto_codigo'] ?? '')) === 'PI') {
            throw new RuntimeException('La ruta exterior de Pinza Palanita está desactivada; por ahora se considera local automáticamente.');
        }
        if (!empty($e['deleted_at'])) throw new RuntimeException('No puedes enviar un ensamblaje inactivo.');
        if (($e['proveniente'] ?? '') === 'externo') throw new RuntimeException('Solo puedes enviar al exterior un componente que fue ensamblado localmente.');
        if (($e['proveniente'] ?? '') === 'habilitacion_gancho') throw new RuntimeException('La habilitación de gancho + cadenita se utiliza localmente en ovalado u osito.');
        if (empty($e['fin'])) throw new RuntimeException('Primero debes finalizar el ensamblaje local.');
        if (stripos((string)($e['categoria_material_nombre'] ?? ''), 'primera') === false) {
            throw new RuntimeException('Solo los componentes de primera categoría pueden enviarse como parte de otro armado.');
        }
        if (valorBooleanoEnsamblaje($e['es_multi_molde_completo'] ?? false) || !empty($e['enviado_empaquetado'])) {
            throw new RuntimeException('Este ensamblaje ya es un producto terminado independiente y no se puede enviar como componente.');
        }
        if (!empty($e['ensamblaje_id_referido'])) throw new RuntimeException('Este ensamblaje ya está reservado como componente de otro armado.');
        if (!empty($e['js_producto_emsamblado']) && strtoupper((string)($e['producto_codigo'] ?? '')) !== 'PI') throw new RuntimeException('Este ensamblaje ya está reservado para la ruta de componente local.');
        if (valorBooleanoEnsamblaje($e['ya_enviado'] ?? false)) throw new RuntimeException('Este ensamblaje ya fue marcado para servicio externo.');
        if (valorBooleanoEnsamblaje($e['ya_local'] ?? false)) throw new RuntimeException('Este ensamblaje ya quedó seleccionado para la ruta local.');
        if ((float)($e['disponible'] ?? 0) <= 0) throw new RuntimeException('Este ensamblaje no tiene saldo disponible para enviar.');

        $cambio = obtenerMovimientoSesion('envio_componente_externo', [[
            'campo' => 'Componente enviado al exterior',
            'valor_antes' => '(disponible local)',
            'valor_despues' => $destinatario . ' · ' . number_format((float)$e['disponible'], 3, '.', '') . ' unidad(es)',
        ]]);
        $evento = array_merge($cambio, [
            'tipo' => 'envio_componente_externo',
            'fecha' => date('c'),
            'enviado_a' => $destinatario,
            'cantidad_enviada' => (float)$e['disponible'],
        ]);
        $jsonEvento = json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        executeNonQuery($db, "
            UPDATE ensamblaje
            SET js_historial = COALESCE(js_historial, '[]'::jsonb) || CAST(:evento AS jsonb),
                js_usuario = CAST(:usuario AS jsonb), update_at = NOW()
            WHERE id = :id
        ", ['evento' => $jsonEvento, 'usuario' => $jsonEvento, 'id' => $id]);
        $db->commit();
        responder(true, 'Componente marcado para enviarse al exterior. Ya estará disponible solo en ensamblajes externos compatibles.');
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** Registra la decisión local de Pinza Palanita sin asignarla a un producto específico. */
function seleccionarComponenteEnsambladoLocal(): void
{
    if (!esAdministradorSesionEnsamblaje() && !esOperarioSesion()) {
        responderAcceso(403, 'Solo un administrador o el operario asignado puede seleccionar la ruta local.');
    }
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) responder(false, 'ID de ensamblaje inválido.');

    $db = conectar_oll_BD();
    $db->beginTransaction();
    try {
        $filas = executeQuery($db, "
            SELECT e.id, e.fin, e.deleted_at, e.enviado_empaquetado, e.ensamblaje_id_referido,
                   e.proveniente, e.cantidad_peso_kg, p.codigo AS producto_codigo,
                   cm.nombre AS categoria_material_nombre,
                   " . sqlEsMultiMoldeCompleto('e', 'p') . " AS es_multi_molde_completo,
                   GREATEST(0, COALESCE(e.cantidad_peso_kg, 0)
                     - COALESCE((SELECT SUM(NULLIF(ev->>'cantidad', '')::numeric)
                         FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev
                         JOIN ensamblaje eus ON eus.id = NULLIF(ev->>'ensamblaje_id', '')::bigint
                         WHERE ev->>'tipo' = 'consumo_complemento' AND COALESCE(ev->>'anulado','false') <> 'true'
                           AND eus.deleted_at IS NULL), 0)
                     - COALESCE((SELECT SUM(NULLIF(ev_m->>'cantidad', '')::numeric)
                         FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_m
                         WHERE ev_m->>'tipo' = 'merma_componente_externo' AND COALESCE(ev_m->>'anulado','false') <> 'true'), 0)) AS disponible,
                   EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_ext
                           WHERE ev_ext->>'tipo' = 'envio_componente_externo'
                             AND COALESCE(ev_ext->>'anulado','false') <> 'true') AS ya_enviado,
                   EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(e.js_historial, '[]'::jsonb)) ev_local
                           WHERE ev_local->>'tipo' = 'ruta_componente_local'
                             AND COALESCE(ev_local->>'anulado','false') <> 'true') AS ya_local
            FROM ensamblaje e
            LEFT JOIN producto p ON p.id = e.producto_id
            LEFT JOIN categoria_material cm ON cm.id = e.categoria_material_id
            WHERE e.id = :id
            FOR UPDATE OF e
        ", ['id' => $id]);
        if (!$filas) throw new RuntimeException('No se encontró el ensamblaje.');
        $e = $filas[0];
        if (esOperarioSesion()) verificarPropiedadEnsamblaje($db, $id);
        if (!empty($e['deleted_at'])) throw new RuntimeException('No puedes seleccionar la ruta de un ensamblaje inactivo.');
        if (($e['proveniente'] ?? '') === 'externo') throw new RuntimeException('Este ensamblaje proviene de un servicio externo.');
        if (($e['proveniente'] ?? '') === 'habilitacion_gancho') throw new RuntimeException('La habilitación de gancho + cadenita ya queda disponible localmente para ovalado y osito.');
        if (empty($e['fin'])) throw new RuntimeException('Primero debes finalizar el ensamblaje.');
        if (strtoupper((string)($e['producto_codigo'] ?? '')) !== 'PI') throw new RuntimeException('Esta selección de ruta local está habilitada para Pinza Palanita.');
        if (!FEATURE_RUTA_EXTERIOR_PINZA_PALANITA) throw new RuntimeException('La selección explícita de ruta está desactivada. La Pinza Palanita se considera local automáticamente por ahora.');
        if (stripos((string)($e['categoria_material_nombre'] ?? ''), 'primera') === false) throw new RuntimeException('Solo Pinza Palanita de primera categoría puede quedar como componente local.');
        if (valorBooleanoEnsamblaje($e['es_multi_molde_completo'] ?? false) || !empty($e['enviado_empaquetado'])) throw new RuntimeException('Este ensamblaje ya está completo para empaquetado.');
        if (!empty($e['ensamblaje_id_referido'])) throw new RuntimeException('Este ensamblaje ya está reservado en otro armado.');
        if (valorBooleanoEnsamblaje($e['ya_enviado'] ?? false)) throw new RuntimeException('Este ensamblaje ya fue enviado al exterior.');
        if (valorBooleanoEnsamblaje($e['ya_local'] ?? false)) throw new RuntimeException('La ruta local ya fue seleccionada para este ensamblaje.');
        if ((float)($e['disponible'] ?? 0) <= 0) throw new RuntimeException('Este ensamblaje ya no tiene saldo disponible.');

        $movimiento = obtenerMovimientoSesion('ruta_componente_local', [[
            'campo' => 'Ruta de Pinza Palanita',
            'valor_antes' => 'Sin seleccionar',
            'valor_despues' => 'Local · disponible para Osito y Ovalado según sus recetas',
        ]]);
        $evento = array_merge($movimiento, [
            'tipo' => 'ruta_componente_local',
            'fecha' => date('c'),
            'cantidad_disponible' => (float)$e['disponible'],
        ]);
        $json = json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        executeNonQuery($db, "
            UPDATE ensamblaje
            SET js_historial = COALESCE(js_historial, '[]'::jsonb) || CAST(:evento AS jsonb),
                js_usuario = CAST(:usuario AS jsonb), update_at = NOW()
            WHERE id = :id
        ", ['evento' => $json, 'usuario' => $json, 'id' => $id]);
        $db->commit();
        responder(true, 'Ruta local seleccionada. La Pinza queda disponible para los productos compatibles y cada armado consumirá lo que indique su receta.');
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        responder(false, $e->getMessage());
    }
}
// Envía un ensamblaje YA FINALIZADO directo a Empaquetado, como producto
// terminado independiente, SIN pasar por COMPLEMENTAR. Mutuamente
// excluyente con "marcar como complemento": una vez elegido un camino,
// el otro deja de estar disponible (el frontend oculta el botón; aquí se
// revalida por si acaso).
function pasarAEmpaquetado(int $id)
{
    $conectar = conectar_oll_BD();
    if (!$id) responder(false, 'ID inválido.');

    $existe = executeQuery(
        $conectar,
        "SELECT e.id, e.deleted_at, e.fin, e.enviado_empaquetado, e.proveniente, e.js_producto_emsamblado,
                " . sqlEsMultiMoldeCompleto('e', 'p') . " AS es_multi_molde_completo,
                e.ensamblaje_id_referido, cm.nombre AS categoria_material_nombre
         FROM ensamblaje e
         LEFT JOIN producto p ON p.id = e.producto_id
         LEFT JOIN categoria_material cm ON cm.id = e.categoria_material_id
         WHERE e.id = :id",
        ['id' => $id]
    );
    if (empty($existe)) responder(false, 'Registro de ensamblaje no encontrado.');
    $e = $existe[0];
    verificarPropiedadEnsamblaje($conectar, $id);

    if (($e['proveniente'] ?? '') === 'habilitacion_gancho') responder(false, 'La habilitación de gancho + cadenita se utiliza como componente de ovalado u osito, no se envía directamente a Empaquetado.');
    if (!empty($e['deleted_at'])) responder(false, 'No puedes pasar a empaquetado un ensamblaje inactivo.');
    if (empty($e['fin'])) responder(false, 'Solo puedes pasar a empaquetado un ensamblaje ya finalizado.');
    if (!empty($e['enviado_empaquetado'])) responder(false, 'Este ensamblaje ya fue enviado a empaquetado.');
    $esMultiMoldeCompleto = valorBooleanoEnsamblaje($e['es_multi_molde_completo'] ?? false);
    if (!empty($e['js_producto_emsamblado']) && !$esMultiMoldeCompleto) {
        responder(false, 'Este ensamblaje ya fue marcado como complemento de otro producto; no puede pasar también a empaquetado.');
    }
    if (!empty($e['ensamblaje_id_referido'])) {
        responder(false, 'Este ensamblaje ya está siendo utilizado como complemento y no puede pasar también a empaquetado.');
    }
    if (stripos(trim((string)($e['categoria_material_nombre'] ?? '')), 'segunda') === false && !$esMultiMoldeCompleto) {
        responder(false, 'Solo los ensamblajes de Segunda Categoría o los colgadores multi-molde completos pueden enviarse a empaquetado.');
    }

    $cambios = [[
        'campo' => 'Envío a empaquetado', 'valor_antes' => '(no enviado)',
        'valor_despues' => 'Enviado a empaquetado',
    ]];
    if ($esMultiMoldeCompleto && !empty($e['js_producto_emsamblado'])) {
        $cambios[] = ['campo' => 'Complemento', 'valor_antes' => 'Marcado como complemento', 'valor_despues' => 'Liberado para empaquetado como colgador multi-molde completo'];
    }
    $movimiento   = obtenerMovimientoSesion('enviar_empaquetado', $cambios);
    $js_session   = json_encode($movimiento, JSON_UNESCAPED_UNICODE);
    $js_historial = json_encode([$movimiento], JSON_UNESCAPED_UNICODE);

    executeNonQuery($conectar, "
        UPDATE ensamblaje SET
            enviado_empaquetado     = TRUE,
            fecha_envio_empaquetado = NOW(),
            js_producto_emsamblado = CASE WHEN :limpiar_complemento THEN NULL ELSE js_producto_emsamblado END,
            update_at               = NOW(),
            js_usuario              = :js_session,
            js_historial            = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
        WHERE id = :id
    ", ['id' => $id, 'limpiar_complemento' => $esMultiMoldeCompleto, 'js_session' => $js_session, 'js_historial' => $js_historial]);

    responder(true, 'Ensamblaje enviado a empaquetado correctamente.');
}

// Fusiona el ensamblaje $origenId dentro de $destinoId: mueve todas sus
// líneas activas de rel_ensamblaje_producto (producciones Y derivados,
// ambas viven en la misma tabla) hacia el destino, transfiere también
// cualquier complemento que el origen tuviera tomado (ensamblaje_id_referido
// apuntando a él), y deja el origen inactivo como constancia histórica.
// Reglas: mismo producto_id, origen no enviado a empaquetado ni marcado/
// tomado como complemento de otra cosa, destino aún abierto (sin fin,
// sin enviar a empaquetado, sin marcar como complemento).
function fusionarEnsamblaje()
{
    $conectar  = conectar_oll_BD();
    $origenId  = intval($_POST['origen_id'] ?? 0);
    $destinoId = intval($_POST['destino_id'] ?? 0);

    if (!$origenId) responder(false, 'ID de origen inválido.');
    if (!$destinoId) responder(false, 'ID de destino inválido.');
    if ($origenId === $destinoId) responder(false, 'No puedes fusionar un ensamblaje consigo mismo.');

    $origenRows  = executeQuery($conectar, "SELECT * FROM ensamblaje WHERE id = :id", ['id' => $origenId]);
    $destinoRows = executeQuery($conectar, "SELECT * FROM ensamblaje WHERE id = :id", ['id' => $destinoId]);
    if (empty($origenRows))  responder(false, 'El ensamblaje de origen no existe.');
    if (empty($destinoRows)) responder(false, 'El ensamblaje de destino no existe.');
    $o = $origenRows[0];
    $d = $destinoRows[0];

    if (!empty($o['deleted_at'])) responder(false, 'El ensamblaje de origen ya está inactivo.');
    if (!empty($d['deleted_at'])) responder(false, 'El ensamblaje de destino está inactivo.');
    if ($o['producto_id'] != $d['producto_id']) responder(false, 'Solo puedes fusionar armados del mismo producto.');
    if (!empty($o['enviado_empaquetado'])) responder(false, 'El armado de origen ya fue enviado a empaquetado; no puede fusionarse.');
    if (!empty($o['js_producto_emsamblado'])) responder(false, 'El armado de origen ya fue marcado como complemento de otro producto; no puede fusionarse.');
    if (!empty($o['ensamblaje_id_referido'])) responder(false, 'El armado de origen ya fue tomado como complemento dentro de otro armado; no puede fusionarse.');
    if (!empty($d['fin'])) responder(false, 'El armado de destino ya fue finalizado; no puede recibir más líneas.');
    if (!empty($d['enviado_empaquetado'])) responder(false, 'El armado de destino ya fue enviado a empaquetado.');
    if (!empty($d['js_producto_emsamblado'])) responder(false, 'El armado de destino ya fue marcado como complemento de otro producto.');

    $conectar->beginTransaction();
    try {
        // Mueve TODAS las líneas activas de origen -> destino (producciones
        // y derivados viven en la misma tabla, un solo UPDATE cubre ambas).
        executeNonQuery($conectar, "
            UPDATE rel_ensamblaje_producto
            SET ensamblaje_id = :destino_id, update_at = NOW()
            WHERE ensamblaje_id = :origen_id AND deleted_at IS NULL
        ", ['destino_id' => $destinoId, 'origen_id' => $origenId]);

        // Transfiere también cualquier complemento que el origen tuviera
        // tomado (ensamblaje_id_referido apuntando al origen) hacia el
        // destino, en vez de dejarlo huérfano apuntando a un registro
        // inactivo.
        executeNonQuery($conectar, "
            UPDATE ensamblaje
            SET ensamblaje_id_referido = :destino_id, update_at = NOW()
            WHERE ensamblaje_id_referido = :origen_id AND deleted_at IS NULL
        ", ['destino_id' => $destinoId, 'origen_id' => $origenId]);

        $pesoOrigenTxt = $o['cantidad_peso_kg'] !== null ? ($o['cantidad_peso_kg'] . ' kg') : 'sin peso registrado';

        $movOrigen = obtenerMovimientoSesion('fusionar_origen', [[
            'campo' => 'Fusión', 'valor_antes' => 'Activo',
            'valor_despues' => "Fusionado dentro del ensamblaje #$destinoId (inactivado)",
        ]]);
        executeNonQuery($conectar, "
            UPDATE ensamblaje SET
                deleted_at   = NOW(),
                update_at    = NOW(),
                js_usuario   = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id
        ", [
            'id'           => $origenId,
            'js_session'   => json_encode($movOrigen, JSON_UNESCAPED_UNICODE),
            'js_historial' => json_encode([$movOrigen], JSON_UNESCAPED_UNICODE),
        ]);

        $movDestino = obtenerMovimientoSesion('fusionar_destino', [[
            'campo' => 'Fusión', 'valor_antes' => '(sin fusión)',
            'valor_despues' => "Absorbió las líneas del ensamblaje #$origenId ($pesoOrigenTxt)",
        ]]);
        executeNonQuery($conectar, "
            UPDATE ensamblaje SET
                update_at    = NOW(),
                js_usuario   = :js_session,
                js_historial = COALESCE(js_historial, '[]'::jsonb) || :js_historial::jsonb
            WHERE id = :id
        ", [
            'id'           => $destinoId,
            'js_session'   => json_encode($movDestino, JSON_UNESCAPED_UNICODE),
            'js_historial' => json_encode([$movDestino], JSON_UNESCAPED_UNICODE),
        ]);

        recalcularResumenesEnsamblaje($conectar, $destinoId);

        $conectar->commit();
        responder(true, "Ensamblaje #$origenId fusionado dentro de #$destinoId correctamente.");
    } catch (Throwable $e) {
        $conectar->rollBack();
        error_log("Error fusionando ensamblaje: " . $e->getMessage());
        responder(false, 'No se pudo fusionar el ensamblaje: ' . $e->getMessage());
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
