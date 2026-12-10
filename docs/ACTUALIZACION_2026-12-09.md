# Actualización de FERREMAX — 9 de diciembre de 2026

Esta entrega publica los avances locales posteriores al commit 7089041 de main. El manifiesto conserva la versión 1.2.0.

## Cambios

- Perfil personal y empresarial: página de perfil y API /api/me/business.
- Página de pago, simulación opcional e integración Wompi exclusivamente Sandbox, con eventos, consulta y reconciliación de transacciones.
- Reservas con vencimiento, devolución de inventario, seguimiento e historial de pedidos.
- Notificaciones administrativas e incidencias de pago.
- Cuatro migraciones para perfiles, checkout, notificaciones y transacciones.
- Actualización visual de tienda, carrito, acceso y panel; estilos industriales y recursos visuales opcionales.
- Guía de código en HTML y PDF y verificaciones automatizadas con pruebas Laravel.

## Configuración

Instalar las dependencias de Composer desde laravel/. Respaldar MariaDB antes de ejecutar `php artisan migrate` desde esa carpeta. No importar los esquemas completos sobre una base existente.

Consultar laravel/.env.example. Los pagos de prueba están deshabilitados por defecto. FERREMAX_TRIAL_PAYMENTS=true permite simulación únicamente en local o testing. Wompi requiere WOMPI_SANDBOX_ENABLED=true y claves Sandbox con secretos de integridad y eventos, configurados exclusivamente en el backend. Esta entrega no habilita cobros de producción. WOMPI_RETURN_URL configura el retorno HTTPS a la página de pago; FERREMAX_DELIVERY_CITIES permite restringir ciudades de entrega.

Ejecutar el planificador de Laravel con `php artisan schedule:run` cada minuto, o `php artisan schedule:work` en desarrollo. Se programa liberación de reservas cada minuto y reconciliación de pagos pendientes cada cinco minutos. Comandos manuales: `ferremax:expire-reservations`, `ferremax:reconcile-pending` y `ferremax:reconcile-wompi {transaction}`.

## Validación del 9 de diciembre

`npm.cmd run verify` aprobado: 39 archivos con sintaxis correcta, Pint aprobado, 4 pruebas frontend, 6 Python y 6 Laravel con 107 aserciones PHP.

Las pruebas Laravel usan SQLite en memoria; quedan pendientes integración sobre MariaDB de pruebas, concurrencia de inventario, navegador y móvil, transacciones y eventos externos de Wompi Sandbox y despliegue. Los resultados de SEGUNDO_CAMBIO_VERIFICACION.md son históricos.

## Publicación

Se excluyen secretos, bases locales, dependencias y cachés mediante .gitignore. Se conservan cuatro archivos existentes en GitHub y ausentes localmente: img/ferremax-logo-header.jpg, img/ferremax-logo.jpg, database/ferremax_er_sqlite.sql y server/seed/products.json. No se publica la base de datos local.
