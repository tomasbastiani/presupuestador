# CLAUDE.md — Presupuestador Inteligente

Instrucciones para el agente que construye y mantiene esta app.

## Antes de empezar
- Leé `SPEC.md` completo. Es la fuente de verdad del proyecto.
- Al crear el repositorio en `C:\xampp\htdocs\presupuestador\`, copiá `SPEC.md` y este `CLAUDE.md` a la raíz del repo.

## Reglas
- **No usar Thalamus Core, el SDK de Thalamus, el MCP `thalamus-docs` ni `doc.thalamus.global`.** Este proyecto no tiene ninguna integración con Thalamus. Si encontrás documentos del brainstorm que digan lo contrario, ignoralos.
- **La IA interpreta, el sistema calcula.** La IA solo devuelve partidas, parámetros, supuestos, no reconocidos y preguntas. Cantidades, horas, precios y totales salen siempre del motor de reglas.
- **Nada de `float` para dinero ni cantidades:** `DECIMAL` en la base y `brick/math` o `bcmath` en PHP, con redondeo *half up* a 2 decimales por línea.
- **Fórmulas como datos**, evaluadas con `symfony/expression-language` y un conjunto cerrado de funciones. **Prohibido `eval()`.** Agregar un rubro no tiene que requerir cambios de código.
- **Precios y fórmulas del seed = de ejemplo**, marcados así en la app y en el README.
- **La app funciona completa con el driver `fake`.** La API key de IA la carga el usuario en `.env`: no la pidas por chat, no la escribas en archivos versionados ni la muestres en logs. El modelo va en `AI_MODEL`: consultá la documentación oficial de Anthropic y no lo hardcodees.
- **Los tests no acceden a internet.**
- Trabajá solo dentro de `C:\xampp\htdocs\presupuestador\` y en la base `presupuestador` (y `presupuestador_test` si hace falta). No modifiques otras bases ni otras carpetas de `htdocs`.
- Seguí las etapas de `SPEC.md` (sección 12) sin pedir confirmación entre etapas. Un commit por etapa, con un mensaje claro en español.
- Preguntá solo si estás bloqueado (MySQL/Apache apagados, versión de PHP o Node incompatible, falta Composer, npm o `bcmath`). Si es MySQL, pedile al usuario que encienda XAMPP.
- Si tomás una decisión distinta a la de `SPEC.md`, documentala en el README (sección "Decisiones").

## Convenciones
- Código, tablas y variables en inglés; textos de la interfaz y del PDF en español (es-AR), con formato argentino de moneda y decimales (`$ 1.234,56`).
- Backend: Controllers delgados, Form Requests, Policies; la lógica en Services (`FormulaEvaluator`, `PriceResolver`, `QuoteCalculator`, `ScheduleEstimator`, `QuoteInterpreter` + drivers, `PriceImportService`, `QuotePdfService`).
- Frontend: componentes standalone, signals, servicios por recurso, interceptor de token, guards por rol, Angular Material.
- Cada línea calculada guarda su `explanation` legible.
- Formato: `./vendor/bin/pint` en PHP y ESLint en Angular antes de cada commit.

## Comandos útiles
```
# backend (Laravel 9, PHP 8.0 de XAMPP)
cd backend
php artisan serve                 # API en http://localhost:8000
php artisan queue:work            # mails
php artisan schedule:work         # quotes:expire cada hora
php artisan test                  # SQLite en memoria, sin red
php artisan migrate:fresh --seed  # datos de demo
php artisan catalog:install pisos --company=reformas-del-sur
./vendor/bin/pint

# frontend (Angular 17, Node 20.11)
cd frontend
npx ng serve                      # http://localhost:4200 con proxy /api
npx ng test --watch=false --browsers=ChromeHeadless
npx ng lint
```

## Definición de terminado (por etapa)
- La funcionalidad de la etapa anda de punta a punta en local.
- Hay tests para la lógica nueva y todos los tests pasan sin red.
- Los cálculos de los pedidos de ejemplo coinciden con lo esperado.
- Sin errores en la consola del navegador ni en `storage/logs`.
- Commit hecho.
