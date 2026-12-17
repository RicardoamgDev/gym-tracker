// Párrafos separados por línea en blanco, **negrita** y *cursiva* (sin librería de markdown)
export default function RichText({ text }) {
  return (text || '').split(/\n\s*\n/).map((p, i) => (
    <p key={i} style={{ margin: '0 0 12px', lineHeight: 1.6 }}>
      {p.split(/(\*\*[^*]+\*\*)/).map((seg, j) => (seg.startsWith('**')
        ? <b key={j}>{seg.slice(2, -2)}</b>
        : seg.replace(/\*([^*]+)\*/g, '$1')))}
    </p>
  ))
}
