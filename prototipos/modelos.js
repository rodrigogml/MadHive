const grip = side => `<div class="grip g-${side}" data-grip="${side}" role="separator" aria-label="Redimensionar painel" aria-orientation="${side==='bottom'?'horizontal':'vertical'}"></div>`
function dock(){
  const minimized = state.dockClosed
  return `<section class="dock ${minimized?'minimized':''}">
    ${!minimized?grip('bottom'):''}
    <div class="dock-head">
      ${[['atividade','activity','Atividade'],['pendencias','circle-dashed','Pendências'],['equipe','users','Equipe']].map(([id,g,l])=>`<button ${act('dock',id)} class="${state.dock===id&&!minimized?'on':''}">${icon(g,14)}${l}${id==='pendencias'?`<span class="count">${pending.length}</span>`:''}</button>`).join('')}
      <div class="grow"></div>${btn('minDock',minimized?'chevron-up':'chevron-down',minimized?'Expandir painel':'Recolher painel')}
    </div>
    ${minimized?'':`<div class="scroll log" data-scroll="dock-${state.dock}">
      ${state.dock==='atividade' ? state.events.map(([time,g,color,who,what,id])=>`
        <button class="log-line" ${act('topic',id)}>
          <time>${time}</time><span class="${color}">${icon(g,14)}</span><b>${who}</b>
          <span>${what}</span><span class="log-topic">${topics[id].name}</span>
        </button>`).join('') : state.dock==='pendencias'? pending.map(id=>`
        <button class="log-line todo" ${act('topic',id)}>${statusIcon(id)}<b>${topics[id].name}</b><span>${topics[id].question}</span>${icon('arrow-up-right',13)}</button>`).join('') :
          Object.keys(people).slice(0,-1).map(person=>`<button class="log-line team-row" ${act('person',person)}>${avatar(person,true)}<b>${person}</b><span>${people[person][1]}</span>${icon('message-square',14)}</button>`).join('')}
    </div>`}
  </section>`
}
function bancada(){
  return `${leftVisible()?`<aside class="left-slot">${explorer()}${grip('left')}</aside>`:''}
    <main class="bench">
      <div class="tabs">
        ${!leftVisible()?btn('left','panel-left','Exibir explorador'):''}
        ${[['editor','file-pen-line','Briefing'],['vigente','book-open','Vigente'],['history','history','Histórico']].map(([id,g,label])=>`<button ${act('tab',id)} class="tab ${state.tab===id?'active':''}">${icon(g,15)}${label}${id==='editor'&&edited(state.id)?'<i class="unsaved"></i>':''}</button>`).join('')}
        <div class="grow"></div>
        ${btn('position','chevron-left','Tópico anterior','-1','step')}
        ${btn('position','chevron-right','Próximo tópico','1','step')}
        ${btn('focusMode',state.focusMode?'minimize-2':'maximize-2','Alternar modo de foco (F8)')}
        ${!rightVisible()?btn('right','panel-right','Exibir conversa'):''}
      </div>
      ${state.tab==='history'?timeline():editor(false,state.tab==='vigente')}
      ${state.focusMode?'':dock()}
    </main>
    ${rightVisible()?`<aside class="right-slot">${grip('right')}${conversation()}</aside>`:''}`
}
function inspector(label='Inspetor', inDrawer=false){
  return `<section class="inspector panel">
    <div class="pane-head">${icon('sliders-horizontal',16)}<h2>${label}</h2>
      <div class="grow"></div>
      ${btn('openEditor','arrow-up-right','Abrir na Bancada',state.id)}
      ${btn(inDrawer?'close':'right',inDrawer?'x':'panel-right-close','Fechar painel')}
    </div>
    ${editor(true)}
  </section>`
}
function rightArea(label){
  return rightVisible()?`<aside class="right-slot">${grip('right')}${inspector(label)}</aside>`:''
}
function interview(){
  return `${leftVisible()?`<aside class="left-slot guide">
    ${grip('left')}
    <div class="guide-title">
      <span class="eyebrow">Discovery</span>
      <h1>Roteiro</h1>
    </div>
    ${coverageBar()}
    <div class="guide-scroll scroll" data-scroll="passos">
      ${groups.map((g,i)=>`<div class="step-group">
        <button class="stage-name" ${act('fold',i)}><span>0${i+1}</span>${g.name}<div class="grow"></div>${icon(state.folds[i]?'chevron-right':'chevron-down',14)}</button>
        ${state.folds[i]?'':g.ids.map(id=>`<button class="stage ${state.id===id?'selected':''}" ${act('topic',id)}>${statusIcon(id,15)}${topics[id].name}${edited(id)?'<i class="unsaved"></i>':''}</button>`).join('')}
      </div>`).join('')}
    </div>
    <button class="resume" ${act('resume')}>${icon('play',15)}Retomar entrevista</button>
    </aside>`:''}
    <main class="interview">
      ${conversation(true)}
      <div class="interview-tools">
        ${btn('left','list-tree','Roteiro da entrevista')}
        ${rowButton('resume','reply','Retomar espaçamento')}
        <div class="grow"></div>
        ${rowButton('right','file-pen-line',rightVisible()?'Recolher cartão':'Abrir cartão')}
      </div>
    </main>
    ${rightArea('Cartão da entrevista')}`
}
function mapa(){
  return `<main class="graph">${window.mapView(state.id,draftIds())}
    ${rightVisible()?'':`<button aria-label="Abrir inspetor" class="float-inspect btn neutral" ${act('right')}>${icon('panel-right',16)}Inspetor</button>`}
    </main>${rightArea('Definição do tópico')}`
}
const filters = ['Todos','Pendente','Rascunho','Definido','Dispensado']
function matchFilter(id){
  const f=state.filter
  return (f==='Todos'||(f==='Rascunho' ? edited(id) : statusOf(id)===f)) && (!state.scope||groupOf(id).name===state.scope)
}
function proposedSummary(id){
  const d=draft(id)
  const changes=topics[id].fields.flatMap(({label},i)=>changed(id,i)?[`${label} · ${formatted(d.values[i])}`]:[])
  const description = changes.join(' / ') || d.comment
  return edited(id)?`<span class="new-value" title="${esc(description)}">${icon('pencil',13)}${esc(description)}</span>`:'—'
}
function tableBody(){
  const visible=groups.filter(g=>g.ids.some(matchFilter))
  return visible.map(g=>{
    const rows=g.ids.filter(matchFilter)
    return `<tr class="section"><th colspan="5">${icon(g.glyph,15)}${g.name}<span>${rows.length}</span></th></tr>${rows.map(id=>`
      <tr class="data-row ${state.id===id?'active':''}" ${act('topic',id)}>
        <td><button ${act('topic',id)}>${icon(topics[id].icon,15)}<b>${topics[id].name}</b></button></td>
        <td>${statusLabel(id)}</td>
        <td class="summary" title="${esc(summary(id,original(id)))}">${esc(summary(id,original(id)))}</td>
        <td>${proposedSummary(id)}</td>
        <td>${icon('chevron-right',14)}</td>
      </tr>`).join('')}`
  }).join('') || `<tr><td colspan="5" class="empty">Nenhum tópico com esse filtro. ${rowButton('resetFilter','rotate-ccw','Limpar filtros')}</td></tr>`
}
function summary(id,values){
  if(topics[id].reason) return 'Sem comunicação entre sistemas'
  return values.map((v,i)=>['Sim','Não'].includes(v) ? `${topics[id].fields[i].label} · ${v}` : formatted(v)).join('  /  ')
}
function matrix(){
  return `<main class="matrix">
    <div class="matrix-head">
      <div>
        <div class="crumbs">${icon('file-text',14)}Briefing ${icon('chevron-right',12)} r04</div>
        <h1>Matriz de cobertura</h1>
      </div>
      <div class="grow"></div>
      <div class="ring" style="--progress:${coverage}%"><b>${coverage}%</b></div>
      <div class="stat"><b>${defined.length} de ${applicable}</b><small>tópicos definidos</small></div>
      ${!rightVisible()?btn('right','panel-right','Exibir inspetor'):''}
    </div>
    <div class="filters">
      ${filters.map((f,i)=>`<button ${act('filter',f)} class="${state.filter===f?'picked':''}">${f}<span>${[ids.length,pending.length,draftIds().length,defined.length,ids.length-applicable][i]}</span></button>`).join('')}
      <div class="grow"></div>
      <label>${icon('list-filter',15)}<select aria-label="Contexto" data-scope><option value="">Todos os contextos</option>${groups.map(g=>`<option ${g.name===state.scope?'selected':''}>${g.name}</option>`).join('')}</select></label>
    </div>
    <div class="table-scroll scroll" data-scroll="matrix">
      <table><thead><tr><th>Tópico</th><th>Situação</th><th>Definição vigente</th><th>Rascunho</th><th></th></tr></thead>
        <tbody>${tableBody()}</tbody>
      </table>
    </div>
    <div class="table-foot">${ids.filter(matchFilter).length} de ${ids.length} tópicos <div class="grow"></div>
      ${rowButton('resetFilter','rotate-ccw','Limpar filtros')}
    </div>
  </main>${rightArea('Editor de decisões')}`
}
function timeline(){
  return `<div class="timeline scroll" data-scroll="historico">
    <h1>Histórico do briefing</h1>
    <p class="muted">Entrevista em andamento · revisão 04</p>
    ${state.events.map(([t,g,c,who,description,id])=>`<button ${act('topic',id)}>
      <span class="event-glyph ${c}">${icon(g,17)}</span>
      <span><small>${t} · ${who}</small><b>${description}</b>${contextName(id)}</span>${icon('chevron-right',15)}
    </button>`).join('')}
  </div>`
}
function impact(id){
  const base = groupOf(id).name
  if(id==='quality')return [
    ['Discovery','Confirmar se o desconto em reais entra na primeira entrega.'],
    ['Design','Distinguir as unidades % e R$ no campo de desconto.'],
    ['Engenharia','Conferir se a regra de cálculo pode ser usada nos dois canais.'],
    ['Testes','Comparar descontos de 10% e R$ 10,00 sobre uma venda de R$ 80,00.']
  ]
  if(id==='languages'||id==='terminalText') {
    const desktop=id==='languages'
    return [
      ['Discovery',`Confirmar os idiomas da entrega e separar o suporte a traduções futuras.`],
      ['Design',desktop?'Rever alinhamento dos campos, ordem de foco e ícones direcionais.':'Verificar a direção de leitura e o marcador de seleção no menu.'],
      ['Engenharia',desktop?'Verificar recursos de tradução e textos fixos da janela.':'Verificar codificação e renderização do terminal.'],
      ['Testes',`Conferir preços e percentuais em cada idioma do ${desktop?'desktop':'terminal'}.`]
    ]
  }
  return [['Discovery',topics[id].question],['Design',`Rever os pontos de interação em ${base}.`],['Testes',`Conferir os cenários ligados a ${topics[id].name.toLowerCase()}.`]]
}
function difference(id){
  const t=topics[id]
  const rows=t.fields.map(({label,value},i)=>[label,formatted(value),formatted(draft(id).values[i]),changed(id,i)])
  if(draft(id).comment.trim())rows.push(['Comentário','',draft(id).comment,true])
  const cell = (row,i,right) => {
    const delta=row[3]
    return `<div class="diff-cell ${delta?(right?'added':'removed'):''}">
      <span>${String(i+1).padStart(2,'0')}</span><b>${delta?(right?'+':'−'):' '}</b>
      <div><small>${row[0]}</small>${esc(row[right?2:1])||'—'}</div>
    </div>`
  }
  return `<div class="differences ${state.unified?'unified':''}">
    <div class="diff-caption">${icon('lock-keyhole',15)}Vigente · r04</div>
    <div class="diff-caption">${icon('pencil',15)}${state.requests[id]?'Pedido em análise':'Sua intenção'}</div>
    ${rows.map((row,i)=>cell(row,i,false)+cell(row,i,true)).join('')}
  </div>`
}
function review(){
  const id=state.id, t=topics[id]
  const list=draftIds()
  return `<main class="review">
    <div class="review-head">
      <span>${icon('git-compare',18)}Revisão do briefing</span>
      <div class="grow"></div>
      <div class="choices">
        <button ${act('diff','split')} class="${!state.unified?'chosen':''}">${icon('columns-2',15)}Lado a lado</button>
        <button ${act('diff','inline')} class="${state.unified?'chosen':''}">${icon('rows-2',15)}Em linha</button>
      </div>
      ${btn('right','panel-right','Alternar painel de impacto')}
    </div>
    <div class="review-files">
      <span class="eyebrow">Tópicos</span>
      ${[...new Set([...list,id])].map(key=>`<button ${act('topic',key)} class="${key===id?'picked':''}">${icon(topics[key].icon,15)}${contextName(key)}${edited(key)?'<i class="unsaved"></i>':''}</button>`).join('')}
      ${btn('drawer','plus','Escolher outro tópico','tree')}
    </div>
    <div class="diff-scroll scroll" data-scroll="diff-${id}">
      <div class="topic-title"><h1>${t.name}</h1>${statusLabel(id)}
        <div class="grow"></div>${rowButton('openEditor','pencil','Editar',id,'neutral')}
      </div>
      <p class="question">${t.question}</p>
      ${t.reason?fieldsFor(id,true):difference(id)}
      ${!edited(id)&&!t.reason?`<p class="explanation">${icon('info',16)}Nenhuma mudança proposta para este tópico.</p>`:''}
      ${id==='languages'?`<div class="unaffected">
        ${icon('shield-check',17)}<div><b>Fora do pedido</b>O terminal Linux mantém sua definição vigente.</div>${btn('topic','arrow-up-right','Ver idiomas do terminal','terminalText')}
      </div>`:''}
    </div>
    <div class="review-foot">
      <span>${icon('lock-keyhole',14)}A revisão 04 permanece intacta.</span>
      ${analysisBar(id)}
    </div>
  </main>
  ${rightVisible()?impactPanel():''}`
}
function impactPanel(drawer=false){
  const id=state.id
  return `<aside class="${drawer?'':'right-slot'} impact panel">
    ${drawer?'':grip('right')}
    <div class="pane-head">${icon('git-fork',16)}<h2>Impacto previsto</h2><div class="grow"></div>${btn(drawer?'close':'right',drawer?'x':'panel-right-close','Recolher painel')}</div>
    <div class="scroll" data-scroll="impact-${id}">
      <div class="eyebrow">Pontos a verificar</div>
      ${impact(id).map(([who,body])=>`<button class="impact-row" ${act('person',who)}>
        ${avatar(who)}<div><b>${who}</b><p>${body}</p></div>${icon('message-square',14)}
      </button>`).join('')}
      <div class="eyebrow">Atividade recente</div>
      ${state.events.slice(0,4).map(([time,g,c,who,what,key])=>`<button class="trace" ${act('topic',key)}><span class="${c}">${icon(g,15)}</span><div>${what}<small>${who} · ${time}</small></div></button>`).join('')}
    </div>
    ${rowButton('chat','messages-square','Abrir conversa','','neutral')}
  </aside>`
}
