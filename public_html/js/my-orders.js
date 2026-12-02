const ordersBasePath = new URL('..', document.currentScript.src).pathname.replace(/\/$/, '');

document.addEventListener('DOMContentLoaded', async () => {
  const message = document.getElementById('ordersMessage');
  const list = document.getElementById('ordersList');
  const welcome = document.getElementById('ordersWelcome');

  const statusLabels = {
    PENDIENTE: 'Pendiente',
    PAGADA: 'Pagada',
    RECHAZADA: 'Rechazada',
    ANULADA: 'Anulada',
    paid_out_of_stock: 'Pagada · requiere revisión',
    refunded: 'Reembolsada'
  };
  const statusClasses = {
    PENDIENTE: 'is-pending',
    PAGADA: 'is-paid',
    RECHAZADA: 'is-failed',
    ANULADA: 'is-muted',
    paid_out_of_stock: 'is-review',
    refunded: 'is-muted'
  };

  const createElement = (tag, className, text) => {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  };

  const formatCurrency = (value) => {
    const amount = Number(value);
    if (!Number.isFinite(amount)) throw new Error('No pudimos mostrar el total de una compra.');
    return '$' + Math.round(amount).toLocaleString('es-CL');
  };

  const renderOrder = (order) => {
    const card = createElement('article', 'customer-order-card glass-panel');
    const heading = createElement('div', 'customer-order-heading');
    const identity = createElement('div');
    identity.append(
      createElement('p', 'customer-order-label', 'Pedido'),
      createElement('h2', '', String(order.codigo_orden)),
      createElement('p', 'customer-order-date', String(order.creado_en))
    );
    const status = createElement(
      'span',
      `customer-order-status ${statusClasses[order.estado] || 'is-muted'}`,
      statusLabels[order.estado] || String(order.estado)
    );
    heading.append(identity, status);

    const items = createElement('ul', 'customer-order-items');
    (order.items || []).forEach((item) => {
      const quantity = Number(item.cantidad);
      const unitPrice = Number(item.precio_unitario);
      if (!Number.isInteger(quantity) || quantity < 1 || !Number.isFinite(unitPrice)) {
        throw new Error('El detalle de una compra no es válido.');
      }
      const row = createElement('li', 'customer-order-item');
      const copy = createElement('span', 'customer-order-item-copy');
      copy.append(
        createElement('strong', '', `${quantity} × ${String(item.nombre)}`),
        createElement('small', '', `${formatCurrency(unitPrice)} cada uno`)
      );
      row.append(copy, createElement('strong', '', formatCurrency(unitPrice * quantity)));
      items.append(row);
    });

    const total = createElement('div', 'customer-order-total');
    total.append(
      createElement('span', '', 'Total de la compra'),
      createElement('strong', '', formatCurrency(order.monto_total))
    );
    card.append(heading, items, total);
    list.append(card);
  };

  const showLoginPrompt = () => {
    message.textContent = 'Inicia sesión para consultar tus compras. ';
    const link = createElement('a', '', 'Ir a iniciar sesión');
    link.href = `${ordersBasePath}/?abrir_cuenta=1`;
    message.append(link);
  };

  try {
    const sessionResponse = await fetch(`${ordersBasePath}/api/auth.php?action=me`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: '{}',
      cache: 'no-store'
    });
    const session = await sessionResponse.json();
    if (!sessionResponse.ok || !session.user) {
      showLoginPrompt();
      return;
    }

    welcome.textContent = `Hola, ${session.user.nombre || session.user.email}. Aquí puedes revisar el detalle de tus pedidos.`;
    const response = await fetch(`${ordersBasePath}/api/my_orders.php`, {
      headers: { Accept: 'application/json' },
      cache: 'no-store'
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.message || result.error || 'No se pudieron cargar tus compras.');
    if (!Array.isArray(result.orders)) throw new Error('La respuesta de compras no tiene un formato válido.');

    if (result.orders.length === 0) {
      message.textContent = 'Todavía no tienes compras registradas.';
      return;
    }

    message.textContent = `Encontramos ${result.orders.length} ${result.orders.length === 1 ? 'compra' : 'compras'}.`;
    result.orders.forEach(renderOrder);
  } catch (error) {
    message.textContent = error.message || 'No se pudieron cargar tus compras.';
    console.error('Customer orders could not be loaded:', error);
  }
});
