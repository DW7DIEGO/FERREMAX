## Backend de FerreMax

La API usa Python 3 y MariaDB de XAMPP. Python ejecuta el PHP de consola con PDO MySQL para conectarse a la base. Inicia MySQL en XAMPP y ejecuta `python server/app.py` desde la raíz del proyecto o abre `iniciar.bat`.

FerreMax usa la base `ferremax`. Si falta, créala desde phpMyAdmin con cotejamiento `utf8mb4_unicode_ci`. Si está vacía, la API instala `database/ferremax.sql`. Luego aplica `database/ferremax_web.sql` para completar las tablas de la web. El sitio inicia con el catálogo vacío. El administrador inicial se crea una vez.

Copia `.env.example` a `.env` en esta carpeta si necesitas configurar el puerto, las credenciales de MariaDB o la ruta de PHP. Los valores predeterminados corresponden a XAMPP local. Para cambiar la clave de un usuario, ejecuta `python server/app.py --reset-password correo@ejemplo.com`.

Consulta [los endpoints y formatos JSON](../docs/API.md). Las pruebas pueden usar SQLite temporal con `database/schema.sql`.
