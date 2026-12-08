'use strict';

const orderMoney = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP' });
const salesDate = new Intl.DateTimeFormat('es-CO', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/Bogota' });
const bogotaDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Bogota' });
const salesPage = document.querySelector('[data-sales-report]');
const ordersPage = document.querySelector('[data-my-orders]');

if (salesPage) {
    const form = salesPage.querySelector('form');
    const status = salesPage.querySelector('[role=status]');
    const rows = salesPage.querySelector('tbody');
    const total = salesPage.querySelector('tfoot td');
    const today = bogotaDate.format();
    form.elements.from.value = today.slice(0, 8) + '01';
    form.elements.to.value = today;

    form.addEventListener('submit', async event => {
        event.preventDefault();
        form.querySelector('button').disabled = true;
        status.textContent = 'Consultando ventas…';
        rows.replaceChildren();
        total.textContent = '';
        try {
            const dates = new URLSearchParams(new FormData(form));
            const result = await api.salesReport(dates);
            for (const sale of result.sales) {
                const row = rows.insertRow();
                for (const value of [sale.id, salesDate.format(new Date(sale.date)), sale.customer, sale.channel, sale.status, orderMoney.format(sale.total)]) {
                    row.insertCell().textContent = value;
                }
            }
            total.textContent = orderMoney.format(result.total);
            status.textContent = result.sales.length ? '' : 'No hay ventas en ese período.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            form.querySelector('button').disabled = false;
        }
    });

    if (getCurrentUser()?.isAdmin) form.requestSubmit();
    else status.textContent = 'Inicia sesión como administrador para consultar el reporte.';
}

if (ordersPage) {
    const status = ordersPage.querySelector('[role=status]');
    const list = ordersPage.querySelector('.order-list');
    if (!getCurrentUser()) {
        const link = document.createElement('a');
        link.href = 'login.html';
        link.textContent = 'Inicia sesión para consultar tus pedidos.';
        status.append(link);
    } else {
        status.textContent = 'Consultando pedidos…';
        api.myOrders().then(({ orders }) => {
            status.textContent = orders.length ? '' : 'Todavía no tienes pedidos.';
            for (const order of orders) {
                const detail = document.createElement('details');
                const summary = document.createElement('summary');
                const items = document.createElement('ul');
                summary.textContent = `#${order.id} · ${order.date.slice(0, 10)} · ${order.status} · ${orderMoney.format(order.total)}`;
                detail.append(summary, items);
                list.append(detail);
                let loaded = false;
                detail.addEventListener('toggle', async () => {
                    if (!detail.open || loaded) return;
                    loaded = true;
                    items.textContent = 'Consultando detalle…';
                    try {
                        const result = await api.myOrder(order.id);
                        items.replaceChildren();
                        for (const item of result.items) {
                            const line = document.createElement('li');
                            line.textContent = `${item.quantity} × ${item.name} · ${orderMoney.format(item.price)}`;
                            items.append(line);
                        }
                    } catch (error) {
                        items.textContent = error.message;
                        loaded = false;
                    }
                });
            }
        }).catch(error => { status.textContent = error.message; });
    }
}
