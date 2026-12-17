import { useEffect, useState } from 'react'
import { Button, Card, Collapse, Descriptions, Popconfirm, Space, Tag, Tooltip, message } from 'antd'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { Program } from '../api/client.js'
import { LoadingState, ErrorState } from '../components/States.jsx'
import PrescriptionList from '../components/program/PrescriptionList.jsx'
import MoveMacroModal from '../components/program/MoveMacroModal.jsx'
import { STATUS_LABEL, positionLabel, movableMacros } from '../utils/program.js'

function dayStatus(d) {
  if (d.day.kind === 'rest') return <Tag>Descanso</Tag>
  if (d.workout_id) return <Tag color="green">Hecha</Tag>
  if (d.date && dayjs(d.date).isBefore(dayjs(), 'day')) return <Tag color="orange">No hecha</Tag>
  return <Tag color="blue">Pendiente</Tag>
}

export default function ActiveProgram() {
  const navigate = useNavigate()
  const [program, setProgram] = useState(undefined)
  const [week, setWeek] = useState(null)
  const [error, setError] = useState(false)
  const [busy, setBusy] = useState(false)
  const [moveOpen, setMoveOpen] = useState(false)

  const load = async () => {
    setError(false)
    try {
      const p = await Program.current()
      if (!p) { navigate('/programs', { replace: true }); return }
      setProgram(p)
      const n = p.state.position?.plan_week
      setWeek(n ? await Program.week(n) : null)
    } catch {
      setError(true)
    }
  }
  useEffect(() => { load() }, [])

  const act = (fn, ok, after) => async () => {
    setBusy(true)
    try { await fn(); message.success(ok); after ? after() : await load() }
    catch (e) { message.error(e.response?.data?.message || 'No se pudo completar') }
    finally { setBusy(false) }
  }

  if (error) return <ErrorState onRetry={load} />
  if (!program) return <LoadingState rows={3} />

  const { state, template } = program
  const pos = state.position
  const status = program.status === 'paused' ? 'paused' : state.status
  const active = program.status === 'active'
  const canMove = movableMacros(program).length > 0

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Card title={template.name} extra={<Tag color={status === 'paused' ? 'orange' : 'green'}>{STATUS_LABEL[status]}</Tag>}>
        <Descriptions size="small" column={{ xs: 1, md: 2 }} items={[
          { key: 'w', label: 'Semana del plan', children: status === 'not_started' ? `Empieza el lunes ${dayjs(program.start_date).format('DD/MM')}`
            : status === 'paused' ? (pos ? `En pausa en la semana ${pos.plan_week}` : 'En pausa')
              : pos ? `${pos.plan_week} de ${program.total_weeks}` : '—' },
          { key: 'p', label: 'Posición', children: positionLabel(pos, template.blocks) || '—' },
          { key: 't', label: 'Tipo de semana', children: !pos ? '—' : pos.is_transition ? 'Transición' : pos.is_deload ? (pos.is_test ? 'Descarga + test' : 'Descarga') : 'Carga' },
          { key: 's', label: 'Inicio', children: dayjs(program.start_date).format('DD/MM/YYYY') },
        ]} />
        <Space wrap style={{ marginTop: 16 }}>
          {active && <Button loading={busy} onClick={act(Program.pause, 'Plan en pausa')}>Pausar</Button>}
          {program.status === 'paused' && <Button type="primary" loading={busy} onClick={act(Program.resume, 'Plan retomado')}>Retomar</Button>}
          {active && state.status === 'active' && (
            <Popconfirm title="¿Saltar al siguiente bloque?" description="Lo que queda de este bloque se omite."
              okText="Saltar" cancelText="Cancelar" onConfirm={act(Program.skipBlock, 'Saltaste al siguiente bloque')}>
              <Button disabled={busy}>Saltar al siguiente bloque</Button>
            </Popconfirm>
          )}
          {active && (
            <Tooltip title={canMove ? null : 'No queda ningún macrociclo por mover'}>
              <Button disabled={busy || !canMove} onClick={() => setMoveOpen(true)}>Mover macrociclo</Button>
            </Tooltip>
          )}
          <Popconfirm title="¿Reiniciar desde la semana 1?" description="Empieza de nuevo este lunes. Tus sesiones anteriores se conservan."
            okText="Reiniciar" cancelText="Cancelar" onConfirm={act(Program.restart, 'Plan reiniciado')}>
            <Button disabled={busy}>Reiniciar</Button>
          </Popconfirm>
          <Popconfirm title="¿Desactivar el plan?" description="Tus sesiones y su historial se conservan; solo dejan de estar vinculadas al plan."
            okText="Desactivar" okButtonProps={{ danger: true }} cancelText="Cancelar"
            onConfirm={act(Program.deactivate, 'Plan desactivado', () => navigate('/programs'))}>
            <Button danger disabled={busy}>Desactivar</Button>
          </Popconfirm>
        </Space>
      </Card>

      {week && (
        <Card title={`Semana ${week.plan_week}`}>
          <Collapse ghost items={week.days.map(d => ({
            key: d.day.id,
            label: (
              <Space wrap>
                <b>{d.date ? dayjs(d.date).format('ddd DD/MM') : ''}</b>
                <span>{d.day.name}</span>
                {dayStatus(d)}
              </Space>
            ),
            collapsible: d.items.length ? undefined : 'disabled',
            children: <PrescriptionList items={d.items} />,
          }))} />
        </Card>
      )}

      <MoveMacroModal program={program} open={moveOpen} onClose={() => setMoveOpen(false)}
        onDone={() => { setMoveOpen(false); load() }} />
    </Space>
  )
}
