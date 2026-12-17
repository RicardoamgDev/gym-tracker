import { useEffect, useRef, useState } from 'react'
import { Alert, Button, Card, Input, InputNumber, Result, Select, Space, Tag, Typography, message } from 'antd'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { Exercises, Program, Workouts } from '../../api/client.js'
import { LoadingState, ErrorState } from '../States.jsx'
import PrescriptionList from './PrescriptionList.jsx'
import { COMPARE_TAG, compareSet, fmtKg, loggable, prescriptionLine } from '../../utils/program.js'

const blankSets = (it) => Array.from({ length: it.sets || 1 }, () => ({
  weight: it.target_weight ?? null, reps: it.reps_max ?? null, rir: null,
}))

function SavedSummary({ workout, skipped, replacedIds, onDone }) {
  return (
    <Card title="Sesión guardada">
      {workout.type === 'activity'
        ? <p>{workout.duration_minutes} min de actividad.</p>
        : (workout.sets || []).map(s => {
          const tag = COMPARE_TAG[compareSet(s)]
          return (
            <div key={s.id} style={{ display: 'flex', justifyContent: 'space-between', gap: 8, padding: '4px 0', flexWrap: 'wrap' }}>
              <span>{s.exercise?.name} · {fmtKg(s.weight)} kg × {s.reps}{s.rir != null ? ` · RIR ${s.rir}` : ''}</span>
              <span>
                {s.target_reps != null && (
                  <span style={{ opacity: 0.6, fontSize: 12, marginInlineEnd: 6 }}>
                    obj. {s.target_weight != null ? `${fmtKg(s.target_weight)} kg × ` : ''}{s.target_reps}
                  </span>
                )}
                {tag && <Tag color={tag.color}>{tag.label}</Tag>}
                {!tag && replacedIds.includes(s.exercise_id) && <Tag>Reemplazado</Tag>}
              </span>
            </div>
          )
        })}
      {skipped.length > 0 && <Alert style={{ marginTop: 12 }} type="info" message={`Saltados: ${skipped.join(', ')}`} />}
      <Button type="primary" style={{ marginTop: 16 }} onClick={onDone}>Volver al resumen</Button>
    </Card>
  )
}

// Se abre desde "Usar sesión sugerida" (/log?plan=1). El registro libre no cambia.
export default function PlanSessionLogger() {
  const navigate = useNavigate()
  const [status, setStatus] = useState('loading')
  const [today, setToday] = useState(null)
  const [exercises, setExercises] = useState([])
  const [rows, setRows] = useState([])
  const [duration, setDuration] = useState(null)
  const [notes, setNotes] = useState('')
  const [saving, setSaving] = useState(false)
  const [saved, setSaved] = useState(null)
  const startedAt = useRef(dayjs())

  const load = () => {
    setStatus('loading')
    Promise.all([Program.today(), Exercises.list()])
      .then(([t, ex]) => {
        setToday(t)
        setExercises(ex)
        if (t.status === 'session') {
          setRows(t.items.filter(loggable).map(it => ({ item: it, exercise_id: it.exercise_id, skipped: false, sets: blankSets(it) })))
          const mins = t.items.filter(it => !loggable(it)).reduce((s, it) => s + (it.duration_minutes || 0), 0)
          setDuration(t.day.kind === 'activity' ? (mins || null) : null)
        }
        setStatus('ok')
      })
      .catch(() => setStatus('error'))
  }
  useEffect(load, [])

  const patchRow = (i, patch) => setRows(rs => rs.map((r, j) => (j === i ? { ...r, ...patch } : r)))
  const patchSet = (i, k, patch) => setRows(rs => rs.map((r, j) => (j !== i ? r
    : { ...r, sets: r.sets.map((s, m) => (m === k ? { ...s, ...patch } : s)) })))
  const addSet = (i) => setRows(rs => rs.map((r, j) => (j !== i ? r
    : { ...r, sets: [...r.sets, { ...(r.sets[r.sets.length - 1] ?? blankSets(r.item)[0]) }] })))
  const removeSet = (i) => setRows(rs => rs.map((r, j) => (j !== i ? r : { ...r, sets: r.sets.slice(0, -1) })))

  if (status === 'loading') return <LoadingState rows={3} />
  if (status === 'error') return <ErrorState onRetry={load} />
  if (saved) {
    return <SavedSummary workout={saved} skipped={rows.filter(r => r.skipped).map(r => r.item.exercise_name)}
      replacedIds={rows.filter(r => !r.skipped && r.item.exercise_id && r.exercise_id !== r.item.exercise_id).map(r => r.exercise_id)} onDone={() => navigate('/')} />
  }
  if (today.status !== 'session') {
    return (
      <Result status="info" title="Hoy no hay sesión del plan" subTitle="Puedes registrar una sesión libre como siempre."
        extra={<Button type="primary" onClick={() => navigate('/log')}>Registrar sesión libre</Button>} />
    )
  }
  if (today.workout_id) {
    return (
      <Result status="success" title="Ya registraste la sesión de hoy"
        extra={<Button onClick={() => navigate('/history')}>Ver historial</Button>} />
    )
  }

  const isActivity = today.day.kind === 'activity'

  const save = async () => {
    const sets = isActivity ? [] : rows.filter(r => !r.skipped).flatMap(r => r.sets.filter(s => s.reps).map(s => ({
      exercise_id: r.exercise_id,
      // Con otro ejercicio la serie se guarda como reemplazo, sin objetivo del plan
      ...(r.item.exercise_id != null && r.exercise_id === r.item.exercise_id ? { template_item_id: r.item.template_item_id } : {}),
      reps: s.reps, weight: s.weight ?? 0, rir: s.rir ?? null,
    })))
    if (!isActivity && sets.length === 0) return message.warning('Registra al menos una serie')
    if (sets.some(s => !s.exercise_id)) return message.warning('Elige el ejercicio de cada fila')
    if (isActivity && !duration) return message.warning('Indica la duración')

    const start = startedAt.current
    const end = dayjs()
    const mins = end.diff(start, 'minute')
    setSaving(true)
    try {
      const w = await Workouts.create({
        type: isActivity ? 'activity' : 'strength',
        name: today.day.name,
        date: today.date,
        started_at: start.format('YYYY-MM-DD HH:mm:ss'),
        ended_at: end.format('YYYY-MM-DD HH:mm:ss'),
        duration_minutes: isActivity ? duration : (mins >= 0 && mins <= 1440 ? mins : null),
        notes: notes.trim() || null,
        user_program_id: today.program_id,
        program_week: today.position.plan_week,
        template_day_id: today.day.id,
        sets: sets.map((s, i) => ({ ...s, set_number: i + 1 })),
      })
      setSaved(w)
      message.success('Sesión guardada')
    } catch (e) {
      const errs = e.response?.data?.errors
      message.error((errs && Object.values(errs)[0][0]) || e.response?.data?.message || 'Error al guardar')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Space direction="vertical" size={12} style={{ width: '100%' }}>
      <Card title={`${today.day.name} · semana ${today.position.plan_week}`}
        extra={<Tag color={today.position.is_deload ? 'blue' : 'default'}>{today.position.is_deload ? 'Descarga' : 'Carga'}</Tag>}>
        {isActivity
          ? <PrescriptionList items={today.items} />
          : <Typography.Text type="secondary">{today.day.description}</Typography.Text>}
      </Card>

      {!isActivity && rows.map((r, i) => (
        <Card key={r.item.template_item_id} size="small" style={r.skipped ? { opacity: 0.5 } : undefined}
          title={<span>{r.item.exercise_name}{r.item.note && <span style={{ opacity: 0.6, fontWeight: 400 }}> · {r.item.note}</span>}</span>}
          extra={<Button size="small" onClick={() => patchRow(i, { skipped: !r.skipped })}>{r.skipped ? 'Restaurar' : 'Saltar'}</Button>}>
          <div style={{ fontSize: 13, opacity: 0.75, marginBottom: 8 }}>Objetivo: {prescriptionLine(r.item)}</div>
          {!r.skipped && (
            <>
              <Select aria-label="Ejercicio" showSearch optionFilterProp="label" placeholder="Elige el ejercicio" style={{ width: '100%', marginBottom: 8 }}
                value={r.exercise_id ?? undefined} onChange={v => patchRow(i, { exercise_id: v })}
                options={exercises.map(e => ({ value: e.id, label: e.name }))} />
              {r.sets.map((s, k) => (
                <Space key={k} wrap style={{ marginBottom: 6 }}>
                  <span style={{ display: 'inline-block', width: 58 }}>Serie {k + 1}</span>
                  <InputNumber aria-label={`Peso serie ${k + 1}`} inputMode="decimal" min={0} step={2.5} value={s.weight} addonAfter="kg" style={{ width: 130 }}
                    onChange={v => patchSet(i, k, { weight: v })} />
                  <InputNumber aria-label={`Repeticiones serie ${k + 1}`} inputMode="numeric" min={1} precision={0} value={s.reps} addonAfter="reps" style={{ width: 120 }}
                    onChange={v => patchSet(i, k, { reps: v })} />
                  <InputNumber aria-label={`RIR serie ${k + 1}`} inputMode="numeric" min={0} max={10} precision={0} value={s.rir} addonBefore="RIR" style={{ width: 110 }}
                    onChange={v => patchSet(i, k, { rir: v })} />
                </Space>
              ))}
              <Space>
                <Button size="small" onClick={() => addSet(i)}>+ Serie</Button>
                {r.sets.length > 1 && <Button size="small" onClick={() => removeSet(i)}>− Serie</Button>}
              </Space>
            </>
          )}
        </Card>
      ))}

      <Card size="small">
        {isActivity && (
          <div style={{ marginBottom: 8 }}>
            <InputNumber aria-label="Duración en minutos" min={1} max={1440} value={duration} onChange={setDuration} addonAfter="min" />
          </div>
        )}
        <Input.TextArea rows={2} placeholder="Notas de la sesión" value={notes} onChange={e => setNotes(e.target.value)} />
      </Card>

      <Space wrap>
        <Button type="primary" size="large" loading={saving} onClick={save}>Guardar sesión</Button>
        <Button size="large" onClick={() => navigate('/log')}>Registrar sesión libre</Button>
      </Space>
    </Space>
  )
}
