/**
 * =====================================================================
 * ECHOO · assets/js/api.js — how the browser talks to the PHP backend
 * ---------------------------------------------------------------------
 * WHAT:  apiGet(action, query) and apiPost(action, data) send a request to
 *        api/index.php?action=<action> and return the JSON answer.
 *        Every answer that contains "state" also carries a fresh CSRF
 *        token, which this file remembers and sends back on the next POST
 *        in the X-CSRF-Token header.
 * WHY:   One small place for all network code: the same headers, the same
 *        error handling, the same token handling for every button.
 *        Cookies (the PHP session + remember-me) are HttpOnly, so this
 *        file never sees them — the browser attaches them automatically
 *        (credentials: 'same-origin').
 * COURSE: Java 8 (CSRF token on every POST, session cookie),
 *        Java 12 (reading HTTP status codes: 401, 403, 422, 500, 503).
 * CONNECTS TO: api/index.php (the router), store.js (loadState),
 *        main.js (act() wraps apiPost for every button and form),
 *        i18n.js (the fallback messages below are translated too).
 * =====================================================================
 */

import { t } from './i18n.js?v=20261230';

const ENDPOINT = 'api/index.php';
let csrfToken = '';

/** Error with the HTTP status and the server's field messages attached. */
export class ApiError extends Error {
  constructor(status, message, errors = {}, state = null) {
    super(message);
    this.status = status;   // e.g. 401, 403, 422, 500, 0 = no connection
    this.errors = errors;   // { fieldName: 'message' } for 422 (and 402: card declined)
    this.state = state;     // fresh state sent with 401/403, if any
  }
}

/** index.php embeds the first state (with its CSRF token) in the page. */
export function rememberCsrf(token) {
  if (typeof token === 'string' && token) csrfToken = token;
}

async function request(action, method, body, query = {}) {
  let response;
  const params = new URLSearchParams({ action, ...query });
  try {
    response = await fetch(`${ENDPOINT}?${params}`, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        ...(method === 'POST' ? { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken } : {}),
      },
      body: method === 'POST' ? JSON.stringify(body ?? {}) : undefined,
    });
  } catch {
    // Network down, Apache stopped, or index.php opened as file://
    throw new ApiError(0, t('Echoo could not reach its server. Is Apache running?'));
  }

  let payload;
  try {
    payload = await response.json();
  } catch {
    // PHP not running (Apache served the .php source) or a fatal error page.
    throw new ApiError(response.status || 0, t('The Echoo server sent an unexpected answer. Is PHP running in XAMPP?'));
  }

  if (payload?.state?.csrf) csrfToken = payload.state.csrf;
  if (!response.ok || payload.ok === false) {
    throw new ApiError(response.status, payload.error || t('Something went wrong.'), payload.errors || {}, payload.state || null);
  }
  return payload;
}

/** GET with extra query parameters, e.g. apiGet('books.search', { q: 'calculus' }). */
export const apiGet = (action, query = {}) => request(action, 'GET', undefined, query);
export const apiPost = (action, data = {}) => request(action, 'POST', data);
