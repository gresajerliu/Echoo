/**
 * =====================================================================
 * ECHOO · assets/js/views.js — the page templates (HTML as text)
 * ---------------------------------------------------------------------
 * WHAT:  One function per page (homeView, exploreView, detailsView,
 *        checkoutView, ordersView, sellerDashboard, adminView…). Each takes
 *        the state and returns HTML. esc() escapes every value before it
 *        goes into the HTML; t() translates every visible text.
 * WHY:   Keeps "how it looks" separate from "where data comes from".
 *        Work that belongs on the server lives in PHP: search/filter/sort
 *        (books.search), the admin numbers (state.adminOverview), the
 *        menus for each role (state.menu) and the checkout (order.create).
 * COURSE: front-end counterpart of Java 1/8 output escaping
 *        (htmlspecialchars ⇄ esc()), Java 11 (menus drawn from the
 *        role-filtered list PHP sends), Java 7 (language + theme switches).
 * CONNECTS TO: main.js calls these; the data comes from store.js, which
 *        gets it from api/index.php → backend/lib/repository.php;
 *        i18n.js translates (same dictionary as PHP).
 * =====================================================================
 */
import { t, plural, getLang, money, dateText, shortDate, monthYear, dateTimeText, weekdayShort } from './i18n.js?v=20261230';

export { money };
export const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
export const categoryName = (state, id) => t(state.categories.find(item => item.id === id)?.name || 'Other subjects');
export const person = (state, id) => state.users.find(user => user.id === id) || { id: '', name: t('Echoo student'), initials: 'ES', university: t('Student community'), program: '', faculty: '', color: 'sage', joined: new Date().toISOString(), bio: '' };

const conditionText = condition => t(condition === 'Like New' ? 'Like new' : condition);
const statusText = status => t(status);
const levelText = level => t(level);
const pad = n => String(n).padStart(2, '0');
const toHash = route => (route.startsWith('#') ? route : `#${route}`);
const pageLink = (route, html, cls = '') => `<a class="${cls}" href="${toHash(route)}" data-route="${toHash(route)}">${html}</a>`;
const buttonRoute = (route, html, cls = 'btn-primary-echoo') => `<a class="btn ${cls}" href="${toHash(route)}" data-route="${toHash(route)}">${html}</a>`;
const menuItems = (state, group) => (state.menu || []).filter(item => item.groups.includes(group));
const menuLink = (item, cls = '', extra = '') => item.route.startsWith('#')
  ? pageLink(item.route, `<i class="bi ${esc(item.icon)}"></i>${esc(item.label)}${extra}`, cls)
  : `<a class="${cls}" href="${esc(item.route)}"><i class="bi ${esc(item.icon)}"></i>${esc(item.label)}${extra}</a>`;
const dashboardRoute = user => (user.role === 'admin' ? '#/admin' : user.role === 'seller' ? '#/seller' : '#/buyer');

/** Orders that still need something to happen (paid but not handed over, or waiting for cash). */
export const openOrders = state => (state.orders || []).filter(order => order.status === 'Paid' || order.status === 'Pending');

/* ---------------------------------------------------------------------
 * Book covers and cards
 * ------------------------------------------------------------------- */

const COVER_THEMES = {
  algorithms: ['cover-forest', '01 / SYSTEMS'], calculus: ['cover-cobalt', 'MATHEMATICS'], design: ['cover-citrus', 'FORM & FUNCTION'],
  thinking: ['cover-rose', 'PSYCHOLOGY'], economics: ['cover-ochre', 'ECONOMICS'], biology: ['cover-jade', 'LIFE SCIENCES'],
  business: ['cover-sand', 'STRATEGY'], english: ['cover-sky', 'LANGUAGE'], law: ['cover-wine', 'LAW & SOCIETY'],
  linear: ['cover-indigo', 'LINEAR ALGEBRA'], 'clean-code': ['cover-slate', 'CRAFT · VOL. 01'], contracts: ['cover-terracotta', 'LEGAL STUDIES'],
};

export function coverArt(book, extra = '') {
  const title = esc(book.title);
  const author = esc(book.author);
  if (book.image) {
    return `<div class="book-art uploaded-cover ${extra}"><img src="${esc(book.image)}" alt="${esc(t('Cover for {title}', { title: book.title }))}"><span class="uploaded-cover-shade"></span><div class="uploaded-cover-title">${title}</div><div class="uploaded-cover-author">${author}</div><span class="uploaded-cover-brand">ECHOO · SECOND CHAPTER</span></div>`;
  }
  const [theme, label] = COVER_THEMES[book.cover] || ['cover-forest', 'ECHOO EDITION'];
  return `<div class="book-art ${theme} ${extra}" aria-label="${esc(t('Cover illustration for {title}', { title: book.title }))}">
    <div class="art-top"><span>ECHOO / STUDENT EDITION</span><span>❦</span></div>
    <div class="art-graphic"><i class="graphic-ring ring-one"></i><i class="graphic-ring ring-two"></i><i class="graphic-dot"></i><i class="graphic-line"></i><span>${esc(label)}</span></div>
    <div class="art-title">${title}</div><div class="art-author">${author}</div>
    <div class="art-bottom"><span>SECOND CHAPTER SERIES</span><span>ECHOO</span></div>
  </div>`;
}

export function bookCard(book, state, options = {}) {
  const seller = person(state, book.sellerId);
  const liked = (state.favorites[state.currentUserId] || []).includes(book.id);
  const href = `#/book/${encodeURIComponent(book.id)}`;
  const status = book.status !== 'Available' ? `<span class="availability-pill ${book.status.toLowerCase()}">${esc(statusText(book.status))}</span>` : '';
  return `<article class="book-card${options.compact ? ' compact-card' : ''}" data-book="${esc(book.id)}">
    <a class="book-card-art" href="${href}" data-route="${href}">${coverArt(book)}<span class="condition-pill">${esc(conditionText(book.condition))}</span>${status}</a>
    <button class="heart-button ${liked ? 'is-saved' : ''}" data-action="favorite" data-id="${esc(book.id)}" aria-label="${esc(liked ? t('Remove from favorites') : t('Add to favorites'))}"><i class="bi ${liked ? 'bi-bookmark-heart-fill' : 'bi-bookmark-heart'}"></i></button>
    <div class="book-card-copy">
      <div class="book-card-category">${esc(categoryName(state, book.category))}<span>·</span>${esc(book.university.split(',')[0])}</div>
      <a class="book-card-title" href="${href}" data-route="${href}">${esc(book.title)}</a>
      <div class="book-card-author">${esc(book.author)}</div>
      <div class="book-card-footer"><div class="mini-seller"><span class="avatar avatar-${esc(seller.color)}">${esc(seller.initials)}</span><span>${esc(seller.name)}</span></div><strong>${money(book.price)}</strong></div>
      ${options.details ? `<a class="card-details-link" href="${href}" data-route="${href}">${t('View details')} <i class="bi bi-arrow-up-right"></i></a>` : ''}
    </div>
  </article>`;
}

/* ---------------------------------------------------------------------
 * Header dropdowns: LEVELS, UNIVERSITIES and CONDITION. Each one: a list
 * on the left, related links in the middle, a real featured book on the
 * right, and a "see all" link. main.js redraws it with
 * megaMenu(state, menu, index) when you open a menu or point at an item.
 * ------------------------------------------------------------------- */
const LEVEL_CLASSES = {
  'Elementary (1–5)': ['Grade 1', 'Grades 2–3', 'Grades 4–5', 'Practice books'],
  'Lower Secondary (6–9)': ['Grades 6–7', 'Grades 8–9', 'Workbooks', 'Exam preparation'],
  'High School (10–12)': ['Grade 10', 'Grade 11', 'Grade 12', 'Exam preparation'],
  Bachelor: ['Year 1', 'Year 2', 'Year 3', 'Core textbooks'],
  Master: ['Coursework', 'Research methods', 'Thesis writing', 'Specialized texts'],
  Doctorate: ['Research design', 'Methodology', 'Dissertation', 'Academic writing'],
};
export const CONDITION_INFO = {
  New: 'Never used — no marks, as it came from the bookstore.',
  'Like New': 'Used briefly. Clean pages, barely any wear.',
  Good: 'Normal use. A few notes or highlights, every page intact.',
  Acceptable: 'Well used, but complete and easy to read.',
};
const exploreLink = params => `#/explore?${new URLSearchParams(params)}`;
const megaLink = (href, label) => `<a href="${href}" data-route="${href}"><span>▪</span>${esc(label)}<i class="bi bi-arrow-right"></i></a>`;

export function megaMenu(state, menu = 'levels', index = 0) {
  const forSale = state.books.filter(book => book.status !== 'Sold');
  const countBy = (key, value) => forSale.filter(book => book[key] === value).length;
  let heading, items, pick, middleHeading, middle, allLink, allLabel, feature;
  if (menu === 'universities') {
    const names = [...new Set(forSale.map(b => b.university).filter(u => u && !/school/i.test(u)))]
      .sort((a, b) => countBy('university', b) - countBy('university', a) || a.localeCompare(b));
    heading = t('UNIVERSITIES'); items = names.map(n => [n, n, countBy('university', n)]); pick = names[index] || names[0];
    const subjects = state.categories.filter(c => forSale.some(b => b.university === pick && b.category === c.id));
    middleHeading = t('SUBJECTS'); middle = subjects.map(c => megaLink(exploreLink({ university: pick, category: c.id }), t(c.name))).join('');
    allLink = exploreLink({ university: '1' }); allLabel = t('See all university books');
    feature = forSale.find(b => b.university === pick && b.featured) || forSale.find(b => b.university === pick);
  } else if (menu === 'condition') {
    const names = Object.keys(CONDITION_INFO);
    heading = t('CONDITION'); items = names.map(n => [n, conditionText(n), countBy('condition', n)]); pick = names[index] || names[0];
    const subjects = state.categories.filter(c => forSale.some(b => b.condition === pick && b.category === c.id));
    middleHeading = t('WHAT IT MEANS');
    middle = `<p class="mega-note">${esc(t(CONDITION_INFO[pick]))}</p>${subjects.map(c => megaLink(exploreLink({ condition: pick, category: c.id }), t(c.name))).join('')}`;
    allLink = exploreLink({ condition: pick }); allLabel = t('See all “{condition}” books', { condition: conditionText(pick) });
    feature = forSale.find(b => b.condition === pick && b.featured) || forSale.find(b => b.condition === pick);
  } else {
    const names = Object.keys(LEVEL_CLASSES);
    heading = t('LEVELS'); items = names.map(n => [n, levelText(n), countBy('level', n)]); pick = names[index] || names[0];
    middleHeading = t('CLASSES'); middle = LEVEL_CLASSES[pick].map(c => megaLink(exploreLink({ level: pick }), t(c))).join('');
    allLink = exploreLink({ level: pick }); allLabel = t('See all {level} books', { level: levelText(pick) });
    feature = forSale.find(b => b.level === pick) || forSale.find(b => b.featured);
  }
  feature = feature || forSale[0];
  const list = items.map(([value, label, count], i) => `<button type="button" class="mega-level mega-pick ${value === pick ? 'selected' : ''}" data-action="mega-pick" data-menu="${menu}" data-index="${i}">${esc(label)}<small>${count}</small>${value === pick ? '<i class="bi bi-arrow-right"></i>' : ''}</button>`).join('')
    || `<p class="mega-note">${t('No books yet.')}</p>`;
  return `<div class="mega-column mega-level-column"><div class="mega-heading">${heading} <span>${pad(items.length)}</span></div><div class="mega-level-list">${list}</div></div>
  <div class="mega-column mega-class-column"><div class="mega-heading">${middleHeading}</div><div class="mega-class-list">${middle || `<p class="mega-note">${t('No books here yet.')}</p>`}</div><a class="mega-all-levels" href="${allLink}" data-route="${allLink}">${esc(allLabel)} <i class="bi bi-arrow-right"></i></a></div>
  ${feature ? `<a class="mega-feature" href="#/book/${esc(feature.id)}" data-route="#/book/${esc(feature.id)}"><div class="mega-feature-cover">${coverArt(feature, 'mega-cover')}</div><div class="mega-feature-copy"><span>${t('TEXTBOOK OF THE MONTH')}</span><b>${esc(feature.title)}</b><small>${esc(t('by {author}', { author: feature.author }))}</small><strong>${money(feature.price)}</strong></div></a>` : ''}`;
}

/* ---------------------------------------------------------------------
 * Header + footer
 * ------------------------------------------------------------------- */

/** EN | SQ switch and the sun/moon button (saved in cookies by prefs.save — Java 7). */
function preferenceSwitches(cls = '') {
  const lang = getLang();
  return `<div class="pref-switches ${cls}">
    <button type="button" class="lang-toggle" data-action="lang-toggle" aria-label="${esc(t('Switch language (English / Albanian)'))}"><span class="${lang === 'en' ? 'is-active' : ''}">EN</span><span class="${lang === 'sq' ? 'is-active' : ''}">SQ</span></button>
    <button type="button" class="nav-icon-button theme-toggle" data-action="theme-toggle" aria-label="${esc(t('Switch between light and dark mode'))}"><i class="bi bi-moon-stars theme-icon-to-dark"></i><i class="bi bi-sun theme-icon-to-light"></i></button>
  </div>`;
}

export function header(state) {
  const user = person(state, state.currentUserId);
  const logged = Boolean(state.currentUserId);
  const open = openOrders(state).length;
  const mobile = `${menuItems(state, 'mobile').map(item => menuLink(item, item.id === 'register' ? 'mobile-register' : '')).join('')}${logged ? `<button type="button" class="mobile-logout" data-action="logout"><i class="bi bi-box-arrow-right"></i>${t('Log out')}</button>` : ''}${preferenceSwitches('mobile-prefs')}`;
  const account = logged
    ? `<div class="profile-menu-wrap"><button class="profile-menu-trigger" data-action="profile-menu" aria-label="${esc(t('Your account'))}"><span class="avatar avatar-${esc(user.color)}">${esc(user.initials)}</span></button>
        <div class="profile-popover" id="profile-popover"><div class="popover-user"><b>${esc(user.name)}</b><small>${esc(user.university)}</small></div>
        ${menuItems(state, 'account').map(item => menuLink(item)).join('')}<button data-action="logout"><i class="bi bi-box-arrow-right"></i> ${t('Sign out')}</button></div></div>`
    : pageLink('#/login', '<i class="bi bi-person"></i>', 'nav-icon-button account-icon');
  const notices = `<div class="notifications-popover" id="notifications-popover"><div class="popover-heading"><b>${t('Notifications')}</b><span class="unread-dot"></span></div>
    ${logged ? `<button data-action="notice-orders"><i class="bi bi-bag-check"></i><span><b>${t('Your orders')}</b><small>${esc(open ? plural(open, '{n} order needs your attention.', '{n} orders need your attention.') : t('Purchases and sales, all in one place.'))}</small></span><i class="bi bi-arrow-up-right"></i></button>
    <button data-action="notice-listing"><i class="bi bi-book"></i><span><b>${t('Your bookshelf is waiting')}</b><small>${t('Add another title to your Echoo store.')}</small></span><i class="bi bi-arrow-up-right"></i></button>` : ''}</div>`;
  return `<header class="topbar reference-header">
    <a class="brand reference-brand" href="#/" data-route="#/" aria-label="${esc(t('Echoo home'))}"><span class="brand-crest" aria-hidden="true">E</span><span class="brand-text"><span class="brand-wordmark">Echoo<span>.</span></span></span></a>
    <nav class="desktop-nav reference-nav" aria-label="${esc(t('Main navigation'))}">
      <button class="levels-trigger mega-trigger" data-action="mega-toggle" data-menu="levels" aria-expanded="false" aria-controls="mega-menu">${t('LEVELS')}</button>
      ${pageLink('#/categories', t('SUBJECTS'), 'nav-subjects')}
      <button class="levels-trigger mega-trigger" data-action="mega-toggle" data-menu="universities" aria-expanded="false" aria-controls="mega-menu">${t('UNIVERSITIES')}</button>
      <button class="levels-trigger mega-trigger" data-action="mega-toggle" data-menu="condition" aria-expanded="false" aria-controls="mega-menu">${t('CONDITION')}</button>
    </nav>
    <div class="topbar-actions">
      ${preferenceSwitches('header-prefs')}
      <button class="nav-icon-button" data-action="focus-search" aria-label="${esc(t('Search'))}"><i class="bi bi-search"></i></button>
      <button class="nav-icon-button notification-trigger" data-action="notifications" aria-label="${esc(t('Notifications'))}"><i class="bi bi-bell"></i>${state.notices?.length || open ? '<i class="notification-dot"></i>' : ''}</button>
      <button class="nav-icon-button bag-button" data-action="bag-open" aria-label="${esc(t('My orders'))}"><i class="bi bi-bag"></i>${open ? `<span class="nav-count">${open}</span>` : ''}</button>
      ${pageLink('#/favorites', '<i class="bi bi-bookmark"></i>', 'nav-icon-button favorite-nav-icon')}
      <button class="sell-pill" data-action="header-sell">${t('Sell a book')} <i class="bi bi-arrow-right"></i></button>
      ${account}
      <button class="mobile-menu-trigger" data-action="mobile-menu" aria-expanded="false" aria-label="${esc(t('Open navigation'))}"><i class="bi bi-list"></i></button>
    </div>
    <div class="mega-menu" id="mega-menu" aria-hidden="true">${megaMenu(state, 'levels', 0)}</div>
    <div class="mobile-nav-panel">${mobile}</div>
    ${notices}
  </header>`;
}

/**
 * The cookie banner (Java 7). Shown until the visitor answers; "Cookie
 * settings" in the footer opens it again. The answer goes to prefs.save,
 * which stores it in the echoo_cookies cookie.
 */
export function cookieBanner(choice) {
  return `<div class="cookie-banner-inner">
    <span class="cookie-art" aria-hidden="true"><i class="cookie-drawing"></i></span>
    <div class="cookie-copy">
      <span class="eyebrow">${t('A small note')}</span>
      <h2 id="cookie-title">${t('Cookies with your <em>coffee?</em>')}</h2>
      <p>${t('Echoo uses a few small cookies to keep you signed in and to remember your language and light or dark mode. No ads, no tracking.')}</p>
      <div class="cookie-actions">
        <button type="button" class="btn btn-primary-echoo" data-action="cookies-accept">${t('Accept cookies')}</button>
        <button type="button" class="btn btn-outline-echoo" data-action="cookies-essential">${t('Only essentials')}</button>
      </div>
      ${choice ? `<small class="cookie-current">${t(choice === 'all' ? 'Right now: all cookies are accepted.' : 'Right now: only essential cookies.')}</small>` : ''}
    </div>
    ${choice ? `<button type="button" class="cookie-close" data-action="cookies-close" aria-label="${esc(t('Close'))}"><i class="bi bi-x-lg"></i></button>` : ''}
  </div>`;
}

export function footer() {
  return `<footer class="site-footer">
    <div class="footer-main">
      <div class="footer-brand-block">
        <a class="brand crest-brand" href="#/" data-route="#/"><span class="brand-crest" aria-hidden="true">E</span><span class="brand-text"><span class="brand-wordmark">Echoo<span>.</span></span><small>${t('EVERY BOOK HAS ANOTHER STORY')}</small></span></a>
        <p>${t('Better books, brighter semesters.')}<br>${t('Pass your next read along.')}</p>
        <div class="social-links"><a href="#/about" aria-label="Instagram"><i class="bi bi-instagram"></i></a><a href="#/about" aria-label="TikTok"><i class="bi bi-tiktok"></i></a><a href="#/about" aria-label="LinkedIn"><i class="bi bi-linkedin"></i></a></div>
      </div>
      <div class="footer-column"><b>${t('DISCOVER')}</b>${pageLink('#/explore', t('Explore books'))}${pageLink('#/categories', t('Browse categories'))}${pageLink('#/how-it-works', t('How it works'))}</div>
      <div class="footer-column"><b>${t('ABOUT ECHOO')}</b>${pageLink('#/about', t('Our story'))}<a href="mailto:hello@echoo.example">${t('Contact us')}</a>${pageLink('#/how-it-works', t('Frequently asked questions'))}</div>
      <div class="footer-column"><b>${t('THE SMALL PRINT')}</b><a href="#/about" data-route="#/about">${t('Privacy policy')}</a><a href="#/about" data-route="#/about">${t('Terms of use')}</a><button type="button" class="footer-link-button" data-action="cookie-settings">${t('Cookie settings')}</button><span>${t('Payments on Echoo are a demo — no real money moves.')}</span></div>
    </div>
    <div class="footer-ornament" aria-hidden="true"><span>❦</span></div>
    <div class="footer-bottom"><span>© 2026 ECHOO · ${t('PHP + MYSQL BACKEND')}</span><span>${t('MADE FOR STUDENTS, PASSED BETWEEN THEM')} <i class="bi bi-heart-fill"></i></span></div>
  </footer>`;
}

export function categoryCard(category, count = category.count) {
  const href = `#/explore?category=${encodeURIComponent(category.id)}`;
  return `<a class="category-tile" href="${href}" data-route="${href}"><span class="category-icon"><i class="bi ${esc(category.icon)}"></i></span><span class="category-number">${pad(count)}</span><b>${esc(t(category.name))}</b><small>${esc(plural(count, '{n} book', '{n} books'))} <i class="bi bi-arrow-up-right"></i></small></a>`;
}

function heading(eyebrow, title, text = '', action = '') {
  return `<div class="section-heading"><div><span class="eyebrow">${eyebrow}</span><h2>${title}</h2>${text ? `<p>${text}</p>` : ''}</div>${action}</div>`;
}

function emptyState(icon, title, text = '', action = '') {
  return `<div class="empty-state"><span class="empty-icon"><i class="bi ${icon}"></i></span><h3>${title}</h3>${text ? `<p>${text}</p>` : ''}${action}</div>`;
}

function bookGrid(books, state, options) {
  return books.length
    ? `<div class="book-grid">${books.map(book => bookCard(book, state, options)).join('')}</div>`
    : emptyState('bi-book', t('No books found just yet.'), t('Try a different search, or come back for the next chapter.'), pageLink('#/explore', `${t('Browse all books')} <i class="bi bi-arrow-right"></i>`, 'text-link'));
}

/* ---------------------------------------------------------------------
 * Home
 * ------------------------------------------------------------------- */

export function homeView(state) {
  // Everything on the home page comes from the real data PHP sends.
  const forSale = state.books.filter(book => book.status !== 'Sold');
  const users = state.users.filter(user => user.role !== 'admin');
  const sold = state.books.filter(book => book.status === 'Sold').length;
  const spineColors = ['spine-navy', 'spine-teal', 'spine-charcoal', 'spine-blue', 'spine-ink', 'spine-dark', 'spine-rust', 'spine-terracotta'];
  const spineHeights = [78, 94, 70, 100, 82, 88, 72, 96, 84, 98, 74, 91, 80, 95, 73, 87, 90, 76];
  // The shelf repeats the books for sale so it always fills the width; the last three lean.
  const shelfCount = forSale.length ? Math.max(28, forSale.length) : 0;
  const shelf = Array.from({ length: shelfCount }, (_, i) => forSale[i % forSale.length]);
  const month = forSale.find(book => book.featured && book.level === 'Bachelor') || forSale.find(book => book.featured) || forSale[0];
  const featured = forSale.filter(book => book.featured).slice(0, 4);
  const latest = [...forSale].filter(book => !featured.includes(book)).sort((a, b) => new Date(b.date) - new Date(a.date)).slice(0, 4);
  const levels = [
    ['Elementary (1–5)', 'Elementary', 'Grade 1 · Grades 2–3 · Grades 4–5'],
    ['Lower Secondary (6–9)', 'Lower secondary', 'Grades 6–7 · Grades 8–9 · Workbooks'],
    ['High School (10–12)', 'High school', 'Grade 10 · Grade 11 · Grade 12'],
    ['Bachelor', 'Bachelor', 'Year 1 · Year 2 · Year 3'],
    ['Master', 'Master', 'Coursework · Research methods · Thesis'],
    ['Doctorate', 'Doctorate', 'Methodology · Dissertation · Academic writing'],
  ];
  const stats = [[forSale.length, t('BOOKS FOR SALE')], [users.length, t('STUDENTS ON ECHOO')], [sold, t('BOOKS PASSED ON')], [6, t('LEARNING LEVELS')]];
  const shelfHtml = shelf.map((book, index) => `<a class="shelf-book shelf-spine ${spineColors[index % spineColors.length]} ${index >= shelf.length - 3 ? 'lean-spine' : ''}" style="--spine-height:${spineHeights[index % spineHeights.length]}%;--i:${index}" href="#/book/${esc(book.id)}" data-route="#/book/${esc(book.id)}" aria-label="${esc(book.title)}, ${money(book.price)}">
      <span class="shelf-book-title spine-title">${esc(book.title)}</span><small class="shelf-book-author">${esc(String(book.author).split(' ').slice(-1)[0]).toUpperCase()}</small>
      <span class="spine-tip" aria-hidden="true"><span class="spine-tip-cover">${book.image ? `<img src="${esc(book.image)}" alt="" loading="lazy">` : `<i>${esc(book.title.split(':')[0])}</i>`}</span>
        <span class="spine-tip-body"><small>${t('JUST ADDED')}</small><b>${esc(book.title)}</b><span>${esc(t('by {author}', { author: book.author }))}</span><span class="spine-tip-foot"><span>${money(book.price)}</span><span>${esc(conditionText(book.condition))}</span></span></span></span>
    </a>`).join('');
  return `<main class="home-page">
<section class="home-hero" data-reveal>
  <div class="home-hero-copy"><span class="eyebrow">${t('THE STUDENT MARKETPLACE')}</span><h1>${t('The textbooks you need, from your first class through <em>your doctorate.</em>')}</h1></div>
  <div class="home-hero-tools">
    <p>${t('Buy from students like you, or sell the books left on your shelf. No commission, no middlemen — you save money and keep good books in circulation.')}</p>
    <form class="hero-search reference-search" data-form="search"><i class="bi bi-search"></i><input id="hero-search-input" name="q" placeholder="${esc(t('Search title, author, or university'))}" autocomplete="off" aria-label="${esc(t('Search books'))}"><button type="submit">${t('Search')} <i class="bi bi-arrow-right"></i></button></form>
    <div class="home-hero-links">${buttonRoute('/explore', `${t('Browse textbooks')} <i class="bi bi-arrow-right"></i>`, 'btn btn-primary-echoo dark-browse-button')}<button type="button" class="underline-link" data-action="header-sell">${t('Sell a book')}</button></div>
  </div>
</section>
${shelf.length ? `<section class="home-shelf" aria-label="${esc(t('Books on the Echoo shelf'))}">
  <div class="home-shelf-track" data-shelf>${shelfHtml}</div>
  <div class="home-shelf-caption"><span>${t('JUST ADDED')}</span><em class="hover-hint">${t('Hover over a book to see it')}</em><em class="touch-hint">${t('Swipe the shelf, tap a book')}</em><span>${esc(plural(forSale.length, '{n} BOOK', '{n} BOOKS'))}</span></div>
</section>` : ''}
<section class="section-wrap levels-home" data-reveal>
  ${heading(t('LEVELS'), t('From first grade <em>to doctorate.</em>'), '', pageLink('#/explore', `${t('All textbooks')} <i class="bi bi-arrow-right"></i>`, 'text-link'))}
  <div class="levels-grid">${levels.map(([value, label, sub], i) => {
    const count = state.books.filter(book => book.level === value && book.status !== 'Sold').length;
    const href = `#/explore?level=${encodeURIComponent(value)}`;
    return `<a class="level-card" href="${href}" data-route="${href}"><span class="level-number">${pad(i + 1)}</span><i class="bi bi-arrow-up-right"></i><h3>${esc(t(label))}</h3><p>${esc(sub.split(' · ').map(part => t(part)).join(' · '))}</p><small>${esc(plural(count, '{n} book', '{n} books'))}</small></a>`;
  }).join('')}</div>
  <div class="subject-chips"><span>${t('OR BY SUBJECT')}</span>${state.categories.slice(0, 6).map(c => pageLink(`#/explore?category=${encodeURIComponent(c.id)}`, esc(t(c.name)))).join('')}</div>
</section>
${month ? `<section class="featured-book-feature" data-reveal>
  <div class="feature-heading"><span class="eyebrow">${t('A BOOK OF THE MONTH')}</span><span class="feature-index">${t('A SECOND CHAPTER PICK')}</span></div>
  <div class="featured-book-layout">
    <button class="book-demo" data-action="book-open" aria-label="${esc(t('Open the featured book'))}" aria-pressed="false"><span class="book-demo-shadow"></span><span class="book-demo-object"><span class="book-demo-cover"><small>ECHOO · STUDENT EDITION</small><i class="bi bi-book-half"></i><b>${esc(month.title.split(':')[0])}</b><span>${esc(month.author).toUpperCase()}</span></span><span class="book-demo-pages"><span><b>${t('DESCRIPTION')}</b><p>${esc(month.description.slice(0, 110))}${month.description.length > 110 ? '…' : ''}</p><small>· · ·</small></span><span><b>${esc((month.level ? levelText(month.level) : categoryName(state, month.category)).toUpperCase())}</b><p>${esc(conditionText(month.condition))}</p><small>02</small></span></span></span><span class="book-demo-hint"><i class="bi bi-arrow-repeat"></i> ${t('Click to open the book')}</span></button>
    <div class="featured-book-copy"><span class="eyebrow rust-eyebrow">${t('TEXTBOOK OF THE MONTH')} <i></i></span><h2>${esc(categoryName(state, month.category))},<br><em>${t('for a fair price.')}</em></h2><p>${esc(month.description)}</p><div class="feature-rule"></div><h3>${esc(month.title)}</h3>
      <div class="featured-book-meta"><div><span>${esc(t('by {author}', { author: month.author }))}</span><small><i></i> ${esc(conditionText(month.condition))}</small></div><b>${money(month.price)}</b></div>
      <a class="feature-book-link" href="#/book/${esc(month.id)}" data-route="#/book/${esc(month.id)}">${t('See the book')} <i class="bi bi-arrow-right"></i></a></div>
  </div>
</section>` : ''}
<section class="section-wrap category-home" data-reveal>${heading(t('A SHELF FOR EVERY SUBJECT'), t('Find your <em>field.</em>'), t('From first lessons to advanced research.'), pageLink('#/categories', `${t('Explore all subjects')} <i class="bi bi-arrow-up-right"></i>`, 'text-link'))}<div class="category-grid">${state.categories.slice(0, 6).map(category => categoryCard(category)).join('')}</div></section>
${featured.length ? `<section class="section-wrap feature-home" data-reveal>${heading(t('WELL-LOVED, READY TO GO'), t('Readers’ <em>favorites.</em>'), t('Textbooks with another semester in them.'), pageLink('#/explore', `${t('Browse all books')} <i class="bi bi-arrow-up-right"></i>`, 'text-link'))}${bookGrid(featured, state)}</section>` : ''}
${latest.length ? `<section class="section-wrap recent-home" data-reveal>${heading(t('FRESH OFF THE SHELF'), t('Recently <em>added.</em>'), t('New listings from students around the campus.'), pageLink('#/explore?sort=recent', `${t('See new arrivals')} <i class="bi bi-arrow-up-right"></i>`, 'text-link'))}${bookGrid(latest, state)}</section>` : ''}
<section class="how-home" id="how-it-works" data-reveal>
  <div class="how-intro"><span class="eyebrow">${t('THREE STEPS, ONE GOOD BOOK')}</span><h2>${t('Read it.<br><em>Pass it on.</em>')}</h2><p>${t('Every book sold to another student stays in circulation and saves money for both of you.')}</p>${buttonRoute('/how-it-works', `${t('How Echoo works')} <i class="bi bi-arrow-up-right"></i>`, 'btn btn-outline-echoo')}</div>
  <div class="how-steps">
    <article><span>01</span><i class="bi bi-search"></i><h3>${t('Find your textbook')}</h3><p>${t('Search by title, author, subject or university, and filter by price and condition.')}</p></article>
    <article><span>02</span><i class="bi bi-credit-card-2-front"></i><h3>${t('Check out in a minute')}</h3><p>${t('Pay by card, or reserve the book and pay the seller in cash when you meet.')}</p></article>
    <article><span>03</span><i class="bi bi-book-half"></i><h3>${t('Pick it up or get it delivered')}</h3><p>${t('Collect it at a campus pickup point, or have it delivered for a small fee.')}</p></article>
  </div>
</section>
<section class="stats-strip" data-reveal>${stats.map(([number, label]) => `<div><strong data-count="${Number(number) || 0}">${number}</strong><span>${label}</span></div>`).join('')}</section>
<section class="seller-panel" data-reveal><div><span class="eyebrow">${t('FOR SELLERS')}</span><h2>${t('The book you no longer need is <em>the book someone else needs.</em>')}</h2><p>${t('Publish a listing in two minutes: photos, title, price and condition. Students buy it straight from the book page.')}</p><div class="seller-panel-actions"><button type="button" class="btn seller-panel-primary" data-action="header-sell">${t('Sell a book')} <i class="bi bi-arrow-right"></i></button><a class="underline-link light" href="#/seller/listings" data-route="#/seller/listings">${t('See my listings')}</a></div></div><i class="bi bi-book-half seller-panel-mark" aria-hidden="true"></i></section>
</main>`;
}

/* ---------------------------------------------------------------------
 * Explore + categories
 * ------------------------------------------------------------------- */

/** Explore banner: the title says what is filtered, chips let you remove each filter. */
function exploreBanner(state, filters) {
  let title = t('Find the book<br>for your <em>next big idea.</em>');
  let text = t('Great books, fair prices, and a student who has already loved them once.');
  if (filters.q) { title = t('Results for <em>“{q}”.</em>', { q: esc(filters.q) }); text = t('Searching titles, authors, ISBNs, courses and universities.'); }
  else if (filters.university === '1') { title = t('Books from <em>universities.</em>'); text = t('Bachelor, master and doctorate books from university students.'); }
  else if (filters.university) { title = t('Books from <em>{name}.</em>', { name: esc(filters.university) }); text = t('Listed by students of this university.'); }
  else if (filters.condition) { title = t('Books in <em>{condition}</em> condition.', { condition: esc(conditionText(filters.condition)) }); text = t(CONDITION_INFO[filters.condition] || ''); }
  else if (filters.level) { title = t('Books for <em>{level}.</em>', { level: esc(levelText(filters.level)) }); text = t('From the first lesson to the final exam.'); }
  else if (filters.category) { title = t('Books in <em>{subject}.</em>', { subject: esc(categoryName(state, filters.category)) }); text = t('Every subject has another story.'); }
  const labels = {
    q: v => `“${v}”`, category: v => categoryName(state, v), condition: v => conditionText(v),
    university: v => (v === '1' ? t('Universities only') : v), program: v => v, level: v => levelText(v),
    min: v => t('From {price}', { price: money(v) }), max: v => t('Up to {price}', { price: money(v) }),
  };
  const chips = Object.keys(labels).filter(key => filters[key]).map(key => {
    const rest = new URLSearchParams();
    for (const k of Object.keys(labels)) if (k !== key && filters[k]) rest.set(k, filters[k]);
    if (filters.sort && filters.sort !== 'recent') rest.set('sort', filters.sort);
    const href = `#/explore${rest.size ? `?${rest}` : ''}`;
    const label = labels[key](filters[key]);
    return `<a class="filter-chip" href="${href}" data-route="${href}" aria-label="${esc(t('Remove filter {name}', { name: label }))}">${esc(label)} <i class="bi bi-x"></i></a>`;
  }).join('');
  return `<h1>${title}</h1><p>${esc(text)}</p>${chips ? `<div class="filter-chips">${chips}</div>` : ''}`;
}

export function exploreView(state, params = new URLSearchParams(), results = {}) {
  const filters = { q: params.get('q') || '', category: params.get('category') || '', condition: params.get('condition') || '', university: params.get('university') || '', program: params.get('program') || '', level: params.get('level') || '', min: params.get('min') || '', max: params.get('max') || '', sort: params.get('sort') || 'recent' };
  // Search, filters and sorting are done by PHP + MySQL (books.search). This template only shows the result.
  const books = results.books || [];
  const option = (value, label, selected) => `<option value="${esc(value)}" ${selected ? 'selected' : ''}>${esc(label)}</option>`;
  const sorts = [['recent', 'Recently added'], ['price_asc', 'Price: low to high'], ['price_desc', 'Price: high to low'], ['title', 'Title A–Z']];
  return `<main class="browse-page">
  <section class="page-banner"><div><span class="eyebrow">${t('THE ECHOO BOOKSHELF')}</span>${exploreBanner(state, filters)}</div><div class="banner-note"><i class="bi bi-bookmark-heart"></i><span>${t('Every listing is a chance<br>to read a little more.')}</span></div></section>
  <form class="explore-search" data-form="explore-search"><i class="bi bi-search"></i><input name="q" value="${esc(filters.q)}" placeholder="${esc(t('Search by title, author, ISBN, or course'))}" aria-label="${esc(t('Search books'))}"><button type="submit">${t('Search books')} <i class="bi bi-arrow-right"></i></button></form>
  <div class="browse-layout">
    <aside class="filter-sidebar">
      <div class="filter-title"><div><span class="eyebrow">${t('MAKE IT YOURS')}</span><h2>${t('Filters')}</h2></div><button class="filter-reset" data-action="reset-filters">${t('Clear all')}</button></div>
      <button type="button" class="filter-toggle" data-action="toggle-filters" aria-expanded="false"><i class="bi bi-sliders"></i> ${t('Show filters')}</button>
      <form data-form="filters">
        <label class="filter-label">${t('Subject')}<select name="category"><option value="">${t('All subjects')}</option>${state.categories.map(cat => option(cat.id, t(cat.name), filters.category === cat.id)).join('')}</select></label>
        <label class="filter-label">${t('Condition')}<select name="condition"><option value="">${t('Any condition')}</option>${['New', 'Like New', 'Good', 'Acceptable'].map(c => option(c, conditionText(c), filters.condition === c)).join('')}</select></label>
        <label class="filter-label">${t('University')}<select name="university"><option value="">${t('Any university')}</option>${(results.universities || []).map(u => option(u, u, filters.university === u)).join('')}</select></label>
        <label class="filter-label">${t('Study program')}<select name="program"><option value="">${t('Any program')}</option>${(results.programs || []).map(p => option(p, p, filters.program === p)).join('')}</select></label>
        <div class="filter-label">${t('Price range (€)')}<div class="price-range-fields"><input type="number" name="min" min="0" placeholder="${esc(t('Min'))}" value="${esc(filters.min)}" aria-label="${esc(t('Minimum price'))}"><span>${t('to')}</span><input type="number" name="max" min="0" placeholder="${esc(t('Max'))}" value="${esc(filters.max)}" aria-label="${esc(t('Maximum price'))}"></div></div>
        <button class="btn btn-primary-echoo w-100" type="submit">${t('Apply filters')} <i class="bi bi-arrow-right"></i></button>
      </form>
      <div class="subject-quicklinks"><span class="eyebrow">${t('POPULAR SUBJECTS')}</span>${state.categories.slice(0, 5).map(cat => pageLink(`#/explore?category=${cat.id}`, `${esc(t(cat.name))} <small>${cat.count}</small>`)).join('')}</div>
    </aside>
    <section class="browse-results">
      <div class="results-toolbar"><div><span class="eyebrow">${esc(plural(books.length, '{n} BOOK FOR YOUR NEXT CHAPTER', '{n} BOOKS FOR YOUR NEXT CHAPTER'))}</span><h2>${filters.q ? esc(t('Results for “{q}”', { q: filters.q })) : t('The student bookshelf')}</h2></div>
        <label class="sort-label">${t('Sort by')}<select name="sort" data-change="sort-books">${sorts.map(([value, label]) => option(value, t(label), filters.sort === value)).join('')}</select></label></div>
      ${bookGrid(books, state, { details: true })}
    </section>
  </div>
</main>`;
}

export function categoriesView(state) {
  return `<main class="section-wrap category-page">
    ${heading(t('ONE BOOK, ONE SUBJECT AT A TIME'), t('Browse by <em>subject.</em>'), t('Find your next read in the field you are studying — or the one you are curious about.'))}
    <div class="category-grid category-grid-full">${state.categories.map(cat => categoryCard(cat, state.books.filter(b => b.category === cat.id && b.status !== 'Sold').length)).join('')}</div>
    <section class="category-bottom-note"><i class="bi bi-book-half"></i><div><b>${t('Looking for a subject we missed?')}</b><span>${t('Start with a search. Books have a way of finding their own shelf.')}</span></div>${pageLink('#/explore', `${t('Search all books')} <i class="bi bi-arrow-right"></i>`, 'text-link')}</section>
  </main>`;
}

/* ---------------------------------------------------------------------
 * Book page
 * ------------------------------------------------------------------- */

export function detailsView(state, bookId) {
  const book = state.books.find(b => b.id === bookId);
  if (!book) return `<main class="section-wrap">${emptyState('bi-question-circle', t('We couldn’t find that book.'), '', pageLink('#/explore', `${t('Back to the bookshelf')} <i class="bi bi-arrow-right"></i>`, 'text-link'))}</main>`;
  const seller = person(state, book.sellerId);
  const liked = (state.favorites[state.currentUserId] || []).includes(book.id);
  const similar = state.books.filter(b => b.id !== book.id && b.category === book.category && b.status === 'Available').slice(0, 4);
  const own = state.currentUserId === book.sellerId;
  const checkout = `/checkout/${encodeURIComponent(book.id)}`;
  const action = own
    ? buttonRoute(`#/seller/edit/${book.id}`, `${t('Edit your listing')} <i class="bi bi-pencil"></i>`)
    : book.status === 'Available'
      ? buttonRoute(state.currentUserId ? checkout : `/login?next=${encodeURIComponent(checkout)}`, `${t('Buy now')} · ${money(book.price)} <i class="bi bi-bag-check"></i>`, 'btn-primary-echoo buy-now-button')
      : buttonRoute('#/explore', `${t('Browse other books')} <i class="bi bi-search"></i>`);
  const saving = Math.max(0, book.originalPrice - book.price);
  return `<main class="detail-page">
  <div class="detail-breadcrumb">${pageLink('#/explore', t('Explore books'))}<i class="bi bi-chevron-right"></i>${pageLink(`#/explore?category=${book.category}`, esc(categoryName(state, book.category)))}<i class="bi bi-chevron-right"></i><span>${esc(book.title)}</span></div>
  <section class="product-layout">
    <div class="product-art-stage" data-product-book="${esc(book.id)}">${coverArt(book, 'product-cover')}
      ${book.images?.length > 1 ? `<div class="product-thumbnails">${book.images.map((image, index) => `<button class="${index === 0 ? 'active' : ''}" data-action="gallery-image" data-id="${esc(book.id)}" data-index="${index}" aria-label="${esc(t('View photo {n}', { n: index + 1 }))}"><img src="${esc(image)}" alt=""></button>`).join('')}</div>` : ''}
      <span class="product-stage-caption">${t('ANOTHER STUDENT’S CHAPTER, READY FOR YOURS.')}</span>
      <button class="product-favorite ${liked ? 'is-saved' : ''}" data-action="favorite" data-id="${esc(book.id)}"><i class="bi ${liked ? 'bi-bookmark-heart-fill' : 'bi-bookmark-heart'}"></i> ${liked ? t('Saved to favorites') : t('Add to favorites')}</button>
    </div>
    <div class="product-info">
      <div class="product-kickers"><span class="eyebrow">${esc(categoryName(state, book.category))}</span><span class="condition-pill">${esc(conditionText(book.condition))}</span>${book.status !== 'Available' ? `<span class="availability-pill ${book.status.toLowerCase()}">${esc(statusText(book.status))}</span>` : ''}</div>
      <h1>${esc(book.title)}</h1>
      <p class="product-author">${esc(t('by {author}', { author: book.author }))}</p>
      <div class="product-price">${money(book.price)} <span>${book.originalPrice ? esc(t('Original price {price}', { price: money(book.originalPrice) })) : ''}</span></div>
      ${saving > 0 ? `<div class="saving-note"><i class="bi bi-stars"></i> ${esc(t('Save {amount} compared with the new price', { amount: money(saving) }))}</div>` : ''}
      <p class="product-description">${esc(book.description)}</p>
      <div class="product-specs"><div><span>ISBN</span><b>${esc(book.isbn)}</b></div><div><span>${t('Condition')}</span><b>${esc(conditionText(book.condition))}</b></div><div><span>${t('Listed')}</span><b>${dateText(book.date)}</b></div><div><span>${t('Course')}</span><b>${esc(book.course)}</b></div></div>
      <div class="seller-detail-card"><span class="avatar avatar-${esc(seller.color)} avatar-lg">${esc(seller.initials)}</span><div><span class="eyebrow">${t('YOUR FELLOW STUDENT')}</span><b>${esc(seller.name)}</b><small>${esc(seller.university)}${seller.program ? ` · ${esc(seller.program)}` : ''}</small></div><a href="#/profile/${esc(seller.id)}" data-route="#/profile/${esc(seller.id)}" aria-label="${esc(t('View seller profile'))}"><i class="bi bi-arrow-up-right"></i></a></div>
      <div class="product-actions">${action}${buttonRoute('#/explore', `${t('Back to books')} <i class="bi bi-arrow-left"></i>`, 'btn btn-outline-echoo')}</div>
      <p class="buyer-safety"><i class="bi bi-shield-check"></i> ${t('Pay by card at checkout, or reserve it and pay in cash at a campus pickup point.')}</p>
    </div>
  </section>
  ${similar.length ? `<section class="section-wrap similar-books">${heading(t('STAY IN THE SAME CHAPTER'), t('More in <em>{subject}.</em>', { subject: esc(categoryName(state, book.category)) }), t('Related books from the Echoo community.'), pageLink('#/explore', `${esc(t('All {subject} books', { subject: categoryName(state, book.category) }))} <i class="bi bi-arrow-up-right"></i>`, 'text-link'))}${bookGrid(similar, state)}</section>` : ''}
</main>`;
}

/* ---------------------------------------------------------------------
 * Checkout (demo payment) — the form is sent to order.create
 * ------------------------------------------------------------------- */

const CARD_ICON = { Visa: 'bi-credit-card-2-front', Mastercard: 'bi-credit-card', 'American Express': 'bi-credit-card-fill' };

function radioCard(name, value, checked, icon, title, text) {
  return `<label class="choice-card"><input type="radio" name="${name}" value="${value}" ${checked ? 'checked' : ''}><span class="choice-card-body"><i class="bi ${icon}"></i><span><b>${title}</b><small>${text}</small></span><i class="bi bi-check-circle-fill choice-check"></i></span></label>`;
}

export function checkoutView(state, user, bookId) {
  const book = state.books.find(b => b.id === bookId);
  const back = pageLink('#/explore', `${t('Back to the bookshelf')} <i class="bi bi-arrow-right"></i>`, 'text-link');
  if (!book) return `<main class="section-wrap">${emptyState('bi-question-circle', t('We couldn’t find that book.'), '', back)}</main>`;
  if (book.sellerId === user.id) return `<main class="section-wrap">${emptyState('bi-person-check', t('This is your own listing — you cannot buy it.'), '', buttonRoute(`#/seller/edit/${book.id}`, t('Edit your listing')))}</main>`;
  if (book.status !== 'Available') return `<main class="section-wrap">${emptyState('bi-hourglass-split', t('Someone else just reserved this book. Have a look at similar ones.'), '', pageLink(`#/explore?category=${book.category}`, `${t('See similar books')} <i class="bi bi-arrow-right"></i>`, 'text-link'))}</main>`;
  const seller = person(state, book.sellerId);
  const fee = Number(state.checkout?.deliveryFee ?? 3);
  const points = state.checkout?.pickupPoints || {};
  const year = new Date().getFullYear() % 100;
  return `<main class="checkout-page">
  <div class="detail-breadcrumb">${pageLink('#/explore', t('Explore books'))}<i class="bi bi-chevron-right"></i>${pageLink(`#/book/${book.id}`, esc(book.title))}<i class="bi bi-chevron-right"></i><span>${t('Checkout')}</span></div>
  <div class="checkout-head"><span class="eyebrow">${t('CHECKOUT · STEP BY STEP')}</span><h1>${t('Almost <em>yours.</em>')}</h1><p>${t('Tell us how to reach you, choose how the book gets to you, and pay — it takes about a minute.')}</p></div>
  <div class="demo-banner" role="note"><i class="bi bi-cup-hot"></i><div><b>${t('Demo payment — no real money is charged.')}</b><span>${t('Use the test card 4242 4242 4242 4242 with any future date and any 3-digit code. 4000 0000 0000 0002 shows a declined card. Never enter a real card here.')}</span></div><button type="button" class="btn btn-outline-echoo" data-action="fill-test-card">${t('Use the test card')}</button></div>
  <form class="checkout-layout" data-form="checkout" data-book="${esc(book.id)}" novalidate>
    <div class="checkout-main">
      <section class="form-panel">
        <div class="form-panel-title"><span>01</span><div><h2>${t('Your details')}</h2><p>${t('The seller sees these only after you order.')}</p></div></div>
        <div class="form-fields">
          <label>${t('Full name')} <span>*</span><input name="name" required autocomplete="name" value="${esc(user.name)}"></label>
          <div class="form-two"><label>${t('Email address')} <span>*</span><input name="email" type="email" required autocomplete="email" value="${esc(user.email || '')}"></label>
          <label>${t('Phone')} <span>*</span><input name="phone" type="tel" required autocomplete="tel" inputmode="tel" placeholder="+383 44 123 456"></label></div>
        </div>
      </section>
      <section class="form-panel">
        <div class="form-panel-title"><span>02</span><div><h2>${t('How it gets to you')}</h2><p>${t('Meet on campus for free, or have it delivered.')}</p></div></div>
        <div class="choice-grid">
          ${radioCard('fulfillment', 'pickup', true, 'bi-geo-alt', t('Pick up on campus'), t('Free · meet the seller'))}
          ${radioCard('fulfillment', 'delivery', false, 'bi-truck', t('Delivery to your door'), esc(t('{price} · 1–3 days', { price: money(fee, 2) })))}
        </div>
        <div class="form-fields" data-when="fulfillment=pickup">
          <label>${t('Pickup point')} <span>*</span><select name="pickupPoint">${Object.entries(points).map(([key, label]) => `<option value="${esc(key)}">${esc(label)}</option>`).join('')}</select></label>
        </div>
        <div class="form-fields" data-when="fulfillment=delivery" hidden>
          <label>${t('Street and number')} <span>*</span><input name="address" autocomplete="street-address" placeholder="${esc(t('e.g. Rr. Agim Ramadani 15'))}"></label>
          <div class="form-two"><label>${t('City')} <span>*</span><input name="city" autocomplete="address-level2" placeholder="${esc(t('e.g. Prishtina'))}"></label><label>${t('Postcode')} <span>*</span><input name="postcode" inputmode="numeric" autocomplete="postal-code" placeholder="10000"></label></div>
        </div>
        <div class="form-fields"><label>${t('A note for the seller')}<textarea name="note" rows="2" maxlength="300" placeholder="${esc(t('e.g. I can meet after 14:00.'))}"></textarea></label></div>
      </section>
      <section class="form-panel">
        <div class="form-panel-title"><span>03</span><div><h2>${t('Payment')}</h2><p>${t('Only the card brand and its last 4 digits are saved.')}</p></div></div>
        <div class="choice-grid">
          ${radioCard('method', 'card', true, 'bi-credit-card-2-front', t('Card'), t('Paid now · book marked sold'))}
          ${radioCard('method', 'cash', false, 'bi-cash-coin', t('Cash at pickup'), t('Reserved for you · pay when you meet'))}
        </div>
        <div class="form-fields card-fields" data-when="method=card">
          <label>${t('Name on card')} <span>*</span><input name="cardName" autocomplete="off" value="${esc(user.name)}"></label>
          <label>${t('Card number')} <span>*</span><div class="card-number-field"><input name="cardNumber" inputmode="numeric" autocomplete="off" maxlength="23" placeholder="4242 4242 4242 4242" data-card-number><i class="bi bi-credit-card" data-card-brand></i></div></label>
          <div class="form-two"><label>${t('Expiry (MM / YY)')} <span>*</span><input name="expiry" inputmode="numeric" autocomplete="off" maxlength="7" placeholder="12 / ${pad(year + 2)}" data-card-expiry></label>
          <label>${t('Security code')} <span>*</span><input name="cvc" inputmode="numeric" autocomplete="off" maxlength="4" placeholder="123"></label></div>
        </div>
        <p class="form-note cash-note" data-when="method=cash" hidden><i class="bi bi-info-circle"></i> ${t('The book is reserved for you. Bring the exact amount — the seller marks the order completed when you meet.')}</p>
      </section>
      <p class="form-error" data-error></p>
    </div>
    <aside class="checkout-summary">
      <span class="eyebrow">${t('ORDER SUMMARY')}</span>
      <div class="summary-book">${coverArt(book, 'summary-cover')}<div><b>${esc(book.title)}</b><small>${esc(t('by {author}', { author: book.author }))}</small><span class="condition-pill">${esc(conditionText(book.condition))}</span></div></div>
      <div class="summary-seller"><span class="avatar avatar-${esc(seller.color)}">${esc(seller.initials)}</span><span><small>${t('Sold by')}</small><b>${esc(seller.name)}</b></span></div>
      <dl class="summary-lines">
        <div><dt>${t('Book price')}</dt><dd>${money(book.price, 2)}</dd></div>
        <div><dt>${t('Delivery')}</dt><dd data-summary-fee data-fee="${fee}">${t('Free')}</dd></div>
        <div class="summary-total"><dt>${t('Total')}</dt><dd data-summary-total data-price="${book.price}">${money(book.price, 2)}</dd></div>
      </dl>
      <button class="btn btn-primary-echoo checkout-submit" type="submit" data-label-card="${esc(t('Pay {price}', { price: '{price}' }))}" data-label-cash="${esc(t('Reserve for cash pickup'))}">${esc(t('Pay {price}', { price: money(book.price, 2) }))} <i class="bi bi-lock"></i></button>
      <ul class="summary-trust">
        <li><i class="bi bi-shield-lock"></i> ${t('Your address and phone are stored encrypted (AES-256).')}</li>
        <li><i class="bi bi-credit-card"></i> ${t('Full card numbers and security codes are never stored.')}</li>
        <li><i class="bi bi-arrow-counterclockwise"></i> ${t('The seller can cancel, and the book goes back on the shelf.')}</li>
      </ul>
    </aside>
  </form>
</main>`;
}

/* ---------------------------------------------------------------------
 * Orders — one order (confirmation / receipt) and the list
 * ------------------------------------------------------------------- */

function orderStatusChip(order) {
  return `<span class="status-chip order-status-${order.status.toLowerCase()}">${esc(statusText(order.status))}</span>`;
}

function orderPayment(order) {
  return order.method === 'card'
    ? `${esc(order.cardBrand || t('Card'))} •••• ${esc(order.cardLast4 || '')}`
    : esc(t('Cash at pickup'));
}

function orderHandover(state, order) {
  if (order.fulfillment === 'delivery') {
    const c = order.contact || {};
    return `${esc(t('Delivery'))} · ${esc([c.address, [c.postcode, c.city].filter(Boolean).join(' ')].filter(Boolean).join(', '))}`;
  }
  return `${esc(t('Pickup'))} · ${esc(state.checkout?.pickupPoints?.[order.pickupPoint] || t('Agreed with the seller'))}`;
}

function orderActions(order) {
  const open = order.status === 'Paid' || order.status === 'Pending';
  const buttons = [];
  if (open && order.role === 'seller') {
    buttons.push(`<button class="btn btn-primary-echoo" data-action="order-complete" data-id="${esc(order.id)}"><i class="bi bi-check2-circle"></i> ${t('Mark as handed over')}</button>`);
    buttons.push(`<button class="btn btn-outline-echoo" data-action="order-cancel" data-id="${esc(order.id)}">${t('Cancel order')}</button>`);
  }
  if (order.status === 'Pending' && order.role === 'buyer') {
    buttons.push(`<button class="btn btn-outline-echoo" data-action="order-cancel" data-id="${esc(order.id)}">${t('Cancel reservation')}</button>`);
  }
  buttons.push(`<a class="btn btn-outline-echoo" href="api/receipt.php?ref=${encodeURIComponent(order.reference)}" download><i class="bi bi-file-earmark-pdf"></i> ${t('Download receipt (PDF)')}</a>`);
  return buttons.join('');
}

export function orderView(state, user, orderId, justPlaced = false) {
  const order = (state.orders || []).find(o => o.id === orderId);
  if (!order) return dashShell(state, user, 'orders', emptyState('bi-bag-x', t('That order no longer exists.'), '', buttonRoute('#/orders', t('See all my orders'))), user.role === 'seller' ? 'seller-dashboard' : 'buyer-dashboard');
  const book = state.books.find(b => b.id === order.bookId);
  const buyer = person(state, order.buyerId);
  const seller = person(state, order.sellerId);
  const c = order.contact || {};
  const mine = order.role === 'buyer';
  const title = justPlaced
    ? (order.status === 'Paid' ? t('Thank you, {name}. <em>It’s yours.</em>', { name: esc(user.name.split(' ')[0]) }) : t('Reserved for you, <em>{name}.</em>', { name: esc(user.name.split(' ')[0]) }))
    : mine ? t('Your <em>purchase.</em>') : t('A <em>sale</em> from your shelf.');
  const steps = mine
    ? [['bi-bell', t('The seller is notified'), t('{name} sees your order in “My orders”.', { name: esc(seller.name) })],
       ['bi-geo-alt', order.fulfillment === 'delivery' ? t('Your book is on its way') : t('Meet at the pickup point'), orderHandover(state, order)],
       ['bi-book-half', t('Enjoy the next chapter'), t('When you are done, sell it on Echoo again.')]]
    : [['bi-person-check', t('Contact the buyer'), t('Agree on a time — the details are below.')],
       ['bi-box-seam', order.fulfillment === 'delivery' ? t('Send the book') : t('Hand over the book'), orderHandover(state, order)],
       ['bi-check2-circle', t('Mark it as handed over'), t('The order closes and the book stays sold.')]];
  const content = `<div class="order-page">
  <section class="order-hero ${justPlaced ? 'is-new' : ''}">
    <span class="order-seal" aria-hidden="true"><i class="bi ${order.status === 'Cancelled' ? 'bi-x-lg' : 'bi-check-lg'}"></i></span>
    <div><span class="eyebrow">${esc(t('ORDER {ref}', { ref: order.reference }))} · ${esc(dateTimeText(order.createdAt))}</span><h1>${title}</h1>
    <p>${order.status === 'Paid' ? t('Payment received. The book is marked as sold.') : order.status === 'Pending' ? t('Reserved — pay the seller in cash when you meet.') : order.status === 'Completed' ? t('Handed over. This order is complete.') : t('This order was cancelled. The book went back on the shelf.')}</p></div>
  </section>
  <div class="order-grid">
    <article class="order-receipt">
      <header><span class="brand-crest" aria-hidden="true">E</span><div><b>Echoo</b><small>${t('Receipt')} · ${esc(order.reference)}</small></div>${orderStatusChip(order)}</header>
      <div class="receipt-book">${book ? coverArt(book, 'summary-cover') : '<div class="book-art cover-slate summary-cover"></div>'}<div><b>${esc(order.title)}</b><small>${esc(t('Sold by {name}', { name: seller.name }))} · ${esc(t('Bought by {name}', { name: c.name || buyer.name }))}</small></div></div>
      <dl class="summary-lines">
        <div><dt>${t('Book price')}</dt><dd>${money(order.price, 2)}</dd></div>
        <div><dt>${t('Delivery')}</dt><dd>${order.shipping ? money(order.shipping, 2) : t('Free')}</dd></div>
        <div class="summary-total"><dt>${t('Total')}</dt><dd>${money(order.total, 2)}</dd></div>
        <div><dt>${t('Payment')}</dt><dd>${orderPayment(order)}</dd></div>
        <div><dt>${t('Handover')}</dt><dd>${orderHandover(state, order)}</dd></div>
      </dl>
      <p class="receipt-demo"><i class="bi bi-cup-hot"></i> ${t('This is a demo payment. No real money was charged.')}</p>
      <div class="order-actions">${orderActions(order)}</div>
    </article>
    <aside class="order-side">
      <section class="order-next"><span class="eyebrow">${t('WHAT HAPPENS NEXT')}</span><ol>${steps.map(([icon, head, text]) => `<li><i class="bi ${icon}"></i><span><b>${head}</b><small>${text}</small></span></li>`).join('')}</ol></section>
      ${!mine ? `<section class="order-contact"><span class="eyebrow">${t('BUYER DETAILS · ONLY FOR YOU')}</span><b>${esc(c.name || buyer.name)}</b>
        <a href="tel:${esc(String(c.phone || '').replace(/[^+\d]/g, ''))}"><i class="bi bi-telephone"></i> ${esc(c.phone || '—')}</a>
        <a href="mailto:${esc(c.email || '')}"><i class="bi bi-envelope"></i> ${esc(c.email || '—')}</a>
        ${c.note ? `<p><i class="bi bi-chat-quote"></i> “${esc(c.note)}”</p>` : ''}</section>` : ''}
      <div class="order-links">${buttonRoute('#/orders', `${t('See all my orders')} <i class="bi bi-arrow-right"></i>`, 'btn btn-outline-echoo')}${pageLink('#/explore', `${t('Back to the bookshelf')} <i class="bi bi-arrow-up-right"></i>`, 'text-link')}</div>
    </aside>
  </div>
</div>`;
  return dashShell(state, user, 'orders', content, user.role === 'seller' ? 'seller-dashboard' : 'buyer-dashboard');
}

export function ordersView(state, user, tab = '') {
  const orders = state.orders || [];
  const purchases = orders.filter(o => o.role === 'buyer');
  const sales = orders.filter(o => o.role === 'seller');
  const active = tab === 'sales' || (!tab && user.role === 'seller' && sales.length) ? 'sales' : 'purchases';
  const shown = active === 'sales' ? sales : purchases;
  const tabs = [['purchases', t('Purchases'), purchases.length], ['sales', t('Sales'), sales.length]];
  const row = order => {
    const book = state.books.find(b => b.id === order.bookId);
    const other = person(state, order.role === 'buyer' ? order.sellerId : order.buyerId);
    const href = `#/orders/${encodeURIComponent(order.id)}`;
    return `<article class="order-row">
      <a class="order-row-cover" href="${href}" data-route="${href}">${book ? coverArt(book, 'mini-cover') : '<div class="book-art cover-slate mini-cover"></div>'}</a>
      <div class="order-row-main"><span class="eyebrow">${esc(order.reference)} · ${esc(shortDate(order.createdAt))}</span>
        <a class="order-row-title" href="${href}" data-route="${href}">${esc(order.title)}</a>
        <small>${esc(order.role === 'buyer' ? t('from {name}', { name: other.name }) : t('to {name}', { name: (order.contact || {}).name || other.name }))} · ${orderPayment(order)} · ${orderHandover(state, order)}</small></div>
      <div class="order-row-side">${orderStatusChip(order)}<b>${money(order.total, 2)}</b></div>
      <div class="order-row-actions">${pageLink(href, `${t('View')} <i class="bi bi-arrow-up-right"></i>`, 'text-link')}${orderActions(order).replace(/btn btn-primary-echoo/g, 'btn btn-primary-echoo btn-sm').replace(/btn btn-outline-echoo/g, 'btn btn-outline-echoo btn-sm')}</div>
    </article>`;
  };
  const content = `<div class="dashboard-welcome compact-welcome"><div><span class="eyebrow">${t('EVERY BOOK THAT CHANGED HANDS')}</span><h1>${t('My <em>orders.</em>')}</h1><p>${t('Purchases you made and books you sold, with receipts.')}</p></div>${buttonRoute('#/explore', `${t('Find a book')} <i class="bi bi-arrow-right"></i>`)}</div>
  <div class="listing-tabs">${tabs.map(([id, label, count]) => `<a class="${active === id ? 'active' : ''}" href="#/orders?tab=${id}" data-route="#/orders?tab=${id}">${label}<span>${count}</span></a>`).join('')}</div>
  ${shown.length ? `<div class="order-list">${shown.map(row).join('')}</div>`
    : emptyState('bi-bag', active === 'sales' ? t('No sales yet.') : t('No purchases yet.'), active === 'sales' ? t('When a student buys one of your books, it shows up here.') : t('Find a book and check out — your receipt will wait for you here.'), active === 'sales' ? buttonRoute('#/seller/add', t('Add a book')) : buttonRoute('#/explore', t('Explore books')))}`;
  return dashShell(state, user, 'orders', content, user.role === 'seller' ? 'seller-dashboard' : 'buyer-dashboard');
}

/* ---------------------------------------------------------------------
 * Log in / register / account type
 * ------------------------------------------------------------------- */

/**
 * Suggestions for every "University" field: the list the admin manages
 * (admin.php → Universities). Students can still type a name that is not
 * on it; the server adds it to the list for the admin to check.
 */
const universityOptions = state => `<datalist id="university-options">${(state.universities || []).map(name => `<option value="${esc(name)}"></option>`).join('')}</datalist>`;

export function authView(state, kind = 'login', role = '') {
  const register = kind === 'register';
  const books = ['cover-forest', 'cover-ochre', 'cover-cobalt'].map((color, i) => `<div class="auth-art-book ${color}"><span>ECHOO<br>FIELDNOTES</span><i class="bi bi-book-half"></i><small>VOL. 0${i + 1}</small></div>`).join('');
  const registerFields = `<label>${t('Confirm password')}<input name="confirm" required type="password" minlength="6" autocomplete="new-password" placeholder="${esc(t('Enter your password again'))}"></label>
    <div class="auth-two-fields"><label>${t('University')}<input name="university" required list="university-options" autocomplete="off" placeholder="${esc(t('Your university'))}"></label><label>${t('Faculty')}<input name="faculty" required placeholder="${esc(t('Your faculty'))}"></label></div>${universityOptions(state)}
    <label>${t('Study program')}<input name="program" required placeholder="${esc(t('Your study program'))}"></label>
    <input type="hidden" name="role" value="${esc(role || 'buyer')}">
    <label class="terms-check"><input name="terms" type="checkbox" required><span>${t('I agree to the <a href="#/about" data-route="#/about">Terms of use</a> and <a href="#/about" data-route="#/about">Privacy policy</a>.')}</span></label>`;
  const loginExtras = `<div class="form-between"><label class="remember-check"><input type="checkbox" name="remember"> ${t('Remember me')}</label>${pageLink('#/forgot-password', t('Forgot password?'))}</div>`;
  return `<main class="auth-page">
  <section class="auth-art">
    <a class="brand brand-light crest-brand" href="#/" data-route="#/"><span class="brand-crest" aria-hidden="true">E</span><span class="brand-text"><span class="brand-wordmark">Echoo<span>.</span></span><small>${t('EVERY BOOK HAS ANOTHER STORY')}</small></span></a>
    <div class="auth-art-copy"><span class="eyebrow">${register ? t('A PLACE FOR YOUR NEXT READ') : t('YOUR BOOKSHELF, WAITING')}</span><h1>${register ? t('Pass it on.<br>Pick up a <em>new story.</em>') : t('A good book<br>always knows<br>its <em>next reader.</em>')}</h1><p>${register ? t('A student community built around books that deserve another chance.') : t('Pick up where you left off. Your next favorite is one page away.')}</p></div>
    <div class="auth-art-books">${books}</div><span class="auth-art-foot">${t('EVERY BOOK HAS ANOTHER STORY.')}</span>
  </section>
  <section class="auth-form-side"><div class="auth-form-wrap">
    ${pageLink('#/', `<i class="bi bi-arrow-left"></i> ${t('Back to Echoo')}`, 'auth-back')}
    <div class="auth-form-heading"><span class="eyebrow">${register ? t('CREATE YOUR STUDENT ACCOUNT') : t('THE NEXT CHAPTER STARTS HERE')}</span><h2>${register ? t('Make room for a new chapter.') : t('Welcome back to your shelf.')}</h2><p>${register ? t('Join students sharing textbooks and good ideas.') : t('Log in to buy books, keep your favorites and follow your orders.')}</p></div>
    <form class="auth-form" data-form="${register ? 'register' : 'login'}">
      ${register ? `<label>${t('Full name')}<input name="name" required minlength="2" autocomplete="name" placeholder="${esc(t('e.g. Alex Morgan'))}"></label>` : ''}
      <label>${t('Email address')}<input name="email" required type="email" autocomplete="email" placeholder="you@university.edu" value="${!register && role === 'admin' ? 'admin@echoo.test' : ''}"></label>
      <label>${t('Password')}<div class="password-field"><input name="password" required type="password" minlength="6" autocomplete="${register ? 'new-password' : 'current-password'}" placeholder="${esc(t('At least 6 characters'))}"><button type="button" data-action="toggle-password" aria-label="${esc(t('Show password'))}"><i class="bi bi-eye"></i></button></div></label>
      ${register ? registerFields : loginExtras}
      <p class="form-error" data-error></p>
      <button class="btn btn-primary-echoo auth-submit" type="submit">${register ? t('Create my account') : t('Log in')} <i class="bi bi-arrow-right"></i></button>
    </form>
    <div class="auth-switch">${register ? t('Already have an account?') : t('New to Echoo?')} ${pageLink(register ? '#/login' : '#/account-type', register ? t('Log in') : t('Create an account'))}</div>
    <div class="demo-access"><span>${t('DEMO ACCESS')}</span><button data-action="demo-login" data-role="buyer">${t('Buyer demo')}</button><button data-action="demo-login" data-role="seller">${t('Seller demo')}</button><button data-action="demo-login" data-role="admin">${t('Admin demo')}</button><small>${t('Password:')} <code>echoo123</code></small></div>
  </div></section>
</main>`;
}

export function accountTypeView() {
  const card = (cls, icon, book, eyebrow, title, text, route, button) => `<article class="type-card ${cls}"><div class="type-card-art"><span class="type-orbit orbit-a"></span><span class="type-orbit orbit-b"></span><i class="bi ${icon}"></i><span class="floating-book">${book}</span></div><div class="type-card-content"><span class="eyebrow">${eyebrow}</span><h2>${title}</h2><p>${text}</p>${buttonRoute(route, `${button} <i class="bi bi-arrow-right"></i>`)}</div></article>`;
  return `<main class="account-type-page">
    <div class="account-type-intro"><span class="eyebrow">${t('FIRST, PICK YOUR SIDE OF THE SHELF')}</span><h1>${t('How will you use <em>Echoo?</em>')}</h1><p>${t('Choose the experience that fits your next chapter. You can always change direction later.')}</p></div>
    <div class="account-type-grid">
      ${card('buyer-type', 'bi-bag-heart', t('OPEN<br>BOOK'), t('THE CURIOUS READER'), t('I want to buy<br><em>books.</em>'), t('Discover affordable textbooks and find the books you need for your studies.'), '#/register?role=buyer', t('Continue as Buyer'))}
      ${card('seller-type', 'bi-box-arrow-up-right', t('PASS IT<br>ALONG'), t('THE GENEROUS BOOKWORM'), t('I want to sell<br><em>books.</em>'), t('Give your old textbooks a second life and sell them to students who need them.'), '#/register?role=seller', t('Continue as Seller'))}
    </div>
    <p class="account-type-note"><i class="bi bi-info-circle"></i> ${t('Your account can browse books and favorites either way. Selling tools are included when you choose Seller.')}</p>
    <div class="auth-switch">${t('Already part of Echoo?')} ${pageLink('#/login', t('Log in'))}</div>
  </main>`;
}

/* ---------------------------------------------------------------------
 * Dashboards (buyer / seller) — the sidebar comes from state.menu (Java 11)
 * ------------------------------------------------------------------- */

function roleSidebar(state, user, active) {
  const open = openOrders(state).length;
  const items = menuItems(state, 'sidebar').map(item => menuLink(item, active === item.id ? 'active' : '', item.id === 'orders' && open ? `<span class="sidebar-count">${open}</span>` : '')).join('');
  return `<aside class="role-sidebar">
    <div class="sidebar-user"><span class="avatar avatar-${esc(user.color)} avatar-lg">${esc(user.initials)}</span><div><b>${esc(user.name)}</b><small>${user.role === 'seller' ? t('Seller account') : user.role === 'admin' ? t('Admin account') : t('Buyer account')}</small></div></div>
    <span class="sidebar-caption">${t('YOUR ECHOO')}</span>
    <nav aria-label="${esc(t('Your Echoo'))}">${items}</nav>
    <div class="sidebar-bottom"><div class="sidebar-pass-note"><i class="bi bi-book-half"></i><span>${t('Good books<br>go around.')}</span></div><button data-action="logout"><i class="bi bi-box-arrow-left"></i> ${t('Sign out')}</button></div>
  </aside>`;
}

function statCard(label, value, note, icon) {
  return `<article class="stat-card"><span class="stat-icon"><i class="bi ${icon}"></i></span><small>${label}</small><strong>${value}</strong><span class="stat-note">${note}</span></article>`;
}

function dashShell(state, user, active, content, extra = '') {
  return `<main class="dashboard-shell ${extra}">${roleSidebar(state, user, active)}<section class="dashboard-main">${content}</section></main>`;
}

export function buyerDashboard(state, user) {
  const favorites = state.favorites[user.id] || [];
  const viewed = state.viewed[user.id] || [];
  const rec = state.books.filter(b => b.status === 'Available' && b.sellerId !== user.id).slice(0, 4);
  const seen = viewed.map(id => state.books.find(b => b.id === id)).filter(Boolean).slice(0, 3);
  const purchases = (state.orders || []).filter(o => o.role === 'buyer');
  const content = `<div class="dashboard-welcome"><div><span class="eyebrow">${esc(String(state.today || '').toUpperCase())}</span><h1>${t('Welcome back, <em>{name}.</em>', { name: esc(user.name.split(' ')[0]) })}</h1><p>${t('There’s always another good book waiting for you.')}</p></div>
    <div class="dashboard-welcome-actions">${buttonRoute('#/explore', `${t('Find a book')} <i class="bi bi-arrow-right"></i>`)}<button class="btn btn-outline-echoo" data-action="switch-role" data-role="seller">${t('Try the seller experience')}</button></div></div>
  <div class="buyer-welcome-card"><div><span class="eyebrow">${t('YOUR NEXT GREAT READ')}</span><h2>${t('Somewhere between<br>the <em>covers.</em>')}</h2><p>${t('Pick up where you left off — or follow a new idea.')}</p>${pageLink('#/explore', `${t('Explore the bookshelf')} <i class="bi bi-arrow-up-right"></i>`)}</div><div class="welcome-mini-books">${rec.slice(0, 3).map(book => pageLink(`#/book/${book.id}`, coverArt(book))).join('')}</div></div>
  <div class="buyer-quick-stats">
    ${statCard(t('SAVED BOOKS'), favorites.length, esc(plural(favorites.length, '{n} on your shelf', '{n} on your shelf')), 'bi-bookmark-heart')}
    ${statCard(t('RECENTLY VIEWED'), viewed.length, esc(plural(viewed.length, '{n} book', '{n} books')), 'bi-clock-history')}
    ${statCard(t('MY ORDERS'), purchases.length, esc(openOrders(state).filter(o => o.role === 'buyer').length ? plural(openOrders(state).filter(o => o.role === 'buyer').length, '{n} on the way', '{n} on the way') : t('Receipts in one place')), 'bi-bag-check')}
  </div>
  <section class="dashboard-section-block">${heading(t('PICKED FOR YOUR NEXT CHAPTER'), t('Recommended for <em>you.</em>'), t('Books students are passing around right now.'), pageLink('#/explore', `${t('See all')} <i class="bi bi-arrow-up-right"></i>`, 'text-link'))}${bookGrid(rec, state, { compact: true })}</section>
  ${seen.length ? `<section class="dashboard-section-block">${heading(t('YOUR RECENTLY VIEWED'), t('Back on your <em>radar.</em>'), t('Books you have taken a closer look at.'))}${bookGrid(seen, state, { compact: true })}</section>` : ''}
  <section class="dashboard-section-block buyer-popular-categories">${heading(t('A QUICK LOOK AROUND'), t('Popular <em>subjects.</em>'), t('Jump into the areas students are reading most.'))}<div class="dashboard-popular-links">${state.categories.slice(0, 5).map(category => pageLink(`#/explore?category=${category.id}`, `<i class="bi ${esc(category.icon)}"></i><span>${esc(t(category.name))}</span><i class="bi bi-arrow-up-right"></i>`)).join('')}</div></section>`;
  return dashShell(state, user, 'dashboard', content, 'buyer-dashboard');
}

export function sellerDashboard(state, user) {
  const own = state.books.filter(b => b.sellerId === user.id);
  const available = own.filter(b => b.status === 'Available');
  const sold = own.filter(b => b.status === 'Sold');
  const reserved = own.filter(b => b.status === 'Reserved');
  const sales = (state.orders || []).filter(o => o.role === 'seller');
  const revenue = state.sales?.revenue ?? 0;
  // Sales of the last 7 days, per day (real orders, not sample numbers).
  const days = Array.from({ length: 7 }, (_, i) => { const d = new Date(); d.setHours(0, 0, 0, 0); d.setDate(d.getDate() - (6 - i)); return d; });
  const perDay = days.map(d => sales.filter(o => o.status !== 'Cancelled' && new Date(o.createdAt).toDateString() === d.toDateString()).length);
  const max = Math.max(1, ...perDay);
  const content = `<div class="dashboard-welcome"><div><span class="eyebrow">${t('YOUR SHELF, YOUR STORY')}</span><h1>${t('Welcome to your<br><em>Echoo Store.</em>')}</h1><p>${t('A good book deserves another reader. Here’s how your shelf is doing.')}</p></div>
    <div class="dashboard-welcome-actions"><button class="btn btn-outline-echoo" data-action="switch-role" data-role="buyer">${t('Try the buyer experience')}</button>${buttonRoute('#/seller/add', `<i class="bi bi-plus-lg"></i> ${t('Add a new book')}`)}</div></div>
  <div class="seller-stat-grid">
    ${statCard(t('ACTIVE LISTINGS'), available.length, t('Visible to student readers'), 'bi-book')}
    ${statCard(t('SOLD BOOKS'), sold.length, t('Found a new shelf'), 'bi-check2-circle')}
    ${statCard(t('RESERVED'), reserved.length, t('Being picked up soon'), 'bi-bookmark-check')}
    ${statCard(t('EARNED ON ECHOO'), money(revenue), esc(plural(state.sales?.count ?? 0, '{n} paid sale', '{n} paid sales')), 'bi-cash-stack')}
  </div>
  <div class="seller-dashboard-grid">
    <section class="seller-listings-panel">${heading(t('LATEST FROM YOUR SHELF'), t('Recent <em>listings.</em>'), t('Keep your book details up to date.'), pageLink('#/seller/listings', `${t('Manage listings')} <i class="bi bi-arrow-up-right"></i>`, 'text-link'))}
      ${own.length ? `<div class="seller-mini-list">${own.slice(0, 4).map(book => `<article>${pageLink(`#/book/${book.id}`, coverArt(book, 'mini-cover'))}<div>${pageLink(`#/book/${book.id}`, esc(book.title), 'seller-list-title')}<small>${esc(categoryName(state, book.category))} · ${dateText(book.date)}</small><span class="status-chip status-${book.status.toLowerCase()}">${esc(statusText(book.status))}</span></div><b>${money(book.price)}</b>${pageLink(`#/seller/edit/${book.id}`, '<i class="bi bi-pencil"></i>', 'row-edit')}</article>`).join('')}</div>`
        : emptyState('bi-journal-plus', t('Your Echoo store is waiting.'), '', pageLink('#/seller/add', `${t('Add your first book')} →`))}
    </section>
    <aside class="seller-quick-panel"><span class="eyebrow">${t('THE LAST SEVEN DAYS')}</span><h3>${t('Your shelf is<br><em>making moves.</em>')}</h3>
      <div class="momentum-chart">${days.map((d, i) => `<div title="${esc(plural(perDay[i], '{n} order', '{n} orders'))}"><span style="height:${Math.max(6, Math.round(perDay[i] / max * 100))}%"></span><small>${esc(weekdayShort(d))}</small></div>`).join('')}</div>
      <p>${esc(plural(perDay.reduce((a, b) => a + b, 0), '{n} order this week.', '{n} orders this week.'))} ${t('Keep sharing what you’ve read.')}</p>${pageLink('#/orders?tab=sales', `${t('See your sales')} <i class="bi bi-arrow-right"></i>`)}</aside>
  </div>
  ${sales.length ? `<section class="seller-sales-preview">${heading(t('BOOKS THAT FOUND A READER'), t('Recent <em>sales.</em>'), '', pageLink('#/orders?tab=sales', `${t('All sales')} <i class="bi bi-arrow-up-right"></i>`, 'text-link'))}
    <div class="order-list">${sales.slice(0, 3).map(order => `<a class="sale-row" href="#/orders/${esc(order.id)}" data-route="#/orders/${esc(order.id)}"><span class="avatar avatar-${esc(person(state, order.buyerId).color)}">${esc(person(state, order.buyerId).initials)}</span><span><b>${esc((order.contact || {}).name || person(state, order.buyerId).name)}</b><small>${esc(order.title)} · ${esc(shortDate(order.createdAt))}</small></span>${orderStatusChip(order)}<strong>${money(order.total, 2)}</strong><i class="bi bi-arrow-up-right"></i></a>`).join('')}</div></section>` : ''}`;
  return dashShell(state, user, 'dashboard', content, 'seller-dashboard');
}

export function listingsView(state, user, filter = 'all') {
  const own = state.books.filter(b => b.sellerId === user.id);
  const shown = filter === 'all' ? own : own.filter(b => b.status.toLowerCase() === filter);
  const tabs = [['all', t('All listings')], ['available', t('Available')], ['reserved', t('Reserved')], ['sold', t('Sold')]];
  const favCount = book => Object.values(state.favorites).filter(ids => ids.includes(book.id)).length;
  const card = book => `<article class="seller-listing-card">
    <a class="listing-cover-link" href="#/book/${book.id}" data-route="#/book/${book.id}">${coverArt(book, 'listing-cover')}<span class="status-chip status-${book.status.toLowerCase()}">${esc(statusText(book.status))}</span></a>
    <div class="listing-card-info">
      <div class="listing-card-top"><div><span class="eyebrow">${esc(categoryName(state, book.category))} · ${esc(t('LISTED {date}', { date: shortDate(book.date).toUpperCase() }))}</span><h3>${pageLink(`#/book/${book.id}`, esc(book.title))}</h3><p>${esc(t('by {author}', { author: book.author }))}</p></div><b>${money(book.price)}</b></div>
      <div class="listing-card-meta"><span><i class="bi bi-bookmark-heart"></i> ${esc(plural(favCount(book), '{n} favorite', '{n} favorites'))}</span><span><i class="bi bi-tag"></i> ${esc(conditionText(book.condition))}</span><span><i class="bi bi-building"></i> ${esc(book.university)}</span></div>
      <div class="listing-card-actions">${buttonRoute(`#/seller/edit/${book.id}`, `<i class="bi bi-pencil"></i> ${t('Edit listing')}`, 'btn btn-outline-echoo')}
        <label class="listing-status-label"><span>${t('Status')}</span><select class="listing-status-select" data-change="status" data-id="${book.id}">${['Available', 'Reserved', 'Sold'].map(status => `<option value="${status}" ${book.status === status ? 'selected' : ''}>${esc(statusText(status))}</option>`).join('')}</select></label>
        <button class="icon-danger" data-action="delete-book" data-id="${book.id}" aria-label="${esc(t('Delete listing'))}"><i class="bi bi-trash3"></i></button></div>
    </div>
  </article>`;
  const content = `<div class="dashboard-welcome compact-welcome"><div><span class="eyebrow">${t('YOUR BOOKS, ALL IN ONE PLACE')}</span><h1>${t('My <em>listings.</em>')}</h1><p>${t('Manage your shelf, update the details, or mark a book as sold.')}</p></div>${buttonRoute('#/seller/add', `<i class="bi bi-plus-lg"></i> ${t('Add a book')}`)}</div>
  <div class="listing-tabs">${tabs.map(([id, label]) => `<a class="${filter === id ? 'active' : ''}" href="#/seller/listings?status=${id}" data-route="#/seller/listings?status=${id}">${label}<span>${id === 'all' ? own.length : own.filter(b => b.status.toLowerCase() === id).length}</span></a>`).join('')}</div>
  ${shown.length ? `<div class="seller-listing-cards">${shown.map(card).join('')}</div>` : emptyState('bi-journal-plus', t('No books here.'), t('Add a textbook and help another student find their next read.'), buttonRoute('#/seller/add', `${t('Add a book')} <i class="bi bi-arrow-right"></i>`))}`;
  return dashShell(state, user, 'listings', content, 'seller-dashboard');
}

export function addBookView(state, user, book = null) {
  const editing = Boolean(book);
  const field = (name, label, required = true, placeholder = '', extra = '', hint = '') => `<label>${label}${required ? ' <span>*</span>' : ''}<input name="${name}" data-live-preview ${required ? 'required' : ''} ${extra} value="${esc(book?.[name] || '')}" placeholder="${esc(placeholder)}">${hint ? `<small class="field-hint">${hint}</small>` : ''}</label>`;
  const conditions = [['New', 'Unused, like fresh from the shop.'], ['Like New', 'Read once, barely a mark.'], ['Good', 'Light wear, pages in great shape.'], ['Acceptable', 'Well loved, still full of ideas.']];
  const content = `<div class="dashboard-welcome compact-welcome"><div><span class="eyebrow">${editing ? t('GIVE YOUR LISTING A REFRESH') : t('MAKE ROOM FOR THE NEXT READER')}</span><h1>${editing ? t('Edit your <em>book.</em>') : t('Add a <em>book.</em>')}</h1><p>${editing ? t('Update the details so the right student can find it.') : t('A few thoughtful details help your book find its next owner.')}</p></div>${pageLink('#/seller/listings', `<i class="bi bi-arrow-left"></i> ${t('Back to listings')}`, 'back-link')}</div>
  <form class="book-form" data-form="book" data-id="${editing ? esc(book.id) : ''}" novalidate>
    <div class="book-form-main">
      <section class="form-panel"><div class="form-panel-title"><span>01</span><div><h2>${t('Book information')}</h2><p>${t('Start with the details on the cover.')}</p></div></div>
        <div class="form-fields">${field('title', t('Book title'), true, t('e.g. The Design of Everyday Things'))}${field('author', t('Author'), true, t('e.g. Don Norman'))}
          <div class="form-two">${field('isbn', 'ISBN', true, '978-...')}<label>${t('Category')} <span>*</span><select name="category" data-live-preview required><option value="">${t('Select a subject')}</option>${state.categories.map(c => `<option value="${esc(c.id)}" ${book?.category === c.id ? 'selected' : ''}>${esc(t(c.name))}</option>`).join('')}</select></label></div>
          <label>${t('Description')} <span>*</span><textarea name="description" rows="4" required placeholder="${esc(t('Tell students about this copy: notes, wear, edition, or anything they should know.'))}">${esc(book?.description || '')}</textarea></label></div></section>
      <section class="form-panel"><div class="form-panel-title"><span>02</span><div><h2>${t('Academic information')}</h2><p>${t('Help readers connect your book to their studies.')}</p></div></div>
        <div class="form-fields">${field('university', t('University'), true, t('Your university'), 'list="university-options" autocomplete="off"', t('Pick it from the list as you type. Not there? Type it: the Echoo team will add it.'))}${universityOptions(state)}${field('faculty', t('Faculty'), true, t('Your faculty'))}<div class="form-two">${field('program', t('Study program'), true, t('e.g. Computer Science'))}${field('course', t('Course name'), false, t('e.g. Data Structures'))}</div></div></section>
      <section class="form-panel"><div class="form-panel-title"><span>03</span><div><h2>${t('Pricing & condition')}</h2><p>${t('Set a fair price and describe how the book has been loved.')}</p></div></div>
        <div class="form-fields"><div class="form-three">
          <label>${t('Price (€)')} <span>*</span><div class="input-with-prefix"><span>€</span><input name="price" data-live-preview type="number" required min="0" step="1" value="${book?.price ?? ''}" placeholder="0"></div></label>
          <label>${t('Original price (€)')}<div class="input-with-prefix"><span>€</span><input name="originalPrice" type="number" min="0" step="1" value="${book?.originalPrice ?? ''}" placeholder="${esc(t('Optional'))}"></div></label>
          <label>${t('Condition')} <span>*</span><select name="condition" data-live-preview required><option value="">${t('Choose condition')}</option>${conditions.map(([c]) => `<option value="${c}" ${book?.condition === c ? 'selected' : ''}>${esc(conditionText(c))}</option>`).join('')}</select></label></div>
          <div class="condition-guide">${conditions.map(([c, text]) => `<span><b>${esc(conditionText(c))}</b> ${t(text)}</span>`).join('')}</div></div></section>
      <section class="form-panel"><div class="form-panel-title"><span>04</span><div><h2>${t('Book photos')}</h2><p>${t('A clear cover photo helps a student know what to expect.')}</p></div></div>
        <div class="image-upload-area"><input type="file" name="image" accept="image/*" id="book-image-input"><label for="book-image-input" class="image-dropzone"><i class="bi bi-cloud-arrow-up"></i><b>${t('Choose a cover image')}</b><span>${t('One at a time · up to four photos · 8 MB each')}</span></label><div class="image-preview" data-image-preview>${book?.image ? `<img src="${esc(book.image)}" alt="${esc(t('Book cover preview'))}"><button type="button" data-action="remove-image" aria-label="${esc(t('Remove photos'))}"><i class="bi bi-x"></i></button>` : ''}</div></div></section>
      <p class="form-error" data-error></p>
      <div class="form-submit-row"><p><i class="bi bi-shield-check"></i> ${t('Listings are saved on the Echoo server and checked before they go live.')}</p><button class="btn btn-primary-echoo" type="submit">${editing ? t('Save changes') : t('Publish listing')} <i class="bi bi-arrow-right"></i></button></div>
    </div>
    <aside class="listing-preview"><span class="eyebrow">${t('LIVE PREVIEW')}</span><p>${t('Your book as students will see it')}</p>
      <div class="preview-card">${coverArt(book || { title: t('Your book title'), author: t('Author name'), cover: 'design' })}<span class="condition-pill" data-preview-condition>${esc(book ? conditionText(book.condition) : t('Condition'))}</span><div><small data-preview-category>${esc(book ? categoryName(state, book.category) : t('Category'))}</small><h3 data-preview-title>${esc(book?.title || t('Your book title'))}</h3><p data-preview-author>${esc(book?.author || t('Author name'))}</p><b data-preview-price>${book ? money(book.price) : '€ —'}</b></div></div>
      <div class="preview-tip"><i class="bi bi-lightbulb"></i><span><b>${t('Quick tip')}</b><small>${t('Honest descriptions and clear photos help great books find new readers.')}</small></span></div></aside>
  </form>`;
  return dashShell(state, user, 'add', content, 'seller-dashboard add-book-page');
}

export function favoritesView(state, user) {
  const books = (state.favorites[user.id] || []).map(id => state.books.find(b => b.id === id)).filter(Boolean);
  const content = `<div class="dashboard-welcome compact-welcome"><div><span class="eyebrow">${t('THE BOOKMARKS YOU LEFT BEHIND')}</span><h1>${t('Your saved <em>books.</em>')}</h1><p>${t('A shelf of stories you might want to take home.')}</p></div>${buttonRoute('#/explore', `${t('Explore books')} <i class="bi bi-arrow-up-right"></i>`, 'btn btn-outline-echoo')}</div>${bookGrid(books, state)}`;
  return dashShell(state, user, 'favorites', content, user.role === 'seller' ? 'seller-dashboard' : 'buyer-dashboard');
}

/* ---------------------------------------------------------------------
 * Profiles
 * ------------------------------------------------------------------- */

export function profileView(state, user, viewedId = '') {
  const profile = person(state, viewedId || user.id);
  const own = profile.id === user.id;
  const listings = state.books.filter(b => b.sellerId === profile.id);
  const active = listings.filter(b => b.status === 'Available');
  const bio = profile.bio || t('A member of the Echoo community, sharing good books and good ideas.');
  const content = `<div class="profile-hero"><div class="profile-cover"></div><div class="profile-main">
    <span class="avatar avatar-${esc(profile.color)} profile-avatar">${esc(profile.initials)}</span>
    <div class="profile-headline"><div><span class="eyebrow">${esc(profile.university)}</span><h1>${esc(profile.name)}${own ? '' : '<i class="bi bi-patch-check-fill"></i>'}</h1><p>${esc([profile.program, profile.faculty].filter(Boolean).join(' · '))}</p></div>${own ? `<button class="btn btn-outline-echoo" data-action="edit-profile"><i class="bi bi-pencil"></i> ${t('Edit profile')}</button>` : ''}</div>
    <p class="profile-bio">${esc(bio)}</p>
    <div class="profile-meta"><span><i class="bi bi-calendar3"></i> ${esc(t('Member since {date}', { date: monthYear(profile.joined) }))}</span><span><i class="bi bi-book-half"></i> ${esc(t('{listed} listed · {sold} sold', { listed: listings.length, sold: listings.filter(b => b.status === 'Sold').length }))}</span><span><i class="bi bi-geo-alt"></i> ${t('Tirana, Albania')}</span></div>
  </div></div>
  <div class="profile-tabs"><a class="active" href="#profile-books">${own ? t('My books') : esc(t('{name}’s books', { name: profile.name.split(' ')[0] }))} <span>${active.length}</span></a><a href="#profile-about">${t('About')}</a></div>
  <section id="profile-books" class="profile-listings">${active.length ? bookGrid(active, state) : emptyState('bi-book', t('No available listings right now.'))}</section>
  <section class="profile-about" id="profile-about"><span class="eyebrow">${t('A LITTLE ABOUT THE READER')}</span><h2>${t('Learning is a <em>shared story.</em>')}</h2><p>${esc(bio)}</p></section>`;
  return dashShell(state, user, 'profile', content, user.role === 'seller' ? 'seller-dashboard' : 'buyer-dashboard');
}

export function profileEditView(user, state = {}) {
  return `<main class="simple-form-page">
    <div class="simple-form-head">${pageLink('#/profile', `<i class="bi bi-arrow-left"></i> ${t('Back to profile')}`, 'back-link')}<span class="eyebrow">${t('YOUR ECHOO PROFILE')}</span><h1>${t('Make it <em>yours.</em>')}</h1><p>${t('Share a little about what you study and the books you like to pass along.')}</p></div>
    <form class="book-form profile-edit-form" data-form="profile"><section class="form-panel">
      <div class="profile-edit-avatar"><span class="avatar avatar-${esc(user.color)} avatar-lg">${esc(user.initials)}</span><button type="button" class="btn btn-outline-echoo">${t('Change photo')} <i class="bi bi-upload"></i></button><small>${t('JPG, PNG or WEBP · saved on the Echoo server.')}</small></div>
      <div class="form-fields"><label>${t('Full name')} <span>*</span><input name="name" required value="${esc(user.name)}"></label><label>${t('Email address')}<input type="email" value="${esc(user.email)}" disabled></label>
        <div class="form-two"><label>${t('University')}<input name="university" required list="university-options" autocomplete="off" value="${esc(user.university)}"></label><label>${t('Faculty')}<input name="faculty" required value="${esc(user.faculty)}"></label></div>${universityOptions(state)}
        <label>${t('Study program')}<input name="program" required value="${esc(user.program)}"></label><label>${t('About you')}<textarea name="bio" rows="4">${esc(user.bio)}</textarea></label></div>
    </section><p class="form-error" data-error></p><button class="btn btn-primary-echoo" type="submit">${t('Save profile')} <i class="bi bi-arrow-right"></i></button></form>
  </main>`;
}

export function sellerProfileView(state, sellerId, viewer) { return profileView(state, viewer, sellerId); }

/* ---------------------------------------------------------------------
 * About + how it works
 * ------------------------------------------------------------------- */

export function aboutView() {
  return `<main class="about-page">
    <section class="about-hero"><span class="eyebrow">${t('THE STORY BEHIND THE SHELF')}</span><h1>${t('Every book has<br><em>another story.</em>')}</h1><p>${t('Echoo makes it easier for student books to keep moving — from one chapter of life to the next.')}</p><div class="about-hero-stamp"><i class="bi bi-book-half"></i><span>${t('READ · LEARN<br>PASS IT ON')}</span></div></section>
    <section class="about-story"><div class="about-story-quote"><span class="eyebrow">${t('OUR LITTLE PROMISE')}</span><h2>${t('Good knowledge<br>is <em>never used up.</em>')}</h2></div>
      <div class="about-story-copy"><p>${t('Every semester, the same thing happens: students finish a course, stack a textbook on a shelf, and wonder what to do next. Somewhere nearby, another student is trying to afford that very same book.')}</p><p>${t('Echoo brings the two together. It is a place to discover well-loved textbooks, buy them straight from the students who read them, and keep learning without starting from the beginning.')}</p><p>${t('For every book that finds another reader, one more good idea gets to travel.')}</p></div></section>
    <section class="about-values"><article><i class="bi bi-arrow-repeat"></i><h3>${t('Keep good things moving')}</h3><p>${t('Books are made for sharing, not gathering dust.')}</p></article><article><i class="bi bi-people"></i><h3>${t('Built around students')}</h3><p>${t('Each listing connects one real student with another.')}</p></article><article><i class="bi bi-tree"></i><h3>${t('Learn a little lighter')}</h3><p>${t('A second-hand book is easier on your budget — and the planet.')}</p></article></section>
    <section class="about-contact"><span class="eyebrow">${t('HAVE A QUESTION OR A GOOD IDEA?')}</span><h2>${t('We’d love to <em>hear it.</em>')}</h2><a href="mailto:hello@echoo.example" class="btn btn-primary-echoo">hello@echoo.example <i class="bi bi-arrow-up-right"></i></a></section>
  </main>`;
}

export function howView() {
  const step = (n, icon, title, text, route, link) => `<article><span>${n}</span><div class="how-step-icon"><i class="bi ${icon}"></i></div><h2>${title}</h2><p>${text}</p>${pageLink(route, `${link} <i class="bi bi-arrow-right"></i>`)}</article>`;
  const faq = (q, a) => `<details><summary>${q}<i class="bi bi-plus"></i></summary><p>${a}</p></details>`;
  return `<main class="how-page">
    <section class="page-banner how-banner"><div><span class="eyebrow">${t('THE SHORT VERSION')}</span><h1>${t('Three steps to a<br><em>second chapter.</em>')}</h1><p>${t('Buying and selling a used textbook should feel simple. Here’s how Echoo brings students together.')}</p></div><div class="how-banner-art"><i class="bi bi-book-half"></i><span>${t('ONE MORE<br>READER')}</span><b>❦</b></div></section>
    <section class="how-detail-steps">
      ${step('01', 'bi-search-heart', t('Discover your book'), t('Search by title, course, university, or subject. Find the exact edition you need from students who have used it themselves.'), '#/explore', t('Explore the bookshelf'))}
      ${step('02', 'bi-credit-card-2-front', t('Check out in a minute'), t('Pay by card, or reserve the book and pay in cash when you meet. You get a receipt either way.'), '#/account-type', t('Create an account'))}
      ${step('03', 'bi-book-half', t('Give it a new home'), t('Pick it up at a campus pickup point or get it delivered. When you’re done, pass it along.'), '#/account-type', t('Start your next chapter'))}
    </section>
    <section class="how-faq"><span class="eyebrow">${t('GOOD QUESTIONS, HONEST ANSWERS')}</span><h2>${t('A few <em>things to know.</em>')}</h2>
      ${faq(t('Does Echoo take a fee when I sell a book?'), t('No commission. Buyers only pay a small delivery fee if they choose delivery. Payments in this demo are simulated — no real money moves.'))}
      ${faq(t('How do I know what condition a book is in?'), t('Each student selects a condition, describes their copy and adds photos. If it isn’t what you expected, the seller can cancel the order and the book goes back on the shelf.'))}
      ${faq(t('Where do students meet to exchange a book?'), t('At checkout you choose a public campus pickup point, like the main library entrance — or delivery to your address.'))}
      ${faq(t('Is my card safe?'), t('Echoo never stores card numbers or security codes — only the card brand and the last 4 digits. Addresses and phone numbers are stored encrypted.'))}
      ${faq(t('Can I sell a book after I finish my course?'), t('Of course. Create a seller listing, add clear details, and give it a second chapter with another student.'))}
    </section>
  </main>`;
}

/* ---------------------------------------------------------------------
 * Admin (the single-page console; admin.php is the full PHP page)
 * ------------------------------------------------------------------- */

export function adminView(state) {
  const users = state.users;
  const books = state.books;
  const reports = state.reported || [];
  const overview = state.adminOverview || {};
  const stats = overview.stats || {};
  const listed = stats.books_available ?? books.filter(b => b.status === 'Available').length;
  const bookRows = books.map(book => `<tr data-admin-row="books" data-search="${esc(`${book.title} ${person(state, book.sellerId).name}`.toLowerCase())}"><td><div class="admin-book-cell">${coverArt(book, 'admin-mini-cover')}<span><b>${esc(book.title)}</b><small>${esc(book.author)}</small></span></div></td><td>${esc(person(state, book.sellerId).name)}</td><td>${esc(categoryName(state, book.category))}</td><td><b>${money(book.price)}</b></td><td><span class="status-chip status-${book.status.toLowerCase()}">${esc(statusText(book.status))}</span></td><td><button class="admin-action" data-action="report-book" data-id="${book.id}"><i class="bi bi-flag"></i> ${t('Report')}</button><button class="admin-action danger" data-action="admin-delete-book" data-id="${book.id}" aria-label="${esc(t('Remove listing'))}"><i class="bi bi-trash3"></i></button></td></tr>`).join('');
  const userRows = users.map(u => `<tr data-admin-row="users" data-search="${esc(`${u.name} ${u.email}`.toLowerCase())}"><td><div class="admin-user-cell"><span class="avatar avatar-${esc(u.color)}">${esc(u.initials)}</span><span><b>${esc(u.name)}</b><small>${esc(u.email)}</small></span></div></td><td>${esc(u.university)}</td><td>${esc(u.program)}</td><td><span class="role-chip role-${esc(u.role)}">${esc(t(u.role))}</span></td><td>${dateText(u.joined)}</td><td><button class="admin-action danger" data-action="admin-delete-user" data-id="${u.id}" aria-label="${esc(t('Remove student'))}"><i class="bi bi-person-x"></i></button></td></tr>`).join('');
  return `<main class="admin-shell">
  <aside class="admin-sidebar"><a class="brand" href="#/" data-route="#/"><span class="brand-mark"><i class="bi bi-book-half"></i></span><span>echoo<span class="brand-period">.</span><small>${t('ADMIN CONSOLE')}</small></span></a><span class="sidebar-caption">${t('WORKSPACE')}</span>
    <a class="active" href="#admin-overview"><i class="bi bi-grid"></i> ${t('Overview')}</a><a href="#admin-books"><i class="bi bi-journals"></i> ${t('Book listings')} <span>${books.length}</span></a><a href="#admin-users"><i class="bi bi-people"></i> ${t('Students')} <span>${users.length}</span></a><a href="#admin-categories"><i class="bi bi-bookmarks"></i> ${t('Categories')}</a><a href="#admin-reports"><i class="bi bi-flag"></i> ${t('Reports')} <span>${reports.length}</span></a><a href="admin.php"><i class="bi bi-clock-history"></i> ${t('Full admin page')}</a>
    <div class="admin-sidebar-bottom">${preferenceSwitches('admin-prefs')}<a href="#/" data-route="#/">← ${t('Back to Echoo')}</a><button data-action="logout"><i class="bi bi-box-arrow-left"></i> ${t('Sign out')}</button></div></aside>
  <section class="admin-main" id="admin-overview">
    <div class="admin-topline"><div><span class="eyebrow">${t('COMMUNITY OPERATIONS')} · ${esc(overview.dateLabel || t('TODAY'))}</span><h1>${t('A clearer view of <em>Echoo.</em>')}</h1></div><span class="admin-identity"><i class="bi bi-shield-check"></i> ${t('ADMIN MODE · LIVE DATA')}</span></div>
    <div class="admin-stat-grid">
      ${statCard(t('REGISTERED STUDENTS'), stats.users_total ?? users.length, t('Across the Echoo community'), 'bi-people')}
      ${statCard(t('ACTIVE LISTINGS'), listed, t('Currently available'), 'bi-book')}
      ${statCard(t('ORDERS PLACED'), stats.orders_total ?? 0, esc(t('{amount} in demo payments', { amount: money(stats.revenue_total ?? 0) })), 'bi-bag-check')}
      ${statCard(t('REPORTED LISTINGS'), stats.reports_open ?? reports.length, t('Need a closer look'), 'bi-flag')}
    </div>
    <div class="admin-analytics-grid">
      <section class="admin-panel analytics-panel"><div class="admin-panel-head"><div><span class="eyebrow">${t('THE MARKETPLACE, IN MOTION')}</span><h2>${t('Listing activity')}</h2></div><span class="admin-period">${t('PAST 7 DAYS')}</span></div>
        <div class="chart-legend"><span><i></i>${t('New listings')}</span><span><i></i>${t('Books passed on')}</span></div>
        <div class="bar-chart">${(overview.activity || []).map(d => `<div class="chart-column" title="${esc(t('{date}: {listed} new, {sold} sold', { date: d.date, listed: d.listed, sold: d.sold }))}"><div class="chart-bars"><i style="height:${Number(d.listedPct) || 0}%"></i><b style="height:${Number(d.soldPct) || 0}%"></b></div><small>${esc(d.day)}</small></div>`).join('')}</div></section>
      <section class="admin-panel category-analytics"><div class="admin-panel-head"><div><span class="eyebrow">${t('WHERE STUDENTS ARE READING')}</span><h2>${t('Popular subjects')}</h2></div><i class="bi bi-arrow-up-right"></i></div>${(overview.popular || []).map(p => `<div class="category-bar-row"><span>${esc(t(p.name))}</span><div><i style="width:${Number(p.percent) || 0}%"></i></div><small>${Number(p.percent) || 0}%</small></div>`).join('')}</section>
    </div>
    <section class="admin-panel admin-table-panel" id="admin-books"><div class="admin-panel-head"><div><span class="eyebrow">${t('COMMUNITY SHELF')}</span><h2>${t('Book listings')} <small>${esc(t('{n} total', { n: books.length }))}</small></h2></div><label class="admin-table-search"><i class="bi bi-search"></i><input data-admin-search="books" placeholder="${esc(t('Find a title or seller'))}"></label></div>
      <div class="table-responsive"><table class="table admin-table"><thead><tr><th>${t('BOOK')}</th><th>${t('SELLER')}</th><th>${t('SUBJECT')}</th><th>${t('PRICE')}</th><th>${t('STATUS')}</th><th>${t('ACTION')}</th></tr></thead><tbody>${bookRows}</tbody></table></div></section>
    <section class="admin-panel admin-table-panel" id="admin-users"><div class="admin-panel-head"><div><span class="eyebrow">${t('THE PEOPLE BEHIND THE BOOKS')}</span><h2>${t('Students')} <small>${esc(plural(users.length, '{n} account', '{n} accounts'))}</small></h2></div><label class="admin-table-search"><i class="bi bi-search"></i><input data-admin-search="users" placeholder="${esc(t('Find a student'))}"></label></div>
      <div class="table-responsive"><table class="table admin-table"><thead><tr><th>${t('STUDENT')}</th><th>${t('UNIVERSITY')}</th><th>${t('PROGRAM')}</th><th>${t('ACCOUNT TYPE')}</th><th>${t('JOINED')}</th><th></th></tr></thead><tbody>${userRows}</tbody></table></div></section>
    <section class="admin-category-section" id="admin-categories"><div class="admin-panel-head"><div><span class="eyebrow">${t('KEEP THE SHELF ORGANIZED')}</span><h2>${t('Manage categories')}</h2></div><button class="btn btn-primary-echoo" data-action="add-category"><i class="bi bi-plus-lg"></i> ${t('Add category')}</button></div>
      <div class="admin-category-grid">${state.categories.map(c => `<article><i class="bi ${esc(c.icon)}"></i><span><b>${esc(t(c.name))}</b><small>${esc(plural(state.books.filter(b => b.category === c.id).length, '{n} book', '{n} books'))}</small></span><button data-action="edit-category" data-id="${esc(c.id)}" aria-label="${esc(t('Edit {name}', { name: c.name }))}"><i class="bi bi-pencil"></i></button><button class="danger" data-action="delete-category" data-id="${esc(c.id)}" aria-label="${esc(t('Delete {name}', { name: c.name }))}"><i class="bi bi-trash3"></i></button></article>`).join('')}</div></section>
    <section class="admin-panel reports-panel" id="admin-reports"><div class="admin-panel-head"><div><span class="eyebrow">${t('A KINDER, SAFER BOOKSHELF')}</span><h2>${t('Reported listings')}</h2></div></div>
      ${reports.length ? reports.map(report => { const book = books.find(b => b.id === report.bookId); return `<div class="report-row"><i class="bi bi-flag"></i><span><b>${esc(book?.title || t('Removed listing'))}</b><small>${esc(report.reason)} · ${shortDate(report.date)}</small></span><button data-action="resolve-report" data-id="${report.id}">${t('Resolve')} <i class="bi bi-check2"></i></button></div>`; }).join('') : `<p class="no-reports"><i class="bi bi-check-circle"></i> ${t('No reports to review. The shelf is looking good.')}</p>`}</section>
    <div class="admin-demo-note"><i class="bi bi-info-circle"></i> ${t('Changes here are saved in MySQL. For orders, the listing history, blocking students and resolved reports, open the <a href="admin.php">full admin page</a>.')}</div>
  </section>
</main>`;
}

export function appShell(state, route, body) { return `${header(state, route)}${body}${footer()}`; }
