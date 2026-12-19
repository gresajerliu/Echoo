/**
 * =====================================================================
 * ECHOO · assets/js/main.js — routing, buttons and forms
 * ---------------------------------------------------------------------
 * WHAT:  Draws the right page for the URL hash (#/explore, #/book/b-001…),
 *        and handles every click and form. Anything that CHANGES data
 *        (log in, save a book, favorite, message, admin tools…) is now
 *        sent to the PHP backend with act('<action>', data); the server
 *        checks it, saves it in MySQL and answers with the new state, and
 *        the page re-draws from that.
 * WHY:   Before, these handlers edited a localStorage copy directly, so
 *        nothing was shared between students and nothing was secure.
 *        The look and the flow of the site are unchanged.
 * COURSE: front-end side of the whole course: the actions it calls are
 *        listed in backend/routes.php (Java 11) and run through
 *        api/index.php (Java 8 login/CSRF, Java 9 validation, Java 10
 *        error handling, Java 12 status codes).
 * CONNECTS TO: api.js (apiPost / ApiError), store.js (state),
 *        views.js (page templates), api/health.php (setup check).
 * =====================================================================
 */
import { emptyState, readInitialState, loadState, replaceState, activeUser } from './store.js?v=20261221';
import { apiGet, apiPost, ApiError, rememberCsrf } from './api.js?v=20261221';
import { enhance } from './motion.js?v=20261221';
import { megaMenu, appShell, homeView, exploreView, categoriesView, detailsView, authView, accountTypeView, buyerDashboard, sellerDashboard, listingsView, addBookView, favoritesView, messagesView, profileView, profileEditView, aboutView, howView, adminView, esc } from './views.js?v=20261221';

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

function toast(message, icon='bi-check2-circle') {
  const item=document.createElement('div');item.className='echoo-toast';item.innerHTML=`<i class="bi ${icon}"></i>${esc(message)}`;toastRegion.append(item);setTimeout(()=>{item.style.opacity='0';item.style.transform='translateY(6px)';setTimeout(()=>item.remove(),220)},2700);
}

function requireUser(destination='#/login') { if (!state.currentUserId) { location.hash=destination; toast('Log in to continue.','bi-info-circle'); return false; } return true; }

/* ---------------------------------------------------------------------
 * act() — the bridge to the backend. Sends one action, puts the server's
 * new state into the page, shows the server's message as a toast, and
 * handles errors in one place:
 *   401 → you were logged out (timeout) → go to the login page
 *   422 → form problem → returned to the caller to show under the form
 *   other → toast with the server's (safe) message
 * Returns the response, or { failed: true, error } on failure.
 * ------------------------------------------------------------------- */
async function act(action, data = {}, { quiet = false, form = null } = {}) {
  const submit = form?.querySelector('[type="submit"]');
  if (submit) submit.disabled = true;           // no double submits
  try {
    const response = await apiPost(action, data);
    if (response.state) { replaceState(state, response.state); searchCache.clear(); }
    if (response.message && !quiet) toast(response.message);
    return response;
  } catch (error) {
    if (!(error instanceof ApiError)) { console.error(error); toast('Something went wrong in the page.', 'bi-exclamation-circle'); return { failed: true, error }; }
    if (error.state) replaceState(state, error.state);
    if (error.status === 422 && form) {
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

function render() {
  clearTimeout(routeTimer);
  if (!ready) { app.innerHTML = '<main class="simple-form-page"><div class="simple-form-head"><span class="eyebrow">ECHOO</span><h1>Opening the <em>bookshelf…</em></h1></div></main>'; return; }
  const {path,params}=parsedRoute();
  const user=activeUser(state);
  let body='';
  if(path==='/') body=homeView(state);
  else if(path==='/explore') {
    // Search, filters and sorting run in MySQL (books.search) — not in JS.
    const key=searchKey(params);const results=searchCache.get(key);
    if(!results){loadSearch(key);if(app.querySelector('.browse-page')){app.querySelector('.browse-page').setAttribute('aria-busy','true');return;}body='<main class="simple-form-page"><div class="simple-form-head"><span class="eyebrow">THE ECHOO BOOKSHELF</span><h1>Searching the <em>shelf…</em></h1></div></main>';}
    else body=exploreView(state,params,results);
  }
  else if(path==='/categories') body=categoriesView(state);
  else if(path.startsWith('/book/')) {
    const id=decodeURIComponent(path.slice(6));
    if(user) {
      // Update "recently viewed" at once, then tell the server (book.view).
      const viewed=state.viewed[user.id]||[]; state.viewed[user.id]=[id,...viewed.filter(item=>item!==id)].slice(0,8);
      act('book.view',{id},{quiet:true});
    }
    body=detailsView(state,id);
  }
  else if(path==='/account-type') body=accountTypeView();
  else if(path==='/login') body=authView(state,'login');
  else if(path==='/register') body=authView(state,'register',params.get('role')||'buyer');
  else if(path==='/forgot-password') body=`<main class="simple-form-page"><div class="simple-form-head"><a class="back-link" href="#/login" data-route="#/login"><i class="bi bi-arrow-left"></i> Back to log in</a><span class="eyebrow">ACCOUNT SUPPORT</span><h1>A little help for your <em>next chapter.</em></h1><p>Password recovery by email is not connected yet. Ask the Echoo admin to help you get back into your account.</p></div><div class="form-panel"><p class="form-note">For demo accounts, use password <b>echoo123</b>. You can also create a new account.</p><a class="btn btn-primary-echoo" href="#/account-type" data-route="#/account-type">Create an account <i class="bi bi-arrow-right"></i></a></div></main>`;
  else if(path==='/buyer'||path==='/buyer/dashboard') body=user?user.role==='admin'?adminView(state):buyerDashboard(state,user):authView(state,'login');
  else if(path==='/seller'||path==='/seller/dashboard') body=user?user.role==='seller'?sellerDashboard(state,user):user.role==='admin'?adminView(state):accountTypeView():authView(state,'login');
  else if(path==='/seller/listings') body=user?.role==='seller'?listingsView(state,user,params.get('status')||'all'):user?accountTypeView():authView(state,'login');
  else if(path==='/seller/add'||path.startsWith('/seller/edit/')) { const book=path.startsWith('/seller/edit/')?state.books.find(item=>item.id===decodeURIComponent(path.slice(13))):null;if(book&&book.sellerId===user?.id){pendingImages=book.images||[];pendingImage=book.image||'';removePendingImage=false;}else if(path==='/seller/add'){pendingImages=[];pendingImage='';removePendingImage=false;}body=user?.role==='seller'&&(!book||book.sellerId===user.id)?addBookView(state,user,book):user?accountTypeView():authView(state,'login'); }
  else if(path==='/favorites'||path==='/buyer/favorites') body=user?favoritesView(state,user):authView(state,'login');
  else if(path==='/messages'||path==='/buyer/messages'||path==='/seller/messages') body=user?messagesView(state,user,params):authView(state,'login');
  else if(path==='/profile/edit') body=user?profileEditView(user):authView(state,'login');
  else if(path==='/profile'||path.startsWith('/profile/')) body=user?profileView(state,user,path.startsWith('/profile/')?decodeURIComponent(path.slice(9)):''):authView(state,'login');
  else if(path==='/about') body=aboutView();
  else if(path==='/how-it-works') body=howView();
  else if(path==='/admin') body=user?.role==='admin'?adminView(state):user?buyerDashboard(state,user):authView(state,'login');
  else body=homeView(state);
  app.innerHTML=appShell(state,path,body);
  if(user?.avatarImage){app.querySelectorAll('.avatar').forEach(avatar=>{const match=state.users.find(item=>item.avatarImage&&item.initials===avatar.textContent.trim());if(match)avatar.innerHTML=`<img src="${esc(match.avatarImage)}" alt="">`;});}
  if(path==='/profile/edit'&&user){pendingProfileImage=user.avatarImage||'';const note=app.querySelector('.profile-edit-avatar small');if(note)note.textContent='JPG, PNG or WEBP · saved on the Echoo server.';}
  renderNotices();
  bindImagePreview();
  markActiveNav(path, params);
  enhance(app, path);   // page-enter + scroll-reveal motion (motion.js)
  document.title=`${titleFor(path)} · Echoo`;
  if(path==='/messages'&&params.get('book')) { const textarea=app.querySelector('.chat-compose textarea');textarea?.focus(); }
}

/** Only the filter names PHP understands, in a fixed order (stable cache key). */
function searchKey(params) {
  const query=new URLSearchParams();
  for(const name of ['q','category','condition','university','program','level','min','max','sort']){const value=params.get(name);if(value)query.set(name,value);}
  return query.toString();
}

/** Asks PHP for the Explore results, then redraws if we are still on that search. */
async function loadSearch(key) {
  try {
    const { data } = await apiGet('books.search', Object.fromEntries(new URLSearchParams(key)));
    searchCache.set(key, data);
  } catch (error) {
    searchCache.set(key, { books: [], universities: [], programs: [], total: 0 });
    toast(error.message || 'Search is not available right now.', 'bi-exclamation-circle');
  }
  const { path, params } = parsedRoute();
  if (path === '/explore' && searchKey(params) === key) render();
}

/** Shows the chosen university/condition/level in the open dropdown. */
function pickMegaItem(button) {
  const panel=app.querySelector('#mega-menu');if(!panel||button.classList.contains('selected'))return;
  panel.innerHTML=megaMenu(state,button.dataset.menu,Number(button.dataset.index)||0);
  panel.querySelector(`.mega-pick[data-index="${button.dataset.index}"]`)?.focus({preventScroll:true});
}

/** Underline the nav item that matches the page you are on. */
function markActiveNav(path, params) {
  const current = path==='/categories'||(path==='/explore'&&params.get('category')&&!params.get('university')&&!params.get('condition'))?'subjects'
    : path==='/explore'&&params.get('university')?'universities'
    : path==='/explore'&&params.get('condition')?'condition'
    : path==='/explore'&&params.get('level')?'levels':'';
  app.querySelectorAll('.mega-trigger').forEach(button=>button.classList.toggle('active',button.dataset.menu===current));
  app.querySelector('.nav-subjects')?.classList.toggle('active',current==='subjects');
}

/** Site notices from backend/data/notices.txt (Java 2) shown in the bell menu. */
function renderNotices() {
  const popover=app.querySelector('#notifications-popover');
  if(!popover||!state.notices?.length)return;
  for(const notice of state.notices){const item=document.createElement('button');item.type='button';item.dataset.action='notice-info';item.innerHTML=`<i class="bi bi-megaphone"></i><span><b>Echoo notice</b><small>${esc(notice)}</small></span>`;popover.append(item);}
}

function titleFor(path) {
  if(path==='/')return 'Every book has another story';
  return ({'/explore':'Explore books','/categories':'Categories','/login':'Log in','/register':'Create account','/buyer':'Buyer dashboard','/seller':'Seller dashboard','/seller/listings':'My listings','/seller/add':'Add a book','/favorites':'Favorites','/messages':'Messages','/profile':'My profile','/admin':'Admin dashboard','/about':'About Echoo','/how-it-works':'How it works'})[path]||'Bookshelf';
}

function go(route) { const hash=route.startsWith('#')?route:`#${route}`; if(location.hash===hash){render();window.scrollTo(0,0);} else location.hash=hash; }
window.addEventListener('hashchange',()=>{render();window.scrollTo(0,0);});

/** Log in through the server (auth.login). Returns the user, or null. */
async function login(email,password,remember=true,form=null) {
  const result=await act('auth.login',{email,password,remember},{quiet:true,form});
  if(result.failed)return null;
  return activeUser(state);
}

function homeFor(user) { return user.role==='admin'?'/admin':user.role==='seller'?'/seller':'/buyer'; }

async function logout() {
  const result=await act('auth.logout');
  if(!result.failed)go('/');
}

async function setFavorite(id) {
  if(!requireUser())return;
  const result=await act('favorite.toggle',{id});
  if(!result.failed){render();}
}

function compressImage(file) {
  return new Promise((resolve,reject)=>{const reader=new FileReader();reader.onerror=reject;reader.onload=()=>{const image=new Image();image.onerror=reject;image.onload=()=>{const max=900,scale=Math.min(1,max/Math.max(image.width,image.height));const canvas=document.createElement('canvas');canvas.width=Math.round(image.width*scale);canvas.height=Math.round(image.height*scale);canvas.getContext('2d').drawImage(image,0,0,canvas.width,canvas.height);resolve(canvas.toDataURL('image/jpeg',.76));};image.src=reader.result;};reader.readAsDataURL(file);});
}

function bindImagePreview() {
  const input=document.querySelector('#book-image-input');if(!input)return;
  const preview=document.querySelector('[data-image-preview]');const caption=document.querySelector('.image-dropzone span');const chooseLabel=document.querySelector('.image-dropzone b');
  if(caption)caption.textContent='One at a time · up to four photos · 8 MB each';
  const paintPhotos=()=>{if(preview)preview.innerHTML=pendingImages.map((image,index)=>`<img src="${esc(image)}" alt="Book photo ${index+1}">`).join('')+(pendingImages.length?'<button type="button" data-action="remove-image" aria-label="Remove photos"><i class="bi bi-x"></i></button>':'');if(chooseLabel)chooseLabel.textContent=pendingImages.length>=4?'Four photos selected':'Add a cover or another photo';};
  if(pendingImages.length)paintPhotos();
  input.addEventListener('change',async()=>{
    const files=Array.from(input.files||[]);if(!files.length)return;
    if(pendingImages.length+files.length>4){toast('Choose up to four photos in total.','bi-exclamation-circle');input.value='';return;}
    if(files.some(file=>!file.type.startsWith('image/')||file.size>8*1024*1024)){toast('Choose image files under 8 MB each.','bi-exclamation-circle');input.value='';return;}
    input.value='';
    try{const added=await Promise.all(files.map(compressImage));pendingImages=[...pendingImages,...added].slice(0,4);pendingImage=pendingImages[0]||'';removePendingImage=false;paintPhotos();const card=document.querySelector('.preview-card .book-art');if(card)card.outerHTML=`<div class="book-art uploaded-cover"><img src="${esc(pendingImage)}" alt="Cover preview"><span class="uploaded-cover-shade"></span><div class="uploaded-cover-title">${esc(document.querySelector('[name=title]')?.value||'Your book title')}</div><div class="uploaded-cover-author">${esc(document.querySelector('[name=author]')?.value||'Author name')}</div></div>`;}catch{toast('That photo could not be opened.','bi-exclamation-circle');input.value='';}
  });
}

app.addEventListener('click',async event=>{
  const routeLink=event.target.closest('[data-route]');
  if(routeLink){event.preventDefault();go(routeLink.dataset.route);return;}
  const fragmentLink=event.target.closest('a[href^="#"]:not([data-route])');
  if(fragmentLink){const target=document.getElementById(fragmentLink.getAttribute('href').slice(1));if(target){event.preventDefault();target.scrollIntoView({behavior:'smooth',block:'start'});return;}}
  const photoButton=event.target.closest('.profile-edit-avatar button');
  if(photoButton){const input=document.createElement('input');input.type='file';input.accept='image/*';input.hidden=true;input.addEventListener('change',async()=>{const file=input.files?.[0];if(!file)return;if(!file.type.startsWith('image/')||file.size>8*1024*1024){toast('Choose an image under 8 MB.','bi-exclamation-circle');return;}try{pendingProfileImage=await compressImage(file);const avatar=app.querySelector('.profile-edit-avatar .avatar');if(avatar)avatar.innerHTML=`<img src="${pendingProfileImage}" alt="Profile photo preview">`;photoButton.innerHTML='Photo selected <i class="bi bi-check2"></i>'; }catch{toast('That photo could not be opened.','bi-exclamation-circle');}});app.append(input);input.click();return;}
  const actionButton=event.target.closest('[data-action]');if(!actionButton)return;
  const action=actionButton.dataset.action,id=actionButton.dataset.id;
  if(action==='favorite'){event.preventDefault();setFavorite(id);}
  else if(action==='mega-toggle'){
    // LEVELS / UNIVERSITIES / CONDITION dropdowns share one panel; the content comes from views.js megaMenu().
    const panel=app.querySelector('#mega-menu');const name=actionButton.dataset.menu||'levels';
    const open=!(panel.classList.contains('open')&&panel.dataset.menu===name);
    if(open){panel.innerHTML=megaMenu(state,name,0);panel.dataset.menu=name;}
    panel.classList.toggle('open',open);panel.setAttribute('aria-hidden',String(!open));
    app.querySelectorAll('.mega-trigger').forEach(button=>{const mine=open&&button===actionButton;button.classList.toggle('menu-open',mine);button.setAttribute('aria-expanded',String(mine));});
  }
  else if(action==='mega-pick'){pickMegaItem(actionButton);}
  else if(action==='book-open'){const open=actionButton.classList.toggle('is-open');actionButton.setAttribute('aria-pressed',String(open));}
  else if(action==='bag-open'){go(state.currentUserId?'/messages':'/login');}
  else if(action==='header-sell'){const user=activeUser(state);if(!user)go('/account-type');else if(user.role==='seller')go('/seller/add');else if(user.role==='admin')go('/admin');else{const result=await act('role.switch',{role:'seller'});if(!result.failed)go('/seller/add');}}
  else if(action==='mobile-menu'){const open=actionButton.getAttribute('aria-expanded')!=='true';actionButton.setAttribute('aria-expanded',String(open));app.querySelector('.mobile-nav-panel')?.classList.toggle('open',open);}
  else if(action==='profile-menu'){app.querySelector('#profile-popover')?.classList.toggle('open');app.querySelector('#notifications-popover')?.classList.remove('open');}
  else if(action==='notifications'){app.querySelector('#notifications-popover')?.classList.toggle('open');app.querySelector('#profile-popover')?.classList.remove('open');}
  else if(action==='logout')logout();
  else if(action==='focus-search'){go('/explore');routeTimer=setTimeout(()=>app.querySelector('.explore-search input')?.focus(),40);}
  else if(action==='reset-filters')go('/explore');
  else if(action==='demo-login'){const role=actionButton.dataset.role;const email=role==='admin'?'admin@echoo.test':role==='seller'?'arta@student.echoo':'leon@student.echoo';const user=await login(email,'echoo123');if(user){toast(`Welcome, ${user.name.split(' ')[0]}.`);go(homeFor(user));}}
  else if(action==='toggle-password'){const input=actionButton.parentElement.querySelector('input');input.type=input.type==='password'?'text':'password';actionButton.innerHTML=`<i class="bi ${input.type==='password'?'bi-eye':'bi-eye-slash'}"></i>`;}
  else if(action==='edit-profile')go('/profile/edit');
  else if(action==='remove-image'){pendingImage='';pendingImages=[];removePendingImage=true;const preview=app.querySelector('[data-image-preview]');if(preview)preview.innerHTML='';const input=app.querySelector('#book-image-input');if(input)input.value='';}
  else if(action==='gallery-image'){const book=state.books.find(item=>item.id===id);const image=book?.images?.[Number(actionButton.dataset.index)];const stage=actionButton.closest('.product-art-stage');const cover=stage?.querySelector('.book-art>img');if(image&&cover){cover.src=image;stage.querySelectorAll('.product-thumbnails button').forEach(button=>button.classList.toggle('active',button===actionButton));}}
  else if(action==='switch-role'){const role=actionButton.dataset.role;if(['buyer','seller'].includes(role)){const result=await act('role.switch',{role},{quiet:true});if(!result.failed){toast(`Switched to your ${role} experience.`);go(role==='seller'?'/seller':'/buyer');}}}
  else if(action==='toggle-status'){const book=state.books.find(item=>item.id===id);if(book){const result=await act('book.status',{id,status:book.status==='Sold'?'Available':'Sold'});if(!result.failed)render();}}
  else if(action==='delete-book'){const book=state.books.find(item=>item.id===id);if(book&&confirm(`Delete “${book.title}” from your listings?`)){const result=await act('book.delete',{id});if(!result.failed)render();}}
  else if(action==='notice-message')go('/messages');
  else if(action==='notice-listing')go(state.currentUserId&&activeUser(state).role==='seller'?'/seller/add':'/account-type');
  else if(action==='toggle-filters'){const sidebar=actionButton.closest('.filter-sidebar');const open=!sidebar.classList.contains('open');sidebar.classList.toggle('open',open);actionButton.setAttribute('aria-expanded',String(open));actionButton.innerHTML=`<i class="bi bi-sliders"></i> ${open?'Hide':'Show'} filters`;}
  else if(action==='notice-info'){app.querySelector('#notifications-popover')?.classList.remove('open');}
  else if(action==='report-book'){if(!requireUser())return;const reason=prompt('What should Echoo review about this listing?','');if(reason?.trim()){const result=await act('report.create',{id,reason:reason.trim()});if(!result.failed)render();}}
  else if(action==='admin-delete-book'){const book=state.books.find(item=>item.id===id);if(book&&confirm(`Remove “${book.title}” from the marketplace?`)){const result=await act('admin.book.delete',{id});if(!result.failed)render();}}
  else if(action==='admin-delete-user'){const other=state.users.find(item=>item.id===id);if(other&&other.id!==state.currentUserId&&confirm(`Remove ${other.name} and their listings from Echoo?`)){const result=await act('admin.user.delete',{id});if(!result.failed)render();}}
  else if(action==='add-category'){const name=prompt('New subject name:');if(name?.trim()){const result=await act('category.add',{name:name.trim()});if(!result.failed)render();}}
  else if(action==='edit-category'){const category=state.categories.find(item=>item.id===id);const name=prompt('Update subject name:',category?.name||'');if(category&&name?.trim()){const result=await act('category.edit',{id,name:name.trim()});if(!result.failed)render();}}
  else if(action==='delete-category'){const category=state.categories.find(item=>item.id===id);if(id==='other'){toast('Keep Other subjects as a home for uncategorized books.','bi-info-circle');return;}if(category&&confirm(`Remove ${category.name}? Existing books will move under Other subjects.`)){const result=await act('category.delete',{id});if(!result.failed)render();}}
  else if(action==='resolve-report'){const result=await act('report.resolve',{id});if(!result.failed)render();}
});

document.addEventListener('keydown',event=>{if(event.key==='Escape'){const panel=app.querySelector('#mega-menu.open');if(panel){panel.classList.remove('open');panel.setAttribute('aria-hidden','true');const trigger=app.querySelector('.mega-trigger.menu-open');app.querySelectorAll('.mega-trigger').forEach(b=>{b.classList.remove('menu-open');b.setAttribute('aria-expanded','false');});trigger?.focus();}}});
app.addEventListener('mouseover',event=>{const item=event.target.closest('.mega-pick');if(item&&window.matchMedia('(hover: hover)').matches)pickMegaItem(item);});

app.addEventListener('submit',async event=>{
  const form=event.target.closest('[data-form]');if(!form)return;event.preventDefault();
  const kind=form.dataset.form;const data=new FormData(form);
  const error=form.querySelector('[data-error]');if(error)error.textContent='';
  if(kind==='search'){const q=String(data.get('q')||'').trim();go(`/explore${q?`?q=${encodeURIComponent(q)}`:''}`);}
  else if(kind==='explore-search'){const {params}=parsedRoute();const q=String(data.get('q')||'').trim();if(q)params.set('q',q);else params.delete('q');go(`/explore${params.size?`?${params}`:''}`);}
  else if(kind==='filters'){const next=new URLSearchParams();for(const key of ['category','condition','university','program','min','max']){const value=String(data.get(key)||'').trim();if(value)next.set(key,value);}const {params}=parsedRoute();if(params.get('q'))next.set('q',params.get('q'));go(`/explore${next.size?`?${next}`:''}`);}
  else if(kind==='login'){
    const user=await login(String(data.get('email')||''),String(data.get('password')||''),Boolean(data.get('remember')),form);
    if(user){toast(`Welcome back, ${user.name.split(' ')[0]}.`);go(homeFor(user));}
  }
  else if(kind==='register'){
    // Quick checks in the browser for comfort; the server checks everything again (Java 9).
    const password=String(data.get('password')||''),confirmPassword=String(data.get('confirm')||'');
    if(password.length<6){error.textContent='Choose a password with at least 6 characters.';return;}
    if(password!==confirmPassword){error.textContent='Those passwords do not match yet.';return;}
    const result=await act('auth.register',{name:String(data.get('name')||'').trim(),email:String(data.get('email')||'').trim(),password,confirm:confirmPassword,role:String(data.get('role')||'buyer'),university:String(data.get('university')||'').trim(),faculty:String(data.get('faculty')||'').trim(),program:String(data.get('program')||'').trim()},{form});
    if(!result.failed){const user=activeUser(state);go(user?.role==='seller'?'/seller':'/buyer');}
  }
  else if(kind==='book'){
    const user=activeUser(state);if(!user||user.role!=='seller')return;
    const bookId=form.dataset.id||'';const old=state.books.find(item=>item.id===bookId);
    const payload={id:bookId};
    for(const key of ['title','author','isbn','category','description','price','originalPrice','condition','university','faculty','program','course'])payload[key]=String(data.get(key)||'').trim();
    payload.images=removePendingImage?[]:pendingImages.length?pendingImages:old?.images||[];
    const result=await act('book.save',payload,{form});
    if(!result.failed){pendingImage='';pendingImages=[];removePendingImage=false;go('/seller/listings');}
  }
  else if(kind==='profile'){
    const user=activeUser(state);if(!user)return;
    const payload={name:String(data.get('name')||'').trim(),university:String(data.get('university')||'').trim(),faculty:String(data.get('faculty')||'').trim(),program:String(data.get('program')||'').trim(),bio:String(data.get('bio')||'').trim(),avatar:pendingProfileImage||null};
    const result=await act('profile.save',payload,{form});
    if(!result.failed){pendingProfileImage='';go('/profile');}
  }
  else if(kind==='message'){
    const user=activeUser(state);if(!user)return;const text=String(data.get('message')||'').trim();if(!text)return;
    const result=await act('message.send',{text,to:form.dataset.to,bookId:form.dataset.book||'',thread:form.dataset.thread||''},{form});
    if(!result.failed)go(`/messages?thread=${encodeURIComponent(result.data.thread)}`);
  }
});

app.addEventListener('change',async event=>{
  if(event.target.matches('[data-change="sort-books"]')){const {params}=parsedRoute();params.set('sort',event.target.value);go(`/explore?${params}`);}
  if(event.target.matches('[data-change="status"]')){await act('book.status',{id:event.target.dataset.id,status:event.target.value});render();}
});

app.addEventListener('input',event=>{
  if(event.target.matches('[data-admin-search]')){const type=event.target.dataset.adminSearch;const q=event.target.value.trim().toLowerCase();app.querySelectorAll(`[data-admin-row="${type}"]`).forEach(row=>row.hidden=!row.dataset.search.includes(q));}
  if(event.target.matches('[data-live-preview]')){
    const field=event.target.name;const target=app.querySelector(`[data-preview-${field}]`);if(target)target.textContent=event.target.value||({title:'Your book title',author:'Author name'}[field]||'');
    if(field==='category'){const category=state.categories.find(item=>item.id===event.target.value);app.querySelector('[data-preview-category]').textContent=category?.name||'Category';}
    if(field==='condition')app.querySelector('[data-preview-condition]').textContent=event.target.value||'Condition';
    if(field==='title')app.querySelector('.preview-card .art-title')?.replaceChildren(document.createTextNode(event.target.value||'Your book title'));
    if(field==='author')app.querySelector('.preview-card .art-author')?.replaceChildren(document.createTextNode(event.target.value||'Author name'));
    if(field==='price')app.querySelector('[data-preview-price]').textContent=event.target.value?new Intl.NumberFormat('en-GB',{style:'currency',currency:'EUR',maximumFractionDigits:0}).format(Number(event.target.value)):'€ —';
  }
});

document.addEventListener('click',event=>{
  const anchor=event.target.closest('a[href^="#"]:not([data-route])');if(anchor){const section=document.getElementById(anchor.getAttribute('href').slice(1));if(section){event.preventDefault();section.scrollIntoView({behavior:'smooth',block:'start'});}}
  if(!event.target.closest('.profile-menu-wrap')&&!event.target.closest('#profile-popover'))app.querySelector('#profile-popover')?.classList.remove('open');
  if(!event.target.closest('#notifications-popover')&&!event.target.closest('.notification-trigger'))app.querySelector('#notifications-popover')?.classList.remove('open');
  if(!event.target.closest('#mega-menu')&&!event.target.closest('.mega-trigger')){const menu=app.querySelector('#mega-menu');menu?.classList.remove('open');menu?.setAttribute('aria-hidden','true');app.querySelectorAll('.mega-trigger').forEach(b=>{b.classList.remove('menu-open');b.setAttribute('aria-expanded','false');});}
});

/* ---------------------------------------------------------------------
 * Setup help — shown when the backend can't be reached. Asks
 * api/health.php (Java 12) what is missing and explains the fix.
 * ------------------------------------------------------------------- */
async function checkBackend() {
  let health=null;
  try{const response=await fetch('api/health.php',{credentials:'same-origin'});health=await response.json();}catch{health=null;}
  return health;
}

function setupView(message, health) {
  const step=!health?'Start <b>Apache</b> in the XAMPP Control Panel and open this page through <code>http://localhost/Echoo/</code> (not as a file).'
    :health.database!=='ok'?'Start <b>MySQL</b> in XAMPP, then open the installer below.'
    :'The database exists but is not set up yet. Open the installer below.';
  return `<main class="simple-form-page"><div class="simple-form-head"><span class="eyebrow">ECHOO SETUP</span><h1>Echoo needs its <em>server.</em></h1><p>${esc(message)}</p></div><div class="form-panel"><p class="form-note">${step}</p><p class="form-note">Command line alternative: <code>C:\\xampp\\php\\php.exe backend\\install.php</code></p><a class="btn btn-primary-echoo" href="api/install.php">Open the installer <i class="bi bi-arrow-right"></i></a> <button class="btn btn-outline-secondary" type="button" onclick="location.reload()">Try again</button></div></main>`;
}

async function boot() {
  // 1st choice: the state PHP printed into index.php (no extra request).
  const initial = readInitialState();
  if (initial) {
    replaceState(state, initial);
    rememberCsrf(initial.csrf);
    ready = true;
    render();
    return;
  }
  // Otherwise (e.g. page cached or DB just started) ask the API.
  render();
  try {
    replaceState(state, await loadState());
    ready = true;
    render();
  } catch (error) {
    const health = await checkBackend();
    app.innerHTML = setupView(error.message || 'The backend is not reachable.', health);
  }
}

boot();
