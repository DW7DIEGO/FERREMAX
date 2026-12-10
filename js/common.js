// common.js - Contains common JavaScript functionality

// Load header and footer components
document.addEventListener('DOMContentLoaded', function() {
    loadHeader();
    loadFooter();
    handleMobileMenu();
});

// Load header content
function loadHeader() {
    const header = document.getElementById('header');
    if (!header) return;

    const storefront = document.body.classList.contains('storefront');
    header.innerHTML = `
        <div class="header-container container">
            <a href="home.html" class="logo">
                ${storefront ? shopWordmark() : '<img class="brand-logo" src="../img/LOGO.jpeg" alt="FerreMax">'}

            </a>
            
            <button class="mobile-menu-btn" id="mobile-menu-btn">
                <i class="fas fa-bars"></i>
            </button>
            
            <nav>
                <ul class="nav-menu" id="nav-menu">
                    <li><a href="home.html" class="nav-link">Inicio</a></li>
                    <li><a href="products.html" class="nav-link">Catálogo</a></li>
                    ${storefront ? '<li><a class="nav-link sale-link" href="products.html?promo=true">Ofertas</a></li>' : ''}
                </ul>
            </nav>
            
            <div class="header-actions">
                <a href="#" class="header-icon" id="search-icon" aria-expanded="false" aria-controls="search-overlay" aria-label="Buscar en el catálogo">
                    <i class="fas fa-search"></i>${storefront ? '<span>Buscar herramientas</span>' : ''}
                </a>
                <div class="account-menu" id="account-menu"></div>
                <a href="cart.html" class="header-icon" id="cart-icon" aria-label="Abrir carrito">
                    <i class="fas fa-shopping-cart"></i>
                    <span class="badge">0</span>
                </a>
            </div>
        </div>
        
        <div class="search-overlay" id="search-overlay" style="display: none;">
            <div class="container">
                <div class="search-container">
                    <input type="search" aria-label="Buscar productos en el cat?logo" placeholder="?Qu? necesitas para tu proyecto?" class="search-input">
                    <button class="search-close" id="search-close" type="button" aria-label="Cerrar b?squeda">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
        </div>
    `;

    // Update cart badge with items count from localStorage
    updateCartBadge();

    const user = getCurrentUser();
    if (user && user.isAdmin) {
        const li = document.createElement('li');
        li.innerHTML = '<a href="admin.html" class="nav-link">Administración</a>';
        document.getElementById('nav-menu').appendChild(li);
    }

    // Set active nav link based on current page
    setActiveNavLink();

    // Avisar a otros scripts (auth.js) que el header ya existe
    document.dispatchEvent(new CustomEvent('ferremax:header-ready'));

    // Add event listeners for search functionality
    const searchIcon = document.getElementById('search-icon');
    const searchOverlay = document.getElementById('search-overlay');
    const searchClose = document.getElementById('search-close');

    if (searchIcon && searchOverlay && searchClose) {
        searchIcon.addEventListener('click', function(e) {
            e.preventDefault();
            searchOverlay.style.display = 'block';
            searchIcon.setAttribute('aria-expanded', 'true');
            document.querySelector('.search-input').focus();
        });

        searchClose.addEventListener('click', function() {
            searchOverlay.style.display = 'none';
            searchIcon.setAttribute('aria-expanded', 'false');
            searchIcon.focus();
        });

        const searchInput = document.querySelector('.search-input');
        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && this.value.trim()) {
                window.location.href = 'products.html?search=' + encodeURIComponent(this.value.trim());
            }
            if (e.key === 'Escape') searchClose.click();
        });
    }
}

function shopWordmark() {
    return '<span class="shop-symbol" aria-hidden="true"></span><span class="shop-name">FERRE<span>MAX</span></span>';
}

let accountMenuController;

function renderAccountMenu(user) {
    const account = document.getElementById('account-menu');
    if (!account) return;
    accountMenuController?.abort();
    accountMenuController = new AbortController();
    const options = { signal: accountMenuController.signal };
    const name = String(user?.name || 'Mi cuenta').trim() || 'Mi cuenta';
    const firstName = name.split(/\s+/)[0];
    const initials = name.split(/\s+/).slice(0, 2).map(part => Array.from(part)[0]).join('').toUpperCase();
    const avatar = user ? escapeHtml(initials) : '<i class="fas fa-user" aria-hidden="true"></i>';

    account.innerHTML = `
        <button type="button" class="account-trigger" id="user-icon" aria-expanded="false" aria-controls="account-panel" aria-label="${user ? 'Abrir opciones de mi cuenta' : 'Abrir opciones para iniciar sesión'}">
            <span class="account-avatar" aria-hidden="true">${avatar}</span>
            <span class="account-label"><small>${user ? 'Hola, ' + escapeHtml(firstName) : 'Hola, ingresa'}</small><strong>Mi cuenta</strong></span>
            <span class="account-chevron" aria-hidden="true"></span>
        </button>
        <section class="account-panel" id="account-panel" aria-labelledby="account-title" hidden>
            <div class="account-heading">
                <span class="account-avatar account-avatar-large" aria-hidden="true">${avatar}</span>
                <div><h2 id="account-title">${user ? escapeHtml(name) : 'Bienvenido a FerreMax'}</h2>
                <p>${user ? escapeHtml(user.email || '') : 'Todo para tus próximos proyectos.'}</p>
                ${user ? `<span class="account-role">${user.isAdmin ? 'Administrador' : 'Cliente FerreMax'}</span>` : ''}</div>
            </div>
            ${user ? `
                <nav class="account-links" aria-label="Opciones de mi cuenta">
                    <a href="profile.html"><i class="fas fa-user" aria-hidden="true"></i><span>Mi perfil<small>Datos de cuenta y contraseña</small></span><span aria-hidden="true">›</span></a>
                    <a href="my-orders.html"><i class="fas fa-shopping-bag" aria-hidden="true"></i><span>Mis pedidos<small>Consulta tus compras y su estado</small></span><span aria-hidden="true">›</span></a>
                    <a href="cart.html"><i class="fas fa-shopping-cart" aria-hidden="true"></i><span>Mi carrito<small>Continúa con tu compra</small></span><span aria-hidden="true">›</span></a>
                    ${user.isAdmin ? '<a href="admin.html"><i class="fas fa-tachometer-alt" aria-hidden="true"></i><span>Administración<small>Gestiona tu ferretería</small></span><span aria-hidden="true">›</span></a>' : ''}
                </nav>
                <div class="account-bottom"><button type="button" class="account-logout" id="account-logout"><i class="fas fa-sign-out-alt" aria-hidden="true"></i> Cerrar sesión</button></div>
            ` : `
                <div class="account-welcome"><p>Entra a tu cuenta para consultar tus pedidos y guardar tu carrito.</p>
                    <a class="account-primary" href="login.html">Iniciar sesión <span aria-hidden="true">→</span></a>
                    <a class="account-secondary" href="login.html#register">Crear una cuenta</a>
                </div>
                <div class="account-bottom account-note"><i class="fas fa-shopping-bag" aria-hidden="true"></i> Tus compras, en un solo lugar.</div>
            `}
        </section>`;

    const trigger = account.querySelector('.account-trigger');
    const panel = account.querySelector('.account-panel');
    const setOpen = open => {
        panel.hidden = !open;
        trigger.setAttribute('aria-expanded', String(open));
    };
    trigger.addEventListener('click', () => setOpen(panel.hidden), options);
    document.addEventListener('click', event => {
        if (!account.contains(event.target)) setOpen(false);
    }, options);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !panel.hidden) {
            setOpen(false);
            trigger.focus();
        }
    }, options);
    document.addEventListener('focusin', event => {
        if (!account.contains(event.target)) setOpen(false);
    }, options);
    account.querySelector('#account-logout')?.addEventListener('click', async event => {
        event.currentTarget.disabled = true;
        event.currentTarget.textContent = 'Cerrando sesión…';
        await logout();
    }, options);
}

// Load footer content
function loadFooter() {
    const footer = document.getElementById('footer');
    if (!footer) return;

    if (document.body.classList.contains('storefront')) {
        footer.innerHTML = `<div class="shop-foot"><a href="home.html" class="logo">${shopWordmark()}</a><nav aria-label="Pie de página"><a href="products.html">Catálogo</a><a href="products.html?promo=true">Ofertas</a><a href="cart.html">Carrito</a></nav><small>FerreMax · Ferretería en línea</small></div>`;
        return;
    }
    footer.innerHTML = `
        <div class="container">
            <div class="footer-content">
                <div class="footer-column">
                    <h3>FerreMax</h3>
                    <ul>
                        <li><a href="#">Sobre Nosotros</a></li>
                        <li><a href="#">Nuestras Tiendas</a></li>
                        <li><a href="#">Blog</a></li>
                        <li><a href="#">Trabaja con Nosotros</a></li>
                    </ul>
                </div>
                
                <div class="footer-column">
                    <h3>Ayuda</h3>
                    <ul>
                        <li><a href="#">Preguntas Frecuentes</a></li>
                        <li><a href="#">Envíos y Entregas</a></li>
                        <li><a href="#">Devoluciones</a></li>
                        <li><a href="#">Garantías</a></li>
                    </ul>
                </div>
                
                <div class="footer-column">
                    <h3>Categorías</h3>
                    <ul>
                        <li><a href="products.html?category=herramientas">Herramientas</a></li>
                        <li><a href="products.html?category=electricidad">Electricidad</a></li>
                        <li><a href="products.html?category=plomeria">Plomería</a></li>
                        <li><a href="products.html?category=jardin">Jardín</a></li>
                    </ul>
                </div>
                
                <div class="footer-subscribe">
                    <h3>Recibe Nuestras Ofertas</h3>
                    <p>Suscríbete para recibir ofertas exclusivas y novedades.</p>
                    <div class="subscribe-form">
                        <input type="email" placeholder="Tu correo electrónico">
                        <button class="btn btn-primary">Suscribirse</button>
                    </div>
                </div>
            </div>
            
            <div class="footer-bottom">
                <p>&copy; 2025 FerreMax. Todos los derechos reservados.</p>
                
                <div class="social-links">
                    <a href="#"><i class="fab fa-facebook-f"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                    <a href="#"><i class="fab fa-twitter"></i></a>
                    <a href="#"><i class="fab fa-youtube"></i></a>
                </div>
            </div>
        </div>
    `;
}

// Handle mobile menu toggle
function handleMobileMenu() {
    const mobileMenuBtn = document.getElementById('mobile-menu-btn');
    const navMenu = document.getElementById('nav-menu');

    if (mobileMenuBtn && navMenu) {
        mobileMenuBtn.addEventListener('click', function() {
            navMenu.classList.toggle('active');
            
            // Toggle icon between bars and times
            const icon = mobileMenuBtn.querySelector('i');
            if (icon.classList.contains('fa-bars')) {
                icon.classList.remove('fa-bars');
                icon.classList.add('fa-times');
            } else {
                icon.classList.remove('fa-times');
                icon.classList.add('fa-bars');
            }
        });
    }
}

// Set active navigation link based on current page
function setActiveNavLink() {
    const currentPage = window.location.pathname.split('/').pop();
    const navLinks = document.querySelectorAll('.nav-link');
    
    navLinks.forEach(link => {
        const linkPage = link.getAttribute('href');
        if (linkPage === currentPage) {
            link.classList.add('active');
        } else if ((currentPage === '' || currentPage === 'index.html') && linkPage === 'home.html') {
            link.classList.add('active');
        }
    });
}

// Update cart badge with current number of items
function updateCartBadge() {
    const badge = document.querySelector('#cart-icon .badge');
    if (!badge) return;
    
    const cart = readStoredList('cart');
    const itemCount = cart.reduce((total, item) => total + item.quantity, 0);
    
    badge.textContent = itemCount;
}

// Formato de precio en pesos colombianos (COP): $ 199.000 (sin decimales)
const COP_FORMATTER = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 });
function formatPrice(price) {
    return COP_FORMATTER.format(Number(price) || 0);
}

// Get URL parameters
function getUrlParams() {
    const params = {};
    new URLSearchParams(window.location.search).forEach((value, key) => { params[key] = value; });
    return params;
}

// Las páginas viven en html/, pero las imágenes (y sus rutas guardadas en la BD) son "img/...".
// imgUrl() las convierte a una ruta válida desde html/. Si ya es absoluta o externa, no la toca.
function imgUrl(path) {
    if (!path) return '';
    return /^(https?:|data:|\/|\.\.\/)/.test(path) ? path : '../' + path;
}

// Escapa texto antes de insertarlo con innerHTML (evita inyeccion de HTML/JS desde datos del catalogo)
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, ch => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]
    ));
}

// Tolera datos locales da?ados y descarta cantidades inv?lidas.
function readStoredList(key) {
    try {
        const value = JSON.parse(localStorage.getItem(preferenceKey(key)) || '[]');
        if (!Array.isArray(value)) return [];
        if (key === 'cart') return value.filter(item => item &&
            Number.isSafeInteger(item.id) && item.id > 0 &&
            Number.isSafeInteger(item.quantity) && item.quantity > 0 && item.quantity <= 1000 &&
            Number.isFinite(item.price) && item.price >= 0);
        return value.filter(id => Number.isSafeInteger(id) && id > 0);
    } catch (e) { return []; }
}

document.addEventListener('DOMContentLoaded', async () => {
    try {
        const {categories} = await apiRequest('/categories');
        document.querySelectorAll('.category-item[data-category], a[href*="category="]').forEach(link => {
            const category = link.dataset.category || new URL(link.href, location.href).searchParams.get('category');
            if (category && category !== 'all' && !categories.includes(category)) {
                const card = link.closest('.category-card'); (card || link.closest('li') || link).remove();
            }
        });
        const sidebar = document.querySelector('.category-item[data-category="all"]')?.closest('ul');
        if (sidebar) sidebar.innerHTML = '<li><a class="category-item" href="products.html" data-category="all">Todos los productos</a></li>' + categories.map(c => `<li><a class="category-item" data-category="${escapeHtml(c)}" href="products.html?category=${encodeURIComponent(c)}">${escapeHtml(c)}</a></li>`).join('');
        const title = [...document.querySelectorAll('.footer-column h3')].find(h => h.textContent.startsWith('Categor'));
        if (title) title.nextElementSibling.innerHTML = categories.map(c => `<li><a href="products.html?category=${encodeURIComponent(c)}">${escapeHtml(c)}</a></li>`).join('');
    } catch (error) { /* El catalogo de respaldo permanece disponible sin API. */ }
});

function preferenceKey(key) {
    const user = getCurrentUser();
    return user ? 'ferremax_' + user.id + '_' + key : key;
}
let preferenceSave = Promise.resolve();
function writeStoredList(key, value) {
    localStorage.setItem(preferenceKey(key), JSON.stringify(value));
    if (getSession()) preferenceSave = preferenceSave.catch(() => {}).then(() => api.savePreferences({cart: readStoredList('cart'), wishlist: readStoredList('wishlist')}));
    preferenceSave.catch(() => {
        let note = document.getElementById('preferences-error');
        if (!note) { note = document.createElement('p'); note.id = 'preferences-error'; note.setAttribute('role', 'status'); document.body.append(note); }
        note.textContent = 'Cambios guardados en este navegador. No se pudieron sincronizar con tu cuenta; comprueba la conexion.';
    });
    return preferenceSave;
}
async function syncAccountPreferences(mergeGuest = false) {
    if (!getSession()) return;
    try {
        let {preferences} = await api.preferences();
        if (mergeGuest) {
            preferences = preferences || {cart: readStoredList('cart'), wishlist: readStoredList('wishlist')};
            let guestCart = [], guestWishlist = [];
            try { guestCart = JSON.parse(localStorage.getItem('cart') || '[]'); guestWishlist = JSON.parse(localStorage.getItem('wishlist') || '[]'); } catch (error) {}
            if (Array.isArray(guestCart)) for (const item of guestCart) {
                if (!item || !Number.isSafeInteger(item.id) || !Number.isSafeInteger(item.quantity) || item.quantity < 1) continue;
                const existing = preferences.cart.find(p => p.id === item.id);
                if (existing) existing.quantity = Math.min(1000, existing.quantity + item.quantity);
                else preferences.cart.push({...item, quantity: Math.min(1000, item.quantity)});
            }
            if (Array.isArray(guestWishlist)) preferences.wishlist = [...new Set([...preferences.wishlist, ...guestWishlist.filter(id => Number.isSafeInteger(id) && id > 0)])];
        }
        if (preferences) {
            const {products} = await api.products();
            preferences.cart = (preferences.cart || []).flatMap(item => { const product = products.find(p => p.id === item.id); return product ? [{...product, quantity: item.quantity}] : []; });
            for (const key of ['cart','wishlist']) localStorage.setItem(preferenceKey(key), JSON.stringify(preferences[key] || []));
        } else {
            await api.savePreferences({cart: readStoredList('cart'), wishlist: readStoredList('wishlist')});
        }
        if (mergeGuest) {
            await api.savePreferences({cart: readStoredList('cart'), wishlist: readStoredList('wishlist')});
            localStorage.removeItem('cart'); localStorage.removeItem('wishlist');
        }
        updateCartBadge();
        if (typeof loadCartItems === 'function') loadCartItems();
        if (typeof initWishlist === 'function') {
            const button = document.getElementById('add-to-wishlist');
            const id = Number(new URLSearchParams(location.search).get('id'));
            if (button) updateWishlistButton(button, readStoredList('wishlist').includes(id));
        }
    } catch (error) { /* La copia local por cuenta sigue disponible. */ }
}
document.addEventListener('DOMContentLoaded', () => syncAccountPreferences());
