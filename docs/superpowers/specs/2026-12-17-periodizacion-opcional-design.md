# Periodización opcional — diseño

Fecha: 2026-12-17 · Estado: aprobado (entrega 1)

## 1. Objetivo y principios

Agregar a GymTracker un módulo de **periodización anual, genérica y opcional**.

- Por defecto el módulo está **desactivado**: ninguna pantalla, flujo, endpoint ni registro existente cambia si el usuario no activa un plan.
- Los programas son **plantillas** independientes. Un usuario tiene **0 o 1** plan activo o pausado.
- Las sesiones siguen siendo `Workout` + `WorkoutSet`. Con un plan activo, una sesión puede quedar vinculada (relación nullable) a un día del plan; también se pueden registrar sesiones libres.
- Desactivar o terminar un plan **no borra historial**: solo se pierde el vínculo.
- El plan se puede pausar y retomar desde la semana en que quedó.

Stack: Laravel 11 + Sanctum (MySQL; SQLite en memoria para PHPUnit) y React 18 + Vite + Ant Design + Recharts.

## 2. Entregas

| Entrega | Contenido | Prioridad del pedido |
|---|---|---|
| **1 · Base opcional** (este documento la detalla) | Modelo genérico, plantilla anual cargada, biblioteca + activar, tarjeta "Hoy", pausar / retomar / reiniciar / desactivar / saltar bloque / mover macrociclo, sesión vinculada con RIR y comparación contra objetivo, saltar o cambiar ejercicios, "Por qué este programa" | 1, 2, 9, 3, 6 |
| 2 · Seguimiento | Calendario de 12 semanas (y vista anual), comentarios por sesión y por semana (dolor 0-10, sueño), reglas de autorregulación, aviso de contactos fuera de rango | 4, 7 |
| 3 · Test y recálculo | Test de semana 12, actualización de 1RM, recálculo del macrociclo siguiente, comparación con el test anterior, gráfico de contactos por semana | 5, 8 |

El gráfico de 1RM estimado (Epley) ya existe en `StatsController::progression` y funciona sin plan.

Cada entrega tiene su propio plan de implementación. Las entregas 2 y 3 se diseñarán en detalle cuando toque; aquí solo se fijan los contratos que la entrega 1 debe dejar preparados.

## 3. Decisiones tomadas

| Tema | Decisión |
|---|---|
| Enfoque | **Cálculo en el momento**: la plantilla se guarda como datos y `PlanEngine` (clase pura) calcula la prescripción de cualquier semana. No se materializan las 52 semanas. |
| Objetivo en las series | Al registrar se guarda una copia del objetivo (`target_*`) para que la comparación no cambie si se recalcula el plan. Lo calcula el servidor. |
| Sesiones sin series | `Workout` con `type`: `strength` (por defecto, exige series) o `activity` (exige duración, no exige series). |
| Tiempo | El plan avanza por semanas de entrenamiento que empiezan en lunes; días fijos de la semana. |
| Pausar | Congela el plan en la semana en curso. |
| Retomar | Reinicia esa semana desde su lunes y corre todas las fechas siguientes. |
| Mover macrociclo | Cambia la fecha de inicio de ese macrociclo y corre los siguientes. |
| Acortar | Salta lo que queda del bloque actual al bloque siguiente; desde el bloque 3 salta a la semana 12 (descarga + test). |
| Sesión no hecha | Queda "no hecha"; no corre el plan (solo la pausa lo corre). |
| 1RM | Tabla con historial y origen. Se usa el 1RM vigente al **inicio de cada macrociclo**. |
| Accesorios sin % | Peso de partida = último registrado de ese ejercicio; si no hay, vacío para que el usuario lo complete. |
| Hang power clean | Misma prescripción en Lower A y Lower B. |
| "Hoy" | Tarjeta arriba del Resumen, solo con plan activo o pausado. Sin pestaña nueva. |
| Entrada al módulo | Ítem "Programas" en el menú del usuario. La barra de pestañas no cambia. |
| Reiniciar | El plan actual pasa a `finished` (conserva sus vínculos) y se crea uno nuevo desde la semana 1. |
| Desactivar | El plan pasa a `deactivated` y las sesiones vinculadas quedan con `user_program_id = null`. Sesiones y series intactas. |

## 4. Modelo de datos

### 4.1 Plantilla

**`program_templates`**
`id, slug (único), name, description, rationale (text, markdown), weeks_per_macro (12), macro_count (4), transition_weeks (1), timestamps`

**`template_blocks`**
`id, program_template_id, position (1-3), name, goal, note (text), weeks (4), deload_week (4), timestamps`

**`template_days`**
`id, program_template_id, weekday (1=lunes … 7=domingo), name, kind (strength | activity | rest), description, timestamps`

**`template_items`** (ejercicio prescrito; una fila por día y bloque)
`id, template_day_id, template_block_id, position, exercise_name, role (main | accessory | plyo | cardio | other), sets, reps_min, reps_max, per_side (bool), pct_start, pct_end (nullable), rir_min, rir_max (nullable), progression (percent | double | fixed | none), contacts_per_rep (nullable, solo plyo), duration_minutes (nullable, cardio), interval_spec (nullable, ej. "15s/15s"), deload_rule (scale | keep | drop), note, timestamps`

- `deload_rule`: `scale` reduce series un 40 % (y con ello contactos); `keep` no cambia; `drop` lo quita en descarga (HIIT).
- Los ítems de un día de actividad (básquet, zona 2, HIIT, movilidad) son de rol `cardio` u `other`.

La plantilla del apartado 8 se carga con una migración de datos idempotente (igual que `seed_global_exercises`).

### 4.2 Instancia del usuario

**`user_programs`**
`id, user_id, program_template_id, start_date (lunes), status (active | paused | finished | deactivated), paused_at (date, nullable), finished_at (nullable), timestamps`

- Regla: como máximo un `user_programs` con estado `active` o `paused` por usuario. Se garantiza en `ProgramService` con `lockForUpdate` dentro de una transacción; cubierto por test.

**`program_adjustments`**
`id, user_program_id, type (pause | resume | move | skip_block), plan_week (int), effective_date (date), shift_weeks (int, puede ser 0), meta (json, nullable), timestamps`

- `pause`: registra semana y fecha. `resume`: `shift_weeks` = semanas transcurridas desde el lunes de la semana pausada. `move`: `shift_weeks` = diferencia entre la fecha nueva y la prevista del macrociclo. `skip_block`: `shift_weeks` negativo (semanas saltadas).

**`exercise_maxes`**
`id, user_id, exercise_id, one_rm (decimal 6,2), source (initial | test | epley | manual), measured_on (date), user_program_id (nullable), timestamps`

- 1RM vigente para una fecha = el registro más reciente con `measured_on <= fecha`.

### 4.3 Cambios a tablas existentes (aditivos)

**`workouts`**: `type` (string, default `strength`), `user_program_id` (nullable, FK `nullOnDelete`), `program_week` (nullable), `template_day_id` (nullable, FK `nullOnDelete`).

**`workout_sets`**: `rir` (tinyint nullable, 0-10), `template_item_id` (nullable, FK `nullOnDelete`), `target_reps`, `target_weight`, `target_rir`, `target_pct` (todos nullable).

- Ejercicio saltado = ítem prescrito sin series en la sesión.
- Ejercicio cambiado = series con otro `exercise_id` y el mismo `template_item_id`.
- La columna `rpe` existente no se toca.

### 4.4 Asociación de ejercicios

Los ítems guardan `exercise_name`. Al activar, `ProgramService` busca el ejercicio del usuario con ese nombre (sin distinguir mayúsculas ni acentos, como `ExerciseDuplicatesTest`) y, si no existe, lo crea en su catálogo propio. La asociación se resuelve en cada cálculo, de modo que renombrar o crear ejercicios después no rompe el plan.

## 5. API (todas bajo `auth:sanctum`)

### Plantillas — `ProgramTemplateController`
- `GET /api/program-templates` — biblioteca.
- `GET /api/program-templates/{template}` — detalle: bloques, notas, semana tipo, `rationale`.

### Plan — `ProgramController`
- `GET /api/program` → `{ program: null }` o el plan activo/pausado con su posición actual.
- `POST /api/program` — `{ template_id, start_date (lunes), maxes: [{ exercise_name, one_rm }] }`. Crea el plan y los `exercise_maxes` (`source = initial`). 409 si ya hay uno activo o pausado; 422 si la fecha no es lunes.
- `POST /api/program/pause`, `POST /api/program/resume`, `POST /api/program/restart`, `POST /api/program/skip-block`, `POST /api/program/move` (`{ macro, start_date }`).
- `DELETE /api/program` — desactivar.
- `GET /api/program/today?date=` →
  `{ status: session | rest | transition | paused | off, plan_week, macro, block, week_in_block, is_deload, is_test, day: {...}, items: [{ template_item_id, exercise_id, exercise_name, role, sets, reps_min, reps_max, target_pct, target_weight, rir_min, rir_max, contacts, duration_minutes, note }], workout_id? }`
- `GET /api/program/weeks/{n}` — prescripción completa de la semana `n` (para el calendario de la entrega 2).

### 1RM — `ExerciseMaxController`
- `GET /api/exercise-maxes` — vigentes, con sugerencia Epley para ejercicios del plan sin 1RM.
- `POST /api/exercise-maxes` — `{ exercise_id, one_rm, measured_on, source = manual }`.

### Sesiones — `WorkoutController` (campos nuevos opcionales)
- Acepta `type`, `user_program_id`, `program_week`, `template_day_id`, `sets.*.rir`, `sets.*.template_item_id`.
- `type = activity`: `sets` pasa a opcional y `duration_minutes` a obligatorio.
- `user_program_id` debe ser del usuario; `template_day_id` y `template_item_id` deben pertenecer a la plantilla de ese plan.
- `target_*` lo calcula el servidor con `PlanEngine` para la semana indicada; el cliente no lo envía.
- Un pedido sin campos nuevos se comporta exactamente como hoy.

## 6. `PlanEngine` (PHP puro, `app/Services/Periodization/`)

Entradas: estructura de la plantilla, `start_date`, lista de ajustes, 1RM disponibles y, para accesorios, el último registro de cada ejercicio. Sin acceso a base de datos. En código se reparte en tres clases puras: `PlanCalendar` (fecha ↔ semana), `PlanPosition` (semana → macro, bloque, descarga) y `Prescriber` (carga de cada ítem); `ProgramService` las alimenta con datos de la base.

1. **Fecha → semana del plan.** `semana = floor((lunes(fecha) − start_date) / 7) + 1`, aplicando en orden los `shift_weeks` de los ajustes con `effective_date <= fecha`. Durante una pausa devuelve la semana pausada con estado `paused`. Fuera de 1..52 → sin plan (`finished` al pasar la 52).
2. **Semana → posición.** Ciclo de 13 semanas: semanas 1-12 = macrociclo; semana 13 = transición. `macro = ceil(semana / 13)`, `semana_macro = ((semana − 1) mod 13) + 1`. Si `semana_macro = 13` → `transition`. Si no: `bloque = ceil(semana_macro / 4)`, `semana_bloque = ((semana_macro − 1) mod 4) + 1`.
3. **Carga (semanas 1-3 del bloque).** `pct = A + (B − A) × (semana_bloque − 1) / 2`. Ej. 72→82: 72, 77, 82.
4. **Descarga (semana 4).** `pct = A` (el de la semana 1); `series = max(1, floor(series × 0,6))` en ítems `scale`; ítems `drop` se quitan (HIIT); solo queda zona 2. La semana 12 además marca `is_test = true`.
5. **Kg objetivo.** `kg = redondear_a_2,5(1RM × pct / 100)` (múltiplo más cercano), con el 1RM vigente al **inicio del macrociclo**. Sin 1RM → estimado Epley desde el historial (`peso × (1 + reps / 30)`, igual que `StatsController`); sin historial → `target_weight = null`.
6. **Doble progresión (`double`).** Peso = último peso registrado de ese ejercicio; si en esa sesión todas las series llegaron a `reps_max` con `RIR >= rir_min` → +2,5 kg.
7. **`fixed`** (belt squat): último peso registrado; objetivo de RIR fijo.
8. **Contactos.** `contactos = series × reps × contacts_per_rep × (per_side ? 2 : 1)`; en descarga, con las series ya reducidas.

## 7. Pantallas

### Nuevas
1. **`/programs` — Biblioteca.** Tarjeta por plantilla (nombre, duración, días/semana) con "Ver detalle". Acceso desde el ítem "Programas" del menú del usuario.
2. **`/programs/:id` — Detalle.** Bloques con objetivo y nota, semana tipo, `Collapse` "Por qué este programa", botón **Activar** → modal con fecha de inicio (solo lunes; por defecto el próximo) y lista de 1RM rellenada con el estimado Epley, editable.
3. **`/program` — Plan activo.** Cabecera (macro, bloque, semana, carga o descarga, estado); acciones Pausar/Retomar, Saltar al siguiente bloque, Mover macrociclo, Reiniciar (confirmación) y Desactivar (confirmación que aclara que el historial se conserva); semana en curso día a día (pendiente, hecha, no hecha). Aquí vivirá el calendario de la entrega 2.

Si no hay plan, `/program` redirige a `/programs`.

### Cambios a pantallas existentes (solo con plan o con sesiones vinculadas)
- **Resumen**: tarjeta **Hoy** arriba. Día de entrenamiento: ejercicios con series × reps, kg, % y RIR objetivo, y botones **"Usar sesión sugerida"** (→ `/log?plan=1`) y **"Registrar sesión libre"** (→ `/log`). Otros estados: "Descanso", "Semana de transición", "Plan en pausa · Retomar". Sin plan: no se renderiza.
- **Registrar** (`LogWorkout`): con `?plan=1` llega rellenado; cada serie muestra el objetivo ("obj. 100 kg × 5 · RIR 2") y un campo RIR; al terminar marca cada serie como cumplida, por encima o por debajo; cada ejercicio tiene **Saltar** y **Cambiar por otro**. Días de actividad: formulario de duración y notas. Sin `?plan=1` no cambia nada. El modo plan va en `components/program/` y `hooks/` para no agrandar `LogWorkout.jsx` (777 líneas).
- **Historial**: etiqueta "Plan · S5" en sesiones vinculadas; las de actividad muestran duración en vez de series.

## 8. Plantilla anual (datos semilla)

**Nombre:** Periodización híbrida anual — fuerza, potencia y salto.

### Plan anual
| Semanas | Fase |
|---|---|
| 1-12 | Macrociclo 1 |
| 13 | Transición: actividad libre, sin cargas pesadas |
| 14-25 | Macrociclo 2 |
| 26 | Transición |
| 27-38 | Macrociclo 3 |
| 39 | Transición |
| 40-51 | Macrociclo 4 |
| 52 | Transición |

### Bloques
| Bloque | Semanas | Nombre | Objetivo |
|---|---|---|---|
| 1 | 1-4 | Acumulación | Volumen y base, cargas moderadas |
| 2 | 5-8 | Transformación | Fuerza máxima: menos reps, más carga |
| 3 | 9-12 | Realización | Potencia y salto: poco volumen, máxima velocidad |

Semanas 1-3 carga, semana 4 descarga; semana 12 = descarga + test.

### Semana tipo
| Día | Sesión | Tipo |
|---|---|---|
| Lunes | Upper A + básquet (1 h) | strength |
| Martes | Lower A + pliometría | strength |
| Miércoles | Upper B + básquet (1 h) | strength |
| Jueves | Zona 2 + movilidad, tobillo y core | activity |
| Viernes | Básquet (1 h) + HIIT en bici | activity |
| Sábado | Lower B + pliometría | strength |
| Domingo | Descanso | rest |

### Principales (% 1RM, progresión `percent`)
| Ejercicio | Día | Bloque 1 | Bloque 2 | Bloque 3 |
|---|---|---|---|---|
| Sentadilla | Lower A | 4×5 @ 72→82 % | 4×3 @ 85→92 % | 3×2 @ 90→95 % + 2 CMJ tras cada serie |
| Banca pesada | Upper A | 4×5 @ 75→82 % | 4×3 @ 85→90 % | 3×2 @ 90→95 % |
| Banca volumen | Upper B | 3×8 @ 68→72 % | 3×6 @ 72→77 % | 3×5 @ 70 % máx. velocidad |
| Hang power clean | Lower A y B | 5×3 @ 80→85 % | 5×2 @ 85→90 % | 6×1-2 @ 90→95 % |
| Peso muerto rumano | Lower A | 3×6 @ 78→84 % | 3×5 @ 85→90 % | 2×5 @ 85 % |
| Hip thrust | Lower B | 3×8 @ 75→80 % | 3×6 @ 82→87 % | 2×5 @ 80 % explosivo |
| Belt squat (o búlgara) | Lower B | 3×6 RIR 2 | 3×5 RIR 2 | 2×5 RIR 2 rápido (`fixed`) |

RIR de los principales: 2-3 en bloque 1, 1-2 en bloque 2, 2 en bloque 3. Banca pesada y sentadilla usan su propio 1RM (banca pesada y volumen comparten el 1RM de press banca).

### Accesorios (progresión `double`)
- **Upper A:** press inclinado 3×6-8 RIR 2 · dominadas (B1: negativas 3×4 de 4 s; B2: 4×4-5; B3: 3×6 o con lastre) · remo en máquina 3×8-10 RIR 2 · extensión de tríceps sobre la cabeza 3×10-12 RIR 1-2 · bíceps 3×10-12 RIR 1-2.
- **Upper B:** jalón neutro 3×8-10 · remo seven 3×10 · elevaciones laterales 4×12-15 · posterior 3×12-15 · bíceps 2×12 · curl de antebrazo 2×15. Todo RIR 1-2.
- **Lower A:** extensión lumbar a 45° 2×10-15 RIR 2 · elevación de talones 3×10-12 (bajada de 3 s).
- **Lower B:** nórdico 3×4-6 · banda de tobillo (eversión e inversión) 2×15 por lado · Pallof 3×10 por lado.

### Pliometría (siempre antes de la cargada; `deload_rule = scale`)
| Bloque | Lower A | Lower B |
|---|---|---|
| 1 | SJ 3×3, CMJ 3×3, salto largo 3×3, drop jump 30 cm 3×4 → ~40 | Saltos con carrera 4×3, salto a una pierna 3×3 por lado, pogos 2×8 → ~46 |
| 2 | SJ 3×3, CMJ 4×3, salto largo 4×3, drop jump 30 cm 4×4, pogos 1×8 → ~57 | Saltos con carrera 5×3, salto a una pierna 4×3 por lado, drop jump + salto largo 3×2, pogos 2×8 → ~61 |
| 3 | CMJ 3×3, drop jump 40 cm 4×3, salto largo 3×3 (+ CMJ de contraste en la sentadilla) → ~40 | Saltos con carrera 6×2, salto a una pierna 3×3 por lado, drop jump + salto largo 3×2, pogos 1×10 → ~46 |

Lanzamiento de balón medicinal 3×5 en Lower B (rol `other`, no cuenta como contacto). "Drop jump + salto largo" cuenta 1 contacto por repetición (así cuadran los totales ~61 y ~46 de la tabla).

### Cardio
| | Bloque 1 | Bloque 2 | Bloque 3 | Descarga |
|---|---|---|---|---|
| Zona 2 en bici (jueves) | 30 min | 40 min | 30 min | se mantiene (`keep`) |
| HIIT en bici 15 s/15 s (viernes, después del básquet) | 2×6 | 3×6 | 2×8 | se quita (`drop`) |

### 1RM iniciales del autor (semana 0)
Sentadilla 145 · Press banca 112 · Hang power clean 85 · Peso muerto rumano 125 · Hip thrust 135 · Belt squat 165. No se cargan en la plantilla: el usuario los confirma en el modal de activación.

### "Por qué este programa" (texto de `rationale`)

> **Periodización híbrida.** Este programa combina dos modelos. A gran escala sigue una periodización **por bloques** (Issurin): cada macrociclo de 12 semanas encadena tres bloques de 4 semanas —acumulación, transformación y realización— y cada uno concentra el estímulo en una cualidad para llevarla luego a la siguiente. Dentro de la semana aplica una **periodización ondulante diaria**: el mismo patrón se entrena con intensidades distintas (Upper A pesado y Upper B de volumen; Lower A de fuerza y Lower B de potencia), de modo que conviven el trabajo de fuerza y el de velocidad.
>
> **Qué dice la evidencia.** El meta-análisis de Moesgaard et al. (2022, *Sports Medicine*), que comparó programas con el volumen igualado, encontró que periodizar produce algo más de fuerza máxima que no periodizar, con un efecto pequeño; en personas entrenadas el modelo ondulante tendió a superar al lineal, y no hubo diferencias en hipertrofia. La periodización no es magia: es una forma ordenada de sumar pequeñas ventajas.
>
> **Fuerza + pliometría para el salto.** En básquet, combinar entrenamiento de fuerza con pliometría es lo que más mejora el salto vertical. Por eso cada día de pierna incluye saltos antes de la cargada, cuando el sistema nervioso está fresco.
>
> **Cardio separado.** La zona 2 y el HIIT van en días distintos a los de pierna para no restarle potencia al salto.
>
> **Descargas.** Cada cuarta semana baja el volumen un 40 % y vuelve a la intensidad de la primera semana del bloque: permite asimilar el trabajo y llegar fresco al bloque siguiente. La semana 12 combina descarga y test.

**Notas por bloque**
- **Acumulación:** construye la base: más series y repeticiones con cargas moderadas para ganar tejido, técnica y capacidad de trabajo.
- **Transformación:** convierte esa base en fuerza máxima: menos repeticiones, más carga y RIR más bajo.
- **Realización:** expresa la fuerza como potencia: poco volumen, cargas altas movidas a máxima velocidad y saltos de calidad, nunca al fallo.

## 9. Contratos para entregas 2 y 3 (solo referencia)

- **Autorregulación (entrega 2):** RIR ≥ 3 en todas las series → sugerir +2,5 %; alguna serie sin las reps o con RIR 0 → repetir el %; molestia lumbar ≥ 3/10 → sugerir belt squat en lugar de sentadilla esa semana; tobillo, talón o rodilla ≥ 4/10 o hinchazón al día siguiente → sugerir −50 % de saltos; aviso si los contactos de una sesión superan el rango del bloque. Siempre son **sugerencias** que el usuario acepta; `PlanEngine` las recibirá como modificadores por semana.
- **Comentarios (entrega 2):** `program_notes` (`user_program_id, plan_week, workout_id nullable, pain 0-10, pain_area, sleep_hours, sleep_quality, text`).
- **Test (entrega 3):** `program_tests` con CMJ, Abalakov y SJ (cm), RSI en drop jump de 30 cm, toque con carrera (cm), 3RM de sentadilla y banca (→ 1RM con Epley), 1RM de hang clean y rondas de 30/30. Al guardar crea `exercise_maxes` con `source = test`, que el macrociclo siguiente toma automáticamente.

## 10. Tests (PHPUnit, entrega 1)

- **Módulo apagado (no regresión):** crear, editar, listar y borrar sesiones con los pedidos de hoy devuelven lo mismo (campos nuevos con su valor por defecto); `stats/*` y `calendar` sin cambios; `GET /api/program` → `null`; `GET /api/program/today` → `off`.
- **`PlanEngine` (unit):** interpolación A→B; descarga (% de la semana 1, `floor(×0,6)`, mínimo 1, HIIT quitado); semanas de transición; semana 12 con test; redondeo a 2,5 kg; 1RM vigente al inicio del macrociclo; Epley de respaldo; doble progresión; pausa y retomar; saltar bloque (incluido desde el bloque 3 a la semana 12); mover macrociclo; fin del plan.
- **Permisos:** no se puede vincular una sesión al plan de otro usuario ni a ítems de otra plantilla; no se pueden tener dos planes activos.
- **Ciclo de vida:** desactivar deja las sesiones con `user_program_id = null` y sus series intactas; reiniciar conserva los vínculos del plan anterior.
- **Sesión de actividad:** se guarda sin series si trae duración; una de fuerza sigue exigiendo series.

El frontend no tiene framework de tests; la verificación de pantallas se hace en el navegador.

## 11. Fuera de alcance (entrega 1)

Calendario, comentarios, autorregulación, test de semana 12, gráficos de contactos, editor de plantillas y más plantillas (el modelo las admite).
