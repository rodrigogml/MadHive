import { defineStore } from 'pinia'
import { computed, reactive, ref } from 'vue'
import { checkSession } from '../access/session'
import { readSetting, writeSetting } from '../preferences/browserSettings'
import { uuid } from './uuid'

type State = 'draft' | 'queued' | 'running' | 'completed' | 'needs_creator' | 'failed' | 'invalid' | 'uncertain'
export const conversationStates = {
  queued: 'Na fila', running: 'Em andamento', needs_creator: 'Aguarda resposta',
  draft: 'Rascunho', failed: 'Falha', invalid: 'Resposta inválida', uncertain: 'A conferir', completed: 'Concluída',
}
interface Summary {
  id: string
  title: string
  state: State
  updatedAt?: string
}
interface Option { id: string; label: string }
interface Question {
  type: 'question'
  question: string
  options: Option[]
  multiple: boolean
  free_text: true
}
export interface CardReference {
  id: string
  title: string
  revision: string
}
type ReviewTarget = Pick<CardReference, 'id' | 'revision'>
export interface ProjectAttachment {
  project: string
  path: string
  name: string
}
export interface Proposal {
  revision: string
  changes: {
    action: 'revise'
    scope: 'corporate'
    kind: 'card'
    target: string
    proposal: string | { question: string }
    rationale: string
    evidence: string[]
    impact: string
  }[]
}
export interface ProposalDecision {
  state: 'approved' | 'declined'
  at: string
  pending?: true
  publication?: { at: string; revision: string }
}
export interface ProposalComparison {
  comparisonId: string
  card: CardReference & ({ question: string; intent?: never } | { question?: never; intent: string })
  consumers: { work: string; title: string; path: string }[]
  current: boolean
  proposal: Proposal
  decision: ProposalDecision | null
}
export interface Message {
  id: string
  author: 'creator' | 'mh-hexa-knowledge-curator' | 'system'
  text: string
  replyTo: string | null
  createdAt: string
  reference?: CardReference
  attachments?: { name: string }[]
  proposal?: Proposal
  decision?: ProposalDecision
  blocks?: ({ type: 'text'; text: string } | Question)[]
  activity?: { kind: 'comment' | 'execution' | 'summary'; text: string }[]
}
interface Thread extends Summary { messages: Message[] }
interface Draft {
  text: string
  reference?: CardReference
  attachments?: ProjectAttachment[]
  answer?: { messageId: string; options: Option[]; prefix: string }
  attempt?: { text: string; replyTo: string | null; clientMessageId: string; reference?: ReviewTarget; attachments?: ProjectAttachment[] }
}

export const messageLimit = 8000
const selection = 'madhive.chat.corporate'
const apiRoot = '/api/chat/conversations'

class ConversationConflict extends Error {}

async function request<T>(path = '', body?: object, signal?: AbortSignal, fallback?: string): Promise<T> {
  const response = await fetch(apiRoot + path, {
    method: body ? 'POST' : 'GET',
    cache: 'no-store',
    signal,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
    },
    body: body && JSON.stringify(body),
  })
  checkSession(response)
  if (!response.ok) {
    const data = await response.json().catch(() => null)
    if (response.status === 409 && data?.code === 'reference_changed') {
      throw new Error(data.message || 'O cartão mudou. Reabra a definição para iniciar outra revisão.')
    }
    if (response.status === 409) throw new ConversationConflict(data?.message || fallback || 'Atualize a conversa.')
    if ([422, 503].includes(response.status) && data?.message) throw new Error(data.message)
    if (fallback) throw new Error(fallback)
    throw new Error(body ? 'Não foi possível confirmar o envio. Tente enviar novamente.' : 'Não foi possível carregar a conversa.')
  }
  return response.json()
}

function empty(id = uuid()): Thread {
  return { id, title: 'Nova conversa', state: 'draft', messages: [] }
}

function sameCard(first?: ReviewTarget, second?: ReviewTarget) {
  return first?.id === second?.id && first?.revision === second?.revision
}

function hasContent(item: Draft) {
  return !!(item.reference || item.text.trim() || item.attachments?.length)
}

const attachmentKey = (item: ProjectAttachment) => JSON.stringify([item.project, item.path, item.name])
const sameAttachments = (first?: ProjectAttachment[], second?: ProjectAttachment[]) =>
  JSON.stringify(first?.map(attachmentKey) ?? []) === JSON.stringify(second?.map(attachmentKey) ?? [])

function description(error: unknown, fallback: string) {
  return error instanceof Error && !(error instanceof TypeError || error instanceof SyntaxError)
    ? error.message : fallback
}

/** O Chat corporativo sobrevive à troca de ferramenta, projeto e tamanho da tela. Só o ID selecionado vai ao navegador. */
export const useChat = defineStore('corporate-chat', () => {
  const catalog = ref<Summary[]>([])
  const history = ref<Thread>(empty())
  const drafts = reactive(new Map<string, Draft>())
  const loading = ref(false)
  const sending = ref(false)
  const error = ref('')
  const retry = ref<string>()
  const focusReview = ref(false)
  const waiting = computed(() => ['queued', 'running'].includes(history.value.state))
  const last = computed(() => history.value.messages.at(-1))
  const pending = computed(() => history.value.state === 'needs_creator' ? last.value : undefined)
  const question = computed(() => pending.value?.blocks?.find(block => block.type === 'question'))
  const hasDrafts = computed(() => [...drafts.values()].some(hasContent))
  const draft = computed(() => {
    const { id } = history.value
    if (!drafts.has(id)) drafts.set(id, { text: '' })
    return drafts.get(id)!
  })
  const conversations = computed(() => {
    const local: Summary[] = []
    for (const [id, item] of drafts) {
      if (!hasContent(item) || catalog.value.some(thread => thread.id === id)) continue
      local.push({ id, state: 'draft', title: item.text.trim().slice(0, 62) || item.reference?.title || item.attachments?.[0]?.name || 'Nova conversa' })
    }
    return [...local, ...catalog.value]
  })
  const answer = computed(() => {
    const { answer, text } = draft.value
    if (answer && answer.messageId === pending.value?.id &&
        (text === answer.prefix || text.startsWith(answer.prefix + '\n'))) return answer
  })
  let initialized = false
  let visible = false
  let timer: number | undefined
  let sequence = 0

  function choose(option: Option) {
    if (!pending.value || !question.value || sending.value) return
    const current = answer.value
    const selected = current?.options ?? []
    const options = selected.some(item => item.id === option.id)
      ? selected.filter(item => item.id !== option.id)
      : question.value.multiple ? [...selected, option] : [option]
    const prefix = options.map(item => item.label).join('\n')
    const notes = current ? draft.value.text.slice(current.prefix.length).replace(/^\n/, '') : draft.value.text
    draft.value.text = [prefix, notes].filter(Boolean).join('\n')
    draft.value.answer = prefix ? { messageId: pending.value.id, options, prefix } : undefined
  }

  // Reconsultas são restritas ao turno em andamento da conversa visível.
  function schedule() {
    clearTimeout(timer)
    if (visible && waiting.value && !retry.value) {
      timer = window.setTimeout(() => open(history.value.id, true), 1200)
    }
  }

  function selectThread(thread: Thread) {
    history.value = thread
    if (thread.state !== 'draft') {
      const saved = catalog.value.find(item => item.id === thread.id)
      if (saved) {
        saved.state = thread.state
        saved.title = thread.title
      } else {
        catalog.value.unshift({ id: thread.id, title: thread.title, state: thread.state })
      }
      const form = drafts.get(thread.id)
      if (form?.attempt && form.text.trim() === form.attempt.text && sameCard(form.reference, form.attempt.reference) &&
          sameAttachments(form.attachments, form.attempt.attachments) &&
          thread.messages.some(message => message.id === form.attempt?.clientMessageId)) drafts.delete(thread.id)
    }
    writeSetting(selection, thread.state === 'draft' ? undefined : thread.id)
    schedule()
  }

  /** Abrir o seletor de destino não muda o histórico nem o rascunho exibido no painel. */
  async function reviewConversations(signal?: AbortSignal): Promise<Summary[]> {
    try {
      const result = await request<{ conversations: Summary[] }>('', undefined, signal)
      signal?.throwIfAborted()
      catalog.value = result.conversations
      return conversations.value
    } catch (e) {
      throw new Error(description(e, 'Não foi possível carregar as conversas. Confira sua conexão.'))
    }
  }

  /** Confere o destino antes de trocar de conversa. O vínculo só segue ao servidor com o envio explícito. */
  async function attachmentThread(conversationId?: string, signal?: AbortSignal) {
    if (sending.value || loading.value) throw new Error('Aguarde o Chat concluir a operação atual.')
    const local = conversations.value.find(item => item.id === conversationId)?.state === 'draft'
    try {
      const thread = conversationId && !local
        ? await request<Thread>('/' + conversationId, undefined, signal)
        : empty(conversationId)
      signal?.throwIfAborted()
      return thread
    } catch (e) {
      throw new Error(description(e, 'Não foi possível consultar a conversa. Confira sua conexão.'))
    }
  }

  function openAttachmentThread(thread: Thread) {
    // Uma consulta em segundo plano da conversa anterior pode terminar após a escolha do destino.
    sequence++
    initialized = true
    error.value = ''
    retry.value = undefined
    selectThread(thread)
    focusReview.value = true
  }

  async function attachReview(reference: CardReference, conversationId?: string, signal?: AbortSignal) {
    const thread = await attachmentThread(conversationId, signal)
    checkReviewTarget(thread, reference)
    openAttachmentThread(thread)
    draft.value.reference = { ...reference }
  }

  async function attachFiles(files: ProjectAttachment[], conversationId?: string, signal?: AbortSignal) {
    const thread = await attachmentThread(conversationId, signal)
    checkAttachmentTarget(thread)
    const previous = drafts.get(thread.id)?.attachments ?? []
    const combined = [...new Map([...previous, ...files].map(file => [attachmentKey(file), file])).values()]
    if (combined.length > 10) throw new Error('Escolha até 10 arquivos por mensagem.')
    openAttachmentThread(thread)
    draft.value.attachments = combined
  }

  function checkAttachmentTarget(thread: Thread) {
    if (thread.state === 'needs_creator') {
      throw new Error('A Hexa aguarda uma resposta nesta conversa. Responda à pergunta ou escolha outra conversa.')
    }
    if (thread.state === 'running' || thread.state === 'queued') {
      throw new Error('Há um envio em andamento nesta conversa. Aguarde a resposta ou escolha outra conversa.')
    }
    if (thread.state === 'uncertain') {
      throw new Error('O último envio desta conversa precisa ser conferido. Escolha outra conversa.')
    }
  }

  function checkReviewTarget(thread: Thread, reference: CardReference) {
    checkAttachmentTarget(thread)
    const current = drafts.get(thread.id)?.reference
    if (current && !sameCard(current, reference)) {
      throw new Error('Este rascunho já tem um cartão anexado. Remova a referência no Chat ou escolha outra conversa.')
    }
  }

  async function proposalRequest(
    responseId: string, command?: { comparisonId: string; action: ProposalDecision['state'] | 'publish' }, signal?: AbortSignal,
  ) {
    const id = history.value.id
    const publishing = command?.action === 'publish'
    const path = `/${id}/proposals/${responseId}` + (publishing ? '/publish' : '')
    const body = command && (publishing
      ? { comparisonId: command.comparisonId }
      : { comparisonId: command.comparisonId, decision: command.action })
    const fallback = !command ? 'Não foi possível comparar a proposta. Tente novamente.'
      : publishing ? 'Não foi possível confirmar a publicação. Consulte a proposta novamente.'
        : 'Não foi possível confirmar a decisão. Consulte a proposta novamente.'
    try {
      const comparison = await request<ProposalComparison>(path, body, signal, fallback)
      signal?.throwIfAborted()
      if (publishing && !comparison.decision?.publication) throw new Error(fallback)
      if (id === history.value.id && comparison.decision) {
        const message = history.value.messages.find(item => item.id === responseId && item.proposal)
        if (message) message.decision = comparison.decision
      }
      return comparison
    } catch (e) {
      throw new Error(description(e, fallback))
    }
  }

  function compareProposal(responseId: string, signal?: AbortSignal) {
    return proposalRequest(responseId, undefined, signal)
  }

  function decideProposal(responseId: string, comparisonId: string, decision: ProposalDecision['state']) {
    return proposalRequest(responseId, { comparisonId, action: decision })
  }

  function publishProposal(responseId: string, comparisonId: string) {
    return proposalRequest(responseId, { comparisonId, action: 'publish' })
  }

  /** Um ajuste inicia outra revisão pelo prompt. A proposta anterior continua no histórico. */
  function prepareAdjustment(responseId: string, comparison: ProposalComparison) {
    if (sending.value || loading.value) throw new Error('Aguarde o Chat concluir a operação atual.')
    if (retry.value) throw new Error('Atualize a conversa antes de pedir um ajuste.')
    const { id, title, revision } = comparison.card
    const proposal = history.value.messages.find(item => item.id === responseId)?.proposal
    if (!proposal || proposal.revision !== comparison.proposal.revision || proposal.changes.some(change => change.target !== id)) {
      throw new Error('A conversa mudou. Abra a proposta novamente.')
    }
    if (!comparison.current || proposal.revision !== revision) {
      throw new Error('O cartão mudou. Abra a definição atual e inicie outra revisão.')
    }
    checkReviewTarget(history.value, comparison.card)
    const previous = comparison.proposal.changes.map(({ proposal }) =>
      '“' + (typeof proposal === 'string' ? proposal : proposal.question) + '”').join('\n')
    const quote = 'Proposta anterior da Hexa\n' + previous
    const form = draft.value
    if (!form.text.includes(quote)) {
      const adjustment = 'Ajuste a proposta e apresente a redação final da pergunta para aprovação.'
      form.text = [quote, adjustment, form.text].filter(Boolean).join('\n\n')
    }
    form.reference = { id, title, revision }
    error.value = ''
    focusReview.value = true
  }

  function removeReference() {
    if (sending.value) return
    delete draft.value.reference
    error.value = ''
  }

  function removeAttachment(file: ProjectAttachment) {
    if (sending.value) return
    const remaining = draft.value.attachments?.filter(item => attachmentKey(item) !== attachmentKey(file))
    draft.value.attachments = remaining?.length ? remaining : undefined
    error.value = ''
  }

  async function open(id?: string, background = false) {
    if (sending.value && !background) return
    if (!initialized) return activate(visible)
    const attempt = ++sequence
    const recovering = id && retry.value === id
    clearTimeout(timer)
    loading.value = !background
    error.value = ''
    retry.value = undefined
    try {
      const saved = catalog.value.find(item => item.id === id)
      const thread = saved || recovering ? await request<Thread>('/' + id) : empty(id)
      if (attempt !== sequence) return
      selectThread(thread)
    } catch (e) {
      if (attempt !== sequence) return
      error.value = description(e, 'Não foi possível consultar a conversa. Confira sua conexão.')
      retry.value = id
    } finally {
      if (attempt === sequence) loading.value = false
    }
  }

  async function activate(active: boolean) {
    visible = active
    clearTimeout(timer)
    if (!active || loading.value || sending.value) return
    if (initialized) {
      if (waiting.value) await open(history.value.id, true)
      return
    }
    loading.value = true
    error.value = ''
    retry.value = undefined
    try {
      await reviewConversations()
      initialized = true
      const selected = readSetting(selection)
      const resume = hasContent(draft.value) ? history.value.id : catalog.value.find(item => item.id === selected)?.id
      await open(resume ?? catalog.value[0]?.id)
    } catch (e) {
      loading.value = false
      error.value = description(e, 'Não foi possível carregar as conversas. Confira sua conexão.')
      retry.value = 'catalog'
    }
  }

  function reload() {
    return retry.value === 'catalog' ? activate(true) : open(retry.value ?? history.value.id)
  }

  function validation(text: string) {
    if (!initialized || retry.value) return 'Atualize a conversa antes de enviar.'
    if (waiting.value) return 'Aguarde a resposta da Hexa antes de enviar outra mensagem.'
    if (history.value.state === 'uncertain') return 'Confira o envio interrompido e inicie outra conversa.'
    if (pending.value && (draft.value.reference || draft.value.attachments?.length)) {
      return 'Remova os anexos antes de responder à pergunta pendente.'
    }
    if (!text) return 'Escreva uma mensagem para a Hexa.'
    if ([...text].length > messageLimit) return 'Reduza a mensagem para até 8.000 caracteres.'
    return ''
  }

  async function send() {
    if (sending.value || loading.value) return
    const thread = history.value
    const form = draft.value
    const text = form.text.trim()
    error.value = validation(text)
    if (error.value) return

    // Mesmo recibo para um novo envio do mesmo conteúdo após uma falha de rede.
    const replyTo = pending.value?.id ?? null
    if (form.attempt?.text !== text || form.attempt.replyTo !== replyTo || !sameCard(form.reference, form.attempt.reference)
        || !sameAttachments(form.attachments, form.attempt.attachments)) {
      const reference = form.reference && { id: form.reference.id, revision: form.reference.revision }
      form.attempt = { text, replyTo, clientMessageId: uuid(), reference, attachments: form.attachments?.map(file => ({ ...file })) }
    }
    sending.value = true
    try {
      const receipt = await request<{ receiptId: string }>('/' + thread.id + '/messages', form.attempt)
      if (!receipt.receiptId) throw new Error('O servidor não confirmou o envio. Tente enviar novamente.')
      drafts.delete(thread.id)
      if (thread.state === 'draft') thread.title = text.slice(0, 62)
      thread.state = 'queued'
      const current: Summary = { id: thread.id, title: thread.title, state: thread.state }
      catalog.value = [current, ...catalog.value.filter(item => item.id !== thread.id)]
      writeSetting(selection, thread.id)
      await open(thread.id, true)
    } catch (e) {
      if (e instanceof ConversationConflict) retry.value = thread.id
      error.value = description(e, 'Não foi possível confirmar o envio. Tente enviar novamente.')
    } finally {
      sending.value = false
    }
  }

  return {
    history, conversations, draft, hasDrafts, answer, pending, loading, waiting, sending, error, retry,
    activate, reload, open, choose, send, reviewConversations, attachReview, attachFiles, focusReview, removeReference, removeAttachment,
    compareProposal, decideProposal, publishProposal, prepareAdjustment,
  }
})
