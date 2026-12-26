// Recorte de mh-docs/discovery/madhive.json e docs/ide-de-projeto.md para a troca de projeto.
const exemploMadHive = {
  groups: [
    {name:'Empresa', glyph:'briefcase-business', ids:['mhPurpose','mhProducts','mhScope']},
    {name:'Coordenação', glyph:'workflow', ids:['mhFavo','mhAuthority','mhTeam']},
    {name:'Interface web', glyph:'app-window', ids:['mhAccess','mhWorkspace','mhReview','mhChat','mhLanguages','mhRtl']}
  ],
  topics: {
    mhPurpose: {
      name:'Objetivo', icon:'target', source:'Apresentação do MadHive',
      question:'Que trabalho a empresa deve realizar?',
      fields:[{label:'Missão',kind:'text',value:'Organizar uma software house gerenciada por IAs para desenvolver novos produtos, assumir sistemas existentes e evoluir a própria empresa.'}]
    },
    mhProducts: {
      name:'Produtos internos', icon:'package', source:'Estratégia de reúso',
      question:'O que a empresa pode reaproveitar entre projetos?',
      fields:[{label:'Reúso',kind:'text',value:'Uma necessidade de um projeto pode dar origem a componentes, bibliotecas e ferramentas mantidos por especialistas da empresa.'}]
    },
    mhScope: {
      name:'Primeira entrega', icon:'flag', source:'Prioridades do produto',
      question:'Até qual entrega a primeira versão precisa acompanhar um novo projeto para ser utilizável?',
      fields:[{label:'Escopo inicial',value:null}]
    },
    mhFavo: {
      name:'Papel do Favo', icon:'hexagon', source:'Limites de atuação do Favo',
      question:'Qual é a responsabilidade do Favo nas conversas?',
      fields:[{label:'Responsabilidade',kind:'text',value:'Favo é o contato inicial e coordena os encaminhamentos. O fundador pode escolher qualquer especialista diretamente. Favo não acessa arquivos, código ou ferramentas de execução, nem produz ou avalia entregas.'}]
    },
    mhAuthority: {
      name:'Autorizações', icon:'shield-check', source:'Autonomia do Favo',
      question:'Quais encaminhamentos o Favo poderá disparar automaticamente e quais precisarão da sua autorização?',
      fields:[{label:'Encaminhamentos automáticos',value:null}]
    },
    mhTeam: {
      name:'Especialistas', icon:'users', source:'Estratégia de migração',
      question:'Onde ficam os especialistas e quem orquestra os processos?',
      fields:[{label:'Catálogo e processos',kind:'text',value:'O BigHeads mantém o catálogo de origem. A empresa revisa os especialistas conforme a demanda e mantém os pacotes adaptados no MadHive. O The Last Fool orquestra os processos.'}]
    },
    mhAccess: {
      name:'Acesso ao MadHive', icon:'key-round', source:'Acesso à primeira versão',
      question:'Quem pode usar a interface web na primeira versão?',
      fields:[{label:'Usuário',value:'Somente o fundador'},{label:'Exigir login',value:'Sim, com e-mail e senha'},{label:'Cadastro',value:'Diretamente no banco'}]
    },
    mhWorkspace: {
      name:'Área de trabalho', icon:'panels-top-left', source:'Navegação por projeto',
      question:'Como organizar o menu, as janelas e a conversa no desktop?',
      fields:[
        {label:'Navegação',kind:'text',value:'A barra superior fixa permite trocar o projeto. O projeto escolhido define as seções do menu à esquerda, as ferramentas, as janelas e os diálogos disponíveis.'},
        {label:'Conversa',kind:'text',value:'O chat acompanha a troca de janelas. Pode ficar junto ao menu ou na borda direita. Arraste a divisória para ajustar a largura.'}
      ]
    },
    mhReview: {
      name:'Revisão do Briefing', icon:'book-open-text', source:'Navegação e revisão de cartões',
      question:'Como reabrir uma decisão com o curador?',
      fields:[{label:'Fluxo de revisão',kind:'text',value:'A árvore e a busca ajudam a localizar o cartão. Revisar anexa a referência a uma conversa nova ou existente. O Discovery recebe o pedido quando o usuário envia a mensagem. O cartão permanece disponível para leitura.'}]
    },
    mhChat: {
      name:'Blocos de resposta', icon:'messages-square', source:'Interação com o especialista',
      question:'Como o especialista pode conduzir uma pergunta na conversa?',
      fields:[{label:'Interação',kind:'text',value:'Uma mensagem pode combinar texto, referências e perguntas de seleção única ou múltipla. Os controles se adaptam à largura da conversa e o usuário pode complementar as escolhas com texto livre.'}]
    },
    mhLanguages: {
      name:'Idiomas da entrega', icon:'languages', source:'Texto da interface web',
      question:'Quais idiomas estarão disponíveis na primeira versão da interface?',
      fields:[{label:'Idiomas iniciais',value:null}]
    },
    mhRtl: {
      name:'Direção de escrita', icon:'align-right', source:'Texto da interface web',
      question:'A interface precisa oferecer leitura e disposição da direita para a esquerda (RTL) nesta versão?',
      fields:[{label:'Suporte a RTL',value:null}]
    }
  }
}
