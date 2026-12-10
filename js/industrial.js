/* Motion is progressive: all content remains visible without JavaScript. */
(() => {
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const hero = document.querySelector('.workshop');
    let frame = 0;
    let point = null;
    const render = () => {
        frame = 0;
        if (!point || document.hidden || reduced.matches) return;
        hero.style.setProperty('--light-x', point.x + '%');
        hero.style.setProperty('--light-y', point.y + '%');
    };
    const move = event => {
        if (reduced.matches || document.hidden) return;
        const box = hero.getBoundingClientRect();
        point = {x: ((event.clientX - box.left) / box.width) * 100, y: ((event.clientY - box.top) / box.height) * 100};
        if (!frame) frame = requestAnimationFrame(render);
    };
    if (hero) hero.addEventListener('pointermove', move, {passive: true});
    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            if (!reduced.matches) entry.target.classList.add('fm-enter');
            observer.unobserve(entry.target);
        }
    }, {threshold: .1});
    document.querySelectorAll('.featured-categories, .featured-products, .auth-container, .report-page').forEach(section => observer.observe(section));
    addEventListener('pagehide', () => {
        cancelAnimationFrame(frame);
        observer.disconnect();
        hero?.removeEventListener('pointermove', move);
    }, {once: true});
})();
