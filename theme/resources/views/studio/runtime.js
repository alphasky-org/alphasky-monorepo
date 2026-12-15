// Bound to the unmodified page. Skip stale targets rather than editing another element.
function studioMap(doc) {
    const seen = new Map(), nodes = new Map(), keys = new Map()
    const hash = value => {
        let h = 2166136261
        for (let i=0; i<value.length; ++i) h = Math.imul(h ^ value.charCodeAt(i),16777619)
        return (h>>>0).toString(16).padStart(8,'0')
    }
    const label = node => node.textContent.trim().replace(/\s+/g,' ')
    for (const el of doc.querySelectorAll('header,footer,nav,main,section,article,h1,h2,h3,h4,h5,h6,p,a,span,strong,li,button,img,blockquote,small,figcaption,summary,div')) {
        if (el.closest('form,[contenteditable],dialog,[hidden],[aria-hidden=true],[data-studio-ignore],#admin_bar')) continue
        const tag = el.localName
        if (tag==='div' && !el.querySelector(':scope > article') && !el.id && el.childElementCount && !el.hasAttribute('data-source-page')) continue
        const leaf = !el.children.length && tag!=='img'
        const identity = [el.id,el.getAttribute('data-source-page'),el.closest('section,header,footer,article,main')?.localName,
            el.getAttribute('href'),el.getAttribute('alt'),leaf ? label(el) : label(el.querySelector('h1,h2,h3')||el).slice(0,96)].join('|')
        const base=tag+'-'+hash(identity), index=seen.get(base)||0
        seen.set(base,index+1)
        const key=base+'-'+index
        nodes.set(key,el)
        keys.set(el,key)
    }
    const groups = new Map()
    for (const el of doc.querySelectorAll('main section,section[data-source-page],body > section')) {
        if (!keys.has(el)) continue
        if (!groups.has(el.parentElement)) groups.set(el.parentElement,[])
        groups.get(el.parentElement).push(keys.get(el))
    }
    const sections = [...groups.values()].sort((a,b)=>b.length-a.length)[0]||[]
    function apply(plan) {
        const missing = []
        if (plan.order.length) {
            if (sections.length!==plan.order.length || !sections.every(id=>plan.order.includes(id))) missing.push('order')
            else {
                const slots=sections.map(id=>{
                    const marker=doc.createComment('studio')
                    nodes.get(id).replaceWith(marker)
                    return marker
                })
                plan.order.forEach((id,i)=>slots[i].replaceWith(nodes.get(id)))
            }
        }
        for (const [id,patch] of Object.entries(plan.elements)) {
            const el = nodes.get(id)
            if (!el) { missing.push(id); continue }
            for (const [name,value] of Object.entries(patch)) {
                if (name==='columns') {
                    if (!el.querySelector(':scope > article')) { missing.push(id); continue }
                    el.style.setProperty('display','grid','important')
                    el.style.setProperty('grid-template-columns','repeat(auto-fit,minmax(min(100%,max(210px,calc((100% - '+(value-1)*16+'px) / '+value+'))),1fr))','important')
                    el.style.setProperty('gap','16px','important')
                    for(const child of el.children){
                        child.style.setProperty('width','100%','important')
                        child.style.setProperty('max-width','100%','important')
                        if(child.localName!=='article')child.style.setProperty('grid-column','1 / -1','important')
                    }
                } else if (name==='flatSurface') {
                    el.style.setProperty('background-image','none','important')
                } else if (name==='text') {
                    if (el.children.length || el.localName==='img') missing.push(id)
                    else el.textContent=value
                } else {
                    const unit=['fontSize','paddingBlock','borderRadius'].includes(name)?'px':''
                    el.style.setProperty(name.replace(/[A-Z]/g,c=>'-'+c.toLowerCase()),value+unit,'important')
                }
            }
        }
        return missing
    }
    return {nodes,keys,sections,apply}
}
