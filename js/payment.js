(async () => {
    const id = new URLSearchParams(location.search).get('order');
    const summary = document.getElementById('payment-summary');
    const form = document.getElementById('trial-payment');
    if (!id || !/^[1-9][0-9]*$/.test(id)) { summary.textContent = 'Pedido inválido.'; return; }
    try {
        const transaction = new URLSearchParams(location.search).get('id');
        if (transaction) {
            await apiRequest('/orders/' + id + '/payment/refresh', {auth: true, method: 'POST', body: {transaction}});
        }
        const data = await apiRequest('/orders/' + id + '/payment', {auth: true});
        summary.textContent = 'Pedido #' + data.order.id + ' · ' + new Intl.NumberFormat('es-CO', {style: 'currency', currency: 'COP'}).format(data.order.total) + ' · ' + data.order.status;
        const wompi = document.getElementById('wompi-checkout');
        wompi.hidden = data.order.status !== 'pendiente';
        wompi.addEventListener('click', async () => {
            wompi.disabled = true;
            try {
                const checkout = await apiRequest('/orders/' + id + '/payment/wompi', {auth: true, method: 'POST'});
                location.assign(checkout.url);
            } catch (error) {
                document.getElementById('wompi-status').textContent = error.message;
                wompi.disabled = false;
            }
        });
        form.hidden = !data.simulation || data.order.status !== 'pendiente';
    } catch (error) { summary.textContent = error.message; }
    let attempt = crypto.randomUUID();
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        if (button.disabled) return;
        button.disabled = true;
        try {
            const data = await apiRequest('/orders/' + id + '/payment/simulate', {
                auth: true, method: 'POST', body: {requestId: attempt, outcome: document.getElementById('payment-outcome').value}
            });
            document.getElementById('payment-result').textContent = 'Resultado: ' + data.status;
            attempt = crypto.randomUUID();
            if (data.status === 'pagado') form.querySelector('select').disabled = true;
            else button.disabled = false;
        } catch (error) { document.getElementById('payment-result').textContent = error.message; button.disabled = false; }
    });
})();
