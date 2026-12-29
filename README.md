# WR Records

Aplicación para diligenciar las hojas de WR. Una sola persona la usa y todo se guarda en MySQL.

- `apps/desktop`: app de escritorio
- `apps/mobile`: app de teléfono
- `packages/core`: reglas de negocio y validaciones

`artisan` está dentro de cada app. Ejecuta cada comando desde la carpeta indicada.

## Requisitos

- PHP 8.3 o superior, con las extensiones `zip`, `pdo_mysql`, `mbstring`, `openssl` y `fileinfo`
- Composer
- Node.js y npm
- MySQL en marcha

## Primera instalación

Haz estos pasos una sola vez.

### 1. Base de datos

Crea la base MySQL:

```sql
CREATE DATABASE wr_records CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Si el usuario o la contraseña de MySQL no son `root` y vacío, cámbialos en `apps/desktop/.env` y en `apps/mobile/.env`.

### 2. Escritorio

```bat
cd apps\desktop
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

### 3. Móvil

```bat
cd apps\mobile
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
```

El seed crea el usuario de acceso local:

| Correo | Contraseña |
| --- | --- |
| `admin@wr.local` | `Admin12345` |

Si ya tenías la base `wr_records` de la instalación anterior, no hace falta crearla otra vez. Ejecuta `php artisan migrate --seed` en `apps/desktop` con el `.env` apuntando a MySQL. Luego `php artisan migrate` en `apps/mobile`.

## Arranque local

Escritorio:

```bat
cd apps\desktop
php artisan serve
```

Abre `http://127.0.0.1:8000`. Entra con `admin@wr.local` y `Admin12345`.

Móvil:

```bat
cd apps\mobile
php artisan serve --host=0.0.0.0 --port=8002
```

Abre `http://127.0.0.1:8002`. En Chrome o Edge pulsa F12 y activa el modo dispositivo para verla como teléfono.

Desde el celular, en la misma red Wi‑Fi, abre `http://IP-DE-TU-PC:8002`.

Las dos apps usan la misma base `wr_records`: lo que guardes en una aparece en la otra.

Al guardar un registro o un catálogo, el cambio queda de inmediato en MySQL, después de las validaciones del sistema.

Los menús son las hojas que usa la clienta: `WR GENERAL`, `Avalon`, `Brookfield Properties` y `MASTER LIST`. En **Nombres del menú** puedes cambiarlos y se guardan en MySQL.

En cada hoja se anota el número de factura que ya emitió el otro sistema, junto con los datos de esa hoja. Impuesto, total y utilidad neta se calculan solos.

WR GENERAL, Avalon y Brookfield Properties se trabajan por año, como una plantilla. Entra a la hoja, crea por ejemplo `WR GENERAL 2026` y todo lo que registres ese año queda en esa plantilla. MASTER LIST es uno solo y se usa igual en todos los años.

En cada hoja puedes descargar la **plantilla** de importación, **exportar** el año abierto e **importar** un Excel `.xlsx`. Sirve la plantilla descargada o el archivo original `WR General Contractor - Records 2026.xlsx`. Las columnas calculadas (impuesto, total y utilidad) se recalculan al importar. Las filas vacías o que solo traen el consecutivo se omiten.

Las importaciones, exportaciones e informes se ejecutan en segundo plano. Puedes seguir usando el sistema mientras terminan; cuando el archivo está listo se descarga solo.

**INDICATORS** muestra lo facturado, lo cobrado, lo que falta por cobrar, la mora y la ganancia del año, con el detalle de WR GENERAL, Avalon y Brookfield Properties. Desde esa pantalla puedes descargar el mismo informe en **Excel** o **PDF**, con los filtros que tengas aplicados.

Si ya tenías la aplicación instalada, ejecuta otra vez `php artisan migrate` en `apps/desktop` para crear la tabla de procesos en segundo plano.
