# FerreMax

Actualizaci?n del 9 de diciembre de 2026: perfiles, pagos Sandbox, reservas, notificaciones y cambios visuales. Consulta la [gu?a de actualizaci?n](docs/ACTUALIZACION_2026-12-09.md). Las referencias hist?ricas a la ausencia de pasarela corresponden a entregas anteriores.

## Verificación automatizada

Ejecuta `npm.cmd run verify` desde la raíz en Windows para comprobar sintaxis, formato PHP y las pruebas de frontend, Python y Laravel. Consulta la [guía del segundo cambio](docs/SEGUNDO_CAMBIO_VERIFICACION.md) para ver los archivos modificados, requisitos, resultados y verificaciones pendientes.

[Guía de funcionamiento](html/guia-funcionamiento.html) para iniciar el sistema, registrar pedidos y usar el panel de administración. Puedes abrir el archivo directamente en el navegador.

La web usa la base MariaDB `ferremax` de XAMPP para el catálogo, el inventario, las cuentas, el carrito, los pedidos y las ventas.

Sistema web de ferretería (proyecto formativo SENA - ADSO, equipo GAES).

- **Frontend:** HTML + CSS + JavaScript (sin framework). Página de inicio: `html/home.html`.
- **Backend:** API REST en PHP con Laravel 12 y conexión directa a MariaDB. Contrato en [`docs/API.md`](docs/API.md).

## Cómo ejecutarlo con Laravel

1. Inicia **MySQL** en XAMPP. La instalación local usa la base MariaDB `ferremax`, que conserva los productos, cuentas y pedidos existentes.
2. Abre `iniciar-laravel.bat` y deja la terminal abierta.
3. Abre [la tienda](http://127.0.0.1:8080/html/home.html) o [el panel](http://127.0.0.1:8080/html/admin.html). La tienda y la API `/api` usan el mismo servidor. Utiliza tu cuenta actual para acceder. En el panel encontrarás **Reporte de ventas** y en el carrito, **Consultar mis pedidos**.

En otra instalación, usa PHP 8.2 o compatible con Laravel 12, las extensiones de PHP requeridas y Composer. Desde `laravel/`, ejecuta `composer install`, copia `.env.example` a `.env`, ajusta los valores `DB_*` y ejecuta `php artisan key:generate`. Usa una copia restaurada de la base actual. Si partes de una base nueva, importa `database/ferremax.sql` y `database/ferremax_web.sql` y aprovisiona una cuenta administradora y la ferretería antes de operar. En el servidor web de destino, apunta la raíz pública a `laravel/public/`. [Requisitos oficiales de Laravel 12](https://laravel.com/framework/docs/12.x/deployment).

Para desarrollo, Vite usa el proxy a Laravel en el puerto 8080. El lanzador histórico `iniciar.bat` arranca Python en el 8000 y queda disponible para comparar o volver a la versión anterior.

La vista móvil se abre desde el navegador. En un entorno de desarrollo de confianza puedes iniciar `iniciar-laravel.bat --lan` y abrir `http://IP-DEL-PC:8080/html/my-orders.html` desde un teléfono en la misma red. Para la conexión local desde el PC basta el lanzador sin argumentos.

## Estructura

```
html/                 home, products, product-detail, cart, login, admin (.html)
index.html            redirige a html/home.html
css/  js/  img/       estilos, scripts e imágenes
js/config.js          URL base de la API (actualmente /api)
js/api.js             única capa que habla con el backend
laravel/              API Laravel, configuración y servidor público
server/app.py         API anterior en Python
server/database.py    acceso normalizado y migracion al modelo ER
database/ferremax.sql     esquema original de MariaDB
database/ferremax_web.sql ampliacion para la web
docs/                 API, migración a PHP y lista de correcciones
```

## Migración a PHP con Laravel · Lista de Chequeo 4T del SENA

Consulta la [guía de implementación y revisión](docs/GUIA_LARAVEL.html) para seguir el proceso, probar las rutas y preparar la evidencia del SENA.

El objetivo es sustituir la API Python y el puente PHP por una API Laravel conectada directamente a MariaDB. El entorno Laravel se ejecuta con `iniciar-laravel.bat`. Se verificaron las rutas y el flujo de integración mediante peticiones HTTP sobre una base temporal MariaDB. El [informe técnico](docs/PLAN_LARAVEL.html) incluye el diagnóstico, el análisis del código, el orden de trabajo y la preparación de la demostración del equipo Scrum.

| Ítem | Requisito | Alcance y evidencia de entrega |
| --- | --- | --- |
| 1 | Autenticación y sesiones | Migrar registro, inicio y cierre de sesión y perfil. Validar credenciales, vencimiento y revocación del token y permisos de cliente y administrador. Verificar contraseñas heredadas y actualizar su hash al iniciar sesión correctamente. Demostrar accesos permitidos y rechazados. |
| 2 | CRUD completo | Usar **productos** como recurso de evaluación. Desde el panel, crear con nombre, código único, categoría, precio y stock. Consultar catálogo y detalle, actualizar los campos y dar de baja. La baja es lógica y mantiene datos históricos de pedidos. Verificar los cambios en MariaDB y la retirada del catálogo. |
| 3 | API REST | Mantener el prefijo `/api` y el contrato JSON. Demostrar GET, POST, PUT y DELETE, códigos HTTP, validación y autorización. Usar [el contrato actual](docs/API.md) como referencia para compatibilidad. |
| 4 | Integración | Demostrar inicio de sesión → catálogo → carrito → pedido → consulta y gestión desde administración. Verificar el pedido y el ajuste de existencias en MariaDB. Migrar también preferencias, tarifas de envío, bitácora y venta de mostrador. |
| 5 | Reporte de ventas | Crear un reporte tabular para administración con fechas desde y hasta, número, fecha, cliente, canal, estado e importe en COP por operación, y total del período. Consultar MariaDB, incluir pedidos pagados, enviados o entregados, e identificar los cobros de mostrador sin duplicar importes. Verificar un rango con ventas, un rango vacío y la exclusión de pendientes y cancelados. CSV es opcional. |
| 6 | Componente móvil integrado a PHP | Consulta de pedidos del cliente desde el teléfono. Iniciar sesión, listar pedidos propios y abrir su detalle consumiendo la API Laravel. Comprobar que otro cliente no pueda acceder al detalle. Validar con el instructor si admite una vista web móvil dedicada o requiere una aplicación instalada. |

### Rutas del CRUD y entregables nuevos

| Método y ruta | Acceso | Resultado esperado |
| --- | --- | --- |
| `GET /api/products` y `GET /api/products/{id}` | Público | Listado de productos activos y detalle. HTTP 200, o 404 si el producto solicitado no está disponible. |
| `POST /api/products` | Administrador | Crea producto e inventario. HTTP 201 o 409 si el código ya existe. |
| `PUT /api/products/{id}` | Administrador | Actualiza el producto. HTTP 200 o 404 si no existe. Los cambios de stock se registran. |
| `DELETE /api/products/{id}` | Administrador | Da de baja el producto. HTTP 200 y el producto deja de aparecer en las consultas públicas. |
| `GET /api/admin/reports/sales?from=AAAA-MM-DD&to=AAAA-MM-DD` | Administrador | Ruta para obtener las filas y los totales del reporte. Validar el rango y usar la zona horaria de Bogotá. |
| `GET /api/orders` y `GET /api/orders/{id}` | Cliente autenticado | Listado de pedidos propios y ruta para ver el detalle de un pedido propio. |

### Secuencia de migración y validación

1. Confirmar la versión de PHP del entorno, Composer y las extensiones necesarias para elegir la versión de Laravel. Preparar una copia restaurada de MariaDB y mapear tablas, relaciones y claves existentes.
2. Configurar el backend Laravel y el servidor web con raíz en `public/`. Servir el frontend y `/api` en el mismo origen para conservar la integración actual.
3. Migrar catálogo, autenticación y CRUD. Después, portar pedidos, administración, preferencias y POS. Calcular precios y envíos desde el servidor. Proteger las actualizaciones de inventario con transacciones y mantener los reintentos de POS sin doble cobro.
4. Implementar el reporte y el componente móvil. Comprobar el flujo completo sobre la copia de MariaDB y guardar evidencia de los seis requisitos. Preparar respaldo y reversión antes de cambiar el servidor activo.

## Seguridad (resumen)

- No hay credenciales en el código: el admin sale de `server/.env`.
- Contraseñas con PBKDF2-SHA256 + sal; sesiones con token aleatorio guardado como hash en la base de datos.
- Los permisos (admin) se validan en el servidor, no en el navegador.
- `server/.env` y `*.db` están en `.gitignore`.

## Administrador y precios

Abre http://127.0.0.1:8080/html/login.html para acceder con tu cuenta existente. En el servidor anterior, el primer inicio crea el administrador
con el correo `admin@ferremax.local` (o `FERREMAX_ADMIN_EMAIL`); su clave temporal aparece
una sola vez en la consola. Tambi?n puedes definir `FERREMAX_ADMIN_PASSWORD` antes del
primer inicio. El login de administrador abre el panel autom?ticamente y la navegaci?n
muestra el enlace Administraci?n. Para cambiar una clave existente usa
`python server/app.py --reset-password correo@ejemplo.com`.

Los importes del cat?logo ya est?n expresados en COP; no se aplica una tasa de cambio.
Se muestran sin decimales con separador de miles colombiano. El servidor calcula el env?o:
$20.000 est?ndar, $40.000 express y gratis desde $200.000, y lo incluye en el total guardado.
El panel permite renombrar categorias, editar promociones, configurar tarifas y consultar el historial de administracion. La recuperacion de claves se realiza desde la consola.


## Actualizacion local del 15 de noviembre de 2026

- El administrador unico de esta copia es `dyegitalero04@gmail.com`; su clave se guarda como hash en la base de datos. La clave temporal no se publica en archivos de configuracion.
- Ejecuta `iniciar.bat`, abre http://localhost:8000 y accede mediante `html/login.html`. Si el servidor ya estaba encendido, detenlo con Ctrl+C y vuelve a iniciarlo.
- Los pedidos requieren direccion y telefono; guardan metodo y costo de envio y el nombre del producto al comprar. El panel incluye el detalle de cada pedido.
- Ventas suma pedidos pagados, enviados y entregados. El administrador confirma el pago manualmente. No existe una pasarela de cobro conectada.
- Categorias permite renombrar las categorias de los productos. Para crear una categoria, asigna su nombre a un producto; las categorias sin productos no aparecen en la tienda.
- Promociones permite editar productos, precio anterior y precio actual. No se ofrecen cupones.
- Configuracion permite cambiar tarifas de envio y consultar las ultimas 100 acciones administrativas registradas desde esta actualizacion.
- Carrito y favoritos se sincronizan por cuenta al entrar y al modificarlos. Los invitados usan almacenamiento local. El carrito de invitado se incorpora al iniciar sesion. La sincronizacion no es en tiempo real entre dispositivos abiertos.
- La API usa `/api` del mismo servidor, tambien al cambiar su puerto. Para desarrollo con Vite, el proxy en `vite.config.js` apunta a Laravel en 8080; ajustalo si cambias el puerto del backend. Live Server requiere configurar un proxy; usa preferentemente `iniciar-laravel.bat`.
- Verificacion: `python -B -m unittest discover -s server -p test_app.py` y `node --test server/test_frontend.cjs`.
- Logo del encabezado: `img/ferremax-logo-header.jpg`. Version original: `img/ferremax-logo.jpg`.

