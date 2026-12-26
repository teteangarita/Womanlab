const storefrontBasePath = new URL('..', document.currentScript.src).pathname.replace(/\/$/, '');
const initialResetToken = new URLSearchParams(location.hash.slice(1)).get('reset_token');
if (initialResetToken !== null) history.replaceState(null, '', location.pathname + location.search);

document.addEventListener('DOMContentLoaded', () => {
  const navToggleBtn = document.getElementById('navToggleBtn');
  const mainNav = document.getElementById('mainNav');
  if (navToggleBtn && mainNav) {
    navToggleBtn.addEventListener('click', () => {
      const isOpen = mainNav.classList.toggle('is-open');
      navToggleBtn.setAttribute('aria-expanded', String(isOpen));
    });
    mainNav.querySelectorAll('.nav-link').forEach(link => {
      link.addEventListener('click', () => {
        mainNav.classList.remove('is-open');
        navToggleBtn.setAttribute('aria-expanded', 'false');
      });
    });
  }

  let cart = [];
  let currentMembershipFilter = 'all';
  const membershipCycles = {
    monthly: { term: 'mes' },
    quarterly: { term: 'trimestre' },
    semiannual: { term: 'semestre' },
    annual: { term: 'año' }
  };
  const membershipCycleBySlug = {
    monthly: 'monthly',
    quarterly: 'quarterly',
    semiannual: 'semiannual',
    annual: 'annual'
  };
  const membershipCycleBySku = {
    'plan-membership-monthly': 'monthly',
    'plan-membership-quarterly': 'quarterly',
    'plan-membership-semiannual': 'semiannual',
    'plan-membership-annual': 'annual'
  };

  const cartToggleBtn = document.getElementById('cartToggleBtn');
  const cartDrawer = document.getElementById('cartDrawer');
  const cartOverlay = document.getElementById('cartOverlay');
  const btnCloseCart = document.getElementById('btnCloseCart');
  const cartItemsList = document.getElementById('cartItemsList');
  const cartCountBadge = document.getElementById('cartCountBadge');
  const cartSubtotal = document.getElementById('cartSubtotal');
  const cartTotal = document.getElementById('cartTotal');
  const btnProceedToCheckout = document.getElementById('btnProceedToCheckout');

  const checkoutModal = document.getElementById('checkoutModal');
  const btnCloseCheckoutModal = document.getElementById('btnCloseCheckoutModal');
  const modalPayAmount = document.getElementById('modalPayAmount');
  const checkoutItemsList = document.getElementById('checkoutItemsList');
  const paymentForm = document.getElementById('paymentForm');
  const paymentMessage = document.getElementById('paymentMessage');
  const btnStartPayment = document.getElementById('btnStartPayment');

  const toast = document.getElementById('toast');
  const toastMsg = document.getElementById('toastMsg');

  const accountToggleBtn = document.getElementById('accountToggleBtn');
  const accountModal = document.getElementById('accountModal');
  const btnCloseAccountModal = document.getElementById('btnCloseAccountModal');
  const accountGuestView = document.getElementById('accountGuestView');
  const accountLoggedInView = document.getElementById('accountLoggedInView');
  const accountUserName = document.getElementById('accountUserName');
  const tabLoginBtn = document.getElementById('tabLoginBtn');
  const tabRegisterBtn = document.getElementById('tabRegisterBtn');
  const loginForm = document.getElementById('loginForm');
  const registerForm = document.getElementById('registerForm');
  const forgotPasswordForm = document.getElementById('forgotPasswordForm');
  const resetPasswordDialog = document.getElementById('resetPasswordDialog');
  const resetPasswordForm = document.getElementById('resetPasswordForm');
  const authFeedback = document.getElementById('authFeedback');
  const authFeedbackTitle = document.getElementById('authFeedbackTitle');
  const authFeedbackMessage = document.getElementById('authFeedbackMessage');
  let redirectAfterFeedback = false;
  const profileForm = document.getElementById('profileForm');
  const loginMessage = document.getElementById('loginMessage');
  const registerMessage = document.getElementById('registerMessage');
  const profileMessage = document.getElementById('profileMessage');
  const btnLogin = document.getElementById('btnLogin');
  const btnRegister = document.getElementById('btnRegister');
  const btnSaveProfile = document.getElementById('btnSaveProfile');
  const btnLogout = document.getElementById('btnLogout');

  let currentUser = null;
  let currentCsrfToken = '';

  function formatCurrency(val) {
    return '$' + Math.round(val).toLocaleString('es-CL');
  }

  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, character => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    })[character]);
  }

  const catalogById = new Map();
  const addButtons = document.querySelectorAll('.btn-add-plan, .btn-add-service, .btn-add-cart');
  addButtons.forEach(button => { button.disabled = true; });

  const catalogReady = fetch(`${storefrontBasePath}/api/products.php`, { headers: { Accept: 'application/json' }, cache: 'no-store' })
    .then(async response => {
      const result = await response.json();
      if (!response.ok || !Array.isArray(result.products)) throw new Error('No se pudo cargar el catálogo.');

      result.products.forEach(product => {
        product.precio = Number(product.precio);
        catalogById.set(product.id, product);
      });

      const renderedIds = new Set([...document.querySelectorAll('.btn-add-plan, .btn-add-service, .btn-add-cart')]
        .map(button => button.dataset.id));
      addButtons.forEach(button => {
        const product = catalogById.get(button.dataset.id);
        if (!product) return;
        button.dataset.name = product.nombre;
        button.dataset.price = String(product.precio);
        button.disabled = false;
        if (button.classList.contains('btn-add-cart')) {
          const price = button.closest('.product-card')?.querySelector('.product-price');
          if (price) price.textContent = formatCurrency(product.precio);
        }
      });

      const productsGrid = document.getElementById('productsGrid');
      result.products.forEach(product => {
        if (renderedIds.has(product.id) || product.id.startsWith('serv-') || product.id.startsWith('plan-membership-')) return;
        const card = document.createElement('article');
        card.className = 'glass-panel glass-panel-hover product-card';
        card.dataset.category = 'otros';
        const tag = document.createElement('span');
        tag.className = 'product-tag tag-water';
        tag.textContent = 'Producto';
        const imageWrap = document.createElement('div');
        imageWrap.className = 'product-img-wrap beverage-visual';
        const image = document.createElement('img');
        image.className = 'product-img';
        image.src = product.imagen_url || 'assets/images/hero_gym.png';
        image.alt = product.nombre;
        imageWrap.append(image);
        const details = document.createElement('div');
        details.className = 'product-details';
        const copy = document.createElement('div');
        const title = document.createElement('h3');
        title.className = 'product-title';
        title.textContent = product.nombre;
        const description = document.createElement('p');
        description.className = 'product-desc';
        description.textContent = product.descripcion;
        copy.append(title, description);
        const footer = document.createElement('div');
        footer.className = 'product-footer';
        const price = document.createElement('span');
        price.className = 'product-price';
        price.textContent = formatCurrency(product.precio);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-primary btn-add-cart';
        button.textContent = 'Agregar';
        button.addEventListener('click', () => {
          addToCart(product.id, product.nombre, product.precio, product.imagen_url);
          openCart();
        });
        footer.append(price, button);
        details.append(copy, footer);
        card.append(tag, imageWrap, details);
        productsGrid.append(card);
      });
      return catalogById;
    })
    .catch(error => {
      paymentMessage.textContent = error.message || 'No se pudo cargar el catálogo.';
      return catalogById;
    });

  function makeElement(tag, className = '', text = '') {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
  }

  function appendFeatures(list, features) {
    list.replaceChildren();
    (Array.isArray(features) ? features : []).forEach(feature => {
      const item = makeElement('li', 'plan-feature-item');
      const icon = makeElement('span', 'check-icon');
      icon.append(makeElement('i', 'fa-solid fa-check'));
      item.append(icon, document.createTextNode(` ${String(feature)}`));
      list.append(item);
    });
  }

  function renderMemberships(entries) {
    const grid = document.getElementById('carouselTrack');
    const promotionsGrid = document.getElementById('promotionsGrid');
    if (!grid) return;

    const sortedEntries = [...entries].sort((a, b) => (Number(a.sort_order) || 0) - (Number(b.sort_order) || 0));
    const regularEntries = sortedEntries.filter(entry => !Number(entry.es_promocion));
    const promotionEntries = sortedEntries.filter(entry => Number(entry.es_promocion));
    grid.replaceChildren();

    regularEntries.forEach(entry => {
      const details = entry.details || {};
      const configuredCycle = details.cycle;
      const cycle = Object.prototype.hasOwnProperty.call(membershipCycles, configuredCycle)
        ? configuredCycle
        : membershipCycleBySlug[entry.slug] || membershipCycleBySku[entry.product_sku] || 'monthly';
      const product = entry.product_sku ? catalogById.get(entry.product_sku) : null;
      const priceValue = product?.precio ?? entry.price;
      const card = makeElement('article', 'glass-panel glass-panel-hover pricing-card membership-card');
      card.id = `slide-plan-${entry.slug}`;
      card.dataset.cycle = cycle;
      const content = makeElement('div');
      if (details.badge) content.append(makeElement('span', 'popular-badge', details.badge));
      content.append(makeElement('h3', 'card-plan-title', details.display_title || entry.title));
      content.append(makeElement('p', 'card-plan-desc', entry.description || 'Acceso completo a la membresía Woman Lab.'));

      if (priceValue !== null && priceValue !== undefined) {
        const price = makeElement('div', 'card-price');
        price.append(document.createTextNode(formatCurrency(priceValue)));
        price.append(makeElement('span', '', ` / ${details.term || membershipCycles[cycle].term}`));
        content.append(price);
      }

      const features = makeElement('ul', 'plan-features');
      appendFeatures(features, details.features);
      content.append(features);
      if (details.note) content.append(makeElement('p', 'card-plan-desc membership-note', details.note));

      if (entry.product_sku) {
        const button = makeElement('button', 'btn btn-primary btn-add-plan');
        button.type = 'button';
        button.style.width = '100%';
        if (product) {
          button.dataset.id = product.id;
          button.dataset.name = product.nombre;
          button.dataset.price = String(product.precio);
          button.textContent = 'Agregar membresía al carrito';
          button.addEventListener('click', () => {
            cart = cart.filter(item => !item.id.startsWith('plan-membership-'));
            addToCart(button.dataset.id, button.dataset.name, Number(button.dataset.price), 'assets/images/hero_gym.png');
            openCart();
          });
        } else {
          button.disabled = true;
          button.textContent = 'No disponible';
        }
        card.append(content, button);
      } else {
        const link = makeElement('a', 'btn btn-cyan', details.button_text || 'Consultar plan');
        link.href = entry.link_url || 'https://wa.me/message/ETH2YQ3YBNFMC1';
        link.target = '_blank';
        link.rel = 'noopener';
        link.style.width = '100%';
        card.append(content, link);
      }
      grid.append(card);
    });

    if (promotionsGrid) {
      promotionsGrid.replaceChildren();
      promotionEntries.forEach(entry => {
        const details = entry.details || {};
        const card = makeElement('article', 'glass-panel glass-panel-hover pricing-card promotion-card');
        card.id = `promotion-${entry.slug}`;
        const content = makeElement('div');

        if (details.badge) content.append(makeElement('span', 'popular-badge', details.badge));
        content.append(makeElement('h3', 'card-plan-title', entry.title));
        content.append(makeElement('p', 'card-plan-desc', entry.description || 'Consulta los detalles de esta promoción.'));

        if (entry.price !== null) {
          const price = makeElement('div', 'card-price');
          price.append(document.createTextNode(formatCurrency(entry.price)));
          if (details.term) price.append(makeElement('span', '', ` / ${details.term}`));
          content.append(price);
        }

        const features = makeElement('ul', 'plan-features');
        appendFeatures(features, details.features);
        content.append(features);
        if (details.note) content.append(makeElement('p', 'card-plan-desc membership-note', details.note));

        const whatsappNumber = '56975366611';
        const message = `Hola, me interesa consultar disponibilidad por la promoción: ${entry.title}. ${entry.description || ''}`;
        const link = makeElement('a', 'btn btn-cyan', details.button_text || 'Solicitar promoción por WhatsApp');
        link.href = `https://wa.me/${whatsappNumber}?text=${encodeURIComponent(message)}`;
        link.target = '_blank';
        link.rel = 'noopener';
        link.style.width = '100%';
        link.insertAdjacentHTML('afterbegin', '<i class="fa-brands fa-whatsapp" aria-hidden="true"></i> ');

        card.append(content, link);
        promotionsGrid.append(card);
      });
    }

    filterMembershipCards(currentMembershipFilter);
  }

  function renderStaff(entries) {
    const grid = document.querySelector('.staff-grid');
    if (!grid) return;
    grid.replaceChildren();
    entries.forEach(entry => {
      const card = makeElement('article', 'glass-panel glass-panel-hover staff-card');
      if (entry.image_url) {
        const image = makeElement('img', 'staff-img');
        image.src = entry.image_url;
        image.alt = entry.title;
        card.append(image);
      }
      const info = makeElement('div', 'staff-info');
      info.append(makeElement('span', 'staff-role', entry.title));
      info.append(makeElement('p', 'staff-desc', entry.description));
      card.append(info);
      grid.append(card);
    });
  }

  function renderServiceCard(entry) {
    const details = entry.details || {};
    const card = makeElement('article', 'glass-panel glass-panel-hover service-card');
    if (entry.image_url) {
      const image = makeElement('img', 'service-img');
      image.src = entry.image_url;
      image.alt = entry.title;
      card.append(image);
    }
    const content = makeElement('div', 'service-content');
    const intro = makeElement('div');
    intro.append(makeElement('h4', 'service-title', entry.title));
    intro.append(makeElement('p', 'service-desc', entry.description));
    const purchase = makeElement('div');
    const meta = makeElement('div', 'service-meta');
    if (details.duration) meta.append(makeElement('span', '', `Duración: ${details.duration}`));
    meta.append(makeElement('span', 'service-price', entry.price === null ? '' : formatCurrency(entry.price)));
    purchase.append(meta);

    if (entry.product_sku && catalogById.has(entry.product_sku)) {
      const button = makeElement('button', 'btn btn-cyan btn-add-service', details.button_text || 'Agregar al carrito');
      button.type = 'button';
      button.dataset.id = entry.product_sku;
      button.addEventListener('click', () => {
        const product = catalogById.get(entry.product_sku);
        addToCart(product.id, product.nombre, product.precio, product.imagen_url || entry.image_url);
        openCart();
      });
      purchase.append(button);
    } else if (entry.link_url) {
      const link = makeElement('a', 'btn btn-secondary', details.button_text || 'Consultar');
      link.href = entry.link_url;
      link.target = '_blank';
      link.rel = 'noopener';
      purchase.append(link);
    }
    content.append(intro, purchase);
    card.append(content);
    return card;
  }

  function renderServices(entries) {
    const trainingGrid = document.querySelector('.personal-training-grid');
    const nutritionGrid = document.querySelector('.nutrition-group .services-grid');
    const kinesiologyGrid = document.querySelector('.kinesiology-grid');
    const nutritionPackages = document.querySelector('.nutrition-package-list');
    const training = entries.filter(entry => entry.details?.category === 'training');
    const nutrition = entries.filter(entry => entry.details?.category === 'nutrition');
    const kinesiology = entries.filter(entry => entry.details?.category === 'kinesiology');
    const packages = entries.filter(entry => entry.details?.category === 'nutrition-package');
    const friendsPromo = entries.find(entry => entry.details?.category === 'nutrition-friends');

    if (trainingGrid) {
      trainingGrid.replaceChildren();
      training.forEach(entry => {
        const card = makeElement('article', 'glass-panel glass-panel-hover training-rate');
        card.append(makeElement('h4', '', entry.title));
        card.append(makeElement('p', 'training-rate-classes', entry.details?.classes || ''));
        const price = makeElement('p', 'training-rate-price');
        price.append(document.createTextNode(formatCurrency(entry.price || 0)), makeElement('span', '', ` / ${entry.details?.term || ''}`));
        card.append(price);
        if (entry.link_url) {
          const link = makeElement('a', 'btn btn-secondary', entry.details?.button_text || 'Consultar plan');
          link.href = entry.link_url;
          link.target = '_blank';
          link.rel = 'noopener';
          card.append(link);
        }
        trainingGrid.append(card);
      });
    }
    if (nutritionGrid) {
      nutritionGrid.replaceChildren();
      nutrition.forEach(entry => nutritionGrid.append(renderServiceCard(entry)));
    }
    if (kinesiologyGrid) {
      kinesiologyGrid.replaceChildren();
      kinesiology.forEach(entry => kinesiologyGrid.append(renderServiceCard(entry)));
    }
    if (nutritionPackages) {
      nutritionPackages.replaceChildren();
      packages.forEach(entry => {
        const item = makeElement('div', 'nutrition-package');
        item.append(makeElement('span', '', entry.details?.term || entry.title));
        item.append(makeElement('strong', '', formatCurrency(entry.price || 0)));
        item.append(makeElement('small', '', entry.description));
        nutritionPackages.append(item);
      });
    }
    if (friendsPromo) {
      const title = document.querySelector('.nutrition-friends-promo h4');
      const description = document.querySelector('.nutrition-friends-promo p');
      const link = document.querySelector('.nutrition-friends-promo a');
      if (title) title.textContent = friendsPromo.title;
      if (description) description.textContent = friendsPromo.description;
      if (link) {
        link.href = friendsPromo.link_url || '#contacto';
        link.textContent = friendsPromo.details?.button_text || 'Consultar promoción';
      }
    }
  }

  function updateContact(entry) {
    // Alcance limitado a los íconos de contacto dedicados: no debe tocar los botones de
    // WhatsApp de planes/servicios individuales (tienen su propio texto y, a veces, otro número).
    const selector = entry.slug === 'address'
      ? 'a[href*="google.com/maps"]'
      : entry.slug === 'whatsapp'
        ? '.btn-whatsapp-icon, .footer-link[href^="https://wa.me"]'
        : entry.slug === 'instagram'
          ? '.footer-link[href^="https://www.instagram.com"], a[href^="https://www.instagram.com"].btn-icon-link'
          : null;
    if (!selector) {
      const container = document.getElementById('footerContact') || document.querySelector('.footer-grid > div:nth-child(2)');
      if (!container) return;
      const paragraph = makeElement('p');
      const link = makeElement('a', 'footer-link footer-contact-pill', `${entry.title}: ${entry.description}`);
      link.href = entry.link_url || '#contacto';
      if (entry.link_url) {
        link.target = '_blank';
        link.rel = 'noopener';
      }
      paragraph.append(link);
      container.append(paragraph);
      return;
    }
    document.querySelectorAll(selector).forEach(link => {
      link.href = entry.link_url;
      // Direccion: solo el bloque unico del footer muestra el texto completo;
      // los demas enlaces a Maps (top-bar, boton "Como llegar") solo actualizan el href.
      if (entry.slug === 'address' && !link.classList.contains('js-address-text')) return;
      const icon = link.querySelector('i');
      link.replaceChildren();
      if (icon) link.append(icon);
      link.append(document.createTextNode(` ${entry.description || entry.title}`));
    });
  }

  function renderSiteContent(content) {
    renderMemberships(content.membership || []);
    renderStaff(content.staff || []);
    renderServices(content.service || []);
    (content.contact || []).forEach(updateContact);
  }

  const contentReady = Promise.all([
    catalogReady,
    fetch(`${storefrontBasePath}/api/content.php`, { headers: { Accept: 'application/json' }, cache: 'no-store' })
      .then(async response => {
        const result = await response.json();
        if (!response.ok || !result.content) throw new Error('No se pudo cargar el contenido del sitio.');
        return result.content;
      })
  ]).then(([, content]) => renderSiteContent(content)).catch(error => {
    console.error('Site content unavailable:', error.message);
  });

  function showToast(msg, duration = 2800) {
    toastMsg.textContent = msg;
    toast.classList.add('show');
    setTimeout(() => {
      toast.classList.remove('show');
    }, duration);
  }

  const paymentNotice = sessionStorage.getItem('womanlab_payment_notice');
  if (paymentNotice) {
    sessionStorage.removeItem('womanlab_payment_notice');
    const [status, orderCode] = paymentNotice.split(':');
    if (/^ORD-[0-9]{8}-[A-F0-9]{8}$/.test(orderCode || '')) {
      if (status === 'paid') {
        showToast(`¡Pago confirmado! Tu compra ${orderCode} fue aprobada.`, 6000);
      } else if (status === 'review') {
        showToast(`Pago recibido. Estamos revisando el pedido ${orderCode}.`, 6000);
      }
    }
  }

  function updateCartUI() {
    const totalCount = cart.reduce((acc, item) => acc + item.qty, 0);
    cartCountBadge.textContent = totalCount;

    if (cart.length === 0) {
      cartItemsList.innerHTML = `
        <div style="text-align: center; color: var(--text-muted); margin-top: 3rem;">
          <i class="fa-solid fa-basket-shopping" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.4;"></i>
          <p>Tu carrito está vacío.</p>
          <p style="font-size: 0.85rem;">Agrega membresías, turnos o productos para continuar.</p>
        </div>
      `;
      cartSubtotal.textContent = '$0';
      cartTotal.textContent = '$0';
      modalPayAmount.textContent = '$0';
      return;
    }

    let subtotal = 0;
    cartItemsList.innerHTML = cart.map(item => {
      const itemSubtotal = item.price * item.qty;
      subtotal += itemSubtotal;
      return `
        <div class="cart-item">
          <img src="${escapeHtml(item.img || 'assets/images/hero_gym.png')}" alt="${escapeHtml(item.name)}" class="cart-item-img">
          <div class="cart-item-info">
            <div class="cart-item-title">${escapeHtml(item.name)}</div>
            <div class="cart-item-price">${formatCurrency(item.price)}</div>
            <div class="cart-item-qty">
              <button class="btn-qty btn-minus" data-id="${escapeHtml(item.id)}">-</button>
              <span style="font-weight: 700; font-size: 0.85rem;">${item.qty}</span>
              <button class="btn-qty btn-plus" data-id="${escapeHtml(item.id)}">+</button>
            </div>
          </div>
          <button class="btn-remove-item" data-id="${escapeHtml(item.id)}">
            <i class="fa-solid fa-trash-can"></i>
          </button>
        </div>
      `;
    }).join('');

    cartSubtotal.textContent = formatCurrency(subtotal);
    cartTotal.textContent = formatCurrency(subtotal);
    modalPayAmount.textContent = formatCurrency(subtotal);
  }

  function addToCart(id, name, price, img) {
    const product = catalogById.get(id);
    if (!product) {
      showToast('Este artículo no está disponible en este momento');
      return;
    }
    const existing = cart.find(item => item.id === id);
    if (existing) {
      existing.qty += 1;
    } else {
      cart.push({ id, name: product.nombre, price: product.precio, img, qty: 1 });
    }
    updateCartUI();
    showToast(`"${name}" agregado al carrito`);
  }

  function openCart() {
    cartDrawer.classList.add('open');
    cartOverlay.classList.add('open');
  }

  function closeCart() {
    cartDrawer.classList.remove('open');
    cartOverlay.classList.remove('open');
  }

  cartToggleBtn.addEventListener('click', openCart);
  btnCloseCart.addEventListener('click', closeCart);
  cartOverlay.addEventListener('click', closeCart);

  cartItemsList.addEventListener('click', (e) => {
    const btnMinus = e.target.closest('.btn-minus');
    const btnPlus = e.target.closest('.btn-plus');
    const btnRemove = e.target.closest('.btn-remove-item');

    if (btnMinus) {
      const id = btnMinus.dataset.id;
      const item = cart.find(i => i.id === id);
      if (item) {
        item.qty -= 1;
        if (item.qty <= 0) {
          cart = cart.filter(i => i.id !== id);
        }
      }
      updateCartUI();
    } else if (btnPlus) {
      const id = btnPlus.dataset.id;
      const item = cart.find(i => i.id === id);
      if (item?.qty >= 10) {
        showToast('Puedes agregar hasta 10 unidades por producto');
        return;
      }
      if (item) item.qty += 1;
      updateCartUI();
    } else if (btnRemove) {
      const id = btnRemove.dataset.id;
      cart = cart.filter(i => i.id !== id);
      updateCartUI();
    }
  });

  document.querySelectorAll('.btn-add-plan').forEach(btn => {
    btn.addEventListener('click', () => {
      cart = cart.filter(item => !item.id.startsWith('plan-membership-'));
      addToCart(btn.dataset.id, btn.dataset.name, Number(btn.dataset.price), 'assets/images/hero_gym.png');
      openCart();
    });
  });

  document.querySelectorAll('.btn-add-service').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = btn.dataset.id;
      const name = btn.dataset.name;
      const price = Number(btn.dataset.price);
      const img = id === 'serv-nutricion' ? 'assets/images/nutrition.png' : 'assets/images/kinesiology.png';

      addToCart(id, name, price, img);
      openCart();
    });
  });

  document.querySelectorAll('.btn-add-cart').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = btn.dataset.id;
      const name = btn.dataset.name;
      const price = Number(btn.dataset.price);
      const img = btn.dataset.img;

      addToCart(id, name, price, img);
      openCart();
    });
  });

  document.querySelectorAll('.cycle-btn').forEach(button => {
    button.addEventListener('click', () => {
      filterMembershipCards(button.dataset.cycle);
    });
  });

  function filterMembershipCards(cycle) {
    currentMembershipFilter = cycle === 'all' || Object.prototype.hasOwnProperty.call(membershipCycles, cycle)
      ? cycle
      : 'all';
    const track = document.getElementById('carouselTrack');
    if (!track) return;

    document.querySelectorAll('.cycle-btn').forEach(button => {
      const isSelected = button.dataset.cycle === currentMembershipFilter;
      button.classList.toggle('active', isSelected);
      button.setAttribute('aria-pressed', String(isSelected));
    });

    track.querySelectorAll('.pricing-card').forEach(card => {
      card.hidden = currentMembershipFilter !== 'all'
        && (card.dataset.cycle || 'monthly') !== currentMembershipFilter;
    });
    track.scrollLeft = 0;
    setupMembershipCarousel();
  }

  const filterBtns = document.querySelectorAll('.filter-btn');
  const productCards = document.querySelectorAll('.product-card');

  filterBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      filterBtns.forEach(b => b.classList.remove('active'));
      btn.classList.add('active');

      const cat = btn.dataset.category;
      document.querySelectorAll('.product-card').forEach(card => {
        if (cat === 'all' || card.dataset.category === cat) {
          card.style.display = 'flex';
        } else {
          card.style.display = 'none';
        }
      });
    });
  });

  async function authRequest(action, body, includeCsrf = false) {
    const headers = { 'Content-Type': 'application/json' };
    if (includeCsrf) headers['X-CSRF-Token'] = currentCsrfToken;
    try {
      const response = await fetch(`${storefrontBasePath}/api/auth.php?action=${action}`, {
        method: 'POST',
        headers,
        body: JSON.stringify(body || {})
      });
      const result = await response.json();
      return { ok: response.ok, status: response.status, result };
    } catch (error) {
      console.error('Auth request failed:', error);
      throw new Error('No fue posible conectar con el servicio. Inténtalo nuevamente.');
    }
  }

  function renderAccountView() {
    if (currentUser) {
      accountGuestView.style.display = 'none';
      accountLoggedInView.style.display = 'block';
      accountUserName.textContent = currentUser.nombre || currentUser.email;
      profileForm.elements.telefono.value = currentUser.telefono || '';
      profileForm.elements.direccion.value = currentUser.direccion || '';
    } else {
      accountGuestView.style.display = 'block';
      accountLoggedInView.style.display = 'none';
      showLoginTab();
    }
  }

  async function refreshSession() {
    const { ok, result } = await authRequest('me');
    currentUser = ok ? result.user || null : null;
    currentCsrfToken = ok ? result.csrf_token || '' : '';
    renderAccountView();
    return currentUser;
  }

  function showLoginTab() {
    loginForm.style.display = 'block';
    registerForm.style.display = 'none';
    forgotPasswordForm.style.display = 'none';
    tabLoginBtn.className = 'btn btn-primary';
    tabRegisterBtn.className = 'btn btn-secondary';
  }

  function showRegisterTab() {
    loginForm.style.display = 'none';
    registerForm.style.display = 'block';
    forgotPasswordForm.style.display = 'none';
    tabLoginBtn.className = 'btn btn-secondary';
    tabRegisterBtn.className = 'btn btn-primary';
  }

  tabLoginBtn.addEventListener('click', showLoginTab);
  tabRegisterBtn.addEventListener('click', showRegisterTab);
  document.getElementById('btnForgotPassword').addEventListener('click', () => {
    loginForm.style.display = 'none';
    registerForm.style.display = 'none';
    forgotPasswordForm.style.display = 'block';
    forgotPasswordForm.elements.email.value = loginForm.elements.email.value;
    forgotPasswordForm.elements.email.focus();
  });
  document.getElementById('btnBackToLogin').addEventListener('click', showLoginTab);

  function showAuthFeedback(title, message, redirect = false) {
    authFeedbackTitle.textContent = title;
    authFeedbackMessage.textContent = message;
    redirectAfterFeedback = redirect;
    authFeedback.showModal();
  }

  document.getElementById('authFeedbackAccept').addEventListener('click', () => {
    authFeedback.close();
    if (redirectAfterFeedback) location.assign(`${storefrontBasePath}/`);
  });
  authFeedback.addEventListener('cancel', event => {
    if (redirectAfterFeedback) event.preventDefault();
  });

  function authError(result, fallback) {
    const messages = {
      invalid_credentials_or_unverified_email: 'Credenciales incorrectas o correo aún no verificado.',
      invalid_registration: 'Revisa tus datos y utiliza una contraseña de al menos 12 caracteres.',
      registration_failed: 'No pudimos crear tu cuenta. Es posible que el correo ya esté registrado.',
      registration_unavailable: 'El servicio de registro no está disponible. Inténtalo más tarde.',
      invalid_or_expired_token: 'El enlace no es válido o ha vencido. Solicita uno nuevo.',
      invalid_reset_request: 'Revisa el enlace y la contraseña (mínimo 12 caracteres).',
      invalid_email: 'Ingresa un correo válido.',
      service_unavailable: 'El servicio no está disponible. Inténtalo más tarde.',
      too_many_attempts: 'Demasiados intentos. Espera 15 minutos e inténtalo nuevamente.'
    };
    return messages[result.error] || fallback;
  }

  accountToggleBtn.addEventListener('click', async () => {
    accountModal.classList.add('open');
    try {
      await refreshSession();
    } catch (error) {
      showAuthFeedback('No se pudo consultar la cuenta', error.message);
    }
  });

  btnCloseAccountModal.addEventListener('click', () => {
    accountModal.classList.remove('open');
  });

  loginForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    btnLogin.disabled = true;
    loginMessage.textContent = 'Ingresando…';
    try {
      const formData = new FormData(loginForm);
      const { ok, result } = await authRequest('login', {
        email: formData.get('email'),
        password: formData.get('password')
      });
      if (!ok) throw new Error(authError(result, 'No se pudo iniciar sesión.'));
      currentUser = result.user;
      currentCsrfToken = result.csrf_token || '';
      loginMessage.textContent = '';
      loginForm.reset();
      renderAccountView();
      accountModal.classList.remove('open');
      closeCart();
      const homeUrl = new URL(window.location.href);
      homeUrl.searchParams.delete('abrir_cuenta');
      homeUrl.hash = '';
      window.history.replaceState(window.history.state, '', homeUrl);
      window.scrollTo({ top: 0, behavior: 'smooth' });
      showToast('Sesión iniciada correctamente');
    } catch (error) {
      loginMessage.textContent = '';
      showAuthFeedback('No se pudo iniciar sesión', error.message || 'Error de conexión.');
    } finally {
      btnLogin.disabled = false;
    }
  });

  registerForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    btnRegister.disabled = true;
    registerMessage.textContent = 'Creando cuenta…';
    try {
      const formData = new FormData(registerForm);
      const { ok, result } = await authRequest('register', {
        nombre: formData.get('nombre'),
        telefono: formData.get('telefono'),
        direccion: formData.get('direccion'),
        email: formData.get('email'),
        password: formData.get('password')
      });
      if (!ok) throw new Error(authError(result, 'No se pudo crear la cuenta.'));
      registerMessage.textContent = '';
      registerForm.reset();
      showAuthFeedback('Registro exitoso', result.message, true);
    } catch (error) {
      registerMessage.textContent = '';
      showAuthFeedback('No se pudo crear la cuenta', error.message || 'Error de conexión.');
    } finally {
      btnRegister.disabled = false;
    }
  });

  forgotPasswordForm.addEventListener('submit', async event => {
    event.preventDefault();
    const button = forgotPasswordForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
      const { ok, result } = await authRequest('forgot_password', { email: forgotPasswordForm.elements.email.value });
      if (!ok) throw new Error(authError(result, 'No se pudo procesar la solicitud.'));
      showLoginTab();
      showAuthFeedback('Recuperar contraseña', result.message);
    } catch (error) {
      showAuthFeedback('No se pudo procesar la solicitud', error.message || 'Error de conexión.');
    } finally {
      button.disabled = false;
    }
  });

  if (initialResetToken !== null) resetPasswordDialog.showModal();
  document.getElementById('btnCancelReset').addEventListener('click', () => resetPasswordDialog.close());
  resetPasswordForm.addEventListener('submit', async event => {
    event.preventDefault();
    const button = resetPasswordForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
      const { ok, result } = await authRequest('reset_password', {
        token: initialResetToken,
        password: resetPasswordForm.elements.password.value
      });
      if (!ok) throw new Error(authError(result, 'No se pudo cambiar la contraseña.'));
      resetPasswordDialog.close();
      resetPasswordForm.reset();
      currentUser = null;
      currentCsrfToken = '';
      renderAccountView();
      showAuthFeedback('Contraseña actualizada', result.message);
    } catch (error) {
      showAuthFeedback('No se pudo cambiar la contraseña', error.message || 'Error de conexión.');
    } finally {
      button.disabled = false;
    }
  });

  profileForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    btnSaveProfile.disabled = true;
    profileMessage.textContent = 'Guardando datos…';
    try {
      const formData = new FormData(profileForm);
      const { ok, result } = await authRequest('profile', {
        telefono: formData.get('telefono'),
        direccion: formData.get('direccion')
      }, true);
      if (!ok) throw new Error(result.message || result.error || 'No se pudieron guardar tus datos.');
      currentUser = result.user;
      renderAccountView();
      profileMessage.textContent = 'Datos guardados.';
    } catch (error) {
      profileMessage.textContent = error.message;
    } finally {
      btnSaveProfile.disabled = false;
    }
  });

  btnLogout.addEventListener('click', async () => {
    btnLogout.disabled = true;
    try {
      const { ok } = await authRequest('logout', {}, true);
      if (!ok) throw new Error('No se pudo cerrar la sesión. Inténtalo nuevamente.');
      currentUser = null;
      currentCsrfToken = '';
      renderAccountView();
      showToast('Sesión cerrada');
    } catch (error) {
      showAuthFeedback('No se pudo cerrar la sesión', error.message || 'Error de conexión.');
    } finally {
      btnLogout.disabled = false;
    }
  });

  refreshSession().catch(error => console.error('Session check failed:', error.message));
  if (new URLSearchParams(window.location.search).get('abrir_cuenta') === '1') {
    accountModal.classList.add('open');
  }

  btnProceedToCheckout.addEventListener('click', async () => {
    if (cart.length === 0) {
      showToast('Tu carrito está vacío');
      return;
    }

    btnProceedToCheckout.disabled = true;
    try {
      await refreshSession();
    } catch (error) {
      showToast('No se pudo verificar tu sesión. Inténtalo nuevamente.');
      console.error('Session verification failed:', error.message);
      return;
    } finally {
      btnProceedToCheckout.disabled = false;
    }

    if (!currentUser || currentUser.rol !== 'cliente') {
      closeCart();
      accountModal.classList.add('open');
      showLoginTab();
      showToast(currentUser ? 'La compra requiere una cuenta de cliente' : 'Inicia sesión para continuar con la compra');
      return;
    }
    if (!currentUser.telefono || !currentUser.direccion) {
      closeCart();
      accountModal.classList.add('open');
      profileMessage.textContent = 'Completa tu teléfono y dirección para continuar.';
      return;
    }

    closeCart();
    checkoutItemsList.replaceChildren();
    cart.forEach(item => {
      const row = document.createElement('div');
      row.className = 'summary-row';

      const description = document.createElement('span');
      description.textContent = `${item.qty} x ${item.name}`;

      const amount = document.createElement('span');
      amount.textContent = formatCurrency(item.price * item.qty);

      row.append(description, amount);
      checkoutItemsList.append(row);
    });
    checkoutModal.classList.add('open');
  });

  btnCloseCheckoutModal.addEventListener('click', () => {
    checkoutModal.classList.remove('open');
  });

  paymentForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!currentUser || currentUser.rol !== 'cliente') {
      paymentMessage.textContent = currentUser
        ? 'La compra requiere una cuenta de cliente.'
        : 'Inicia sesión para continuar con la compra.';
      checkoutModal.classList.remove('open');
      accountModal.classList.add('open');
      showLoginTab();
      return;
    }
    if (cart.length === 0) {
      paymentMessage.textContent = 'Tu carrito está vacío.';
      return;
    }

    await catalogReady;
    const payload = {
      items: cart.map(item => ({ id: item.id, cantidad: item.qty }))
    };

    btnStartPayment.disabled = true;
    paymentMessage.textContent = 'Conectando con Mercado Pago…';

    try {
      const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify({
        usuarioId: currentUser.id,
        telefono: currentUser.telefono,
        direccion: currentUser.direccion,
        items: payload.items
      })));
      const payloadHash = Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
      const stored = JSON.parse(sessionStorage.getItem('womanlab_checkout_attempt') || 'null');
      const attempt = stored && stored.payloadHash === payloadHash ? stored : { payloadHash, id: crypto.randomUUID() };
      sessionStorage.setItem('womanlab_checkout_attempt', JSON.stringify(attempt));
      payload.checkout_attempt_id = attempt.id;
      const response = await fetch(`${storefrontBasePath}/api/checkout.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const result = await response.json();

      if (!response.ok || !result.payment_url) {
        const orderInfo = result.codigo_orden ? ` Pedido: ${result.codigo_orden}.` : '';
        const paymentError = result.error === 'origin_not_allowed'
          ? 'No pudimos validar el origen seguro de la compra. Recarga la tienda e inténtalo nuevamente.'
          : (result.message || result.error || 'No se pudo iniciar el pago.');
        throw new Error(paymentError + orderInfo);
      }

      const paymentUrl = new URL(result.payment_url);
      if (paymentUrl.protocol !== 'https:') {
        throw new Error('El proveedor devolvió un enlace de pago no seguro.');
      }

      window.location.assign(paymentUrl.toString());
    } catch (error) {
      paymentMessage.textContent = error.message || 'No se pudo conectar con el proveedor. Contacta a Woman Lab.';
      btnStartPayment.disabled = false;
    }
  });

  function setupMembershipCarousel() {
    const carousel = document.getElementById('pricingCarousel');
    const track = document.getElementById('carouselTrack');
    const prev = document.getElementById('prevSlideBtn');
    const next = document.getElementById('nextSlideBtn');
    const dotsContainer = document.getElementById('carouselDots');
    if (!carousel || !track || !prev || !next || !dotsContainer) return;

    const slides = () => [...track.querySelectorAll('.pricing-card:not([hidden])')];
    let activeIndex = 0;

    const updateDots = () => {
      const cards = slides();
      dotsContainer.replaceChildren();
      prev.disabled = cards.length < 2;
      next.disabled = cards.length < 2;
      cards.forEach((_, index) => {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.className = `carousel-dot${index === activeIndex ? ' active' : ''}`;
        dot.dataset.slide = String(index);
        dot.setAttribute('aria-label', `Mostrar plan ${index + 1}`);
        dot.setAttribute('aria-current', index === activeIndex ? 'true' : 'false');
        dot.addEventListener('click', () => goTo(index));
        dotsContainer.append(dot);
      });
    };

    const goTo = index => {
      const cards = slides();
      if (!cards.length) return;
      activeIndex = (index + cards.length) % cards.length;
      cards[activeIndex].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'start' });
      updateDots();
    };

    prev.onclick = () => goTo(activeIndex - 1);
    next.onclick = () => goTo(activeIndex + 1);

    track.onscroll = () => {
      const cards = slides();
      if (!cards.length) return;
      const left = track.scrollLeft;
      let nearest = 0;
      let distance = Infinity;
      cards.forEach((card, index) => {
        const cardDistance = Math.abs(card.offsetLeft - track.offsetLeft - left);
        if (cardDistance < distance) {
          distance = cardDistance;
          nearest = index;
        }
      });
      if (nearest !== activeIndex) {
        activeIndex = nearest;
        updateDots();
      }
    };

    updateDots();
  }

  filterMembershipCards(currentMembershipFilter);
});
