/**
 * =====================================================================
 * ECHOO · assets/js/i18n.js — English ⇄ Albanian in the browser
 * ---------------------------------------------------------------------
 * WHAT:  t('English text', { name: 'Leon' }) returns the text in the
 *        visitor's language, plus money/date formats for that language
 *        (€12 / 12 €, "24 Dec 2026" / "24 dhj 2026").
 * WHY:   The page templates are written in English, and every visible
 *        string goes through t(). The Albanian dictionary is the SAME file
 *        PHP uses (backend/data/translations-sq.json): footer.php puts it
 *        into the page, and prefs.save sends it again when the visitor
 *        switches language — so the switch is instant, without a reload.
 *        Unknown text simply stays English, it never breaks the page.
 * COURSE: front-end side of the language cookie (Java 7) and of reading a
 *        data file in PHP (Java 2).
 * CONNECTS TO: views.js + main.js (t, money, dates), components/footer.php
 *        (#echoo-i18n), backend/lib/helpers.php → echoo_t() (same rules).
 * =====================================================================
 */

let lang = 'en';
let dictionary = {};

/** Switch language. The dictionary is only needed (and kept) for Albanian. */
export function setLanguage(next, dict) {
  lang = next === 'sq' ? 'sq' : 'en';
  if (lang === 'sq' && dict && typeof dict === 'object') dictionary = dict;
  document.documentElement.lang = lang;
}

/** The dictionary footer.php printed into the page (or null). */
export function readDictionary() {
  const tag = document.getElementById('echoo-i18n');
  if (!tag) return null;
  try { return JSON.parse(tag.textContent); } catch { return null; }
}

export const getLang = () => lang;

/**
 * Translate, then fill {placeholders}. Values are inserted as given:
 * escape them first with esc() when the result goes into HTML.
 */
export function t(text, vars) {
  let out = lang === 'sq' && Object.prototype.hasOwnProperty.call(dictionary, text) ? dictionary[text] : text;
  if (vars) for (const [key, value] of Object.entries(vars)) out = out.split(`{${key}}`).join(String(value));
  return out;
}

/** Choose the singular or plural English key, then translate: plural(n, '{n} book', '{n} books'). */
export const plural = (n, one, many) => t(n === 1 ? one : many, { n });

/*
 * Albanian month/day names — the same multidimensional array as PHP's
 * ECHOO_CALENDAR (backend/lib/helpers.php, Java 3). They are written out
 * because many browsers ship without Albanian locale data: Intl quietly
 * falls back to English ("December 24") there. English uses Intl.
 */
const CALENDAR_SQ = {
  months: ['janar', 'shkurt', 'mars', 'prill', 'maj', 'qershor', 'korrik', 'gusht', 'shtator', 'tetor', 'nëntor', 'dhjetor'],
  short: ['jan', 'shk', 'mar', 'pri', 'maj', 'qer', 'kor', 'gus', 'sht', 'tet', 'nën', 'dhj'],
  dshort: ['DIE', 'HËN', 'MAR', 'MËR', 'ENJ', 'PRE', 'SHT'],
};
const two = n => String(n).padStart(2, '0');

/** €12 / €12.50 in English, 12 € / 12,50 € in Albanian (like echoo_format_money in PHP). */
export function money(value, digits = 0) {
  const amount = Number(value) || 0;
  if (lang !== 'sq') return new Intl.NumberFormat('en-GB', { style: 'currency', currency: 'EUR', minimumFractionDigits: digits, maximumFractionDigits: digits }).format(amount);
  const [whole, cents] = Math.abs(amount).toFixed(digits).split('.');
  return `${amount < 0 ? '-' : ''}${whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${cents ? `,${cents}` : ''} €`;
}
const en = options => value => new Intl.DateTimeFormat('en-GB', options).format(new Date(value));
const sq = format => value => format(new Date(value));
export const dateText = value => (lang === 'sq' ? sq(d => `${d.getDate()} ${CALENDAR_SQ.short[d.getMonth()]} ${d.getFullYear()}`) : en({ day: 'numeric', month: 'short', year: 'numeric' }))(value);
export const shortDate = value => (lang === 'sq' ? sq(d => `${d.getDate()} ${CALENDAR_SQ.short[d.getMonth()]}`) : en({ month: 'short', day: 'numeric' }))(value);
export const monthYear = value => (lang === 'sq' ? sq(d => `${CALENDAR_SQ.months[d.getMonth()]} ${d.getFullYear()}`) : en({ month: 'long', year: 'numeric' }))(value);
export const dateTimeText = value => (lang === 'sq'
  ? sq(d => `${d.getDate()} ${CALENDAR_SQ.months[d.getMonth()]} ${d.getFullYear()}, ${two(d.getHours())}:${two(d.getMinutes())}`)
  : en({ day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }))(value);
export const weekdayShort = value => (lang === 'sq' ? CALENDAR_SQ.dshort[new Date(value).getDay()] : en({ weekday: 'short' })(value).toUpperCase());
