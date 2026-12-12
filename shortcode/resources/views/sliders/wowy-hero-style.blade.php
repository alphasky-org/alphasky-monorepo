<style>
.as-photo-hero{--hero-ink:#102539;--hero-paper:#f3f6f7;--hero-accent:var(--primary-color,#174c8f);box-sizing:border-box;max-width:1280px;margin:0 auto;padding:clamp(1rem,3vw,3rem);color:var(--hero-ink);font-family:inherit}
.as-photo-hero *{box-sizing:border-box}
.as-photo-hero__intro{display:flex;align-items:center;gap:.8rem;margin-block:0 1rem}
.as-photo-hero__intro>span{width:2rem;height:3px;background:var(--hero-accent);border-radius:2px}
.as-photo-hero__intro h1{margin:0;font-weight:600;font-family:inherit;font-size:clamp(.95rem,1.6vw,1.25rem);line-height:1.5;color:var(--hero-ink)}
.as-photo-hero__track{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;overscroll-behavior-x:contain;scrollbar-width:none;border-radius:clamp(14px,2vw,28px);background:var(--hero-paper)}
.as-photo-hero__track::-webkit-scrollbar{display:none}
.as-photo-hero__slide{position:relative;isolation:isolate;flex:0 0 100%;min-width:0;display:grid;grid-template-columns:45% 55%;scroll-snap-align:start;scroll-snap-stop:always;margin:0;background:var(--hero-ink);color:#fff}
.as-photo-hero__photo{grid-column:2;grid-row:1;position:relative;min-height:clamp(310px,33vw,475px)}
.as-photo-hero__photo img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}
.as-photo-hero__copy{grid-column:1;grid-row:1;align-self:center;min-width:0;padding:clamp(1.4rem,4vw,4.25rem);text-align:start;color:#fff}
.as-photo-hero__copy:only-child{grid-column:1/-1}
.as-photo-hero__count{display:inline-block;letter-spacing:.13em;font-size:.78rem;font-weight:650;color:#b8d7e6;font-variant-numeric:tabular-nums;margin-block-end:1.4rem}
.as-photo-hero__copy h2{color:#fff;font-family:inherit;font-size:clamp(1.8rem,3.5vw,3.55rem);line-height:1.15;letter-spacing:-.027em;text-wrap:balance;margin:0 0 1rem;overflow-wrap:break-word}
.as-photo-hero:dir(rtl) .as-photo-hero__copy h2{letter-spacing:normal;line-height:1.36}
.as-photo-hero__copy p{color:#dfebf1;line-height:1.65;font-size:clamp(1rem,1.4vw,1.2rem);margin:0;max-width:50ch}
.as-photo-hero__cta{display:inline-block;color:white;text-decoration:underline;margin-block-start:1rem}
.as-photo-hero__nav,.as-photo-hero__arrows,.as-photo-hero__dots{display:flex;align-items:center}
.as-photo-hero__nav{justify-content:space-between;gap:.75rem;margin-top:.7rem}
.as-photo-hero__dots{flex-wrap:wrap}.as-photo-hero__dots a{display:grid;place-items:center;height:44px;width:44px}
.as-photo-hero__dots span{height:4px;width:20px;background:#abb7c1;border-radius:2px}.as-photo-hero__dots [aria-current] span{width:34px;background:var(--hero-accent)}
.as-photo-hero__arrows{gap:.5rem}.as-photo-hero__arrows[hidden]{display:none}
.as-photo-hero__arrows button{display:grid;place-items:center;border:1px solid #9fadb8;border-radius:50%;background:#fff;color:var(--hero-ink);width:46px;height:46px;padding:0;font:600 1.45rem/1 system-ui;cursor:pointer}
.as-photo-hero__arrows button:hover{background:var(--hero-ink);color:#fff}.as-photo-hero:dir(rtl) .as-photo-hero__arrows span{transform:scaleX(-1)}
.as-photo-hero :focus-visible{outline:3px solid var(--hero-accent);outline-offset:-3px}
@media(max-width:700px){.as-photo-hero__slide{grid-template-columns:minmax(0,1fr);grid-template-rows:auto 1fr}.as-photo-hero__photo{grid-column:1;grid-row:1;min-height:0;aspect-ratio:1.85}.as-photo-hero__copy{grid-row:2;padding:1.35rem 1.4rem 1.6rem}.as-photo-hero__count{margin-block-end:.65rem}.as-photo-hero__copy h2{margin-block-end:.7rem}.as-photo-hero__intro{margin-block-end:.75rem}}
</style>
