<?php
declare(strict_types=1);
require_once __DIR__ . '/bd.php';
require_once __DIR__ . '/clssVerificarSession.php';
require_once __DIR__ . '/pushHelper.php';
require_once __DIR__ . '/notificacionesActividad.php';

header('Content-Type: application/json; charset=utf-8');
try {
    $usuario = exigirSesion();
    exigirRol($usuario, ['administrador']);
    $accion = strtoupper(trim((string)($_POST['accion'] ?? '')));
    $db = conectar_oll_BD();

    if ($accion === 'LISTARNOTIFICACIONES') {
        $eventos = obtenerNotificacionesActividad($db, 50);
        echo json_encode(['success' => true, 'message' => 'OK', 'notificaciones' => $eventos], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($accion === 'CONFIG') {
        $cfg = pushVapidConfig();
        echo json_encode(['success' => true, 'publicKey' => $cfg['publicKey']]);
        exit;
    }

    if ($accion === 'SUSCRIBIR') {
        if (pushVapidConfig()['publicKey'] === '') throw new RuntimeException('Falta configurar las claves VAPID del servidor.');
        $suscripcion = json_decode((string)($_POST['subscription'] ?? ''), true);
        $endpoint = is_array($suscripcion) ? trim((string)($suscripcion['endpoint'] ?? '')) : '';
        $keys = $suscripcion['keys'] ?? null;
        if (!filter_var($endpoint, FILTER_VALIDATE_URL) || strtolower((string)parse_url($endpoint, PHP_URL_SCHEME)) !== 'https'
            || !is_array($keys) || empty($keys['p256dh']) || empty($keys['auth'])) {
            throw new RuntimeException('La suscripción del navegador no es válida.');
        }
        $guardar = $db->prepare("INSERT INTO public.notificacion_push_suscripcion (usuario_id, endpoint, subscription, created_at, updated_at)
            VALUES (:usuario_id, :endpoint, CAST(:subscription AS jsonb), NOW(), NOW())
            ON CONFLICT (endpoint) DO UPDATE SET usuario_id = EXCLUDED.usuario_id, subscription = EXCLUDED.subscription, updated_at = NOW()");
        $guardar->execute(['usuario_id' => $usuario['id'], 'endpoint' => $endpoint,
            'subscription' => json_encode($suscripcion, JSON_UNESCAPED_SLASHES)]);
        echo json_encode(['success' => true, 'message' => 'Este dispositivo recibirá notificaciones.']);
        exit;
    }

    if ($accion === 'DESUSCRIBIR') {
        $endpoint = trim((string)($_POST['endpoint'] ?? ''));
        $borrar = $db->prepare('DELETE FROM public.notificacion_push_suscripcion WHERE usuario_id = :usuario_id AND endpoint = :endpoint');
        $borrar->execute(['usuario_id' => $usuario['id'], 'endpoint' => $endpoint]);
        echo json_encode(['success' => true]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Acción no reconocida.']);
} catch (Throwable $e) {
    error_log('Error en clssPush.php: ' . $e->getMessage());
    $errorBaseDatos = $e instanceof PDOException || $e->getPrevious() instanceof PDOException;
    http_response_code($errorBaseDatos ? 503 : 400);
    $mensaje = $errorBaseDatos ? 'No se pudo consultar la actividad por un problema de conexión con la base de datos.' : $e->getMessage();
    echo json_encode(['success' => false, 'message' => $mensaje], JSON_UNESCAPED_UNICODE);
}
