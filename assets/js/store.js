/**
 * =====================================================================
 * ECHOO · assets/js/store.js — the page's copy of the marketplace data
 * ---------------------------------------------------------------------
 * WHAT:  Holds the "state" object the page templates (views.js) read:
 *        users, books, categories, orders, favorites, viewed, reported,
 *        notices, the role's menu, language/theme and currentUserId.
 *        It is filled from the PHP backend.
 * WHY:   This file USED to save everything in localStorage, so every
 *        browser had its own private copy and passwords were checked in
 *        JavaScript. Now the server (MySQL) is the single source of truth:
 *        the page asks for the state, shows it, and after every change the
 *        server sends the new state back. Nothing is stored in the browser.
 * COURSE: connects the frontend to Java 5 (MySQL data) and Java 8
 *        (the server, not the browser, knows who is logged in).
 * CONNECTS TO: index.php + components/footer.php (first state, embedded
 *        by PHP), api.js (apiGet('state')), main.js (uses emptyState,
 *        readInitialState, loadState, replaceState, activeUser), views.js (reads the state),
 *        backend/lib/repository.php → echoo_build_state() makes it.
 *        data.js is no longer loaded by the page; it is kept only as the
 *        source of backend/data/seed.json (the installer's demo data).
 * =====================================================================
 */
import { apiGet } from './api.js?v=20261231';

/** Empty state used for the very first paint, before the server answers. */
export function emptyState() {
  return { backend: true, currentUserId: null, users: [], books: [], categories: [], orders: [], favorites: {}, viewed: {}, reported: [], notices: [], allowedActions: [], menu: [], lang: 'en', theme: 'system', checkout: { deliveryFee: 3, pickupPoints: {} } };
}

/**
 * The state PHP already built while printing index.php
 * (components/footer.php → <script id="echoo-state" type="application/json">).
 * Returns null if the server could not build it (e.g. MySQL not started).
 */
export function readInitialState() {
  const tag = document.getElementById('echoo-state');
  if (!tag) return null;
  try { return JSON.parse(tag.textContent); } catch { return null; }
}

/** Asks the server for the current state (GET api/index.php?action=state). */
export async function loadState() {
  const { state } = await apiGet('state');
  return state;
}

/**
 * Copies the server's state INTO the existing object, so every module that
 * holds a reference to `state` sees the new data.
 */
export function replaceState(target, incoming) {
  if (!incoming) return target;
  for (const key of Object.keys(target)) delete target[key];
  Object.assign(target, emptyState(), incoming);
  return target;
}

export function activeUser(state) {
  return state.users.find(user => user.id === state.currentUserId) || null;
}
