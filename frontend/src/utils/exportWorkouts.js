import dayjs from 'dayjs'
import { Workouts } from '../api/client.js'
import { workoutVolume } from './week.js'

// Descarga todas las sesiones (el endpoint pagina, máx. 100 por página)
async function fetchAll(params) {
  const all = []
  let page = 1
  let last = 1
  do {
    const r = await Workouts.list({ ...params, page, per_page: 100 })
    all.push(...r.data)
    last = r.last_page
    page += 1
  } while (page <= last)
  return all
}

const HEADER_STYLE = {
  font: { bold: true, color: { argb: 'FFFFFFFF' } },
  fill: { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1F2937' } },
}

function styleSheet(ws) {
  const header = ws.getRow(1)
  header.font = HEADER_STYLE.font
  header.fill = HEADER_STYLE.fill
  ws.views = [{ state: 'frozen', ySplit: 1 }]
  ws.autoFilter = { from: { row: 1, column: 1 }, to: { row: 1, column: ws.columns.length } }
}

// Fecha como Date local a mediodía para que Excel no la desplace por zona horaria
const toExcelDate = (d) => {
  const x = dayjs(d)
  return new Date(Date.UTC(x.year(), x.month(), x.date(), 12))
}

/**
 * Genera y descarga un .xlsx con dos hojas:
 *  - Sesiones: una fila por entrenamiento
 *  - Series:   una fila por serie, lista para tablas dinámicas
 * params se pasa tal cual a /workouts (from, before).
 */
export async function exportWorkoutsToExcel(params = {}) {
  const [{ default: ExcelJS }, workouts] = await Promise.all([
    import('exceljs'),
    fetchAll(params),
  ])
  if (workouts.length === 0) return 0

  // Más antiguo primero: más natural para leer en una hoja de cálculo
  workouts.sort((a, b) => a.date.localeCompare(b.date) || a.id - b.id)

  const wb = new ExcelJS.Workbook()
  wb.creator = 'Gym Tracker'
  wb.created = new Date()

  const sessions = wb.addWorksheet('Sesiones')
  sessions.columns = [
    { header: 'Fecha', key: 'date', width: 12, style: { numFmt: 'dd/mm/yyyy' } },
    { header: 'Sesión', key: 'name', width: 28 },
    { header: 'Duración (min)', key: 'duration', width: 15 },
    { header: 'Ejercicios', key: 'exercises', width: 11 },
    { header: 'Series', key: 'sets', width: 9 },
    { header: 'Volumen (kg)', key: 'volume', width: 14, style: { numFmt: '#,##0' } },
    { header: 'Notas', key: 'notes', width: 40 },
  ]

  const sets = wb.addWorksheet('Series')
  sets.columns = [
    { header: 'Fecha', key: 'date', width: 12, style: { numFmt: 'dd/mm/yyyy' } },
    { header: 'Sesión', key: 'name', width: 28 },
    { header: 'Ejercicio', key: 'exercise', width: 28 },
    { header: 'Grupo muscular', key: 'muscle', width: 18 },
    { header: 'Serie', key: 'set', width: 7 },
    { header: 'Peso (kg)', key: 'weight', width: 10, style: { numFmt: '0.##' } },
    { header: 'Reps', key: 'reps', width: 7 },
    { header: 'Volumen (kg)', key: 'volume', width: 14, style: { numFmt: '#,##0.##' } },
  ]

  for (const w of workouts) {
    const date = toExcelDate(w.date)
    const name = w.name || ''
    const list = w.sets || []
    sessions.addRow({
      date,
      name,
      duration: w.duration_minutes ?? null,
      exercises: new Set(list.map(s => s.exercise_id)).size,
      sets: list.length,
      volume: workoutVolume(w),
      notes: w.notes || '',
    })
    for (const s of list) {
      const weight = Number(s.weight)
      const reps = Number(s.reps)
      sets.addRow({
        date,
        name,
        exercise: s.exercise?.name || '',
        muscle: s.exercise?.muscle_group?.name || '',
        set: s.set_number ?? null,
        weight,
        reps,
        volume: weight * reps,
      })
    }
  }

  styleSheet(sessions)
  styleSheet(sets)

  const buffer = await wb.xlsx.writeBuffer()
  const blob = new Blob([buffer], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `entrenamientos-${dayjs().format('YYYY-MM-DD')}.xlsx`
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
  return workouts.length
}
