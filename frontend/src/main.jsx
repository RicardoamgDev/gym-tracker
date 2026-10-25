import React from 'react'
import ReactDOM from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import { ConfigProvider } from 'antd'
import esES from 'antd/locale/es_ES'
import dayjs from 'dayjs'
import 'dayjs/locale/es'
import 'antd/dist/reset.css'
import './index.css'
import App from './App.jsx'
import { AuthProvider } from './context/AuthContext.jsx'
import { ThemeModeProvider, useThemeMode } from './context/ThemeContext.jsx'

// Días y meses en español ("dom 18/10", "octubre 2026") en toda la app
dayjs.locale('es')
import { lightTheme, darkTheme } from './theme/tokens.js'

function ThemedApp() {
  const { isDark } = useThemeMode()
  return (
    <ConfigProvider locale={esES} theme={isDark ? darkTheme : lightTheme}>
      <AuthProvider>
        <App />
      </AuthProvider>
    </ConfigProvider>
  )
}

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <BrowserRouter>
      <ThemeModeProvider>
        <ThemedApp />
      </ThemeModeProvider>
    </BrowserRouter>
  </React.StrictMode>,
)
