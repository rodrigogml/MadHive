import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import ptBR from './pt-BR'
import type { Briefing, Decision, DecisionGroup } from './types'

function normalize(text: string) {
    return text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim()
}

function capitalize(text: string) {
    return text.charAt(0).toUpperCase() + text.slice(1)
}

export function useBriefing(briefing: () => Briefing) {
    const { t, te, locale } = useI18n({ messages: { 'pt-BR': ptBR }, fallbackRoot: false })
    const languages = computed(() => new Intl.DisplayNames(locale.value, {
        type: 'language',
        languageDisplay: 'standard',
        fallback: 'none',
    }))

    function label(key: string) {
        if (te('labels.' + key)) return t('labels.' + key)
        return capitalize(key.replace(/-/g, ' ').replace(/[A-Z]/g, c => ' ' + c.toLowerCase()))
    }

    function languageName(code: string) {
        try {
            const name = languages.value.of(code)
            return name ? capitalize(name) + ' · ' + code : code
        } catch (error) {
            if (error instanceof RangeError) return code
            throw error
        }
    }

    function decisionText(decision: Decision) {
        if (decision.status === 'pending') return decision.question
        if (decision.status === 'not_applicable') return decision.reason
        const value = decision.value
        if (typeof value === 'boolean') return t(value ? 'yes' : 'no')
        return Array.isArray(value) ? value.map(languageName).join(', ') : value
    }

    function pointer(...segments: string[]) {
        return '/' + segments.map(segment => segment.replaceAll('~', '~0').replaceAll('/', '~1')).join('/')
    }

    function cardData(parentId: string, parentName: string, key: string, data: Decision<string> | DecisionGroup) {
        const name = label(key)
        const title = parentName + ' · ' + name
        const group = 'decisions' in data
        const fields = group ? Object.entries(data.decisions) : [[key, data] as const]
        const rows = fields.map(([field, decision]) => {
            const fieldName = group ? label(field) : ''
            return {
                name: fieldName,
                target: {
                    title: group ? title + ' · ' + fieldName : title,
                    path: group ? pointer('contexts', parentId.slice('contexts.'.length), key, 'decisions', field)
                        : pointer('topics', key),
                },
                text: decisionText(decision),
                hypothesis: decision.status === 'pending' ? decision.hypothesis : undefined,
                source: 'source' in decision ? decision.source : undefined,
                status: decision.status,
            }
        })
        const status = !group ? data.status
            : data.applies === null ? 'applicabilityPending'
            : !data.applies ? 'not_applicable'
            : rows.some(row => row.status === 'pending') ? 'pending' : 'confirmed'
        const basis = group ? data.basis : ''
        return { id: parentId + '.' + key, title, name, status, basis, rows }
    }

    const filter = ref<'all' | Decision['status']>('all')
    function filterCard(card: ReturnType<typeof cardData>) {
        const rows = card.rows.filter(row => filter.value === 'all' || row.status === filter.value)
        if (!rows.length) return []
        const status = filter.value === 'all' || card.status === 'applicabilityPending' ? card.status : filter.value
        const sources = new Map<string, string[]>()
        for (const row of rows) {
            if (!row.source) continue
            const labels = sources.get(row.source) ?? []
            labels.push(row.name)
            sources.set(row.source, labels)
        }
        const index = normalize([
            card.title, t(status), card.basis,
            ...rows.flatMap(row => [row.name, row.text, row.hypothesis, row.source, t(row.status)]),
        ].join(' '))

        return terms.value.every(term => index.includes(term)) ? [{ ...card, status, rows, sources }] : []
    }

    function section(id: string, name: string, entries: Record<string, Decision<string> | DecisionGroup>) {
        return {
            id, name,
            cards: Object.entries(entries).map(([key, value]) => cardData(id, name, key, value)),
        }
    }

    const sections = computed(() => [
        section('topics', t('product'), briefing().topics),
        ...Object.entries(briefing().contexts).map(([key, groups]) =>
            section('contexts.' + key, label(key), groups)),
    ])
    const query = ref('')
    const counts = computed(() => {
        const totals = { all: 0, confirmed: 0, pending: 0, not_applicable: 0 }
        for (const section of sections.value) {
            for (const card of section.cards) {
                for (const row of card.rows) {
                    totals.all++
                    totals[row.status]++
                }
            }
        }
        return totals
    })
    const terms = computed(() => normalize(query.value).split(/\s+/).filter(Boolean))
    const searching = computed(() => terms.value.length > 0)
    const matches = computed(() => sections.value.map(section => ({
        ...section,
        cards: section.cards.flatMap(filterCard),
    })).filter(section => section.cards.length))

    function hasMatch(id: string) {
        return matches.value.some(group => group.cards.some(card => card.id === id))
    }

    return { t, query, filter, counts, searching, matches, hasMatch }
}
