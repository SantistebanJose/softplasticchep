<?php
declare(strict_types=1);

function obtenerNotificacionesActividad(PDO $db, int $limite = 50, bool $soloNoEnviadas = false): array
{
    $limite = max(1, min(250, $limite));

    // El historial persistido por Push evita recorrer produccion, ensamblaje,
    // ventas y transporte cada vez que se abre la campana.
    try {
        $guardadas = $db->query("SELECT contenido FROM public.notificacion_push_enviada
            WHERE contenido IS NOT NULL AND enviada_at >= NOW() - INTERVAL '30 days'
            ORDER BY enviada_at DESC LIMIT " . $limite)->fetchAll(PDO::FETCH_COLUMN);
        if ($guardadas) {
            $eventosGuardados = [];
            foreach ($guardadas as $json) {
                $evento = is_array($json) ? $json : json_decode((string)$json, true);
                if (!is_array($evento) || empty($evento['evento_id'])) continue;
                $eventosGuardados[] = $evento;
            }
            if ($eventosGuardados) return $eventosGuardados;
        }
    } catch (PDOException $e) {
        // Instalaciones sin la migración siguen usando las consultas históricas
        // de abajo; el despliegue conserva compatibilidad mientras se actualiza.
        if (!str_contains($e->getMessage(), 'contenido')) throw $e;
    }
    $pendienteVenta = $soloNoEnviadas
        ? "AND NOT EXISTS (SELECT 1 FROM public.notificacion_push_enviada n WHERE n.evento_id = 'venta-' || v.id::text)"
        : '';
    $pendienteDespacho = $soloNoEnviadas
        ? "AND NOT EXISTS (SELECT 1 FROM public.notificacion_push_enviada n WHERE n.evento_id = 'despacho-' || (mtv.js_session->>'registro_uid'))"
        : '';
    $pendienteEmpaquetado = $soloNoEnviadas
        ? "AND NOT EXISTS (SELECT 1 FROM public.notificacion_push_enviada n WHERE n.evento_id = 'empaquetado-' || emp.id::text)"
        : '';
    $pendientePausa = $soloNoEnviadas
        ? "AND NOT EXISTS (SELECT 1 FROM public.notificacion_push_enviada n WHERE n.evento_id = 'pausa-' || pr.id::text)"
        : '';
    $pendienteProduccion = $soloNoEnviadas
        ? "AND NOT EXISTS (SELECT 1 FROM public.notificacion_push_enviada n WHERE n.evento_id = 'produccion-' || pr.id::text)"
        : '';
    $pendienteProduccionAvances = $soloNoEnviadas
        ? "AND NOT EXISTS (SELECT 1 FROM public.notificacion_push_enviada n WHERE n.evento_id = 'produccion-avance-' || pr.id::text || '-' || (s.item->>'pasada'))"
        : '';
    $pendienteEnsamblajeAvances = $soloNoEnviadas
        ? "AND NOT EXISTS (SELECT 1 FROM public.notificacion_push_enviada n WHERE n.evento_id = 'ensamblaje-avance-' || e.id::text || '-' || (av.item->>'secuencia'))"
        : '';

    // Consultamos cada origen por separado para que un cambio en una tabla
    // (por ejemplo, transporte) no deje vacía toda la campana.
    $consultas = [
        'ventas' => "SELECT 'venta-' || v.id::text AS evento_id, 'venta'::text AS tipo,
                COALESCE(v.created_at, v.fecha_venta::timestamp) AS fecha,
                'Venta ' || COALESCE(v.codigo, '#' || v.id::text) AS titulo,
                'Vendedor: ' || COALESCE(u.nombre_completo, 'No registrado') || ' vendió ' ||
                    COALESCE(NULLIF(detalle.productos, ''), 'productos') || ' · Total S/ ' ||
                    TO_CHAR(COALESCE(v.monto_total, 0), 'FM999999990.00') AS detalle,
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
              {$pendienteVenta}
            ORDER BY fecha DESC LIMIT {$limite}",

        'despachos' => "SELECT 'despacho-' || (mtv.js_session->>'registro_uid') AS evento_id, 'despacho'::text AS tipo,
                mtv.created_at AS fecha,
                'Despacho cargado · ' || COALESCE(mtv.cliente, 'Clientes Varios') AS titulo,
                COALESCE(detalle.productos, 'Mercadería cargada') || ' · Destino: ' || COALESCE(mtv.js_session->>'ubicacion_destino', 'Parada de ruta') || ' · Total S/ ' ||
                    TO_CHAR(COALESCE(NULLIF(mtv.js_session #>> '{monto_total_pen}', '')::numeric, mtv.monto), 'FM999999990.00') AS detalle,
                'transportes.php'::text AS enlace
            FROM movimiento_transporte_venta mtv
            LEFT JOIN LATERAL (
                SELECT STRING_AGG(
                    COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, rvp.producto, 'Producto') ||
                    ' × ' || COALESCE(rvp.cantidad::text, '1'), ', ' ORDER BY rvp.producto_id
                ) AS productos
                FROM rel_venta_producto rvp
                LEFT JOIN producto p ON p.id = rvp.producto_id
            WHERE rvp.js_session->>'registro_uid' = (mtv.js_session->>'registro_uid')
                  AND rvp.deleted_at IS NULL
            ) detalle ON TRUE
            WHERE mtv.deleted_at IS NULL
              AND COALESCE((mtv.js_session->>'stock_despachado')::boolean, FALSE)
              AND mtv.created_at >= NOW() - INTERVAL '7 days'
              {$pendienteDespacho}
            ORDER BY fecha DESC LIMIT {$limite}",

        'empaquetados' => "SELECT 'empaquetado-' || emp.id::text AS evento_id, 'empaquetado'::text AS tipo,
                emp.created_at AS fecha, 'Empaquetado #' || emp.id::text AS titulo,
                COALESCE(NULLIF(ops.nombres, ''), 'Un operario') || ' empaquetó ' ||
                    TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM TO_CHAR(COALESCE(emp.cantidad_tota, 0), 'FM999999990.999'))) ||
                    ' ' || COALESCE(um.nombre_corto, '') || ' de ' ||
                    COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, 'Producto') AS detalle,
                'empaquetado.php'::text AS enlace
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
              {$pendienteEmpaquetado}
            ORDER BY fecha DESC LIMIT {$limite}",

        'pausas' => "SELECT 'pausa-' || pr.id::text AS evento_id, 'pausa'::text AS tipo, pr.detenido AS fecha,
                'Producción #' || pr.id::text || ' requiere atención' AS titulo,
                COALESCE(m.nombre, 'Molde sin nombre') || ' · ' || COALESCE(pr.molde_producto, '') ||
                    ' · pausada hace ' || FLOOR(EXTRACT(EPOCH FROM (NOW() - pr.detenido)) / 86400)::int || ' días' AS detalle,
                'produccion.php#fila-produccion-' || pr.id::text AS enlace
            FROM produccion pr
            LEFT JOIN molde m ON m.id = pr.molde_id
            WHERE pr.detenido <= NOW() - INTERVAL '2 days'
              AND pr.deleted_at IS NULL AND pr.fecha_hora_fin IS NULL
              AND pr.enviado_ensamblaje IS NOT TRUE
              {$pendientePausa}
            ORDER BY fecha DESC LIMIT {$limite}",

        'producciones' => "SELECT 'produccion-' || pr.id::text AS evento_id, 'produccion'::text AS tipo,
                pr.created_at AS fecha, 'Producción iniciada · #' || pr.id::text AS titulo,
                COALESCE(NULLIF(ops.nombres, ''), 'Equipo de producción') || ' registró ' ||
                    TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM TO_CHAR(COALESCE(pr.cantidad, 0), 'FM999999990.999'))) ||
                    ' kg · ' || COALESCE(pr.molde_producto, 'Molde/producto') || ' · ' || COALESCE(c.nombre, 'Color no especificado') AS detalle,
                ('produccion.php#fila-produccion-' || pr.id::text)::text AS enlace
            FROM produccion pr
            LEFT JOIN color c ON c.id = pr.color_id
            LEFT JOIN LATERAL (
                SELECT STRING_AGG(op.item->>'nombre_completo', ', ' ORDER BY op.ordinalidad) AS nombres
                FROM jsonb_array_elements(CASE WHEN jsonb_typeof(pr.js_operarios) = 'array' THEN pr.js_operarios ELSE '[]'::jsonb END)
                     WITH ORDINALITY AS op(item, ordinalidad)
            ) ops ON TRUE
            WHERE pr.deleted_at IS NULL AND pr.created_at >= NOW() - INTERVAL '7 days'
              {$pendienteProduccion}
            ORDER BY fecha DESC LIMIT {$limite}",

        'avances_produccion' => "SELECT 'produccion-avance-' || pr.id::text || '-' || (s.item->>'pasada') AS evento_id,
                'produccion'::text AS tipo,
                COALESCE(NULLIF(s.item->>'fecha', '')::timestamp, pr.updated_at, pr.created_at) AS fecha,
                'Avance de producción · pasada ' || COALESCE(s.item->>'pasada', '?') AS titulo,
                COALESCE(NULLIF(ops.nombres, ''), 'Equipo de producción') || ' registró ' ||
                    COALESCE(s.item->>'cantidad', '0') || ' ' || LOWER(COALESCE(s.item->>'unidad', 'kg')) ||
                    ' · ' || COALESCE(pr.molde_producto, 'Producto') || ' · ' || COALESCE(c.nombre, 'Color no especificado') AS detalle,
                ('produccion.php#fila-produccion-' || pr.id::text)::text AS enlace
            FROM produccion pr
            CROSS JOIN LATERAL jsonb_array_elements(CASE WHEN jsonb_typeof(pr.js_cantidades_salientes) = 'array' THEN pr.js_cantidades_salientes ELSE '[]'::jsonb END) AS s(item)
            LEFT JOIN color c ON c.id = pr.color_id
            LEFT JOIN LATERAL (
                SELECT STRING_AGG(COALESCE(o.nombre_completo, 'Operario'), ', ' ORDER BY op.ordinalidad) AS nombres
                FROM jsonb_array_elements(CASE WHEN jsonb_typeof(s.item->'desglose_operarios') = 'array' THEN s.item->'desglose_operarios' ELSE '[]'::jsonb END)
                     WITH ORDINALITY AS op(item, ordinalidad)
                LEFT JOIN operario o ON o.id = NULLIF(op.item->>'operario_id', '')::bigint
            ) ops ON TRUE
            WHERE pr.deleted_at IS NULL
              AND COALESCE(NULLIF(s.item->>'fecha', '')::timestamp, pr.updated_at, pr.created_at) >= NOW() - INTERVAL '7 days'
              {$pendingProduccionAvances}
            ORDER BY fecha DESC LIMIT {$limite}",

        'avances_ensamblaje' => "SELECT 'ensamblaje-avance-' || e.id::text || '-' || (av.item->>'secuencia') AS evento_id,
                'ensamblaje'::text AS tipo,
                COALESCE(NULLIF(av.item->>'fecha_hora', '')::timestamptz, e.update_at, e.inicio)::timestamp AS fecha,
                'Avance de ensamblaje · etapa ' || COALESCE(av.item->>'secuencia', '?') AS titulo,
                COALESCE(NULLIF(ops.nombres, ''), 'Equipo de ensamblaje') || ' registró ' ||
                    COALESCE(av.item->>'cantidad_salida', '0') || ' ' || LOWER(COALESCE(av.item->>'unidad_salida_codigo', 'kg')) ||
                    ' · ' || p.codigo || ' · ' || p.descripcion || ' · ' || COALESCE(c.nombre, 'Color no especificado') AS detalle,
                ('ensamblaje.php#ensamblaje-' || e.id::text)::text AS enlace
            FROM ensamblaje e
            JOIN producto p ON p.id = e.producto_id
            CROSS JOIN LATERAL unnest(COALESCE(e.js_avances_operarios, ARRAY[]::jsonb[])) AS av(item)
            LEFT JOIN color c ON c.id = e.color_id
            LEFT JOIN LATERAL (
                SELECT STRING_AGG(op.item->>'nombre_completo', ', ' ORDER BY op.ordinalidad) AS nombres
                FROM jsonb_array_elements(CASE WHEN jsonb_typeof(av.item->'operarios') = 'array' THEN av.item->'operarios' ELSE '[]'::jsonb END)
                     WITH ORDINALITY AS op(item, ordinalidad)
            ) ops ON TRUE
            WHERE e.deleted_at IS NULL
              AND av.item->>'tipo' IN ('avance_peso', 'habilitacion', 'producto_terminado')
              AND COALESCE(NULLIF(av.item->>'fecha_hora', '')::timestamptz, e.update_at, e.inicio) >= NOW() - INTERVAL '7 days'
              {$pendingEnsamblajeAvances}
            ORDER BY fecha DESC LIMIT {$limite}",
    ];

    $eventos = [];
    $erroresFuentes = [];
    foreach ($consultas as $origen => $sql) {
        try {
            $eventos = array_merge($eventos, executeQuery($db, $sql));
        } catch (Throwable $e) {
            $erroresFuentes[] = $origen;
            error_log("No se pudieron consultar notificaciones de {$origen}: " . $e->getMessage());
        }
    }

    // El historial del Push sirve como respaldo en la campana para ventas y
    // empaquetados que ya se enviaron al navegador.
    if (!$soloNoEnviadas) {
        try {
            $confirmadas = executeQuery($db, "
                SELECT n.evento_id, 'empaquetado'::text AS tipo, n.enviada_at AS fecha,
                       'Empaquetado #' || emp.id::text AS titulo,
                       COALESCE(NULLIF(ops.nombres, ''), 'Un operario') || ' empaquetó ' ||
                       TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM TO_CHAR(COALESCE(emp.cantidad_tota, 0), 'FM999999990.999'))) ||
                       ' ' || COALESCE(um.nombre_corto, '') || ' de ' ||
                       COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, 'Producto') AS detalle,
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

                SELECT n.evento_id, 'venta'::text AS tipo, n.enviada_at AS fecha,
                       'Venta ' || COALESCE(v.codigo, '#' || v.id::text) AS titulo,
                       'Vendedor: ' || COALESCE(u.nombre_completo, 'No registrado') || ' vendió ' ||
                       COALESCE(NULLIF(detalle.productos, ''), 'productos') || ' · Total S/ ' ||
                       TO_CHAR(COALESCE(v.monto_total, 0), 'FM999999990.00') AS detalle,
                       'listadoVentas.php'::text AS enlace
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
                ORDER BY fecha DESC LIMIT {$limite}
            ");
            $eventos = array_merge($eventos, $confirmadas);
        } catch (Throwable $e) {
            error_log('No se pudo consultar el respaldo de notificaciones Push: ' . $e->getMessage());
        }
    }

    $porEvento = [];
    foreach ($eventos as $evento) {
        $id = (string)($evento['evento_id'] ?? '');
        if ($id === '') continue;
        if (!isset($porEvento[$id]) || strtotime((string)$evento['fecha']) > strtotime((string)$porEvento[$id]['fecha'])) {
            $porEvento[$id] = $evento;
        }
    }
    $eventos = array_values($porEvento);
    usort($eventos, static fn(array $a, array $b): int => (strtotime((string)$b['fecha']) ?: 0) <=> (strtotime((string)$a['fecha']) ?: 0));
    if (!$eventos && $erroresFuentes) {
        throw new RuntimeException('Falló la consulta de: ' . implode(', ', $erroresFuentes) . '. Revisa el log del servidor.');
    }
    return array_slice($eventos, 0, $limite);
}
