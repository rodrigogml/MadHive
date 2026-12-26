/* Recorte do exemplo da loja durante a entrevista, antes de escolher o espaçamento.
   A revisão e os horários existem somente nesta simulação. */
const layouts = [
  ['bancada', 'Bancada', 'panels-top-left', 'Edite o briefing com a árvore, a conversa e o histórico à vista.'],
  ['entrevista', 'Entrevista', 'messages-square', 'Converse com a equipe e confira o cartão de cada pergunta ao lado.'],
  ['mapa', 'Mapa', 'workflow', 'Explore os vínculos entre os canais, os tópicos e as respostas.'],
  ['matriz', 'Matriz', 'table-2', 'Filtre os tópicos por situação e preencha lacunas sem perder a lista.'],
  ['revisao', 'Revisão', 'git-compare', 'Compare a intenção com a revisão vigente e veja quais áreas consultar.']
]
const people = {
  Favo: ['hexagon', 'Diretor de Operações', 'accent'],
  Discovery: ['compass', 'Curador do Briefing', 'purple'],
  Design: ['pen-tool', 'Design de interfaces', 'blue'],
  Engenharia: ['code-xml', 'Implementação', 'green'],
  Testes: ['flask-conical', 'Qualidade', 'red'],
  Você: ['user-round', 'Fundador', 'text']
}
const groups = [
  { name: 'Produto', glyph: 'box', ids: ['purpose','actors','channels','constraints','quality','recovery'] },
  { name: 'Desktop', glyph: 'monitor', ids: ['desktop','languages','appearance','spacing'] },
  { name: 'Terminal Linux', glyph: 'terminal', ids: ['console','menus','terminalText'] },
  { name: 'Acesso e integrações', glyph: 'key-round', ids: ['access','integration'] }
]
const langChoices = ['Português (Brasil)', 'Inglês (EUA)', 'Espanhol', 'Francês', 'Árabe', 'Alemão', 'Italiano', 'Japonês']
const langFields = [
  {label: 'Idiomas da entrega', kind: 'many', value: [langChoices[0]], options: langChoices},
  {label: 'Suporte a traduções', hint: 'Aceitar novos idiomas no futuro.', value: 'Não'},
  {label: 'Escrita da direita para a esquerda', hint: 'Espelhar a interface para RTL.', value: 'Não'}
]
const topics = {
  purpose: {
    name: 'Objetivo', icon: 'target', source: 'Abertura da entrevista',
    question: 'O que a primeira entrega precisa resolver?',
    fields: [{label:'Objetivo do produto', kind:'text', value:'Evitar erros de cálculo no balcão. A partir do preço em reais e do percentual de desconto, mostrar o preço final.'}]
  },
  actors: {
    name:'Público', icon:'users', source:'Operadores e acesso',
    question:'Quem usa a calculadora e quem aprova a entrega?',
    fields:[{label:'Pessoas envolvidas', kind:'text', value:'Três vendedores usam a calculadora em turnos. A dona da loja decide o escopo e aprova a entrega.'}]
  },
  channels: {
    name:'Canais', icon:'panels-top-left', source:'Produto e canais',
    question:'Quais versões precisam estar disponíveis na estreia?',
    fields:[{label:'Interfaces da entrega', kind:'many', options:['Desktop','Terminal Linux','Web','Aplicativo móvel'],value:['Desktop','Terminal Linux']},
      {label:'Entrega simultânea',hint:'Disponibilizar os canais na mesma data.',value:'Sim'}]
  },
  constraints: {
    name:'Restrições', icon:'shield-check', source:'Limites da entrega',
    question:'Quais condições a calculadora deve atender na loja?',
    fields:[{label:'Funcionamento offline',value:'Sim'},{label:'Histórico de cálculos',value:'Não'},
      {label:'Limites adicionais',kind:'text',value:'Uso local, sem troca de dados com outros sistemas. Prazo e orçamento ainda não foram fixados.'}]
  },
  quality: {
    name:'Regra de cálculo', icon:'calculator', source:'Qualidade e evolução',
    question:'Como verificar se as duas versões calculam o mesmo desconto?',
    fields:[{label:'Critério de aceite',kind:'text',value:'Nas duas versões, R$ 100,00 com 10% de desconto deve resultar em R$ 90,00. Trocar o desconto para 20% deve resultar em R$ 80,00.'},
      {label:'Desconto por valor fixo',hint:'Incluir esta modalidade na primeira entrega.',value:'Não'}]
  },
  recovery: {
    name:'Correção de erros', icon:'undo-2', source:'Recuperação de uma entrada inválida',
    question:'O que acontece ao digitar um percentual inválido?',
    fields:[{label:'Resultado esperado',kind:'text',value:'Retirar o resultado anterior e preservar o preço. O vendedor pode corrigir apenas o desconto e recalcular sem fechar o programa.'}]
  },
  desktop: {
    name:'Janela e formulário', icon:'app-window', source:'Janela e aparência',
    question:'Quais recursos a janela precisa oferecer no balcão?',
    fields:[{label:'Sistema operacional',kind:'many',value:['Windows 11'],options:['Windows 11','Windows 10','Linux','macOS']},
      {label:'Ícones nas ações',hint:'Podem ser adiados se houver corte de escopo.',value:'Sim'},{label:'Logotipo no formulário',value:'Não'}]
  },
  languages: {
    name:'Idiomas e escrita', icon:'languages', source:'Idiomas e direção',
    question:'Quais idiomas e direções de escrita a janela deve suportar?',
    fields:langFields
  },
  appearance: {
    name:'Tema e texto', icon:'palette', source:'Aparência da janela',
    question:'Como deve ser a aparência da janela no primeiro uso?',
    fields:[{label:'Tema inicial',options:['Claro','Escuro','Sistema'],value:'Claro'},
      {label:'Alternância de tema',value:'Sim'},{label:'Tamanho do texto',options:['Sistema','Personalizado'],value:'Sistema'}]
  },
  spacing: {
    name:'Espaçamento', icon:'rows-2', source:'Aparência da janela',
    question:'Na primeira abertura da janela, qual espaçamento deve vir selecionado?',
    fields:[{label:'Espaçamento inicial',hint:'O usuário poderá alternar entre as duas opções.',options:['Compacto','Confortável'],value:null}]
  },
  console: {
    name:'Modo de uso', icon:'square-terminal', source:'Modo do console',
    question:'Como o vendedor vai operar o terminal Linux?',
    fields:[{label:'Menu interativo',value:'Sim'},{label:'Cálculo por argumentos',value:'Não'},
      {label:'Título do menu',kind:'text',value:'Descontos'}]
  },
  menus: {
    name:'Navegação', icon:'list-tree', source:'Menu em bloco',
    question:'Como navegar pelos menus e voltar de uma operação?',
    fields:[{label:'Controles',kind:'text',value:'Mover com as setas, confirmar com Enter e voltar com Esc. Exibir “>” na opção ativa. Preservar a seleção ao cancelar a saída.'},
      {label:'Confirmar saída no menu principal',value:'Sim'}]
  },
  terminalText: {
    name:'Idiomas e escrita',icon:'languages',source:'Idiomas e direção',
    question:'Quais idiomas e direções de escrita os menus devem suportar?',
    fields:langFields
  },
  access: {
    name:'Acesso humano',icon:'users',source:'Operadores e acesso',
    question:'Como os vendedores acessam a calculadora?',
    fields:[{label:'Vários usuários',hint:'Três vendedores em turnos nas duas versões.',value:'Sim'},{label:'Exigir autenticação',hint:'Senha ou identificação pela sessão do sistema.',value:'Não'}]
  },
  integration: {
    name:'Autenticação técnica',icon:'unplug',source:'Limites da entrega',
    question:'Há comunicação com outros sistemas?',
    reason:'A calculadora funciona localmente e não troca dados com outros sistemas. Não há identidade técnica a autenticar.',
    fields:[]
  }
}
const ids = groups.flatMap(g => g.ids)
const groupOf = id => groups.find(g => g.ids.includes(id))
const statusOf = id => topics[id].reason ? 'Dispensado' : topics[id].fields.some(f => f.value == null) ? 'Pendente' : 'Definido'
const original = id => topics[id].fields.map(f => f.value)
const draft = id => state.drafts[id] || {values:original(id),comment:''}
const formatted = value => Array.isArray(value) ? value.join(', ') || 'Sem seleção' : value || 'Em aberto'
const changed = (id, i) => JSON.stringify(original(id)[i]) !== JSON.stringify(draft(id).values[i])
const edited = id => !!draft(id).comment.trim() || original(id).some((_,i) => changed(id,i))
const draftIds = () => ids.filter(edited)
const pending = ids.filter(id => statusOf(id)==='Pendente')
const defined = ids.filter(id => statusOf(id)==='Definido')
const applicable = defined.length + pending.length
const coverage = Math.round(defined.length / applicable * 100)
const contextName = id => `${groupOf(id).name} · ${topics[id].name}`
const scenarioDraft = () => ({
  languages: { values:[[langChoices[0]],'Sim','Sim'], comment:'Preparar a janela para traduções futuras. Entregar apenas em português e manter o terminal Linux como está.' }
})
const initialMessages = () => [
  {who:'Você',to:'Favo',at:'14:20',body:'Vamos revisar o briefing da calculadora de descontos.'},
  {who:'Favo',at:'14:20',body:'Passei a entrevista ao Discovery. Se precisar de mim, é só me chamar.',transfer:'Discovery'},
  {who:'Discovery',at:'14:22',body:'Na primeira abertura da janela, você prefere o espaçamento compacto ou confortável?',topic:'spacing',question:true},
  {who:'Você',to:'Discovery',at:'14:24',body:'Antes, quero rever o suporte a outros idiomas no desktop.'},
  {who:'Discovery',at:'14:24',body:'A janela usa português do Brasil. Podemos preparar traduções sem incluir outro idioma nesta entrega.',topic:'languages'}
]
const initialEvents = () => [
  ['14:25:08','pencil','accent','Você','Rascunho atualizado','languages'],
  ['14:24:31','file-text','blue','Discovery','Tópico reaberto','languages'],
  ['14:22:54','circle-dashed','accent','Discovery','Resposta pendente','spacing'],
  ['14:21:12','circle-check','green','Discovery','Definição confirmada','appearance'],
  ['14:20:37','route','purple','Favo','Entrevista encaminhada ao Discovery','purpose']
]
