# Mercado Pago Checkout Pro

La integración utiliza PHP 8.2 o superior, MySQL/MariaDB, CLP y el esquema `ordenes` existente. No guarda tarjetas ni usa la clave pública en el navegador; `MP_PUBLIC_KEY` se reserva para una futura integración con componentes de Mercado Pago. Las variables privadas se cargan desde `womanlab-core/.env` o el entorno del servidor. El token y el secreto nunca deben enviarse al navegador ni incluirse en repositorios o logs.

## Preparación

1. Haz una copia de seguridad y aplica una sola vez y en orden las migraciones `0004_mercado_pago.sql`, `0005_mp_paid_out_of_stock.sql`, `0006_mp_checkout_attempts.sql`, `0007_mp_dte_refunded.sql`, `0008_customer_contact_details.sql` y `0009_payment_receipts.sql` de `womanlab-core/database/migrations/`. Si ya aplicaste alguna, aplica solo las pendientes. En una instalación nueva importa primero `womanlab-core/database/schema.sql`. No ejecutes seeds sobre datos existentes.
2. Configura `APP_URL` como la URL HTTPS pública de la tienda, sin barra final. Configura `MP_ACCESS_TOKEN`, `MP_PUBLIC_KEY` y `MP_WEBHOOK_SECRET` con credenciales de la aplicación correspondiente, y `MAIL_FROM` como una dirección remitente válida con envío de correo habilitado en PHP. Conserva `MP_CHECKOUT_ENABLED=0` hasta completar las pruebas. No se admiten URLs HTTP para crear preferencias.
3. En el panel de Mercado Pago habilita notificaciones **Webhooks de pagos**, apunta a `https://TU-DOMINIO/api/webhook_mercadopago.php` y configura el secreto asignado. No uses IPN sin firma. El endpoint de la preferencia incluye `source_news=webhooks`. Debe ser accesible públicamente por HTTPS sin autenticación, redirecciones ni bloqueo de WAF.
4. Programa el trabajador con el mismo PHP, configuración y base de la aplicación, por ejemplo cada minuto en cPanel:

   ```cron
   * * * * * /usr/bin/php /home/USUARIO/womanlab-core/bin/process-mercadopago.php
   ```

   Ajusta ambas rutas. El ejecutable debe ser **PHP CLI**, no `php-cgi` ni una URL HTTP: compruébalo con `/ruta/a/php -r 'echo PHP_SAPI, PHP_EOL;'`, que debe mostrar `cli`. El trabajador rechaza otras interfaces antes de procesar eventos. Tras cambiar la tarea, comprueba los logs y los eventos pendientes; si una ejecución anterior terminó con `Undefined constant "STDOUT"`, pudo haber procesado eventos antes del error, por lo que debes revisar su estado antes de intervenir.

   En Render se requiere un servicio de tareas programadas externo o equivalente con acceso a la misma base y variables; el servicio web no ejecuta cron por sí solo. Configura también `bin/expire-orders.php` según las guías existentes. Supervisa las ejecuciones y los eventos pendientes, y configura alertas ante errores o acumulación.

## Prueba en entorno aislado

1. Usa una aplicación y credenciales de prueba de Mercado Pago, compradores de prueba y una base desechable. Configura el secreto del webhook de esa aplicación y un dominio HTTPS público que llegue a la instancia de prueba. Activa `MP_CHECKOUT_ENABLED=1` solo en ese entorno.
2. Crea una compra y completa el pago con las tarjetas y resultados de prueba vigentes publicados por Mercado Pago para Chile: https://www.mercadopago.cl/developers/es/docs/checkout-pro/additional-content/your-integrations/test/cards. Usa exclusivamente datos de prueba publicados por el proveedor.
3. Comprueba en `mp_webhook_events` que se guardó y procesó la notificación, y en `payment_logs` que el estado, detalle, importe, moneda y referencia coinciden. Verifica que `ordenes.estado` pase a `PAGADA` y que el stock disminuya una sola vez. Repite la notificación, prueba firma inválida, montos incorrectos y pagos pendientes, rechazados y tardíos.
4. Verifica que modificar los parámetros de retorno no confirme la compra. Repite el checkout con la misma clave y datos: debe recuperar la preferencia ya creada o impedir un nuevo envío si el resultado es incierto. La clave `checkout_attempt_id` es un UUID v4 generado por el cliente; el navegador la conserva en la sesión para los mismos datos, y el servidor la registra con una restricción única. Los integradores deben reutilizarla en cada reintento de la misma compra. Una clave distinta, otra sesión o datos distintos representan un nuevo intento y no son deduplicados automáticamente. Consulta al proveedor antes de repetir una creación ambigua.
5. Valida con operaciones el tratamiento de pagos tardíos, duplicados, reembolsos, contracargos y DTE; establece monitoreo y un procedimiento de devolución o intervención manual antes de habilitar producción.

## Operación y conciliación

El webhook valida `x-signature` y `x-request-id` antes de guardar el evento. Devuelve 200 solo tras persistirlo; si la base no está disponible devuelve 503 para permitir el reintento. El trabajador consulta `GET /v1/payments/{id}` con el token privado y verifica identificador, referencia, moneda y monto. La preferencia usa `auto_return=approved` para regresar automáticamente a `/pago/resultado.php` cuando Mercado Pago aprueba el pago.

Al regresar, la página envía el identificador de pago y el código del pedido a `POST /api/mercadopago_return.php`. Este endpoint procesa inmediatamente el evento del pago si ya está en la cola y comparte el mismo método de procesamiento usado por `bin/process-mercadopago.php`; no espera al siguiente minuto del cron ni ejecuta un proceso de shell desde la petición web. Si el webhook aún no llegó, consulta el pago directamente con Mercado Pago. En ambos casos se comprueban referencia, monto, moneda y reserva antes de actualizar pago y stock; los parámetros de retorno del navegador por sí solos nunca confirman la compra. Una vez que el estado guardado es `PAGADA`, la página redirige a la portada y muestra el aviso de éxito. Un pago pendiente o rechazado no se presenta como exitoso.

Una aprobación válida con reserva activa confirma la orden y descuenta stock en una transacción. Las notificaciones repetidas del mismo pago no descuentan nuevamente. Un segundo pago aprobado de la misma orden se registra con `duplicate_requires_refund` y se emite un mensaje `CRITICAL` para intervención y eventual devolución manual. Si el stock de algún artículo es insuficiente, la orden queda en `paid_out_of_stock`, se conserva el identificador de pago y no se descuenta ningún artículo; también se emite un mensaje `CRITICAL`. Una aprobación tardía con stock disponible, una discrepancia o una reversión permanece pendiente con `last_error`; requiere conciliación. Los intentos rechazados o pendientes no cierran la orden. No se emiten devoluciones ni se repone stock automáticamente.

Para revisar la cola sin exponer datos del comprador:

```sql
SELECT id, payment_id, attempts, available_at, last_error, created_at
FROM mp_webhook_events WHERE processed_at IS NULL ORDER BY created_at;

SELECT id, orden_id, mp_payment_id, status, created_at
FROM payment_logs WHERE status IN ('duplicate_requires_refund', 'paid_out_of_stock') ORDER BY created_at;
```

Configura un monitor externo para los mensajes `CRITICAL` del log PHP y para los estados de auditoría; el log por sí solo no envía alertas. Revisa los intentos `processing` antiguos en `mp_checkout_attempts`: no se reenvían automáticamente, ya que el proveedor podría haber creado la preferencia. Resuelve estos casos manualmente. El sistema no implementa devoluciones automáticas ni una pantalla de conciliación. Los eventos y auditorías contienen información transaccional; restringe el acceso, define retención y respaldos, y evita registrar datos de pago sensibles.

El comprobante de pago se agrega a una cola después de confirmar el pago y lo envía el worker de Mercado Pago; si el envío falla, se reintenta en una ejecución posterior. Supervisa `payment_receipts.status` y `last_error`. El DTE se emite con `TuuClient::issueDocument()`, el mismo método que usa `bin/retry-dte.php` (el callback de TUU nunca lo disparó directamente). Al confirmar el pago, la orden queda con `dte_estado = 'pending_retry'` dentro de la misma transacción; después del commit el worker intenta emitirlo. Si el proveedor falla o expira, el pago y el stock se conservan y la orden sigue en `pending_retry`; programa `bin/retry-dte.php` en cron para reintentarla. Requiere `TUU_DTE_URL` y `TUU_SECRET_KEY`. No se emite DTE para `paid_out_of_stock`.

Un `refunded` o `charged_back` del pago que acreditó la orden la pasa a `refunded` sin reponer stock y emite un log `CRITICAL`; queda auditado en `payment_logs`. El reembolso de un pago duplicado no cambia la orden. No se emite nota de crédito para un DTE ya emitido: es un paso manual.