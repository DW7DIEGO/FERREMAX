# Historial de versiones

## Actualizaci?n local ? 2026-12-09

Perfiles, pagos Wompi Sandbox y simulaci?n, reservas, notificaciones, cambios visuales y pruebas Laravel. Se conserva el manifiesto 1.2.0.

Validaci?n: `npm.cmd run verify` aprobado; sintaxis de 39 archivos, Pint, 4 pruebas frontend, 6 Python y 6 Laravel (107 aserciones PHP). Configuraci?n, alcance y pendientes en [la gu?a de actualizaci?n](docs/ACTUALIZACION_2026-12-09.md).

## 1.2.0 — 2026-12-08

- API PHP con Laravel 12 conectada a MariaDB: sesiones, catálogo, pedidos, administración y preferencias.
- Reporte administrativo de ventas y consulta de pedidos desde móviles.
- Actualización de tienda, carrito y panel; lanzador iniciar-laravel.bat y proxy de desarrollo.
- Esquemas SQL y guías de instalación, migración y evaluación.
- Se conserva el backend Python para referencia y transición.
- Exclusión de secretos, entornos locales, dependencias, bases de datos locales, registros y respaldos; se incluyen plantillas .env.example sin claves.

Validación de esta entrega: 4 pruebas de frontend y 6 pruebas Python aprobadas. La integración Laravel/MariaDB requiere validación en el entorno de destino antes del despliegue. Instalar dependencias con composer install y configurar laravel/.env siguiendo README.md. No ejecutar importaciones SQL sobre una base existente sin respaldo.
