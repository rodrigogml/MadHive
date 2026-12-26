<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import { FileText, Search, X } from '@lucide/vue'
import { checkSession } from '../access/session'
import BriefingReader from '../briefing/BriefingReader.vue'
import type { Briefing } from '../briefing/types'
import ContentLoading from './ContentLoading.vue'
import type { Project } from './project'

const props = defineProps<{ project: Project }>()
const emit = defineEmits<{ close: [] }>()
const reader = ref<InstanceType<typeof BriefingReader>>()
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
    if (result.status === 404) error.value = 'O projeto não tem um Briefing disponível.'
    else if (!result.ok) throw new Error()
    else briefing.value = await result.json()
  } catch {
    if (!abort.signal.aborted) error.value = 'Não foi possível carregar o Briefing.'
  }
}

onMounted(load)
onUnmounted(() => abort.abort())
</script>

<template>
  <section class="document" aria-label="Discovery Briefing">
    <header class="bar">
      <FileText :size="17" class="highlight" /> Discovery Briefing
      <div class="spacer"></div>
      <button v-if="briefing" class="icon" title="Buscar no Briefing (Ctrl K)" aria-label="Buscar no Briefing"
        @click="reader?.focusSearch()"><Search :size="17" /></button>
      <button class="icon" title="Fechar Briefing" aria-label="Fechar Briefing" @click="emit('close')"><X :size="18" /></button>
    </header>
    <BriefingReader v-if="briefing" ref="reader" :briefing="briefing" read-only />
    <div v-else-if="error" class="loading" role="alert">
      {{ error }}
      <button class="suggest" @click="load">Tentar novamente</button>
    </div>
    <ContentLoading v-else label="Abrindo o Briefing…" />
  </section>
</template>
