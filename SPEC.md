# Presupuestador Inteligente — Especificación para construir el MVP

> **Para el agente que construye la app.** Este documento es la fuente de verdad. Leelo completo antes de empezar.
> Contexto de producto (opcional): `../fichas/01-presupuestador-inteligente.md` y `../fichas/00-plataforma-base-propia.md`.

---

## 0. Reglas que no se negocian

1. **No se usa Thalamus Core, el SDK de Thalamus ni ningún servicio de Thalamus.** No hay integraciones con ellos, ni MCP `thalamus-docs`, ni `doc.thalamus.global`. Si algún documento del brainstorm (`contexto-brainstorm-thalamus.md`, `arquitectura-final-*.md`, `profundizacion-*.md`) dice lo contrario, **no aplica**: no lo uses como guía. Todo se desarrolla nativamente con el stack de este documento.
2. **La IA interpreta, el sistema calcula.** La IA solo convierte el pedido del cliente en partidas (tipo de trabajo + medidas y parámetros) y en una lista de supuestos. **Nunca** calcula cantidades de materiales, horas, precios, márgenes ni totales: todo eso lo hace el motor de reglas determinista.
3. **Todo número del presupuesto tiene que ser explicable.** Cada línea guarda la regla que la generó y una explicación legible ("65 m² × 2 manos ÷ 10 m²/L = 13 L → 1 lata de 20 L").
4. **Dinero con precisión decimal.** Nada de `float` para montos ni cantidades: usar `DECIMAL` en la base y aritmética decimal en PHP (`brick/math` o `bcmath`), con redondeo *half up* a 2 decimales en cada línea.
5. **Las fórmulas son datos, no código.** Rubros, materiales, tareas, partidas y reglas de consumo se cargan en la base y se editan desde la app. **Agregar un rubro nuevo no tiene que requerir programar** (la etapa 9 lo comprueba).
6. **Las fórmulas se evalúan de forma segura** con `symfony/expression-language` o equivalente. **Prohibido `eval()`** y cualquier ejecución de código arbitrario.
7. **Los precios y fórmulas del seed son DE EJEMPLO.** Tienen que verse marcados así en la app ("Precios de ejemplo — actualizar antes de usar"), y el README tiene que avisar que un profesional del rubro debe revisar las fórmulas.
8. **La app funciona completa sin IA.** Sin API key, se usa un driver `fake` basado en reglas simples, y además se puede armar cualquier presupuesto a mano.
9. **Los tests no acceden a internet** (driver de IA simulado y `Http::fake()`).
10. **Trabajá en el entorno local** (XAMPP en Windows) y en la carpeta de la sección 2. No toques nada fuera de ella, salvo crear la base nueva.
11. **Construí la app completa siguiendo las etapas de la sección 12** sin pedir confirmación entre etapas, con un commit de git por etapa. Pará y preguntá solo si estás bloqueado.
12. No hardcodees márgenes, IVA, rendimientos, desperdicios, vigencias, umbrales ni el modelo de IA: van en configuración, `.env` o la base.

## 1. Qué es la app

Una herramienta para **pintores, durlockeros, empresas de reformas y pequeños contratistas**. El usuario escribe el pedido del cliente o sube el PDF con el pedido. Por ejemplo:

> "Pintar un departamento de 3 ambientes de 65 m², paredes y cielorrasos, látex interior blanco, 2 manos. Además, un tabique de Durlock de 4 m de largo por 2,60 de alto con lana de vidrio."

En segundos obtiene un **presupuesto editable**:
- partidas con sus medidas;
- materiales con cantidades redondeadas a la presentación comercial (latas, placas, perfiles);
- mano de obra con horas y costo;
- margen, IVA y total;
- cronograma estimado en días;
- **lista de supuestos** ("asumí 2,60 m de alto", "asumí paredes = 2,5 × superficie cubierta");
- PDF con su marca, listo para mandar.

El usuario revisa, corrige y envía. La firma sigue siendo de una persona.

**Rubros del MVP:** **Pintura** y **Construcción en seco (Durlock)**. **Pisos y revestimientos cerámicos** se agrega en la etapa opcional 9, sin tocar código.

## 2. Entorno y estructura

| Ítem | Valor |
|---|---|
| Sistema | Windows + XAMPP (Apache + MySQL/MariaDB). El usuario enciende XAMPP si hace falta. |
| Carpeta raíz | `C:\xampp\htdocs\presupuestador\` (si XAMPP está en otra ruta, usá su `htdocs`) |
| Backend | `presupuestador\backend\` (Laravel) |
| Frontend | `presupuestador\frontend\` (Angular) |
| Base de datos | **Nueva**: `presupuestador`, `utf8mb4` / `utf8mb4_unicode_ci`. Usuario por defecto de XAMPP (`root`, sin contraseña) salvo indicación. Sin tocar otras bases. |
| Base de tests | SQLite en memoria si `pdo_sqlite` está habilitado; si no, `presupuestador_test` en MySQL. |
| Archivos | `storage/app/quotes/{quote_id}/` (PDF del pedido y PDF generado) y `storage/app/branding/` |
| Git | Repositorio en la raíz con `.gitignore` adecuado. |

**Cómo se ejecuta en local:**
- API: `php artisan serve` → `http://localhost:8000` (o Apache desde `backend/public`; elegí la opción más simple y documentala).
- Frontend: `ng serve` → `http://localhost:4200`, con proxy `/api`.
- Cola: driver `database`; `php artisan queue:work`.
- Scheduler: `php artisan schedule:work`.
- Mail: `MAIL_MAILER=log` en local.

### Versiones
- **Laravel:** la última estable. **Verificá `php -v` antes de instalar**: si el PHP de XAMPP no alcanza, usá la última versión de Laravel compatible y anotalo en el README (o avisá si conviene actualizar PHP).
- **Angular:** la última estable compatible con el Node instalado.
- Verificá Composer, npm y la extensión `bcmath` (o usá `brick/math`).

## 3. Stack y decisiones técnicas

| Tema | Decisión |
|---|---|
| API | Laravel, REST JSON bajo `/api/v1` |
| Autenticación | Laravel Sanctum con tokens Bearer |
| Multi-empresa | Una sola base; `company_id` en todas las tablas de negocio + **global scope**; aislamiento con test |
| Fórmulas | `symfony/expression-language` con un conjunto cerrado de funciones: `ceil`, `floor`, `round`, `max`, `min`. Las variables son los parámetros de la partida y las constantes del rubro. |
| Aritmética | `brick/math` (`BigDecimal`) o `bcmath`, con `DECIMAL(14,4)` para cantidades y `DECIMAL(14,2)` para montos |
| Lectura de PDF | Extracción de texto de PDFs con texto (por ejemplo `smalot/pdfparser`). Los PDFs escaneados sin texto quedan fuera del MVP: se muestra un aviso. |
| IA | Interfaz `QuoteInterpreter` con drivers `fake` y `anthropic` (sección 7) |
| PDF del presupuesto | `barryvdh/laravel-dompdf` (sin depender de Chromium). Si el diseño lo exige, se puede cambiar documentándolo. |
| Frontend | Angular con componentes standalone, signals, **Angular Material**, español (es-AR), responsive |
| Formatos | Moneda ARS con formato `$ 1.234.567,89`; decimales con coma en la UI; el parser acepta tanto `2,60` como `2.60` |
| Zona horaria | `America/Argentina/Buenos_Aires` |
| Tests | PHPUnit o Pest (feature + unit); tests mínimos de servicios en Angular |
| Calidad | Pint y ESLint; código en inglés, UI en español |

## 4. Roles

| Rol | Qué puede hacer |
|---|---|
| `owner` | Todo en su empresa: datos y marca, márgenes e IVA, usuarios, catálogo (rubros, materiales, tareas, partidas, reglas), precios, presupuestos y dashboard |
| `estimator` (presupuestista) | Clientes y presupuestos (crear, editar, enviar); ver el catálogo y los precios; **no** edita reglas, precios ni configuración |

## 5. Modelo de datos

Todas las tablas tienen `id`, `created_at` y `updated_at`, con foreign keys indexadas.

### 5.1 Empresa, usuarios y clientes
**companies**
- `name`, `slug`, `cuit` (nullable), `address`, `phone`, `email`, `logo_path`, `primary_color` (por defecto `#B45309`)
- `currency` (`ARS`)
- `default_margin_pct` (por defecto **30**): **margen sobre el costo** (markup)
- `iva_pct` (por defecto **21**); `prices_include_iva` (bool, por defecto `false`: los precios cargados son netos)
- `quote_validity_days` (por defecto **7**, por la inflación)
- `stale_price_days` (por defecto **30**): un precio con más días que esto se considera desactualizado
- `work_hours_per_day` (por defecto **8**)
- `quote_number_prefix` (por defecto `P`)
- `payment_terms_text` y `general_conditions_text` (textos editables para el PDF)

**users**: `company_id`, `name`, `email` (único), `password`, `role` (`owner` | `estimator`), `is_active`

**customers**: `company_id`, `name`, `email`, `phone`, `address`, `cuit` (nullables), `notes`

### 5.2 Catálogo
**trades** (rubros): `company_id`, `code` (por ejemplo `pintura`, `durlock`, `pisos`), `name`, `sequence` (orden en el cronograma), `default_crew_size` (personas, por defecto 2), `constants` (JSON con constantes del rubro, por ejemplo `{"alto_default": 2.60}`), `is_active`

**materials**: `company_id`, `trade_id` (nullable: compartido), `code`, `name`, `unit` (unidad de consumo: `L`, `kg`, `m2`, `ml`, `u`), `pack_size` (por ejemplo 20 para una lata de 20 L; 1 si se vende suelto), `pack_label` (por ejemplo "lata 20 L", "placa 1,20 × 2,40", "perfil 2,60 m"), `is_active`

**labor_tasks** (tareas de mano de obra): `company_id`, `trade_id`, `code`, `name`, `unit` (`m2`, `ml`, `u`), `hours_per_unit` (productividad), `is_active`

**prices** (con vigencia; nunca se pisan, siempre se agrega una fila nueva)
- `company_id`, `priceable_type` (`material` | `labor_task`), `priceable_id`
- `price` (por **pack** para materiales y por **unidad** para mano de obra), `valid_from` (fecha)
- `source` (`seed_example` | `manual` | `import` | `bulk_adjust`), `import_id` (nullable), `created_by`
- **Precio vigente** = el de mayor `valid_from` que sea ≤ la fecha de precios del presupuesto.

**work_items** (partidas tipo)
- `company_id`, `trade_id`, `code` (por ejemplo `pintura.latex_interior_paredes`), `name`
- `description_template` (texto para el PDF, con variables, por ejemplo "Pintura látex interior en paredes, {manos} manos, {area} m²")
- `measure_unit` (`m2`, `ml`, `u`)
- `quantity_formula` (por ejemplo `area` o `largo * alto`)
- `parameters` (JSON con la definición de parámetros, ver 5.3)
- `keywords` (JSON: sinónimos que ayudan a la IA y al driver `fake`, por ejemplo `["pintar","pintura","látex","paredes"]`)
- `is_active`

**consumption_rules** (reglas de consumo de cada partida)
- `work_item_id`, `kind` (`material` | `labor`), `material_id` o `labor_task_id`
- `formula` (expresión que devuelve la cantidad en la unidad de consumo)
- `waste_pct` (desperdicio, por ejemplo 10)
- `condition` (expresión booleana opcional, por ejemplo `aislacion == true`)
- `explanation_template` (por ejemplo "{area} m² × {manos} manos ÷ {rendimiento} m²/L")
- `sort_order`

### 5.3 Definición de parámetros (`work_items.parameters`)
Lista de objetos:
```json
{ "name": "manos", "label": "Cantidad de manos", "type": "number|integer|boolean|select",
  "unit": "u", "default": 2, "required": true, "min": 1, "max": 5,
  "options": null, "derived": null }
```
- Los parámetros pueden ser `derived`, con una fórmula a partir de otros (por ejemplo `area = largo * alto`). Se calculan antes de las reglas.
- Validar tipos, mínimos y máximos al guardar una partida en un presupuesto.

### 5.4 Presupuestos
**quotes**
- `company_id`, `customer_id` (nullable mientras es borrador), `number` (secuencial por empresa y año: `P-2026-0001`), `title`
- `status`: `draft` | `sent` | `accepted` | `rejected` | `expired`
- `version` (int), `parent_quote_id` (nullable, para versiones renegociadas)
- `source_text` (text, nullable), `source_pdf_path` (nullable)
- `price_date` (fecha de precios usada)
- `valid_until`
- `margin_pct`, `iva_pct` (copiados de la empresa, editables por presupuesto)
- Totales guardados: `subtotal_materials`, `subtotal_labor`, `subtotal_other`, `cost_total`, `margin_amount`, `net_total`, `iva_amount`, `total`
- `labor_hours_total`, `estimated_days`
- `pdf_detail_level` (`summary` | `detailed`), `technical_notes` (text)
- `created_by`, `assigned_user_id`, `sent_at`, `decided_at`
- `ai_driver`, `ai_tokens_in`, `ai_tokens_out` (nullables)

**quote_items** (partidas del presupuesto): `quote_id`, `work_item_id` (nullable para partidas manuales), `description`, `parameters` (JSON con los valores), `quantity`, `unit`, `sort_order`, `notes`

**quote_lines** (líneas calculadas)
- `quote_item_id`, `kind` (`material` | `labor` | `other`), `consumption_rule_id` (nullable), `material_id` o `labor_task_id` (nullables)
- `description`, `unit`
- `quantity_raw` (antes del desperdicio), `waste_pct`, `quantity` (con desperdicio), `packs` (redondeado hacia arriba a la presentación; null para mano de obra), `hours` (solo mano de obra)
- `unit_price`, `price_valid_from`, `price_is_stale` (bool), `subtotal`
- `explanation` (texto ya renderizado)
- `is_override` (bool), `override_reason` (nullable): si el usuario cambió la cantidad o el precio a mano, **el recálculo no la pisa**

**quote_assumptions** (supuestos)
- `quote_id`, `quote_item_id` (nullable), `parameter` (nullable), `value` (nullable), `text`
- `source` (`ai` | `rule` | `user`), `status` (`suggested` | `confirmed` | `corrected`), `confidence` (0–1, nullable)
- `show_in_pdf` (bool, por defecto `true`)

**quote_unrecognized** (lo que la IA no pudo mapear): `quote_id`, `text`, `reason`, `resolved` (bool)

**quote_questions** (información faltante que conviene preguntarle al cliente): `quote_id`, `text`, `resolved` (bool)

**quote_status_history**: `quote_id`, `user_id`, `from_status`, `to_status`
**quote_notes**: `quote_id`, `user_id`, `body`

### 5.5 Precios masivos y métricas
**price_imports**: `company_id`, `user_id`, `file_path`, `status` (`preview` | `applied` | `rolled_back` | `failed`), `valid_from`, `rows_total`, `rows_ok`, `rows_error`, `errors` (JSON)

**usage_events**: `company_id`, `user_id`, `type` (`QUOTE_CREATED`, `QUOTE_INTERPRETED`, `QUOTE_SENT`, `QUOTE_ACCEPTED`, `PRICES_UPDATED`), `payload` (JSON)

Además, las tablas estándar de Laravel: `personal_access_tokens`, `jobs`, `failed_jobs` y `cache`.

## 6. Motor de cálculo (determinista)

`QuoteCalculator::recalculate(Quote $quote)`:

1. Para cada `quote_item` con `work_item_id`:
   1. Completar los parámetros faltantes con sus `default`; calcular los `derived`; validar.
   2. `quantity = evaluate(work_item.quantity_formula, params + trade.constants)`.
   3. Para cada `consumption_rule` (si su `condition` se cumple):
      - `quantity_raw = evaluate(rule.formula, params + constants + {quantity})`
      - `quantity = quantity_raw × (1 + waste_pct/100)`
      - Material: `packs = ceil(quantity / pack_size)`; `subtotal = packs × precio_vigente_del_pack`.
      - Mano de obra: `hours = quantity × hours_per_unit`; `subtotal = quantity × precio_vigente_por_unidad`.
      - `explanation` renderizada con los valores reales.
      - Si existe una línea con `is_override = true` para esa misma regla, **se conserva** y se marca "editada manualmente".
   4. Si no hay precio vigente, la línea queda con precio 0 y una alerta "Sin precio cargado". El presupuesto no se puede enviar con alertas de este tipo.
2. Las partidas manuales y las líneas `other` (flete, volquete, viáticos) se suman tal como están.
3. Totales:
   - `cost_total = materials + labor + other`
   - `margin_amount = cost_total × margin_pct/100`
   - `net_total = cost_total + margin_amount`
   - `iva_amount = net_total × iva_pct/100` (si `prices_include_iva`, documentá y testeá el criterio)
   - `total = net_total + iva_amount`
4. Cronograma: por rubro, `días = ceil(horas_del_rubro / (crew_size × work_hours_per_day))`. Los rubros se ordenan por `trade.sequence` y se ejecutan en secuencia. `estimated_days` es la suma. Se muestra como lista: "Durlock: días 1–3 · Pintura: días 4–9".
5. `price_is_stale = (price_date − price_valid_from) > stale_price_days`. Se muestra una alerta no bloqueante.
6. El recálculo es **idempotente**: dos ejecuciones seguidas dan exactamente el mismo resultado.

**Fecha de precios:** por defecto, hoy. El usuario puede elegir otra (por ejemplo, para reproducir un presupuesto viejo) y "Actualizar a precios de hoy".

## 7. Interpretación con IA (`QuoteInterpreter`)

**Entrada:** el texto del pedido (escrito o extraído del PDF) más el **catálogo activo** de la empresa: partidas con `code`, nombre, `parameters` (con tipos, unidades y defaults), `keywords` y constantes del rubro.

**Salida (JSON validado contra un esquema):**
```json
{
  "items": [
    { "work_item_code": "pintura.latex_interior_paredes",
      "description": "Paredes del departamento",
      "parameters": { "area": 162.5, "manos": 2 },
      "confidence": 0.8,
      "assumptions": [
        { "parameter": "area", "value": 162.5,
          "text": "Asumí paredes = 2,5 × 65 m² de superficie cubierta (no se informó la medida de paredes)" }
      ] }
  ],
  "unrecognized": [ { "text": "tratar la humedad de algunas paredes", "reason": "No hay partida de tratamiento de humedad en el catálogo" } ],
  "questions": [ "¿Las paredes con humedad necesitan tratamiento previo?" ]
}
```

**Reglas:**
- `work_item_code` tiene que existir y estar activo. Si no, el ítem pasa a `unrecognized`.
- Los parámetros se validan con la definición de la partida. Los inválidos se descartan y se usan los defaults, generando un supuesto `rule` ("Se usó el valor por defecto: 2 manos").
- La IA **no** puede incluir precios, cantidades de material, horas ni totales. Si los incluye, se ignoran.
- Si el JSON no valida: un reintento; si vuelve a fallar, se usa el driver `fake` y se registra el error.
- Después de interpretar, se ejecuta el motor de cálculo. Los supuestos de la IA quedan en estado `suggested` hasta que el usuario los confirme o corrija.

**Drivers:**
- **`fake`** (por defecto si no hay `ANTHROPIC_API_KEY`): parser por reglas y palabras clave.
  - Detecta el rubro y la partida por `keywords`.
  - Detecta medidas: `NN m2`, `NN m²`, `A x B`, `A por B`, con decimal en coma o en punto.
  - Detecta "N manos", "ambas caras", "con lana de vidrio" o "con aislación".
  - Aplica los supuestos estándar de la sección 8.3.
  - Tiene que resolver bien los **pedidos de ejemplo de la sección 8.4** (son los tests).
- **`anthropic`**: API de Claude por HTTP con el cliente de Laravel. Variables: `ANTHROPIC_API_KEY` y `AI_MODEL`. **El ID del modelo va en `.env`: consultá la documentación oficial de Anthropic para elegir uno vigente y no lo hardcodees.** La API key la carga el usuario en `.env`: no la pidas por chat ni la escribas en archivos versionados. Registrar tokens y costo estimado (precios por millón de tokens en configuración).

## 8. Seed del catálogo (VALORES DE EJEMPLO, editables)

> Todos estos valores son **de ejemplo** para que la demo funcione. Tienen que mostrarse como tales en la app, y un profesional del rubro debe revisarlos antes del uso real. Los precios se cargan con `source = seed_example` y montos en ARS plausibles elegidos por el agente.

### 8.1 Rubro Pintura (`pintura`, sequence 30, crew 2)
Materiales: látex interior (lata 20 L), látex para cielorrasos (lata 20 L), fijador sellador (lata 20 L), enduido plástico interior (balde 25 kg), lija al agua (u), cinta de papel (rollo).
Tareas de mano de obra: preparación de superficies (m², 0,15 h/m²), pintura de paredes por mano (m², 0,08 h/m²), pintura de cielorraso por mano (m², 0,11 h/m²).

| Partida | Parámetros | Reglas (fórmula de consumo) |
|---|---|---|
| `pintura.latex_interior_paredes` | `area` (m², requerido), `manos` (2), `rendimiento` (10 m²/L por mano), `enduido` (bool, false), `fijador` (bool, true) | látex = `area * manos / rendimiento` (desperdicio 5 %) · fijador = `area / 12` si `fijador` · enduido = `area * 0.5` si `enduido` · lijas = `ceil(area / 15)` · cinta = `ceil(area / 40)` · MO preparación = `area` · MO pintura = `area * manos` |
| `pintura.latex_cielorraso` | `area`, `manos` (2), `rendimiento` (9) | látex cielorraso = `area * manos / rendimiento` (5 %) · fijador = `area / 12` · MO preparación = `area` · MO cielorraso = `area * manos` |

### 8.2 Rubro Durlock / construcción en seco (`durlock`, sequence 10, crew 2)
Materiales: placa estándar 12,5 mm 1,20 × 2,40 (u), montante 70 mm × 2,60 m (u), solera 70 mm × 2,60 m (u), solera perimetral / perfil omega para cielorraso (u), tornillo T1 (u), tornillo T2 (u), masilla lista para usar (balde 32 kg), cinta de papel microperforada (rollo 75 m), lana de vidrio 50 mm (rollo de 18 m²).
Tareas de mano de obra: estructura y emplacado de tabique (m², 0,45 h/m²), tomado de juntas y masillado (m², 0,20 h/m²), cielorraso armado y emplacado (m², 0,60 h/m²).

| Partida | Parámetros | Reglas |
|---|---|---|
| `durlock.tabique_70` | `largo` (m, requerido), `alto` (m, por defecto `alto_default` = 2,60), `caras` (select 1/2, por defecto 2), `aislacion` (bool, false), `area` (derived = `largo * alto`) | placas = `area * caras / 2.88` (10 %) · montantes = `ceil(largo / 0.40) + 1` · soleras = `ceil(largo * 2 / 2.60)` · T1 = `(ceil(largo / 0.40) + 1) * 4` · T2 = `area * caras * 25` · masilla (kg) = `area * caras * 0.9` · cinta (ml) = `area * caras * 1.6` · lana = `area / 18` si `aislacion` · MO estructura = `area` · MO masillado = `area * caras` |
| `durlock.cielorraso` | `largo`, `ancho`, `area` (derived = `largo * ancho`) | placas = `area / 2.88` (10 %) · perfiles = `ceil(area * 1.2)` · T1 = `area * 10` · T2 = `area * 25` · masilla = `area * 0.9` · cinta = `area * 1.6` · MO cielorraso = `area` · MO masillado = `area` |

Las presentaciones (pack) convierten: masilla kg → baldes de 32 kg; cinta ml → rollos de 75 m; tornillos → cajas si el agente lo prefiere (documentar).

### 8.3 Supuestos estándar (los usan los dos drivers)
- Alto de paredes no informado → `alto_default` (2,60 m).
- Solo se informa la superficie cubierta y se pide "paredes" → `paredes = 2,5 × superficie cubierta` (constante editable `factor_paredes`).
- Cielorraso sin medida pero con superficie cubierta → `cielorraso = superficie cubierta`.
- "Ambas caras" o sin aclarar en un tabique → 2 caras.
- Cantidad de manos no informada → 2.
- Todo supuesto queda registrado con su texto.

### 8.4 Pedidos de ejemplo (demo y tests del driver `fake`)
1. "Pintar departamento de 3 ambientes, 65 m² cubiertos, paredes y cielorrasos, látex interior blanco, 2 manos. Algunas paredes tienen humedad."
   → paredes `area = 162,5` (supuesto 2,5 ×), cielorraso `area = 65`, `manos = 2`; "humedad" va a `unrecognized` y genera una pregunta.
2. "Tabique de durlock de 4 m de largo por 2,60 de alto, ambas caras, con lana de vidrio."
   → `durlock.tabique_70` con `largo = 4`, `alto = 2,6`, `caras = 2`, `aislacion = true`.
3. "Cielorraso de durlock en living de 5 x 4 y pintarlo con 2 manos."
   → `durlock.cielorraso` (5 × 4) + `pintura.latex_cielorraso` (`area = 20`).
4. "Pintar paredes de una oficina de 40 m2 con enduido completo."
   → paredes `area = 40` (se aclara "paredes de 40 m2": no aplicar el factor), `enduido = true`, `manos = 2` (supuesto).

### 8.5 Rubro Pisos (etapa 9, opcional, **sin tocar código**)
Rubro `pisos` (sequence 20): porcellanato o cerámico (caja de 1,44 m²), adhesivo (bolsa 30 kg), pastina (kg), zócalo (ml). Partidas `pisos.ceramico` (`area`; reglas: cajas = `area / 1.44` con 10 % de desperdicio, adhesivo = `area * 5` kg, pastina = `area * 0.3`, MO colocación) y `pisos.zocalo` (`perimetro`). Se carga **por seed o por la UI**. Si hace falta modificar código PHP o TypeScript para que funcione, revisá el diseño del motor y documentalo.

## 9. API (`/api/v1`)

JSON; errores de validación en el formato 422 de Laravel; listados paginados (máximo 100 por página).

### Autenticación
`POST /auth/register` (crea empresa + owner + copia del catálogo de ejemplo) · `POST /auth/login` · `POST /auth/logout` · `GET /auth/me`

### Configuración (`owner`)
- `GET/PUT /company` (incluye logo, márgenes, IVA, vigencias y textos)
- `CRUD /users`

### Catálogo (lectura: todos; escritura: `owner`)
- `CRUD /trades`, `/materials`, `/labor-tasks`, `/work-items`
- `CRUD /work-items/{id}/rules`
- `POST /work-items/{id}/test` → body con parámetros; devuelve el cálculo simulado (para probar fórmulas desde el editor)
- `POST /formulas/validate` → valida la sintaxis y las variables de una expresión

### Precios (`owner`)
- `GET /prices?type=&trade_id=&stale=1` (precio vigente + historial)
- `POST /prices` (precio nuevo con `valid_from`)
- `POST /prices/bulk-adjust` → `{percent, trade_id?, priceable_type?, valid_from}` crea precios nuevos ajustados
- `POST /price-imports` (sube un CSV y devuelve la vista previa con errores por fila) · `POST /price-imports/{id}/apply` · `POST /price-imports/{id}/rollback`
- CSV: columnas `tipo` (material/mano_obra), `codigo`, `precio`, con una plantilla descargable en `GET /price-imports/template`

### Clientes
`CRUD /customers`

### Presupuestos
| Método | Ruta | Descripción |
|---|---|---|
| POST | `/quotes/interpret` | Body: `text` o archivo PDF + `customer_id?`. Crea un borrador, interpreta, calcula y devuelve el presupuesto completo |
| POST | `/quotes` | Crea un borrador vacío (armado manual) |
| GET | `/quotes` | Filtros: `status`, `customer_id`, `from`, `to`, `q` |
| GET | `/quotes/{id}` | Presupuesto completo: partidas, líneas, supuestos, no reconocidos, preguntas, alertas, cronograma |
| PUT | `/quotes/{id}` | Título, cliente, margen, IVA, fecha de precios, validez, notas técnicas, nivel de detalle |
| POST/PUT/DELETE | `/quotes/{id}/items[/{itemId}]` | Partidas: alta desde una partida tipo con parámetros, edición de parámetros o baja (recalcula) |
| POST | `/quotes/{id}/items/{itemId}/lines` | Línea manual (`other`) |
| PATCH | `/quote-lines/{id}` | Override de cantidad o precio con motivo; `DELETE` revierte el override |
| PATCH | `/quote-assumptions/{id}` | Confirmar o corregir (si corrige un parámetro, actualiza la partida y recalcula) |
| PATCH | `/quote-unrecognized/{id}`, `/quote-questions/{id}` | Marcar como resuelto |
| POST | `/quotes/{id}/recalculate` | Body opcional `{price_date}` |
| POST | `/quotes/{id}/pdf` · GET `/quotes/{id}/pdf` | Generar y descargar el PDF |
| POST | `/quotes/{id}/send` | Genera el PDF, lo envía por mail al cliente (adjunto) y pasa a `sent`. Bloqueado si hay líneas sin precio |
| PATCH | `/quotes/{id}/status` | `accepted` / `rejected` (con nota opcional) |
| POST | `/quotes/{id}/new-version` | Duplica como versión nueva (`version + 1`, `parent_quote_id`) en borrador |
| POST | `/quotes/{id}/duplicate` | Copia como presupuesto nuevo |
| GET | `/dashboard` | Métricas (10.6) |

## 10. Pantallas (Angular)

### 10.1 Autenticación
Login, registro y logout.

### 10.2 Nuevo presupuesto desde pedido (pantalla principal)
- Área de texto grande "Pegá o escribí el pedido del cliente", **o** subir un PDF. Selector de cliente (o alta rápida).
- Botón "Generar presupuesto" con un indicador de progreso ("Interpretando pedido…", "Calculando…").
- Opción secundaria "Armar a mano".
- Atajos con los pedidos de ejemplo de 8.4, para la demo.

### 10.3 Editor de presupuesto
- **Encabezado:** número, versión, estado, cliente, fecha de precios, validez, margen, IVA y acciones (Recalcular, Actualizar a precios de hoy, PDF, Enviar, Nueva versión, Duplicar).
- **Panel de supuestos** (destacado, arriba o al costado): cada supuesto con "Confirmar" o "Corregir valor". Los `suggested` se ven en ámbar.
- **No reconocidos y preguntas para el cliente:** lista con "Agregar partida manual" o "Marcar resuelto".
- **Partidas:** tarjetas expandibles. Cada una muestra sus parámetros editables (con recálculo al cambiar) y su tabla de líneas: descripción, cantidad, presentación, precio unitario, subtotal, ícono de explicación (tooltip con `explanation`), alertas (sin precio o precio desactualizado) y edición manual (override con motivo y botón para revertir).
- **Totales** fijos abajo o al costado: materiales, mano de obra, otros, margen, neto, IVA y total.
- **Cronograma** en lista o barras simples por rubro.
- **Notas técnicas** y nivel de detalle del PDF.

### 10.4 Listado de presupuestos y clientes
- Presupuestos: tabla con número, cliente, título, total, estado, fecha y validez (con vencidos destacados), más filtros y búsqueda.
- Clientes: ABM con historial de presupuestos.

### 10.5 Catálogo y precios (`owner`)
- **Rubros, materiales y tareas:** ABM.
- **Partidas tipo:** editor de parámetros (lista editable) y de reglas (fórmula con validación en vivo, condición, desperdicio, plantilla de explicación), más un **probador**: se ingresan parámetros de ejemplo y se ve el cálculo resultante.
- **Precios:** tabla con precio vigente, fecha y marca "desactualizado"; historial por ítem; ajuste masivo por porcentaje (con vista previa); importación CSV con vista previa, errores por fila, aplicar y rollback. Banner "Precios de ejemplo" mientras existan precios `seed_example` vigentes.

### 10.6 Dashboard
- Presupuestos del mes: creados, enviados, aceptados y tasa de aceptación.
- Monto presupuestado vs. aceptado.
- Tiempo promedio desde la creación hasta el envío.
- Partidas más presupuestadas.
- **Precios desactualizados** (cantidad + link).
- Presupuestos por vencer en los próximos 3 días.

### 10.7 Configuración (`owner`)
Datos de la empresa y marca (con vista previa del encabezado del PDF), margen, IVA, validez, días para precio desactualizado, horas por día, textos de condiciones y forma de pago, y usuarios.

## 11. PDF del presupuesto

- A4, con marca (logo, color, datos de contacto), número, versión, fecha, validez y datos del cliente.
- **Nivel `summary`:** partidas con descripción (de `description_template`), cantidad, unidad y precio por partida (materiales + mano de obra + margen prorrateado).
- **Nivel `detailed`:** además, materiales y mano de obra por partida.
- Totales: neto, IVA y total.
- Cronograma estimado en días.
- **"Condiciones y supuestos de este presupuesto":** los supuestos con `show_in_pdf`, más `general_conditions_text`, `payment_terms_text` y la validez ("Precios válidos hasta el {fecha}").
- Notas técnicas.
- Nunca muestra costos internos, margen, explicaciones de fórmulas ni overrides.

## 12. Etapas (un commit al terminar cada una)

1. **Preparación:** verificar PHP, Composer, Node, npm y `bcmath`; estructura, git y base `presupuestador`; instalar Laravel y Angular; API ↔ frontend con proxy.
2. **Base:** migraciones completas, modelos, global scope multi-empresa, Sanctum, registro, login y roles, clientes; seeders de empresas y usuarios demo; tests de autenticación y aislamiento.
3. **Catálogo y precios:** rubros, materiales, tareas, partidas con parámetros y reglas; evaluador seguro de fórmulas; precios con vigencia, ajuste masivo e importación CSV con rollback; seed de pintura y Durlock (sección 8); pantallas del catálogo con probador; tests del evaluador, de precios vigentes y de importación.
4. **Motor de cálculo + editor manual:** `QuoteCalculator` completo (sección 6); crear presupuestos a mano; editor con partidas, líneas, overrides, líneas manuales, totales y cronograma; **tests extensos** con los cálculos de los pedidos de 8.4 verificados número por número.
5. **Interpretación:** `QuoteInterpreter` con drivers `fake` y `anthropic`; texto y PDF; supuestos, no reconocidos y preguntas; pantalla "Nuevo desde pedido"; tests del driver `fake` con los 4 pedidos de ejemplo y de validación o fallback del JSON.
6. **Ciclo comercial y PDF:** estados, historial, notas, versiones, duplicado; PDF resumido y detallado; envío por mail con adjunto (bloqueado si faltan precios); vencimiento automático programado; tests.
7. **Dashboard y alertas:** dashboard; alertas de precios desactualizados y de presupuestos por vencer; tests de métricas.
8. **Cierre:** README; revisión de textos, estados vacíos, errores y formatos argentinos; Pint y ESLint; todos los tests en verde.
9. **(Opcional) Rubro Pisos sin código:** cargar el rubro de 8.5 por seed o UI, presupuestar un piso de 30 m² con zócalo y verificar que funcione sin cambios de código (con test). Documentar el resultado en el README.

## 13. Tests obligatorios (sin red)

- Autenticación, roles y **aislamiento entre empresas** (catálogo, precios, clientes y presupuestos).
- **Evaluador de fórmulas:** operaciones, funciones permitidas, variables faltantes (error claro), rechazo de expresiones peligrosas o con funciones no permitidas, condiciones booleanas.
- **Precio vigente** según `price_date`; historial; ajuste masivo; importación con errores por fila; rollback.
- **Motor:** cada regla del seed con valores conocidos; desperdicio; redondeo a presentación; mano de obra y horas; partidas `derived`; condiciones (`aislacion`, `enduido`); margen, IVA y totales con decimales exactos; cronograma; idempotencia; conservación de overrides al recalcular; línea sin precio → alerta y bloqueo del envío; precio desactualizado → alerta.
- **Driver `fake`:** los 4 pedidos de 8.4 producen exactamente las partidas, parámetros, supuestos, no reconocidos y preguntas esperados.
- **Interpretación:** un código de partida inexistente pasa a no reconocidos; un parámetro inválido se reemplaza por el default con su supuesto; la IA no puede inyectar precios ni cantidades; JSON inválido → reintento → fallback.
- Corregir un supuesto actualiza el parámetro y recalcula.
- Versiones y duplicado no comparten líneas con el original.
- Vencimiento automático pasa a `expired` solo a los `sent` vencidos.
- El PDF `summary` no expone el margen ni los costos internos.

## 14. Datos de demo (seeders)

- Empresa "Reformas del Sur" (ARS, margen 30 %, IVA 21 %, validez 7 días, color `#B45309`), con usuarios (credenciales de prueba, solo para local):
  - `owner@demo.test` / `password`
  - `presupuestista@demo.test` / `password`
- Catálogo de la sección 8 (pintura y Durlock) con **precios de ejemplo**. Algunos con fecha vieja, para que aparezcan alertas de "desactualizado".
- 4 clientes y unos 15 presupuestos en distintos estados (borrador, enviado, aceptado, rechazado, vencido, con una versión 2), incluidos los 4 pedidos de 8.4.
- Una segunda empresa "Pinturas Ejemplo" con datos propios, para probar el aislamiento.

## 15. Entregables

- App funcionando en `C:\xampp\htdocs\presupuestador\`.
- `README.md` con:
  - requisitos y versiones
  - instalación, base y `.env` (incluidos `ANTHROPIC_API_KEY` y `AI_MODEL`)
  - comandos para levantar la API, el frontend, la cola y el scheduler
  - cómo correr los tests
  - usuarios de demo
  - **aviso de que los precios y fórmulas son de ejemplo** y deben revisarse con un profesional del rubro
  - cómo agregar un rubro nuevo desde la UI
  - cómo funciona sin IA y cómo activarla
  - decisiones que difieran de este documento
  - costo aproximado de IA por presupuesto medido
  - pendientes
- Todos los tests en verde.
- Un commit por etapa.

## 16. Fuera de alcance (no construir)

- Lectura de planos (imágenes, CAD) y PDFs escaneados sin texto (OCR).
- Precios automáticos de proveedores (scraping o APIs).
- Portal del cliente, aceptación online o firma electrónica.
- Facturación, cobros, pagos y stock.
- Gestión de obra posterior a la aceptación (avance, certificaciones, compras).
- Integraciones con WhatsApp o CRMs externos.
- Rubros adicionales más allá de pintura, Durlock y (opcional) pisos.
- Cualquier cosa de Thalamus Core o su SDK.
