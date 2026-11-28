# CryptoSim

Plataforma web que simula la compra y venta de criptomonedas con dinero ficticio, con fines educativos. Proyecto desarrollado en PHP y MariaDB.

## Funcionalidades

- Registro e inicio de sesión con contraseñas cifradas (bcrypt) y bloqueo temporal tras 5 intentos fallidos.
- Saldo inicial ficticio de 10,000.00 USD.
- Compra y venta de Bitcoin, Ethereum y Dogecoin con precios de la API pública de CoinGecko, con respaldo simulado ante fallas del proveedor.
- Historial de transacciones con filtro y paginación.
- Recarga de saldo con tarjetas simuladas (validación Luhn, Visa y Mastercard).
- Reportes de usuario con gráficas (Chart.js).
- Área administrativa para suspender, reactivar y dar de baja usuarios, con reportes administrativos.

## Tecnologías

PHP 8.2 (PDO), MariaDB 10.4 (InnoDB), Bootstrap 5.3, JavaScript, Chart.js 4.4.7 y XAMPP como entorno local.

## Seguridad

Consultas preparadas, token CSRF, escape de salida, sesiones con cookie HttpOnly, control de acceso por rol, operaciones atómicas y restricciones CHECK en la base de datos. Las carpetas internas están protegidas con archivos .htaccess.

## Instalación local

1. Instalar XAMPP (Apache, PHP 8.2 y MariaDB) e iniciar Apache y MySQL.
2. Clonar el repositorio en C:\xampp\htdocs\crypto-sim.
3. Crear en phpMyAdmin una base de datos llamada crypto_sim con cotejamiento utf8mb4_general_ci.
4. Importar database/schema.sql y luego database/seed.sql.
5. Copiar config/db.example.php como config/db.php y ajustar usuario, contraseña y nombre de la base de datos.
6. Crear una cuenta de administrador desde PowerShell: C:\xampp\php\php.exe tools\crear_admin.php "Nombre" correo contraseña
7. Abrir http://localhost/crypto-sim/public/

## Estructura

- config/: parámetros de conexión y del servicio de precios.
- database/: esquema de la base de datos.
- includes/: lógica interna (seguridad, precios, operaciones, tarjetas).
- public/: páginas accesibles desde el navegador y endpoints JSON.
- tools/: utilidades de terminal.

## Limitaciones conocidas

Diseñado para entorno local con HTTP. En producción requeriría HTTPS, un usuario de base de datos con permisos mínimos y la cabecera Content-Security-Policy.

## Autor

Juan Eduardo Rodríguez López