import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import '../css/app.css'
import Workspace from './Workspace.vue'
import { revalidateSession } from './access/session'

// Revalida a sessão se o navegador restaurar uma tela anterior à saída.
window.addEventListener('pageshow', event => {
  if (event.persisted) void revalidateSession()
})

createApp(Workspace)
  .use(createPinia())
  .use(createI18n({ legacy: false, locale: 'pt-BR', fallbackLocale: 'pt-BR' }))
  .mount('#app')
