const paymentBasePath = new URL('..', document.currentScript.src).pathname.replace(/\/$/, '');

document.addEventListener('DOMContentLoaded', () => {
  const params = new URLSearchParams(window.location.search);
  const orderCode = params.get('codigo_orden');
  const title = document.getElementById('paymentTitle');
  const message = document.getElementById('paymentMessage');
  const details = document.getElementById('paymentDetails');
  const eyebrow = document.getElementById('paymentEyebrow');
  const indicator = document.getElementById('paymentIndicator');
  if (!orderCode || !/^ORD-[0-9]{8}-[A-F0-9]{8}$/.test(orderCode)) {
    eyebrow.textContent = 'PEDIDO NO ENCONTRADO';
    indicator.dataset.state = 'error';
    indicator.textContent = '!';
    title.textContent = 'No encontramos el pedido';
    message.textContent = 'Revisa el enlace de retorno o contacta a Woman Lab para recibir ayuda.';
    return;
  }
  details.textContent = `Pedido: ${orderCode}`;

  const setState = (state, label, heading, copy) => {
    eyebrow.textContent = label;
    indicator.dataset.state = state;
    indicator.textContent = state === 'approved' ? '✓' : state === 'error' ? '!' : '';
    title.textContent = heading;
    message.textContent = copy;
  };

  const returnHome = (notice) => {
    try {
      sessionStorage.setItem('womanlab_payment_notice', `${notice}:${orderCode}`);
    } catch (error) {
      console.warn('No se pudo guardar el aviso del pago para la portada.', error);
    }
    const homeUrl = document.querySelector('.payment-result-brand')?.href || `${paymentBasePath}/`;
    window.setTimeout(() => window.location.replace(homeUrl), 700);
  };

  const handleOrder = (order) => {
    if (order.estado === 'PAGADA') {
      setState('approved', 'COMPRA CONFIRMADA', '¡Pago aprobado!', 'Tu compra fue confirmada correctamente.');
      details.textContent = `Pedido ${orderCode} · Total $${Number(order.monto_total).toLocaleString('es-CL')} CLP`;
      returnHome('paid');
      return true;
    }
    if (order.estado === 'paid_out_of_stock') {
      setState('approved', 'PAGO RECIBIDO', 'Estamos revisando tu pedido', 'El pago fue recibido. Woman Lab te contactará para confirmar la disponibilidad.');
      returnHome('review');
      return true;
    }
    if (order.estado === 'refunded') {
      setState('error', 'PAGO REEMBOLSADO', 'El pago fue revertido', 'Contacta a Woman Lab si necesitas más información sobre el reembolso.');
      return true;
    }
    if (order.estado === 'RECHAZADA' || order.estado === 'ANULADA') {
      setState('error', 'PAGO NO APROBADO', 'No se pudo confirmar el pago', 'Si ves un cargo en tu cuenta, no vuelvas a pagar y contacta a Woman Lab.');
      return true;
    }
    return false;
  };

  const reconcileReturn = async () => {
    const status = (params.get('status') || params.get('collection_status') || '').toLowerCase();
    const paymentId = params.get('payment_id') || params.get('collection_id') || '';
    if (status !== 'approved' || !/^[0-9]{1,18}$/.test(paymentId)) return false;

    setState('checking', 'VERIFICANDO CON MERCADO PAGO', 'Confirmando tu compra', 'Estamos comprobando el pago de forma segura. No vuelvas a pagar.');
    try {
      const response = await fetch(`${paymentBasePath}/api/mercadopago_return.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ codigo_orden: orderCode, payment_id: paymentId }),
        cache: 'no-store'
      });
      if (response.ok && handleOrder(await response.json())) return true;
    } catch (error) {
      console.warn('No se pudo confirmar el pago desde el retorno; se consultará el estado del pedido.', error);
    }
    return false;
  };

  const wait = (milliseconds) => new Promise(resolve => window.setTimeout(resolve, milliseconds));

  const checkOrderStatus = async () => {
    for (let attempt = 0; attempt < 30; attempt += 1) {
      try {
        const response = await fetch(
          `${paymentBasePath}/api/order_status.php?codigo_orden=${encodeURIComponent(orderCode)}`,
          { cache: 'no-store', headers: { Accept: 'application/json' } }
        );
        const order = await response.json();
        if (!response.ok) throw new Error('No pudimos consultar el estado del pedido.');
        if (handleOrder(order)) return;
      } catch (error) {
        if (attempt === 2) {
          setState('checking', 'ESTADO EN ACTUALIZACIÓN', 'Seguimos verificando tu compra', 'La confirmación puede tardar unos momentos. No vuelvas a pagar; conserva el código de tu pedido.');
        }
        console.warn('No se pudo consultar el estado del pedido.', error);
      }
      if (attempt < 29) await wait(1000);
    }
    setState('checking', 'CONFIRMACIÓN PENDIENTE', 'Tu pago aún se está procesando', 'No realices otro pago. Vuelve a consultar en unos minutos o contacta a Woman Lab con el código de tu pedido.');
  };

  reconcileReturn().then((confirmed) => {
    if (!confirmed) return checkOrderStatus();
  });
});