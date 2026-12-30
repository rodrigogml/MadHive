export type Decision<T = boolean | string | string[]> =
    | { status: 'confirmed'; value: T; source: string }
    | { status: 'pending'; question: string; hypothesis?: string; source?: string }
    | { status: 'not_applicable'; reason: string }

export interface DecisionGroup {
    applies: boolean | null
    basis: string
    decisions: Record<string, Decision>
}

export interface Briefing {
    schemaVersion: string
    project: string
    scope: string
    coverage: 'partial' | 'complete'
    topics: Record<string, Decision<string>>
    contexts: Record<string, Record<string, DecisionGroup>>
}

export interface ReviewTarget {
    id: string
    title: string
}

/** Localiza uma decisão no documento sem gravar identificadores corporativos nele. */
export interface DefinitionTarget {
    path: string
    title: string
}
