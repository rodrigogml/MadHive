import { iconFor } from '../iconography/symbols'

// A barra de tarefas e o cabeçalho de cada janela usam o mesmo nome, ícone e caminho do menu.
export const systemMenu = [
  { id: 'knowledge', label: 'Conhecimento', menuTitle: 'Base de Conhecimento', icon: iconFor('knowledge'), sections: [
    { name: 'Especificação de software', items: [
      { id: 'knowledge', label: 'Cartões de definição', icon: iconFor('definition-cards') },
    ] },
    { name: 'Padrões de interface', items: [
      { id: 'iconography', label: 'Iconografia', icon: iconFor('iconography') },
    ] },
  ] },
  { id: 'settings', label: 'Configurações', icon: iconFor('settings'), sections: [
    { name: 'Geral', items: [
      { id: 'executor', label: 'Executor', icon: iconFor('executor') },
      { id: 'projects', label: 'Projetos', icon: iconFor('projects') },
    ] },
  ] },
] as const

export const projectMenu = [
  { id: 'artifacts', label: 'Artefatos', icon: iconFor('artifacts'), sections: [
    { name: 'Especificações', items: [
      { id: 'briefing', label: 'Discovery Briefing', icon: iconFor('briefing') },
    ] },
  ] },
] as const

const menus = [...systemMenu, ...projectMenu]
type Category = typeof menus[number]
export type WindowCategory = Category['id']
export type WindowId = Category['sections'][number]['items'][number]['id']

export const windows = Object.fromEntries(menus.flatMap(category =>
  category.sections.flatMap(section => section.items.map(item => [item.id, {
    title: item.label, icon: item.icon, category: category.id,
    context: category.label + ' · ' + section.name,
  }] as const)),
))
