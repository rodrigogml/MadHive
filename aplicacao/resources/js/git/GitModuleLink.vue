<script setup lang="ts">
import { computed, ref } from 'vue'
import type { GitPanelContext } from './gitPanel'
import type { ModuleLink, Root } from './gitPortfolio'

const props = defineProps<{ repo: GitPanelContext; parent: Root; child?: Root; link: ModuleLink }>()
const emit = defineEmits<{ refresh: [paths: string[], message: string] }>()
const labels = {
  checkout: 'Abrir revisão gravada', 'module-stage': 'Preparar revisão atual', 'remote-module-init': 'Inicializar submódulo',
}
const action = ref<keyof typeof labels>()
const error = ref('')
const local = computed(() => props.child?.item)
const allowed = computed(() => props.parent.item && !props.parent.item.bare && !props.parent.item.operation && !props.repo.busy)
async function apply() {
  const command = action.value
  if (!command || !allowed.value) return
  const target = command === 'checkout' ? props.child : props.parent
  if (!target?.item) return
  const { path, recorded, url, folder } = props.link
  error.value = ''
  action.value = undefined
  try {
    const params = command === 'checkout' ? { hash: recorded }
      : command === 'module-stage' ? { path, hash: local.value?.head, confirmed: true }
        : { path, hash: recorded, url, confirmed: true }
    const result = await props.repo.runAt(target.root, target.item.version, command, params)
    emit('refresh', [folder, props.parent.root], result.message || 'Submódulo atualizado.')
  } catch (reason) {
    error.value = reason instanceof Error ? reason.message : 'Confira o submódulo e tente novamente.'
  }
}
</script>

<template>
  <section>
    <b>Submódulo · <bdi>{{ link.path }}</bdi></b>
    <small :class="{ warning: link.warning }">{{ link.url || link.warning }}</small>
    <dl>
      <dt>No pai</dt><dd>{{ link.recorded?.slice(0, 8) || 'Ausente' }}</dd>
      <dt>No índice</dt><dd>{{ link.indexed?.slice(0, 8) || 'Ausente' }}</dd>
      <dt>No disco</dt><dd :class="{ changed: local?.head && link.indexed !== local.head }">
        {{ local?.head?.slice(0, 8) || (child?.error ? 'Indisponível' : 'Sem revisão') }}
      </dd>
    </dl>
    <template v-if="!action">
      <button v-if="local" class="git-action" type="button" :disabled="repo.busy" @click="repo.switchRoot(link.folder)">Abrir submódulo</button>
      <button v-if="local?.head && !local.bare && local.head !== link.indexed && link.indexed" class="git-action" type="button"
        :disabled="!allowed || !!local.conflicts" @click="action = 'module-stage'">{{ labels['module-stage'] }}</button>
      <button v-if="local && !local.bare && link.recorded && local.head !== link.recorded" class="git-action" type="button"
        :disabled="!allowed || !!local.changed || !!local.operation" @click="action = 'checkout'">{{ labels.checkout }}</button>
      <button v-if="child?.error && link.recorded && link.indexed && link.url" type="button" class="git-action"
        :disabled="!allowed" @click="action = 'remote-module-init'">{{ labels['remote-module-init'] }}</button>
    </template>
    <template v-else>
      <small v-if="action === 'module-stage'">Substituir a revisão no índice do pai por {{ local?.head?.slice(0, 8) }}? Alterações sem commit no filho não serão incluídas.</small>
      <small v-else-if="action === 'checkout'">Trocar a cópia do filho para {{ link.recorded?.slice(0, 8) }} em HEAD destacado?</small>
      <small v-else>Clonar do endereço exibido em {{ link.folder }} e abrir {{ link.recorded?.slice(0, 8) }} em HEAD destacado? A pasta deve estar vazia.</small>
      <button class="git-action" type="button" @click="action = undefined">Cancelar</button>
      <button class="git-action" type="button" :disabled="!allowed" @click="apply">Confirmar · {{ labels[action] }}</button>
    </template>
    <small v-if="error" role="alert" class="warning">{{ error }}</small>
  </section>
</template>

<style scoped>
section { border-inline-start: 2px solid var(--edge); padding-inline-start: var(--space-2); font-size: var(--font-size-xs) }
small { display: block }
dl { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-1); margin-block: var(--space-1) }
dt { color: var(--sub) }
dd { margin: 0; font-family: monospace }
.changed { color: var(--accent) }
.warning { color: var(--red) }
</style>
