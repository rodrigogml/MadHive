<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { Download, FileDiff, Upload } from '@lucide/vue'
import { hunkSides, selectedPatch, splitPatch, type PatchFile, type PatchHunk } from './gitPatch'
import type { GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'

type Review = {
  review: string; paths: string[]; reverse: boolean
  files: { path: string; change: 'create' | 'delete' | 'modify'; added: number; removed: number }[]
}
const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const emit = defineEmits<{ saved: [] }>()
const { run, loading, cancel, error } = useGitRequest()
const files = shallowRef<PatchFile[]>([])
const selected = ref<number[]>([])
const name = ref('')
const review = shallowRef<Review>()
const upload = ref<HTMLInputElement>()
const pending = ref(false)
const failure = ref('')
const busy = computed(() => props.repo.busy || loading.value || pending.value)
const patch = computed(() => selectedPatch(files.value, new Set(selected.value)))
const all = computed(() => files.value.flatMap(file => file.hunks.map(h => h.id)))
const unsaved = computed(() => review.value?.paths.some(path => props.repo.dirty.has(path)))
const effects = computed(() => review.value?.reverse
  ? { create: 'Excluir', delete: 'Criar', modify: 'Alterar' }
  : { create: 'Criar', delete: 'Excluir', modify: 'Alterar' })

function load(text: string, title: string) {
  cancel()
  review.value = undefined
  failure.value = ''
  try {
    files.value = splitPatch(text)
    name.value = title.slice(0, 120)
    selected.value = all.value
  } catch (cause) {
    files.value = []
    failure.value = cause instanceof Error ? cause.message : 'Não foi possível interpretar o patch.'
  }
}
defineExpose({ load })

function importFile() {
  const file = upload.value?.files?.[0]
  if (!upload.value || !file) return
  upload.value.value = ''
  files.value = []
  review.value = undefined
  failure.value = ''
  void run(async () => {
    if (file.size > 1048576) throw new Error('O patch deve ter até 1 MiB.')
    try {
      return new TextDecoder('utf-8', { fatal: true }).decode(await file.arrayBuffer())
    } catch {
      throw new Error('Não foi possível ler o patch em UTF-8.')
    }
  }, text => load(text, file.name.replace(/\.(diff|patch)$/i, '')))
}

function download() {
  const link = document.createElement('a')
  link.href = URL.createObjectURL(new Blob([patch.value], { type: 'text/plain;charset=utf-8' }))
  link.download = (name.value.replace(/[^\p{L}\d_-]/gu, '-') || 'alteracoes') + '.patch'
  link.click()
  setTimeout(() => URL.revokeObjectURL(link.href), 1000)
}

function compare(file: PatchFile, hunk: PatchHunk) {
  const { root } = props.repo.status
  const path = root ? root + '/' + file.path : file.path
  const sides = hunkSides(hunk)
  props.repo.openConflict({
    projectId: props.repo.project, key: JSON.stringify(['patch', path, hunk.id]),
    before: { name: path, label: 'Trecho original · ' + hunk.title, text: sides.before },
    after: { name: path, label: 'Trecho proposto', text: sides.after },
  })
}

function preview(reverse: boolean) {
  failure.value = ''
  review.value = undefined
  void run(signal => props.repo.query<Review>('patch-preview', { patch: patch.value, reverse }, signal),
    result => { review.value = result })
}

async function save(apply: boolean) {
  if (busy.value || !patch.value) return
  const check = review.value
  pending.value = true
  failure.value = ''
  try {
    if (apply && check) {
      await props.repo.run('patch-apply', { confirmed: true, patch: patch.value, reverse: check.reverse,
        paths: check.paths, review: check.review })
    } else if (!apply) {
      await props.repo.run('shelf-save', { kind: 'patch', name: name.value, patch: patch.value })
      emit('saved')
    }
  } catch (cause) {
    failure.value = cause instanceof Error ? cause.message : 'Não foi possível concluir a operação.'
  } finally {
    review.value = undefined
    pending.value = false
  }
}

watch(() => props.active, active => { if (!active) cancel() })
watch([patch, () => props.repo.status], () => {
  cancel()
  review.value = undefined
})
</script>

<template>
  <section class="patch-view">
    <input ref="upload" hidden type="file" accept=".patch,.diff,text/plain" aria-label="Arquivo de patch" @change="importFile" />
    <button type="button" class="git-action" :disabled="busy" @click="upload?.click()">
      <Upload :size="16" aria-hidden="true" />Importar patch
    </button>
    <small v-if="!files.length">Abra um patch unificado UTF-8 de até 1 MiB ou gere um com os arquivos da aba Trabalho.</small>
    <template v-else>
      <div class="row">
        <strong>{{ selected.length }} de {{ all.length }} {{ all.length === 1 ? 'trecho' : 'trechos' }}</strong>
        <button type="button" class="git-action" :disabled="busy" @click="selected = selected.length === all.length ? [] : all">
          {{ selected.length === all.length ? 'Limpar seleção' : 'Selecionar tudo' }}
        </button>
      </div>
      <div v-for="file in files" :key="file.hunks[0].id" class="group">
        <bdi>{{ file.path }}</bdi>
        <div v-for="hunk in file.hunks" :key="hunk.id" class="row">
          <label class="choice">
            <input v-model="selected" type="checkbox" :value="hunk.id" :disabled="busy" />
            {{ hunk.title }}
          </label>
          <button type="button" class="git-icon" :aria-label="'Ver trecho ' + hunk.id + ' no MadEditor'" @click="compare(file, hunk)">
            <FileDiff :size="16" aria-hidden="true" />
          </button>
        </div>
      </div>
      <label>Nome da prateleira<input v-model.trim="name" type="text" maxlength="120" /></label>
      <div class="row">
        <button type="button" class="git-action" :disabled="busy || !patch || !name" @click="save(false)">Guardar na prateleira</button>
        <button type="button" class="git-action" :disabled="busy || !patch" @click="download">
          <Download :size="16" aria-hidden="true" />Exportar patch
        </button>
      </div>
      <small>Guardar preserva o disco e o preparo. Para retirar os trechos no disco, confira a reversão.</small>
      <div v-if="!review" class="row">
        <button type="button" class="git-action" :disabled="busy || !patch" @click="preview(false)">Conferir aplicação</button>
        <button type="button" class="git-action" :disabled="busy || !patch" @click="preview(true)">Conferir reversão</button>
      </div>
      <template v-else>
        <div class="git-warning">
          <strong>{{ review.reverse ? 'Reverter' : 'Aplicar' }} no disco</strong>
          <p>O índice será preservado. Confira todos os destinos.</p>
          <div v-for="file in review.files" :key="file.path">
            <strong :class="{ danger: effects[file.change] === 'Excluir' }">{{ effects[file.change] }}</strong>
            <bdi>{{ file.path }}</bdi> · +{{ review.reverse ? file.removed : file.added }} −{{ review.reverse ? file.added : file.removed }}
          </div>
          <p v-if="unsaved">Há rascunhos sem salvar. Revise-os antes de continuar.</p>
        </div>
        <div class="row">
          <button type="button" :disabled="busy" @click="review = undefined">Cancelar</button>
          <button type="button" class="git-action" :disabled="busy" @click="save(true)">
            {{ review.reverse ? 'Confirmar reversão' : 'Confirmar aplicação' }}
          </button>
        </div>
      </template>
    </template>
    <p v-if="loading || pending" role="status">Conferindo o patch…</p>
    <p v-if="failure || error" role="alert">{{ failure || error }}</p>
  </section>
</template>
