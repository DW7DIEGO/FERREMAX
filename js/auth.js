// auth.js - Autenticacion del frontend (usa api.js; la sesion real vive en el servidor)

document.addEventListener('DOMContentLoaded', function () {
    if (document.querySelector('.auth-tabs')) {
        initAuthTabs();
        initLoginForm();
        initRegisterForm();
        document.querySelector('.forgot-password')?.addEventListener('click', e => {
            e.preventDefault();
            alert('Para recuperar el acceso, solicita al administrador el restablecimiento de tu contrase?a.');
        });
    }
});

// common.js avisa cuando el header ya existe (antes el icono de usuario nunca se actualizaba)
document.addEventListener('ferremax:header-ready', checkAuthStatus);

function showError(element, message) {
    if (!element) return;
    element.textContent = message;
    element.style.color = 'red';
    element.style.display = 'block';
    setTimeout(() => { element.style.display = 'none'; }, 5000);
}

// Antes se llamaba toggleLoading y chocaba con otra funcion del mismo nombre en common.js
function setFormLoading(isLoading, form) {
    const submitButton = form.querySelector('button[type="submit"]');
    if (!submitButton) return;
    submitButton.disabled = isLoading;
    submitButton.dataset.originalText = submitButton.dataset.originalText || submitButton.textContent;
    submitButton.textContent = isLoading ? 'Cargando...' : submitButton.dataset.originalText;
}

function initAuthTabs() {
    const tabs = document.querySelectorAll('.auth-tab');
    const forms = document.querySelectorAll('.auth-form');
    const selectTab = target => {
        tabs.forEach(tab => tab.classList.toggle('active', tab.dataset.tab === target));
        forms.forEach(form => form.classList.toggle('active', form.id === `${target}-form`));
    };
    tabs.forEach(tab => {
        tab.addEventListener('click', function () {
            const target = this.getAttribute('data-tab');
            selectTab(target);
            window.history.replaceState(null, '', '#' + target);
        });
    });
    const selectFromHash = () => selectTab(window.location.hash === '#register' ? 'register' : 'login');
    selectFromHash();
    window.addEventListener('hashchange', selectFromHash);
}

function initRegisterForm() {
    const registerForm = document.getElementById('register-form');
    const errorMessage = document.getElementById('register-error');
    if (!registerForm) return;

    const type = document.getElementById('register-type');
    const company = document.getElementById('register-company');
    type.addEventListener('change', () => {
        company.hidden = type.value !== 'empresa';
        for (const id of ['register-company-name', 'register-nit']) {
            document.getElementById(id).required = !company.hidden;
        }
    });
    registerForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const name = document.getElementById('register-name').value.trim();
        const email = document.getElementById('register-email').value.trim();
        const password = document.getElementById('register-password').value;
        const confirmPassword = document.getElementById('register-confirm-password').value;

        registerForm.querySelectorAll('[data-field-error]').forEach(node => node.remove());
        registerForm.querySelectorAll('[aria-invalid]').forEach(node => node.removeAttribute('aria-invalid'));
        errorMessage.style.display = 'none';

        if (!name || !email || !password || !confirmPassword) {
            return showError(errorMessage, 'Por favor completa todos los campos');
        }
        if ([...password].length < 15 || !/\p{Lu}/u.test(password) || !/[0-9]/.test(password)) {
            return showError(errorMessage, 'Usa al menos 15 caracteres, una mayúscula y un número');
        }
        if (password !== confirmPassword) {
            return showError(errorMessage, 'Las contraseñas no coinciden');
        }

        const phone = document.getElementById('register-phone').value.replace(/[\s().-]/g, '');
        if (!/^\+57(?:3[0-9]{9}|60[1-8][0-9]{7})$/.test(phone)) {
            document.getElementById('register-phone').focus();
            return showError(errorMessage, 'Ingresa un telefono colombiano valido con +57');
        }
        setFormLoading(true, registerForm);
        try {
            await api.register(name, email, password, {
                delivery: {
                    phone,
                    address: document.getElementById('register-address').value.trim(),
                    city: document.getElementById('register-city').value.trim()
                },
                customerType: type.value,
                companyName: document.getElementById('register-company-name').value,
                nit: document.getElementById('register-nit').value,
                businessAddress: document.getElementById('register-business-address').value
            });
            alert('¡Registro exitoso! Ya puedes iniciar sesión.');
            document.querySelector('.auth-tab[data-tab="login"]').click();
            registerForm.reset();
            type.dispatchEvent(new Event('change'));
        } catch (error) {
            const fields = {phone: 'register-phone', address: 'register-address', city: 'register-city'};
            for (const [field, messages] of Object.entries(error.fields || {})) {
                const input = document.getElementById(fields[field]);
                if (!input) continue;
                const message = document.createElement('small');
                message.dataset.fieldError = field;
                message.id = input.id + '-error';
                message.textContent = Array.isArray(messages) ? messages.join(' ') : String(messages);
                input.setAttribute('aria-invalid', 'true');
                input.setAttribute('aria-describedby', message.id);
                input.after(message);
            }
            showError(errorMessage, error.network
                ? 'La API no está encendida. Ejecuta iniciar.bat (o "python server/app.py") y vuelve a intentarlo.'
                : error.message);
        } finally {
            setFormLoading(false, registerForm);
        }
    });
}

function initLoginForm() {
    const loginForm = document.getElementById('login-form');
    const errorMessage = document.getElementById('login-error');
    if (!loginForm) return;

    loginForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const email = document.getElementById('login-email').value.trim();
        const password = document.getElementById('login-password').value;

        errorMessage.style.display = 'none';
        if (!email || !password) {
            return showError(errorMessage, 'Ingresa tu email y contraseña.');
        }

        setFormLoading(true, loginForm);
        try {
            const data = await api.login(email, password);
            saveSession(data.token, data.user, document.getElementById('remember-me').checked);
            await syncAccountPreferences(true);
            window.location.href = data.user.isAdmin ? 'admin.html' : 'home.html';
        } catch (error) {
            setFormLoading(false, loginForm);
            showError(errorMessage, error.network
                ? 'La API no está encendida. Ejecuta iniciar.bat (o "python server/app.py") y vuelve a intentarlo.'
                : error.message);
        }
    });
}

async function logout() {
    try { await preferenceSave; } catch (error) { /* Conserva copia local. */ }
    try { await api.logout(); } catch (e) { /* si el servidor no responde igual cerramos localmente */ }
    clearSession();
    window.location.href = 'login.html';
}

function redirectToLogin(e) {
    e.preventDefault();
    window.location.href = 'login.html';
}

function checkAuthStatus() {
    const user = getCurrentUser();
    const currentPage = window.location.pathname.split('/').pop();
    renderAccountMenu(user);

    if (user && currentPage === 'login.html') {
        window.location.href = user.isAdmin ? 'admin.html' : 'home.html';
    }
}
