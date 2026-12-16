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
