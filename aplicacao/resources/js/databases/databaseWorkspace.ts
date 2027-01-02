import { computed, inject, ref, shallowRef, watch, type InjectionKey } from 'vue'
import { DatabaseError, databaseRequest, environments, type DbConnection, type DbObject, type Profile } from './databaseApi'

type Tab = { key: string; target: DbObject; profile: Profile }
export const databaseKey: InjectionKey<ReturnType<typeof createDatabaseWorkspace>> = Symbol('databases')

export function useDatabaseWorkspace() {
  const session = inject(databaseKey)
  if (!session) throw new Error('Área de bancos de dados indisponível.')
  return session
}

/** Cada aba mantém o destino da abertura, inclusive quando a seleção da árvore muda. */
export function createDatabaseWorkspace(project: () => string | undefined, context: () => string,
  showWindow: () => void, showPanel: () => void) {
  const profiles = shallowRef<Profile[]>([])
  const loading = ref(false)
  const failure = ref('')
  const expired = ref('')
  const tabs = shallowRef<Tab[]>([])
  const current = ref('')
  const selection = shallowRef<DbObject>()
  const active = computed(() => tabs.value.find(tab => tab.key === current.value))
  watch(active, tab => { selection.value = tab?.target })
  const title = computed(() => {
    const tab = active.value
    return tab ? [tab.profile.name, environments[tab.profile.environment], tab.target.schema, tab.target.object].join(' · ')
      : 'Conexões pessoais'
  })
  let refresh: AbortController | undefined

  function scope(profile: Profile) {
    const id = project()
    return id && profile.projectIds.includes(id) ? id : null
  }
  function clearTabs() {
    tabs.value = []
    current.value = ''
    selection.value = undefined
  }
  function closeTab(key: string) {
    const index = tabs.value.findIndex(tab => tab.key === key)
    if (index < 0) return
    tabs.value = tabs.value.filter(tab => tab.key !== key)
    if (key === current.value) current.value = (tabs.value[index] ?? tabs.value.at(-1))?.key ?? ''
  }
  function update(list: Profile[]) {
    profiles.value = list
    for (const { key, target } of tabs.value) {
      const match = list.find(p => p.id === target.id)
      if (!match?.connected || match.revision !== target.revision || scope(match) !== target.projectId) closeTab(key)
    }
  }
  function change(id: string, value?: Profile) {
    refresh?.abort()
    loading.value = false
    const list = profiles.value.filter(p => p.id !== id)
    if (value) list.splice(Math.max(0, profiles.value.findIndex(p => p.id === id)), 0, value)
    update(list)
  }
  function checkAccess(target: DbConnection, error: unknown) {
    if (!(error instanceof DatabaseError) || error.status !== 409) return
    const p = profiles.value.find(item => item.id === target.id)
    if (!p?.connected || p.revision !== target.revision || scope(p) !== target.projectId) return
    expired.value = p.name + ' · ' + error.message
    change(p.id, { ...p, connected: false })
    void load()
  }
  async function load() {
    refresh?.abort()
    const request = refresh = new AbortController()
    loading.value = true
    failure.value = ''
    try {
      const result = await databaseRequest<{ profiles: Profile[] }>('', 'GET', undefined, request.signal)
      if (!request.signal.aborted) update(result.profiles)
    } catch (error) {
      if (!request.signal.aborted) failure.value = (error as Error).message
    } finally {
      if (!request.signal.aborted) loading.value = false
    }
  }
  function open(target: DbObject) {
    const profile = profiles.value.find(p => p.id === target.id)
    if (!profile?.connected || profile.revision !== target.revision || scope(profile) !== target.projectId) return
    expired.value = ''
    const key = JSON.stringify([target.id, target.revision, target.projectId, target.schema, target.type, target.object])
    if (!tabs.value.some(tab => tab.key === key)) tabs.value = [...tabs.value, { key, target, profile }]
    current.value = key
    showWindow()
  }
  watch(context, () => {
    refresh?.abort()
    loading.value = false
    profiles.value = []
    failure.value = ''
    expired.value = ''
    clearTabs()
  }, { flush: 'sync' })

  return { profiles, loading, failure, expired, tabs, current, selection, title, active, scope, load, change,
    checkAccess, open, closeTab, clearTabs, showPanel, showWindow }
}
