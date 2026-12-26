import { computed, ref } from 'vue'
import type { ProjectDetails, ProjectInput } from './projectApi'

function blank(): ProjectDetails {
  return { id: '', name: '', path: '', logo: null }
}

/** O último registro lido ou salvo é a referência para o indicador de alterações da janela. */
export function useProjectEditor() {
  const saved = ref<ProjectDetails>(blank())
  const draft = ref<ProjectDetails>(blank())
  const dirty = computed(() => {
    const current = draft.value
    return current.name !== saved.value.name || current.path !== saved.value.path
      || (current.logo ?? null) !== (saved.value.logo ?? null)
  })

  function reset(project: ProjectDetails = blank()) {
    saved.value = { ...project }
    draft.value = { ...project }
  }

  function input(): ProjectInput {
    const { name, path, logo } = draft.value
    if (!name.trim()) throw new Error('Informe o nome do projeto.')
    if (!path.trim()) throw new Error('Informe ou escolha a pasta do projeto no servidor.')
    return { name: name.trim(), path: path.trim(), logo: logo ?? null }
  }

  return { draft, saved, dirty, reset, input }
}
