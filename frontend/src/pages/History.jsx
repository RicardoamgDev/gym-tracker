import { useEffect, useMemo, useState } from 'react'
import { Card, List, Tag, Button, Empty, message, Popconfirm, Collapse, Space } from 'antd'
import { DeleteOutlined, EditOutlined, FileExcelOutlined } from '@ant-design/icons'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { Workouts } from '../api/client.js'
import { startOfWeek, workoutVolume } from '../utils/week.js'
import { LoadingState, ErrorState } from '../components/States.jsx'
import { exportWorkoutsToExcel } from '../utils/exportWorkouts.js'

export default function History() {
  const navigate = useNavigate()
  const [past, setPast] = useState([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [loadingMore, setLoadingMore] = useState(false)
  const [status, setStatus] = useState('loading')
  const [exporting, setExporting] = useState(false)

  // Exporta todas las sesiones, no solo las cargadas en pantalla
  const exportExcel = async () => {
    setExporting(true)
    try {
      const n = await exportWorkoutsToExcel()
      if (n) message.success(`${n} sesiones exportadas`)
      else message.info('No hay sesiones que exportar')
    } catch {
      message.error('No se pudo generar el Excel')
    } finally {
      setExporting(false)
    }
  }

  // Solo lo que NO es de la semana en curso, de 20 en 20
  const fetchPage = (p) => Workouts.list({
    before: startOfWeek().format('YYYY-MM-DD'), page: p, per_page: 20,
  })

  const load = () => {
    setStatus('loading')
    fetchPage(1)
      .then(r => { setPast(r.data); setPage(1); setLastPage(r.last_page); setStatus('ok') })
      .catch(() => setStatus('error'))
  }
  useEffect(load, [])

  const loadMore = () => {
    setLoadingMore(true)
    fetchPage(page + 1)
      .then(r => { setPast(prev => [...prev, ...r.data]); setPage(r.current_page); setLastPage(r.last_page) })
      .catch(() => message.error('No se pudieron cargar más sesiones'))
      .finally(() => setLoadingMore(false))
  }

  // Agrupado por mes, de más reciente a más antiguo
  const byMonth = useMemo(() => {
    const map = new Map()
    for (const w of past) {
      const k = dayjs(w.date).format('YYYY-MM')
      if (!map.has(k)) map.set(k, [])
      map.get(k).push(w)
    }
    return [...map.entries()].sort((a, b) => b[0].localeCompare(a[0]))
  }, [past])

  if (status === 'loading') return <LoadingState rows={2} />
  if (status === 'error') return <ErrorState onRetry={load} />

  if (past.length === 0) {
    return (
      <Card>
        <Empty image={Empty.PRESENTED_IMAGE_SIMPLE}
          description="Aún no hay entrenamientos de semanas anteriores" />
      </Card>
    )
  }

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <Button icon={<FileExcelOutlined />} loading={exporting} onClick={exportExcel}
          style={{ minHeight: 44 }}>
          Exportar a Excel
        </Button>
      </div>
      {byMonth.map(([month, list]) => (
        <Card key={month} title={dayjs(month + '-01').format('MMMM YYYY')}
          extra={<span style={{ opacity: 0.55, fontSize: 12 }}>{list.length} sesiones</span>}>
          <List
            dataSource={list}
            renderItem={w => (
              <List.Item
                actions={[
                  w.type !== 'activity' && (
                    <Button key="e" type="text" size="small" icon={<EditOutlined />}
                      onClick={() => navigate('/log', { state: { editId: w.id } })} />
                  ),
                  <Popconfirm key="d" title="¿Borrar sesión?" onConfirm={async () => {
                    await Workouts.remove(w.id); load(); message.success('Borrado')
                  }}>
                    <Button type="text" danger size="small" icon={<DeleteOutlined />} />
                  </Popconfirm>,
                ].filter(Boolean)}
              >
                <List.Item.Meta
                  title={
                    <span>
                      {w.name || dayjs(w.date).format('DD/MM/YYYY')}
                      {w.user_program_id && w.program_week && (
                        <Tag color="gold" style={{ marginInlineStart: 6 }}>Plan · S{w.program_week}</Tag>
                      )}
                    </span>
                  }
                  description={
                    <Collapse ghost size="small" items={[{
                      key: '1',
                      label: (
                        <span style={{ fontSize: 12 }}>
                          {dayjs(w.date).format('ddd DD/MM')} ·{' '}
                          {w.type === 'activity'
                            ? `Actividad · ${w.duration_minutes ?? 0} min`
                            : <>{w.sets?.length || 0} series · {workoutVolume(w)} kg{w.duration_minutes ? ` · ${w.duration_minutes} min` : ''}</>}
                        </span>
                      ),
                      children: (
                        <div>
                          {(w.sets || []).map((s, i) => (
                            <div key={s.id ?? i} style={{ display: 'flex',
                              justifyContent: 'space-between', padding: '3px 0', fontSize: 13 }}>
                              <span>{s.exercise?.name}</span>
                              <span style={{ opacity: 0.7 }}>{s.weight} kg × {s.reps}</span>
                            </div>
                          ))}
                          {w.notes && (
                            <div style={{ marginTop: 8, opacity: 0.6, fontSize: 12 }}>{w.notes}</div>
                          )}
                        </div>
                      ),
                    }]} />
                  }
                />
              </List.Item>
            )}
          />
        </Card>
      ))}
      {page < lastPage && (
        <Button block loading={loadingMore} onClick={loadMore}>Cargar más sesiones</Button>
      )}
    </Space>
  )
}
