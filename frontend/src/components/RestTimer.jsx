import { useCallback, useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Button, Space, message } from 'antd'
import { ClockCircleOutlined } from '@ant-design/icons'

const KEY = 'gt:rest'                 // { endsAt } del descanso en curso
const DEFAULT_KEY = 'gt:rest-default' // duración elegida por el usuario (s)

const read = (k, fallback) => {
  try { return JSON.parse(localStorage.getItem(k)) ?? fallback } catch { return fallback }
}
const write = (k, v) => {
  try { v == null ? localStorage.removeItem(k) : localStorage.setItem(k, JSON.stringify(v)) } catch { /* sin storage */ }
}

/**
 * Temporizador de descanso. Se guarda la hora de fin (no los segundos que
 * quedan), así sobrevive a cambiar de pestaña o de pantalla y no se desfasa
 * aunque el navegador frene los intervalos en segundo plano.
 */
export function useRestTimer() {
  // Un descanso que ya terminó mientras estabas en otra pantalla no se avisa tarde
  const [endsAt, setEndsAt] = useState(() => {
    const t = read(KEY, null)?.endsAt ?? null
    return t && t > Date.now() ? t : null
  })
  const [defaultSecs, setDefaultSecsState] = useState(() => read(DEFAULT_KEY, 90))
  const [now, setNow] = useState(Date.now())
  const audio = useRef(null)

  useEffect(() => {
    if (!endsAt) return
    const id = setInterval(() => setNow(Date.now()), 250)
    return () => clearInterval(id)
  }, [endsAt])

  const remaining = endsAt ? Math.max(0, Math.ceil((endsAt - now) / 1000)) : 0

  const setEnd = (t) => { setEndsAt(t); setNow(Date.now()); write(KEY, t ? { endsAt: t } : null) }

  // Fin del descanso: vibración + doble pitido + aviso
  useEffect(() => {
    if (!endsAt || remaining > 0) return
    setEnd(null)
    try { navigator.vibrate?.([250, 120, 250]) } catch { /* no soportado */ }
    try {
      const ctx = audio.current
      if (ctx) {
        ;[0, 0.3].forEach(offset => {
          const osc = ctx.createOscillator()
          const gain = ctx.createGain()
          osc.frequency.value = 880
          gain.gain.value = 0.15
          osc.connect(gain).connect(ctx.destination)
          osc.start(ctx.currentTime + offset)
          osc.stop(ctx.currentTime + offset + 0.18)
        })
      }
    } catch { /* sin audio */ }
    message.info('¡Descanso terminado! A por la siguiente serie')
  }, [endsAt, remaining])

  // Se llama desde un toque del usuario: es cuando el navegador permite crear audio
  const start = useCallback((secs) => {
    try {
      audio.current ??= new (window.AudioContext || window.webkitAudioContext)()
      audio.current.resume?.()
    } catch { /* sin audio */ }
    setEnd(Date.now() + (secs ?? defaultSecs) * 1000)
  }, [defaultSecs])

  const add = (delta) => {
    if (!endsAt) return
    setEnd(Math.max(Date.now() + 1000, endsAt + delta * 1000))
  }
  const stop = () => setEnd(null)
  const setDefaultSecs = (s) => { setDefaultSecsState(s); write(DEFAULT_KEY, s) }

  return { running: !!endsAt, remaining, start, add, stop, defaultSecs, setDefaultSecs }
}

const fmt = (s) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`

// Barra fija abajo, por encima del panel de series, mientras corre el descanso.
// Va en un portal a <body>: dentro del layout hay contenedores con transform
// (animaciones) que convierten position:fixed en relativo a ellos.
export function RestTimerBar({ timer }) {
  if (!timer.running) return null
  return createPortal(
    <div style={{
      // por encima de la barra de navegación inferior del móvil (~50px)
      position: 'fixed', left: 12, right: 12, bottom: 'calc(62px + env(safe-area-inset-bottom))',
      zIndex: 1100, display: 'flex', alignItems: 'center', justifyContent: 'space-between',
      gap: 8, padding: '10px 14px', borderRadius: 14,
      background: 'var(--gt-rest-bg, #111827)', color: '#fff',
      boxShadow: '0 8px 24px rgba(0,0,0,.35)', maxWidth: 520, margin: '0 auto',
    }}>
      <span style={{ fontSize: 22, fontWeight: 800, fontVariantNumeric: 'tabular-nums' }}>
        <ClockCircleOutlined style={{ marginRight: 8, opacity: 0.7 }} />
        {fmt(timer.remaining)}
      </span>
      <Space size={6}>
        <Button size="small" ghost onClick={() => timer.add(-15)}>−15</Button>
        <Button size="small" ghost onClick={() => timer.add(15)}>+15</Button>
        <Button size="small" type="primary" onClick={timer.stop}>Saltar</Button>
      </Space>
    </div>,
    document.body,
  )
}
