import { computed, inject, ref, shallowRef, watch, type InjectionKey } from 'vue'
import { DatabaseError, databaseRequest, environments, profilePath, type DbConnection, type DbObject, type DbSchema, type Favorite, type Profile } from './databaseApi'

type SchemaTab = DbSchema & { object: string; type: 'diagram' | 'extras'; focus?: string }
type Tab = { key: string; target: DbObject | SchemaTab; profile: Profile }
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
  const recent = shallowRef<DbObject[]>([])
  watch(active, tab => {
    const target = tab?.target
    selection.value = target && (target.type === 'view' || target.type === 'table') ? target : undefined
  })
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
    recent.value = recent.value.filter(item => list.some(p => p.connected && item.id === p.id
      && item.revision === p.revision && scope(p) === item.projectId))
    for (const { key, target } of tabs.value) {
      const match = list.find(p => p.id === target.id)
      if (!match?.connected || match.revision !== target.revision || scope(match) !== target.projectId) closeTab(key)
    }
    tabs.value = tabs.value.map(tab => ({ ...tab, profile: list.find(p => p.id === tab.target.id)! }))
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
    change(p.id, { ...p, connected: false, favorites: [] })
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
  const sameObject = (a: Favorite, b: Favorite) => a.schema === b.schema && a.object === b.object && a.type === b.type
  function open(target: DbObject) {
    if (!activate(target)) return
    recent.value = [target, ...recent.value.filter(item => item.id !== target.id || !sameObject(target, item))].slice(0, 24)
  }
  function openDiagram(target: DbSchema & { object?: string }) {
    activate({ ...target, type: 'diagram', object: target.object ? 'Diagrama · ' + target.object : 'Diagrama', focus: target.object })
  }
  function openCatalog(target: DbSchema) {
    activate({ ...target, type: 'extras', object: 'Rotinas e eventos' })
  }
  async function favorite(target: DbObject, enabled: boolean, signal: AbortSignal) {
    const result = await databaseRequest<{ favorites: Favorite[] }>(profilePath(target.id) + '/favorite',
      'POST', { ...target, enabled }, signal)
    const profile = profiles.value.find(p => p.id === target.id)
    if (signal.aborted || !profile?.connected || profile.revision !== target.revision || scope(profile) !== target.projectId) return
    change(profile.id, { ...profile, favorites: result.favorites })
  }
  function activate(target: DbObject | SchemaTab) {
    const profile = profiles.value.find(p => p.id === target.id)
    if (!profile?.connected || profile.revision !== target.revision || scope(profile) !== target.projectId) return
    expired.value = ''
    const key = JSON.stringify([target.id, target.revision, target.projectId, target.schema, target.type, target.object])
    if (!tabs.value.some(tab => tab.key === key)) tabs.value = [...tabs.value, { key, target, profile }]
    current.value = key
    showWindow()
    return true
  }
  watch(context, () => {
    refresh?.abort()
    loading.value = false
    profiles.value = []
    recent.value = []
    failure.value = ''
    expired.value = ''
    clearTabs()
  }, { flush: 'sync' })

  return { profiles, loading, failure, expired, tabs, current, selection, title, active, scope, load, change,
    checkAccess, open, recent, sameObject, favorite, openDiagram, openCatalog, closeTab, clearTabs, showPanel, showWindow }
}
