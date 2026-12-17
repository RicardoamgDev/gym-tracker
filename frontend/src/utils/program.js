import dayjs from 'dayjs'

const fmt = (n) => Number(n).toLocaleString('es', { maximumFractionDigits: 1 })
export const fmtKg = fmt

// Lunes de la semana de d (dayjs usa domingo = 0)
export const mondayOf = (d = dayjs()) => d.subtract((d.day() + 6) % 7, 'day').startOf('day')
// Hoy si es lunes; si no, el próximo lunes
export const nextMonday = (d = dayjs()) => (d.day() === 1 ? d.startOf('day') : d.add((8 - d.day()) % 7, 'day').startOf('day'))

export const STATUS_LABEL = {
  active: 'En curso', paused: 'En pausa', not_started: 'Aún no empieza', finished: 'Terminado',
}
export const ROLE_LABEL = { main: 'Principal', accessory: 'Accesorio', plyo: 'Pliometría', cardio: 'Cardio' }

// Ítems que se registran como series (no cardio ni actividades sin series)
export const loggable = (it) => it.sets != null && it.role !== 'cardio'

const repsLabel = (min, max) => (min === max || max == null ? `${min}` : `${min}-${max}`)
const rirLabel = (min, max) => (min == null ? null : `RIR ${repsLabel(min, max)}`)

/** Línea de una prescripción calculada (today / weeks). */
export function prescriptionLine(it) {
  const parts = []
  if (it.sets) parts.push(`${it.sets}×${repsLabel(it.reps_min, it.reps_max)}${it.per_side ? ' por lado' : ''}`)
  if (it.interval_spec) parts.push(it.interval_spec)
  if (it.duration_minutes) parts.push(`${it.duration_minutes} min`)
  if (it.target_weight != null) parts.push(`${fmt(it.target_weight)} kg`)
  if (it.target_pct != null) parts.push(`${fmt(it.target_pct)} %`)
  const rir = rirLabel(it.rir_min, it.rir_max)
  if (rir) parts.push(rir)
  if (it.contacts) parts.push(`${it.contacts} contactos`)
  return parts.join(' · ')
}

/** Línea de un ítem de plantilla (detalle de la plantilla, sin kg). */
export function templateItemLine(it) {
  const parts = []
  if (it.sets) parts.push(`${it.sets}×${repsLabel(it.reps_min, it.reps_max)}${it.per_side ? ' por lado' : ''}`)
  if (it.pct_start != null) parts.push(`${fmt(it.pct_start)}${it.pct_end != null ? `→${fmt(it.pct_end)}` : ''} %`)
  if (it.interval_spec) parts.push(it.interval_spec)
  if (it.duration_minutes) parts.push(`${it.duration_minutes} min`)
  const rir = rirLabel(it.rir_min, it.rir_max)
  if (rir) parts.push(rir)
  return parts.join(' · ')
}

/** Serie real contra su objetivo: 'hit' | 'above' | 'below' | null */
export function compareSet(s) {
  if (s.target_reps == null) return null
  const reps = Number(s.reps)
  const w = Number(s.weight)
  const tw = s.target_weight == null ? null : Number(s.target_weight)
  const minReps = s.target_reps_min ?? s.target_reps
  if (reps < minReps || (tw != null && w < tw)) return 'below'
  if (reps > s.target_reps || (tw != null && w > tw)) return 'above'
  return 'hit'
}
export const COMPARE_TAG = {
  hit: { color: 'green', label: 'Cumplida' },
  above: { color: 'blue', label: 'Por encima' },
  below: { color: 'orange', label: 'Por debajo' },
}

/** "Macro 1 · Acumulación · semana 2" */
export function positionLabel(pos, blocks = []) {
  if (!pos) return ''
  if (pos.is_transition) return `Macro ${pos.macro} · transición`
  const block = blocks.find(b => b.position === pos.block)?.name ?? `Bloque ${pos.block}`
  return `Macro ${pos.macro} · ${block} · semana ${pos.week_in_block}`
}

/** Macrociclos que aún se pueden mover (el 1 solo si el plan no empezó). */
export function movableMacros(program) {
  const notStarted = program.state.status === 'not_started'
  const currentMacro = program.state.position?.macro ?? 0
  return Array.from({ length: program.template.macro_count }, (_, i) => i + 1)
    .filter(m => (m === 1 ? notStarted : m > currentMacro))
}
