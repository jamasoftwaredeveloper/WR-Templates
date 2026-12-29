# wr/core

Dominio compartido de las apps de WR.

- Dinero en centavos enteros.
- Impuestos en milésimas de porcentaje: `8875` = 8,875 %.
- `invoice_items.quantity` en milésimas: `1000` = 1 unidad.
- `CoreSeeder` se ejecuta al instalar la aplicación.
- La tabla `users` de este paquete reemplaza la migración `users` por defecto de Laravel.

```bash
composer install
composer test
```

Composer necesita la extensión `zip` de PHP y las pruebas necesitan `pdo_sqlite`.
