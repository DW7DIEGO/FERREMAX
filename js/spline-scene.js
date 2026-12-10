/* Optional published Spline embed URL. No scene is fetched by default. */
(() => {
    const slot = document.querySelector('[data-spline-slot]');
    if (!slot) return;
    const configured = window.FERREMAX_CONFIG?.SPLINE_EMBED_URL;
    if (!configured) return;
    let url;
    try { url = new URL(configured); } catch { return; }
    if (url.protocol !== 'https:' || url.hostname !== 'my.spline.design') return;
    slot.hidden = false;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    let iframe;
    let visible = false;
    function update() {
        if (reduced.matches || document.hidden || !visible) {
            iframe?.remove();
            iframe = null;
            return;
        }
        if (iframe) return;
        iframe = document.createElement('iframe');
        iframe.src = url.href;
        iframe.title = 'Escena decorativa de taller';
        iframe.tabIndex = -1;
        iframe.setAttribute('aria-hidden', 'true');
        iframe.setAttribute('sandbox', 'allow-scripts allow-same-origin');
        iframe.referrerPolicy = 'no-referrer';
        slot.append(iframe);
    }
    const observer = new IntersectionObserver(entries => { visible = entries[0].isIntersecting; update(); });
    observer.observe(slot);
    reduced.addEventListener('change', update);
    document.addEventListener('visibilitychange', update);
    addEventListener('pagehide', () => {
        observer.disconnect();
        reduced.removeEventListener('change', update);
        document.removeEventListener('visibilitychange', update);
        iframe?.remove();
    }, {once: true});
})();
