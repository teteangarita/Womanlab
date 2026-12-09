const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '..', '..', '..', 'public_html', 'js', 'app.js'), 'utf8');

async function storefront(loginSucceeds, logoutMode = 'success') {
  const elements = new Map();
  function element(id) {
    if (elements.has(id)) return elements.get(id);
    const classes = new Set();
    const handlers = {};
    const node = {
      id, style: {}, dataset: {}, textContent: '', innerHTML: '', disabled: false,
      elements: { telefono: {}, direccion: {}, email: {}, password: {} },
      classList: {
        add: value => classes.add(value),
        remove: value => classes.delete(value),
        contains: value => classes.has(value),
        toggle: () => {}
      },
      addEventListener: (event, handler) => { handlers[event] = handler; },
      trigger: async event => handlers[event]?.({ preventDefault() {} }),
      reset() {},
      closest: () => ({ querySelector: () => null }),
      querySelector: () => null,
      querySelectorAll: () => [],
      replaceChildren() {},
      append() {},
      setAttribute() {},
      showModal() { this.open = true; },
      close() { this.open = false; }
    };
    elements.set(id, node);
    return node;
  }
  const button = element('product');
  button.dataset = { id: 'product-water-sparkling', name: 'Agua', price: '1500', img: 'test.png' };
  button.classList.add('btn-add-cart');
  let onReady;
  const document = {
    currentScript: { src: 'https://example.test/shop/js/app.js' },
    getElementById: id => id === 'carouselTrack' ? null : element(id),
    querySelector: () => null,
    querySelectorAll: selector => selector === '.btn-add-cart' || selector === '.btn-add-plan, .btn-add-service, .btn-add-cart' ? [button] : [],
    addEventListener: (event, handler) => { if (event === 'DOMContentLoaded') onReady = handler; },
    createElement: () => element(Symbol()),
    createTextNode: text => ({ textContent: text })
  };
  let loggedIn = false;
  const user = { id: 1, nombre: 'Prueba', email: 'test@example.test', rol: 'cliente', telefono: '12345678', direccion: 'Test' };
  const fetch = async (url, options = {}) => {
    if (url.includes('products.php')) return { ok: true, json: async () => ({ products: [{ id: 'product-water-sparkling', nombre: 'Agua', precio: 1500 }] }) };
    if (url.includes('content.php')) return { ok: true, json: async () => ({ content: {} }) };
    if (url.includes('action=login')) {
      loggedIn = loginSucceeds;
      return loginSucceeds
        ? { ok: true, json: async () => ({ user, csrf_token: 'test' }) }
        : { ok: false, json: async () => ({ error: 'invalid_credentials_or_unverified_email' }) };
    }
    if (url.includes('action=logout')) {
      if (logoutMode === 'network') throw new Error('network error');
      if (logoutMode === 'rejected' || options.method !== 'POST' || options.body !== '{}'
          || options.headers?.['Content-Type'] !== 'application/json' || options.headers?.['X-CSRF-Token'] !== 'test') {
        return { ok: false, status: 403, json: async () => ({ error: 'csrf_invalid' }) };
      }
      loggedIn = false;
      return { ok: true, json: async () => ({ message: 'Sesión cerrada.' }) };
    }
    return { ok: true, json: async () => ({ user: loggedIn ? user : null, csrf_token: 'test' }) };
  };
  const location = new URL('https://example.test/shop/?utm_source=test&abrir_cuenta=1#productos');
  const history = {
    state: null,
    replaceState(_state, _title, url) { location.href = String(url); }
  };
  const scrolls = [];
  const window = { location, history, scrollTo: options => scrolls.push(options) };
  const sessionStorage = { getItem: () => null, removeItem() {} };
  class FormData {
    get(name) { return name === 'email' ? 'test@example.test' : 'test-password'; }
  }
  const context = { document, window, location, history, URL, URLSearchParams, sessionStorage, fetch, FormData, console, setTimeout() {} };
  vm.runInNewContext(script, context);
  onReady();
  await new Promise(resolve => setImmediate(resolve));
  return { element, button, location, scrolls };
}

test('login vuelve al inicio y mantiene el carrito para continuar la compra', async () => {
  const app = await storefront(true);
  await app.button.trigger('click');
  assert.equal(app.element('cartCountBadge').textContent, 1);
  await app.element('btnProceedToCheckout').trigger('click');
  assert.equal(app.element('accountModal').classList.contains('open'), true);
  await app.element('loginForm').trigger('submit');
  assert.equal(app.element('accountModal').classList.contains('open'), false);
  assert.equal(app.element('cartCountBadge').textContent, 1);
  assert.equal(app.location.search, '?utm_source=test');
  assert.equal(app.location.hash, '');
  assert.equal(app.scrolls[0].top, 0);
  await app.element('btnProceedToCheckout').trigger('click');
  assert.equal(app.element('checkoutModal').classList.contains('open'), true);
});

test('un login fallido conserva el carrito y no cierra el acceso', async () => {
  const app = await storefront(false);
  await app.button.trigger('click');
  await app.element('btnProceedToCheckout').trigger('click');
  await app.element('loginForm').trigger('submit');
  assert.equal(app.element('accountModal').classList.contains('open'), true);
  assert.equal(app.element('cartCountBadge').textContent, 1);
  assert.equal(app.element('authFeedback').open, true);
  assert.equal(app.scrolls.length, 0);
});

test('cerrar sesión destruye la sesión y al volver a cuenta muestra el acceso', async () => {
  const app = await storefront(true);
  await app.button.trigger('click');
  await app.element('loginForm').trigger('submit');
  await app.element('btnLogout').trigger('click');
  assert.equal(app.element('toastMsg').textContent, 'Sesión cerrada');
  await app.element('accountToggleBtn').trigger('click');
  assert.equal(app.element('accountGuestView').style.display, 'block');
  assert.equal(app.element('accountLoggedInView').style.display, 'none');
  assert.equal(app.element('cartCountBadge').textContent, 1);
});

for (const mode of ['rejected', 'network']) {
  test(`cierre de sesión ${mode} conserva la sesión y muestra error`, async () => {
    const app = await storefront(true, mode);
    await app.element('loginForm').trigger('submit');
    await app.element('btnLogout').trigger('click');
    assert.equal(app.element('authFeedback').open, true);
    assert.equal(app.element('authFeedbackTitle').textContent, 'No se pudo cerrar la sesión');
    assert.notEqual(app.element('toastMsg').textContent, 'Sesión cerrada');
    assert.equal(app.element('accountLoggedInView').style.display, 'block');
    assert.equal(app.element('btnLogout').disabled, false);
    await app.element('accountToggleBtn').trigger('click');
    assert.equal(app.element('accountLoggedInView').style.display, 'block');
  });
}
