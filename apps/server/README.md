# WR Templates server

API central en `/api/v1`.

## Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

En entorno local, el seed crea `admin@wr.local` con la contraseña `Admin12345`.

Pruebas: `composer test`.

## Endpoints

| Método | Ruta | Uso |
| --- | --- | --- |
| POST | `auth/login` | `email`, `password`, `device_name` |
| POST | `auth/refresh` | `refresh_token`; entrega un par nuevo y revoca el anterior |
| GET | `auth/me` | Perfil y permisos |
| PUT | `auth/password` | `current_password`, `password` |
| POST | `auth/logout` | Cierra la sesión del dispositivo |
| POST | `sync/push` | Hasta 100 mutaciones |
| GET | `sync/pull` | `cursor`, `limit`, `scope` |
| GET | `sync/conflicts` | Conflictos abiertos del usuario |
| DELETE | `sync/conflicts/{id}` | Descartar el cambio propio y conservar el servidor |
| CRUD | `users`, `roles` | Administración |

El acceso dura 60 minutos y el token de renovación 30 días; ambos son configurables. `device_name` debe identificar la instalación, porque un nuevo ingreso con el mismo nombre reemplaza la sesión anterior. El idioma sale del perfil del usuario o del encabezado `X-Locale` (`es`, `en`).

## Sincronización

```json
{
  "mutations": [{
    "mutation_id": "uuid",
    "entity": "projects",
    "id": "uuid",
    "operation": "update",
    "base_version": 3,
    "values": { "description": "Nuevo texto" }
  }]
}
```

- `create` envía todos los valores; `update` solo los campos cambiados.
- Cada resultado se identifica por `mutation_id` y es `applied`, `merged`, `conflict` o `rejected`. Reenviar el mismo `mutation_id` devuelve el resultado original.
- Facturas: `items` y `taxes` viajan dentro de `values`. Se pueden conservar los UUID generados en el dispositivo.
- Empresas: los impuestos viajan en `tax_ids`.
- Si una factura quedó pagada sin conexión, envía también `status_before_paid_id`. El servidor recalcula el estado Pagado a partir de los pagos.
- Para imponer el cambio propio tras un conflicto, envía una mutación nueva con `base_version` igual a la versión actual y `resolves_conflict`. Si el registro fue borrado, usa la operación `restore`.
- En `sync/pull`, reúne todas las páginas hasta `has_more = false` y aplícalas en orden de dependencias. Si `reset = true`, descarta la copia local y vuelve a descargar. Guarda `scope` y envíalo en la siguiente consulta.

Los usuarios, roles y la seguridad solo se gestionan en línea.
