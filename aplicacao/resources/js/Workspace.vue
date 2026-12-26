<script setup lang="ts">
import { computed, defineAsyncComponent, h, onMounted, onUnmounted, ref } from 'vue'
import { LogOut, RefreshCw, SunMoon } from '@lucide/vue'
import { checkSession } from './access/session'
import AppearanceSettings from './appearance/AppearanceSettings.vue'
import SettingsWindows from './settings/SettingsWindows.vue'
import BrandLogo from './workspace/BrandLogo.vue'
import ContentLoading from './workspace/ContentLoading.vue'
import ProjectSelector from './workspace/ProjectSelector.vue'
import WorkspaceNavigation, { type Destination } from './workspace/WorkspaceNavigation.vue'
import type { Project } from './workspace/project'
import { usePullToRefresh } from './workspace/usePullToRefresh'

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
const settings = ref<InstanceType<typeof SettingsWindows>>()
const navigation = ref<InstanceType<typeof WorkspaceNavigation>>()
const desktop = matchMedia('(min-width: 1024px)')
const tablet = matchMedia('(min-width: 640px)')
const layout = ref(getLayout())
const useDrawer = computed(() => layout.value !== 'desktop')
const drawer = ref(false)
const projects = ref<Project[]>()
const projectId = ref(pilot ? null : new URLSearchParams(location.search).get('project'))
const project = computed(() => projects.value?.find(item => item.id === projectId.value))
const briefingRevision = ref(0)
const showBriefing = ref(false)
const failed = ref(false)
const reloading = ref(false)

function discardDrafts() {
  return (!pilotView.value?.hasDrafts && !settings.value?.hasDrafts)
    || window.confirm('Sair desta página e descartar as alterações pendentes?')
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

function select(id: string | null) {
  const url = id ? '/?project=' + encodeURIComponent(id) : '/'
  if (pilot) {
    if (discardDrafts()) location.assign(url)
    return
  }
  showBriefing.value = false
  projectId.value = id
  history.replaceState(null, '', url)
}

function updateCatalog(entries: Project[], moved?: string) {
  projects.value = entries
  if (projectId.value && !project.value) select(null)
  else if (moved && moved === projectId.value) briefingRevision.value++
}

function navigate(destination: Destination) {
  switch (destination) {
    case 'projects':
    case 'executor': settings.value?.open(destination); break
    case 'briefing':
      settings.value?.minimize()
      showBriefing.value = true
      break
    case 'closeProject': select(null); break
  }
}

function getLayout(): 'phone' | 'tablet' | 'desktop' {
  return desktop.matches ? 'desktop' : tablet.matches ? 'tablet' : 'phone'
}
function resize() { layout.value = getLayout() }
onMounted(() => {
  loadProjects()
  desktop.addEventListener('change', resize)
  tablet.addEventListener('change', resize)
})
onUnmounted(() => {
  desktop.removeEventListener('change', resize)
  tablet.removeEventListener('change', resize)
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
    <button type="submit" form="logout" class="icon" aria-label="Sair" title="Sair"><LogOut :size="18" /></button>
    <ProjectSelector :projects="projects ?? []" :pending="!projects && !failed" :selected="project" @select="select" />
  </header>
  <div v-if="progress || reloading" class="pull-refresh" role="status"
    :class="{ ready: progress === 1, reloading }" :style="{ '--progress': progress }">
    <RefreshCw :size="16" aria-hidden="true" />
    {{ reloading ? 'Recarregando…' : progress === 1 ? 'Solte para recarregar' : 'Puxe para recarregar' }}
  </div>
  <AppearanceSettings />
  <div class="workspace">
    <WorkspaceNavigation ref="navigation" :use-drawer="useDrawer" :project="project"
      :document-open="showBriefing" :settings-open="!!settings?.active" @drawer="drawer = $event" @navigate="navigate" />
    <SettingsWindows ref="settings" :layout="layout" :projects="projects" :current-project="project?.id"
      :pilot="pilot" :failed="failed" @retry="loadProjects" @catalog="updateCatalog">
      <DiscoveryPilot v-if="pilot" ref="pilotView" />
      <main v-else aria-label="Área de trabalho">
        <div v-if="failed" class="loading" role="alert">
          Não foi possível carregar os projetos.
          <button class="suggest" @click="loadProjects">Tentar novamente</button>
        </div>
        <ContentLoading v-else-if="!projects" label="Carregando projetos…" />
        <ProjectBriefing v-else-if="project && showBriefing" :key="project.id + ':' + briefingRevision" :project="project" @close="showBriefing = false" />
      </main>
    </SettingsWindows>
  </div>
</template>
