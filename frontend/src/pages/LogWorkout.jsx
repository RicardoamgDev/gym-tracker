import { useEffect, useMemo, useRef, useState } from 'react'
import {
  Card, Form, Input, InputNumber, Button, Select, Steps, Drawer, List,
  Tag, Empty, message, Popconfirm, Modal, Space, Divider, Alert, ColorPicker, Segmented,
} from 'antd'
import {
  PlusOutlined, DeleteOutlined, LeftOutlined, CheckOutlined,
  EditOutlined, ClockCircleOutlined, CalendarOutlined, RightOutlined,
  HistoryOutlined, TrophyOutlined, RiseOutlined,
} from '@ant-design/icons'
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import dayjs from 'dayjs'
import { Exercises, MuscleGroups, Workouts } from '../api/client.js'
import { startOfWeek, workoutVolume, groupByExercise } from '../utils/week.js'
import { suggestNext, detectRecords } from '../utils/progress.js'
import { useRestTimer, RestTimerBar } from '../components/RestTimer.jsx'
import { BRAND } from '../theme/tokens.js'
import { useAuth } from '../context/AuthContext.jsx'
import { focusNextOnEnter } from '../utils/formNav.js'
import PlanSessionLogger from '../components/program/PlanSessionLogger.jsx'

/**
 * Campo numérico con −/+ grandes para el pulgar: en el gimnasio se ajusta de
 * salto en salto (2.5 kg, 1 rep) sin abrir el teclado. El input interno usa
 * step 1 a propósito: con step decimal antd muestra "65.0" en vez de "65".
 */
function Stepper({ value, onChange, step, min = 0, max, inputMode = 'decimal' }) {
  const clamp = (v) => Math.min(max ?? Infinity, Math.max(min, Math.round(v * 100) / 100))
  const bump = (d) => onChange?.(clamp((Number(value) || 0) + d))
  const btn = { width: 44, flex: '0 0 44px', fontSize: 20, fontWeight: 700, padding: 0 }
  return (
    <Space.Compact style={{ width: '100%' }}>
      <Button size="large" style={btn} aria-label={`Restar ${step}`} onClick={() => bump(-step)}>−</Button>
      <InputNumber size="large" value={value} onChange={onChange} min={min} max={max}
        step={1} controls={false} inputMode={inputMode} className="gt-stepper-input"
        style={{ flex: 1, minWidth: 0 }} />
      <Button size="large" style={btn} aria-label={`Sumar ${step}`} onClick={() => bump(step)}>+</Button>
    </Space.Compact>
  )
}

// Con ?plan=1 se registra la sesión sugerida del plan; sin él, el registro libre de siempre.
export default function LogWorkout() {
  const [params] = useSearchParams()
  return params.get('plan') ? <PlanSessionLogger /> : <FreeLogWorkout />
}

function FreeLogWorkout() {
  const navigate = useNavigate()
  const location = useLocation()

  const [exercises, setExercises] = useState([])
  const [groups, setGroups] = useState([])
  const [weekSessions, setWeekSessions] = useState([])
  const [exHist, setExHist] = useState({})
  const rest = useRestTimer()
  // Modal con hook: hereda el tema (colores de marca, modo oscuro) del ConfigProvider
  const [modal, modalCtx] = Modal.useModal()

  const [step, setStep] = useState(0)           // 0 = datos, 1 = ejercicios
  const [name, setName] = useState('')
  const [startedAt, setStartedAt] = useState(null)
  const [notes, setNotes] = useState('')
  const [sets, setSets] = useState([])
  const [editingId, setEditingId] = useState(null)
  const [saving, setSaving] = useState(false)
  const [showWeek, setShowWeek] = useState(false)
  const [restored, setRestored] = useState(false)
  const [draftRecovered, setDraftRecovered] = useState(false)

  const { user } = useAuth()
  const draftKey = user ? `gt:draft:${user.id}` : null

  // Selector en cascada: categoría -> ejercicio -> series
  const [pickerOpen, setPickerOpen] = useState(false)
  const [pickGroup, setPickGroup] = useState(null)
  const [pickExercise, setPickExercise] = useState(null)
  const [newExOpen, setNewExOpen] = useState(false)
  const [newGroupOpen, setNewGroupOpen] = useState(false)
  const [creatingEx, setCreatingEx] = useState(false)
  const creatingExRef = useRef(false)   // bloqueo síncrono: el estado tarda un render
  const [showMoreHistory, setShowMoreHistory] = useState(false)
  const [setForm] = Form.useForm()
  const [exForm] = Form.useForm()
  const [groupForm] = Form.useForm()

  // Recupera el borrador guardado (cambio de pestaña, cierre del navegador...)
  useEffect(() => {
    if (!draftKey || restored) return
    try {
      const raw = localStorage.getItem(draftKey)
      if (raw) {
        const d = JSON.parse(raw)
        if (d && (d.sets?.length || d.name)) {
          setName(d.name || '')
          setNotes(d.notes || '')
          setSets(d.sets || [])
          setEditingId(d.editingId ?? null)
          setStartedAt(d.startedAt ? dayjs(d.startedAt) : null)
          setStep(d.step ?? 0)
          setDraftRecovered(true)
        }
      }
    } catch { /* borrador corrupto: se ignora */ }
    setRestored(true)
  }, [draftKey, restored])

  // Autoguardado en cada cambio
  useEffect(() => {
    if (!draftKey || !restored) return
    const vacio = !name && sets.length === 0 && !startedAt
    if (vacio) { localStorage.removeItem(draftKey); return }
    localStorage.setItem(draftKey, JSON.stringify({
      step, name, notes, sets, editingId,
      startedAt: startedAt ? startedAt.toISOString() : null,
    }))
  }, [draftKey, restored, step, name, notes, sets, editingId, startedAt])

  const loadAll = () => {
    Exercises.list().then(setExercises)
    MuscleGroups.list().then(setGroups)
    // Solo la semana en curso: el historial completo va paginado en /history
    Workouts.list({ from: startOfWeek().format('YYYY-MM-DD'), per_page: 50 })
      .then(r => setWeekSessions(r.data))
  }
  useEffect(loadAll, [])

  // Entrar en modo edición desde Historial (navigate('/log', { state: { editId } }))
  useEffect(() => {
    const editId = location.state?.editId
    if (!editId) return
    navigate('/log', { replace: true, state: null })
    Workouts.get(editId).then(startEdit).catch(() => message.error('No se pudo abrir la sesión'))
  }, [location.state])

  // ---- historial por ejercicio (bajo demanda, cacheado por ejercicio) ----
  // exHist[id] = 'loading' | { sessions, best_weight, best_e1rm }
  // Se vacía al cambiar de sesión editada: el "anterior" depende de cuál se excluye.
  const requested = useRef(new Set())
  const histGen = useRef(0)   // descarta respuestas de una sesión editada anterior
  const resetExHist = () => { requested.current = new Set(); histGen.current++; setExHist({}) }
  useEffect(resetExHist, [editingId])

  const loadExHistory = (id) => {
    if (requested.current.has(id)) return
    requested.current.add(id)
    const gen = histGen.current
    setExHist(p => ({ ...p, [id]: 'loading' }))
    Exercises.history(id, { exclude: editingId ?? undefined })
      .then(h => { if (gen === histGen.current) setExHist(p => ({ ...p, [id]: h })) })
      .catch(() => {
        if (gen !== histGen.current) return
        requested.current.delete(id)
        setExHist(p => { const { [id]: _, ...rest } = p; return rest })
      })
  }
  const histOf = (id) => (typeof exHist[id] === 'object' ? exHist[id] : null)

  const resetAll = () => {
    setStep(0); setName(''); setStartedAt(null); setNotes('')
    setSets([]); setEditingId(null); setDraftRecovered(false)
    if (draftKey) localStorage.removeItem(draftKey)
  }

  const beginSession = () => {
    if (!name.trim()) return message.warning('Ponle un nombre a la sesión')
    setStartedAt(dayjs())
    setStep(1)
  }

  const startEdit = (w) => {
    setEditingId(w.id)
    setName(w.name || '')
    setStartedAt(w.started_at ? dayjs(w.started_at) : dayjs(w.date))
    setNotes(w.notes || '')
    setSets((w.sets || []).map((s, i) => ({
      key: `${w.id}-${s.id ?? i}`,
      exercise_id: s.exercise_id,
      exercise_name: s.exercise?.name,
      muscle: s.exercise?.muscle_group?.name,
      reps: Number(s.reps),
      weight: Number(s.weight ?? 0),
      rir: s.rir ?? null,
      template_item_id: s.template_item_id ?? null,
    })))
    setStep(1)
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  // ---- selector ----
  const openPicker = () => { setPickGroup(null); setPickExercise(null); setPickerOpen(true) }
  const chooseExercise = (ex) => {
    setPickExercise(ex)
  }

  // Abre el panel directamente en las series de un ejercicio ya presente
  const addSetsTo = (exerciseId) => {
    const ex = exercises.find(e => e.id === exerciseId)
    if (!ex) return message.warning('Ejercicio no encontrado')
    setPickGroup(groups.find(g => g.id === ex.muscle_group_id) || null)
    setPickExercise(ex)
    setPickerOpen(true)
  }
  // Historial del ejercicio abierto (sesiones anteriores, sin la que se edita)
  useEffect(() => {
    setShowMoreHistory(false)
    if (pickExercise) loadExHistory(pickExercise.id)
  }, [pickExercise])
  const pickHist = pickExercise ? histOf(pickExercise.id) : null
  const pickHistory = pickHist?.sessions ?? []
  const pickSuggestion = pickExercise
    ? suggestNext(pickHistory[0]?.sets, pickExercise.unit || 'kg')
    : null

  // Al entrar en un ejercicio precargamos, una sola vez por apertura: su última
  // serie de hoy; si aún no hay, el peso sugerido; si no, nada. Espera a que
  // llegue el historial para no rellenar dos veces encima de lo que escribes.
  const prefilledFor = useRef(null)
  useEffect(() => {
    if (!pickerOpen || !pickExercise) { prefilledFor.current = null; return }
    if (prefilledFor.current === pickExercise.id) return
    const today = [...sets].reverse().find(s => s.exercise_id === pickExercise.id)
    if (!today && typeof exHist[pickExercise.id] !== 'object') return
    prefilledFor.current = pickExercise.id
    const v = today ?? pickSuggestion
    setForm.setFieldsValue({
      weight: v?.weight ?? null,
      reps: v?.reps ?? null,
    })
  }, [pickerOpen, pickExercise, exHist])

  const applyHistorySet = (s) => {
    setForm.setFieldsValue({ weight: s.weight, reps: s.reps })
  }

  const addSet = (v) => {
    setSets(prev => [...prev, {
      key: `${Date.now()}-${Math.random()}`,
      exercise_id: pickExercise.id,
      exercise_name: pickExercise.name,
      muscle: pickExercise.muscle_group?.name,
      reps: v.reps,
      weight: v.weight ?? 0,
    }])
    message.success('Serie añadida')
    rest.start()
  }

  const createGroup = async (v) => {
    try {
      const created = await MuscleGroups.create({
        name: v.name,
        color: typeof v.color === 'string' ? v.color : v.color?.toHexString(),
      })
      const list = await MuscleGroups.list()
      setGroups(list)
      setNewGroupOpen(false)
      groupForm.resetFields()
      // entramos directo en la categoría recién creada
      setPickGroup(list.find(g => g.id === created.id) || created)
      message.success(`Categoría "${created.name}" creada`)
    } catch {
      message.error('No se pudo crear (¿nombre repetido?)')
    }
  }

  const createExercise = async (v) => {
    if (creatingExRef.current) return
    creatingExRef.current = true
    setCreatingEx(true)
    try {
      const created = await Exercises.create(v)
      const list = await Exercises.list()
      setExercises(list)
      setNewExOpen(false)
      exForm.resetFields()
      const full = list.find(e => e.id === created.id) || created
      setPickGroup(groups.find(g => g.id === full.muscle_group_id) || null)
      chooseExercise(full)
      message.success(`"${full.name}" creado`)
    } catch {
      message.error('No se pudo crear el ejercicio')
    } finally {
      creatingExRef.current = false
      setCreatingEx(false)
    }
  }

  // ---- guardar ----
  const finish = async () => {
    if (sets.length === 0) return message.warning('Añade al menos una serie')
    const start = startedAt || dayjs()
    const end = dayjs()
    const payload = {
      name: name.trim() || null,
      date: start.format('YYYY-MM-DD'),
      started_at: start.format('YYYY-MM-DD HH:mm:ss'),
      ended_at: end.format('YYYY-MM-DD HH:mm:ss'),
      // Si el borrador quedó abierto mucho tiempo la duración no es real:
      // preferimos no inventarla (null) a mandar un dato falso.
      duration_minutes: (() => {
        const m = end.diff(start, 'minute')
        return m >= 0 && m <= 1440 ? m : null
      })(),
      notes: notes.trim() || null,
      sets: sets.map((s, i) => ({
        exercise_id: s.exercise_id, set_number: i + 1,
        reps: s.reps, weight: s.weight,
        // Solo las sesiones del plan traen estos campos; las libres se envían igual que antes.
        ...(s.template_item_id ? { template_item_id: s.template_item_id, rir: s.rir ?? null } : {}),
      })),
    }
    // Se calcula antes de guardar: el historial cargado aún no incluye esta sesión
    const records = detectRecords(groupByExercise(sets), exHist)
    setSaving(true)
    try {
      if (editingId) {
        await Workouts.update(editingId, payload)
        message.success('Sesión actualizada')
      } else {
        await Workouts.create(payload)
        message.success('Sesión guardada')
      }
      resetAll(); resetExHist(); loadAll(); rest.stop()
      if (records.length) {
        modal.success({
          title: records.length === 1 ? '🏆 ¡Nuevo récord!' : `🏆 ¡${records.length} récords nuevos!`,
          content: records.map(r => (
            <div key={r.name} style={{ marginTop: 6 }}>
              <b>{r.name}</b>: {r.text}
            </div>
          )),
          okText: 'Genial',
        })
      }
    } catch (e) {
      // Mostramos el motivo real (validación del backend) en vez de un genérico
      const errs = e.response?.data?.errors
      const first = errs ? Object.values(errs)[0][0] : null
      message.error(first || e.response?.data?.message || 'Error al guardar')
      console.error('Fallo al guardar la sesión', e.response?.status, e.response?.data)
    } finally {
      setSaving(false)
    }
  }

  const grouped = groupByExercise(sets)
  // Historial de cada ejercicio de la sesión: línea "Anterior" y detección de récords
  const sessionExIds = grouped.map(g => g.exercise_id).join(',')
  useEffect(() => {
    grouped.forEach(g => loadExHistory(g.exercise_id))
  }, [sessionExIds, editingId])

  const exercisesOfGroup = pickGroup
    ? exercises.filter(e => e.muscle_group_id === pickGroup.id)
    : []

  return (
    <>
      <Card style={{ marginBottom: 16 }}>
        <Steps
          size="small"
          // horizontal también en móvil: en vertical ocupa ~110px sobre la sesión
          responsive={false}
          current={step}
          onChange={(s) => { if (s === 0 || startedAt) setStep(s) }}
          items={[{ title: 'Sesión' }, { title: 'Ejercicios' }]}
          style={{ marginBottom: 20 }}
        />

        {step === 0 && (
          <div>
            {draftRecovered && (
              <Alert
                type="warning" showIcon style={{ marginBottom: 16 }}
                message="Recuperamos una sesión sin terminar"
                description="Se guardó automáticamente en este dispositivo. Continúa donde ibas o descártala."
                action={<Button size="small" onClick={resetAll}>Descartar</Button>}
              />
            )}
            <div style={{ marginBottom: 6, fontWeight: 600 }}>Nombre de la sesión</div>
            <Input
              size="large" value={name} onChange={e => setName(e.target.value)}
              placeholder="Ej. Push Day" onPressEnter={beginSession} autoFocus
            />

            <div style={{ display: 'flex', gap: 12, marginTop: 16, flexWrap: 'wrap' }}>
              <Tag icon={<CalendarOutlined />} style={{ padding: '6px 12px', fontSize: 14 }}>
                {dayjs().format('DD/MM/YYYY')}
              </Tag>
              <Tag icon={<ClockCircleOutlined />} style={{ padding: '6px 12px', fontSize: 14 }}>
                Inicio {dayjs().format('HH:mm')}
              </Tag>
            </div>
            <div style={{ opacity: 0.6, fontSize: 12, marginTop: 8 }}>
              La fecha y la hora de inicio se registran solas al continuar.
              La hora de fin se guarda al finalizar la sesión.
            </div>

            <Button type="primary" size="large" block style={{ marginTop: 20 }}
              onClick={beginSession} icon={<RightOutlined />}>
              {editingId ? 'Continuar edición' : 'Comenzar sesión'}
            </Button>
          </div>
        )}

        {step === 1 && (
          <div>
            {draftRecovered && !editingId && (
              // Reabrir la app a mitad de sesión es lo normal: aviso discreto de una
              // línea, y descartar (borra todo lo apuntado) pide confirmación.
              <Alert
                type="info" showIcon banner style={{ marginBottom: 12, borderRadius: 10 }}
                message="Sesión recuperada"
                action={
                  <Popconfirm title="¿Descartar esta sesión?" description="Se borran las series apuntadas."
                    okText="Descartar" okButtonProps={{ danger: true }} cancelText="No"
                    onConfirm={resetAll}>
                    <Button size="small" type="text">Descartar</Button>
                  </Popconfirm>
                }
              />
            )}
            {editingId && (
              <Alert type="info" showIcon style={{ marginBottom: 16 }}
                message="Editando una sesión guardada"
                description="Al finalizar se reemplazan sus series por las de esta lista." />
            )}

            <div style={{ display: 'flex', justifyContent: 'space-between',
                          alignItems: 'center', marginBottom: 4 }}>
              <div style={{ fontSize: 18, fontWeight: 700 }}>{name || 'Sesión'}</div>
              <Button type="text" size="small" icon={<EditOutlined />}
                onClick={() => setStep(0)} />
            </div>
            <div style={{ opacity: 0.6, fontSize: 12, marginBottom: 16 }}>
              {dayjs(startedAt).format('DD/MM/YYYY')} · inicio {dayjs(startedAt).format('HH:mm')}
            </div>

            <Button type="primary" size="large" block icon={<PlusOutlined />}
              onClick={openPicker}>
              Añadir ejercicio
            </Button>

            <Divider orientation="left" style={{ marginTop: 24 }}>
              Ejercicios de la sesión ({grouped.length})
            </Divider>

            {grouped.length === 0 ? (
              <Empty image={Empty.PRESENTED_IMAGE_SIMPLE}
                description="Todavía no has añadido ejercicios" />
            ) : (
              <Space direction="vertical" size={12} style={{ width: '100%' }}>
                {grouped.map(g => (
                  <Card key={g.exercise_id} size="small" className="gt-ex-card">
                    <div style={{ display: 'flex', justifyContent: 'space-between',
                                  alignItems: 'center', marginBottom: 8 }}>
                      <div>
                        <div style={{ fontWeight: 700 }}>{g.name}</div>
                        {g.muscle && <Tag style={{ marginTop: 4 }}>{g.muscle}</Tag>}
                      </div>
                      <Space size={4}>
                        <Button size="small" type="primary" ghost icon={<PlusOutlined />}
                          onClick={() => addSetsTo(g.exercise_id)}>
                          Serie
                        </Button>
                        <Button type="text" danger size="small" icon={<DeleteOutlined />}
                          onClick={() => setSets(sets.filter(s => s.exercise_id !== g.exercise_id))} />
                      </Space>
                    </div>
                    {(() => {
                      const prev = histOf(g.exercise_id)?.sessions[0]
                      return prev && (
                        <div style={{ fontSize: 12, opacity: 0.65, marginBottom: 6 }}>
                          <HistoryOutlined /> Anterior ({dayjs(prev.date).format('DD/MM')}):{' '}
                          {prev.sets.map(s => `${s.weight}×${s.reps}`).join(' · ')}
                        </div>
                      )
                    })()}
                    {g.sets.map((s, i) => (
                      <div key={s.key} style={{ display: 'flex', alignItems: 'center',
                        justifyContent: 'space-between', padding: '6px 0',
                        borderTop: '1px solid rgba(128,128,128,.15)' }}>
                        <span style={{ opacity: 0.6, fontSize: 12 }}>Serie {i + 1}</span>
                        <span style={{ fontWeight: 600 }}>
                          {s.weight} kg × {s.reps}
                        </span>
                        <Button type="text" danger size="small" icon={<DeleteOutlined />}
                          onClick={() => setSets(sets.filter(x => x.key !== s.key))} />
                      </div>
                    ))}
                  </Card>
                ))}
              </Space>
            )}

            <Input.TextArea
              value={notes} onChange={e => setNotes(e.target.value)}
              placeholder="Notas de la sesión (opcional)"
              autoSize={{ minRows: 2 }} style={{ marginTop: 16 }}
            />

            <div style={{ display: 'flex', gap: 8, marginTop: 16 }}>
              <Button type="primary" loading={saving} icon={<CheckOutlined />}
                onClick={finish} style={{ flex: 1 }}>
                {editingId ? 'Guardar cambios' : 'Finalizar sesión'}
              </Button>
              <Button type="text" onClick={resetAll}>Cancelar</Button>
            </div>
          </div>
        )}
      </Card>

      <Card title="Esta semana"
        extra={<Button type="link" size="small" onClick={() => setShowWeek(v => !v)}>
          {showWeek ? 'Ocultar' : `Ver historial de la semana (${weekSessions.length})`}
        </Button>}>
        {!showWeek ? null : weekSessions.length === 0 ? (
          <Empty image={Empty.PRESENTED_IMAGE_SIMPLE}
            description="Sin entrenamientos esta semana" />
        ) : (
          <List
            dataSource={weekSessions}
            renderItem={w => (
              <List.Item
                actions={[
                  // Las sesiones de actividad (sin series) no se editan con el editor libre
                  w.type !== 'activity' && (
                    <Button key="e" type="text" size="small" icon={<EditOutlined />}
                      onClick={() => startEdit(w)} />
                  ),
                  <Popconfirm key="d" title="¿Borrar sesión?" onConfirm={async () => {
                    await Workouts.remove(w.id); loadAll(); message.success('Borrado')
                  }}>
                    <Button type="text" danger size="small" icon={<DeleteOutlined />} />
                  </Popconfirm>,
                ].filter(Boolean)}
              >
                <List.Item.Meta
                  title={w.name || dayjs(w.date).format('DD/MM/YYYY')}
                  description={
                    <span style={{ fontSize: 12 }}>
                      {dayjs(w.date).format('ddd DD/MM')} ·{' '}
                      {w.type === 'activity'
                        ? `Actividad · ${w.duration_minutes ?? 0} min`
                        : <>
                          {w.sets?.length || 0} series · {workoutVolume(w)} kg
                          {w.duration_minutes ? ` · ${w.duration_minutes} min` : ''}
                        </>}
                    </span>
                  }
                />
              </List.Item>
            )}
          />
        )}
        {showWeek && (
          <Button type="link" size="small" style={{ paddingInline: 0, marginTop: 8 }}
            onClick={() => navigate('/history')}>
            Ver historial completo →
          </Button>
        )}
      </Card>

      {/* Selector en cascada: categoría -> ejercicio -> series */}
      <Drawer
        open={pickerOpen}
        onClose={() => setPickerOpen(false)}
        placement="bottom"
        height="82%"
        // deja sitio a la barra del descanso para que no tape los botones
        styles={{ body: { paddingBottom: rest.running ? 130 : undefined } }}
        title={
          pickExercise ? (
            <Space><Button type="text" size="small" icon={<LeftOutlined />}
              onClick={() => setPickExercise(null)} />{pickExercise.name}</Space>
          ) : pickGroup ? (
            <Space><Button type="text" size="small" icon={<LeftOutlined />}
              onClick={() => setPickGroup(null)} />{pickGroup.name}</Space>
          ) : 'Elige una categoría'
        }
      >
        {/* Paso A: categorías */}
        {!pickGroup && (
          <>
          <Button block icon={<PlusOutlined />} style={{ marginBottom: 12 }}
            onClick={() => setNewGroupOpen(true)}>
            Crear categoría nueva
          </Button>
          <List
            dataSource={groups}
            renderItem={g => (
              <List.Item className="gt-pick-row" onClick={() => setPickGroup(g)}>
                <Space>
                  <span style={{ width: 12, height: 12, borderRadius: 6,
                    background: g.color || '#64748b', display: 'inline-block' }} />
                  <span style={{ fontSize: 16, fontWeight: 600 }}>{g.name}</span>
                </Space>
                <RightOutlined style={{ opacity: 0.4 }} />
              </List.Item>
            )}
          />
          </>
        )}

        {/* Paso B: ejercicios de la categoría */}
        {pickGroup && !pickExercise && (
          <>
            <Button block icon={<PlusOutlined />} style={{ marginBottom: 12 }}
              onClick={() => { exForm.setFieldsValue({ muscle_group_id: pickGroup.id }); setNewExOpen(true) }}>
              Crear ejercicio nuevo
            </Button>
            {exercisesOfGroup.length === 0 ? (
              <Empty image={Empty.PRESENTED_IMAGE_SIMPLE}
                description="No hay ejercicios en esta categoría" />
            ) : (
              <List
                dataSource={exercisesOfGroup}
                renderItem={ex => (
                  <List.Item className="gt-pick-row" onClick={() => chooseExercise(ex)}>
                    <span style={{ fontSize: 16 }}>{ex.name}</span>
                    <RightOutlined style={{ opacity: 0.4 }} />
                  </List.Item>
                )}
              />
            )}
          </>
        )}

        {/* Paso C: series del ejercicio */}
        {pickExercise && (
          <>
            {!pickHist ? (
              <div style={{ fontSize: 12, opacity: 0.6, marginBottom: 12 }}>
                <HistoryOutlined /> Cargando historial…
              </div>
            ) : pickHistory.length === 0 ? (
              <div style={{ fontSize: 12, opacity: 0.6, marginBottom: 12 }}>
                <HistoryOutlined /> Primera vez con este ejercicio
              </div>
            ) : (
              <div style={{ marginBottom: 16, padding: 12, borderRadius: 10,
                background: 'rgba(128,128,128,.08)' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between',
                  alignItems: 'center', marginBottom: 8, gap: 8 }}>
                  <span style={{ fontWeight: 600 }}>
                    <HistoryOutlined /> Última vez · {dayjs(pickHistory[0].date).format('ddd DD/MM')}
                  </span>
                  {pickHist.best_weight && (
                    <span style={{ fontSize: 12, opacity: 0.75, whiteSpace: 'nowrap' }}
                      title={pickHist.best_e1rm ? `1RM estimado: ${pickHist.best_e1rm.value} kg` : undefined}>
                      <TrophyOutlined /> {pickHist.best_weight.weight} kg × {pickHist.best_weight.reps}
                      {pickHist.best_e1rm ? ` · 1RM ≈ ${pickHist.best_e1rm.value}` : ''}
                    </span>
                  )}
                </div>
                {pickSuggestion && (
                  <div onClick={() => applyHistorySet(pickSuggestion)}
                    style={{ padding: '8px 10px', marginBottom: 10, borderRadius: 8, cursor: 'pointer',
                      border: `1px dashed ${BRAND}` }}>
                    <div>
                      <RiseOutlined style={{ color: BRAND }} /> Hoy prueba{' '}
                      <b style={{ whiteSpace: 'nowrap' }}>{pickSuggestion.weight} kg × {pickSuggestion.reps}</b>
                    </div>
                    <div style={{ fontSize: 11, opacity: 0.6, marginTop: 2 }}>{pickSuggestion.reason}</div>
                  </div>
                )}
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                  {pickHistory[0].sets.map((s, i) => (
                    <Tag key={i} style={{ padding: '4px 10px', fontSize: 14,
                      margin: 0, cursor: 'pointer' }} onClick={() => applyHistorySet(s)}>
                      {s.weight} kg × {s.reps}
                    </Tag>
                  ))}
                </div>
                <div style={{ fontSize: 11, opacity: 0.55, marginTop: 6 }}>
                  Toca una serie para copiar peso y reps
                </div>

                {pickHistory.length > 1 && (
                  <>
                    <Button type="link" size="small" style={{ paddingInline: 0, marginTop: 4 }}
                      onClick={() => setShowMoreHistory(v => !v)}>
                      {showMoreHistory ? 'Ocultar' : `Ver sesiones anteriores (${Math.min(pickHistory.length - 1, 5)})`}
                    </Button>
                    {showMoreHistory && pickHistory.slice(1, 6).map(w => (
                      <div key={w.id} style={{ display: 'flex', gap: 8, fontSize: 13,
                        padding: '4px 0', borderTop: '1px solid rgba(128,128,128,.15)' }}>
                        <span style={{ opacity: 0.6, minWidth: 74 }}>
                          {dayjs(w.date).format('ddd DD/MM')}
                        </span>
                        <span>{w.sets.map(s => `${s.weight}×${s.reps}`).join(' · ')}</span>
                      </div>
                    ))}
                  </>
                )}
              </div>
            )}

            <Form form={setForm} layout="vertical" onFinish={addSet} onKeyDown={focusNextOnEnter}>
              <div style={{ display: 'flex', gap: 10 }}>
                <Form.Item name="weight" label={`Peso (${pickExercise.unit || 'kg'})`} style={{ flex: 1, minWidth: 0 }}>
                  <Stepper min={0} step={pickExercise.unit === 'lb' ? 5 : 2.5} />
                </Form.Item>
                <Form.Item name="reps" label="Reps" rules={[{ required: true, message: 'Indica las reps' }]}
                  style={{ flex: 1, minWidth: 0 }}>
                  <Stepper min={1} step={1} inputMode="numeric" />
                </Form.Item>
              </div>
              <Button type="primary" block size="large" icon={<PlusOutlined />}
                onClick={() => setForm.submit()}>
                Añadir serie
              </Button>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 10,
                fontSize: 12, flexWrap: 'wrap' }}>
                <span style={{ opacity: 0.6 }}><ClockCircleOutlined /> Descanso al añadir:</span>
                <Segmented size="small" value={rest.defaultSecs} onChange={rest.setDefaultSecs}
                  options={[60, 90, 120, 180].map(s => ({ value: s, label: s < 120 ? `${s}s` : `${s / 60}m` }))} />
              </div>
            </Form>

            <Divider orientation="left">Series de {pickExercise.name}</Divider>
            {sets.filter(s => s.exercise_id === pickExercise.id).length === 0 ? (
              <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="Sin series aún" />
            ) : (
              sets.filter(s => s.exercise_id === pickExercise.id).map((s, i) => (
                <div key={s.key} style={{ display: 'flex', justifyContent: 'space-between',
                  alignItems: 'center', padding: '8px 0',
                  borderBottom: '1px solid rgba(128,128,128,.15)' }}>
                  <span style={{ opacity: 0.6 }}>Serie {i + 1}</span>
                  <span style={{ fontWeight: 600 }}>
                    {s.weight} kg × {s.reps}
                  </span>
                  <Button type="text" danger size="small" icon={<DeleteOutlined />}
                    onClick={() => setSets(sets.filter(x => x.key !== s.key))} />
                </div>
              ))
            )}

            <Button block size="large" style={{ marginTop: 16 }}
              onClick={() => { setPickExercise(null); setPickGroup(null) }}>
              Añadir otro ejercicio
            </Button>
            <Button type="primary" block size="large" style={{ marginTop: 8 }}
              onClick={() => setPickerOpen(false)}>
              Listo
            </Button>
          </>
        )}
      </Drawer>

      {/* hueco para que la barra del descanso no tape "Finalizar sesión" */}
      {rest.running && <div style={{ height: 72 }} />}
      <RestTimerBar timer={rest} />
      {modalCtx}

      <Modal
        title="Nueva categoría" open={newGroupOpen}
        onCancel={() => setNewGroupOpen(false)} onOk={() => groupForm.submit()}
        okText="Crear" cancelText="Cancelar" destroyOnClose
      >
        <Form form={groupForm} layout="vertical" onFinish={createGroup}
          initialValues={{ color: BRAND }} preserve={false} onKeyDown={focusNextOnEnter}>
          <Form.Item name="name" label="Nombre" rules={[{ required: true }]}>
            <Input placeholder="Ej. Antebrazos" autoFocus />
          </Form.Item>
          <Form.Item name="color" label="Color">
            <ColorPicker />
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        title="Nuevo ejercicio" open={newExOpen}
        onCancel={() => setNewExOpen(false)} onOk={() => exForm.submit()}
        confirmLoading={creatingEx}
        okText="Crear" cancelText="Cancelar" destroyOnClose
      >
        <Form form={exForm} layout="vertical" onFinish={createExercise}
          initialValues={{ unit: 'kg' }} preserve={false} onKeyDown={focusNextOnEnter}>
          <Form.Item name="name" label="Nombre" rules={[{ required: true }]}>
            <Input placeholder="Ej. Press inclinado con mancuernas" autoFocus />
          </Form.Item>
          <Form.Item name="muscle_group_id" label="Grupo muscular" rules={[{ required: true }]}>
            <Select showSearch optionFilterProp="label"
              options={groups.map(g => ({ value: g.id, label: g.name }))} />
          </Form.Item>
          <Form.Item name="unit" label="Unidad">
            <Select options={[{ value: 'kg', label: 'kg' }, { value: 'lb', label: 'lb' }]} />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}
