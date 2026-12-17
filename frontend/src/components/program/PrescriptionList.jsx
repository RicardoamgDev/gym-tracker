import { List, Tag } from 'antd'
import { prescriptionLine, templateItemLine, ROLE_LABEL } from '../../utils/program.js'

// items: prescripciones calculadas, o ítems de plantilla con raw = true
export default function PrescriptionList({ items, raw = false }) {
  return (
    <List size="small" dataSource={items} rowKey={it => it.template_item_id ?? it.id}
      renderItem={it => (
        <List.Item style={{ paddingInline: 0 }}>
          <div style={{ width: '100%' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
              <b>
                {it.exercise_name}
                {it.note && <span style={{ opacity: 0.6, fontWeight: 400 }}> · {it.note}</span>}
              </b>
              {ROLE_LABEL[it.role] && <Tag style={{ marginInlineEnd: 0 }}>{ROLE_LABEL[it.role]}</Tag>}
            </div>
            <div style={{ opacity: 0.75, fontSize: 13 }}>{raw ? templateItemLine(it) : prescriptionLine(it)}</div>
          </div>
        </List.Item>
      )} />
  )
}
