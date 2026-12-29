# WR General Contractor: análisis del Excel y guía para la app NativePHP

Análisis de WR\_General\_Contractor\_-\_Records\_2026.xlsx · 28 de diciembre de 2026

## Resumen

- El libro controla trabajos de limpieza y mantenimiento en edificios: estimado, ejecución, factura, impuesto, costos, cobro y certificado de exención.
- **WR GENERAL** es la hoja de captura principal. Hoy tiene una sola fila llena, que parece de prueba (estimado 1111, factura 2222). Los consecutivos 1 a 2424 están prellenados.
- La lógica de negocio real (pagado, días de mora, utilidad, exención) está en la hoja **GESTION**, que lee WR GENERAL fila por fila. La app la necesita aunque no la hayas mencionado.
- **Avalon** tiene 27 registros reales. **Brookfield Properties** no tiene datos: solo encabezados, listas y fórmulas.
- Avalon y Brookfield no están conectadas con WR GENERAL ni con GESTION.

## Mapa del libro

| Hoja | Estado | Función |
| --- | --- | --- |
| WR GENERAL | visible | Captura principal de proyectos y facturas |
| GESTION | visible | Cálculos derivados de WR GENERAL |
| Avalon | visible | Facturación al cliente Avalon |
| Brookfield Properties | visible | Facturación al cliente Brookfield |
| MASTER LIST | visible | Catálogos de WR GENERAL |
| Lista | visible | Catálogos de Avalon y Brookfield |
| INV PEND PAYMENT 2025 | visible | Facturas pendientes de pago |
| INDICATORS, GENERAL INDICATORS | ocultas | Indicadores calculados desde GESTION |
| BORRADOR (oculta), Shaazer |  | No analizadas a fondo |

## WR GENERAL: columnas

Encabezados en la fila 9, datos desde la fila 10 (filtro A9:X2109).

| Col | Campo | Tipo | Origen | Qué guarda |
| --- | --- | --- | --- | --- |
| A | # ITEM | entero | prellenado | Consecutivo |
| B | Payment Status | texto | lista | Estado del pago |
| C | Project Status | texto | lista | Estado del trabajo |
| D | Building | texto | lista | Edificio |
| E | Project | texto | lista | Tipo de proyecto |
| F | Type of service | texto | lista | Tipo de servicio |
| G | DESCRIPTION | texto | manual | Detalle libre |
| H | # Estimate | entero, formato #0 | manual | Número de estimado |
| I | Start Date | fecha | manual | Inicio |
| J | Final Date | fecha | manual | Fin |
| K | # Invoice | entero | manual | Número de factura |
| L | Billing date | fecha mm/dd/yyyy | manual | Fecha de facturación |
| M | Sub Total Invoice Value | dinero USD | manual | Subtotal |
| N | Tax Value | dinero | fórmula | `=M10*8.875%` |
| O | Total Invoice Value | dinero | fórmula | `=N10+M10` |
| P | Employer payment | dinero | manual | Pago a empleados |
| Q | Operative cost | dinero | manual | Costo operativo |
| R | Apply Tax value |  | vacía | Sin fórmula ni datos |
| S | Net Income | dinero | vacía | Sin fórmula; se pinta si es menor que 0 |
| T | Payment Date | fecha | manual | Fecha en que pagaron |
| U | Type of Payment | texto | lista | Medio de pago |
| V | Payment receipt # | texto o número | manual | Comprobante |
| W | Tax exception | texto | lista | Si aplica exención |
| X | Tax Exception Certificate Status | texto | lista | Estado del certificado |

Las fórmulas de N y O existen **solo en la fila 10**, aunque la hoja advierte que no se borren. En una fila nueva no se calcula nada a menos que se copien.

Único registro: 303 East 83Rd, Invoiced, Finished, Ext. Window Clenaing, EX WC, estimado 1111, factura 2222, 11/12/2026 (11 de diciembre), subtotal 40,00, impuesto 3,55, total 43,55.

### Catálogos (MASTER LIST)

| Campo | Valores |
| --- | --- |
| Payment Status | No apply, In process, Invoiced, Delayed, Paid |
| Project Status | Not approved, Approved, Scheduled, In process, Finished, Estimate, Estimate not finished |
| Type of project | Ext. Window Clenaing, Building Maintenance, Inspection and Repair, Painting, Flooring, Cleaning, Glass/Mirror Replacement |
| Type of service | EX WC, Pressure Washing, Post Construction WC, Unit Apartment, Glass Restoration, Building Maintenance, Inspection and Repair, Painting, Flooring, Cleaning, Paint and cleaning, Glass/ Mirror Replacement, Inspection, Repair, Entire Floor, Floor Repair |
| Type of payment | Check, Bank transfer, Cash, OPS, Money Order |
| Tax exception | Apply, No Apply |
| Certificate status | Requested, Received |
| Building | Cerca de 90 edificios (columna B) |

La palabra LIMIT que cierra cada lista es un marcador y no debe importarse.

## GESTION: la lógica de negocio

Cada fila 7 de GESTION corresponde a la fila 10 de WR GENERAL.

| Dato calculado | Regla en palabras |
| --- | --- |
| Payment Status | Si hay fecha de pago, es Paid; si no, el estado escrito en WR GENERAL |
| Positive / Negative | Positive si la utilidad es mayor que 0, si no Negative |
| Mes de facturación | Mes de la fecha de facturación; si falta, mes de inicio. Vacío si es No apply |
| Completion Time | Fecha final menos fecha inicial, en días |
| Time of paid | Fecha de pago menos fecha de facturación, en días |
| Tax value | 0 si Tax exception es Apply; si no, subtotal × 0,08875 |
| Net Income | Subtotal − pago a empleados − costo operativo (sin impuesto) |
| Payment Delayed | Si está In process: hoy − fecha final. Si no hay pago: hoy − fecha de facturación (0 si no hay). Si ya pagó: OK |
| Cert. Tax Delayed | 1 si no hay fecha de facturación o la exención es No Apply |
| STATUS PAID | 1 mientras Time of paid esté vacío, 0 cuando está pagado |

### Alertas visuales de WR GENERAL

| Dónde | Condición | Color |
| --- | --- | --- |
| Fila | Payment Status = Paid | verde |
| Payment Status | pagado / más de 25 días / más de 15 días | verde / rojo / amarillo |
| # Invoice | vacío y proyecto Finished | rojo |
| Net Income | menor que 0 | rosado |
| Certificado | más de 8 días / más de 5 días desde la facturación | rojo / amarillo |
| Certificado | contiene Received | resaltado |

## Avalon

Encabezados en la fila 5. Los datos están al final, filas 2107 a 2133.

| Col | Campo | Origen | Datos actuales |
| --- | --- | --- | --- |
| A | Status | lista: Invoiced, Paid, Follow - up | 16 Paid, 10 Invoiced, 1 Follow - up |
| B | Building | lista | clinton S (8), clinton N (6), White plains (1), 12 vacíos |
| C | Type of service | lista | 19 Unit Window Cleaning, 8 vacíos |
| D | Description | manual | Apartamento (15M, PH2B, etc.) |
| E | #invoice | manual | 18 números distintos |
| F | PO Status | lista: Done, PENDING PO#, NOT SYSTEM | 16 Done, 1 NOT SYSTEM |
| G | PO# | manual | vacío |
| H | Submission Date | manual | vacío |
| I | Subtotal | manual | 17 valores: 57 (10), 22 (4), 82 (2), 554,8 (1) |
| J | Tax Value | fórmula | `=IF(I="","",I*0.08875)` |
| K | Total Invoice Value | fórmula | `=IF(I="","",(I+J))` |
| L | Follow up Date | manual | vacío |
| M | Estimate | manual | vacío |
| N | Comment | manual | vacío |

Totales de las filas con subtotal: **1.376,80** de subtotal, **122,19** de impuesto y **1.498,99** en total. De ese total, unos 894,95 están Paid y 604,04 en Follow - up. Las 10 filas Invoiced no tienen valor todavía.

Una factura agrupa varios apartamentos: la 23051 aparece en 9 filas. Por eso la app debe separar factura y líneas de factura.

Servicios disponibles: Ext. Window Project, Unit Window Cleaning, Building Maintenance, Cleaning Apt, Flooring, Paint, sheetrock, Repair. Edificios: Avalon Willoughby / Dobro, AVA High Line, Bowery I, Avalon Bowery II, Avalon West Chelsea, AVA Fort Greene, Avalon Brooklyn Bay, Avalon Morningside Park, Ava White plains, Avalon Riverview, Avalon clinton N, Avalon clinton S.

Colores: Paid pinta la fila de verde y Follow - up de morado.

## Brookfield Properties

Mismas 14 columnas y mismas fórmulas que Avalon, con el mismo impuesto de 8,875 %. No hay ningún registro.

- Edificios de la lista: Third at Bankside, Lincoln, One blue slip, Two blue slip, Bell slip, The eugene.
- El subtítulo de la hoja nombra además el 5 Lincoln Ave.
- Las fórmulas de J y K van de la fila 172 a la 2105. Las filas 6 a 171 **no calculan**, así que lo que se escriba ahí quedará sin impuesto ni total.

## Problemas encontrados en el Excel

Conviene decidirlos antes de programar, para no copiar errores a la app.

1. **Impuesto contradictorio.** WR GENERAL siempre cobra 8,875 %, pero GESTION lo pone en 0 cuando Tax exception es Apply.
2. **Fórmulas incompletas.** WR GENERAL solo calcula en la fila 10. En Avalon, J y K empiezan en la fila 1239, y la fila 2107 tiene impuesto pero no total.
3. **Alerta desalineada.** La regla que apaga el color del certificado en X10 mira GESTION V12, que corresponde a la fila 15. Está corrida 5 filas.
4. **Estado duplicado.** GESTION marca Paid al haber fecha de pago, pero la columna B de WR GENERAL no cambia sola.
5. **Fecha de pago sin facturación.** Si se llena T sin L, Time of paid da un número enorme y el registro queda como pagado.
6. **Mes falso.** Sin fecha de inicio ni de facturación, el mes calculado sale como enero.
7. **Edificios repetidos.** Hay variantes como ASTORIA y Astoria, The Ashland y THE ASHLAND, o 112 EDWARDS y 112 ST EDWARDS. En Lista, Avalon Brooklyn Bay está dos veces.
8. **Nombres distintos entre hojas.** Por ejemplo, Avalon clinton S en Lista y Avalon Clinton South en MASTER LIST.
9. **Datos incompletos.** Avalon tiene filas sin edificio o sin subtotal. La factura 23052 aparece una sola vez entre muchas 23051: revisa si es un error de digitación.
10. **Textos con espacios o erratas.** Paid y Invoiced llevan espacio final; hay Clenaing y BROKFIELD.

## Modelo de datos propuesto

Una sola estructura para las tres hojas, con el cliente como campo.

| Tabla | Campos principales |
| --- | --- |
| clients | name (empresa a la que se factura), charges\_tax (sí/no); sus impuestos van en client\_taxes |
| buildings | client\_id opcional, name, aliases |
| project\_types, service\_types | name, active |
| projects | uuid, item\_number, building\_id, project\_type\_id, service\_type\_id, description, estimate\_number, status, start\_date, end\_date |
| invoices | uuid, client\_id, number, billing\_date, submission\_date, follow\_up\_date, po\_status, po\_number, applies\_tax, certificate\_status, comment |
| invoice\_items | invoice\_id, project\_id opcional, building\_id, description (apartamento), subtotal\_cents |
| costs | project\_id, type (empleado u operativo), amount\_cents |
| payments | invoice\_id, paid\_at, method, receipt\_number |

- Guarda el dinero en centavos (enteros) y una copia de cada impuesto en la factura, para que un cambio de impuesto no altere facturas viejas.
- No guardes lo calculado: impuesto, total, utilidad, días de mora y alertas salen de una clase de reglas compartida.
- Usa uuid, updated\_at y borrado lógico para poder sincronizar.

### Impuesto opcional

El impuesto es opcional y configurable. Puede haber varios, cada uno con su nombre y porcentaje.

- Los impuestos se crean, editan y desactivan desde su CRUD. El primero es el de 8,875 %.
- Cada empresa tiene la opción **Cobra impuesto** y la lista de impuestos que le aplican.
- Cada factura nueva hereda esa configuración y permite cambiarla para un caso puntual.
- El impuesto total es la suma de los que apliquen sobre el subtotal. Si no aplica ninguno, el total es igual al subtotal.
- La factura guarda el nombre y porcentaje usados, así que modificar un impuesto no cambia las facturas anteriores.
- Al importar el Excel, las filas con Tax exception = Apply entran sin impuesto.

### Todo configurable (CRUD)

Cada catálogo tiene su propia pantalla para crear, ver, editar y eliminar, en escritorio y en móvil. Nada queda fijo en el código.

| CRUD | Qué se configura | Tabla |
| --- | --- | --- |
| Empresas | Datos, si cobra impuesto, impuestos que aplican | clients, client\_taxes |
| Impuestos | Nombre, porcentaje, activo | taxes |
| Edificios | Nombre, empresa, alias | buildings |
| Tipos de proyecto y de servicio | Nombre, activo | project\_types, service\_types |
| Estados | Proyecto, pago, PO y certificado, con color | statuses |
| Medios de pago | Nombre, activo | payment\_methods |
| Alertas | Días y color de cada alerta | alert\_rules |
| Usuarios y roles | Permisos por persona | users, roles |

- Las facturas guardan sus impuestos en la tabla invoice\_taxes (nombre, porcentaje y valor).
- Lo que ya se usó en algún registro no se borra: se desactiva, para conservar el historial.
- Cada estado lleva una marca de su efecto (pagado, terminado o anulado). Así puedes renombrarlo sin dañar los cálculos.

## Cargar facturas desde el sistema actual

Además de capturar a mano, se podrá escribir el ID de una factura, consultar el sistema que ya las crea y llenar los campos automáticamente.

1. El usuario escribe el ID y pulsa **Cargar**.
2. El servidor de la app llama al sistema de facturación. Así el token no queda guardado en los equipos.
3. La app muestra una vista previa para completar lo que falte, como edificio o PO.
4. Al guardar, registra el ID de origen (external\_id). Si ya existe, ofrece actualizar en vez de duplicar.

Endpoint propuesto, a crear en el sistema actual si no existe: `GET /api/documentos/{id}` con token Bearer. Debe responder 404 si el ID no existe y 401 si el token no es válido.

| Campo del sistema actual | Campo en la app |
| --- | --- |
| id | invoices.external\_id |
| tipo\_documento | tipo (para aceptar solo facturas) |
| numero (texto) | number, también como texto |
| estado | estado, con equivalencia configurable |
| fecha\_emision | billing\_date |
| fecha\_vencimiento | due\_date (nuevo) |
| cliente\_id, cliente\_datos | empresa |
| cliente\_sucursal\_id | edificio, por confirmar |
| lineas\_snapshot | invoice\_items |
| resumen\_totales | desglose en invoice\_taxes, por confirmar |
| subtotal, descuento\_total, impuesto\_total, total | los mismos valores, con descuento nuevo |
| notas | comment |

- Los valores importados se respetan tal cual: la app no recalcula su impuesto ni su total.
- En la app, la dirección del sistema, el token y las equivalencias de estados y empresas se administran desde un CRUD de **Integraciones**.
- Cargar por ID requiere internet.

## Arquitectura NativePHP

Escritorio y móvil son paquetes distintos, y cada app lleva su propia base SQLite local. Para que compartan datos hace falta un **servidor Laravel central con API**.

| Pieza | Contenido |
| --- | --- |
| Servidor | Laravel, base MySQL o PostgreSQL, autenticación, API de sincronización, importador del Excel |
| Escritorio | nativephp/desktop v2 (PHP 8.3+, Laravel 11+, Node 22+) |
| Móvil | nativephp/mobile v4 (usa PHP 8.4) |
| Compartido | Un paquete Composer propio con modelos, enums, migraciones y reglas de cálculo |

Para iOS se necesita un Mac con Apple silicon y Xcode. Android se puede compilar desde Windows con Android Studio (sin WSL). Recomiendo dos proyectos Laravel con el paquete compartido, porque las pantallas y los ciclos de publicación son distintos.

### Alcance por plataforma

| Escritorio | Móvil |
| --- | --- |
| Tabla con filtros y edición rápida | Lista de trabajos y búsqueda |
| Facturas con varias líneas | Registrar un trabajo en el sitio |
| Catálogos y usuarios | Cambiar estado y anotar seguimiento |
| Importar y exportar Excel, generar PDF | Consultar facturas pendientes |
| Tablero de ingresos, utilidad y mora | Alertas de mora y certificados |

### Orden de construcción

1. Modelo, reglas de cálculo y pruebas con los valores de este análisis.
2. Importador del Excel, limpiando nombres y espacios.
3. Servidor y API.
4. App de escritorio.
5. App móvil con sincronización sin conexión.

## Decisiones pendientes

- ¿La utilidad neta se calcula sin impuesto, como hoy?
- ¿Habrá varios usuarios con permisos distintos?
- ¿El móvil debe funcionar sin internet?
- ¿Las facturas de Avalon y Brookfield deben aparecer también en el tablero general?
