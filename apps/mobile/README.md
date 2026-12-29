# WR Records móvil

App para el teléfono. Usa la misma base MySQL `wr_records` que la app de escritorio, así ves los mismos registros.

## Instalación

Desde `apps/mobile`:

```bat
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
```

Si la base `wr_records` ya existe por la app de escritorio, `php artisan migrate` solo aplica lo que falte. El acceso es el mismo:

| Correo | Contraseña |
| --- | --- |
| `admin@wr.local` | `Admin12345` |

## Cómo verla

```bat
cd apps\mobile
php artisan serve --host=0.0.0.0 --port=8002
```

Abre `http://127.0.0.1:8002` en el navegador. En Chrome o Edge pulsa F12 y activa el modo dispositivo para verla como teléfono.

Desde el celular, en la misma red Wi‑Fi, abre `http://IP-DE-TU-PC:8002`. En Windows puedes ver esa IP con `ipconfig`.

Las hojas son las mismas: INDICATORS, WR GENERAL, Avalon, Brookfield Properties y MASTER LIST. La barra de abajo cambia de hoja.

Pruebas: `composer test`.
