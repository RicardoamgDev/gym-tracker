import { useEffect, useMemo, useState } from 'react'
import { Button, Card, Col, Collapse, List, Row, Segmented, Space, Tag, Tooltip, Typography } from 'antd'
import { useNavigate, useParams } from 'react-router-dom'
import { Program, ProgramTemplates } from '../api/client.js'
import { LoadingState, ErrorState } from '../components/States.jsx'
import RichText from '../components/program/RichText.jsx'
import PrescriptionList from '../components/program/PrescriptionList.jsx'
import ActivateModal from '../components/program/ActivateModal.jsx'

const WEEKDAY = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo']

export default function ProgramTemplateDetail() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [tpl, setTpl] = useState(null)
  const [current, setCurrent] = useState(null)
  const [error, setError] = useState(false)
  const [block, setBlock] = useState(1)
  const [activateOpen, setActivateOpen] = useState(false)

  const load = () => {
    setError(false)
    Promise.all([ProgramTemplates.get(id), Program.current()])
      .then(([t, c]) => { setTpl(t); setCurrent(c) })
      .catch(() => setError(true))
  }
  useEffect(load, [id])

  // Semanas de cada bloque dentro del macrociclo: "Semanas 1-4"
  const ranges = useMemo(() => {
    let start = 0
    return (tpl?.blocks ?? []).map(b => { const r = [start + 1, start + b.weeks]; start += b.weeks; return r })
  }, [tpl])

  if (error) return <ErrorState onRetry={load} />
  if (!tpl) return <LoadingState rows={3} />

  const blockId = tpl.blocks.find(b => b.position === block)?.id

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Card>
        <Typography.Title level={4} style={{ marginTop: 0 }}>{tpl.name}</Typography.Title>
        <p style={{ opacity: 0.75 }}>{tpl.description}</p>
        <Space wrap>
          <Tooltip title={current ? 'Ya tienes un plan activo o en pausa' : null}>
            <Button type="primary" size="large" disabled={!!current} onClick={() => setActivateOpen(true)}>Activar</Button>
          </Tooltip>
          {current && <Button onClick={() => navigate('/program')}>Ver mi plan</Button>}
        </Space>
      </Card>

      <Row gutter={[16, 16]}>
        {tpl.blocks.map((b, i) => (
          <Col xs={24} md={8} key={b.id}>
            <Card size="small" title={`${b.position}. ${b.name}`} extra={<Tag>Semanas {ranges[i][0]}-{ranges[i][1]}</Tag>}>
              <div style={{ fontWeight: 600, marginBottom: 6 }}>{b.goal}</div>
              <div style={{ opacity: 0.75, fontSize: 13 }}>{b.note}</div>
              {b.deload_week && <div style={{ opacity: 0.6, fontSize: 12, marginTop: 6 }}>Semana {b.deload_week}: descarga</div>}
            </Card>
          </Col>
        ))}
      </Row>

      <Card title="Semana tipo"
        extra={<Segmented value={block} onChange={setBlock}
          options={tpl.blocks.map(b => ({ value: b.position, label: `Bloque ${b.position}` }))} />}>
        <Collapse ghost items={tpl.days.map(d => ({
          key: d.id,
          label: <span><b>{WEEKDAY[d.weekday]}</b> · {d.name}{d.description ? <span style={{ opacity: 0.6 }}> — {d.description}</span> : null}</span>,
          collapsible: d.kind === 'rest' ? 'disabled' : undefined,
          children: <PrescriptionList raw items={d.items.filter(it => it.template_block_id === blockId)} />,
        }))} />
      </Card>

      <Collapse items={[{
        key: 'why',
        label: <b>Por qué este programa</b>,
        children: (
          <>
            <RichText text={tpl.rationale} />
            <List size="small" header={<b>Objetivo de cada bloque</b>} dataSource={tpl.blocks}
              renderItem={b => <List.Item><span><b>{b.name}:</b> {b.note}</span></List.Item>} />
          </>
        ),
      }]} />

      <ActivateModal template={tpl} open={activateOpen} onClose={() => setActivateOpen(false)} />
    </Space>
  )
}
