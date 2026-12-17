import { useState } from 'react'
import { DatePicker, Form, Modal, Select, message } from 'antd'
import dayjs from 'dayjs'
import { Program } from '../../api/client.js'
import { mondayOf } from '../../utils/program.js'

export default function MoveMacroModal({ program, open, onClose, onDone }) {
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const notStarted = program.state.status === 'not_started'
  const currentMacro = program.state.position?.macro ?? 0
  const macros = Array.from({ length: program.template.macro_count }, (_, i) => i + 1)
    .filter(m => (m === 1 ? notStarted : m > currentMacro))

  const submit = async (v) => {
    setSaving(true)
    try {
      await Program.move({ macro: v.macro, start_date: v.start_date.format('YYYY-MM-DD') })
      message.success('Macrociclo movido')
      onDone()
    } catch (e) {
      const errs = e.response?.data?.errors
      message.error((errs && Object.values(errs)[0][0]) || e.response?.data?.message || 'No se pudo mover')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Modal open={open} title="Mover un macrociclo" okText="Mover" cancelText="Cancelar"
      onCancel={onClose} onOk={() => form.submit()} confirmLoading={saving} destroyOnClose>
      <p style={{ opacity: 0.7 }}>Los macrociclos siguientes se corren con él. Solo se pueden mover los que aún no empezaron.</p>
      <Form form={form} layout="vertical" onFinish={submit} initialValues={{ macro: macros[0] }}>
        <Form.Item name="macro" label="Macrociclo" rules={[{ required: true }]}>
          <Select options={macros.map(m => ({ value: m, label: `Macrociclo ${m}` }))} />
        </Form.Item>
        <Form.Item name="start_date" label="Nuevo lunes de inicio" rules={[{ required: true, message: 'Elige la fecha' }]}>
          <DatePicker format="DD/MM/YYYY" style={{ width: '100%' }} inputReadOnly
            disabledDate={d => d.day() !== 1 || !d.isAfter(mondayOf(dayjs()), 'day')} />
        </Form.Item>
      </Form>
    </Modal>
  )
}
