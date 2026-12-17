import { useEffect, useState } from 'react'
import { DatePicker, Form, InputNumber, Modal, Spin, message } from 'antd'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { ExerciseMaxes, Program } from '../../api/client.js'
import { mondayOf, nextMonday } from '../../utils/program.js'

function hint(r) {
  if (r.one_rm != null) return `Último registrado: ${r.one_rm} kg (${dayjs(r.measured_on).format('DD/MM/YYYY')})`
  if (r.epley != null) return 'Estimado con Epley desde tu historial'
  return 'Sin datos: escríbelo'
}

export default function ActivateModal({ template, open, onClose }) {
  const navigate = useNavigate()
  const [form] = Form.useForm()
  const [rows, setRows] = useState(null)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    if (!open) return
    setRows(null)
    // El Form se monta cuando llegan las filas: los valores van en initialValues
    ExerciseMaxes.list({ template_id: template.id }).then(setRows)
      .catch(() => { message.error('No se pudieron cargar tus 1RM'); setRows([]) })
  }, [open])

  const submit = async (v) => {
    setSaving(true)
    try {
      await Program.activate({
        template_id: template.id,
        start_date: v.start_date.format('YYYY-MM-DD'),
        maxes: rows.map((r, i) => ({ exercise_name: r.exercise_name, one_rm: v.maxes?.[i] })).filter(m => m.one_rm),
      })
      message.success('Plan activado')
      navigate('/program')
    } catch (e) {
      const errs = e.response?.data?.errors
      message.error((errs && Object.values(errs)[0][0]) || e.response?.data?.message || 'No se pudo activar')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Modal open={open} title={`Activar: ${template.name}`} okText="Activar" cancelText="Cancelar"
      onCancel={onClose} onOk={() => form.submit()} confirmLoading={saving} destroyOnClose>
      {!rows ? <Spin /> : (
        <Form form={form} layout="vertical" preserve={false} onFinish={submit}
          initialValues={{ start_date: nextMonday(), maxes: rows.map(r => r.one_rm ?? r.epley ?? null) }}>
          <Form.Item name="start_date" label="Empieza el lunes" rules={[{ required: true, message: 'Elige la fecha' }]}>
            <DatePicker format="DD/MM/YYYY" style={{ width: '100%' }} inputReadOnly
              disabledDate={d => d.day() !== 1 || d.isBefore(mondayOf(dayjs()), 'day')} />
          </Form.Item>
          <div style={{ marginBottom: 8, fontWeight: 600 }}>Tus 1RM (kg)</div>
          {rows.map((r, i) => (
            <Form.Item key={r.exercise_name} name={['maxes', i]} label={r.exercise_name} extra={hint(r)}>
              <InputNumber min={1} max={1000} step={2.5} inputMode="decimal" style={{ width: '100%' }} />
            </Form.Item>
          ))}
        </Form>
      )}
    </Modal>
  )
}
