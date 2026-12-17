import { sampleBooks, sampleMessages, sampleUsers, categories } from './data.js?v=20261217';

const KEY = 'echoo.frontend.v1';
const copy = value => JSON.parse(JSON.stringify(value));

function initialState() {
  return { users: copy(sampleUsers), books: copy(sampleBooks), categories: copy(categories), messages: copy(sampleMessages), currentUserId: null, favorites: { 'u-leon': ['b-003', 'b-005'], 'u-arta': ['b-002'] }, viewed: { 'u-leon': ['b-001', 'b-003', 'b-005'], 'u-arta': ['b-010'] }, reported: [] };
}

export function readState() {
  try { const stored = JSON.parse(localStorage.getItem(KEY)); if (stored && Array.isArray(stored.books) && Array.isArray(stored.users)) return { ...initialState(), ...stored, currentUserId: null }; }
  catch (error) { console.warn('Echoo demo state was reset.', error); }
  const state = initialState(); writeState(state); return state;
}
export function writeState(state) { localStorage.setItem(KEY, JSON.stringify({ ...state, currentUserId: null })); }
export function resetDemo() { const state = initialState(); writeState(state); return state; }
export function activeUser(state) { return state.users.find(user => user.id === state.currentUserId) || null; }
export function save(state) { writeState(state); return state; }
