(() => {
    'use strict';
    const endpoint = new URL('question', document.currentScript.src);
    const apiEndpoint = new URL('../api/v1/guest-message/question', document.currentScript.src);
    const paths = JSON.parse(document.currentScript.dataset.guestPaths || '[]');
    const copy = {
        ar: ['اكتب الأرقام الأربعة كما تظهر', 'الرمز', 'تغيير الرمز', 'جارٍ تحميل الرمز…', 'تعذّر تحميل الرمز. اضغط لتغييره.', 'محاولات كثيرة. انتظر دقيقة ثم غيّر الرمز.', 'اكتب الأرقام الأربعة الجديدة.'],
        en: ['Enter the four digits shown', 'Code', 'New code', 'Loading code…', 'Unable to load. Try a new code.', 'Too many attempts. Try again in a minute.', 'Enter the four new digits.'],
        ru: ['Введите четыре цифры с картинки', 'Код', 'Новый код', 'Загрузка…', 'Не удалось загрузить код. Обновите его.', 'Повторите через минуту.', 'Введите четыре новые цифры.']
    };
    const active = new WeakMap();
    let sequence = 0;

    function mount(form) {
        if (active.has(form) || form.method.toLowerCase() !== 'post') return;
        const target = new URL(form.action, location.href);
        if (target.origin !== location.origin || (!form.hasAttribute('data-guest-message') && !paths.includes(target.pathname) &&
            !/\/(contact\/send|api\/v1\/contacts|visitor-message\/send|share-inquiry\/send|fob-comment\/comments(?:\/[^/]+\/reply)?)\/?$/.test(target.pathname))) return;
        // Comment replies sometimes clone the original form, including spent inputs.
        form.querySelectorAll('.as-guest-check').forEach(node => node.remove());
        const lang = (form.closest('[lang]')?.lang || document.documentElement.lang || 'en').split(/[-_]/)[0].toLowerCase();
        const [label, placeholder, refresh, loading, failed, wait, wrong] = copy[lang] || copy.en;
        const id = 'as-guest-' + (++sequence);
        const box = document.createElement('div');
        box.className = 'as-guest-check';
        box.dir = lang === 'ar' ? 'rtl' : 'ltr';
        box.innerHTML = '<label></label><div class="as-guest-row"><bdi dir="ltr" aria-live="polite"></bdi>' +
            '<input name="guest_answer" type="text" dir="ltr" inputmode="numeric" minlength="4" maxlength="4" pattern="[0-9٠-٩۰-۹]{4}" autocomplete="off" required>' +
            '<input type="button"><input type="hidden" name="guest_challenge"></div><small role="alert"></small>';
        const title = box.querySelector('label');
        const display = box.querySelector('bdi');
        const [answer, change, token] = box.querySelectorAll('input');
        const message = box.querySelector('small');
        title.htmlFor = answer.id = id;
        title.textContent = label;
        display.id = id + '-question';
        message.id = id + '-error';
        answer.setAttribute('aria-describedby', display.id + ' ' + message.id);
        answer.placeholder = placeholder;
        change.value = refresh;
        const submit = form.querySelector('[type="submit"],button:not([type])');
        if (submit) submit.before(box);
        else form.append(box);

        let expires = 0;
        let pending = false;
        async function renew(notice = '') {
            if (pending) return;
            pending = change.disabled = answer.readOnly = true;
            token.defaultValue = answer.value = '';
            message.textContent = notice;
            display.textContent = loading;
            try {
                const result = await fetch(target.pathname.includes('/api/') ? apiEndpoint : endpoint, {cache: 'no-store', headers: {Accept: 'application/json'}, signal: AbortSignal.timeout(12000)});
                if (!result.ok) throw new Error(result.status);
                const data = await result.json();
                if (data.required === false) {
                    box.remove();
                    return;
                }
                if (!data.id || data.digits !== 4 || !data.image_url) throw new Error();
                const image = new Image(126, 46);
                image.alt = placeholder;
                image.src = data.image_url;
                await image.decode();
                display.replaceChildren(image);
                token.defaultValue = data.id;
                expires = Date.now() + data.expires_in * 1000;
                answer.readOnly = false;
            } catch (error) {
                display.textContent = '';
                message.textContent = error.message === '429' ? wait : failed;
            } finally {
                pending = change.disabled = false;
            }
        }
        active.set(form, renew);
        change.onclick = () => renew().then(() => answer.focus());
        answer.oninput = () => {
            answer.value = answer.value.replace(/[^0-9٠-٩۰-۹]/g, '');
            message.textContent = '';
            answer.removeAttribute('aria-invalid');
        };
        new MutationObserver(() => {
            if (answer.getAttribute('aria-invalid') === 'true') message.textContent = wrong;
        }).observe(answer, {attributes: true, attributeFilter: ['aria-invalid']});
        form.addEventListener('submit', event => {
            if (!box.isConnected) return;
            if (!token.value || Date.now() >= expires || !answer.value.trim()) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (Date.now() >= expires || !token.value) renew(wrong);
                answer.focus();
            }
        }, true);
        // Serialize first. AJAX handlers can then reset their form without restoring a used ID.
        form.addEventListener('formdata', event => {
            if (!box.isConnected || !token.value || !answer.value) return;
            const sent = event.formData.get('guest_challenge');
            if (sent) setTimeout(() => { if (token.value === sent && box.isConnected) renew(); }, 0);
        });
        renew();
    }
    function scan(node) {
        if (node.nodeType !== 1) return;
        if (node.matches('form')) mount(node);
        node.querySelectorAll('form').forEach(mount);
    }
    scan(document.body);
    new MutationObserver(changes => changes.forEach(change => change.addedNodes.forEach(scan)))
        .observe(document.body, {childList: true, subtree: true});
    window.addEventListener('pageshow', event => {
        if (event.persisted) document.querySelectorAll('form').forEach(form => active.get(form)?.());
    });
})();
