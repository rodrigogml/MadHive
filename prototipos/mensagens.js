'use strict'

// As amostras do executor são públicas. O rascunho de cada conversa usa blocos próprios.
function exemploDoDiscovery(sample,title,simulation,source) {
  const blocks=[]
  for (const block of source) {
    if (block?.version!==1) continue
    if (block.type==='text') blocks.push({kind:'text',text:block.text})
    if (block.type==='choice' && Array.isArray(block.options)) {
      blocks.push({id:block.id,kind:block.multiple?'several':'one',label:block.prompt,
        freeText:block.freeText,options:block.options})
    }
  }
  return {sample,title,person:'Discovery',messages:[
    {who:'Discovery',at:'14:22',topic:'spacing',question:true,simulation,blocks}
  ]}
}

// Os roteiros anteriores à integração usam o próprio rótulo como valor de opção.
function opcoesDoBloco(block) {
  return block.options.map(option=>typeof option==='string'?{value:option,label:option}:option)
}

function exemplosDeMensagem() {
  return [
    {
      sample:'entrevista',title:'Idiomas do desktop',person:'Discovery',messages:[
        {who:'Você',to:'Discovery',at:'14:31',body:'Quero preparar o desktop para traduções e RTL. O terminal continua igual.'},
        {who:'Discovery',at:'14:32',question:true,body:'Podemos preparar a janela para traduções agora e lançar os idiomas aos poucos. Vamos definir a primeira entrega?',
          blocks:[
            {kind:'reference',topic:'languages'},
            {kind:'several',id:'languages',label:'Quais idiomas entram na estreia?',options:['Português (Brasil)','Inglês','Espanhol','Árabe']},
            {kind:'one',id:'numbers',label:'Como exibir preços e percentuais?',options:['Manter o formato brasileiro','Seguir o idioma selecionado','Usar a região do sistema']},
          ]}
      ]
    },
    {
      sample:'consulta',title:'Consulta sobre RTL',person:'Discovery',messages:[
        {who:'Você',to:'Favo',at:'14:33',body:'Antes de fechar o Briefing, quero entender como o RTL afeta a janela da calculadora.'},
        {who:'Favo',at:'14:33',transfer:'Discovery',body:'O Discovery vai conduzir a revisão com o apoio de Design.'},
        {who:'Discovery',at:'14:34',body:'Vou consultar Design sobre a navegação e a leitura dos valores.'},
        {who:'Design',at:'14:34',consultedBy:'Discovery',duration:'12 s',request:'O que deve mudar na janela quando o idioma tiver escrita da direita para a esquerda?',
          body:'Espelhe as setas de navegação e adapte a ordem do foco. Mantenha os dígitos na ordem de leitura do número.'},
        {who:'Discovery',at:'14:35',body:'Podemos prever essas adaptações no desktop, manter a estreia em português e preservar o terminal. Quer conferir a proposta?',offerProposal:true}
      ]
    },
    {
      sample:'proposta',title:'Revisão do Briefing',person:'Discovery',messages:[
        {who:'Você',to:'Discovery',at:'14:36',body:'Prepare o desktop para traduções e RTL. A estreia continua só em português.'},
        {...propostaDeIdiomas(),at:'14:37'}
      ]
    },
    exemploDoDiscovery('executor','Espaçamento · Texto','Pacote atual',exemplosDiscovery.texto),
    exemploDoDiscovery('blocos','Espaçamento · Blocos','Blocos experimentais',exemplosDiscovery.blocos)
  ]
}

function propostaDeIdiomas() {
  return {
    who:'Discovery',topic:'languages',body:'Proponho mudar duas definições do desktop. O idioma de lançamento permanece o mesmo.',
    proposal:{
      rows:[['Idioma inicial','Português','Português'],['Traduções','Não','Sim'],['Escrita RTL','Não','Sim']],
      scope:'O terminal Linux permanece como está.'
    }
  }
}

const perfisDeConversa={
  Favo:{area:'Operações',role:'Coordena os pedidos e encaminha a conversa a quem pode atendê-los.',tasks:['Encaminhar uma demanda','Chamar um especialista','Coordenar um fluxo de trabalho']},
  Discovery:{area:'Engenharia de Produto',role:'Conduz a entrevista, esclarece requisitos e prepara revisões do Briefing.',tasks:['Conduzir a entrevista inicial','Revisar uma definição','Identificar decisões em aberto']},
  Design:{area:'Experiência do Usuário',role:'Avalia a navegação, a aparência e a acessibilidade das interfaces.',tasks:['Analisar uma interação','Comparar alternativas visuais','Rever a navegação por teclado']},
  Engenharia:{area:'Desenvolvimento',role:'Planeja a implementação das funcionalidades e suas integrações.',tasks:['Detalhar uma solução','Analisar dependências','Implementar uma funcionalidade']},
  Testes:{area:'Qualidade',role:'Identifica cenários de teste e verifica se a entrega atende às decisões do projeto.',tasks:['Propor casos de teste','Verificar uma entrega','Investigar regressões']}
}

function referenciaNaMensagem(ref) {
  return `<button class="read-link msg-ref" ${act('locate',ref.id)} ${title('Abrir '+ref.documento+' · '+ref.contexto+' · '+ref.titulo)}>
    ${icon('book-open-text',19)}
    <span><small>Briefing · ${esc(ref.contexto)} · Rev. ${esc(ref.revisao)}</small><b>${esc(ref.titulo)}</b></span>
    ${icon('arrow-up-right',16)}
  </button>`
}

function textoDaMensagem(m) {
  const lines=[m.body]
  for (const ref of m.refs||[]) lines.push([ref.documento,ref.contexto,ref.titulo].join(' · '))
  for (const b of m.blocks||[]) {
    if (b.text) lines.push(b.text)
    if (b.options) lines.push(b.label,opcoesDoBloco(b).map(option=>option.label).join(', '))
  }
  for (const answer of m.reply?.answers||[]) lines.push(answer.label,answer.labels.join(', '))
  if (m.proposal) {
    for (const [label,old,next] of m.proposal.rows) lines.push(`${label} · ${old} → ${next}`)
    lines.push(m.proposal.scope,m.proposal.status)
  }
  return lines.filter(Boolean).join('\n')
}

function consultaNaMensagem(m) {
  return `<details class="chat-consult" ${m.expanded?'open':''}>
    <summary>${icon('route',16)} <span>${esc(m.consultedBy)} ${icon('arrow-right',13)} ${esc(m.who)}</span>
      <small>${icon('check-circle-2',14)} Concluída${m.duration?' · '+esc(m.duration):''}</small> ${icon('chevron-down',14)}
    </summary>
    <p>${esc(m.request)}</p>
  </details>`
}

function propostaNaMensagem(m,locked) {
  const {rows,scope,status}=m.proposal
  return `<section class="chat-proposal" aria-label="Proposta de revisão">
    <div class="msg-proposal-title">${icon('git-compare',18)} <strong>Proposta de revisão</strong><small>Simulação</small></div>
    <table>
      <thead><tr><th>Definição</th><th>Atual</th><th>Proposta</th></tr></thead>
      <tbody>${rows.map(([key,old,next])=>`<tr>
        <th scope="row">${esc(key)}</th><td>${esc(old)}</td><td>${old===next?esc(next):`<span>${icon('check',14)} ${esc(next)}</span>`}</td>
      </tr>`).join('')}</tbody>
    </table>
    <p>${icon('terminal',15)} ${esc(scope)}</p>
    ${status?`<div class="msg-outcome" role="status">${icon(status==='Proposta aceita'?'check-circle-2':'circle-minus',16)} ${esc(status)}</div>`:
      `<div class="msg-decide">
        <button class="btn primary" ${act('acceptExample',m.id)}>${icon('check',16)} Aceitar proposta</button>
        <button class="btn neutral" ${act('adjustExample',m.id)} ${locked?'disabled':''}>Solicitar ajustes</button>
        <button class="btn" ${act('declineExample',m.id)}>Recusar</button>
      </div>`}
  </section>`
}

function autorDaMensagem(m) {
  const user=m.who==='Você'
  const name=user?'<b>Você</b>':`<button class="msg-author" ${act('profile',m.who)} ${title('Ver perfil de '+m.who)}>
    ${avatar(m.who)}<span><b>${esc(m.who)}</b><small>${esc(people[m.who][1])}</small></span></button>`
  return `<div class="chat-byline">
    ${name}
    ${m.to?`${icon('arrow-right',13)}<strong>${esc(m.to)}</strong>`:''}
    ${m.at?`<time>${esc(m.at)}</time>`:''}
    ${btn('moreMessage','ellipsis','Mais ações da mensagem',m.id,'msg-more')}
  </div>`
}

function fichaDoEspecialista(name,locked) {
  const {area,role,tasks}=perfisDeConversa[name]
  return `<div class="msg-profile">
    ${avatar(name)}<h3>${esc(name)}</h3><span>${esc(people[name][1])}</span>
    <p>${esc(role)}</p>
    <div>Área <strong>${esc(area)}</strong></div>
    <details><summary>Ver atribuições ${icon('chevron-down',15)}</summary>
      <ul>${tasks.map(t=>`<li>${esc(t)}</li>`).join('')}</ul></details>
    ${locked?'<p>Conclua ou pause a resposta vinculada para trocar o destinatário.</p>':''}
    <button class="btn primary" ${act('talkHere',name)} ${locked?'disabled':''}>${icon('messages-square',16)} Conversar com ${esc(name)}</button>
  </div>`
}
