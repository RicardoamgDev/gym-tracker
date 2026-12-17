import { useEffect, useState } from 'react'
import { Button, Card, Space, Tag, message } from 'antd'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { Program } from '../../api/client.js'
import PrescriptionList from './PrescriptionList.jsx'

// Sesión sugerida del día. Sin plan activo no renderiza nada: el Resumen queda igual.
export default function TodayCard() {
  const navigate = useNavigate()
  const [today, setToday] = useState(null)
  const [busy, setBusy] = useState(false)

  const load = () => Program.today().then(setToday).catch(() => setToday(null))
  useEffect(() => { load() }, [])

  if (!today || today.status === 'off') return null

  const pos = today.position
  const resume = async () => {
    setBusy(true)
    try { await Program.resume(); message.success('Plan retomado'); await load() }
    catch (e) { message.error(e.response?.data?.message || 'No se pudo retomar') }
    finally { setBusy(false) }
  }

  const tags = pos && !pos.is_transition && (
    <Space size={4} wrap>
      <Tag>Semana {pos.plan_week}</Tag>
      <Tag color={pos.is_deload ? 'blue' : 'default'}>{pos.is_deload ? 'Descarga' : 'Carga'}</Tag>
      {pos.is_test && <Tag color="gold">Test</Tag>}
    </Space>
  )

  let title = 'Hoy'
  let body = null
  switch (today.status) {
    case 'session':
      title = `Hoy · ${today.day.name}`
      body = (
        <>
          <PrescriptionList items={today.items} />
          {today.workout_id ? (
            <Space style={{ marginTop: 12 }}>
              <Tag color="green">Ya registraste esta sesión</Tag>
              <Button onClick={() => navigate('/history')}>Ver historial</Button>
            </Space>
          ) : (
            <Space wrap style={{ marginTop: 12 }}>
              <Button type="primary" size="large" onClick={() => navigate('/log?plan=1')}>Usar sesión sugerida</Button>
              <Button size="large" onClick={() => navigate('/log')}>Registrar sesión libre</Button>
            </Space>
          )}
        </>
      )
      break
    case 'rest':
      body = 'Hoy toca descanso.'
      break
    case 'transition':
      body = 'Semana de transición: actividad libre, sin cargas pesadas.'
      break
    case 'paused':
      body = (
        <Space wrap>
          <span>Tu plan está en pausa.</span>
          <Button type="primary" loading={busy} onClick={resume}>Retomar</Button>
        </Space>
      )
      break
    case 'not_started':
      body = `Tu plan empieza el lunes ${dayjs(today.start_date).format('DD/MM')}.`
      break
    case 'finished':
      body = 'Terminaste el plan. Puedes reiniciarlo o desactivarlo desde "Mi plan".'
      break
    default:
      return null
  }

  return (
    <Card title={title} style={{ marginBottom: 16 }}
      extra={<Space>{tags}<Button type="link" onClick={() => navigate('/program')}>Mi plan</Button></Space>}>
      {body}
    </Card>
  )
}
