import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import './styles.css'
import App from './App'
import { BASIS } from './basis'

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <BrowserRouter basename={BASIS || undefined}>
      <App />
    </BrowserRouter>
  </StrictMode>,
)
