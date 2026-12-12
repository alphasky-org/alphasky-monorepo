<script>
(function () {
    function initialize(section) {
        const track = section.querySelector('.as-photo-hero__track');
        const slides = Array.from(track.children);
        const arrows = section.querySelector('.as-photo-hero__arrows');
        if (!arrows || !arrows.hidden) return;
        const dots = Array.from(section.querySelectorAll('.as-photo-hero__dots a'));
        const rtl = getComputedStyle(track).direction === 'rtl';
        const edge = node => node.getBoundingClientRect()[rtl ? 'right' : 'left'];
        const nearest = () => slides.reduce((best, slide, i) =>
            Math.abs(edge(slide) - edge(track)) < Math.abs(edge(slides[best]) - edge(track)) ? i : best, 0);
        function show(index) {
            index = (index + slides.length) % slides.length;
            track.scrollBy({left: edge(slides[index]) - edge(track), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
        }
        function mark() {
            const active = nearest();
            slides.forEach((slide, i) => { slide.inert = i !== active; });
            dots.forEach((dot, i) => i === active ? dot.setAttribute('aria-current','true') : dot.removeAttribute('aria-current'));
        }
        arrows.hidden = false;
        for (const button of arrows.querySelectorAll('button')) button.addEventListener('click', () => show(nearest() + Number(button.dataset.step)));
        dots.forEach((dot, index) => dot.addEventListener('click', e => { e.preventDefault(); show(index); }));
        track.addEventListener('keydown', e => {
            if (!['ArrowRight','ArrowLeft','Home','End'].includes(e.key)) return;
            e.preventDefault();
            if (e.key === 'Home' || e.key === 'End') show(e.key === 'Home' ? 0 : slides.length - 1);
            else show(nearest() + ((e.key === 'ArrowRight') !== rtl ? 1 : -1));
        });
        track.addEventListener('scroll', mark, {passive:true});
        mark();
    }
    function start() { document.querySelectorAll('.as-photo-hero').forEach(initialize); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',start,{once:true}); else start();
})();
</script>
