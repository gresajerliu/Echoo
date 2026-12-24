/**
 * =====================================================================
 * ECHOO · assets/js/motion.js — smooth motion after each page draw
 * ---------------------------------------------------------------------
 * WHAT:  enhance(app, path) is called by main.js after every render():
 *          * new page → adds .route-enter so the content glides in
 *            (only when the page actually changed, not after a click
 *            like "favorite" that redraws the same page)
 *          * sections with data-reveal fade up when scrolled into view
 *            (IntersectionObserver), cards inside them come in one by one
 *          * numbers in the stats strip count up from 0
 *          * the header gets a soft shadow once you scroll
 *        cookieRain() — cookies fall down the screen when the visitor
 *          accepts cookies in the banner (main.js)
 * WHY:   Motion makes the page feel smooth, but it must never hide
 *        content: if this file fails, html never gets .motion-ready and
 *        everything stays visible. People who ask their system for
 *        reduced motion get no animations (polish.css).
 * CONNECTS TO: main.js (calls enhance), polish.css (the animations),
 *        views.js (data-reveal, data-count attributes).
 * =====================================================================
 */

const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
let lastPath = null;
let observer = null;

if (!reduced && 'IntersectionObserver' in window) {
  document.documentElement.classList.add('motion-ready');
  observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      entry.target.classList.add('is-revealed');
      entry.target.querySelectorAll('[data-count]').forEach(countUp);
      observer.unobserve(entry.target);
    }
  }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
}

/** Header shadow after scrolling a little. */
const onScroll = () => document.body.classList.toggle('is-scrolled', window.scrollY > 8);
window.addEventListener('scroll', onScroll, { passive: true });

/** 0 → final number in ~0.9 s with an ease-out curve. */
function countUp(element) {
  const target = Number(element.dataset.count);
  if (!Number.isFinite(target) || target <= 0 || element.dataset.counted) return;
  element.dataset.counted = '1';
  const start = performance.now();
  const step = now => {
    const t = Math.min(1, (now - start) / 900);
    element.textContent = String(Math.round(target * (1 - Math.pow(1 - t, 3))));
    if (t < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}

/**
 * A thank-you for accepting cookies: drawn cookies (pure CSS, no images)
 * tumble down the screen and fade out, then the layer removes itself.
 * Each cookie gets its own spot, size, speed, spin and sideways drift;
 * every third one has a bite taken out. Skipped for reduced motion.
 */
export function cookieRain() {
  if (reduced) return;
  const layer = document.createElement('div');
  layer.className = 'cookie-rain';
  layer.setAttribute('aria-hidden', 'true');
  const count = Math.max(14, Math.min(44, Math.round(window.innerWidth / 32)));
  let longest = 0;
  for (let i = 0; i < count; i++) {
    const cookie = document.createElement('i');
    const fall = 2.4 + Math.random() * 1.8;
    const delay = Math.random() * 1.4;
    longest = Math.max(longest, fall + delay);
    cookie.className = `falling-cookie${i % 3 === 0 ? ' is-bitten' : ''}`;
    cookie.style.setProperty('--x', `${(Math.random() * 100).toFixed(2)}vw`);
    cookie.style.setProperty('--size', `${Math.round(26 + Math.random() * 34)}px`);
    cookie.style.setProperty('--spin', `${Math.round(Math.random() * 720 - 360)}deg`);
    cookie.style.setProperty('--drift', `${Math.round(Math.random() * 90 - 45)}px`);
    cookie.style.setProperty('--fall', `${fall.toFixed(2)}s`);
    cookie.style.setProperty('--delay', `${delay.toFixed(2)}s`);
    layer.append(cookie);
  }
  document.body.append(layer);
  setTimeout(() => layer.remove(), (longest + 0.4) * 1000);
}

export function enhance(app, path) {
  onScroll();
  const pageChanged = path !== lastPath;
  // Page-enter animation only when the route changed.
  if (pageChanged) {
    app.classList.remove('route-enter');
    void app.offsetWidth; // restart the CSS animation
    if (!reduced) app.classList.add('route-enter');
    lastPath = path;
  }
  const sections = app.querySelectorAll('[data-reveal]');
  sections.forEach(section => {
    section.querySelectorAll('.book-card, .level-card, .category-tile').forEach((card, index) => card.style.setProperty('--stagger', String(index % 8)));
    // Same page redrawn (e.g. after a favorite): show it at once, no replay.
    if (!observer || !pageChanged) section.classList.add('is-revealed');
    else observer.observe(section);
  });
}
