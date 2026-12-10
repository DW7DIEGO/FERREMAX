async function initProfile() {
    const details = document.getElementById('profile-details');
    const password = document.getElementById('profile-password');
    const status = document.getElementById('profile-status');
    const name = document.getElementById('profile-name');
    const email = document.getElementById('profile-email');
    if (!getSession()) {
        location.replace('login.html');
        return;
    }
    try {
        const {user} = await api.me();
        name.value = user.name;
        email.value = user.email;
        details.hidden = password.hidden = false;
        status.hidden = true;
    } catch (error) {
        if (error.status === 401) location.replace('login.html');
        status.textContent = error.message;
        return;
    }

    function save(form, action) {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('button');
            if (button.disabled) return;
            const message = form.querySelector('[role="status"]');
            button.disabled = true;
            message.textContent = '';
            try {
                message.textContent = await action(new FormData(form));
            } catch (error) {
                if (error.status === 401) location.replace('login.html');
                message.textContent = error.message;
            } finally {
                button.disabled = false;
            }
        });
    }

    const business = document.getElementById('profile-business');
    const businessFields = document.getElementById('business-fields');
    function businessVisibility() {
        const company = business.elements.customerType.value === 'empresa';
        businessFields.hidden = !company;
        business.elements.companyName.required = company;
        business.elements.nit.required = company;
        businessFields.disabled = !company;
    }
    business.elements.customerType.addEventListener('change', businessVisibility);
    try {
        const data = await apiRequest('/me/business', {auth: true});
        for (const field of ['customerType', 'companyName', 'nit', 'businessAddress']) {
            business.elements[field].value = data.business[field] || '';
        }
        businessVisibility();
        business.hidden = false;
    } catch (error) {
        status.hidden = false;
        status.textContent = error.message;
    }
    save(business, async data => {
        await apiRequest('/me/business', {method: 'PUT', body: Object.fromEntries(data), auth: true});
        return 'Datos de cliente guardados.';
    });

    const delivery = document.getElementById('profile-delivery');
    try {
        const data = await api.delivery();
        for (const field of ['address', 'city', 'neighborhood', 'reference']) {
            delivery.elements[field].value = data.delivery?.[field] || '';
        }
        delivery.elements.phone.value = data.phone || '';
        delivery.hidden = false;
    } catch (error) {
        status.hidden = false;
        status.textContent = error.message;
    }
    save(delivery, async data => {
        const values = Object.fromEntries(data);
        values.phone = values.phone.replace(/[\s().-]/g, '');
        if (!/^\+57(?:3[0-9]{9}|60[1-8][0-9]{7})$/.test(values.phone)) {
            delivery.elements.phone.focus();
            return 'Ingresa un celular o fijo colombiano válido con +57.';
        }
        await api.saveDelivery(values);
        return 'Dirección y teléfono guardados.';
    });

    save(details, async data => {
        const {user} = await api.updateProfile(data.get('name'));
        const session = getSession();
        if (session) saveSession(session.token, user, Boolean(localStorage.getItem(SESSION_KEY)));
        name.value = user.name;
        return 'Nombre guardado.';
    });
    save(password, async data => {
        const value = data.get('password');
        if ([...value].length < 15 || !/\p{Lu}/u.test(value) || !/[0-9]/.test(value)) {
            document.getElementById('profile-new-password').focus();
            return 'Usa al menos 15 caracteres, una mayúscula y un número.';
        }
        const result = await api.changePassword(data.get('currentPassword'), value);
        password.reset();
        return result.message;
    });
}

initProfile();
