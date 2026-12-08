# Historial de versiones

## 1.2.0 — 2026-12-08

- API PHP con Laravel 12 conectada a MariaDB: sesiones, catálogo, pedidos, administración y preferencias.
- Reporte administrativo de ventas y consulta de pedidos desde móviles.
- Actualización de tienda, carrito y panel; lanzador iniciar-laravel.bat y proxy de desarrollo.
- Esquemas SQL y guías de instalación, migración y evaluación.
- Se conserva el backend Python para referencia y transición.
- Exclusión de secretos, entornos locales, dependencias, bases de datos locales, registros y respaldos; se incluyen plantillas .env.example sin claves.

Validación de esta entrega: 4 pruebas de frontend y 6 pruebas Python aprobadas. La integración Laravel/MariaDB requiere validación en el entorno de destino antes del despliegue. Instalar dependencias con composer install y configurar laravel/.env siguiendo README.md. No ejecutar importaciones SQL sobre una base existente sin respaldo.
