<script setup lang="ts">
import { computed, defineAsyncComponent, h, onMounted, onUnmounted, ref, watch } from 'vue'
import { LogOut, RefreshCw, SunMoon } from '@lucide/vue'
import { checkSession } from './access/session'
import { useChat } from './chat/store'
import AppearanceSettings from './appearance/AppearanceSettings.vue'
import SettingsWindows from './settings/SettingsWindows.vue'
import BrandLogo from './workspace/BrandLogo.vue'
import ContentLoading from './workspace/ContentLoading.vue'
import ProjectSelector from './workspace/ProjectSelector.vue'
import WorkspaceNavigation, { type Destination } from './workspace/WorkspaceNavigation.vue'
import type { Project } from './workspace/project'
import { usePullToRefresh } from './workspace/usePullToRefresh'
import { useWorkspaceBack } from './workspace/useWorkspaceBack'

function loadingScreen(label: string) {
  return {
    delay: 0,
    loadingComponent: () => h(ContentLoading, { label }),
    errorComponent: () => h('div', { class: 'loading', role: 'alert' }, [
      'Não foi possível abrir a tela.',
      h('button', { class: 'suggest', onClick: () => { if (discardDrafts()) location.reload() } }, 'Recarregar página'),
    ]),
  }
}
const DiscoveryPilot = defineAsyncComponent({
  loader: () => import('./workspace/DiscoveryPilot.vue'),
  ...loadingScreen('Abrindo o piloto…'),
})
const ProjectBriefing = defineAsyncComponent({
  loader: () => import('./workspace/ProjectBriefing.vue'),
  ...loadingScreen('Abrindo o Briefing…'),
})
const pilot = ['/piloto', '/discovery'].includes(location.pathname.replace(/\/+$/, ''))
const pilotView = ref<InstanceType<typeof DiscoveryPilot>>()
const briefingView = ref<InstanceType<typeof ProjectBriefing>>()
const settings = ref<InstanceType<typeof SettingsWindows>>()
const selector = ref<InstanceType<typeof ProjectSelector>>()
const navigation = ref<InstanceType<typeof WorkspaceNavigation>>()
const desktop = matchMedia('(min-width: 1024px)')
const tablet = matchMedia('(min-width: 640px)')
const layout = ref(getLayout())
const viewport = window.visualViewport
const workspaceLimit = ref<string>()
const useDrawer = computed(() => layout.value !== 'desktop')
const drawer = ref(false)
const chat = useChat()
const projects = ref<Project[]>()
const projectId = ref(pilot ? null : new URLSearchParams(location.search).get('project'))
const project = computed(() => projects.value?.find(item => item.id === projectId.value))
const projectRevision = ref(0)
const failed = ref(false)
const reloading = ref(false)

useWorkspaceBack(() => {
  if (settings.value?.toolBack()) return
  if (settings.value?.active === 'briefing' && briefingView.value?.goBack()) return
  if (!settings.value?.goBack()) pilotView.value?.goBack()
}, () => !!settings.value?.toolHandlesBack)

function beforeUnload(event: BeforeUnloadEvent) {
  event.preventDefault()
  event.returnValue = true
}
watch(() => settings.value?.editorDirty, (dirty, _, cleanup) => {
  if (!dirty) return
  window.addEventListener('beforeunload', beforeUnload)
  cleanup(() => window.removeEventListener('beforeunload', beforeUnload))
})

async function logout(event: MouseEvent) {
  if (!settings.value?.editorDirty) return
  event.preventDefault()
  if (await settings.value.protect('sair do MadHive')) document.querySelector<HTMLFormElement>('#logout')?.requestSubmit()
}

function discardDrafts() {
  if (!chat.hasDrafts && !pilotView.value?.hasDrafts && !settings.value?.hasDrafts) return true
  if (!window.confirm('Sair desta página e descartar as alterações pendentes?')) return false
  window.removeEventListener('beforeunload', beforeUnload)
  return true
}
const { progress, start, move, end, cancel } = usePullToRefresh(() => {
  if (reloading.value || !discardDrafts()) return
  reloading.value = true
  window.location.reload()
})

async function loadProjects() {
  failed.value = false
  try {
    const response = await fetch('/api/projects', { headers: { Accept: 'application/json' } })
    checkSession(response)
    if (!response.ok) throw new Error()
    projects.value = await response.json()
    if (projectId.value && !project.value) select(null)
  } catch {
    failed.value = true
  }
}

async function select(id: string | null) {
  const url = id ? '/?project=' + encodeURIComponent(id) : '/'
  if (pilot) {
    if (discardDrafts()) location.assign(url)
    return
  }
  if (id !== projectId.value && settings.value?.editorDirty
    && !await settings.value.protect(id ? 'trocar de projeto' : 'fechar o projeto')) return
  projectId.value = id
  history.replaceState(history.state, '', url)
}

function updateCatalog(entries: Project[], moved?: string) {
  projects.value = entries
  if (projectId.value && !project.value) select(null)
  else if (moved && moved === projectId.value) projectRevision.value++
}

function navigate(destination: Destination) {
  if (destination === 'closeProject') select(null)
  else settings.value?.open(destination)
}

function getLayout(): 'phone' | 'tablet' | 'desktop' {
  return desktop.matches ? 'desktop' : tablet.matches ? 'tablet' : 'phone'
}
function resize() {
  layout.value = getLayout()
  // No celular, a área visível pode ser menor que 100dvh. Preserve o zoom por gesto.
  workspaceLimit.value = layout.value === 'phone' && viewport?.scale === 1 && viewport.height > 0
    ? `calc(${viewport.height}px - var(--topbar-height))`
    : undefined
}
onMounted(() => {
  resize()
  loadProjects()
  desktop.addEventListener('change', resize)
  tablet.addEventListener('change', resize)
  viewport?.addEventListener('resize', resize)
  window.addEventListener('pageshow', resize)
})
onUnmounted(() => {
  desktop.removeEventListener('change', resize)
  tablet.removeEventListener('change', resize)
  viewport?.removeEventListener('resize', resize)
  window.removeEventListener('pageshow', resize)
})
</script>

<template>
  <header class="topbar" data-theme="dark"
    @touchstart.passive="start" @touchmove="move" @touchend="end" @touchcancel="cancel">
    <button v-if="useDrawer" type="button" class="menu-launch" aria-label="Abrir menu" aria-controls="navigation"
      aria-haspopup="dialog" :aria-expanded="drawer" @click="navigation?.open()">
      <BrandLogo />
    </button>
    <BrandLogo v-else />
    <div class="spacer"></div>
    <button class="icon" title="Aparência" aria-label="Aparência" popovertarget="appearance">
      <SunMoon :size="19" />
    </button>
    <button type="submit" form="logout" class="icon" @click="logout" aria-label="Sair" title="Sair"><LogOut :size="18" /></button>
    <ProjectSelector ref="selector" :projects="projects ?? []" :pending="!projects && !failed" :selected="project" @select="select" />
  </header>
  <div v-if="progress || reloading" class="pull-refresh" role="status"
    :class="{ ready: progress === 1, reloading }" :style="{ '--progress': progress }">
    <RefreshCw :size="16" aria-hidden="true" />
    {{ reloading ? 'Recarregando…' : progress === 1 ? 'Solte para recarregar' : 'Puxe para recarregar' }}
  </div>
  <AppearanceSettings />
  <div class="workspace" :style="{ maxHeight: workspaceLimit }">
    <WorkspaceNavigation ref="navigation" :use-drawer="useDrawer" :project="project"
      :window-category="settings?.category" @drawer="drawer = $event" @navigate="navigate" />
    <SettingsWindows ref="settings" :layout="layout" :projects="projects" :current-project="project?.id"
      :project-revision="projectRevision" :pilot="pilot" :failed="failed" @select-project="selector?.open()"
      @retry="loadProjects" @catalog="updateCatalog">
      <template #briefing>
        <ProjectBriefing v-if="project" ref="briefingView" :key="project.id + ':' + projectRevision" :project="project" />
      </template>
      <DiscoveryPilot v-if="pilot" ref="pilotView" />
      <main v-else aria-label="Área de trabalho">
        <div v-if="failed" class="loading" role="alert">
          Não foi possível carregar os projetos.
          <button class="suggest" @click="loadProjects">Tentar novamente</button>
        </div>
        <ContentLoading v-else-if="!projects" label="Carregando projetos…" />
      </main>
    </SettingsWindows>
  </div>
</template>
