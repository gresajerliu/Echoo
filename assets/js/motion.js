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
