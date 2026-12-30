<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import { FileText } from '@lucide/vue'
import { checkSession } from '../access/session'
import BriefingReader from '../briefing/BriefingReader.vue'
import DefinitionDialog from '../briefing/DefinitionDialog.vue'
import type { Briefing } from '../briefing/types'
import ContentLoading from './ContentLoading.vue'
import type { Project } from './project'

const props = defineProps<{ project: Project }>()
const reader = ref<InstanceType<typeof BriefingReader>>()
const viewer = ref<InstanceType<typeof DefinitionDialog>>()
const briefing = ref<Briefing>()
const error = ref('')
const abort = new AbortController()

async function load() {
  error.value = ''
  try {
    const result = await fetch('/api/projects/' + encodeURIComponent(props.project.id) + '/briefing', {
      headers: { Accept: 'application/json' }, signal: abort.signal,
    })
    checkSession(result)
    if (result.status === 404) error.value = 'O projeto ainda não tem um Briefing em mh-docs/discovery/.'
    else if (result.status === 403) error.value = 'Não foi possível acessar a pasta ou o arquivo do Briefing.'
    else if (result.status === 422) error.value = 'O arquivo do Briefing não corresponde ao formato esperado.'
    else if (!result.ok) throw new Error()
    else briefing.value = await result.json()
  } catch {
    if (!abort.signal.aborted) error.value = 'Não foi possível carregar o Briefing.'
  }
}

onMounted(load)
onUnmounted(() => abort.abort())
defineExpose({ goBack: () => reader.value?.goBack() ?? false })
</script>

<template>
  <section class="document project-briefing" aria-label="Decisões do projeto">
    <template v-if="briefing">
      <BriefingReader ref="reader" :briefing="briefing" read-only @definition="viewer?.open($event)" />
      <DefinitionDialog ref="viewer" :project-id="project.id" :schema-version="briefing.schemaVersion" />
    </template>
    <div v-else-if="error" class="loading" role="alert">
      <FileText :size="26" aria-hidden="true" />
      {{ error }}
      <button type="button" class="action" @click="load">Tentar novamente</button>
    </div>
    <ContentLoading v-else label="Abrindo o Briefing…" />
  </section>
</template>
