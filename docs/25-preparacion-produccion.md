# JF-021 · Preparación para producción

## Configuración del release

- Tomar los nombres de variables de `.env.production.example`. Configurar una URL HTTPS, una clave de aplicación y credenciales de base y SMTP mediante los secretos del hosting. Generar la clave una vez por entorno y conservarla entre versiones.
- PHP 8.5 con las extensiones de Composer y el controlador PDO elegido. Servir solo `public/` y permitir escritura a Laravel en `storage/` y `bootstrap/cache/`. Configurar los proxies de confianza según la topología del hosting si este termina TLS antes de Laravel.
- La plantilla usa MySQL, sesiones persistentes y cookies de sesión cifradas, Secure, HttpOnly y SameSite=Lax. Puede adaptarse al motor soportado por el hosting. El ensayo automatizado utiliza SQLite. En JF-022 probar las migraciones y la restauración con el motor elegido.
- El restablecimiento usa Laravel Fortify. Configurar un remitente válido y realizar una entrega real en el hosting con una cuenta de prueba. El comando de comprobación revisa la configuración local del correo.
- Usar compilación cliente. Conservar el directorio `public/build` en el release y excluir archivos de desarrollo como `public/hot`.

Consultar [despliegue en Laravel 13](https://laravel.com/docs/13.x/deployment) y [recuperación de contraseña](https://laravel.com/docs/13.x/passwords).

## Construcción y publicación

En el entorno de construcción, con la versión exacta del commit elegido:

```sh
composer install --no-dev --no-interaction --optimize-autoloader
npm ci
npm run build
```

En el release, con la configuración definitiva cargada y tras generar una copia de seguridad:

```sh
php artisan migrate --force --no-interaction
php artisan optimize
php artisan justfit:production-check
```

El comando sale con código distinto de cero si detecta una configuración inválida, falta de recursos compilados o migraciones pendientes. Ejecutar `schedule:run` cada minuto mediante el scheduler del hosting. Consultar `schedule:list` y confirmar el vencimiento de rutinas y la purga de papelera. Configurar un worker cuando se habiliten trabajos en la cola de base de datos.

## Respaldo, restauración y comprobación posterior

1. Generar una copia con la herramienta del motor o del proveedor antes de migrar. Conservarla cifrada, con acceso restringido y separada del servidor de la app.
2. Restaurar primero en una base aislada. Comprobar que abre el historial, que se conservan cuentas, rutinas y entrenamientos y que el esquema coincide con la versión. Guardar los resultados junto con el hash del release.
3. Ante un fallo de despliegue, recuperar la versión anterior si es compatible con el esquema. Coordinar una restauración de datos si el esquema es incompatible. Considerar las escrituras hechas después del respaldo antes de reemplazar datos.
4. Desde el hosting, consultar `/up` para comprobar el arranque. Probar también el inicio de sesión, un restablecimiento con correo real, la separación entre cuentas y una serie con reconexión desde el celular. Inspeccionar errores en los logs y verificar la caducidad de la sesión.

## Ensayo reproducible

Tras compilar, ejecutar `composer test:production`. Crea un entorno local temporal con `APP_ENV=production`, verifica el rechazo de debug y correo de registro, aplica migraciones, restaura un entrenamiento con su asistencia y comprueba el arranque con las cachés de Laravel, la pantalla de acceso y sus cookies. La suite general incluye las pruebas de restablecimiento y los recorridos de registro con sincronización. HTTPS real, SMTP y copias del proveedor se verificarán con la infraestructura de JF-022.
