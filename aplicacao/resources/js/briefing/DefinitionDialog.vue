<script setup lang="ts">
import { ArrowLeft, X } from '@lucide/vue'
import { computed, nextTick, onBeforeUnmount, ref, shallowRef } from 'vue'
import { checkSession } from '../access/session'
import { iconFor } from '../iconography/symbols'
import KnowledgeDetails from '../knowledge/KnowledgeDetails.vue'
import { buildCatalog, type Catalog, type Entry } from '../knowledge/catalog'
import ContentLoading from '../workspace/ContentLoading.vue'
import { definitionLinks } from './definitionLinks'
import type { DefinitionTarget } from './types'

const props = defineProps<{ projectId: string; schemaVersion: string }>()
const DefinitionIcon = iconFor('definition-cards')
const dialog = ref<HTMLDialogElement>()
const sheet = ref<HTMLElement>()
const target = shallowRef<DefinitionTarget>()
const catalog = shallowRef<Catalog>()
const error = ref(false)
const index = ref(0)
const related = shallowRef<Entry[]>([])
const links = computed(() => catalog.value && target.value
    ? definitionLinks(catalog.value, props.schemaVersion, target.value.path) : [])
const current = computed(() => related.value.at(-1) ?? links.value[index.value])
let request: AbortController | undefined

// O catálogo é consultado sob demanda, compartilhado apenas enquanto esta janela de projeto existir.
async function load() {
    const controller = new AbortController()
    request = controller
    error.value = false
    try {
        const response = await fetch('/api/projects/' + encodeURIComponent(props.projectId) + '/briefing/knowledge', {
            headers: { Accept: 'application/json' }, signal: controller.signal,
        })
        checkSession(response)
        if (!response.ok) throw new Error()
        const result = buildCatalog(await response.json())
        if (!controller.signal.aborted) catalog.value = result
    } catch {
        if (!controller.signal.aborted) error.value = true
    }
}

function open(decision: DefinitionTarget) {
    target.value = decision
    index.value = 0
    related.value = []
    dialog.value?.showModal()
    if (!catalog.value) void load()
}

function reset() {
    request?.abort()
    target.value = undefined
    related.value = []
}

async function navigate(entry?: Entry) {
    related.value = entry ? [...related.value.slice(-49), entry] : related.value.slice(0, -1)
    await nextTick()
    if (sheet.value) {
        sheet.value.scrollTop = 0
        sheet.value.focus({ preventScroll: true })
    }
}

onBeforeUnmount(reset)
defineExpose({ open })
</script>

<template>
    <dialog ref="dialog" class="definition-dialog" aria-labelledby="linked-definition-title" @close="reset">
        <header>
            <DefinitionIcon :size="23" />
            <div>
                <h2 id="linked-definition-title">{{ related.length ? 'Conhecimento relacionado' : 'Cartão de definição' }}</h2>
                <span v-if="target">{{ target.title }}</span>
            </div>
            <button class="icon" type="button" aria-label="Fechar cartão de definição" title="Fechar"
                @click="dialog?.close()"><X :size="18" /></button>
        </header>
        <div v-if="error" class="state" role="alert">
            Não foi possível consultar o repertório de cartões.
            <button class="action" type="button" @click="load">Tentar novamente</button>
        </div>
        <ContentLoading v-else-if="!catalog" label="Consultando cartão de definição…" />
        <div v-else-if="!current" class="state" role="status">
            <DefinitionIcon :size="32" />
            <strong>{{ catalog.data.warnings.length ? 'Vínculo indisponível' : 'Sem cartão vinculado' }}</strong>
            <span>{{ catalog.data.warnings.length
                ? 'O catálogo foi carregado parcialmente. Não foi possível confirmar o vínculo desta decisão.'
                : 'O repertório atual não associa um cartão a esta decisão do Briefing.' }}</span>
            <button v-if="catalog.data.warnings.length" class="action" type="button"
                @click="catalog = undefined; load()">Tentar novamente</button>
        </div>
        <template v-else>
            <div class="trail">
                <button v-if="related.length" type="button" @click="navigate()"><ArrowLeft :size="16" /> Voltar</button>
                <select v-else-if="links.length > 1" v-model="index" aria-label="Cartões vinculados">
                    <option v-for="(link, position) in links" :key="link.key" :value="position">{{ link.title }}</option>
                </select>
                <span v-else>Repertório atual</span>
                <span v-if="current.definition">{{ current.definition.module.title }} · v{{ current.definition.module.version }}</span>
            </div>
            <article ref="sheet" :key="current.key" tabindex="-1" :aria-label="current.title">
                <KnowledgeDetails id-prefix="linked-definition" :catalog="catalog" :entry="current" @follow="navigate" />
            </article>
        </template>
    </dialog>
</template>

<style scoped>
.definition-dialog {
    width: min(46rem, 94vw); padding: 0; max-height: min(88dvh, 54rem);
    overflow: hidden; overflow-wrap: anywhere; container: knowledge / inline-size;
}
.definition-dialog[open] { display: flex; flex-direction: column }
header, .trail, .trail button { display: flex; align-items: center; gap: var(--space-3) }
header {
    padding: var(--space-3) var(--space-4); border-bottom: 1px solid var(--line);
    background: var(--surface); max-height: 26dvh; overflow: auto; flex: none;
}
header > svg { color: var(--accent) }
header button { margin-inline-start: auto; flex: none }
header span, .trail { color: var(--muted); font-size: var(--font-size-xs) }
.trail {
    flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-3);
    padding: var(--space-2-5) var(--panel-inset); border-bottom: 1px solid var(--line);
    max-height: 18dvh; overflow: auto; flex: none;
}
.trail button { color: var(--text); gap: var(--space-1); min-height: var(--control-sm); font-weight: 600 }
.trail button:hover { color: var(--accent) }
article { padding: var(--panel-inset); overflow-y: auto; overscroll-behavior: contain; outline: none }
article :deep(p) { margin-block-end: 0 }
.state, .definition-dialog :deep(.content-loading) { min-height: min(14rem, 40dvh) }
.state {
    display: grid; justify-items: center; align-content: center; text-align: center;
    gap: var(--space-3); padding: var(--panel-inset); color: var(--sub); overflow: auto;
}
.state strong { font-size: var(--font-size-lg); color: var(--text) }
@media (max-width: 34rem) {
    .definition-dialog { max-width: 96vw; width: 96vw; max-height: 92dvh }
    header { padding: var(--space-3); gap: var(--space-2) }
}
</style>
