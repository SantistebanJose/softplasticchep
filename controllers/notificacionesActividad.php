<?php
declare(strict_types=1);

function obtenerNotificacionesActividad(PDO $db, int $limite = 50, bool $soloNoEnviadas = false): array
{
    $limite = max(1, min(250, $limite));
    $filtroPendientes = $soloNoEnviadas
        ? "WHERE evento_id NOT IN (SELECT evento_id FROM public.notificacion_push_enviada)"
        : '';
    $sql = "
        SELECT * FROM (
            SELECT 'venta-' || v.id::text AS evento_id, 'venta'::text AS tipo,
                   COALESCE(v.created_at, v.fecha_venta::timestamp) AS fecha,
                   'Venta ' || COALESCE(v.codigo, '#' || v.id::text) AS titulo,
                   'Vendedor: ' || COALESCE(u.nombre_completo, 'No registrado') || ' vendió ' || COALESCE(NULLIF(detalle.productos, ''), 'productos') ||
                       ' · Total S/ ' || TO_CHAR(COALESCE(v.monto_total, 0), 'FM999999990.00') AS detalle,
                   'listadoVentas.php'::text AS enlace
            FROM venta v
            LEFT JOIN usuario u ON u.id = v.vendedor_usuario_id
            LEFT JOIN LATERAL (
                SELECT STRING_AGG(
                    COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, NULLIF(i.item->>'producto', ''), NULLIF(i.item->>'descripcion', ''), 'Producto') ||
                    ' × ' || COALESCE(NULLIF(i.item->>'cantidad', ''), '1'), ', ' ORDER BY i.ordinalidad
                ) AS productos
                FROM jsonb_array_elements(CASE WHEN jsonb_typeof(v.js_items) = 'array' THEN v.js_items ELSE '[]'::jsonb END)
                     WITH ORDINALITY AS i(item, ordinalidad)
                LEFT JOIN producto p ON p.id = NULLIF(i.item->>'producto_id', '')::integer
            ) detalle ON TRUE
            WHERE v.estado = 'completada'
              AND COALESCE(v.created_at, v.fecha_venta::timestamp) >= NOW() - INTERVAL '7 days'

            UNION ALL

            SELECT 'despacho-' || mtv.js_session->>'registro_uid', 'venta'::text,
                   COALESCE(NULLIF(mtv.js_session->>'entregado_at', '')::timestamp, mtv.created_at),
                   'Despacho entregado · ' || COALESCE(mtv.cliente, 'Clientes Varios'),
                   COALESCE(detalle.productos, 'Mercadería entregada') ||
                       ' · Total S/ ' || TO_CHAR(COALESCE(NULLIF(mtv.js_session #>> '{monto_total_pen}', '')::numeric, mtv.monto), 'FM999999990.00'),
                   'transportes.php'::text
            FROM movimiento_transporte_venta mtv
            LEFT JOIN LATERAL (
                SELECT STRING_AGG(
                    COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, rvp.producto, 'Producto') ||
                    ' × ' || COALESCE(rvp.cantidad::text, '1'), ', ' ORDER BY rvp.producto_id
                ) AS productos
                FROM rel_venta_producto rvp
                LEFT JOIN producto p ON p.id = rvp.producto_id
                WHERE rvp.js_session->>'registro_uid' = mtv.js_session->>'registro_uid'
                  AND rvp.deleted_at IS NULL
            ) detalle ON TRUE
            WHERE mtv.deleted_at IS NULL AND mtv.estado = 'E'
              AND COALESCE(NULLIF(mtv.js_session->>'entregado_at', '')::timestamp, mtv.created_at) >= NOW() - INTERVAL '7 days'

            UNION ALL

            SELECT 'empaquetado-' || emp.id::text, 'empaquetado'::text,
                   emp.created_at,
                   'Empaquetado #' || emp.id::text,
                   COALESCE(NULLIF(ops.nombres, ''), 'Un operario') || ' empaquetó ' ||
                       TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM TO_CHAR(COALESCE(emp.cantidad_tota, 0), 'FM999999990.999'))) || ' ' || COALESCE(um.nombre_corto, '') ||
                       ' de ' || COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, 'Producto'),
                   'empaquetado.php'::text
            FROM empaquetado emp
            LEFT JOIN producto p ON p.id = emp.producto_id
            LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
            LEFT JOIN LATERAL (
                SELECT STRING_AGG(op.item->>'nombre_completo', ', ' ORDER BY op.ordinalidad) AS nombres
                FROM jsonb_array_elements(CASE WHEN jsonb_typeof(emp.js_operarios) = 'array' THEN emp.js_operarios ELSE '[]'::jsonb END)
                     WITH ORDINALITY AS op(item, ordinalidad)
                WHERE NULLIF(op.item->>'nombre_completo', '') IS NOT NULL
            ) ops ON TRUE
            WHERE emp.deleted_at IS NULL AND emp.created_at >= NOW() - INTERVAL '7 days'

            UNION ALL

            SELECT 'pausa-' || pr.id::text, 'pausa'::text, pr.detenido,
                   'Producción #' || pr.id::text || ' requiere atención',
                   COALESCE(m.nombre, 'Molde sin nombre') || ' · ' || COALESCE(pr.molde_producto, '') ||
                       ' · pausada hace ' || FLOOR(EXTRACT(EPOCH FROM (NOW() - pr.detenido)) / 86400)::int || ' días',
                   'produccion.php#fila-produccion-' || pr.id::text
            FROM produccion pr
            LEFT JOIN molde m ON m.id = pr.molde_id
            WHERE pr.detenido <= NOW() - INTERVAL '2 days'
              AND pr.deleted_at IS NULL AND pr.fecha_hora_fin IS NULL
              AND pr.enviado_ensamblaje IS NOT TRUE
        ) actividad
        {$filtroPendientes}
        ORDER BY fecha DESC
        LIMIT {$limite}
    ";
    $eventos = executeQuery($db, $sql);

    // La campana también usa como respaldo los eventos cuyo Push se confirmó
    // como entregado, para que el usuario pueda consultarlo aunque la lista
    // principal haya quedado desactualizada al abrir la pestaña.
    if (!$soloNoEnviadas) {
        try {
            $confirmadas = executeQuery($db, "
                SELECT n.evento_id, 'empaquetado'::text AS tipo, n.enviada_at AS fecha,
                       'Empaquetado #' || emp.id::text AS titulo,
                       COALESCE(NULLIF(ops.nombres, ''), 'Un operario') || ' empaquetó ' ||
                       TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM TO_CHAR(COALESCE(emp.cantidad_tota, 0), 'FM999999990.999'))) || ' ' || COALESCE(um.nombre_corto, '') ||
                       ' de ' || COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, 'Producto') AS detalle,
                       'empaquetado.php'::text AS enlace
                FROM public.notificacion_push_enviada n
                JOIN empaquetado emp ON n.evento_id = 'empaquetado-' || emp.id::text AND emp.deleted_at IS NULL
                LEFT JOIN producto p ON p.id = emp.producto_id
                LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
                LEFT JOIN LATERAL (
                    SELECT STRING_AGG(op.item->>'nombre_completo', ', ' ORDER BY op.ordinalidad) AS nombres
                    FROM jsonb_array_elements(CASE WHEN jsonb_typeof(emp.js_operarios) = 'array' THEN emp.js_operarios ELSE '[]'::jsonb END)
                         WITH ORDINALITY AS op(item, ordinalidad)
                    WHERE NULLIF(op.item->>'nombre_completo', '') IS NOT NULL
                ) ops ON TRUE
                WHERE n.enviada_at >= NOW() - INTERVAL '7 days'

                UNION ALL

                SELECT n.evento_id, 'venta'::text, n.enviada_at,
                       'Venta ' || COALESCE(v.codigo, '#' || v.id::text) || ' · salida de productos',
                       'Vendedor: ' || COALESCE(u.nombre_completo, 'No registrado') || ' vendió ' || COALESCE(NULLIF(detalle.productos, ''), 'productos') ||
                       ' · Total S/ ' || TO_CHAR(COALESCE(v.monto_total, 0), 'FM999999990.00') AS detalle,
                       'listadoVentas.php'::text
                FROM public.notificacion_push_enviada n
                JOIN venta v ON n.evento_id = 'venta-' || v.id::text AND v.estado = 'completada'
                LEFT JOIN usuario u ON u.id = v.vendedor_usuario_id
                LEFT JOIN LATERAL (
                    SELECT STRING_AGG(
                        COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, NULLIF(i.item->>'producto', ''), 'Producto') ||
                        ' × ' || COALESCE(NULLIF(i.item->>'cantidad', ''), '1'), ', ' ORDER BY i.ordinalidad
                    ) AS productos
                    FROM jsonb_array_elements(CASE WHEN jsonb_typeof(v.js_items) = 'array' THEN v.js_items ELSE '[]'::jsonb END)
                         WITH ORDINALITY AS i(item, ordinalidad)
                    LEFT JOIN producto p ON p.id = NULLIF(i.item->>'producto_id', '')::integer
                ) detalle ON TRUE
                WHERE n.enviada_at >= NOW() - INTERVAL '7 days'
                ORDER BY fecha DESC
                LIMIT {$limite}
            ");

            $porEvento = [];
            foreach (array_merge($eventos, $confirmadas) as $evento) {
                $porEvento[(string)$evento['evento_id']] = $evento;
            }
            $eventos = array_values($porEvento);
            usort($eventos, static fn(array $a, array $b): int => strcmp((string)$b['fecha'], (string)$a['fecha']));
            $eventos = array_slice($eventos, 0, $limite);
        } catch (Throwable $e) {
            // Mantén disponible la actividad general aunque la tabla Push aún no exista.
            error_log('No se pudo consultar el respaldo de notificaciones Push: ' . $e->getMessage());
        }
    }

    return $eventos;
}
