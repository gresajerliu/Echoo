/**
 * =====================================================================
 * ECHOO · assets/js/main.js — routing, buttons and forms
 * ---------------------------------------------------------------------
 * WHAT:  Draws the right page for the URL hash (#/explore, #/book/b-001,
 *        #/checkout/b-001, #/orders…), and handles every click and form.
 *        Anything that CHANGES data (log in, save a book, favorite, pay for
 *        a book, switch language…) is sent to the PHP backend with
 *        act('<action>', data); the server checks it, saves it in MySQL and
 *        answers with the new state, and the page re-draws from that.
 * WHY:   The server is the only place that decides. The browser only
 *        shows the state and does small comfort work (formatting the card
 *        number as you type, showing the delivery fee in the total).
 * COURSE: front-end side of the whole course: the actions it calls are
 *        listed in backend/routes.php (Java 11) and run through
 *        api/index.php (Java 8 login/CSRF, Java 9 validation, Java 10
 *        error handling); prefs.save sets the language/theme cookies
 *        (Java 7).
 * CONNECTS TO: api.js (apiPost / ApiError), store.js (state),
 *        views.js (page templates), i18n.js (t, money), motion.js,
 *        api/health.php (setup check).
 * =====================================================================
 */
import { emptyState, readInitialState, loadState, replaceState, activeUser } from './store.js?v=20261230';
import { apiGet, apiPost, ApiError, rememberCsrf } from './api.js?v=20261230';
import { enhance, cookieRain } from './motion.js?v=20261230';
import { t, setLanguage, readDictionary, getLang, money } from './i18n.js?v=20261230';
import { cookieBanner, megaMenu, appShell, homeView, exploreView, categoriesView, detailsView, checkoutView, orderView, ordersView, authView, accountTypeView, buyerDashboard, sellerDashboard, listingsView, addBookView, favoritesView, profileView, profileEditView, aboutView, howView, adminView, esc } from './views.js?v=20261230';

const state = emptyState();
let pendingImage = '';
let pendingImages = [];
let pendingProfileImage = '';
let removePendingImage = false;
let routeTimer;
let ready = false;
// Explore results from PHP (books.search), keyed by the query string.
// Emptied after every change (act) so new/edited books show up.
const searchCache = new Map();

const app = document.querySelector('#app');
const toastRegion = document.querySelector('#toast-region');

function parsedRoute() {
  const raw = location.hash.replace(/^#/, '') || '/';
  const split = raw.split('?');
  return { path: split[0] || '/', params: new URLSearchParams(split.slice(1).join('?')) };
}

function toast(message, icon = 'bi-check2-circle') {
  const item = document.createElement('div');
  item.className = 'echoo-toast';
  item.innerHTML = `<i class="bi ${icon}"></i>${esc(message)}`;
  toastRegion.append(item);
  setTimeout(() => { item.style.opacity = '0'; item.style.transform = 'translateY(6px)'; setTimeout(() => item.remove(), 220); }, 2700);
}

function requireUser(destination = '#/login') {
  if (state.currentUserId) return true;
  location.hash = destination;
  toast(t('Log in to continue.'), 'bi-info-circle');
  return false;
}

/* ---------------------------------------------------------------------
 * Language + theme (saved in cookies by prefs.save — Java 7)
 * ------------------------------------------------------------------- */

/** light / dark set the attribute; "system" removes it so the CSS follows the OS. */
function applyTheme(theme) {
  const root = document.documentElement;
  if (theme === 'light' || theme === 'dark') root.dataset.theme = theme; else delete root.dataset.theme;
  const dark = theme === 'dark' || (theme !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#16100C' : '#F4ECDF');
}

function effectiveTheme() {
  const set = document.documentElement.dataset.theme;
  if (set === 'light' || set === 'dark') return set;
  return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

/* ---------------------------------------------------------------------
 * Cookie banner (Java 7 consent cookie "echoo_cookies").
 * Shown while state.cookies is null (not answered yet), or when the
 * visitor opens "Cookie settings" in the footer. It lives OUTSIDE #app, so
 * page redraws don't replay its entrance; render() refills its text so it
 * follows the language switch. Accepting rains cookies down the screen.
 * ------------------------------------------------------------------- */
let cookieSettingsOpen = false;

function syncCookieBanner() {
  let banner = document.querySelector('#cookie-banner');
  if (!ready || (state.cookies && !cookieSettingsOpen)) {
    if (banner && !banner.classList.contains('is-leaving')) banner.remove();
    return;
  }
  if (!banner) {
    banner = document.createElement('section');
    banner.id = 'cookie-banner';
    banner.className = 'cookie-banner';
    banner.setAttribute('role', 'dialog');
    banner.setAttribute('aria-labelledby', 'cookie-title');
    banner.addEventListener('click', onCookieBannerClick);
    document.body.append(banner);
  }
  banner.classList.remove('is-leaving');
  banner.innerHTML = cookieBanner(state.cookies);
}

function closeCookieBanner() {
  cookieSettingsOpen = false;
  const banner = document.querySelector('#cookie-banner');
  if (!banner) return;
  banner.classList.add('is-leaving');
  setTimeout(() => { if (banner.classList.contains('is-leaving')) banner.remove(); }, 320);
}

async function onCookieBannerClick(event) {
  const button = event.target.closest('button[data-action]');
  if (!button) return;
  if (button.dataset.action === 'cookies-close') { closeCookieBanner(); return; }
  const choice = button.dataset.action === 'cookies-accept' ? 'all' : 'essential';
  button.disabled = true;
  const result = await act('prefs.save', { cookies: choice }, { quiet: true });
  button.disabled = false;
  if (result.failed) return;
  closeCookieBanner();
  if (choice === 'all') cookieRain();
  toast(result.message || t('Cookies accepted. Enjoy!'), choice === 'all' ? 'bi-cookie' : 'bi-shield-check');
}

async function savePreferences(prefs) {
  const result = await act('prefs.save', prefs, { quiet: true });
  if (result.failed) return;
  const data = result.data || {};
  if (data.lang) setLanguage(data.lang, data.dictionary);
  if (data.theme) applyTheme(data.theme);
  render();
  if (prefs.lang) toast(result.message || t('Language switched to English.'), 'bi-translate');
}

/* ---------------------------------------------------------------------
 * act() — the bridge to the backend. Sends one action, puts the server's
 * new state into the page, shows the server's message as a toast, and
 * handles errors in one place:
 *   401 → you were logged out (timeout) → go to the login page
 *   422 → form problem → shown under the form fields
 *   402 → card declined (demo payment) → shown under the card number
 *   other → toast with the server's (safe) message
 * Returns the response, or { failed: true, error } on failure.
 * ------------------------------------------------------------------- */
async function act(action, data = {}, { quiet = false, form = null } = {}) {
  const submit = form?.querySelector('[type="submit"]');
  if (submit) submit.disabled = true;           // no double submits
  if (form) clearFieldErrors(form);
  try {
    const response = await apiPost(action, data);
    if (response.state) { replaceState(state, response.state); searchCache.clear(); }
    if (response.message && !quiet) toast(response.message);
    return response;
  } catch (error) {
    if (!(error instanceof ApiError)) { console.error(error); toast(t('Something went wrong in the page.'), 'bi-exclamation-circle'); return { failed: true, error }; }
    if (error.state) replaceState(state, error.state);
    if ((error.status === 422 || error.status === 402) && form) {
      showFieldErrors(form, error.errors);
      const box = form.querySelector('[data-error]');
      if (box) box.textContent = error.message; else toast(error.message, 'bi-exclamation-circle');
    } else if (error.status === 401) {
      toast(error.message, 'bi-info-circle'); go('/login');
    } else if (!quiet) {
      toast(error.message, 'bi-exclamation-circle');
    }
    return { failed: true, error };
  } finally {
    if (submit) submit.disabled = false;
  }
}

/** Server field errors under each input: { cardNumber: '…', expMonth: '…' }. */
const FIELD_ALIASES = { expMonth: 'expiry', expYear: 'expiry' };
function showFieldErrors(form, errors = {}) {
  let first = null;
  for (const [key, message] of Object.entries(errors || {})) {
    const input = form.querySelector(`[name="${FIELD_ALIASES[key] || key}"]`);
    const label = input?.closest('label');
    if (!input || !label || label.querySelector('.field-error')) continue;
    input.setAttribute('aria-invalid', 'true');
    label.insertAdjacentHTML('beforeend', `<small class="field-error">${esc(message)}</small>`);
    first ??= input;
  }
  if (first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); first.focus({ preventScroll: true }); }
}
function clearFieldErrors(form) {
  form.querySelectorAll('.field-error').forEach(item => item.remove());
  form.querySelectorAll('[aria-invalid]').forEach(item => item.removeAttribute('aria-invalid'));
  const box = form.querySelector('[data-error]');
  if (box) box.textContent = '';
}

/* ---------------------------------------------------------------------
 * Router
 * ------------------------------------------------------------------- */

const loading = (eyebrow, title) => `<main class="simple-form-page"><div class="simple-form-head"><span class="eyebrow">${eyebrow}</span><h1>${title}</h1></div></main>`;

function forgotPasswordView() {
  return `<main class="simple-form-page"><div class="simple-form-head"><a class="back-link" href="#/login" data-route="#/login"><i class="bi bi-arrow-left"></i> ${t('Back to log in')}</a><span class="eyebrow">${t('ACCOUNT SUPPORT')}</span><h1>${t('A little help for your <em>next chapter.</em>')}</h1><p>${t('Password recovery by email is not connected yet. Ask the Echoo admin to help you get back into your account.')}</p></div>
    <div class="form-panel"><p class="form-note">${t('For demo accounts, use password <b>echoo123</b>. You can also create a new account.')}</p><a class="btn btn-primary-echoo" href="#/account-type" data-route="#/account-type">${t('Create an account')} <i class="bi bi-arrow-right"></i></a></div></main>`;
}

function render() {
  clearTimeout(routeTimer);
  if (!ready) { app.innerHTML = loading('ECHOO', t('Opening the <em>bookshelf…</em>')); return; }
  const { path, params } = parsedRoute();
  const user = activeUser(state);
  const login = () => authView(state, 'login');
  let body = '';
  if (path === '/') body = homeView(state);
  else if (path === '/explore') {
    // Search, filters and sorting run in MySQL (books.search) — not in JS.
    const key = searchKey(params);
    const results = searchCache.get(key);
    if (!results) {
      loadSearch(key);
      const current = app.querySelector('.browse-page');
      if (current) { current.setAttribute('aria-busy', 'true'); return; }
      body = loading(t('THE ECHOO BOOKSHELF'), t('Searching the <em>shelf…</em>'));
    } else body = exploreView(state, params, results);
  }
  else if (path === '/categories') body = categoriesView(state);
  else if (path.startsWith('/book/')) {
    const id = decodeURIComponent(path.slice(6));
    if (user) {
      // Update "recently viewed" at once, then tell the server (book.view).
      const viewed = state.viewed[user.id] || [];
      state.viewed[user.id] = [id, ...viewed.filter(item => item !== id)].slice(0, 8);
      act('book.view', { id }, { quiet: true });
    }
    body = detailsView(state, id);
  }
  else if (path.startsWith('/checkout/')) body = user ? checkoutView(state, user, decodeURIComponent(path.slice(10))) : login();
  else if (path === '/orders') body = user ? ordersView(state, user, params.get('tab') || '') : login();
  else if (path.startsWith('/orders/')) body = user ? orderView(state, user, decodeURIComponent(path.slice(8)), params.get('new') === '1') : login();
  else if (path === '/account-type') body = accountTypeView();
  else if (path === '/login') body = login();
  else if (path === '/register') body = authView(state, 'register', params.get('role') || 'buyer');
  else if (path === '/forgot-password') body = forgotPasswordView();
  else if (path === '/buyer' || path === '/buyer/dashboard') body = user ? (user.role === 'admin' ? adminView(state) : buyerDashboard(state, user)) : login();
  else if (path === '/seller' || path === '/seller/dashboard') body = user ? (user.role === 'seller' ? sellerDashboard(state, user) : user.role === 'admin' ? adminView(state) : accountTypeView()) : login();
  else if (path === '/seller/listings') body = user?.role === 'seller' ? listingsView(state, user, params.get('status') || 'all') : user ? accountTypeView() : login();
  else if (path === '/seller/add' || path.startsWith('/seller/edit/')) {
    const book = path.startsWith('/seller/edit/') ? state.books.find(item => item.id === decodeURIComponent(path.slice(13))) : null;
    if (book && book.sellerId === user?.id) { pendingImages = book.images || []; pendingImage = book.image || ''; removePendingImage = false; }
    else if (path === '/seller/add') { pendingImages = []; pendingImage = ''; removePendingImage = false; }
    body = user?.role === 'seller' && (!book || book.sellerId === user.id) ? addBookView(state, user, book) : user ? accountTypeView() : login();
  }
  else if (path === '/favorites' || path === '/buyer/favorites') body = user ? favoritesView(state, user) : login();
  else if (path === '/profile/edit') body = user ? profileEditView(user, state) : login();
  else if (path === '/profile' || path.startsWith('/profile/')) body = user ? profileView(state, user, path.startsWith('/profile/') ? decodeURIComponent(path.slice(9)) : '') : login();
  else if (path === '/about') body = aboutView();
  else if (path === '/how-it-works') body = howView();
  else if (path === '/admin') body = user?.role === 'admin' ? adminView(state) : user ? buyerDashboard(state, user) : login();
  else body = homeView(state);

  app.innerHTML = appShell(state, path, body);
  if (user?.avatarImage) {
    app.querySelectorAll('.avatar').forEach(avatar => {
      const match = state.users.find(item => item.avatarImage && item.initials === avatar.textContent.trim());
      if (match) avatar.innerHTML = `<img src="${esc(match.avatarImage)}" alt="">`;
    });
  }
  if (path === '/profile/edit' && user) pendingProfileImage = user.avatarImage || '';
  renderNotices();
  bindImagePreview();
  if (path.startsWith('/checkout/')) updateCheckout(app.querySelector('[data-form="checkout"]'));
  markActiveNav(path, params);
  enhance(app, path);   // page-enter + scroll-reveal motion (motion.js)
  syncCookieBanner();
  document.title = `${titleFor(path)} · Echoo`;
}

/** Only the filter names PHP understands, in a fixed order (stable cache key). */
function searchKey(params) {
  const query = new URLSearchParams();
  for (const name of ['q', 'category', 'condition', 'university', 'program', 'level', 'min', 'max', 'sort']) {
    const value = params.get(name);
    if (value) query.set(name, value);
  }
  return query.toString();
}

/** Asks PHP for the Explore results, then redraws if we are still on that search. */
async function loadSearch(key) {
  try {
    const { data } = await apiGet('books.search', Object.fromEntries(new URLSearchParams(key)));
    searchCache.set(key, data);
  } catch (error) {
    searchCache.set(key, { books: [], universities: [], programs: [], total: 0 });
    toast(error.message || t('Search is not available right now.'), 'bi-exclamation-circle');
  }
  const { path, params } = parsedRoute();
  if (path === '/explore' && searchKey(params) === key) render();
}

/** Shows the chosen university/condition/level in the open dropdown. */
function pickMegaItem(button) {
  const panel = app.querySelector('#mega-menu');
  if (!panel || button.classList.contains('selected')) return;
  panel.innerHTML = megaMenu(state, button.dataset.menu, Number(button.dataset.index) || 0);
  panel.querySelector(`.mega-pick[data-index="${button.dataset.index}"]`)?.focus({ preventScroll: true });
}

/** Underline the nav item that matches the page you are on. */
function markActiveNav(path, params) {
  const current = path === '/categories' || (path === '/explore' && params.get('category') && !params.get('university') && !params.get('condition')) ? 'subjects'
    : path === '/explore' && params.get('university') ? 'universities'
    : path === '/explore' && params.get('condition') ? 'condition'
    : path === '/explore' && params.get('level') ? 'levels' : '';
  app.querySelectorAll('.mega-trigger').forEach(button => button.classList.toggle('active', button.dataset.menu === current));
  app.querySelector('.nav-subjects')?.classList.toggle('active', current === 'subjects');
}

/** Site notices from backend/data/notices(-sq).txt (Java 2) shown in the bell menu. */
function renderNotices() {
  const popover = app.querySelector('#notifications-popover');
  if (!popover || !state.notices?.length) return;
  for (const notice of state.notices) {
    const item = document.createElement('button');
    item.type = 'button';
    item.dataset.action = 'notice-info';
    item.innerHTML = `<i class="bi bi-megaphone"></i><span><b>${esc(t('Echoo notice'))}</b><small>${esc(notice)}</small></span>`;
    popover.append(item);
  }
}

function titleFor(path) {
  if (path === '/') return t('Every book has another story');
  if (path.startsWith('/checkout/')) return t('Checkout');
  if (path.startsWith('/orders/')) return t('Order');
  if (path.startsWith('/book/')) return state.books.find(b => b.id === decodeURIComponent(path.slice(6)))?.title || t('Bookshelf');
  const titles = { '/explore': 'Explore books', '/categories': 'Categories', '/login': 'Log in', '/register': 'Create account', '/buyer': 'Buyer dashboard', '/seller': 'Seller dashboard', '/seller/listings': 'My listings', '/seller/add': 'Add a book', '/favorites': 'Favorites', '/orders': 'My orders', '/profile': 'My profile', '/admin': 'Admin dashboard', '/about': 'About Echoo', '/how-it-works': 'How it works' };
  return t(titles[path] || 'Bookshelf');
}

function go(route) {
  const hash = route.startsWith('#') ? route : `#${route}`;
  if (location.hash === hash) { render(); window.scrollTo(0, 0); } else location.hash = hash;
}
window.addEventListener('hashchange', () => { render(); window.scrollTo(0, 0); });
// "System" theme: follow the operating system when it switches.
window.matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', () => { if (state.theme === 'system') applyTheme('system'); });

/* ---------------------------------------------------------------------
 * Account
 * ------------------------------------------------------------------- */

/** Log in through the server (auth.login). Returns the user, or null. */
async function login(email, password, remember = true, form = null) {
  const result = await act('auth.login', { email, password, remember }, { quiet: true, form });
  if (result.failed) return null;
  return activeUser(state);
}

function homeFor(user) { return user.role === 'admin' ? '/admin' : user.role === 'seller' ? '/seller' : '/buyer'; }

/** After logging in: back to where the visitor was going (only pages of this site). */
function afterLogin(user) {
  const next = parsedRoute().params.get('next') || '';
  go(/^\/[a-z]/.test(next) ? next : homeFor(user));
}

async function logout() {
  const result = await act('auth.logout');
  if (!result.failed) go('/');
}

async function setFavorite(id) {
  if (!requireUser()) return;
  const result = await act('favorite.toggle', { id });
  if (!result.failed) render();
}

/* ---------------------------------------------------------------------
 * Book photos (resized in the browser, checked again by PHP — Java 4)
 * ------------------------------------------------------------------- */

function compressImage(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onerror = reject;
    reader.onload = () => {
      const image = new Image();
      image.onerror = reject;
      image.onload = () => {
        const max = 900, scale = Math.min(1, max / Math.max(image.width, image.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.width * scale);
        canvas.height = Math.round(image.height * scale);
        canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
        resolve(canvas.toDataURL('image/jpeg', 0.76));
      };
      image.src = reader.result;
    };
    reader.readAsDataURL(file);
  });
}

function bindImagePreview() {
  const input = document.querySelector('#book-image-input');
  if (!input) return;
  const preview = document.querySelector('[data-image-preview]');
  const chooseLabel = document.querySelector('.image-dropzone b');
  const paintPhotos = () => {
    if (preview) preview.innerHTML = pendingImages.map((image, index) => `<img src="${esc(image)}" alt="${esc(t('Book photo {n}', { n: index + 1 }))}">`).join('')
      + (pendingImages.length ? `<button type="button" data-action="remove-image" aria-label="${esc(t('Remove photos'))}"><i class="bi bi-x"></i></button>` : '');
    if (chooseLabel) chooseLabel.textContent = pendingImages.length >= 4 ? t('Four photos selected') : t('Add a cover or another photo');
  };
  if (pendingImages.length) paintPhotos();
  input.addEventListener('change', async () => {
    const files = Array.from(input.files || []);
    if (!files.length) return;
    if (pendingImages.length + files.length > 4) { toast(t('Choose up to four photos in total.'), 'bi-exclamation-circle'); input.value = ''; return; }
    if (files.some(file => !file.type.startsWith('image/') || file.size > 8 * 1024 * 1024)) { toast(t('Choose image files under 8 MB each.'), 'bi-exclamation-circle'); input.value = ''; return; }
    input.value = '';
    try {
      const added = await Promise.all(files.map(compressImage));
      pendingImages = [...pendingImages, ...added].slice(0, 4);
      pendingImage = pendingImages[0] || '';
      removePendingImage = false;
      paintPhotos();
      const card = document.querySelector('.preview-card .book-art');
      if (card) card.outerHTML = `<div class="book-art uploaded-cover"><img src="${esc(pendingImage)}" alt="${esc(t('Cover preview'))}"><span class="uploaded-cover-shade"></span><div class="uploaded-cover-title">${esc(document.querySelector('[name=title]')?.value || t('Your book title'))}</div><div class="uploaded-cover-author">${esc(document.querySelector('[name=author]')?.value || t('Author name'))}</div></div>`;
    } catch { toast(t('That photo could not be opened.'), 'bi-exclamation-circle'); input.value = ''; }
  });
}

/* ---------------------------------------------------------------------
 * Checkout helpers — comfort only; PHP validates everything again
 * (echoo_validate_checkout: filter_var_array + Luhn check, Java 9).
 * ------------------------------------------------------------------- */

const cardBrand = digits => /^3[47]/.test(digits) ? 'American Express' : /^(5[1-5]|2[2-7])/.test(digits) ? 'Mastercard' : /^4/.test(digits) ? 'Visa' : '';

/** "4242424242424242" → "4242 4242 4242 4242" (Amex: 4-6-5). */
function formatCardNumber(value) {
  const digits = value.replace(/\D/g, '').slice(0, 19);
  if (/^3[47]/.test(digits)) return [digits.slice(0, 4), digits.slice(4, 10), digits.slice(10, 15)].filter(Boolean).join(' ');
  return digits.replace(/(\d{4})(?=\d)/g, '$1 ');
}
function formatExpiry(value) {
  const digits = value.replace(/\D/g, '').slice(0, 4);
  return digits.length > 2 ? `${digits.slice(0, 2)} / ${digits.slice(2)}` : digits;
}

/** Shows the right fields for pickup/delivery and card/cash, and the total. */
function updateCheckout(form) {
  if (!form) return;
  const data = new FormData(form);
  const fulfillment = data.get('fulfillment') || 'pickup';
  const method = data.get('method') || 'card';
  form.querySelectorAll('[data-when]').forEach(section => {
    const [name, value] = section.dataset.when.split('=');
    section.hidden = (name === 'fulfillment' ? fulfillment : method) !== value;
  });
  const feeBox = form.querySelector('[data-summary-fee]');
  const totalBox = form.querySelector('[data-summary-total]');
  const fee = fulfillment === 'delivery' ? Number(feeBox?.dataset.fee || 0) : 0;
  const total = Number(totalBox?.dataset.price || 0) + fee;
  if (feeBox) feeBox.textContent = fee ? money(fee, 2) : t('Free');
  if (totalBox) totalBox.textContent = money(total, 2);
  const submit = form.querySelector('.checkout-submit');
  if (submit) {
    const label = method === 'card' ? submit.dataset.labelCard.replace('{price}', money(total, 2)) : submit.dataset.labelCash;
    submit.innerHTML = `${esc(label)} <i class="bi ${method === 'card' ? 'bi-lock' : 'bi-bookmark-check'}"></i>`;
  }
  const brandIcon = form.querySelector('[data-card-brand]');
  if (brandIcon) {
    const brand = cardBrand(String(data.get('cardNumber') || '').replace(/\D/g, ''));
    brandIcon.className = `bi ${brand === 'American Express' ? 'bi-credit-card-fill' : brand ? 'bi-credit-card-2-front' : 'bi-credit-card'}`;
    brandIcon.title = brand;
  }
}

async function submitCheckout(form, data) {
  const [expMonth = '', expYear = ''] = String(data.get('expiry') || '').split('/').map(part => part.trim());
  const payload = { bookId: form.dataset.book, expMonth, expYear };
  for (const key of ['name', 'email', 'phone', 'fulfillment', 'pickupPoint', 'address', 'city', 'postcode', 'note', 'method', 'cardName', 'cardNumber', 'cvc']) payload[key] = String(data.get(key) || '').trim();
  const result = await act('order.create', payload, { form });
  // The card number and code leave the page as soon as the server answered.
  form.querySelectorAll('[name="cardNumber"], [name="cvc"]').forEach(input => { input.value = ''; });
  if (!result.failed) { go(`/orders/${encodeURIComponent(result.data.order.id)}?new=1`); return; }
  if (result.error?.status === 409 || result.error?.status === 404) render();   // someone else was faster — show the new status
}

async function changeOrderStatus(id, status) {
  const order = (state.orders || []).find(item => item.id === id);
  if (!order) return;
  const question = status === 'Completed'
    ? t('Mark order {ref} as handed over? This closes the order.', { ref: order.reference })
    : t('Cancel order {ref}? “{title}” goes back on the shelf.', { ref: order.reference, title: order.title });
  if (!confirm(question)) return;
  const result = await act('order.status', { id, status });
  if (!result.failed) render();
}

/* ---------------------------------------------------------------------
 * Clicks
 * ------------------------------------------------------------------- */

app.addEventListener('click', async event => {
  const routeLink = event.target.closest('[data-route]');
  if (routeLink) { event.preventDefault(); go(routeLink.dataset.route); return; }
  const fragmentLink = event.target.closest('a[href^="#"]:not([data-route])');
  if (fragmentLink) {
    const target = document.getElementById(fragmentLink.getAttribute('href').slice(1));
    if (target) { event.preventDefault(); target.scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
  }
  const photoButton = event.target.closest('.profile-edit-avatar button');
  if (photoButton) {
    const input = document.createElement('input');
    input.type = 'file'; input.accept = 'image/*'; input.hidden = true;
    input.addEventListener('change', async () => {
      const file = input.files?.[0];
      if (!file) return;
      if (!file.type.startsWith('image/') || file.size > 8 * 1024 * 1024) { toast(t('Choose an image under 8 MB.'), 'bi-exclamation-circle'); return; }
      try {
        pendingProfileImage = await compressImage(file);
        const avatar = app.querySelector('.profile-edit-avatar .avatar');
        if (avatar) avatar.innerHTML = `<img src="${pendingProfileImage}" alt="${esc(t('Profile photo preview'))}">`;
        photoButton.innerHTML = `${t('Photo selected')} <i class="bi bi-check2"></i>`;
      } catch { toast(t('That photo could not be opened.'), 'bi-exclamation-circle'); }
    });
    app.append(input);
    input.click();
    return;
  }
  const actionButton = event.target.closest('[data-action]');
  if (!actionButton) return;
  const action = actionButton.dataset.action, id = actionButton.dataset.id;

  if (action === 'favorite') { event.preventDefault(); setFavorite(id); }
  else if (action === 'lang-toggle') savePreferences({ lang: getLang() === 'sq' ? 'en' : 'sq' });
  else if (action === 'theme-toggle') { const next = effectiveTheme() === 'dark' ? 'light' : 'dark'; applyTheme(next); savePreferences({ theme: next }); }
  else if (action === 'mega-toggle') {
    // LEVELS / UNIVERSITIES / CONDITION dropdowns share one panel; the content comes from views.js megaMenu().
    const panel = app.querySelector('#mega-menu'); const name = actionButton.dataset.menu || 'levels';
    const open = !(panel.classList.contains('open') && panel.dataset.menu === name);
    if (open) { panel.innerHTML = megaMenu(state, name, 0); panel.dataset.menu = name; }
    panel.classList.toggle('open', open); panel.setAttribute('aria-hidden', String(!open));
    app.querySelectorAll('.mega-trigger').forEach(button => { const mine = open && button === actionButton; button.classList.toggle('menu-open', mine); button.setAttribute('aria-expanded', String(mine)); });
  }
  else if (action === 'mega-pick') pickMegaItem(actionButton);
  else if (action === 'book-open') { const open = actionButton.classList.toggle('is-open'); actionButton.setAttribute('aria-pressed', String(open)); }
  else if (action === 'bag-open' || action === 'notice-orders') go(state.currentUserId ? '/orders' : '/login?next=/orders');
  else if (action === 'header-sell') {
    const user = activeUser(state);
    if (!user) go('/account-type');
    else if (user.role === 'seller') go('/seller/add');
    else if (user.role === 'admin') go('/admin');
    else { const result = await act('role.switch', { role: 'seller' }); if (!result.failed) go('/seller/add'); }
  }
  else if (action === 'cookie-settings') { cookieSettingsOpen = true; syncCookieBanner(); document.querySelector('#cookie-banner [data-action="cookies-accept"]')?.focus(); }
  else if (action === 'mobile-menu') { const open = actionButton.getAttribute('aria-expanded') !== 'true'; actionButton.setAttribute('aria-expanded', String(open)); app.querySelector('.mobile-nav-panel')?.classList.toggle('open', open); }
  else if (action === 'profile-menu') { app.querySelector('#profile-popover')?.classList.toggle('open'); app.querySelector('#notifications-popover')?.classList.remove('open'); }
  else if (action === 'notifications') { app.querySelector('#notifications-popover')?.classList.toggle('open'); app.querySelector('#profile-popover')?.classList.remove('open'); }
  else if (action === 'logout') logout();
  else if (action === 'focus-search') { go('/explore'); routeTimer = setTimeout(() => app.querySelector('.explore-search input')?.focus(), 40); }
  else if (action === 'reset-filters') go('/explore');
  else if (action === 'demo-login') {
    const role = actionButton.dataset.role;
    const email = role === 'admin' ? 'admin@echoo.test' : role === 'seller' ? 'arta@student.echoo' : 'leon@student.echoo';
    const user = await login(email, 'echoo123');
    if (user) { toast(t('Welcome, {name}.', { name: user.name.split(' ')[0] })); afterLogin(user); }
  }
  else if (action === 'toggle-password') { const input = actionButton.parentElement.querySelector('input'); input.type = input.type === 'password' ? 'text' : 'password'; actionButton.innerHTML = `<i class="bi ${input.type === 'password' ? 'bi-eye' : 'bi-eye-slash'}"></i>`; }
  else if (action === 'edit-profile') go('/profile/edit');
  else if (action === 'remove-image') { pendingImage = ''; pendingImages = []; removePendingImage = true; const preview = app.querySelector('[data-image-preview]'); if (preview) preview.innerHTML = ''; const input = app.querySelector('#book-image-input'); if (input) input.value = ''; }
  else if (action === 'gallery-image') {
    const book = state.books.find(item => item.id === id); const image = book?.images?.[Number(actionButton.dataset.index)];
    const stage = actionButton.closest('.product-art-stage'); const cover = stage?.querySelector('.book-art>img');
    if (image && cover) { cover.src = image; stage.querySelectorAll('.product-thumbnails button').forEach(button => button.classList.toggle('active', button === actionButton)); }
  }
  else if (action === 'switch-role') {
    const role = actionButton.dataset.role;
    if (['buyer', 'seller'].includes(role)) {
      const result = await act('role.switch', { role }, { quiet: true });
      if (!result.failed) { toast(role === 'seller' ? t('Switched to your seller experience.') : t('Switched to your buyer experience.')); go(role === 'seller' ? '/seller' : '/buyer'); }
    }
  }
  else if (action === 'delete-book') { const book = state.books.find(item => item.id === id); if (book && confirm(t('Delete “{title}” from your listings?', { title: book.title }))) { const result = await act('book.delete', { id }); if (!result.failed) render(); } }
  else if (action === 'notice-listing') go(state.currentUserId && activeUser(state).role === 'seller' ? '/seller/add' : '/account-type');
  else if (action === 'toggle-filters') { const sidebar = actionButton.closest('.filter-sidebar'); const open = !sidebar.classList.contains('open'); sidebar.classList.toggle('open', open); actionButton.setAttribute('aria-expanded', String(open)); actionButton.innerHTML = `<i class="bi bi-sliders"></i> ${open ? t('Hide filters') : t('Show filters')}`; }
  else if (action === 'notice-info') app.querySelector('#notifications-popover')?.classList.remove('open');
  else if (action === 'fill-test-card') {
    const form = app.querySelector('[data-form="checkout"]'); if (!form) return;
    form.querySelector('[name="method"][value="card"]').checked = true;
    form.querySelector('[name="cardNumber"]').value = '4242 4242 4242 4242';
    form.querySelector('[name="expiry"]').value = `12 / ${String((new Date().getFullYear() + 2) % 100).padStart(2, '0')}`;
    form.querySelector('[name="cvc"]').value = '123';
    if (!form.querySelector('[name="phone"]').value) form.querySelector('[name="phone"]').value = '+383 44 123 456';
    updateCheckout(form);
  }
  else if (action === 'order-complete') changeOrderStatus(id, 'Completed');
  else if (action === 'order-cancel') changeOrderStatus(id, 'Cancelled');
  else if (action === 'report-book') { if (!requireUser()) return; const reason = prompt(t('What should Echoo review about this listing?'), ''); if (reason?.trim()) { const result = await act('report.create', { id, reason: reason.trim() }); if (!result.failed) render(); } }
  else if (action === 'admin-delete-book') { const book = state.books.find(item => item.id === id); if (book && confirm(t('Remove “{title}” from the marketplace?', { title: book.title }))) { const result = await act('admin.book.delete', { id }); if (!result.failed) render(); } }
  else if (action === 'admin-delete-user') { const other = state.users.find(item => item.id === id); if (other && other.id !== state.currentUserId && confirm(t('Remove {name} and their listings from Echoo?', { name: other.name }))) { const result = await act('admin.user.delete', { id }); if (!result.failed) render(); } }
  else if (action === 'add-category') { const name = prompt(t('New subject name:')); if (name?.trim()) { const result = await act('category.add', { name: name.trim() }); if (!result.failed) render(); } }
  else if (action === 'edit-category') { const category = state.categories.find(item => item.id === id); const name = prompt(t('Update subject name:'), category?.name || ''); if (category && name?.trim()) { const result = await act('category.edit', { id, name: name.trim() }); if (!result.failed) render(); } }
  else if (action === 'delete-category') {
    const category = state.categories.find(item => item.id === id);
    if (id === 'other') { toast(t('Keep Other subjects as a home for uncategorized books.'), 'bi-info-circle'); return; }
    if (category && confirm(t('Remove {name}? Existing books will move under Other subjects.', { name: t(category.name) }))) { const result = await act('category.delete', { id }); if (!result.failed) render(); }
  }
  else if (action === 'resolve-report') { const result = await act('report.resolve', { id }); if (!result.failed) render(); }
});

document.addEventListener('keydown', event => {
  if (event.key !== 'Escape') return;
  const panel = app.querySelector('#mega-menu.open');
  if (!panel) return;
  panel.classList.remove('open'); panel.setAttribute('aria-hidden', 'true');
  const trigger = app.querySelector('.mega-trigger.menu-open');
  app.querySelectorAll('.mega-trigger').forEach(b => { b.classList.remove('menu-open'); b.setAttribute('aria-expanded', 'false'); });
  trigger?.focus();
});
app.addEventListener('mouseover', event => { const item = event.target.closest('.mega-pick'); if (item && window.matchMedia('(hover: hover)').matches) pickMegaItem(item); });

/* ---------------------------------------------------------------------
 * Forms
 * ------------------------------------------------------------------- */

app.addEventListener('submit', async event => {
  const form = event.target.closest('[data-form]');
  if (!form) return;
  event.preventDefault();
  const kind = form.dataset.form; const data = new FormData(form);
  const error = form.querySelector('[data-error]'); if (error) error.textContent = '';
  if (kind === 'search') { const q = String(data.get('q') || '').trim(); go(`/explore${q ? `?q=${encodeURIComponent(q)}` : ''}`); }
  else if (kind === 'explore-search') { const { params } = parsedRoute(); const q = String(data.get('q') || '').trim(); if (q) params.set('q', q); else params.delete('q'); go(`/explore${params.size ? `?${params}` : ''}`); }
  else if (kind === 'filters') {
    const next = new URLSearchParams();
    for (const key of ['category', 'condition', 'university', 'program', 'min', 'max']) { const value = String(data.get(key) || '').trim(); if (value) next.set(key, value); }
    const { params } = parsedRoute(); if (params.get('q')) next.set('q', params.get('q'));
    go(`/explore${next.size ? `?${next}` : ''}`);
  }
  else if (kind === 'login') {
    const user = await login(String(data.get('email') || ''), String(data.get('password') || ''), Boolean(data.get('remember')), form);
    if (user) { toast(t('Welcome back, {name}.', { name: user.name.split(' ')[0] }).replace(/<\/?em>/g, '')); afterLogin(user); }
  }
  else if (kind === 'register') {
    // Quick checks in the browser for comfort; the server checks everything again (Java 9).
    const password = String(data.get('password') || ''), confirmPassword = String(data.get('confirm') || '');
    if (password.length < 6) { error.textContent = t('Choose a password with at least 6 characters.'); return; }
    if (password !== confirmPassword) { error.textContent = t('Those passwords do not match yet.'); return; }
    const result = await act('auth.register', { name: String(data.get('name') || '').trim(), email: String(data.get('email') || '').trim(), password, confirm: confirmPassword, role: String(data.get('role') || 'buyer'), university: String(data.get('university') || '').trim(), faculty: String(data.get('faculty') || '').trim(), program: String(data.get('program') || '').trim() }, { form });
    if (!result.failed) { const user = activeUser(state); go(user?.role === 'seller' ? '/seller' : '/buyer'); }
  }
  else if (kind === 'book') {
    const user = activeUser(state); if (!user || user.role !== 'seller') return;
    const bookId = form.dataset.id || ''; const old = state.books.find(item => item.id === bookId);
    const payload = { id: bookId };
    for (const key of ['title', 'author', 'isbn', 'category', 'description', 'price', 'originalPrice', 'condition', 'university', 'faculty', 'program', 'course']) payload[key] = String(data.get(key) || '').trim();
    payload.images = removePendingImage ? [] : pendingImages.length ? pendingImages : old?.images || [];
    const result = await act('book.save', payload, { form });
    if (!result.failed) { pendingImage = ''; pendingImages = []; removePendingImage = false; go('/seller/listings'); }
  }
  else if (kind === 'profile') {
    const user = activeUser(state); if (!user) return;
    const payload = { name: String(data.get('name') || '').trim(), university: String(data.get('university') || '').trim(), faculty: String(data.get('faculty') || '').trim(), program: String(data.get('program') || '').trim(), bio: String(data.get('bio') || '').trim(), avatar: pendingProfileImage || null };
    const result = await act('profile.save', payload, { form });
    if (!result.failed) { pendingProfileImage = ''; go('/profile'); }
  }
  else if (kind === 'checkout') submitCheckout(form, data);
});

app.addEventListener('change', async event => {
  if (event.target.matches('[data-change="sort-books"]')) { const { params } = parsedRoute(); params.set('sort', event.target.value); go(`/explore?${params}`); }
  if (event.target.matches('[data-change="status"]')) { await act('book.status', { id: event.target.dataset.id, status: event.target.value }); render(); }
  if (event.target.closest('[data-form="checkout"]') && event.target.type === 'radio') updateCheckout(event.target.form);
});

app.addEventListener('input', event => {
  const target = event.target;
  if (target.matches('[data-admin-search]')) { const type = target.dataset.adminSearch; const q = target.value.trim().toLowerCase(); app.querySelectorAll(`[data-admin-row="${type}"]`).forEach(row => { row.hidden = !row.dataset.search.includes(q); }); }
  if (target.matches('[data-card-number]')) { target.value = formatCardNumber(target.value); updateCheckout(target.form); }
  if (target.matches('[data-card-expiry]') && event.inputType !== 'deleteContentBackward') target.value = formatExpiry(target.value);
  if (target.getAttribute('aria-invalid')) { target.removeAttribute('aria-invalid'); target.closest('label')?.querySelector('.field-error')?.remove(); }
  if (target.matches('[data-live-preview]')) {
    const field = target.name; const preview = app.querySelector(`[data-preview-${field}]`);
    if (preview) preview.textContent = target.value || ({ title: t('Your book title'), author: t('Author name') }[field] || '');
    if (field === 'category') { const category = state.categories.find(item => item.id === target.value); app.querySelector('[data-preview-category]').textContent = category ? t(category.name) : t('Category'); }
    if (field === 'condition') app.querySelector('[data-preview-condition]').textContent = target.value ? t(target.value === 'Like New' ? 'Like new' : target.value) : t('Condition');
    if (field === 'title') app.querySelector('.preview-card .art-title')?.replaceChildren(document.createTextNode(target.value || t('Your book title')));
    if (field === 'author') app.querySelector('.preview-card .art-author')?.replaceChildren(document.createTextNode(target.value || t('Author name')));
    if (field === 'price') app.querySelector('[data-preview-price]').textContent = target.value ? money(Number(target.value)) : '€ —';
  }
});

// Escape closes the cookie banner once it has been answered (Cookie settings).
document.addEventListener('keydown', event => {
  if (event.key === 'Escape' && state.cookies && document.querySelector('#cookie-banner')) closeCookieBanner();
});

document.addEventListener('click', event => {
  const anchor = event.target.closest('a[href^="#"]:not([data-route])');
  if (anchor) { const section = document.getElementById(anchor.getAttribute('href').slice(1)); if (section) { event.preventDefault(); section.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }
  if (!event.target.closest('.profile-menu-wrap') && !event.target.closest('#profile-popover')) app.querySelector('#profile-popover')?.classList.remove('open');
  if (!event.target.closest('#notifications-popover') && !event.target.closest('.notification-trigger')) app.querySelector('#notifications-popover')?.classList.remove('open');
  if (!event.target.closest('#mega-menu') && !event.target.closest('.mega-trigger')) {
    const menu = app.querySelector('#mega-menu');
    menu?.classList.remove('open'); menu?.setAttribute('aria-hidden', 'true');
    app.querySelectorAll('.mega-trigger').forEach(b => { b.classList.remove('menu-open'); b.setAttribute('aria-expanded', 'false'); });
  }
});

/* ---------------------------------------------------------------------
 * Setup help — shown when the backend can't be reached. Asks
 * api/health.php what is missing and explains the fix.
 * ------------------------------------------------------------------- */
async function checkBackend() {
  try { const response = await fetch('api/health.php', { credentials: 'same-origin' }); return await response.json(); } catch { return null; }
}

function setupView(message, health) {
  const step = !health ? t('Start <b>Apache</b> in the XAMPP Control Panel and open this page through <code>http://localhost/Echoo/</code> (not as a file).')
    : health.database !== 'ok' ? t('Start <b>MySQL</b> in XAMPP, then open the installer below.')
    : t('The database exists but is not set up yet. Open the installer below.');
  return `<main class="simple-form-page"><div class="simple-form-head"><span class="eyebrow">${t('ECHOO SETUP')}</span><h1>${t('Echoo needs its <em>server.</em>')}</h1><p>${esc(message)}</p></div><div class="form-panel"><p class="form-note">${step}</p><p class="form-note">${t('Command line alternative:')} <code>C:\\xampp\\php\\php.exe backend\\install.php</code></p><a class="btn btn-primary-echoo" href="api/install.php">${t('Open the installer')} <i class="bi bi-arrow-right"></i></a> <button class="btn btn-outline-echoo" type="button" onclick="location.reload()">${t('Try again')}</button></div></main>`;
}

async function boot() {
  // The Albanian dictionary footer.php printed (same file PHP translates with).
  setLanguage(document.documentElement.lang, readDictionary());
  // 1st choice: the state PHP printed into index.php (no extra request).
  const initial = readInitialState();
  if (initial) {
    replaceState(state, initial);
    rememberCsrf(initial.csrf);
    setLanguage(initial.lang);
    applyTheme(initial.theme);
    ready = true;
    render();
    return;
  }
  // Otherwise (e.g. page cached or DB just started) ask the API.
  render();
  try {
    replaceState(state, await loadState());
    setLanguage(state.lang);
    ready = true;
    render();
  } catch (error) {
    const health = await checkBackend();
    app.innerHTML = setupView(error.message || t('The backend is not reachable.'), health);
  }
}

boot();
