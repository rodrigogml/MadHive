<script setup lang="ts">
import {
    BookOpenText, Box, ChevronRight, CircleDashed, CircleMinus, ListTree, MessageSquareText,
    Monitor, PanelsTopLeft, Search, Terminal, X,
} from '@lucide/vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import type { Briefing, ReviewTarget } from './types'
import { useBriefing } from './useBriefing'

const props = defineProps<{ briefing: Briefing; readOnly?: boolean }>()
const emit = defineEmits<{ review: [target: ReviewTarget] }>()
const { t, matches, hasMatch, query, searching } = useBriefing(() => props.briefing)
const prefix = useId()
const reader = ref<HTMLElement>()
const outline = ref<HTMLDetailsElement>()
const page = ref<HTMLElement>()
const search = ref<HTMLInputElement>()
const compact = ref(false)
const selected = ref<string>()
const visible = computed(() => searching.value || !selected.value ? matches.value
    : matches.value.filter(group => group.cards.some(card => card.id === selected.value)))

function sectionIcon(id: string) {
    switch (id) {
        case 'topics': return Box
        case 'contexts.desktop': return Monitor
        case 'contexts.console-linux': return Terminal
        default: return PanelsTopLeft
    }
}

watch([query, () => props.briefing.project], () => {
    selected.value = searching.value ? undefined : matches.value[0]?.cards[0]?.id
    page.value?.scrollTo(0, 0)
    outline.value?.scrollTo(0, 0)
}, { immediate: true, flush: 'sync' })

async function locateCard(id: string) {
    if (searching.value && !hasMatch(id)) query.value = ''
    if (!hasMatch(id)) return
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
defineExpose({ focusSearch, locateCard })
</script>

<template>
    <div ref="reader" class="reader" :class="{ compact }">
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
                    <span :title="t('schema', { version: briefing.schemaVersion })">{{ t('briefing') }}</span>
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
                            <X :size="16" />
                        </button>
                        <kbd v-else>Ctrl K</kbd>
                    </div>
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
                            <span v-if="card.status !== 'confirmed'" :class="card.status">
                                <CircleMinus v-if="card.status === 'not_applicable'" :size="14" />
                                <CircleDashed v-else :size="14" />
                                {{ t(card.status) }}
                            </span>
                            <button
                                v-if="!readOnly" type="button" :aria-label="t('reviewCard', { title: card.title })"
                                @click="selected = card.id; emit('review', { id: card.id, title: card.title })"
                            >
                                <MessageSquareText :size="15" />
                                {{ t('review') }}
                            </button>
                        </header>
                        <p v-if="card.basis">{{ card.basis }}</p>
                        <div v-for="row in card.rows" :key="row.name" :class="{ field: row.name }">
                            <span v-if="row.name">{{ row.name }}</span>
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
                <p v-if="!visible.length" class="empty" role="status">{{ t('empty') }}</p>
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
summary, button, .byline, .coverage, .search-box, h2, header, header span, .field {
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
h3, .field b { color: var(--text); }
.field {
    justify-content: space-between;
    padding-top: calc(7 * var(--space-unit));
    gap: var(--space-1) var(--space-4-5);
    flex-wrap: wrap;
}
.field + .field { margin-top: calc(7 * var(--space-unit)); border-top: 1px solid var(--line); }
.field b { font-weight: 550; }
.field p { flex-basis: 100%; }
.hypothesis { margin-top: var(--space-1-5); color: var(--muted); }
.sources { margin-top: var(--space-2); font-size: var(--font-size-xs); color: var(--muted); }
.sources summary { gap: var(--space-1); width: fit-content; }
.sources summary:hover { color: var(--text); }
.sources p { margin: var(--space-1) 0 0 var(--space-4); }
.empty { margin: var(--space-4-5) var(--space-2); }

@container (max-width: 560px) {
    .sheet { padding: calc(22 * var(--space-unit)) var(--space-3-5) var(--space-10); }
    h1 { font-size: var(--font-size-2xl); }
    kbd { display: none; }
    article { padding: var(--space-3) var(--space-3-5); font-size: var(--font-size-sm); }
    header { gap: var(--space-1); }
    header span { order: 3; flex-basis: 100%; }
    header button { font-size: var(--font-size-xs); }
}
@media (pointer: coarse) {
    .reader { --search-height: max(44px, calc(43 * var(--size-unit))); }
    nav button, nav summary, header button, .compact .outline > summary { min-height: 44px; }
    .search-box input { font-size: max(1rem, var(--font-size-md)); }
    kbd { display: none; }
}
</style>
