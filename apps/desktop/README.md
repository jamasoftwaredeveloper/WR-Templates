# WR Templates desktop

App de escritorio con NativePHP Desktop y Livewire. Trabaja sobre SQLite local y se sincroniza con `apps/server`.

## Instalación

```bash
composer install
copy .env.example .env
php artisan key:generate
npm install
php artisan native:install
npm run build
```

Define la dirección del servidor en `WR_API_URL`. También se puede cambiar al iniciar sesión. Fuera de `localhost` se exige HTTPS.

## Ejecución

Con el servidor en marcha:

```bash
composer native:dev
```

Descarga el binario de Electron si falta y abre la ventana de la app. La base de desarrollo es `database/nativephp.sqlite`; créala o actualízala con `php artisan native:migrate`.

Para probar en el navegador:

```bash
php artisan migrate
php artisan serve --port=8001
```

Pruebas: `composer test`.

## Instalador de Windows

```bash
php artisan native:build win
```

Revisa antes `WR_API_URL` y `APP_ENV=production` en `.env`, porque ese archivo se incluye en el instalador.

## Funcionamiento

- Los cambios se guardan localmente y se envían en segundo plano mediante `SyncJob`.
- Los formularios de catálogos y registros se declaran en `app/Forms/Schemas.php`.
- Usuarios y roles requieren conexión con el servidor.
- Los textos están en `lang/es` y `lang/en`.
