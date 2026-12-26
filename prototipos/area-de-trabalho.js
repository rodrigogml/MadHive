'use strict'

// O catálogo da simulação relaciona cada contexto à navegação e aos destinos disponíveis.
function projetosDaArea() {
  const definition = (projeto,revisao)=>({projeto,revisao,documento:'Discovery Briefing',curador:'Discovery'})
  return [
    {
      briefing:definition('Calculadora de descontos','04'),icon:'calculator',groups,topics,
      section:'Plataformas',glyph:'monitor',tools:[['Desktop','monitor',1],['Terminal Linux','terminal',2]],
      chats:[
        {title:'Entrevista inicial',person:'Discovery',messages:initialMessages()},
        {title:'Experiência no balcão',person:'Design',messages:[
          {who:'Você',body:'Os monitores da loja são pequenos.'},
          {who:'Design',body:'Vamos conferir a legibilidade dos campos e os espaços da janela.'}
        ]},
        ...exemplosDeMensagem()
      ]
    },
    {
      ...exemploMadHive,briefing:definition('MadHive','01'),icon:'hexagon',
      section:'Operações',glyph:'workflow',tools:[['Coordenação','workflow',1],['Interface web','app-window',2]],
      chats:[{title:'Primeiro piloto',person:'Favo',messages:[
        {who:'Favo',body:'Posso encaminhar o Briefing do MadHive ao Discovery. Qual parte vamos discutir?'}
      ]}]
    }
  ]
}

function iniciarArea(montarLeitor) {
  const projects=projetosDaArea()
  const phone=matchMedia('(max-width: 800px)')
  const app=$('#app')
  const dialog=$('#dialog')
  document.documentElement.dataset.theme=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'
  app.className='reader'
  app.innerHTML=`
    <header class="top">
      <span class="brand"><img src="../etc/IDVisual/TopBar/web/MadHive-TopBar-v2@3x.webp" alt="MadHive"></span>
      <span class="sep"></span><small>Simulação local</small><div class="grow"></div>
      <button id="chats" aria-label="Conversas do projeto">${icon('messages-square',17)} Conversas</button>
      <button id="projectSwitch" aria-haspopup="dialog"></button>
      ${btn('changeTheme',document.documentElement.dataset.theme==='dark'?'sun':'moon','Alternar tema')}
    </header>
    <div class="mh-desk">
      <aside id="mhRail" aria-label="Seções do sistema"></aside>
      <div id="mhProject"></div>
      <div class="mh-shade" hidden></div>
      <nav id="mhFlyout" class="scroll" aria-label="Ferramentas" hidden></nav>
    </div>
    <nav class="mh-bottom" aria-label="Atalhos da área de trabalho">
      <button data-action="mobileMenu">${icon('menu',20)} Menu</button>
      <button data-action="mobileTasks">${icon('panels-top-left',20)} Janelas</button>
      <button data-action="mobileChat">${icon('messages-square',20)} Conversas</button>
    </nav>`
  const rail=$('#mhRail'), menu=$('#mhFlyout'), shade=$('.mh-shade')
  const mount=$('#mhProject')
  let workspace, category=null, drawer=null, isCollapsed=innerWidth<1000
  let side='right', preferredWidth=location.hash.startsWith('#mensagem-')?510:null
  const scopeState=new Set()
  const projectButton=$('#projectSwitch')

  function buildProject(project) {
    const root=document.createElement('div')
    root.className='read-work'
    root.innerHTML=`
      <div class="mh-center">
        <section class="mh-frame" aria-labelledby="windowTitle">
          <header class="mh-caption"></header>
          <div id="briefWindow" class="mh-surface">
            <div id="briefContent"></div>
            <div class="mh-local" hidden><dialog id="reviewDialog" class="chat-picker"></dialog></div>
          </div>
        </section>
        <div class="mh-empty" hidden><button class="btn neutral" ${act('launch','brief')}>${icon('book-open-text')} Abrir Briefing</button></div>
        <nav class="mh-tasks" aria-label="Janelas abertas"></nav>
      </div>
      <aside id="chatPane" aria-label="Conversa do projeto" hidden></aside>
      <dialog id="conversationDialog" class="chat-picker"></dialog>`
    const stage=$('.mh-center',root), pane=$('#chatPane',root)
    const windows={
      overview:{name:'Visão geral',glyph:'layout-grid',note:'Assuntos do projeto',groups:project.groups},
      brief:{name:'Discovery Briefing',glyph:'book-open-text',note:'Definições e entrevista'},
      pending:{name:'Pendências',glyph:'circle-dashed',note:'Decisões ainda em aberto',groups:project.groups},
      team:{name:'Especialistas',glyph:'users',note:'Conversas com a equipe'}
    }
    project.tools.forEach(([name,glyph,index],i)=>{
      windows['tool'+i]={name,glyph,note:'Definições de '+name,groups:[project.groups[index]]}
    })
    const sections=[
      {scope:'MadHive',items:[{id:'house',name:'Equipe',glyph:'users',links:['team']}]},
      {scope:'Projeto',items:[
        {id:'project',name:'Gestão',glyph:'folder',links:['overview','pending']},
        {id:'docs',name:'Artefatos',glyph:'files',links:['brief']},
        {id:'specific',name:project.section,glyph:project.glyph,links:project.tools.map((_,i)=>'tool'+i)}
      ]}
    ]
    const work={root,project,windows,sections,stage,pane,opened:['overview','brief'],active:'brief'}
    const reader=montarLeitor(root,project,{
      mobile:()=>phone.matches,
      showChat(){pane.hidden=false;syncPanes()},
      hideChat(){pane.hidden=true;syncPanes()},
      goToCard
    })
    work.reader=reader
    function goToCard(id) {
      activate('brief')
      if ($('#reviewDialog',root).open) reader.dismissPicker()
      reader.locateCard(id)
    }
    root.addEventListener('click', event=>{
      const button=event.target.closest('[data-action]')
      if (!button) return
      if (button.dataset.action==='toCard') goToCard(button.dataset.id)
      if (button.dataset.action==='talk') reader.startWith(button.dataset.id)
    })
    setupDock(work)
    return work
  }

  function switchProject(index) {
    const project=projects[index]
    if (!project || workspace?.project===project) return
    closeMenu()
    if (workspace && phone.matches) workspace.pane.hidden=true
    // Cada projeto conserva o próprio DOM e o estado das janelas até recarregar a página.
    project.workspace ??= buildProject(project)
    workspace=project.workspace
    mount.replaceChildren(workspace.root)
    projectButton.innerHTML=`${icon(project.icon,18)}<span>${esc(project.briefing.projeto)}</span>${icon('chevron-down',15)}`
    projectButton.setAttribute('aria-label','Trocar projeto · '+project.briefing.projeto)
    refreshStage()
    syncPanes()
  }

  function surfaceBody(id) {
    const {windows,project}=workspace
    const def=windows[id]
    const body=document.createElement('section')
    body.className='mh-surface mh-list scroll'
    body.id=id+'Window'
    const dest=(glyph,label,note,action,key)=>`<button ${act(action,key)}>
      ${icon(glyph,19)}<span><b>${esc(label)}</b><small>${esc(note)}</small></span>${icon('arrow-up-right')}
    </button>`
    const team=id==='team'
    const contents=team?Object.entries(people).filter(([name])=>name!=='Você')
      .map(([name,[glyph,job]])=>dest(glyph,name,job,'talk',name)).join(''):
      def.groups.map(group=>{
        const list=group.ids.filter(key=>id!=='pending'||project.topics[key].fields.some(f=>f.value==null))
        if (!list.length) return ''
        return `<h3>${esc(group.name)}</h3>`+list.map(key=>{
          const t=project.topics[key]
          return dest(t.icon,t.name,t.question,'toCard',key)
        }).join('')
      }).join('')
    body.innerHTML=`<div class="read-sheet">
      <div class="read-byline">${esc(project.briefing.projeto)}</div>
      <h1>${team?'Conversar com a equipe':esc(def.name)}</h1>${contents}
    </div>`
    $('.mh-frame',workspace.root).append(body)
  }

  function refreshStage() {
    const {root,active,opened,windows,project}=workspace
    const win=windows[active]
    document.title=[win?.name,project.briefing.projeto,'MadHive'].filter(Boolean).join(' · ')
    $('.mh-frame',root).hidden=!win
    $('.mh-empty',root).hidden=!!win
    if (win && !$('#'+active+'Window',root)) surfaceBody(active)
    for (const node of $$('.mh-surface',root)) node.hidden=node.id!==active+'Window'
    $('.mh-caption',root).innerHTML=win?`${icon(win.glyph,19)}<h2 id="windowTitle">${esc(win.name)}</h2>
      ${active==='brief'?`<span>Rev. ${project.briefing.revisao}</span>`:''}
      <div class="grow"></div>${btn('closeWindow','x','Fechar janela '+win.name,active)}`:''
    $('.mh-tasks',root).innerHTML=opened.map(id=>`<button ${act('activate',id)} ${title(windows[id].name)}
      aria-pressed="${id===active}">${icon(windows[id].glyph,21)}</button>`).join('')
    renderMenu()
  }
  function activate(id) {
    if (!workspace.windows[id]) return
    closeMenu()
    if (!workspace.opened.includes(id)) workspace.opened.push(id)
    workspace.active=id
    refreshStage()
    if (id==='brief' && $('#reviewDialog').open) $('#reviewDialog button').focus()
  }
  function closeWindow(id) {
    const index=workspace.opened.indexOf(id)
    if (index<0) return
    if (id==='brief') workspace.reader.dismissPicker()
    else $('#'+id+'Window',workspace.root)?.remove()
    workspace.opened.splice(index,1)
    if (workspace.active===id) workspace.active=workspace.opened[index]||workspace.opened.at(-1)
    if (!workspace.opened.length) isCollapsed=false
    refreshStage()
    if (dialog.open) openTasks()
  }
  function renderMenu() {
    const compact=isCollapsed&&!phone.matches
    rail.classList.toggle('is-mini',compact)
    rail.innerHTML=`<div class="mh-scopes scroll">${workspace.sections.map(group=>{
      const folded=scopeState.has(group.scope)
      return `<section>
        <button class="mh-scope" ${act('scope',group.scope)} aria-expanded="${!folded}" ${title(group.scope)}>
          <span>${group.scope}</span>${icon(folded?'chevron-right':'chevron-down',14)}
        </button>
        ${folded?'':group.items.map(item=>`<button class="mh-section" ${act('category',item.id)}
          ${title(item.name)} aria-controls="mhFlyout" aria-expanded="${category===item.id}"
          data-current="${item.links.includes(workspace.active)}">${icon(item.glyph,19)}<span>${item.name}</span></button>
          ${phone.matches && category===item.id?`<div class="mh-sub">${links(item)}</div>`:''}`).join('')}
      </section>`
    }).join('')}</div>
      <button id="collapseRail" ${act('collapse')} ${title(compact?'Expandir menu':'Recolher menu')}>
        ${icon(compact?'chevrons-right':'chevrons-left',18)}<span>Recolher menu</span>
      </button>`
  }
  function links(item) {
    return item.links.map(id=>{
      const win=workspace.windows[id]
      return `<button ${act('launch',id)}>${icon(win.glyph,19)}
        <span><b>${esc(win.name)}</b><small>${esc(win.note)}</small></span></button>`
    }).join('')
  }
  function selectCategory(id) {
    const item=workspace.sections.flatMap(s=>s.items).find(item=>item.id===id)
    if (!item) return
    category=category===id?null:id
    renderMenu()
    const trigger=$('[data-action=category][data-id="'+id+'"]',rail)
    trigger.focus({preventScroll:true})
    menu.hidden=phone.matches||!category
    if (!menu.hidden) {
      menu.innerHTML=`<h2>${esc(item.name)}</h2><div>${links(item)}</div>`
      const max=rail.clientHeight-menu.offsetHeight
      menu.style.top=Math.max(0,Math.min(max,trigger.getBoundingClientRect().top-rail.getBoundingClientRect().top-10))+'px'
      $('button',menu).focus({preventScroll:true})
    }
  }
  function closeMenu() {
    const previous=category
    category=null
    menu.hidden=true
    if (drawer==='menu') drawer=null
    if (workspace) {
      if (previous || rail.classList.contains('is-drawer')) renderMenu()
      syncPanes()
    }
  }

  function chooseGlobal(heading,html) {
    closeMenu()
    dialog.setAttribute('aria-labelledby','workspaceDialogTitle')
    dialog.innerHTML=`<div class="modal-head"><h2 id="workspaceDialogTitle">${heading}</h2>
      <div class="grow"></div>${btn('dismissGlobal','x','Fechar')}</div><div class="modal-body scroll">${html}</div>`
    if (!dialog.open) dialog.showModal()
  }
  function chooseProject() {
    chooseGlobal('Trocar projeto',projects.map((p,i)=>`<button class="person" ${act('project',i)}
      aria-current="${p===workspace.project}">${icon(p.icon,20)}<span class="grow"><b>${p.briefing.projeto}</b>
      <small>${p.tools.map(([name])=>name).join(' · ')}</small></span>${p===workspace.project?icon('check',18):''}</button>`).join(''))
  }
  function openTasks() {
    const {windows,opened,active}=workspace
    chooseGlobal('Janelas abertas',opened.map(id=>`<div class="mh-task-entry">
      <button class="person" ${act('activate',id)} aria-current="${id===active}">
      ${icon(windows[id].glyph,18)} ${esc(windows[id].name)}</button>
      ${btn('closeWindow','x','Fechar janela '+windows[id].name,id)}
      </div>`).join('') || rowButton('launch','book-open','Abrir Briefing','brief','primary'))
  }

  // A largura preferida é independente do limite momentâneo da área central.
  function sizeDock() {
    if (!workspace||phone.matches) return
    const available=mount.clientWidth
    const max=Math.max(300,available-340)
    const width=Math.round(Math.min(max,Math.max(300,preferredWidth??Math.min(465,available*.34))))
    workspace.root.style.setProperty('--dock-width',width+'px')
    const handle=$('#dockHandle',workspace.root)
    handle.setAttribute('aria-valuemin','300')
    handle.setAttribute('aria-valuemax',max)
    handle.setAttribute('aria-valuenow',width)
    handle.setAttribute('aria-valuetext',width+' pixels')
  }
  function setupDock(work) {
    const handle=$('#dockHandle',work.root)
    $('#dockSide',work.root).onclick=()=>{
      side=side==='right'?'left':'right'
      syncPanes()
    }
    function resize(width) {
      preferredWidth=Math.min(Number(handle.getAttribute('aria-valuemax')),Math.max(300,width))
      sizeDock()
    }
    let drag
    handle.onpointerdown=event=>{
      if (event.button!==0) return
      handle.setPointerCapture(event.pointerId)
      drag={x:event.clientX,width:work.pane.offsetWidth}
      handle.classList.add('dragging')
    }
    handle.onpointermove=event=>{
      if (drag && handle.hasPointerCapture(event.pointerId))
        resize(drag.width+(event.clientX-drag.x)*(side==='left'?1:-1))
    }
    handle.onlostpointercapture=()=>{drag=null;handle.classList.remove('dragging')}
    handle.ondblclick=()=>{preferredWidth=null;sizeDock()}
    handle.onkeydown=event=>{
      const step=event.shiftKey?64:16
      const delta=side==='left'?step:-step
      if (event.key==='Home') resize(300)
      else if (event.key==='End') resize(Infinity)
      else if (event.key==='ArrowLeft') resize(work.pane.offsetWidth-delta)
      else if (event.key==='ArrowRight') resize(work.pane.offsetWidth+delta)
      else return
      event.preventDefault()
    }
  }
  function syncPanes() {
    const {root,pane,stage}=workspace
    const mobile=phone.matches
    const menuOpen=mobile&&drawer==='menu'
    const chatOpen=mobile&&!pane.hidden
    rail.classList.toggle('is-drawer',menuOpen)
    rail.inert=mobile&&!menuOpen
    shade.hidden=!menuOpen&&!chatOpen
    stage.inert=menuOpen||chatOpen
    root.dataset.side=side
    const dockButton=$('#dockSide',root)
    dockButton.innerHTML=icon(side==='left'?'panel-right':'panel-left',17)
    dockButton.title=side==='left'?'Fixar conversa à direita':'Fixar conversa à esquerda'
    dockButton.setAttribute('aria-label',dockButton.title)
    $('[data-action=mobileMenu]').setAttribute('aria-expanded',String(menuOpen))
    $('[data-action=mobileChat]').setAttribute('aria-expanded',String(chatOpen))
    sizeDock()
  }
  function hideMobilePanels() {
    if (phone.matches) workspace.pane.hidden=true
    closeMenu()
  }

  projectButton.onclick=chooseProject
  dialog.addEventListener('close',()=>{ if (!dialog.open) dialog.replaceChildren() })
  $('#chats').onclick=event=>workspace.reader.choose(event.currentTarget)
  shade.onclick=hideMobilePanels
  app.addEventListener('click',handleAction)
  dialog.addEventListener('click',handleAction)
  function handleAction(event) {
    const button=event.target.closest('[data-action]')
    if (!button) return
    const {action,id}=button.dataset
    switch(action) {
      case 'project': dialog.close();switchProject(+id);break
      case 'changeTheme': {
        const theme=document.documentElement.dataset.theme==='dark'?'light':'dark'
        document.documentElement.dataset.theme=theme
        button.innerHTML=icon(theme==='dark'?'sun':'moon')
        break
      }
      case 'collapse':
        isCollapsed=!isCollapsed
        closeMenu();renderMenu();$('#collapseRail').focus()
        break
      case 'scope':
        scopeState.has(id)?scopeState.delete(id):scopeState.add(id)
        category=null;menu.hidden=true;renderMenu()
        $('[data-action=scope][data-id="'+id+'"]',rail).focus()
        break
      case 'category':selectCategory(id);break
      case 'activate':
      case 'launch':
        if (dialog.open) dialog.close()
        if (action==='launch'&&!phone.matches) isCollapsed=true
        hideMobilePanels()
        activate(id)
        break
      case 'closeWindow': closeWindow(id);break
      case 'mobileMenu': {
        const wasOpen=drawer==='menu'
        hideMobilePanels()
        if (!wasOpen) {
          drawer='menu'
          renderMenu();syncPanes();$('button',rail).focus()
        }
        break
      }
      case 'mobileChat':
        closeMenu()
        if (workspace.pane.hidden) workspace.reader.resume()
        else workspace.reader.closeChat()
        break
      case 'mobileTasks': hideMobilePanels();openTasks();break
      case 'dismissGlobal': dialog.close();break
    }
  }
  document.addEventListener('pointerdown',event=>{
    if (!menu.hidden && !rail.contains(event.target) && !menu.contains(event.target)) closeMenu()
  })
  document.addEventListener('keydown',event=>{
    if (dialog.open || $('#conversationDialog').open || event.isComposing) return
    const localOpen=workspace.active==='brief' && $('#reviewDialog').open
    if (event.key==='Escape') {
      if (category||drawer==='menu') {
        const opener=phone.matches?$('[data-action=mobileMenu]'):$('[data-action=category][aria-expanded=true]')
        closeMenu()
        if (phone.matches) opener.focus()
        else if (opener) $('[data-action=category][data-id="'+opener.dataset.id+'"]',rail)?.focus()
      } else if (phone.matches && !workspace.pane.hidden) workspace.reader.closeChat()
      else if (localOpen) workspace.reader.dismissPicker()
      else if (!workspace.pane.hidden && event.target.id!=='find') workspace.reader.closeChat()
      else return
    } else if ((event.ctrlKey||event.metaKey) && event.key.toLowerCase()==='k') {
      hideMobilePanels()
      activate('brief')
      if (!$('#reviewDialog').open) workspace.reader.focusSearch()
    } else if ((event.ctrlKey||event.metaKey) && event.key.toLowerCase()==='j') {
      closeMenu()
      if (workspace.pane.hidden) workspace.reader.resume()
      else workspace.reader.closeChat()
    } else return
    event.preventDefault()
  })
  phone.addEventListener('change',()=>{
    drawer=null
    closeMenu()
    renderMenu()
    syncPanes()
  })
  new ResizeObserver(sizeDock).observe(mount)
  switchProject(0)
  // A entrada dedicada à demonstração começa com o Favo, como uma conversa livre.
  if (location.hash==='#conversas') workspace.reader.startWith('Favo','Nova conversa')
  function openExample() {
    const key=location.hash.slice(1)
    const example=projects[0].chats.find(item=>item.sample && key==='mensagem-'+item.sample)
    if (key!=='mensagem-perfil' && !example) return
    if (dialog.open) dialog.close()
    switchProject(0)
    activate('brief')
    workspace.reader.locateCard(example?.messages.find(m=>m.topic)?.topic || 'languages')
    workspace.reader.openSample(key.slice('mensagem-'.length))
  }
  openExample()
  window.addEventListener('hashchange',openExample)
}
