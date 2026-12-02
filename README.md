# Presupuestador Inteligente

Herramienta para pintores, durlockeros, empresas de reformas y pequeños contratistas: escribís (o subís en PDF) el pedido del cliente y en segundos obtenés un **presupuesto editable** con partidas, materiales redondeados a su presentación comercial, mano de obra, margen, IVA, cronograma, **lista de supuestos** y PDF con tu marca.

> **La IA interpreta, el sistema calcula.** La IA (o el intérprete sin IA) solo convierte el pedido en partidas + medidas + supuestos. Cantidades, horas, precios y totales los calcula un motor de reglas determinista, y cada línea guarda su explicación ("162,5 m² × 2 manos ÷ 10 m²/L = 32,5 L + 5 % desperdicio = 34,13 L → 2 × lata 20 L").

> ⚠️ **Precios y fórmulas DE EJEMPLO.** El catálogo que trae la app (rubros Pintura y Construcción en seco) tiene precios, rendimientos, desperdicios y fórmulas **de ejemplo** para que la demo funcione. **Un profesional del rubro tiene que revisarlos y actualizarlos antes de usar la app con clientes reales.** La app lo muestra con el aviso "Precios de ejemplo — actualizar antes de usar".

La especificación completa está en [SPEC.md](SPEC.md) y las reglas de trabajo en [CLAUDE.md](CLAUDE.md).

---

## Requisitos y versiones

| Componente | Versión usada | Notas |
|---|---|---|
| XAMPP (Apache + MariaDB) | MariaDB 10.4 | Base `presupuestador` (`utf8mb4_unicode_ci`) |
| PHP | 8.0.15 (el de XAMPP) | Extensiones: `bcmath`, `pdo_mysql`, `pdo_sqlite`, `mbstring`, `gd`, `fileinfo`, `zip` |
| Composer | 2.7 | |
| **Laravel** | **9.x** | Es la última versión compatible con PHP 8.0 (ver *Decisiones*) |
| Node / npm | 20.11.0 / 10.2 | |
| **Angular** + Angular Material | **17.3** | Es la última compatible con Node 20.11.0 (ver *Decisiones*) |

Librerías principales: `laravel/sanctum` (tokens Bearer), `brick/math` (aritmética decimal), `symfony/expression-language` (parser de fórmulas), `barryvdh/laravel-dompdf` (PDF), `smalot/pdfparser` (lectura de PDFs del pedido).

## Instalación

```bash
# 1. Base de datos (con XAMPP encendido)
mysql -uroot -e "CREATE DATABASE presupuestador CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# 2. Backend
cd backend
composer install
cp .env.example .env        # en Windows: copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed

# 3. Frontend
cd ../frontend
npm install
```

### Variables de entorno relevantes (`backend/.env`)

| Variable | Para qué |
|---|---|
| `DB_DATABASE=presupuestador` | Base MySQL/MariaDB (usuario `root` sin contraseña por defecto en XAMPP) |
| `QUEUE_CONNECTION=database` | Los mails se envían por la cola |
| `MAIL_MAILER=log` | En local los mails quedan en `storage/logs/laravel.log` |
| `APP_TIMEZONE=America/Argentina/Buenos_Aires` | Zona horaria |
| `AI_DRIVER=auto` | `auto` (usa Claude si hay API key y modelo; si no, el intérprete sin IA), `fake` o `anthropic` |
| `ANTHROPIC_API_KEY=` | **La carga el usuario.** Nunca se versiona ni se muestra en logs |
| `AI_MODEL=claude-opus-5-5` | ID del modelo de Claude (consultar la documentación oficial de Anthropic) |
| `AI_EFFORT=low` | Profundidad de razonamiento (`low` alcanza para interpretar pedidos) |
| `AI_FALLBACKS=default` | Fallback del lado del servidor si el modelo declina un pedido (dejar vacío si el modelo elegido no lo soporta) |
| `AI_PRICE_INPUT_PER_MTOK` / `AI_PRICE_OUTPUT_PER_MTOK` | Precio en USD por millón de tokens, para estimar el costo por presupuesto |

## Cómo levantar todo en local

Se eligió `php artisan serve` (más simple que configurar un VirtualHost de Apache). En cuatro terminales:

```bash
cd backend && php artisan serve          # API en http://localhost:8000
cd backend && php artisan queue:work     # envío de mails
cd backend && php artisan schedule:work  # vencimiento automático (quotes:expire cada hora)
cd frontend && npx ng serve              # app en http://localhost:4200 (proxy /api → :8000)
```

Abrí **http://localhost:4200**.

### Usuarios de demo (solo para uso local)

| Empresa | Usuario | Contraseña | Rol |
|---|---|---|---|
| Reformas del Sur | `owner@demo.test` | `password` | Dueño |
| Reformas del Sur | `presupuestista@demo.test` | `password` | Presupuestista |
| Pinturas Ejemplo (para probar el aislamiento) | `owner@pinturas.test` | `password` | Dueño |

El seed carga 4 clientes y ~15 presupuestos en todos los estados (borrador, enviado, aceptado, rechazado, vencido, una versión 2 y uno armado a mano), incluidos los 4 pedidos de ejemplo de la SPEC. Algunos precios de ejemplo tienen fecha vieja para que aparezca la alerta de "desactualizado".

## Tests

Ningún test accede a internet (driver de IA simulado con `Http::fake()` y `Http::preventStrayRequests()`).

```bash
cd backend && php artisan test                                   # 69 tests (SQLite en memoria)
cd frontend && npx ng test --watch=false --browsers=ChromeHeadless # tests de servicios
```

Cubren: autenticación, roles y aislamiento entre empresas; evaluador de fórmulas (operaciones, funciones permitidas, variables faltantes, expresiones peligrosas, condiciones); precio vigente por fecha, historial, ajuste masivo, importación CSV con errores por fila y rollback; motor de cálculo con **los 4 pedidos de ejemplo verificados número por número**, desperdicio, redondeo a presentación, horas, derivados, condiciones, margen/IVA/totales, cronograma, idempotencia, overrides, líneas sin precio y precios desactualizados; driver fake con los 4 pedidos; validación, reintento y fallback del JSON de la IA; corrección de supuestos; versiones y duplicado; vencimiento automático; PDF sin margen ni costos internos; métricas del tablero; rubro Pisos sin código.

Formato: `./vendor/bin/pint` (backend) y `npx ng lint` (frontend).

## Cómo funciona

1. **Nuevo desde pedido:** pegás el texto (o subís un PDF con texto) y "Generar presupuesto". El intérprete devuelve partidas del catálogo con parámetros y supuestos; el sistema valida todo (códigos inexistentes → "no reconocido", parámetros inválidos → valor por defecto + supuesto, precios o cantidades que mande la IA → se ignoran) y calcula.
2. **Editor:** los supuestos aparecen en ámbar para confirmar o corregir (corregir un valor actualiza la partida y recalcula). Cada línea muestra su explicación, alertas de precio y se puede editar a mano con motivo (el recálculo no la pisa; se puede revertir).
3. **Enviar:** genera el PDF, lo manda por mail como adjunto y pasa a "Enviado". Está bloqueado si hay líneas sin precio. Después se puede marcar aceptado/rechazado, crear una nueva versión o duplicar.

### Cómo funciona sin IA y cómo activarla

- **Sin API key** (`AI_DRIVER=auto` sin `ANTHROPIC_API_KEY`) se usa el **intérprete sin IA** (`fake`): reglas y palabras clave, totalmente basado en los datos del catálogo. Además, cualquier presupuesto se puede armar a mano ("Armar a mano").
- **Para activar Claude:** completá `ANTHROPIC_API_KEY` y `AI_MODEL` en `backend/.env` y reiniciá `php artisan serve`. Se usa la Messages API por HTTP con salida estructurada (JSON Schema). Si la respuesta no valida se reintenta una vez; si vuelve a fallar (o la API da error) se usa el intérprete sin IA y se registra el motivo en el log, sin la API key.
- Cada presupuesto guarda el driver usado, los tokens y el costo estimado (se ve en "Pedido original" en el editor y en la tabla `usage_events`).

### Costo aproximado de IA por presupuesto

No se pudo **medir** en este entorno porque no hay API key cargada (no se pide por chat). Estimación con el catálogo de ejemplo: el prompt de sistema (reglas + catálogo) tiene unos 4.200 caracteres más el esquema de salida, es decir **≈ 2.000–2.500 tokens de entrada** por pedido, y la salida (JSON + razonamiento con `effort=low`) **≈ 500–1.000 tokens**. Con `claude-opus-5-5` (US$ 4 / US$ 20 por millón de tokens) da **≈ US$ 0,02–0,03 por presupuesto**. El costo real queda registrado en cada presupuesto (`ai_cost_usd`) cuando se usa la API; crece con el tamaño del catálogo.

## Cómo agregar un rubro nuevo desde la UI (sin programar)

1. **Catálogo → Rubros → Nuevo rubro**: código (`pisos`), nombre, orden en el cronograma (`sequence`), personas por cuadrilla y constantes en JSON (por ejemplo `{"alto_default": 2.6}`).
2. **Catálogo → Materiales / Mano de obra**: cargá cada material con su unidad de consumo y presentación (por ejemplo, caja de 1,44 m²) y cada tarea con sus horas por unidad. Podés cargar el precio inicial ahí mismo.
3. **Catálogo → Partidas tipo → Nueva partida**: definí los parámetros (número, entero, sí/no u opciones, con default, mínimo, máximo o fórmula derivada), la fórmula de cantidad y las **palabras clave** (sirven para el intérprete; con prefijo `+` son requisitos, por ejemplo `+pint|latex`).
4. Guardá y agregá las **reglas de consumo**: fórmula (con validación en vivo), condición opcional, desperdicio y plantilla de explicación.
5. Usá el **probador** para verificar el cálculo con parámetros de ejemplo.

Las fórmulas solo pueden usar números, los parámetros, las constantes del rubro, `quantity`, operadores (`+ - * / % **`, comparaciones, `and/or/not`, `? :`) y las funciones `ceil`, `floor`, `round`, `max`, `min`. Nunca se ejecuta código (no hay `eval()`).

También se puede cargar un rubro como archivo JSON en `backend/database/data/catalog/` e instalarlo con `php artisan catalog:install <rubro> --company=<slug>` (ver *Etapa 9*).

## Etapa 9 — Rubro Pisos sin tocar código (resultado)

El rubro **Pisos y revestimientos cerámicos** (SPEC §8.5) se agregó **solo con datos**: el archivo [backend/database/data/catalog/20-pisos.json](backend/database/data/catalog/20-pisos.json) define el rubro (sequence 20), los materiales (caja de 1,44 m², adhesivo en bolsa de 30 kg, pastina, zócalo), las tareas y las partidas `pisos.ceramico` y `pisos.zocalo` con sus reglas. **No se modificó ningún archivo PHP ni TypeScript** para que funcione: el motor, el intérprete sin IA, el probador, el cronograma y el PDF lo toman como cualquier otro rubro. Lo mismo se puede cargar a mano desde la UI de Catálogo.

Es opcional (`"optional": true`): no se instala al registrar una empresa. Para instalarlo:

```bash
cd backend
php artisan catalog:install pisos --company=reformas-del-sur
```

Verificación (test `FloorsTradeWithoutCodeTest`): el pedido *"Colocar porcellanato en piso de 30 m2 con zócalo de 22 ml"* se interpreta sin IA y da 23 cajas (30 ÷ 1,44 + 10 % = 22,92), 5 bolsas de adhesivo, 2 de pastina, 24 m de zócalo, 18,3 h de mano de obra (2 días), total **$ 1.749.962,50** con los precios de ejemplo; y en un presupuesto combinado el cronograma ordena Durlock → Pisos → Pintura.

Único ajuste necesario fuera de los datos: ninguno. (El comando `catalog:install` es genérico y se agregó en la etapa 8.)

## Decisiones (diferencias con la SPEC)

- **Laravel 9 en lugar de la última estable:** el PHP de XAMPP es 8.0.15 y Laravel 10+ requiere PHP 8.1. Conviene actualizar PHP (XAMPP 8.2) en el futuro; el código evita sintaxis de PHP 8.1 (`readonly`, enums).
- **Angular 17 en lugar de la última estable:** Node 20.11.0 no cumple el mínimo de Angular 18+ (20.11.1). Se usan componentes standalone, signals y control flow (`@if`/`@for`).
- **Evaluación de fórmulas:** `symfony/expression-language` se usa solo para **parsear** la expresión a un árbol; el árbol se evalúa con `brick/math` (aritmética decimal exacta) y una lista cerrada de nodos y funciones. Así no hay `float` en los cálculos ni ejecución de código. Los literales de las fórmulas pasan por el lexer de Symfony (se convierten con 14 dígitos significativos).
- **Tornillos por caja:** T1 en caja × 100 y T2 en caja × 1000 (SPEC §8.2 deja la elección al agente). Placas, perfiles y rollos de lana se cuentan por unidad (la fórmula ya devuelve unidades).
- **Override de materiales:** se edita la cantidad de **presentaciones** (latas, placas…) y/o el precio; en mano de obra y otros, la cantidad.
- **Precios con IVA incluido** (`prices_include_iva`): los precios cargados se dividen por (1 + IVA) antes de aplicar margen e IVA del presupuesto (testeado).
- **Solo se editan borradores.** Para modificar un presupuesto enviado se crea una nueva versión (mismo número, versión siguiente).
- **Tasa de aceptación del mes** = aceptados ÷ (aceptados + rechazados) decididos en el mes.
- **PDF detallado:** muestra materiales y mano de obra **con cantidades, sin precios unitarios** (para no exponer costos internos). El importe de cada partida incluye el margen prorrateado; la última partida absorbe el redondeo para que la suma dé exactamente el neto.
- **Intérprete sin IA genérico:** no tiene reglas por rubro; usa las palabras clave de cada partida (`+a|b` = requisito), la definición de parámetros y dos pistas opcionales por parámetro: `covered_area_factor` (por ejemplo `factor_paredes` para pasar de superficie cubierta a paredes) y `silent_default` (no listar el default como supuesto, por ejemplo el rendimiento).
- **Costo de IA con el intérprete sin IA:** queda vacío (no hay tokens).
- **Supuestos por default:** los parámetros sí/no sin informar (por ejemplo, "sin enduido") no se listan como supuesto para no llenar la lista de ruido.
- **Vencimiento automático:** `quotes:expire` corre cada hora con el scheduler.

## Pendientes

- Medir el costo real de IA por presupuesto con una API key (ver estimación arriba).
- Lectura de PDFs escaneados (OCR) y de planos: fuera del alcance del MVP.
- Ordenar partidas por arrastre en el editor; búsqueda de partidas en el diálogo "Agregar partida".
- Envío de mails real (SMTP) y plantilla de mail personalizable por empresa.
- Actualizar a PHP 8.2+ / Laravel 11 y Node 20.19+ / Angular 19+ cuando se actualice el entorno.
- Revisión profesional de todas las fórmulas y precios de ejemplo.
