# Activar notificaciones Push

1. Ejecuta `create_notificacion_push.sql` en la base PostgreSQL usada por la aplicación.
2. El runtime de producción debe usar PHP 8.2 o posterior. El Dockerfile ya queda en PHP 8.2. Instala las dependencias con `composer install`.
3. Puedes reutilizar un par VAPID existente. Este proyecto acepta `PUSH_VAPID_PUBLIC_KEY`, `PUSH_VAPID_PRIVATE_KEY` y `PUSH_VAPID_SUBJECT` (también reconoce los nombres sin el prefijo `PUSH_`). Configúralos como variables de entorno del servicio web y del cron en Render. Mantén la clave privada solo como secreto del entorno.
4. Publica el cambio. Render ejecutará `scripts/push_dispatcher.php` cada minuto para enviar ventas, despachos entregados, empaquetados y alertas de producción pausada.
5. Cada administrador activa las notificaciones desde la campana, una vez por cada navegador o dispositivo.

Web Push necesita HTTPS; `localhost` también sirve para desarrollo. En iPhone/iPad, la web debe añadirse a la pantalla de inicio y usar iOS/iPadOS 16.4 o posterior. Render cobra el servicio Cron por separado (con un mínimo mensual vigente de USD 1); revisa el costo en tu plan antes de sincronizar el nuevo servicio.
