const $ = (selector, root=document) => root.querySelector(selector)
const $$ = (selector, root=document) => [...root.querySelectorAll(selector)]
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))
window.icon = (name, size=16) => `<svg class="icon" aria-hidden="true" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${symbols[name] || symbols['circle-help']}</svg>`
const act = (action, id='') => `data-action="${action}" data-id="${esc(id)}"`
const title = label => `title="${esc(label)}" aria-label="${esc(label)}"`
const btn = (action, glyph, label, id='', cls='', size=16) =>
  `<button class="ib ${cls}" ${act(action,id)} ${title(label)}>${icon(glyph,size)}</button>`
const rowButton = (action, glyph, label, id='', cls='') =>
  `<button class="btn ${cls}" ${act(action,id)}>${glyph ? icon(glyph,15) : ''}${label}</button>`
const avatar = (person,small=false) => {
  const [glyph,,color] = people[person]
  return `<span class="face ${color} ${small?'small':''}" title="${person}">${person==='Você' ? 'RL' : person==='Favo' ?
    `<img src="../etc/IDVisual/MadHive-Icone-Amarelo.svg" alt="Favo">` : icon(glyph,small?14:18)}</span>`
}
function statusIcon(id, size=14){
  const [name, color] = {Definido:['circle-check','green'], Pendente:['circle-dashed','accent'],Dispensado:['circle-minus','muted']}[statusOf(id)]
  return `<span class="status-symbol ${color}" title="${statusOf(id)}">${icon(name,size)}</span>`
}
function statusLabel(id){
  return `<span class="status ${statusOf(id)}">${statusIcon(id,13)}${statusOf(id)}</span>`
}
function header(){
  return `<header class="top">
    <button class="brand" ${act('dialog','guia')} ${title('MadHive · Modelos de interface')}>
      <img src="../etc/IDVisual/TopBar/web/MadHive-TopBar-v2@3x.webp" alt="MadHive">
    </button>
    <span class="sep"></span>
    <button class="project" ${act('dialog','projeto')} ${title('Resumo do projeto')}>
      ${icon('box',17)}<span>Calculadora de descontos</span>${icon('chevron-down',14)}
    </button>
    <nav class="switch" aria-label="Protótipos">
      ${layouts.map(([id,label,glyph,desc],i)=>`<button ${act('layout',id)} aria-label="0${i+1} ${label}" title="Alt + ${i+1} · ${desc}" class="${id===state.layout?'current':''}" ${id===state.layout?'aria-current="page"':''}><span>0${i+1}</span>${label}</button>`).join('')}
    </nav>
    <div class="top-tools">
      ${btn('dialog','search','Buscar tópico ou comando (Ctrl + K)','busca','',18)}
      ${btn('theme',theme()==='dark'?'sun':'moon','Alternar tema','','',18)}
      ${btn('dialog','sliders-horizontal','Preferências de exibição','preferencias','',18)}
      <span class="sep"></span>
      <button class="profile" ${act('dialog','equipe')} ${title('Participantes do projeto')}>RL</button>
    </div>
  </header>`
}
function rail(){
  const mainMode = state.layout==='bancada'
  const links=[
    [mainMode?'left':'drawer','files','Explorador do projeto (Ctrl + B)','tree',mainMode ? leftVisible() : state.drawer==='tree'],
    ['dialog','search','Buscar (Ctrl + K)','busca'],
    ['layout','workflow','Mapa de decisões','mapa',state.layout==='mapa'],
    ['layout','table-properties','Matriz de cobertura','matriz',state.layout==='matriz'],
    ['layout','git-compare','Comparar alterações','revisao',state.layout==='revisao'],
    ['dialog','users','Especialistas','equipe']
  ]
  return `<nav class="rail" aria-label="Ferramentas">
    ${links.map(([a,g,l,id,active])=>btn(a,g,l,id,active?'selected':'',20)).join('')}
    <div class="grow"></div>
    ${btn('chat','messages-square','Conversa do projeto (Ctrl + J)','','',20)}
    ${btn('dialog','keyboard','Atalhos do teclado','atalhos','',19)}
    ${btn('dialog','circle-help','Sobre os protótipos','guia','',19)}
  </nav>`
}
const draftCount = () => `${draftIds().length} ${draftIds().length===1?'rascunho':'rascunhos'}`
function footer(){
  return `<footer class="foot">
    <button class="local" ${act('dialog','guia')}><i></i>Simulação local</button>
    <button ${act('layout','revisao')}>${icon('git-branch',13)}Briefing <b>r04</b></button>
    <button ${act('layout','matriz')}>${icon('circle-check',13)}${defined.length} definidos</button>
    <button ${act('topic','spacing')}>${icon('circle-dashed',13)}${pending.length} pendente</button>
    <span class="grow"></span>
    <button ${act('layout','revisao')}>${icon('pencil',13)}<span class="draft-counter">${draftCount()}</span></button>
    <button ${act('dialog','atalhos')}>${icon('keyboard',14)}Atalhos</button>
  </footer>`
}
function coverageBar(){
  return `<button class="coverage" ${act('layout','matriz')} ${title('Abrir matriz de cobertura')}>
    <span>Cobertura do briefing <strong>${coverage}%</strong></span>
    <span class="meter">${Array.from({length:applicable},(_,i)=>`<i class="${i<defined.length?'filled':''}"></i>`).join('')}</span>
    <span class="muted">${defined.length} de ${applicable} tópicos definidos ${icon('arrow-up-right',13)}</span>
  </button>`
}
function explorer(inDrawer=false){
  return `<section class="explorer panel">
    <div class="pane-head">
      <h2>Explorador</h2>
      <div class="grow"></div>
      ${btn('foldAll','list-collapse','Recolher ou expandir todos os grupos')}
      ${btn(inDrawer?'close':'left',inDrawer?'x':'panel-left-close','Fechar explorador')}
    </div>
    <div class="tree-scroll scroll" data-scroll="arvore">
      <button class="tree-root" ${act('fold','brief')} aria-expanded="${!state.folds.brief}">
        ${icon(state.folds.brief?'chevron-right':'chevron-down',14)}<span class="accent">${icon('file-text',16)}</span>Briefing <span class="revision">r04</span>
      </button>
      ${state.folds.brief?'':groups.map(({name,glyph,ids:items},i)=>`
        <div class="group">
          <button class="branch" ${act('fold',i)} aria-expanded="${!state.folds[i]}">${icon(state.folds[i]?'chevron-right':'chevron-down',13)}
            ${icon(glyph,16)}<span>${name}</span>
          </button>
          ${state.folds[i]?'':`<div class="leaves">
            ${items.map(id=>`<button class="leaf ${id===state.id?'selected':''}" ${act('topic',id)} title="${contextName(id)} · ${statusOf(id)}${edited(id)?' · Rascunho':''}">
                <span>${topics[id].name}</span>${edited(id)?'<i class="unsaved"></i>':''}${statusIcon(id,13)}
              </button>`).join('')}
          </div>`}
        </div>`).join('')}
    </div>
    ${coverageBar()}
  </section>`
}
function fieldsFor(id, readOnly=false){
  const {fields,reason} = topics[id]
  if(reason) return `<div class="explanation">${icon('info',17)}<span>${reason}</span></div>`
  return fields.map(({label,value,kind,options,hint},i)=>{
    const v = readOnly ? value : draft(id).values[i]
    const delta = !readOnly && changed(id,i)
    const source = delta ? `<span class="old">Vigente · <b>${esc(formatted(value))}</b></span>` : ''
    const caption = `<div class="field-label"><span>${label}</span>${hint?`<small>${hint}</small>`:''}</div>`
    if(readOnly) return `<div class="field readonly">${caption}<strong>${esc(formatted(v))}</strong></div>`
    if(kind==='text') return `<label class="field vertical">${caption}<textarea class="answer" data-field="${i}" rows="3" placeholder="Escreva sua resposta…">${esc(v)}</textarea>${source}</label>`
    if(kind==='many') return `<div class="field vertical">${caption}
      <button class="multi" ${act('options',i)} aria-label="Selecionar ${label}">
        ${v.map(s=>`<span>${icon('check',13)}${esc(s)}</span>`).join('') || 'Selecionar opções'}
        <span class="grow"></span>${icon('chevron-down',16)}
      </button>${source}
    </div>`
    return `<div class="field">
      <div>${caption}${source}</div>
      <div class="choices" role="group" aria-label="${label}">
        ${(options||['Sim','Não']).map(s=>`<button ${act('choose',i)} data-value="${s}" aria-pressed="${s===v}" class="${s===v?'chosen':''}">${s===v?icon('check',14):''}${s}</button>`).join('')}
      </div>
    </div>`
  }).join('')
}
function analysisBar(id){
  const sent=state.requests[id]
  if(topics[id].reason) return rowButton('topic','arrow-right','Ver restrições','constraints','neutral')
  return `<div class="actions">
    ${sent ? `${rowButton('withdraw','undo-2','Retirar pedido',id,'neutral')}` :
      `<button ${act('discard',id)} class="btn discard" aria-label="Descartar rascunho" title="Descartar rascunho" ${edited(id)?'':'disabled'}>${icon('rotate-ccw',14)}Descartar</button>`}
    <div class="grow"></div>
    ${state.layout!=='revisao'?rowButton('layout','git-compare','Comparar','revisao','neutral compare'):''}
    ${sent?rowButton('requestChat','messages-square','Ver análise',id,'primary'):
        `<button class="btn primary" ${act('analyze',id)} ${edited(id)?'':'disabled'} title="Enviar intenção ao Discovery, sem alterar a revisão vigente">${icon('sparkles',16)}Analisar</button>`}
  </div>`
}
function editor(compact=false, readonly=false){
  const id = state.id
  const topic = topics[id]
  const sent = state.requests[id]
  const hasForm = !readonly && !topic.reason
  return `<article class="editor ${compact?'compact':''}">
    <div class="edit-scroll scroll" data-scroll="editor-${state.layout}-${id}-${readonly}">
      <div class="edit-body">
        <div class="crumbs">${icon('file-text',14)}Briefing ${icon('chevron-right',12)}${icon(groupOf(id).glyph,14)}${groupOf(id).name}
          <div class="grow"></div><span class="revision">r04</span>
        </div>
        <div class="topic-title">
          <h1>${topic.name}</h1>${statusLabel(id)}
        </div>
        <p class="question">${topic.question}</p>
        ${hasForm?`<div class="intent">
          <span class="eyebrow">${sent?'Definição vigente':'Sua intenção'}</span>
          <span class="draft-note">${edited(id)&&!sent?'<i class="unsaved"></i>Rascunho':''}</span>
        </div>`:`<div class="intent"><span class="eyebrow">Definição vigente</span></div>`}
        <div class="field-list">${fieldsFor(id,readonly||!!sent)}</div>
        ${sent?`<div class="request-note">${icon('messages-square',18)}<div><b>Pedido em análise pelo Discovery</b><p>${esc(sent.text)}</p></div></div>`:''}
        ${hasForm&&!sent?`<label class="comment">Comentário <span>opcional</span>
          <textarea rows="3" data-comment placeholder="Descreva o que deseja mudar ou esclarecer…">${esc(draft(id).comment)}</textarea></label>`:''}
        ${readonly?`<div class="source">${icon('book-open',16)}Fonte · Entrevista / ${topic.source}</div>`:''}
      </div>
    </div>
    <div class="edit-foot">${readonly?rowButton('tab','pencil','Editar intenção','editor','neutral'):analysisBar(id)}</div>
  </article>`
}
function message(m, index){
  return `<div class="message" data-msg="${index}">
    ${avatar(m.who)}
    <div class="message-content">
      <div class="byline"><b>${m.who}</b>${m.to?`<span>${icon('arrow-right',12)} ${m.to}</span>`:''}<time>${m.at}</time></div>
      ${m.link?`<button class="reference" ${act('topic',m.link)}>${icon('link-2',13)}${contextName(m.link)} · r04</button>`:''}
      <p>${esc(m.body)}</p>
      ${m.topic?`<button ${act('topic',m.topic)} class="linked ${m.question?'pending':''}">
        ${icon(topics[m.topic].icon,16)}<span>${topics[m.topic].name}</span>${icon('arrow-up-right',13)}
      </button>`:''}
      ${m.question&&!m.closed?`<button class="reply" ${act('reply',index)}>${icon('reply',13)}Responder</button>`:''}
    </div>
  </div>`
}
function conversation(large=false,drawer=false){
  const linked = state.messages[state.reply]
  const target = linked?.who || state.person
  return `<section class="chat panel ${large?'large':''}">
    <div class="pane-head">
      ${icon(large?'messages-square':'message-square-text',17)}
      <h2>${large?'Entrevista do briefing':'Conversa'}</h2>
      <div class="grow"></div>
      <button class="participants" ${act('dialog','equipe')} ${title('Participantes do projeto')}>${['Favo','Discovery','Design'].map(p=>avatar(p,true)).join('')}</button>
      ${btn(drawer?'close':large?'chat':'right',drawer?'x':large?'panel-right':'panel-right-close',drawer?'Fechar conversa':large?'Exibir ou ocultar cartão':'Recolher conversa')}
    </div>
    <div class="thread scroll" data-scroll="conversa">
      <div class="date"><span>Hoje</span></div>
      ${state.messages.map(message).join('')}
    </div>
    <div class="compose-zone">
      <div class="compose">
        ${linked?`<div class="replying">${icon('reply',14)}${topics[linked.topic].name} · ${target}<div class="grow"></div>${btn('unlink','x','Cancelar resposta vinculada')}</div>`:''}
        ${state.link?`<div class="replying">${icon('link-2',14)}${contextName(state.link)}<div class="grow"></div>${btn('unlink','x','Remover vínculo')}</div>`:''}
        <textarea aria-label="Mensagem para ${target}" placeholder="Mensagem para ${target}…" rows="${large?3:2}" data-message>${esc(state.composer)}</textarea>
        <div class="send-tools">
          <button ${act('dialog','equipe')} class="recipient" ${title('Escolher destinatário das mensagens livres')}>${avatar(target,true)}${target}${icon('chevron-down',13)}</button>
          ${btn('attach','link-2','Vincular tópico aberto')}
          <div class="grow"></div>
          ${btn('send','arrow-up','Enviar mensagem (Enter)','','send',18)}
        </div>
      </div>
    </div>
  </section>`
}
