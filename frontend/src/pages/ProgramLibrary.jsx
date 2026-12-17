import { useEffect, useState } from 'react'
import { Alert, Button, Card, Col, Row, Space, Tag } from 'antd'
import { useNavigate } from 'react-router-dom'
import { Program, ProgramTemplates } from '../api/client.js'
import { LoadingState, ErrorState } from '../components/States.jsx'

export default function ProgramLibrary() {
  const navigate = useNavigate()
  const [list, setList] = useState(null)
  const [current, setCurrent] = useState(null)
  const [error, setError] = useState(false)

  const load = () => {
    setError(false)
    Promise.all([ProgramTemplates.list(), Program.current()])
      .then(([l, c]) => { setList(l); setCurrent(c) })
      .catch(() => setError(true))
  }
  useEffect(load, [])

  if (error) return <ErrorState onRetry={load} />
  if (!list) return <LoadingState rows={2} />

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      {current && (
        <Alert type="info" showIcon message={`Tienes un plan: ${current.template.name}`}
          action={<Button size="small" onClick={() => navigate('/program')}>Ver mi plan</Button>} />
      )}
      <Row gutter={[16, 16]}>
        {list.map(t => (
          <Col xs={24} md={12} key={t.id}>
            <Card title={<span style={{ whiteSpace: 'normal' }}>{t.name}</span>}
              actions={[<Button key="d" type="link" onClick={() => navigate(`/programs/${t.id}`)}>Ver detalle</Button>]}>
              <p style={{ opacity: 0.75, marginTop: 0 }}>{t.description}</p>
              <Space wrap>
                <Tag>{t.total_weeks} semanas</Tag>
                <Tag>{t.macro_count} macrociclos de {t.weeks_per_macro}</Tag>
                <Tag>{t.training_days_count} días por semana</Tag>
              </Space>
            </Card>
          </Col>
        ))}
      </Row>
    </Space>
  )
}
