<?php
declare(strict_types=1);

function pushVapidConfig(): array
{
    return [
        'publicKey' => trim((string)(getenv('PUSH_VAPID_PUBLIC_KEY') ?: getenv('VAPID_PUBLIC_KEY'))),
        'privateKey' => trim((string)(getenv('PUSH_VAPID_PRIVATE_KEY') ?: getenv('VAPID_PRIVATE_KEY'))),
        'subject' => trim((string)(getenv('PUSH_VAPID_SUBJECT') ?: getenv('VAPID_SUBJECT') ?: 'https://plasticos-chepito.onrender.com')),
    ];
}

function enviarPushAAdministradores(PDO $db, array $notificacion): int
{
    $config = pushVapidConfig();
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if ($config['publicKey'] === '' || $config['privateKey'] === '' || !is_file($autoload)) {
        throw new RuntimeException('Falta configurar VAPID o instalar Composer para notificaciones push.');
    }

    require_once $autoload;
    $suscripciones = $db->query("SELECT endpoint, subscription FROM public.notificacion_push_suscripcion")->fetchAll(PDO::FETCH_ASSOC);
    if (!$suscripciones) return 0;

    $webPush = new Minishlink\WebPush\WebPush([
        'VAPID' => [
            'subject' => $config['subject'],
            'publicKey' => $config['publicKey'],
            'privateKey' => $config['privateKey'],
        ],
    ], ['TTL' => 86400, 'urgency' => 'high', 'contentType' => 'application/json']);

    $payload = json_encode([
        'title' => (string)($notificacion['titulo'] ?? 'Plásticos Chepito'),
        'body' => (string)($notificacion['detalle'] ?? 'Hay actividad nueva en el sistema.'),
        'url' => (string)($notificacion['enlace'] ?? '/'),
        'tag' => (string)($notificacion['evento_id'] ?? 'actividad'),
        'icon' => '/assets/img/logo.png',
        'activity' => [
            'evento_id' => (string)($notificacion['evento_id'] ?? ''),
            'tipo' => (string)($notificacion['tipo'] ?? 'actividad'),
            'fecha' => (string)($notificacion['fecha'] ?? date(DATE_ATOM)),
            'titulo' => (string)($notificacion['titulo'] ?? 'Plásticos Chepito'),
            'detalle' => (string)($notificacion['detalle'] ?? 'Hay actividad nueva en el sistema.'),
            'enlace' => (string)($notificacion['enlace'] ?? '/'),
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    foreach ($suscripciones as $fila) {
        $raw = is_string($fila['subscription']) ? json_decode($fila['subscription'], true) : $fila['subscription'];
        if (!is_array($raw)) continue;
        $webPush->queueNotification(Minishlink\WebPush\Subscription::create($raw), $payload);
    }

    $entregadas = 0;
    foreach ($webPush->flush() as $reporte) {
        if ($reporte->isSuccess()) {
            $entregadas++;
            continue;
        }
        if ($reporte->isSubscriptionExpired()) {
            $eliminar = $db->prepare('DELETE FROM public.notificacion_push_suscripcion WHERE endpoint = :endpoint');
            $eliminar->execute(['endpoint' => (string)$reporte->getEndpoint()]);
        }
        error_log('WebPush no entregado: ' . $reporte->getReason());
    }
    return $entregadas;
}

/** Envía un evento una sola vez, protegido contra el Cron y otros procesos concurrentes. */
function procesarNotificacionPush(PDO $db, array $notificacion): int
{
    $eventoId = trim((string)($notificacion['evento_id'] ?? ''));
    if ($eventoId === '') return 0;

    $lockKey = 'push:' . $eventoId;
    $lock = $db->prepare('SELECT pg_try_advisory_lock(hashtext(:lock_key))');
    $lock->execute(['lock_key' => $lockKey]);
    if (!$lock->fetchColumn()) return 0;

    try {
        $existe = $db->prepare('SELECT 1 FROM public.notificacion_push_enviada WHERE evento_id = :evento_id');
        $existe->execute(['evento_id' => $eventoId]);
        if ($existe->fetchColumn()) return 0;

        $cantidad = enviarPushAAdministradores($db, $notificacion);
        if ($cantidad > 0) {
            $contenido = [
                'evento_id' => $eventoId,
                'tipo' => (string)($notificacion['tipo'] ?? 'actividad'),
                'fecha' => (string)($notificacion['fecha'] ?? date(DATE_ATOM)),
                'titulo' => (string)($notificacion['titulo'] ?? 'Plásticos Chepito'),
                'detalle' => (string)($notificacion['detalle'] ?? 'Hay actividad nueva en el sistema.'),
                'enlace' => (string)($notificacion['enlace'] ?? '/'),
            ];
            $json = json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $tieneContenido = (bool)$db->query("SELECT EXISTS (
                SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'public' AND table_name = 'notificacion_push_enviada' AND column_name = 'contenido'
            )")->fetchColumn();
            if ($tieneContenido) {
                $registrar = $db->prepare('INSERT INTO public.notificacion_push_enviada (evento_id, enviada_at, contenido) VALUES (:evento_id, NOW(), CAST(:contenido AS jsonb)) ON CONFLICT (evento_id) DO NOTHING');
                $registrar->execute(['evento_id' => $eventoId, 'contenido' => $json]);
            } else {
                // Compatibilidad durante el despliegue de la migración.
                $registrar = $db->prepare('INSERT INTO public.notificacion_push_enviada (evento_id, enviada_at) VALUES (:evento_id, NOW()) ON CONFLICT (evento_id) DO NOTHING');
                $registrar->execute(['evento_id' => $eventoId]);
                error_log('La tabla notificacion_push_enviada requiere la columna contenido para mostrar el historial rápido de Push.');
            }
        }
        return $cantidad;
    } finally {
        $unlock = $db->prepare('SELECT pg_advisory_unlock(hashtext(:lock_key))');
        $unlock->execute(['lock_key' => $lockKey]);
    }
}

/** El empaquetado recién guardado se notifica dentro del mismo request, sin esperar al Cron. */
function notificarEmpaquetadoCreado(PDO $db, int $empaquetadoId): void
{
    try {
        $consulta = $db->prepare("SELECT emp.id, emp.created_at, emp.cantidad_tota,
                    COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, 'Producto') AS producto,
                    COALESCE(um.nombre_corto, '') AS unidad,
                    COALESCE(NULLIF(ops.nombres, ''), 'Operario no registrado') AS operarios
                FROM empaquetado emp
                LEFT JOIN producto p ON p.id = emp.producto_id
                LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
                LEFT JOIN LATERAL (
                    SELECT STRING_AGG(op.item->>'nombre_completo', ', ' ORDER BY op.ordinalidad) AS nombres
                    FROM jsonb_array_elements(CASE WHEN jsonb_typeof(emp.js_operarios) = 'array' THEN emp.js_operarios ELSE '[]'::jsonb END)
                         WITH ORDINALITY AS op(item, ordinalidad)
                    WHERE NULLIF(op.item->>'nombre_completo', '') IS NOT NULL
                ) ops ON TRUE
                WHERE emp.id = :id AND emp.deleted_at IS NULL");
        $consulta->execute(['id' => $empaquetadoId]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) return;

        $enviadas = procesarNotificacionPush($db, [
            'evento_id' => 'empaquetado-' . (int)$fila['id'],
            'tipo' => 'empaquetado',
            'fecha' => $fila['created_at'],
            'titulo' => 'Empaquetado #' . (int)$fila['id'],
            'detalle' => trim((string)$fila['operarios']) . ' empaquetó ' . rtrim(rtrim(number_format((float)$fila['cantidad_tota'], 3, '.', ''), '0'), '.') . ' ' . trim((string)$fila['unidad']) . ' de ' . trim((string)$fila['producto']),
            'enlace' => 'empaquetado.php',
        ]);
        if ($enviadas < 1) {
            error_log('Push empaquetado #' . $empaquetadoId . ': no se envió a ningún navegador suscrito (revisa la suscripción y las claves VAPID del servicio web).');
        }
    } catch (Throwable $e) {
        // Un fallo de Push nunca debe revertir ni hacer parecer fallido el empaquetado ya guardado.
        error_log('No se pudo notificar empaquetado #' . $empaquetadoId . ': ' . $e->getMessage());
    }
}

/** La venta confirmada se envía como Push inmediatamente después del commit. */
function notificarVentaCreada(PDO $db, int $ventaId): void
{
    try {
        $consulta = $db->prepare("SELECT v.id, v.codigo, v.created_at, v.monto_total,
                    COALESCE(u.nombre_completo, 'Vendedor no registrado') AS vendedor,
                    COALESCE(detalle.productos, 'Productos') AS productos
                FROM venta v
                LEFT JOIN usuario u ON u.id = v.vendedor_usuario_id
                LEFT JOIN LATERAL (
                    SELECT STRING_AGG(
                        COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, NULLIF(i.item->>'producto', ''), 'Producto') ||
                        ' × ' || COALESCE(NULLIF(i.item->>'cantidad', ''), '1') || ' ' || COALESCE(NULLIF(i.item->>'unidad_venta_corto', ''), 'paq.'),
                        ', ' ORDER BY i.ordinalidad
                    ) AS productos
                    FROM jsonb_array_elements(CASE WHEN jsonb_typeof(v.js_items) = 'array' THEN v.js_items ELSE '[]'::jsonb END)
                         WITH ORDINALITY AS i(item, ordinalidad)
                    LEFT JOIN producto p ON p.id = NULLIF(i.item->>'producto_id', '')::integer
                ) detalle ON TRUE
                WHERE v.id = :id AND v.estado = 'completada'");
        $consulta->execute(['id' => $ventaId]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) return;

        $enviadas = procesarNotificacionPush($db, [
            'evento_id' => 'venta-' . (int)$fila['id'],
            'tipo' => 'venta',
            'fecha' => $fila['created_at'],
            'titulo' => 'Venta ' . (string)$fila['codigo'] . ' · salida de productos',
            'detalle' => (string)$fila['vendedor'] . ' vendió: ' . (string)$fila['productos'] . ' · Total S/ ' . number_format((float)$fila['monto_total'], 2, '.', ','),
            'enlace' => 'listadoVentas.php',
        ]);
        if ($enviadas < 1) {
            error_log('Push venta #' . $ventaId . ': no se envió a ningún navegador suscrito (revisa la suscripción y las claves VAPID del servicio web).');
        }
    } catch (Throwable $e) {
        error_log('No se pudo notificar venta #' . $ventaId . ': ' . $e->getMessage());
    }
}

/** Notifica la carga confirmada al viaje cuando se descuenta el stock. */
function notificarDespachoRegistrado(PDO $db, string $registroUid): void
{
    try {
        $consulta = $db->prepare("SELECT mtv.js_session->>'registro_uid' AS uid, mtv.created_at,
                    mtv.created_at AS fecha,
                    COALESCE(mtv.cliente, 'Clientes Varios') AS cliente,
                    COALESCE(mtv.js_session->>'ubicacion_destino', 'Parada de ruta') AS destino,
                    COALESCE(NULLIF(mtv.js_session #>> '{monto_total_pen}', '')::numeric, mtv.monto, 0) AS total,
                    COALESCE(detalle.productos, 'Mercadería cargada') AS productos
                FROM movimiento_transporte_venta mtv
                LEFT JOIN LATERAL (
                    SELECT STRING_AGG(COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, rvp.producto, 'Producto') ||
                        ' × ' || COALESCE(rvp.cantidad::text, '1'), ', ' ORDER BY rvp.producto_id) AS productos
                    FROM rel_venta_producto rvp
                    LEFT JOIN producto p ON p.id = rvp.producto_id
                    WHERE rvp.js_session->>'registro_uid' = mtv.js_session->>'registro_uid' AND rvp.deleted_at IS NULL
                ) detalle ON TRUE
                WHERE mtv.js_session->>'registro_uid' = :uid AND mtv.deleted_at IS NULL
                  AND COALESCE((mtv.js_session->>'stock_despachado')::boolean, FALSE)");
        $consulta->execute(['uid' => $registroUid]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) return;
        $enviadas = procesarNotificacionPush($db, [
            'evento_id' => 'despacho-' . $registroUid,
            'tipo' => 'despacho',
            'fecha' => $fila['fecha'],
            'titulo' => 'Despacho cargado · ' . $fila['cliente'],
            'detalle' => $fila['productos'] . ' · Destino: ' . $fila['destino'] . ' · Total base S/ ' . number_format((float)$fila['total'], 2, '.', ','),
            'enlace' => 'transportes.php',
        ]);
        if ($enviadas < 1) error_log('Push despacho ' . $registroUid . ': no había navegadores suscritos o ya se notificó.');
    } catch (Throwable $e) {
        error_log('No se pudo notificar despacho ' . $registroUid . ': ' . $e->getMessage());
    }
}

/** Notifica únicamente el cruce del material desde sobre el mínimo hasta el mínimo o menos. */
function notificarMaterialBajoMinimo(PDO $db, array $material): void
{
    try {
        $id = (int)($material['id'] ?? 0);
        if ($id <= 0) return;
        $nombre = trim((string)($material['nombre'] ?? 'Material'));
        $unidad = trim((string)($material['unidad'] ?? ''));
        $stock = rtrim(rtrim(number_format((float)($material['stock_actual'] ?? 0), 3, '.', ','), '0'), '.');
        $minimo = rtrim(rtrim(number_format((float)($material['stock_minimo'] ?? 0), 3, '.', ','), '0'), '.');
        procesarNotificacionPush($db, [
            'evento_id' => 'material-bajo-minimo-' . $id . '-' . bin2hex(random_bytes(8)),
            'tipo' => 'material',
            'fecha' => date(DATE_ATOM),
            'titulo' => 'Stock bajo · ' . $nombre,
            'detalle' => $nombre . ' quedó con ' . $stock . ($unidad !== '' ? ' ' . $unidad : '') . ' de stock. Mínimo configurado: ' . $minimo . ($unidad !== '' ? ' ' . $unidad : '') . '.',
            'enlace' => 'materiales.php',
        ]);
    } catch (Throwable $e) {
        error_log('No se pudo notificar el stock bajo del material: ' . $e->getMessage());
    }
}

/** Notifica la creación de una nueva corrida de producción. */
function notificarProduccionCreada(PDO $db, int $produccionId): void
{
    try {
        $consulta = $db->prepare("SELECT pr.id, pr.created_at, pr.cantidad, pr.molde_producto,
                    COALESCE(c.nombre, 'Color no especificado') AS color,
                    COALESCE(NULLIF(ops.nombres, ''), 'Equipo de producción') AS operarios
                FROM produccion pr
                LEFT JOIN color c ON c.id = pr.color_id
                LEFT JOIN LATERAL (
                    SELECT STRING_AGG(op.item->>'nombre_completo', ', ' ORDER BY op.ordinalidad) AS nombres
                    FROM jsonb_array_elements(CASE WHEN jsonb_typeof(pr.js_operarios) = 'array' THEN pr.js_operarios ELSE '[]'::jsonb END)
                         WITH ORDINALITY AS op(item, ordinalidad)
                ) ops ON TRUE
                WHERE pr.id = :id AND pr.deleted_at IS NULL");
        $consulta->execute(['id' => $produccionId]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) return;
        procesarNotificacionPush($db, [
            'evento_id' => 'produccion-' . (int)$fila['id'], 'tipo' => 'produccion', 'fecha' => $fila['created_at'],
            'titulo' => 'Producción iniciada · #' . (int)$fila['id'],
            'detalle' => $fila['operarios'] . ' registró ' . number_format((float)$fila['cantidad'], 3, '.', ',') . ' kg · ' . ($fila['molde_producto'] ?: 'Molde/producto') . ' · ' . $fila['color'],
            'enlace' => 'produccion.php#fila-produccion-' . (int)$fila['id'],
        ]);
    } catch (Throwable $e) {
        error_log('No se pudo notificar producción #' . $produccionId . ': ' . $e->getMessage());
    }
}

/** Notifica una pasada inmutable que se acaba de registrar en producción. */
function notificarAvanceProduccion(PDO $db, int $produccionId, array $salida): void
{
    try {
        $consulta = $db->prepare("SELECT pr.molde_producto, COALESCE(c.nombre, 'Color no especificado') AS color,
                    pr.js_operarios
                FROM produccion pr LEFT JOIN color c ON c.id = pr.color_id WHERE pr.id = :id AND pr.deleted_at IS NULL");
        $consulta->execute(['id' => $produccionId]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) return;
        $operarios = json_decode((string)($fila['js_operarios'] ?? '[]'), true) ?: [];
        $porId = [];
        foreach ($operarios as $op) if (is_array($op)) $porId[(int)($op['operario_id'] ?? $op['id'] ?? 0)] = (string)($op['nombre_completo'] ?? $op['nombre'] ?? '');
        $nombres = [];
        foreach ((array)($salida['desglose_operarios'] ?? []) as $op) {
            $nombre = $porId[(int)($op['operario_id'] ?? 0)] ?? '';
            if ($nombre !== '') $nombres[] = $nombre;
        }
        $responsables = $nombres ? implode(', ', array_unique($nombres)) : 'Equipo de producción';
        $pasada = (int)($salida['pasada'] ?? 0);
        $cantidad = number_format((float)($salida['cantidad'] ?? 0), 3, '.', ',');
        $unidad = strtolower((string)($salida['unidad'] ?? 'kg'));
        $destino = (string)($salida['destino_ensamblaje'] ?? 'empaquetado');
        procesarNotificacionPush($db, [
            'evento_id' => 'produccion-avance-' . $produccionId . '-' . $pasada, 'tipo' => 'produccion', 'fecha' => $salida['fecha'] ?? date(DATE_ATOM),
            'titulo' => 'Avance de producción · pasada ' . $pasada,
            'detalle' => $responsables . ' registró ' . $cantidad . ' ' . $unidad . ' · ' . ($fila['molde_producto'] ?: 'Producto') . ' · ' . $fila['color'] . ' · destino ' . $destino,
            'enlace' => 'produccion.php#fila-produccion-' . $produccionId,
        ]);
    } catch (Throwable $e) {
        error_log('No se pudo notificar avance de producción #' . $produccionId . ': ' . $e->getMessage());
    }
}

/** Notifica un avance de ensamblaje tras guardar sus consumos y cantidades. */
function notificarAvanceEnsamblaje(PDO $db, int $ensamblajeId, array $avance): void
{
    try {
        $consulta = $db->prepare("SELECT e.producto_id, p.codigo, p.descripcion,
                    COALESCE(c.nombre, 'Color no especificado') AS color
                FROM ensamblaje e JOIN producto p ON p.id = e.producto_id
                LEFT JOIN color c ON c.id = COALESCE(e.color_id, (
                    SELECT pd.color_id FROM rel_ensamblaje_producto rep
                    JOIN produccion pd ON pd.id = rep.molde_produccion_id
                    WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL ORDER BY rep.id LIMIT 1
                )) WHERE e.id = :id AND e.deleted_at IS NULL");
        $consulta->execute(['id' => $ensamblajeId]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) return;
        $nombres = [];
        foreach ((array)($avance['operarios'] ?? []) as $op) {
            if (is_array($op)) {
                $nombre = trim((string)($op['nombre_completo'] ?? $op['nombre'] ?? ''));
                if ($nombre !== '') $nombres[] = $nombre;
            }
        }
        $responsables = $nombres ? implode(', ', array_unique($nombres)) : 'Equipo de ensamblaje';
        $cantidad = number_format((float)($avance['cantidad_salida'] ?? 0), 3, '.', ',');
        $unidad = strtolower((string)($avance['unidad_salida_codigo'] ?? 'kg'));
        $pasada = (int)($avance['secuencia'] ?? 0);
        procesarNotificacionPush($db, [
            'evento_id' => 'ensamblaje-avance-' . $ensamblajeId . '-' . $pasada, 'tipo' => 'ensamblaje', 'fecha' => $avance['fecha_hora'] ?? date(DATE_ATOM),
            'titulo' => 'Avance de ensamblaje · etapa ' . $pasada,
            'detalle' => $responsables . ' registró ' . $cantidad . ' ' . $unidad . ' · ' . $fila['codigo'] . ' · ' . $fila['descripcion'] . ' · ' . ($avance['tipo'] === 'producto_terminado' ? 'producto terminado' : $fila['color']),
            'enlace' => 'ensamblaje.php#ensamblaje-' . $ensamblajeId,
        ]);
    } catch (Throwable $e) {
        error_log('No se pudo notificar avance de ensamblaje #' . $ensamblajeId . ': ' . $e->getMessage());
    }
}

/** Notifica el cierre confirmado de un ensamblaje, separado de sus avances.
 * El detalle incluye participantes y unidades en formato legible para la voz.
 */
function notificarEnsamblajeFinalizado(PDO $db, int $ensamblajeId, float $cantidadSalida, string $unidad, bool $retornoExterno = false, bool $enviadoEmpaquetado = false): void
{
    try {
        $consulta = $db->prepare("SELECT e.id, e.fin, e.js_operarios,
                    COALESCE(p.codigo || ' · ', '') || COALESCE(p.descripcion, 'Producto') AS producto,
                    COALESCE(c.nombre, 'Color no especificado') AS color,
                    COALESCE(NULLIF(um.nombre, ''), :unidad) AS unidad_completa
                FROM ensamblaje e
                JOIN producto p ON p.id = e.producto_id
                LEFT JOIN unidad_medida um ON um.id = e.unidad_salida_id
                LEFT JOIN color c ON c.id = COALESCE(e.color_id, (
                    SELECT pd.color_id FROM rel_ensamblaje_producto rep
                    JOIN produccion pd ON pd.id = rep.molde_produccion_id
                    WHERE rep.ensamblaje_id = e.id AND rep.deleted_at IS NULL ORDER BY rep.id LIMIT 1
                ))
                WHERE e.id = :id AND e.deleted_at IS NULL AND e.fin IS NOT NULL");
        $consulta->execute(['id' => $ensamblajeId, 'unidad' => $unidad]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) return;

        $cantidad = rtrim(rtrim(number_format($cantidadSalida, 3, '.', ','), '0'), '.');
        $unidadClave = strtoupper(trim($unidad));
        $unidadLarga = match ($unidadClave) {
            'KG', 'KGS', 'KILOGRAMO', 'KILOGRAMOS' => $cantidadSalida === 1.0 ? 'kilogramo' : 'kilogramos',
            'G', 'GR', 'GRS', 'GRAMO', 'GRAMOS' => $cantidadSalida === 1.0 ? 'gramo' : 'gramos',
            'UND', 'UNID', 'UNIDAD', 'UNIDADES', 'PZA', 'PIEZA', 'PIEZAS' => $cantidadSalida === 1.0 ? 'unidad' : 'unidades',
            'L', 'LT', 'LTS', 'LITRO', 'LITROS' => $cantidadSalida === 1.0 ? 'litro' : 'litros',
            'ML', 'MILILITRO', 'MILILITROS' => 'mililitros',
            default => trim((string)$fila['unidad_completa']),
        };
        if ($unidadLarga === trim($unidad) && $cantidadSalida !== 1.0) {
            if (preg_match('/o$/iu', $unidadLarga)) $unidadLarga = substr($unidadLarga, 0, -1) . 'os';
            elseif (preg_match('/a$/iu', $unidadLarga)) $unidadLarga .= 's';
        }
        $equipo = json_decode((string)($fila['js_operarios'] ?? '[]'), true);
        $nombres = [];
        foreach (is_array($equipo) ? $equipo : [] as $operario) {
            if (!is_array($operario)) continue;
            $nombre = trim((string)($operario['nombre_completo'] ?? $operario['nombre'] ?? ''));
            if ($nombre !== '') $nombres[] = $nombre;
        }
        $responsables = $nombres ? implode(', ', array_unique($nombres)) : 'Equipo de ensamblaje';
        $tipo = 'ensamblaje';
        $titulo = $retornoExterno
            ? 'Retorno de ensamblaje recibido · #' . $ensamblajeId
            : 'Ensamblaje finalizado · #' . $ensamblajeId;
        $detalle = $responsables . ' ensambló ' . $fila['producto'] . ' · ' . $fila['color'] . ' · salida ' . $cantidad . ' ' . $unidadLarga;
        if ($enviadoEmpaquetado) $detalle .= ' · enviado a Empaquetado';

        procesarNotificacionPush($db, [
            'evento_id' => 'ensamblaje-finalizado-' . $ensamblajeId,
            'tipo' => $tipo,
            'fecha' => $fila['fin'],
            'titulo' => $titulo,
            'detalle' => $detalle,
            'enlace' => 'ensamblaje.php#ensamblaje-' . $ensamblajeId,
        ]);
    } catch (Throwable $e) {
        error_log('No se pudo notificar el cierre del ensamblaje #' . $ensamblajeId . ': ' . $e->getMessage());
    }
}
