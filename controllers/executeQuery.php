<?php

/**
 * controllers/executeQuery.php
 *
 * IMPORTANTE (fix):
 * Antes esta función se usaba tanto para SELECT como para INSERT/UPDATE/DELETE,
 * y cualquier PDOException se atrapaba y se devolvía como [] (array vacío),
 * lo cual hacía que el código que llamaba a executeQuery() NUNCA se enterara
 * de que la consulta había fallado (por eso el sistema decía "guardado
 * correctamente" sin haber guardado nada).
 *
 * Ahora:
 *  - executeQuery()    -> para SELECT. Devuelve las filas. Deja que las
 *                         excepciones se propaguen hacia arriba.
 *  - executeNonQuery()  -> para INSERT/UPDATE/DELETE. Devuelve cuántas filas
 *                         fueron afectadas. También deja propagar excepciones.
 *
 * Quien llame a estas funciones (el controlador) debe envolver la llamada en
 * try/catch si quiere responder un mensaje de error controlado, o dejar que
 * suba hasta el try/catch general de clssProveedor.php.
 */

function bindParams(PDOStatement $orden, array $params): void
{
    foreach ($params as $clave => $valor) {
        $nombre = is_int($clave) ? $clave + 1 : ':' . ltrim($clave, ':');

        if ($valor === null) {
            $orden->bindValue($nombre, null, PDO::PARAM_NULL);
        } elseif (is_bool($valor)) {
            $orden->bindValue($nombre, $valor, PDO::PARAM_BOOL);
        } elseif (is_int($valor)) {
            $orden->bindValue($nombre, $valor, PDO::PARAM_INT);
        } else {
            $orden->bindValue($nombre, (string) $valor, PDO::PARAM_STR);
        }
    }
}

/**
 * Para SELECT. Devuelve un array de filas (puede ser [] si no hay resultados,
 * pero eso ahora significa "no hay resultados", no "hubo un error oculto").
 */
function executeQuery(PDO $conexion, string $query, array $params = []): array
{
    $orden = $conexion->prepare($query);
    bindParams($orden, $params);
    $orden->execute();
    $datos = $orden->fetchAll(PDO::FETCH_ASSOC);
    $orden->closeCursor();

    return $datos;
}

/**
 * Para INSERT / UPDATE / DELETE. Devuelve la cantidad de filas afectadas.
 * Si la consulta falla, PDO lanza PDOException (porque ATTR_ERRMODE está en
 * ERRMODE_EXCEPTION en bd.php) y esa excepción sube hasta quien llamó a esta
 * función, en vez de perderse en silencio.
 */
function executeNonQuery(PDO $conexion, string $query, array $params = []): int
{
    $orden = $conexion->prepare($query);
    bindParams($orden, $params);
    $orden->execute();
    $filas = $orden->rowCount();
    $orden->closeCursor();

    return $filas;
}

/** Avisos pendientes de confirmar por conexión. */
function &avisosMaterialPendientes(): WeakMap
{
    static $pendientes = null;
    if ($pendientes === null) $pendientes = new WeakMap();
    return $pendientes;
}

function programarAvisoMaterialBajo(PDO $conexion, array $material): void
{
    $pendientes = &avisosMaterialPendientes();
    $lista = $pendientes[$conexion] ?? [];
    $lista[(int)$material['id']] = $material;
    $pendientes[$conexion] = $lista;
    if (!$conexion->inTransaction()) enviarAvisosMaterialPendientes($conexion);
}

function enviarAvisosMaterialPendientes(PDO $conexion): void
{
    if ($conexion->inTransaction()) return;
    $pendientes = &avisosMaterialPendientes();
    $lista = $pendientes[$conexion] ?? [];
    unset($pendientes[$conexion]);
    if (!$lista) return;
    require_once __DIR__ . '/pushHelper.php';
    foreach ($lista as $material) {
        try {
            $actual = executeQuery($conexion, "SELECT m.id, m.nombre, m.stock_actual, m.stock_minimo, u.nombre_corto AS unidad
                FROM material m LEFT JOIN unidad_medida u ON u.id = m.unidad_medida_id
                WHERE m.id = :id AND m.deleted_at IS NULL", ['id' => (int)$material['id']]);
            if ($actual && (float)$actual[0]['stock_minimo'] > 0
                && (float)$actual[0]['stock_actual'] <= (float)$actual[0]['stock_minimo']) {
                notificarMaterialBajoMinimo($conexion, $actual[0]);
            }
        } catch (Throwable $e) {
            error_log('No se pudo revisar el stock mínimo: ' . $e->getMessage());
        }
    }
}

/** Descuenta stock de forma atómica dentro de la transacción del llamador. */
function descontarStockMaterial(PDO $conexion, int $materialId, float $cantidad): array
{
    $cantidad = round($cantidad, 4);
    if ($materialId <= 0 || $cantidad <= 0) {
        throw new InvalidArgumentException('El material y la cantidad para descontar deben ser válidos.');
    }

    $actualizado = executeQuery($conexion, "
        WITH saldo_anterior AS (
            SELECT m.id, m.stock_actual, m.stock_minimo, u.nombre_corto AS unidad
            FROM material m
            LEFT JOIN unidad_medida u ON u.id = m.unidad_medida_id
            WHERE m.id = :id
            FOR UPDATE OF m
        )
        UPDATE material AS m
        SET stock_actual = m.stock_actual - :cantidad_update
        FROM saldo_anterior AS s
        WHERE m.id = s.id
          AND s.stock_actual >= :cantidad_validacion
        RETURNING m.id, m.nombre, m.stock_actual, m.stock_minimo,
                  s.stock_actual AS stock_anterior, s.unidad
    ", ['cantidad_update' => $cantidad, 'cantidad_validacion' => $cantidad, 'id' => $materialId]);

    if (!empty($actualizado)) {
        $fila = $actualizado[0];
        $stockAnterior = (float)($fila['stock_anterior'] ?? 0);
        $stockActual = (float)($fila['stock_actual'] ?? 0);
        $stockMinimo = (float)($fila['stock_minimo'] ?? 0);
        if ($stockMinimo > 0 && $stockAnterior > $stockMinimo && $stockActual <= $stockMinimo) {
            programarAvisoMaterialBajo($conexion, $fila);
        }
        return $actualizado[0];
    }

    $material = executeQuery($conexion, "
        SELECT nombre, stock_actual
        FROM material
        WHERE id = :id
    ", ['id' => $materialId]);

    if (empty($material)) {
        throw new RuntimeException("Material #$materialId no encontrado.");
    }

    $disponible = (float)($material[0]['stock_actual'] ?? 0);
    throw new RuntimeException(
        'Stock insuficiente de "' . $material[0]['nombre'] . '". Disponible: '
        . number_format($disponible, 4, '.', '') . ', solicitado: '
        . number_format($cantidad, 4, '.', '') . '.'
    );
}
