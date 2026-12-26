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

    function card(parentId: string, parentName: string, key: string, data: Decision<string> | DecisionGroup) {
        const name = label(key)
        const title = parentName + ' · ' + name
        const group = 'decisions' in data
        const fields = group ? Object.entries(data.decisions) : [[key, data] as const]
        const rows = fields.map(([field, decision]) => ({
            name: group ? label(field) : '',
            text: decisionText(decision),
            hypothesis: decision.status === 'pending' ? decision.hypothesis : undefined,
            source: 'source' in decision ? decision.source : undefined,
            status: decision.status,
        }))
        const status = !group ? data.status
            : data.applies === null ? 'applicabilityPending'
            : !data.applies ? 'not_applicable'
            : rows.some(row => row.status === 'pending') ? 'pending' : 'confirmed'
        const basis = group ? data.basis : ''
        const sources = new Map<string, string[]>()
        for (const row of rows) {
            if (!row.source) continue
            const labels = sources.get(row.source) ?? []
            labels.push(row.name)
            sources.set(row.source, labels)
        }
        const index = normalize([
            title, t(status), basis,
            ...rows.flatMap(row => [row.name, row.text, row.hypothesis, row.source, t(row.status)]),
        ].join(' '))

        return { id: parentId + '.' + key, title, name, status, basis, rows, sources, index }
    }

    function section(id: string, name: string, entries: Record<string, Decision<string> | DecisionGroup>) {
        return {
            id, name,
            cards: Object.entries(entries).map(([key, value]) => card(id, name, key, value)),
        }
    }

    const sections = computed(() => [
        section('topics', t('product'), briefing().topics),
        ...Object.entries(briefing().contexts).map(([key, groups]) =>
            section('contexts.' + key, label(key), groups)),
    ])
    const query = ref('')
    const terms = computed(() => normalize(query.value).split(/\s+/).filter(Boolean))
    const searching = computed(() => terms.value.length > 0)
    const matches = computed(() => sections.value.map(section => ({
        ...section,
        cards: section.cards.filter(card => terms.value.every(term => card.index.includes(term))),
    })).filter(section => section.cards.length))

    function hasMatch(id: string) {
        return matches.value.some(group => group.cards.some(card => card.id === id))
    }

    return { t, query, searching, matches, hasMatch }
}
