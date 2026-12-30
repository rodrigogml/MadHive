import { iconFor } from '../iconography/symbols'
import ProjectFiles from './ProjectFiles.vue'
import WorkspaceChat from './WorkspaceChat.vue'

export const chatTool = { id: 'chat', label: 'Chat', icon: iconFor('conversations'), view: WorkspaceChat } as const

export const menuTools = [
  { id: 'files', label: 'Arquivos do projeto', icon: iconFor('project-files'), view: ProjectFiles },
] as const

export const workspaceTools = [chatTool, ...menuTools] as const
export type ToolId = typeof workspaceTools[number]['id']
