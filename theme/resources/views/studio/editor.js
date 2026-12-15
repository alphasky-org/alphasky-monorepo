const root=document.getElementById('design-studio')
const ui=Object.fromEntries([...root.querySelectorAll('[data-id]')].map(el=>[el.dataset.id,el]))
const ar=root.dir==='rtl', t=(a,b)=>ar?a:b
let page='/', state, source, draft, frame, current, selected, timer, dirty=false, saving, locked=false, generation=0
let recognition, dragged, conflict=false
const clone=value=>JSON.parse(JSON.stringify(value))
const notice=(text,tone='',box=ui.message)=>{
    box.dataset.tone=tone
    box.setAttribute('role',tone==='bad'?'alert':'status')
    box.textContent=(text?({bad:'⚠ ',warn:'⚠ ',ok:'✓ '}[tone]||'ⓘ '):'')+text
}
function failed(e) {
    if(e?.status===409) conflict=true
    notice(conflict?t('تغيرت النسخة. افتح الصفحة مجددًا قبل المتابعة.','The version changed. Reopen the page before continuing.'):
        t('تعذرت العملية. تحقق من البيانات وأعد المحاولة.','Could not complete the action. Check the input and retry.'),'bad')
}
async function request(action,extra={}) {
    const r=await fetch(root.dataset.url,{method:'POST',keepalive:action==='save'&&document.hidden&&JSON.stringify(extra).length<15000,headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':root.dataset.token},
        body:JSON.stringify({action,page,head:state?.head,token:state?.draft?.token||null,...extra})})
    if(!r.ok) throw r
    return r.json()
}
function task(fn) {
    return async()=>{
        if(locked) return
        locked=true
        root.setAttribute('aria-busy','true')
        root.inert=true
        try { await fn() } catch(e) {failed(e)} finally {locked=false;root.inert=false;root.removeAttribute('aria-busy')}
    }
}
function queue() {
    dirty=true
    ui.link.hidden=true
    clearTimeout(timer)
    notice(t('جارٍ حفظ المسودة…','Saving draft…'))
    timer=setTimeout(()=>save().catch(failed),430)
}
async function save() {
    clearTimeout(timer)
    if(saving) await saving
    if(conflict) throw {status:409}
    if(!dirty) return
    dirty=false
    saving=request('save',{document:draft}).then(next=>{
        state=next
        if(!dirty) notice(t('حُفظت المسودة. الموقع المنشور لم يتغير.','Draft saved. The live page is unchanged.'),'ok')
    }).catch(e=>{dirty=true;throw e}).finally(()=>{saving=null})
    return saving
}
function size() {
    for (const el of [ui.current,ui.draft]) {
        const w=Number(ui.device.value), scale=Math.min(1,el.parentElement.clientWidth/w)
        if(!scale) continue
        Object.assign(el.style,{width:w+'px',height:Math.ceil(el.parentElement.clientHeight/scale)+'px',
            left:Math.max(0,(el.parentElement.clientWidth-w*scale)/2)+'px',transform:'scale('+scale+')'})
    }
}
const observer=new ResizeObserver(size)
for(const el of [ui.current,ui.draft]) observer.observe(el.parentElement)
ui.device.onchange=()=>{size();setTimeout(checkCurrent,250)}
ui.compare.onclick=()=>{
    const panel=ui.current.closest('.ds-panel')
    panel.hidden=!panel.hidden
    ui.compare.setAttribute('aria-pressed',String(!panel.hidden))
    size()
}
function audit(view) {
    const doc=view.doc, w=doc.documentElement.clientWidth
    const issues=[]
    if(!w) return issues
    if(view.missing.length) issues.push(t('عنصر لم يعد موجودًا','Missing target'))
    if(doc.documentElement.scrollWidth>w+3) issues.push(t('تمرير أفقي','Horizontal overflow'))
    const last=new Map()
    for (const el of view.nodes.values()) {
        if (!el.matches('h1,h2,h3,p,a,button,article,section')) continue
        const rect=el.getBoundingClientRect()
        if (!rect.width || !rect.height) continue
        if (rect.right>w+4||rect.left< -4 || el.scrollWidth>el.clientWidth+4 && el.clientWidth>0 && el.matches('p,h1,h2,h3,button'))
            issues.push(t('تجاوز العرض','Overflow')+' '+el.localName)
        const prev=last.get(el.parentElement)
        if(prev && Math.min(prev.right,rect.right)-Math.max(prev.left,rect.left)>5 &&
            Math.min(prev.bottom,rect.bottom)-Math.max(prev.top,rect.top)>6) issues.push(t('تداخل','Overlap')+' '+el.localName)
        last.set(el.parentElement,rect)
    }
    return [...new Set(issues)]
}
function checkCurrent(){
    if(!frame) return
    const issues=audit(frame)
    notice(issues.length?issues.join(' · '):t('ما ظهر تداخل أو تجاوز للعرض في القياس الحالي.','No overlap or overflow detected at this width.'),issues.length?'warn':'ok',ui.checks)
}
async function inspectAll(snapshot,plan) {
    const probe=document.createElement('iframe')
    probe.setAttribute('sandbox','allow-same-origin')
    probe.setAttribute('aria-hidden','true')
    probe.style.cssText='position:fixed;top:0;left:-10000px;visibility:hidden;width:390px;height:860px;max-width:none'
    root.append(probe)
    const issues=[]
    try {
        const view=await studioFrame(probe,snapshot,plan)
        if(view.missing.length) throw {status:409}
        for(const width of [390,768,1366]){
            probe.style.width=width+'px'
            await new Promise(r=>setTimeout(r,115))
            issues.push(...audit(view).map(msg=>width+' · '+msg))
        }
    } finally {probe.remove()}
    notice(issues.length?issues.join(' / '):t('اجتاز فحص العرض على الهاتف والتابلت والكمبيوتر.','Layout checked at all three widths.'),issues.length?'warn':'ok',ui.checks)
    return issues
}
function rgb(value){
    const parts=value.match(/\d+/g)
    return parts?'#'+parts.slice(0,3).map(v=>(+v).toString(16).padStart(2,'0')).join(''):'#ffffff'
}
function select(id) {
    const prev=frame.nodes.get(selected)
    if(prev) prev.removeAttribute('data-as-selected')
    selected=id
    const el=frame.nodes.get(id)
    ui.controls.disabled=!el
    ui.selection.textContent=el?t('العنصر · ','Element · ')+el.localName:t('اختر عنصرًا من المعاينة','Select an element in the preview')
    if(!el) return
    el.setAttribute('data-as-selected','')
    const style=frame.doc.defaultView.getComputedStyle(el)
    ui.copy.disabled=!!el.children.length||el.localName==='img'
    ui.copy.value=ui.copy.disabled?'':el.textContent.trim()
    ui.color.value=rgb(style.color)
    ui.backgroundColor.value=rgb(style.backgroundColor)
    ui.fontSize.value=Math.round(parseFloat(style.fontSize))
}
function patch(values) {
    if(!selected || conflict) return
    draft.elements[selected]={...draft.elements[selected],...values}
    frame.apply({order:[],elements:{[selected]:values}})
    queue()
    checkCurrent()
}
function button(label,fn,hint) {
    const b=document.createElement('button')
    b.className='btn';b.type='button';b.textContent=label;b.onclick=task(fn)
    if(hint) b.setAttribute('aria-label',hint)
    return b
}
function row(container,label) {
    const div=document.createElement('div'),span=document.createElement('span')
    div.className='ds-row';span.textContent=label;div.append(span);container.append(div)
    return div
}
function orderList() {
    const list=draft.order.length?draft.order:frame.sections
    ui.order.replaceChildren()
    if(list.length<2) ui.order.textContent=t('لا يوجد قسمان متجاوران.','No sibling sections to reorder.')
    else list.forEach((id,i)=>{
        const el=frame.nodes.get(id)
        if(!el) return
        const label=(el.querySelector('h1,h2,h3')||el).textContent.trim().slice(0,30)||'#'+(i+1)
        const item=row(ui.order,label)
        item.draggable=true
        item.ondragstart=e=>{dragged=i;e.dataTransfer.setData('text/plain',id)}
        item.ondragend=()=>{dragged=null}
        item.ondragover=e=>e.preventDefault()
        item.ondrop=e=>{e.preventDefault();if(Number.isInteger(dragged))task(()=>move(dragged,i))();dragged=null}
        async function move(from,to){
            const updated=list.slice()
            updated.splice(to,0,updated.splice(from,1)[0])
            draft.order=updated
            queue();await render()
        }
        for(const d of [-1,1]){
            const b=button(d===1?'↓':'↑',()=>move(i,i+d),(d===1?t('أسفل','Down'):t('أعلى','Up'))+' '+label)
            b.disabled=i+d<0 || i+d>=list.length
            item.append(b)
        }
    })
}
async function render() {
    const seq=++generation
    const scroll=frame?.doc.defaultView?.scrollY||0
    const result=await studioFrame(ui.draft,source,draft)
    if(seq!==generation) return
    frame=result
    const style=frame.doc.createElement('style')
    style.textContent='[data-as-selected]{outline:3px solid #2263db!important;outline-offset:-2px}body *:hover{cursor:crosshair!important}'
    frame.doc.head.append(style)
    frame.doc.addEventListener('click',e=>{
        if(locked) return
        let node=e.target
        while(node && !frame.keys.has(node)) node=node.parentElement
        if(node) select(frame.keys.get(node))
    },true)
    select(selected)
    orderList();size()
    frame.doc.defaultView.scrollTo(0,scroll)
    checkCurrent()
}
function historyList(){
    ui.history.replaceChildren()
    for(const entry of [...state.history].reverse()){
        const item=row(ui.history,'#'+entry.revision+' · '+(entry.time?new Date(entry.time).toLocaleString(ar?'ar':'en'):t('الأصل','Original')))
        if(entry.revision!==state.head) item.append(button(t('استرجاع','Restore'),()=>publish(entry.revision)))
    }
}
async function load(){
    notice(t('جارٍ فتح الصفحة…','Opening page…'))
    clearTimeout(timer);dirty=false;conflict=false;selected=null;frame=null;ui.link.hidden=true
    state=await request('load')
    source=await studioSource(page)
    current=state.history[state.head].document
    draft=clone(state.draft?.document||current)
    // Laravel serializes an empty associative array as []. Named edits require an object.
    draft.elements={...draft.elements}
    ui.currentNumber.textContent='#'+state.head
    await Promise.all([studioFrame(ui.current,source,current),render()])
    historyList()
    if(source.revision!==state.head||state.head>0 && JSON.stringify(source.published)!==JSON.stringify(current)||state.draft && state.draft.base!==state.head||frame.missing.length) {
        conflict=true;failed({status:409});return
    }
    notice(state.draft?t('استعدنا مسودتك.','Resumed your draft.'):t('حدّد عنصرًا أو جرّب أحد اقتراحات التصميم.','Select an element or try a design option.'))
}
async function publish(target=null) {
    await save()
    if(target!==null && state.draft) {notice(t('تجاهل المسودة أو انشرها أولًا.','Discard or publish your draft first.'),'warn');return}
    if(target===null && !state.draft) {notice(t('عدّل المسودة قبل النشر.','Edit the draft first.'),'warn');return}
    notice(t('جارٍ فحص الشاشات الثلاث…','Checking all three widths…'))
    const next=target===null?draft:state.history[target].document
    const fresh=await studioSource(page)
    if(fresh.revision!==state.head) throw {status:409}
    const issues=await inspectAll(fresh,next)
    if(!confirm((issues.length?issues.join('\n')+'\n':'')+(target===null?t('نشر المسودة على الموقع؟','Publish this draft to the site?'):t('استرجاع الإصدار','Restore version')+' #'+target+'?')))return
    state=await request(target===null?'publish':'restore',{confirmed:true,...(target===null?{}:{target})})
    try {
        await load()
        if(conflict) throw Error()
        const errors=await inspectAll(source,current)
        notice(errors.length?t('تم النشر مع ملاحظات على العرض.','Published with layout warnings.'):t('تم النشر والتحقق من النسخة العامة.','Published and checked the public revision.'),errors.length?'warn':'ok')
    } catch(e) {
        notice(t('حُفظ الإصدار، لكن تعذّر التأكد من ظهوره. راجع السجل قبل إعادة المحاولة.','Revision saved. Live verification failed. Review history before retrying.'),'warn')
    }
}
ui.publish.onclick=task(()=>publish())
ui.share.onclick=task(async()=>{
    if(!dirty&&!state.draft) dirty=true
    await save()
    const {url}=await request('share')
    ui.link.hidden=false;ui.link.value=url
    notice(t('انسخ الرابط. ينتهي خلال ٣٠ دقيقة ويلغي الرابط السابق.','Copy the link. It expires in 30 minutes and replaces your last link.'),'ok')
})
ui.link.onclick=()=>ui.link.select()
ui.discard.onclick=task(async()=>{
    if(!confirm(t('تجاهل المسودة وإلغاء الرابط؟','Discard the draft and revoke its link?')))return
    clearTimeout(timer)
    if(saving) await saving
    await request('discard');await load()
})
ui.open.onclick=task(async()=>{
    const next=new URL(ui.page.value,location.origin)
    if(next.origin!==location.origin || next.search || next.hash) throw Error()
    if(saving) await saving
    if(dirty&&!conflict)await save()
    const old=page
    page=next.pathname
    try {await load()} catch(e) {page=old;await load();throw e}
})
ui.reset.onclick=task(async()=>{
    delete draft.elements[selected]
    queue();await render()
})
ui.copy.oninput=()=>{if(ui.copy.value.trim())patch({text:ui.copy.value})}
for(const name of ['color','backgroundColor','fontSize']) ui[name].oninput=()=>{
    const input=ui[name]
    if(input.value && input.validity.valid) patch({[name]:name==='fontSize'?Number(input.value):input.value})
}
ui.apply.onclick=()=>{
    const q=ui.command.value.trim()
    const styles={}
    const literal=q.match(/^(?:اكتب|اجعل النص|غير النص إلى|set text to|write)\s+(.+)$/iu)
    if(literal && !ui.copy.disabled) styles.text=literal[1].slice(0,2000)
    else {
        const color=q.match(/#[a-f0-9]{6}\b/i)?.[0]||
            [[/أزرق|ازرق|زرقاء|blue/i,'#2055ba'],[/أحمر|احمر|red/i,'#b91c1c'],[/برتقالي|orange/i,'#c34b0b'],[/أبيض|ابيض|white/i,'#ffffff'],[/أسود|اسود|black/i,'#111827'],[/أخضر|اخضر|green/i,'#08744e']].find(([r])=>r.test(q))?.[1]
        if(color)styles[/خلفي|background/i.test(q)?'backgroundColor':'color']=color
        const size=Number(q.replace(/#[a-f0-9]{6}/ig,'').replace(/[٠-٩]/g,n=>'٠١٢٣٤٥٦٧٨٩'.indexOf(n)).match(/\b\d{2}\b/)?.[0])
        const delta=/كبّ?ر|bigger|larger/i.test(q)?4:/صغّ?ر|smaller/i.test(q)?-4:0
        if(size||delta)styles.fontSize=Math.min(96,Math.max(10,size||Number(ui.fontSize.value)+delta))
        if(/يمين|right/i.test(q))styles.textAlign='right'
        else if(/يسار|left/i.test(q))styles.textAlign='left'
        else if(/وسّ?ط|center/i.test(q))styles.textAlign='center'
        if(/عريض|bold/i.test(q))styles.fontWeight=700
    }
    if(!Object.keys(styles).length){notice(t('جرّب «اجعل النص مرحبًا» أو «كبّر الخط» أو «الخلفية زرقاء».','Try “write Welcome”, “make it bigger” or “blue background”.'),'warn');return}
    patch(styles);select(selected)
}
ui.voice.onclick=()=>{
    if(recognition) {recognition.stop();return}
    const Speech=window.SpeechRecognition||window.webkitSpeechRecognition
    if(!Speech){notice(t('الإملاء غير مدعوم هنا. يمكنك كتابة التعديل.','Dictation is unavailable here. Type your edit.'),'warn');return}
    recognition=new Speech()
    recognition.lang=ar?'ar-JO':'en-US'
    recognition.continuous=true;recognition.interimResults=true
    const initial=ui.command.value
    recognition.onresult=e=>{ui.command.value=[initial,...Array.from(e.results,v=>v[0].transcript)].join(' ').trim()}
    recognition.onend=()=>{recognition=null;ui.voice.textContent=t('تحدّث','Speak')}
    recognition.onerror=()=>notice(t('تعذّر الإملاء. راجع إذن الميكروفون.','Check microphone permission.'),'warn')
    recognition.start();ui.voice.textContent=t('إيقاف','Stop')
}
function choices({colors,dense,rounded,bands=[],columns=3}){
    ui.choices.replaceChildren()
    const rgbOf=c=>[1,3,5].map(i=>parseInt(c.slice(i,i+2),16))
    const luminance=c=>rgbOf(c).map(n=>n/255).map(x=>x<=0.04045?x/12.92:((x+0.055)/1.055)**2.4).reduce((a,x,i)=>a+x*[.2126,.7152,.0722][i],0)
    const accents=colors.filter(c=>Math.max(...rgbOf(c))-Math.min(...rgbOf(c))>30)
    const palette=accents.length?accents:colors
    for (const [i,name] of [t('متوازن','Balanced'),t('تباين قوي','Bold contrast'),t('هادئ','Soft')].entries()){
        const accent=palette[i%palette.length]
        const bg=i===1?'#14223a':i===2?'#f1f5fa':'#ffffff'

        const b=button(name,async()=>{
            if(conflict) throw {status:409}
            const patchset=clone(draft.elements)
            for(const [id,node] of frame.nodes){
                let props
                const section=node.closest('section[data-source-page],main section')
                const pos=frame.sections.indexOf(frame.keys.get(section))
                const fill=i===0 && bands.length && pos>=0 ? bands[Math.floor(pos*bands.length/frame.sections.length)] : bg
                const foreground=luminance(fill)>.18?'#000000':'#ffffff'
                if(node.matches('main section,section[data-source-page]'))props={backgroundColor:fill,color:foreground,flatSurface:true,paddingBlock:(dense?18:32)+8*i,borderRadius:rounded?16:4}
                if(node.matches('main div,main section') && node.querySelector(':scope > article'))props={...props,columns:i===0?columns:i===1?2:3}
                else if(node.matches('main h1,main h2,main h3,main p,main article,main li')) {
                    const heading=node.matches('h1,h2,h3')
                    const contrast=(Math.max(luminance(accent),luminance(fill))+.05)/(Math.min(luminance(accent),luminance(fill))+.05)
                    props=heading?{fontWeight:i===1?800:600,fontSize:(node.matches('h1')?32:24)+i*3,color:contrast>=4.5?accent:foreground,textAlign:i===2?'center':'start'}:{color:foreground}
                } else if(node.matches('main .btn,main button,main article a,main h2 a,main h3 a')) props={backgroundColor:accent,color:luminance(accent)>.18?'#000000':'#ffffff',borderRadius:rounded?20:4}
                if(node.matches('main article'))props={...props,backgroundColor:fill,flatSurface:true,borderRadius:rounded?16:4}
                if(props) patchset[id]={...patchset[id],...props}
            }
            if(!Object.keys(patchset).length) throw Error()
            draft.elements=patchset
            queue();await render()
        })
        b.style.borderInlineStartColor=accent
        ui.choices.append(b)
    }
}
ui.image.onchange=task(async()=>{
    const file=ui.image.files[0]
    if(!file || file.size>8*1024*1024 || !/^image\/(png|jpeg|webp)$/.test(file.type)) throw Error()
    const bitmap=await createImageBitmap(file)
    const canvas=document.createElement('canvas')
    canvas.width=64;canvas.height=64
    const ctx=canvas.getContext('2d')
    ctx.drawImage(bitmap,0,0,64,64);bitmap.close()
    const pixels=ctx.getImageData(0,0,64,64).data
    const histogram=new Map()
    let edges=0
    for(let i=0;i<pixels.length;i+=4){
        if(pixels[i+3]<150) continue
        const color='#'+[0,1,2].map(j=>(pixels[i+j]&240).toString(16).padStart(2,'0')).join('')
        histogram.set(color,(histogram.get(color)||0)+1)
        if(Math.abs(pixels[i]-pixels[i+256])>50)edges++
    }
    const colors=[...histogram.keys()].sort((a,b)=>histogram.get(b)-histogram.get(a)).slice(0,12)
    if(!colors.length) throw Error()
    const bands=[]
    const columnsAt=[]
    for(let y=0;y<64;y+=8) {
        const counts=new Map()
        let groups=0,inside=false
        for(let x=0;x<64;x++){
            let total=0
            for(let row=y;row<y+8;row++){
                const n=(row*64+x)*4
                if(pixels[n+3]<150) continue
                const hex='#'+[0,1,2].map(k=>(pixels[n+k]&240).toString(16).padStart(2,'0')).join('')
                counts.set(hex,(counts.get(hex)||0)+1)
                if(Math.abs(pixels[n]-pixels[row*256])>45)total++
            }
            if(total>=5 && !inside)groups++
            inside=total>=5
        }
        if(groups>=1 && groups<=4)columnsAt.push(groups)
        if(counts.size)bands.push([...counts.keys()].sort((a,b)=>counts.get(b)-counts.get(a))[0])
    }
    const columns=columnsAt.length?columnsAt.sort()[Math.floor(columnsAt.length/2)]:3
    choices({colors,dense:edges>450,rounded:edges<700,bands,columns})
    notice(t('استخرجنا الألوان والكثافة. اختر اقتراحًا.','Palette and density extracted. Choose an option.'))
})
ui.inspect.onclick=task(async()=>{
    notice(t('جارٍ تحليل الألوان…','Reading colors…'))
    choices(await request('reference',{url:ui.reference.value}))
    notice(t('اختر اقتراحًا للمعاينة.','Select a design to preview.'))
})
choices({colors:['#2056ab','#eb9e42','#087466'],rounded:true,dense:false})
window.addEventListener('beforeunload',e=>{if(dirty||saving){e.preventDefault();e.returnValue=''}})
document.addEventListener('visibilitychange',()=>{if(document.hidden && dirty)save().catch(failed)})
task(load)()
