<?php
declare(strict_types=1);

require_once __DIR__ . '/bd.php';
require_once __DIR__ . '/clssVerificarSession.php';
require_once __DIR__ . '/notificacionesActividad.php';

header('Content-Type: application/json; charset=utf-8');
iniciarSesionSegura();

try {
    $usuario = exigirSesion();
    exigirRol($usuario, ['administrador']);

    $accion = strtoupper(trim((string)($_POST['accion'] ?? '')));
    if ($accion !== 'LISTARNOTIFICACIONES') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Acción no reconocida.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $eventos = obtenerNotificacionesActividad(conectar_oll_BD(), 50);
    echo json_encode(['success' => true, 'message' => 'OK', 'notificaciones' => $eventos], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('Error en clssNotificaciones.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo consultar la actividad. Revisa el log del servidor.'], JSON_UNESCAPED_UNICODE);
}
