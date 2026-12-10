# Segundo cambio: verificaciones automatizadas de FERREMAX

Fecha: 8 de diciembre de 2026.

## Objetivo

Convertir la revisión inicial con `verification-loop` en comandos repetibles y agregar pruebas al backend actual de Laravel. Antes había cuatro pruebas de frontend y seis del backend anterior en Python, pero no había una suite propia de Laravel ni un comando general de verificación.

## Qué cambió

| Archivo | Cambio y motivo |
| --- | --- |
| `package.json` | Agregados `check:syntax`, `test:frontend`, `test:python`, `test:laravel`, `lint:php`, `test` y `verify`. El comando general se detiene si falla una etapa. |
| `scripts/check-syntax.cjs` | Comprueba sintaxis de JavaScript, del propio script y de PHP mediante Node y `php -l`. Devuelve error si falta un ejecutable o falla un archivo. Excluye dependencias y cachés. |
| `laravel/phpunit.xml` | Configura PHPUnit, descubrimiento de pruebas y entorno de pruebas con SQLite en memoria, caché y sesiones en memoria. Incluye `app/` como fuente para una futura medición de cobertura. |
| `laravel/tests/Feature/ApiTest.php` | Agrega cuatro pruebas funcionales mediante el kernel HTTP real de Laravel. Cada prueba usa una base nueva en memoria con `database/schema.sql`. |
| `.gitignore` | Excluye `laravel/.phpunit.cache/`. |
| `README.md` | Agrega enlace a esta guía y comando de verificación. |

Pint corrigió formato en estos once archivos existentes:

- `laravel/app/Http/Controllers/CatalogController.php`
- `laravel/app/Http/Controllers/CheckoutController.php`
- `laravel/app/Http/Controllers/OrderAdminController.php`
- `laravel/app/Http/Controllers/OrdersController.php`
- `laravel/app/Http/Controllers/PreferencesController.php`
- `laravel/app/Http/Controllers/SessionController.php`
- `laravel/app/Http/Controllers/StoreAdminController.php`
- `laravel/bootstrap/app.php`
- `laravel/config/ferremax.php`
- `laravel/routes/api.php`
- `laravel/routes/site.php`

Las correcciones son finales de línea, espacios, líneas en blanco e importación de un tipo en `bootstrap/app.php`; no se cambió la lógica de negocio. El archivo nuevo de pruebas también se formateó con Pint.

## Qué comprueban las pruebas nuevas

1. Registro, rechazo de correo duplicado, rechazo de contraseña incorrecta, inicio de sesión, consulta de perfil, denegación de permisos administrativos a un cliente y revocación del token al salir.
2. Rechazo de consultas y operaciones privadas sin autenticación, con respuestas JSON de error.
3. Catálogo vacío, producto inexistente y validación de entradas incorrectas en catálogo, registro e inicio de sesión.
4. Redirección a la tienda, entrega de HTML y JavaScript públicos y bloqueo de rutas de archivos privados.

La suite evita cargar el `.env` local y utiliza una ruta separada para la caché de configuración. Además, fuerza la conexión SQLite en memoria y comprueba su nombre antes de cargar el esquema. No requiere iniciar XAMPP, Vite ni el servidor HTTP; no modifica la base MariaDB de la tienda. La clave de aplicación incluida en PHPUnit es exclusivamente de pruebas.

## Cómo ejecutar

Requisitos: Node con npm, Python 3, PHP 8.2 compatible con las dependencias y extensión `pdo_sqlite`. Las dependencias de desarrollo de Composer deben estar instaladas en `laravel/vendor`. Si faltan, ejecutar `composer install` desde `laravel/` (sin `--no-dev`).

Desde la raíz de FERREMAX, en PowerShell:

```powershell
npm.cmd run verify
```

Se usa `npm.cmd` porque la política de PowerShell de este equipo bloquea `npm.ps1`. No es necesario cambiar esa política. En otros intérpretes puede usarse `npm run verify`.

El orden es: sintaxis → Pint en modo comprobación → frontend → Python → Laravel. Estas verificaciones no necesitan instalar Vite; las pruebas JavaScript usan el ejecutor integrado de Node.

Para ejecutar cada parte:

```powershell
npm.cmd run check:syntax
npm.cmd run lint:php
npm.cmd run test:frontend
npm.cmd run test:python
npm.cmd run test:laravel
```

Para aplicar correcciones de formato PHP de manera intencional:

```powershell
cd laravel
php vendor/laravel/pint/builds/pint
```

`verify` solo comprueba el formato; no lo corrige automáticamente.

## Resultados de validación

- Sintaxis: 30 archivos comprobados sin errores.
- Pint: aprobado.
- Frontend: 4 pruebas aprobadas.
- Python: 6 pruebas aprobadas, con bases temporales.
- Laravel: 4 pruebas y 44 aserciones aprobadas.
- Total: 14 pruebas aprobadas.

## Alcance y pendientes

Estas comprobaciones son locales. SQLite permite verificar contratos y sesiones, pero no demuestra el comportamiento de MariaDB, sus bloqueos ni la concurrencia del inventario. Quedan pendientes pruebas de integración Laravel sobre una base MariaDB exclusiva de pruebas para CRUD completo, pedidos, POS y reporte de ventas, además de pruebas de navegador y móvil.

No se agregó un build artificial: la aplicación sirve HTML, CSS y JavaScript estáticos mediante Laravel. Vite continúa como servidor de desarrollo; no se ha definido un empaquetado de producción para todas las páginas.

La comprobación de sintaxis no equivale a ESLint, análisis de tipos ni auditoría de seguridad. Tampoco hay un porcentaje de cobertura medido o un umbral obligatorio. Para cobertura PHP hace falta instalar y habilitar Xdebug o PCOV y ejecutar PHPUnit con `--coverage-text`; en el PHP revisado no había ninguno de esos controladores.

No se verificó despliegue. Los archivos originales aparecen sin seguimiento en Git en esta copia; esta guía identifica el alcance del cambio, pero un `git diff` vacío no constituye evidencia de ausencia de modificaciones.
