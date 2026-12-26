'use strict'

// Cada projeto mantém a própria árvore, conversas, perguntas e referências.
function montarLeitor(root, project, shell) {
  const $ = (selector,base=root)=>base.querySelector(selector)
  const $$ = (selector,base=root)=>[...base.querySelectorAll(selector)]
  const {groups,topics,briefing} = project
  const ids=groups.flatMap(group=>group.ids)
  const groupOf=id=>groups.find(group=>group.ids.includes(id))
  const contextName=id=>`${groupOf(id).name} · ${topics[id].name}`
  const statusOf=id=>topics[id].reason?'Dispensado':topics[id].fields.some(f=>f.value==null)?'Pendente':'Definido'
  function statusIcon(id) {
    const pending=statusOf(id)==='Pendente'
    return `<span class="status-symbol ${pending?'accent':'muted'}" title="${statusOf(id)}">${icon(pending?'circle-dashed':'circle-minus',14)}</span>`
  }
  const statusLabel=id=>`<span class="status ${statusOf(id)}">${statusIcon(id)}${statusOf(id)}</span>`
  const reference = id => ({...briefing, id, contexto:groupOf(id).name, titulo:topics[id].name})
  const caption = ref => `${ref.contexto} · ${ref.titulo}`
  const normalize = text => text.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase().trim()
  const searchIndex = new Map(ids.map(id => {
    const t = topics[id]
    return [id, normalize([contextName(id),t.question,t.reason,statusOf(id),
      ...t.fields.flatMap(f => [f.label,formatted(f.value)]),
      ...(t.fields === langFields ? ['RTL','multilíngue','idioma'] : [])].join(' '))]
  }))

  $('#briefContent').innerHTML = `
      <div class="read-browser">
        <details id="readOutline" open>
          <summary>${icon('list-tree',18)} Conteúdo do Briefing ${icon('chevron-down',15)}</summary>
          <nav id="readTree" aria-label="Assuntos e cartões"></nav>
        </details>
      <main class="read-main scroll">
        <div class="read-sheet">
          <div class="read-heading">
            <div class="read-byline">${icon('book-open-text',16)} Briefing &nbsp;·&nbsp; Revisão ${briefing.revisao}</div>
            <h1>${briefing.projeto}</h1>
            <label class="read-search">
              ${icon('search',18)}
              <input type="search" id="find" placeholder="Buscar no briefing…" aria-label="Buscar no briefing" autocomplete="off">
              <kbd>Ctrl K</kbd>
            </label>
          </div>
          <div id="readResults"></div>
        </div>
      </main>
      </div>
      `
  const main = $('.read-main')
  const browserArea = $('.read-browser')
  const outline = $('#readOutline')
  const tree = $('#readTree')
  const search = $('#find')

  function card(id) {
    const t = topics[id]
    const text = t.reason ? `<p>${esc(t.reason)}</p>` : t.fields.map(f =>
      f.kind === 'text' ? `<p>${esc(f.value)}</p>` :
      f.value == null ? `<p>${esc(t.question)}</p>` :
      `<div class="read-value"><span>${esc(f.label)}</span><b>${esc(formatted(f.value))}</b></div>`
    ).join('')
    return `<article class="read-card" id="card-${id}" aria-labelledby="heading-${id}">
      <div class="read-title">
        <h3 id="heading-${id}">${esc(t.name)}</h3>
        ${statusOf(id)==='Definido'?'':statusLabel(id)}
        <button class="read-review" ${act('reviewCard',id)} aria-label="Revisar ${esc(contextName(id))}">
          ${icon('message-square-text',16)} Revisar
        </button>
      </div>
      ${text}
    </article>`
  }

  // A mesma lista filtrada alimenta a árvore e o leitor, inclusive para títulos repetidos.
  function showBriefing(preferred = null) {
    const words = normalize(search.value).split(/\s+/)
    const matches = ids.filter(id => words.every(word => searchIndex.get(id).includes(word)))
    const sections = groups.map(group => [group,group.ids.filter(id => matches.includes(id))])
      .filter(([,list])=>list.length)
    tree.innerHTML = sections.map(([group,list])=>`<details open>
      <summary>${icon('chevron-right',14)}${icon(group.glyph,16)}${esc(group.name)}</summary>
      ${list.map(id=>`<button ${act('topic',id)} aria-label="${esc(contextName(id))}">
        ${esc(topics[id].name)}${statusOf(id)==='Definido'?'':statusIcon(id)}
      </button>`).join('')}
    </details>`).join('') || '<p class="muted">Nenhum cartão encontrado</p>'
    $('#readResults').innerHTML = sections.map(([g,list])=>`<section>
      <h2>${icon(g.glyph,18)} ${esc(g.name)}</h2>${list.map(card).join('')}
    </section>`).join('') || '<p class="read-none" role="status">Nenhuma definição encontrada. Experimente outro termo.</p>'
    selectCard(preferred || (search.value.trim() ? null : matches[0]))
    main.scrollTop = 0
  }
  function selectCard(id) {
    for (const section of $$('#readResults section')) {
      section.hidden = !!id && !$('#card-'+id,section)
    }
    for (const button of $$('button',tree)) {
      if (button.dataset.id===id) {
        button.setAttribute('aria-current','location')
        button.closest('details').open = true
      } else button.removeAttribute('aria-current')
    }
    for (const node of $$('.read-card')) node.classList.toggle('selected-card',node.id==='card-'+id)
  }
  function locateCard(id) {
    if (!$('#card-'+id)) {
      search.value=''
      showBriefing(id)
    } else selectCard(id)
    if (browserArea.classList.contains('compact')) outline.open=false
    const node=$('#card-'+id)
    const bounds=node.getBoundingClientRect(), view=main.getBoundingClientRect()
    if (bounds.top<view.top || bounds.bottom>view.bottom) node.scrollIntoView({block:'center'})
    $('[data-id="'+id+'"]',tree)?.scrollIntoView({block:'nearest'})
    $('button',node).focus({preventScroll:true})
  }
  // Adaptar o índice ao espaço restante depois de abrir ou fechar a conversa.
  new ResizeObserver(([entry])=>{
    if (!entry.contentRect.width) return
    const compact=entry.contentRect.width<675
    if (browserArea.classList.contains('compact')===compact) return
    browserArea.classList.toggle('compact',compact)
    outline.open=!compact
  }).observe(browserArea)
  search.addEventListener('input',()=>showBriefing())

  const chat=montarConversas(root,project,shell,{reference,caption,normalize})
  root.addEventListener('click',event=>{
    const button=event.target.closest('[data-action]')
    if (!button) return
    const {action,id}=button.dataset
    if (action==='topic') locateCard(id)
    if (action==='reviewCard') chat.review(id,button)
  })
  showBriefing()
  return {
    ...chat, locateCard,
    focusSearch() {
      if (browserArea.classList.contains('compact')) outline.open=false
      search.focus()
      search.select()
    }
  }
}

iniciarArea(montarLeitor)
