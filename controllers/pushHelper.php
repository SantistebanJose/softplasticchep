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
            $registrar = $db->prepare('INSERT INTO public.notificacion_push_enviada (evento_id, enviada_at) VALUES (:evento_id, NOW()) ON CONFLICT (evento_id) DO NOTHING');
            $registrar->execute(['evento_id' => $eventoId]);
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
                    COALESCE(um.nombre_corto, '') AS unidad
                FROM empaquetado emp
                LEFT JOIN producto p ON p.id = emp.producto_id
                LEFT JOIN unidad_medida um ON um.id = emp.unidad_medida
                WHERE emp.id = :id AND emp.deleted_at IS NULL");
        $consulta->execute(['id' => $empaquetadoId]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) return;

        $enviadas = procesarNotificacionPush($db, [
            'evento_id' => 'empaquetado-' . (int)$fila['id'],
            'tipo' => 'empaquetado',
            'fecha' => $fila['created_at'],
            'titulo' => 'Empaquetado #' . (int)$fila['id'],
            'detalle' => trim((string)$fila['producto']) . ' · ' . rtrim(rtrim(number_format((float)$fila['cantidad_tota'], 3, '.', ''), '0'), '.') . ' ' . trim((string)$fila['unidad']),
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
