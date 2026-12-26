import { defineStore } from 'pinia'
import { computed, reactive, ref } from 'vue'
import { checkSession } from '../access/session'
import { readSetting, writeSetting } from '../preferences/browserSettings'
import type { Briefing, Decision, ReviewTarget } from '../briefing/types'

interface Thread {
  id: string
  title: string
}

interface Project {
  briefing: Briefing
  revision: string
  conversations: Thread[]
  transport: 'simulated' | 'codex'
}

interface Option {
  id: string
  label: string
}

export interface QuestionBlock {
  type: 'question'
  question: string
  multiple: boolean
  free_text: true
  options: Option[]
}

export interface Proposal {
  revision: string
  changes: { path: string; title: string; before: Decision; after: Decision }[]
  preserved: { path: string; title: string; current: Decision }[]
}

interface Message {
  id: string
  author: 'creator' | 'discovery' | 'system'
  text: string
  createdAt: string
  reference: string | null
  blocks?: ({ type: 'text'; text: string } | QuestionBlock)[]
  activity?: { kind: 'comment' | 'execution' | 'summary'; text: string }[]
  proposal?: Proposal
}

interface History extends Thread {
  messages: Message[]
  state: 'draft' | 'queued' | 'running' | 'needs_creator' | 'continue' | 'failed' | 'invalid' | 'uncertain' | 'completed'
}

interface Draft {
  text: string
  reference?: ReviewTarget
  answer?: { messageId: string; options: Option[]; prefix: string }
  attempt?: { fingerprint: string; clientMessageId: string }
}

const discovery = location.pathname.replace(/\/+$/, '') === '/discovery'
const apiRoot = discovery ? '/api/discovery/' : '/api/'
const selection = 'madhive.calculadora.conversation' + (discovery ? '.codex' : '')
export const messageLimit = 4000

async function api<T>(path: string, body?: object): Promise<T> {
  const response = await fetch(apiRoot + path, {
    method: body ? 'POST' : 'GET',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')!.content,
    },
    body: body ? JSON.stringify(body) : undefined,
  })
  checkSession(response)
  if (!response.ok) {
    const data = await response.json().catch(() => ({}))
    throw new Error([409, 422, 503].includes(response.status) && data.message ? data.message : 'Não foi possível concluir a operação. Confira a conexão com o servidor.')
  }
  return response.json()
}

/** Gera um UUID v4 também quando o navegador omite randomUUID em páginas HTTP. */
function uuid(): string {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID()

  const bytes = crypto.getRandomValues(new Uint8Array(16))
  bytes[6] = (bytes[6] & 0x0f) | 0x40
  bytes[8] = (bytes[8] & 0x3f) | 0x80
  const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('')
  return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-')
}

function empty(): History {
  return { id: uuid(), title: 'Nova conversa', messages: [], state: 'draft' }
}

export const useConversation = defineStore('conversation', () => {
  const project = ref<Project>()
  const history = ref<History>(empty())
  const drafts = reactive<Record<string, Draft>>({})
  const hasDrafts = computed(() => Object.values(drafts).some(item => item.text.trim() || item.reference))
  const draft = computed(() => {
    const id = history.value.id
    drafts[id] ??= { text: '' }
    return drafts[id]
  })
  const last = computed(() => history.value.messages.at(-1))
  const question = computed(() => {
    if (history.value.state !== 'needs_creator' || last.value?.author !== 'discovery') return
    return last.value.blocks?.slice().reverse().find(block => block.type === 'question')
  })
  const answer = computed(() => {
    const { answer, text } = draft.value
    if (answer && answer.messageId === last.value?.id && text.startsWith(answer.prefix)) return answer
  })
  const waiting = computed(() => ['queued', 'running'].includes(history.value.state))
  const sending = ref(false)
  const loading = ref(false)
  const error = ref('')
  const overLimit = computed(() => draft.value.text.length > messageLimit)
  const canSend = computed(() => !sending.value && !loading.value && !waiting.value && !overLimit.value
    && history.value.state !== 'uncertain' && !!draft.value.text.trim())
  let sequence = 0
  let timer: number | undefined

  /** A escolha só substitui o trecho gerado. Se o criador o reescrever, o texto vira uma resposta livre. */
  function choose(option: Option) {
    if (!question.value || !last.value || sending.value || loading.value) return
    const current = answer.value
    const selected = current?.options ?? []
    const options = selected.some(item => item.id === option.id)
      ? selected.filter(item => item.id !== option.id)
      : question.value.multiple ? [...selected, option] : [option]
    const prefix = options.map(item => item.label).join('\n')
    const notes = draft.value.text.slice(current?.prefix.length ?? 0)
    if (!prefix) draft.value.text = notes.replace(/^\n/, '')
    else if (current) draft.value.text = prefix + notes
    else draft.value.text = [prefix, notes].filter(Boolean).join('\n')
    draft.value.answer = prefix ? { messageId: last.value.id, options, prefix } : undefined
  }

  function describe(e: unknown) {
    error.value = e instanceof Error && !(e instanceof TypeError) ? e.message : 'Servidor indisponível. Confira a conexão.'
  }

  async function open(id?: string, target?: ReviewTarget, background = false) {
    const request = ++sequence
    clearTimeout(timer)
    error.value = ''
    // Consultas periódicas da conversa ativa mantêm as mensagens visíveis.
    loading.value = !background
    try {
      const data = id ? await api<History>('conversations/' + id) : empty()
      if (request !== sequence) return
      history.value = data
      writeSetting(selection, id)
      if (target) draft.value.reference = target
      if (waiting.value) timer = window.setTimeout(() => open(data.id, undefined, true), 950)
    } catch (e) {
      if (request === sequence) describe(e)
    } finally {
      if (request === sequence) loading.value = false
    }
  }

  async function initialize() {
    error.value = ''
    try {
      project.value = await api<Project>('workspace')
      const selected = readSetting(selection)
      const current = project.value.conversations.find(t => t.id === selected)
      await open(current?.id ?? project.value.conversations[0]?.id)
    } catch (e) { describe(e) }
  }

  async function send() {
    const thread = history.value
    const form = draft.value
    if (!canSend.value || !project.value) return
    const content = {
      text: form.text.trim(), reference: form.reference?.id ?? null, revision: project.value.revision,
      replyTo: thread.state === 'needs_creator' ? last.value!.id : null,
    }
    const fingerprint = JSON.stringify(content)
    if (form.attempt?.fingerprint !== fingerprint) form.attempt = { fingerprint, clientMessageId: uuid() }
    sending.value = true
    error.value = ''
    try {
      await api('conversations/' + thread.id + '/messages', { ...content, clientMessageId: form.attempt.clientMessageId })
      writeSetting(selection, thread.id)
      const title = thread.state === 'draft' ? content.text.slice(0, 62) : thread.title
      project.value.conversations = [{ id: thread.id, title }, ...project.value.conversations.filter(c => c.id !== thread.id)]
      delete drafts[thread.id]
      thread.state = 'queued'
      await open(thread.id, undefined, true)
    } catch (e) { describe(e) }
    finally { sending.value = false }
  }

  return {
    project, history, draft, hasDrafts, question, answer, choose, overLimit, canSend,
    waiting, sending, loading, error, open, initialize, send,
  }
})
