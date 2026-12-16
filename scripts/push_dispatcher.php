<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/controllers/bd.php';
require_once dirname(__DIR__) . '/controllers/executeQuery.php';
require_once dirname(__DIR__) . '/controllers/pushHelper.php';
require_once dirname(__DIR__) . '/controllers/notificacionesActividad.php';

$db = conectar_oll_BD();
if (!$db->query("SELECT pg_try_advisory_lock(7265012026)")->fetchColumn()) {
    fwrite(STDOUT, "Ya hay un despachador push activo.\n");
    exit(0);
}

try {
    $haySuscripciones = (int)$db->query('SELECT COUNT(*) FROM public.notificacion_push_suscripcion')->fetchColumn();
    if ($haySuscripciones < 1) {
        fwrite(STDOUT, "No hay navegadores suscritos; no hay notificaciones pendientes que enviar.\n");
        exit(0);
    }
    $eventos = obtenerNotificacionesActividad($db, 250, true);
    $existe = $db->prepare('SELECT 1 FROM public.notificacion_push_enviada WHERE evento_id = :evento_id');
    $registrar = $db->prepare('INSERT INTO public.notificacion_push_enviada (evento_id, enviada_at) VALUES (:evento_id, NOW()) ON CONFLICT (evento_id) DO NOTHING');
    $enviados = 0;
    foreach ($eventos as $evento) {
        $existe->execute(['evento_id' => $evento['evento_id']]);
        if ($existe->fetchColumn()) continue;
        try {
            $cantidad = enviarPushAAdministradores($db, $evento);
            if ($cantidad > 0) {
                $registrar->execute(['evento_id' => $evento['evento_id']]);
                $enviados++;
            }
        } catch (Throwable $e) {
            error_log('Push ' . $evento['evento_id'] . ': ' . $e->getMessage());
        }
    }
    fwrite(STDOUT, "Notificaciones push enviadas: {$enviados}\n");
} finally {
    $db->query('SELECT pg_advisory_unlock(7265012026)');
}
