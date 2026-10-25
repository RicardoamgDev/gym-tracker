// 1RM estimado (Epley): peso × (1 + reps / 30). Igual que en el backend.
export function e1rm(weight, reps) {
  return Math.round(Number(weight) * (1 + Number(reps) / 30) * 10) / 10
}

const round2 = (x) => Math.round(x * 100) / 100

// Serie más pesada (a igual peso, más reps; a igualdad, la última: la más exigente)
export function topSet(sets) {
  let top = null
  for (const s of sets) {
    if (!top || s.weight > top.weight || (s.weight === top.weight && s.reps >= top.reps)) top = s
  }
  return top
}

/**
 * Sugerencia de sobrecarga progresiva a partir de la última sesión del
 * ejercicio, mirando su serie más pesada:
 *   - con RPE ≤ 8 sobró margen: sube un salto de peso
 *   - con RPE ≥ 9.5 fue al límite: repite
 *   - en otro caso (o sin RPE): una rep más; al llegar a 12 reps, sube peso
 *     y vuelve a 8 (doble progresión)
 *   - sin peso (peso corporal): una rep más
 * Devuelve { weight, reps, reason } o null si no hay sesión previa.
 */
export function suggestNext(lastSets, unit = 'kg') {
  const top = lastSets?.length ? topSet(lastSets) : null
  if (!top) return null
  const inc = unit === 'lb' ? 5 : 2.5
  const { weight, reps, rpe } = top

  if (!weight) return { weight: 0, reps: reps + 1, reason: 'Una rep más que la última vez' }
  if (rpe != null && rpe <= 8) {
    return { weight: round2(weight + inc), reps, reason: `Última a RPE ${rpe}: sube ${inc} ${unit}` }
  }
  if (rpe != null && rpe >= 9.5) {
    return { weight, reps, reason: `Última a RPE ${rpe}: consolida el peso` }
  }
  if (reps >= 12) {
    return { weight: round2(weight + inc), reps: 8, reason: `Llegaste a ${reps} reps: sube ${inc} ${unit}` }
  }
  return { weight, reps: reps + 1, reason: 'Una rep más que la última vez' }
}

/**
 * Récords batidos en la sesión respecto al historial anterior.
 * histById: { [exercise_id]: { sessions, best_weight, best_e1rm } }
 * Un ejercicio sin historial previo no cuenta como récord (es la primera vez).
 */
export function detectRecords(groups, histById) {
  const out = []
  for (const g of groups) {
    const h = histById[g.exercise_id]
    if (!h || typeof h !== 'object' || !h.best_weight) continue
    const top = topSet(g.sets)
    const bestE1rmToday = Math.max(...g.sets.map(s => e1rm(s.weight, s.reps)))
    const bw = h.best_weight
    if (top.weight > bw.weight || (top.weight === bw.weight && top.reps > bw.reps)) {
      out.push({ name: g.name, text: `${top.weight} kg × ${top.reps} (antes ${bw.weight} × ${bw.reps})` })
    } else if (h.best_e1rm && bestE1rmToday > h.best_e1rm.value) {
      out.push({ name: g.name, text: `1RM estimado ${bestE1rmToday} kg (antes ${h.best_e1rm.value})` })
    }
  }
  return out
}
