<script setup lang="ts">
import {
    BookOpenText, Box, ChevronRight, CircleCheck, CircleDashed, CircleMinus, ListTree, MessageSquareText,
    Search,
} from '@lucide/vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import { iconFor } from '../iconography/symbols'
import type { Briefing, DefinitionTarget, ReviewTarget } from './types'
import DefinitionButton from './DefinitionButton.vue'
import { useBriefing } from './useBriefing'

const props = defineProps<{ briefing: Briefing; readOnly?: boolean }>()
const emit = defineEmits<{ review: [target: ReviewTarget]; definition: [target: DefinitionTarget] }>()
const { t, matches, hasMatch, query, searching, counts, filter } = useBriefing(() => props.briefing)
const filters = { all: 'Todas', confirmed: 'Definidas', pending: 'Pendentes', not_applicable: 'Dispensadas' }
const prefix = useId()
const reader = ref<HTMLElement>()
const outline = ref<HTMLDetailsElement>()
const page = ref<HTMLElement>()
const search = ref<HTMLInputElement>()
const compact = ref(false)
const selected = ref<string>()
type Visit = { id?: string; top: number; query: string; filter: typeof filter.value }
const previous: Visit[] = []
function currentVisit(): Visit {
    return { id: selected.value, top: page.value?.scrollTop ?? 0, query: query.value, filter: filter.value }
}
function remember(visit: Visit) {
    if (previous.length === 50) previous.shift()
    previous.push(visit)
}
const visible = computed(() => props.readOnly || searching.value || !selected.value ? matches.value
    : matches.value.filter(group => group.cards.some(card => card.id === selected.value)))

const DesktopIcon = iconFor('platform-desktop')
const ClearField = iconFor('clear-field')
const TerminalIcon = iconFor('platform-terminal')
const WebIcon = iconFor('platform-web')

function sectionIcon(id: string) {
    switch (id) {
        case 'topics': return Box
        case 'contexts.desktop': return DesktopIcon
        case 'contexts.console-linux': return TerminalIcon
        case 'contexts.web': return WebIcon
        default: return undefined
    }
}

let restoring = false
watch([query, filter, () => props.briefing.project], ([term, state, project], [oldTerm, oldState, oldProject]) => {
    if (restoring) return
    if (project !== oldProject) previous.length = 0
    else if (oldState && state !== oldState) remember({ ...currentVisit(), filter: oldState })
    else if (term && !oldTerm) remember({ ...currentVisit(), query: '' })
    else if (!term && oldTerm) {
        while (previous.at(-1)?.query) previous.pop()
        const visit = previous.at(-1)
        if (visit?.filter === state) {
            previous.pop()
            return restore(visit)
        }
    }
    selected.value = searching.value ? undefined : matches.value[0]?.cards[0]?.id
    page.value?.scrollTo(0, 0)
    outline.value?.scrollTo(0, 0)
}, { immediate: true, flush: 'sync' })

async function locateCard(id: string) {
    if (searching.value && !hasMatch(id)) query.value = ''
    if (!hasMatch(id)) return
    if (selected.value !== id) remember(currentVisit())
    selected.value = id
    if (compact.value && outline.value) outline.value.open = false
    await nextTick()
    const link = outline.value?.querySelector('button[aria-current]')
    const group = link?.closest('details')
    if (group) group.open = true
    link?.scrollIntoView({ block: 'nearest' })
    const card = page.value?.querySelector<HTMLElement>('article.current')
    card?.scrollIntoView({ block: 'nearest' })
    if (compact.value) card?.focus({ preventScroll: true })
}

function restore(visit: Visit) {
    restoring = true
    filter.value = visit.filter
    query.value = visit.query
    restoring = false
    selected.value = visit.id
    nextTick(() => {
        if (page.value) page.value.scrollTop = visit.top
        outline.value?.querySelector('button[aria-current]')?.scrollIntoView({ block: 'nearest' })
    })
}

function goBack() {
    if (compact.value && outline.value?.open) outline.value.open = false
    else if (query.value && previous.at(-1)?.query !== query.value) query.value = ''
    else {
        const visit = previous.pop()
        if (!visit) return false
        restore(visit)
    }
    return true
}

function focusSearch() {
    if (compact.value && outline.value) outline.value.open = false
    search.value?.focus()
    search.value?.select()
}

function onShortcut(event: KeyboardEvent) {
    if (!(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 'k') return
    if (!reader.value?.getClientRects().length || document.querySelector('dialog[open]')) return
    event.preventDefault()
    focusSearch()
}

let observer: ResizeObserver
onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        const width = entry?.contentRect.width
        if (!width || !outline.value || compact.value === (width < 680)) return
        compact.value = width < 680
        outline.value.open = !compact.value
    })
    if (reader.value) observer.observe(reader.value)
    window.addEventListener('keydown', onShortcut)
})
onBeforeUnmount(() => {
    observer.disconnect()
    window.removeEventListener('keydown', onShortcut)
})
defineExpose({ focusSearch, locateCard, goBack })
</script>

<template>
    <div ref="reader" class="reader" :class="{ compact, 'project-reader': readOnly }">
        <details ref="outline" class="outline" open>
            <summary :aria-label="t('outline')" :title="t('outline')">
                <ListTree :size="17" />
                <span>{{ t('outline') }}</span>
                <ChevronRight class="chevron" :size="15" />
            </summary>
            <nav :aria-label="t('outline')">
                <details v-for="group in matches" :key="group.id + query" open>
                    <summary>
                        <ChevronRight class="chevron" :size="14" />
                        <component :is="sectionIcon(group.id)" :size="16" />
                        {{ group.name }}
                    </summary>
                    <button
                        v-for="card in group.cards" :key="card.id" type="button"
                        :aria-label="card.title" :aria-current="selected === card.id ? 'location' : undefined"
                        @click="locateCard(card.id)"
                    >
                        {{ card.name }}
                        <span v-if="card.status !== 'confirmed'" :title="t(card.status)" :class="card.status">
                            <CircleMinus v-if="card.status === 'not_applicable'" :size="14" />
                            <CircleDashed v-else :size="14" />
                        </span>
                    </button>
                </details>
                <p v-if="!matches.length" class="empty">{{ t('empty') }}</p>
            </nav>
        </details>

        <section ref="page" class="page" :aria-label="t('briefing')">
            <div class="sheet">
                <div class="byline">
                    <BookOpenText :size="16" />
                    <span :title="t('schema', { version: briefing.schemaVersion })">{{ readOnly ? 'Esquema v' + briefing.schemaVersion : t('briefing') }}</span>
                    <span class="coverage" :class="briefing.coverage">{{ t(briefing.coverage) }}</span>
                </div>
                <h1>{{ briefing.project }}</h1>
                <p class="scope">{{ briefing.scope }}</p>
                <div class="search-bar">
                    <div class="search-box">
                        <Search :size="17" />
                        <input
                            ref="search" v-model="query" type="search" autocomplete="off"
                            :placeholder="t('search')" :aria-label="t('search')" aria-keyshortcuts="Control+K Meta+K"
                            @keydown.esc="query = ''"
                        />
                        <button v-if="query" type="button" :aria-label="t('clear')" @click="query = ''; focusSearch()">
                            <ClearField :size="16" />
                        </button>
                        <kbd v-else>Ctrl K</kbd>
                    </div>
                    <template v-if="readOnly">
                        <div class="filters" role="group" aria-label="Filtrar decisões">
                            <button v-for="(label, state) in filters" :key="state" type="button"
                                :aria-pressed="filter === state" @click="filter = state">
                                {{ label }} <span>{{ counts[state] }}</span>
                            </button>
                        </div>
                        <select v-model="filter" class="compact-filter" aria-label="Filtrar decisões">
                            <option v-for="(label, state) in filters" :key="state" :value="state">
                                {{ label }} ({{ counts[state] }})
                            </option>
                        </select>
                    </template>
                </div>

                <section v-for="group in visible" :key="group.id">
                    <h2>
                        <component :is="sectionIcon(group.id)" :size="18" />
                        {{ group.name }}
                    </h2>
                    <article
                        v-for="card in group.cards" :key="card.id" :class="{ current: selected === card.id }"
                        :aria-labelledby="prefix + card.id" tabindex="-1"
                    >
                        <header>
                            <h3 :id="prefix + card.id">{{ card.name }}</h3>
                            <span v-if="readOnly || card.status !== 'confirmed'" :class="card.status">
                                <CircleCheck v-if="card.status === 'confirmed'" :size="14" />
                                <CircleMinus v-else-if="card.status === 'not_applicable'" :size="14" />
                                <CircleDashed v-else :size="14" />
                                {{ t(card.status) }}
                            </span>
                            <DefinitionButton v-if="readOnly && !card.rows[0].name" :target="card.rows[0].target"
                                @open="emit('definition', $event)" />
                            <button
                                v-if="!readOnly" type="button" :aria-label="t('reviewCard', { title: card.title })"
                                @click="selected = card.id; emit('review', { id: card.id, title: card.title })"
                            >
                                <MessageSquareText :size="15" />
                                {{ t('review') }}
                            </button>
                        </header>
                        <p v-if="card.basis">{{ card.basis }}</p>
                        <div v-for="row in card.rows" :key="row.target.path" :class="{ 'decision-field': row.name }">
                            <span v-if="row.name" class="field-name">
                                <CircleDashed v-if="readOnly && row.status === 'pending'" class="pending" :size="14" :aria-label="t('pending')" />
                                {{ row.name }}
                            </span>
                            <DefinitionButton v-if="readOnly && row.name" :target="row.target" @open="emit('definition', $event)" />
                            <b v-if="row.name && row.status === 'confirmed'">{{ row.text }}</b>
                            <p v-else>{{ row.text }}</p>
                            <p v-if="row.hypothesis" class="hypothesis">
                                <strong>{{ t('hypothesis') }}</strong> · {{ row.hypothesis }}
                            </p>
                        </div>
                        <details v-if="card.sources.size" class="sources" :open="searching">
                            <summary>
                                <ChevronRight class="chevron" :size="13" />
                                {{ t('source', card.sources.size) }}
                            </summary>
                            <p v-for="[source, labels] in card.sources" :key="source">
                                <strong v-if="card.sources.size > 1">{{ labels.join(', ') }} · </strong>{{ source }}
                            </p>
                        </details>
                    </article>
                </section>
                <div v-if="!visible.length" class="empty" role="status">
                    {{ t('empty') }}
                    <button v-if="readOnly && (query || filter !== 'all')" type="button" class="action"
                        @click="query = ''; filter = 'all'">Limpar filtros</button>
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.reader, .page {
    flex: 1;
    min-width: 0;
    min-height: 0;
    background: var(--surface);
    overflow-wrap: anywhere;
}
.reader {
    --outline-height: calc(50 * var(--size-unit));
    --search-height: calc(43 * var(--size-unit));
    display: flex;
}
.page, .outline { overflow: auto; overscroll-behavior: contain; }
.page { container-type: inline-size; }
.reader :deep(svg) { flex: none; }
summary, button, .byline, .coverage, .search-box, h2, header, header span, .decision-field, .field-name {
    display: flex;
    align-items: center;
    gap: var(--space-2);
}
summary { list-style: none; cursor: pointer; }
summary::-webkit-details-marker { display: none; }
summary:focus-visible, button:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
details[open] > summary .chevron { transform: rotate(90deg); }

.outline {
    flex: none;
    width: clamp(calc(14em + var(--space-12)), 27%, 266px);
    background: var(--paper);
    border-right: 1px solid var(--line);
}
.outline > summary {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 0 var(--space-4);
    min-height: var(--outline-height);
    font-weight: 620;
    background: var(--paper);
    border-bottom: 1px solid var(--line);
}
.outline > summary .chevron { margin-left: auto; color: var(--muted); }
.reader:not(.compact) .outline:not([open]) { width: var(--outline-height); }
.reader:not(.compact) .outline:not([open]) > summary { justify-content: center; padding-inline: 0; }
.reader:not(.compact) .outline:not([open]) > summary :is(span, .chevron) { display: none; }
.compact { --outline-height: calc(42 * var(--size-unit)); flex-direction: column; }
.compact .outline { width: 100%; max-height: 55%; border: 0; border-bottom: 1px solid var(--line); }
.compact .outline > summary { border: 0; }
nav { padding: var(--space-2-5) var(--space-2) var(--space-5); }
nav details + details { margin-top: var(--space-1-5); }
nav summary { font-weight: 610; padding: var(--space-2) var(--space-1-5); border-radius: 6px; }
nav summary :deep(svg), h2 :deep(svg) { color: var(--muted); }
nav button {
    width: calc(100% - var(--space-4-5));
    margin-left: var(--space-4-5);
    padding-block: calc(7 * var(--space-unit));
    padding-inline: var(--space-5) var(--space-2);
    position: relative;
    text-align: left;
    color: var(--sub);
    border-radius: 6px;
    scroll-margin-top: calc(var(--outline-height) + var(--space-half));
}
nav button::before {
    content: '';
    position: absolute;
    inset-block: 0;
    left: var(--space-2-5);
    border-left: 1px solid var(--line);
}
nav button span { display: flex; margin-left: auto; }
nav button:hover, nav summary:hover, .search-box button:hover { background: var(--hover); }
nav button[aria-current] { color: var(--accent); background: var(--wash); font-weight: 590; }
nav button[aria-current]::before { inset-block: var(--space-1-5); border-color: currentColor; border-width: 2px; }

.sheet {
    max-width: 832px;
    margin: auto;
    padding: var(--space-8) clamp(var(--space-5), calc(4cqi * var(--spacing-scale)), var(--space-9)) calc(60 * var(--space-unit));
}
.byline { color: var(--muted); font-size: var(--font-size-sm); font-weight: 500; flex-wrap: wrap; }
.coverage { margin-left: auto; font-size: var(--font-size-xs); gap: var(--space-1-5); }
.coverage::before {
    content: '';
    width: calc(6 * var(--size-unit));
    aspect-ratio: 1;
    border-radius: 50%;
    background: var(--accent);
}
.coverage.complete::before { background: var(--green); }
h1 { margin: var(--space-2) 0; font-size: var(--font-size-28); line-height: 1.2; font-weight: 660; letter-spacing: -.032em; }
.scope { margin: 0; font-size: var(--font-size-base); line-height: 1.55; color: var(--sub); }
.search-bar {
    position: sticky;
    top: 0;
    background: var(--surface);
    z-index: 1;
    padding: var(--space-3) 0;
    margin-top: var(--space-2-5);
}
.search-box {
    height: var(--search-height);
    gap: var(--space-2-5);
    padding: 0 var(--space-3);
    color: var(--muted);
    background: var(--paper);
    border: 1px solid var(--edge);
    border-radius: 9px;
}
.search-box:focus-within { border-color: var(--accent); }
.search-box input {
    min-width: 0;
    flex: 1;
    background: transparent;
    border: 0;
    padding: 0;
    height: 100%;
    outline: 0;
    color: var(--text);
    font-size: var(--font-size-base);
}
.search-box input::-webkit-search-cancel-button { display: none; }
.search-box button { margin-right: calc(-1 * var(--space-1-5)); padding: var(--space-1-5); border-radius: 5px; }
kbd {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 5px;
    padding: calc(3 * var(--space-unit)) var(--space-1-5);
    font: var(--font-size-2xs) var(--mono);
}

h2 { font-size: var(--font-size-17); margin: var(--space-4) 0 var(--space-3); letter-spacing: -.026em; font-weight: 640; }
article {
    padding: var(--space-3-5) var(--space-5) var(--space-4);
    margin-bottom: var(--space-3);
    background: var(--paper);
    border: 1px solid var(--line);
    border-radius: 12px;
    scroll-margin-block: calc(var(--search-height) + 2 * var(--space-3) + var(--space-2)) var(--space-3);
    color: var(--sub);
    font-size: var(--font-size-base);
    line-height: 1.6;
}
article.current { border-color: color-mix(in srgb, var(--accent) 63%, var(--line)); }
header { margin-bottom: var(--space-1-5); flex-wrap: wrap; }
h3 { margin: 0; font-size: var(--font-size-15); font-weight: 630; letter-spacing: -.017em; }
header span { gap: var(--space-1-5); font-size: var(--font-size-xs); }
.pending, .applicabilityPending { color: var(--accent); }
.not_applicable, .empty { color: var(--muted); }
header button {
    margin-left: auto;
    gap: var(--space-1-5);
    padding: var(--space-1-5) var(--space-2);
    color: var(--sub);
    font-weight: 530;
    font-size: var(--font-size-sm);
    border-radius: 6px;
}
header button:hover { color: var(--accent); background: var(--wash); }
article p { margin: 0; white-space: pre-line; }
h3, .decision-field b { color: var(--text); }
.decision-field {
    justify-content: space-between;
    padding-top: calc(7 * var(--space-unit));
    gap: var(--space-1) var(--space-4-5);
    flex-wrap: wrap;
}
.decision-field + .decision-field { margin-top: calc(7 * var(--space-unit)); border-top: 1px solid var(--line); }
.decision-field b { font-weight: 550; }
.decision-field p { flex-basis: 100%; }
.hypothesis { margin-top: var(--space-1-5); color: var(--muted); }
.sources { margin-top: var(--space-2); font-size: var(--font-size-xs); color: var(--muted); }
.sources summary { gap: var(--space-1); width: fit-content; }
.sources summary:hover { color: var(--text); }
.sources p { margin: var(--space-1) 0 0 var(--space-4); }
.empty { margin: var(--space-4-5) var(--space-2); }
.project-reader .sheet { max-width: none; padding: var(--panel-inset); }
.project-reader .search-bar { display: flex; align-items: stretch; gap: var(--space-3); }
.project-reader .search-box { flex: 1; min-width: 0; }
.project-reader .search-box input { min-height: 0; border: 0; padding: 0; background: transparent; box-shadow: none; }
.filters {
    display: flex; gap: var(--space-half); padding: var(--space-1);
    background: var(--paper); border: 1px solid var(--edge); border-radius: var(--radius-md);
}
.filters button { padding: 0 var(--space-3); color: var(--sub); font-weight: 540; gap: var(--space-1-5); }
.filters button:hover { background: var(--hover); }
.filters button[aria-pressed="true"] { color: var(--accent); background: var(--wash); font-weight: 640; }
.filters span { font-size: var(--font-size-xs); font-variant-numeric: tabular-nums; }
.project-reader select.compact-filter { display: none; }
.project-reader .confirmed { color: var(--green); }
.project-reader .decision-field { column-gap: var(--space-3); justify-content: start; }
.project-reader .decision-field p { order: 3; }
.project-reader .field-name { font-weight: 580; color: var(--text); }
.project-reader .decision-field b { font-weight: 480; }
.project-reader .empty .action { display: flex; margin: var(--space-3) 0 0 auto; }
@container (max-width: 56rem) {
    .filters { display: none; }
    .project-reader select.compact-filter {
        display: block; width: auto; max-width: 46%; min-height: var(--search-height);
        font-size: var(--font-size-sm); padding-inline: var(--space-2); background: var(--paper);
    }
    .project-reader .search-bar { gap: var(--space-2); }
}

@container (max-width: 560px) {
    .sheet { padding: calc(22 * var(--space-unit)) var(--space-3-5) var(--space-10); }
    h1 { font-size: var(--font-size-2xl); }
    kbd { display: none; }
    article { padding: var(--space-3) var(--space-3-5); font-size: var(--font-size-sm); }
    header { gap: var(--space-1); }
    header span { order: 3; flex-basis: 100%; }
    .project-reader .search-box { padding-inline: var(--space-2); gap: var(--space-1); }
    .project-reader .decision-field .field-name { flex: 1; min-width: 55%; }
    .project-reader .decision-field b { flex-basis: 100%; order: 3; }
    header button { font-size: var(--font-size-xs); }
}
@media (pointer: coarse) {
    .reader { --search-height: max(44px, calc(43 * var(--size-unit))); }
    nav button, nav summary, header button, .compact .outline > summary { min-height: 44px; }
    .search-box input { font-size: max(1rem, var(--font-size-md)); }
    kbd { display: none; }
}
</style>
