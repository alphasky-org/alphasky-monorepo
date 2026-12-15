// Render only anonymous public markup. Never execute customer scripts in the dashboard.
async function studioSource(page) {
    const url=new URL(page,location.origin)
    if (url.origin!==location.origin || url.search || url.hash) throw Error()
    const response=await fetch(url,{credentials:'omit',cache:'no-store',redirect:'error',referrerPolicy:'no-referrer'})
    if (!response.ok || !response.headers.get('content-type')?.includes('text/html')) throw Error()
    const raw=await response.text()
    const doc=new DOMParser().parseFromString(raw,'text/html')
    const revision=Number(doc.querySelector('script[data-studio-revision]')?.dataset.studioRevision||0)
    const published=JSON.parse(doc.querySelector('script[data-studio-revision]')?.textContent||'null')
    doc.querySelectorAll('script,noscript,iframe,embed,object,base,meta,link:not([rel=stylesheet]),template,svg foreignObject').forEach(n=>n.remove())
    for (const el of doc.querySelectorAll('*')) {
        for (const a of [...el.attributes]) if (/^(on|srcdoc|autofocus|action|formaction|target|ping)/i.test(a.name)) el.removeAttribute(a.name)
        if (el.matches('a,area')) {el.removeAttribute('download');el.removeAttribute('target')}
        if (el.matches('input,textarea,select,form button')) el.disabled=true
    }
    const base=doc.createElement('base')
    base.href=url.href
    const policy=doc.createElement('meta')
    policy.httpEquiv='Content-Security-Policy'
    policy.content="default-src 'none'; style-src 'self' 'unsafe-inline' https:; img-src 'self' data: https:; font-src 'self' data: https:; form-action 'none'; frame-src 'none'; script-src 'none'; object-src 'none'"
    doc.head.prepend(policy,base)
    return {html:'<!doctype html>'+doc.documentElement.outerHTML,revision,published}
}
function studioFrame(iframe,source,plan) {
    return new Promise((resolve,reject)=>{
        const timer=setTimeout(()=>reject(Error()),18000)
        iframe.onload=()=>{
            clearTimeout(timer)
            try {
                const doc=iframe.contentDocument
                doc.addEventListener('click',e=>e.preventDefault(),true)
                doc.addEventListener('auxclick',e=>e.preventDefault(),true)
                const map=studioMap(doc)
                const missing=map.apply(plan)
                resolve({...map,doc,missing})
            } catch (e) {reject(e)}
        }
        iframe.srcdoc=source.html
    })
}
