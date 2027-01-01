import { provide, ref } from 'vue'
import { documentFormat } from './documentFormats'
import { createDocument, saveDocument, type EditableContent, type ExistingDestination } from './documentsApi'
import { saveAsKey, type DocumentId, type DocumentSession, type OpenDocument } from './useDocumentWindows'
import type DocumentDestination from './DocumentDestination.vue'

type Target = { name: string; path: string }

function samePath(left: Target, right: Target) {
  return left.name.toLowerCase() === right.name.toLowerCase() && left.path.toLowerCase() === right.path.toLowerCase()
}

/** Um destino só passa a identificar a aba após o servidor confirmar todo o texto e a revisão. */
export function useDocumentDestination(
  session: DocumentSession,
  project: () => string | undefined,
  published: (target: Target, fromExplorer: boolean) => void,
) {
  const destination = ref<InstanceType<typeof DocumentDestination>>()

  async function choose(folder: string, source?: { id: DocumentId; text: string; bom: boolean }) {
    const projectId = project()
    const origin = source && session.documents.get(source.id)
    if (!destination.value || !projectId || (source && !origin)) return
    let result: { file: OpenDocument; content: EditableContent } | undefined
    let replacing: (ExistingDestination & { target: Target }) | undefined
    const accepted = await destination.value.choose({
      mode: source ? 'saveAs' : 'new',
      path: folder,
      name: origin ? origin.name + (origin.untitled ? '.txt' : '') : 'Novo arquivo.txt',
      async submit(target, version) {
        if (projectId !== project()) throw new Error('O projeto mudou. Confira a pasta de destino.')
        const format = documentFormat(target.name, true)
        if (format !== 'text' && format !== 'markdown') {
          throw new Error('Escolha um nome de arquivo de texto permitido. Extensões binárias e nomes protegidos não são aceitos.')
        }
        for (const [id, file] of session.documents) {
          if (file.untitled || file.comparison || !samePath(file, target)) continue
          throw new Error(id === source?.id
            ? 'Este é o arquivo de origem. Escolha outro nome ou outra pasta.'
            : 'Esse arquivo já está aberto no MadEditor. Escolha outro destino ou feche a outra aba.')
        }
        const file: OpenDocument = {
          ...target, projectId, format, asText: documentFormat(target.name) === format ? undefined : true,
        }
        const text = source?.text ?? ''
        if (version) {
          if (!source || !replacing || version !== replacing.version || !samePath(replacing.target, target)) {
            throw new Error('Confirme novamente o destino da substituição.')
          }
          const base = replacing
          replacing = undefined
          result = { file, content: await saveDocument(file, base, text) }
        } else {
          replacing = undefined
          const content = await createDocument(file, source?.bom ? '\uFEFF' + text : text)
          if ('version' in content) {
            if (!source) throw new Error('Já existe um arquivo com esse nome. Escolha outro nome.')
            replacing = { target, ...content }
            return { conflict: content.version }
          }
          result = { file, content }
        }
        return {}
      },
    })
    if (!accepted || !result || projectId !== project()) return
    const { file, content } = result
    if (source) {
      session.documents.set(source.id, { ...file, readerKey: origin?.readerKey })
    } else {
      const id = session.register(projectId, file, file.format)
      session.initial.set(id, content)
    }
    published(file, !source)
    return content
  }

  provide(saveAsKey, (id, text, bom) => choose(session.documents.get(id)?.path ?? '', { id, text, bom }))
  return { destination, newFileAt: (folder: string) => choose(folder) }
}
