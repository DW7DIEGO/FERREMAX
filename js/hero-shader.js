/* Decorative WebGL lighting. Static CSS remains underneath on any failure. */
(() => {
    const hero = document.querySelector('.workshop');
    if (!hero) return;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const canvas = document.createElement('canvas');
    canvas.className = 'industrial-shader';
    canvas.setAttribute('aria-hidden', 'true');
    const gl = canvas.getContext('webgl', {alpha: true, antialias: false, depth: false, powerPreference: 'low-power'});
    if (!gl) return;
    let frame = 0;
    let visible = false;
    let stopped = false;
    let previous = 0;
    let slowFrames = 0;
    let pointer = [.3, .5];
    let smoothed = [.3, .5];
    const shaders = [];
    let program;
    let buffer;
    let observer;
    let resize;
    function dispose() {
        if (stopped) return;
        stopped = true;
        cancelAnimationFrame(frame);
        observer?.disconnect();
        resize?.disconnect();
        document.removeEventListener('visibilitychange', schedule);
        reduced.removeEventListener('change', schedule);
        hero.removeEventListener('pointermove', move);
        gl.deleteBuffer(buffer);
        gl.deleteProgram(program);
        shaders.forEach(shader => gl.deleteShader(shader));
        canvas.remove();
    }
    function compile(type, source) {
        const shader = gl.createShader(type);
        shaders.push(shader);
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) throw new Error('Shader unavailable');
        return shader;
    }
    try {
        program = gl.createProgram();
        gl.attachShader(program, compile(gl.VERTEX_SHADER, 'attribute vec2 position; varying vec2 uv; void main(){uv=position*.5+.5;gl_Position=vec4(position,0.,1.);}'));
        gl.attachShader(program, compile(gl.FRAGMENT_SHADER, `
            precision mediump float;
            varying vec2 uv;
            uniform float time;
            uniform vec2 light;
            void main(){
                vec2 p=uv;
                float grain=sin(p.y*640.+sin(p.x*7.)*.8)*.018;
                float glow=exp(-length((p-light)*vec2(1.,.7))*3.5);
                float beam=pow(max(0.,sin(p.x*3.+p.y*1.6+time*.09)),16.)*.16;
                vec3 metal=vec3(.17,.35,.49)*(glow+beam+grain);
                gl_FragColor=vec4(metal,.62);
            }`));
        gl.linkProgram(program);
        if (!gl.getProgramParameter(program, gl.LINK_STATUS)) throw new Error('WebGL unavailable');
        gl.useProgram(program);
        buffer = gl.createBuffer();
        gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1,-1,1,-1,-1,1,-1,1,1,-1,1,1]), gl.STATIC_DRAW);
        const position = gl.getAttribLocation(program, 'position');
        gl.enableVertexAttribArray(position);
        gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0);
    } catch {
        dispose();
        return;
    }
    const time = gl.getUniformLocation(program, 'time');
    const light = gl.getUniformLocation(program, 'light');
    function size() {
        const rect = hero.getBoundingClientRect();
        const scale = Math.min(devicePixelRatio || 1, 1.25, 1200 / Math.max(rect.width, 1));
        canvas.width = Math.max(1, Math.round(rect.width * scale));
        canvas.height = Math.max(1, Math.round(rect.height * scale));
        gl.viewport(0, 0, canvas.width, canvas.height);
    }
    function draw(now) {
        frame = 0;
        if (stopped || !visible || document.hidden || reduced.matches) return;
        if (previous && now - previous > 45) slowFrames++;
        else slowFrames = Math.max(0, slowFrames - 1);
        previous = now;
        if (slowFrames > 20) return dispose();
        smoothed = smoothed.map((value, index) => value + (pointer[index] - value) * .045);
        gl.uniform1f(time, now / 1000);
        gl.uniform2f(light, ...smoothed);
        gl.drawArrays(gl.TRIANGLES, 0, 6);
        frame = requestAnimationFrame(draw);
    }
    function schedule() {
        cancelAnimationFrame(frame);
        frame = 0;
        previous = 0;
        canvas.hidden = reduced.matches;
        if (!stopped && visible && !document.hidden && !reduced.matches) frame = requestAnimationFrame(draw);
    }
    function move(event) {
        const rect = hero.getBoundingClientRect();
        pointer = [(event.clientX - rect.left) / rect.width, 1 - (event.clientY - rect.top) / rect.height];
    }
    hero.prepend(canvas);
    size();
    observer = new IntersectionObserver(entries => { visible = entries[0].isIntersecting; schedule(); });
    observer.observe(hero);
    resize = new ResizeObserver(size);
    resize.observe(hero);
    hero.addEventListener('pointermove', move, {passive: true});
    document.addEventListener('visibilitychange', schedule);
    reduced.addEventListener('change', schedule);
    canvas.addEventListener('webglcontextlost', event => { event.preventDefault(); dispose(); }, {once: true});
    addEventListener('pagehide', dispose, {once: true});
})();
