import { readState, save, activeUser } from './store.js?v=20261218';
import { appShell, homeView, exploreView, categoriesView, detailsView, authView, accountTypeView, buyerDashboard, sellerDashboard, listingsView, addBookView, favoritesView, messagesView, profileView, profileEditView, aboutView, howView, adminView, esc } from './views.js?v=20261218';

let state = readState();
let pendingImage = '';
let pendingImages = [];
let pendingProfileImage = '';
let removePendingImage = false;
let routeTimer;

const app = document.querySelector('#app');
const toastRegion = document.querySelector('#toast-region');
const today = () => new Date().toISOString().slice(0, 10);
const makeId = prefix => `${prefix}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2,7)}`;

function restoreSession() {
  const id = sessionStorage.getItem('echoo.session') || localStorage.getItem('echoo.remembered');
  if (id && state.users.some(user => user.id === id)) state.currentUserId = id;
}
restoreSession();

function parsedRoute() {
  const raw = location.hash.replace(/^#/, '') || '/';
  const split = raw.split('?');
  return { path: split[0] || '/', params: new URLSearchParams(split.slice(1).join('?')) };
}

function toast(message, icon='bi-check2-circle') {
  const item=document.createElement('div');item.className='echoo-toast';item.innerHTML=`<i class="bi ${icon}"></i>${esc(message)}`;toastRegion.append(item);setTimeout(()=>{item.style.opacity='0';item.style.transform='translateY(6px)';setTimeout(()=>item.remove(),220)},2700);
}

function requireUser(destination='#/login') { if (!state.currentUserId) { location.hash=destination; toast('Log in to continue.','bi-info-circle'); return false; } return true; }

function render() {
  clearTimeout(routeTimer);
  const {path,params}=parsedRoute();
  const user=activeUser(state);
  let body='';
  if(path==='/') body=homeView(state);
  else if(path==='/explore') body=exploreView(state,params);
  else if(path==='/categories') body=categoriesView(state);
  else if(path.startsWith('/book/')) {
    const id=decodeURIComponent(path.slice(6));
    if(user) { const viewed=state.viewed[user.id]||[]; state.viewed[user.id]=[id,...viewed.filter(item=>item!==id)].slice(0,8); save(state); }
    body=detailsView(state,id);
  }
  else if(path==='/account-type') body=accountTypeView();
  else if(path==='/login') body=authView(state,'login');
  else if(path==='/register') body=authView(state,'register',params.get('role')||'buyer');
  else if(path==='/forgot-password') body=`<main class="simple-form-page"><div class="simple-form-head"><a class="back-link" href="#/login" data-route="#/login"><i class="bi bi-arrow-left"></i> Back to log in</a><span class="eyebrow">ACCOUNT SUPPORT</span><h1>A little help for your <em>next chapter.</em></h1><p>This is a frontend demo, so password recovery is not connected to an email service.</p></div><div class="form-panel"><p class="form-note">For demo accounts, use password <b>echoo123</b>. You can also create a new local demo account.</p><a class="btn btn-primary-echoo" href="#/account-type" data-route="#/account-type">Create a demo account <i class="bi bi-arrow-right"></i></a></div></main>`;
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
  if(user?.avatarImage){app.querySelectorAll('.avatar').forEach(avatar=>{const match=state.users.find(item=>item.avatarImage&&item.initials===avatar.textContent.trim());if(match)avatar.innerHTML=`<img src="${match.avatarImage}" alt="">`;});}
  if(path==='/profile/edit'&&user){pendingProfileImage=user.avatarImage||'';const note=app.querySelector('.profile-edit-avatar small');if(note)note.textContent='Profile photo is saved in this browser only.';}
  bindImagePreview();
  document.title=`${titleFor(path)} · Echoo`;
  if(path==='/messages'&&params.get('book')) { const textarea=app.querySelector('.chat-compose textarea');textarea?.focus(); }
}

function titleFor(path) {
  if(path==='/')return 'Every book has another story';
  return ({'/explore':'Explore books','/categories':'Categories','/login':'Log in','/register':'Create account','/buyer':'Buyer dashboard','/seller':'Seller dashboard','/seller/listings':'My listings','/seller/add':'Add a book','/favorites':'Favorites','/messages':'Messages','/profile':'My profile','/admin':'Admin dashboard','/about':'About Echoo','/how-it-works':'How it works'})[path]||'Bookshelf';
}

function go(route) { const hash=route.startsWith('#')?route:`#${route}`; if(location.hash===hash){render();window.scrollTo(0,0);} else location.hash=hash; }
window.addEventListener('hashchange',()=>{render();window.scrollTo(0,0);});

function login(email,password,remember=true) {
  const user=state.users.find(item=>item.email.toLowerCase()===email.trim().toLowerCase()&&item.password===password);
  if(!user)return false;
  state.currentUserId=user.id;
  sessionStorage.setItem('echoo.session',user.id);
  if(remember)localStorage.setItem('echoo.remembered',user.id);else localStorage.removeItem('echoo.remembered');
  save(state);return user;
}

function logout() {
  state.currentUserId=null;sessionStorage.removeItem('echoo.session');localStorage.removeItem('echoo.remembered');save(state);go('/');toast('You are signed out.');
}

function setFavorite(id) {
  if(!requireUser())return;
  const user=activeUser(state);const items=state.favorites[user.id]||[];const exists=items.includes(id);
  state.favorites[user.id]=exists?items.filter(bookId=>bookId!==id):[id,...items];save(state);render();toast(exists?'Removed from your favorites.':'Saved to your favorites.',exists?'bi-heart':'bi-heart-fill');
}

function compressImage(file) {
  return new Promise((resolve,reject)=>{const reader=new FileReader();reader.onerror=reject;reader.onload=()=>{const image=new Image();image.onerror=reject;image.onload=()=>{const max=900,scale=Math.min(1,max/Math.max(image.width,image.height));const canvas=document.createElement('canvas');canvas.width=Math.round(image.width*scale);canvas.height=Math.round(image.height*scale);canvas.getContext('2d').drawImage(image,0,0,canvas.width,canvas.height);resolve(canvas.toDataURL('image/jpeg',.76));};image.src=reader.result;};reader.readAsDataURL(file);});
}

function bindImagePreview() {
  const input=document.querySelector('#book-image-input');if(!input)return;
  const preview=document.querySelector('[data-image-preview]');const caption=document.querySelector('.image-dropzone span');const chooseLabel=document.querySelector('.image-dropzone b');
  if(caption)caption.textContent='One at a time · up to four photos · 8 MB each';
  const paintPhotos=()=>{if(preview)preview.innerHTML=pendingImages.map((image,index)=>`<img src="${image}" alt="Book photo ${index+1}">`).join('')+(pendingImages.length?'<button type="button" data-action="remove-image" aria-label="Remove photos"><i class="bi bi-x"></i></button>':'');if(chooseLabel)chooseLabel.textContent=pendingImages.length>=4?'Four photos selected':'Add a cover or another photo';};
  if(pendingImages.length)paintPhotos();
  input.addEventListener('change',async()=>{
    const files=Array.from(input.files||[]);if(!files.length)return;
    if(pendingImages.length+files.length>4){toast('Choose up to four photos in total.','bi-exclamation-circle');input.value='';return;}
    if(files.some(file=>!file.type.startsWith('image/')||file.size>8*1024*1024)){toast('Choose image files under 8 MB each.','bi-exclamation-circle');input.value='';return;}
    input.value='';
    try{const added=await Promise.all(files.map(compressImage));pendingImages=[...pendingImages,...added].slice(0,4);pendingImage=pendingImages[0]||'';removePendingImage=false;paintPhotos();const card=document.querySelector('.preview-card .book-art');if(card)card.outerHTML=`<div class="book-art uploaded-cover"><img src="${pendingImage}" alt="Cover preview"><span class="uploaded-cover-shade"></span><div class="uploaded-cover-title">${esc(document.querySelector('[name=title]')?.value||'Your book title')}</div><div class="uploaded-cover-author">${esc(document.querySelector('[name=author]')?.value||'Author name')}</div></div>`;}catch{toast('That photo could not be opened.','bi-exclamation-circle');input.value='';}
  });
}

app.addEventListener('click',event=>{
  const routeLink=event.target.closest('[data-route]');
  if(routeLink){event.preventDefault();go(routeLink.dataset.route);return;}
  const fragmentLink=event.target.closest('a[href^="#"]:not([data-route])');
  if(fragmentLink){const target=document.getElementById(fragmentLink.getAttribute('href').slice(1));if(target){event.preventDefault();target.scrollIntoView({behavior:'smooth',block:'start'});return;}}
  const photoButton=event.target.closest('.profile-edit-avatar button');
  if(photoButton){const input=document.createElement('input');input.type='file';input.accept='image/*';input.hidden=true;input.addEventListener('change',async()=>{const file=input.files?.[0];if(!file)return;if(!file.type.startsWith('image/')||file.size>8*1024*1024){toast('Choose an image under 8 MB.','bi-exclamation-circle');return;}try{pendingProfileImage=await compressImage(file);const avatar=app.querySelector('.profile-edit-avatar .avatar');if(avatar)avatar.innerHTML=`<img src="${pendingProfileImage}" alt="Profile photo preview">`;photoButton.innerHTML='Photo selected <i class="bi bi-check2"></i>'; }catch{toast('That photo could not be opened.','bi-exclamation-circle');}});app.append(input);input.click();return;}
  const actionButton=event.target.closest('[data-action]');if(!actionButton)return;
  const action=actionButton.dataset.action,id=actionButton.dataset.id;
  if(action==='favorite'){event.preventDefault();setFavorite(id);}
  else if(action==='mega-toggle'){const menu=app.querySelector('#mega-menu');const open=!menu?.classList.contains('open');menu?.classList.toggle('open',open);menu?.setAttribute('aria-hidden',String(!open));actionButton.setAttribute('aria-expanded',String(open));}
  else if(action==='mega-level'){const levels={'Elementary (1–5)':['Grade 1','Grades 2–3','Grades 4–5','Practice books'],'Lower Secondary (6–9)':['Grades 6–7','Grades 8–9','Workbooks','Exam preparation'],'High School (10–12)':['Grade 10','Grade 11','Grade 12','Exam preparation'],'Bachelor':['Year 1','Year 2','Year 3','Core textbooks'],'Master':['Coursework','Research methods','Thesis writing','Specialized texts'],'Doctorate':['Research design','Methodology','Dissertation','Academic writing']};const level=actionButton.dataset.level||'Bachelor';app.querySelectorAll('.mega-level').forEach(button=>{const selected=button===actionButton;button.classList.toggle('selected',selected);button.innerHTML=`${button.dataset.level}${selected?'<i class="bi bi-arrow-right"></i>':''}`;});const query=`#/explore?level=${encodeURIComponent(level)}`;const list=app.querySelector('.mega-class-list');if(list)list.innerHTML=(levels[level]||[]).map(item=>`<a href="${query}" data-route="${query}"><span>▪</span>${item}<i class="bi bi-arrow-right"></i></a>`).join('');const all=app.querySelector('.mega-all-levels');if(all){all.href=query;all.dataset.route=query;}}
  else if(action==='book-open'){const open=actionButton.classList.toggle('is-open');actionButton.setAttribute('aria-pressed',String(open));}
  else if(action==='bag-open'){go(state.currentUserId?'/messages':'/login');}
  else if(action==='header-sell'){const user=activeUser(state);if(!user)go('/account-type');else if(user.role==='seller')go('/seller/add');else if(user.role==='admin')go('/admin');else{user.role='seller';save(state);toast('Your account is ready to list a book.');go('/seller/add');}}
  else if(action==='mobile-menu'){const open=actionButton.getAttribute('aria-expanded')!=='true';actionButton.setAttribute('aria-expanded',String(open));app.querySelector('.mobile-nav-panel')?.classList.toggle('open',open);}
  else if(action==='profile-menu'){app.querySelector('#profile-popover')?.classList.toggle('open');app.querySelector('#notifications-popover')?.classList.remove('open');}
  else if(action==='notifications'){app.querySelector('#notifications-popover')?.classList.toggle('open');app.querySelector('#profile-popover')?.classList.remove('open');}
  else if(action==='logout')logout();
  else if(action==='focus-search'){go('/explore');routeTimer=setTimeout(()=>app.querySelector('.explore-search input')?.focus(),40);}
  else if(action==='reset-filters')go('/explore');
  else if(action==='demo-login'){const role=actionButton.dataset.role;const email=role==='admin'?'admin@echoo.test':role==='seller'?'arta@student.echoo':'leon@student.echoo';const user=login(email,'echoo123');if(user){toast(`Welcome, ${user.name.split(' ')[0]}.`);go(role==='admin'?'/admin':role==='seller'?'/seller':'/buyer');}}
  else if(action==='toggle-password'){const input=actionButton.parentElement.querySelector('input');input.type=input.type==='password'?'text':'password';actionButton.innerHTML=`<i class="bi ${input.type==='password'?'bi-eye':'bi-eye-slash'}"></i>`;}
  else if(action==='edit-profile')go('/profile/edit');
  else if(action==='remove-image'){pendingImage='';pendingImages=[];removePendingImage=true;const preview=app.querySelector('[data-image-preview]');if(preview)preview.innerHTML='';const input=app.querySelector('#book-image-input');if(input)input.value='';}
  else if(action==='gallery-image'){const book=state.books.find(item=>item.id===id);const image=book?.images?.[Number(actionButton.dataset.index)];const stage=actionButton.closest('.product-art-stage');const cover=stage?.querySelector('.book-art>img');if(image&&cover){cover.src=image;stage.querySelectorAll('.product-thumbnails button').forEach(button=>button.classList.toggle('active',button===actionButton));}}
  else if(action==='switch-role'){const user=activeUser(state);if(user&&['buyer','seller'].includes(actionButton.dataset.role)){user.role=actionButton.dataset.role;save(state);toast(`Switched to your ${user.role} experience.`);go(user.role==='seller'?'/seller':'/buyer');}}
  else if(action==='toggle-status'){const book=state.books.find(item=>item.id===id);if(book){book.status=book.status==='Sold'?'Available':'Sold';save(state);render();toast(`Listing marked ${book.status.toLowerCase()}.`);}}
  else if(action==='delete-book'){const book=state.books.find(item=>item.id===id);if(book&&confirm(`Delete “${book.title}” from your listings?`)){state.books=state.books.filter(item=>item.id!==id);save(state);render();toast('Listing deleted.');}}
  else if(action==='notice-message')go('/messages');
  else if(action==='notice-listing')go(state.currentUserId&&activeUser(state).role==='seller'?'/seller/add':'/account-type');
  else if(action==='report-book'){const reason=prompt('What should Echoo review about this listing?','');if(reason?.trim()){state.reported.push({id:makeId('r'),bookId:id,reason:reason.trim(),date:today()});save(state);render();toast('Report sent for review.');}}
  else if(action==='admin-delete-book'){const book=state.books.find(item=>item.id===id);if(book&&confirm(`Remove “${book.title}” from the demo marketplace?`)){state.books=state.books.filter(item=>item.id!==id);save(state);render();toast('Listing removed from the demo.');}}
  else if(action==='admin-delete-user'){const other=state.users.find(item=>item.id===id);if(other&&other.id!==state.currentUserId&&confirm(`Remove ${other.name} and their listings from this demo?`)){state.users=state.users.filter(item=>item.id!==id);state.books=state.books.filter(book=>book.sellerId!==id);delete state.favorites[id];save(state);render();toast('Student account removed from the demo.');}}
  else if(action==='add-category'){const name=prompt('New subject name:');if(name?.trim()){const slug=name.toLowerCase().trim().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'');state.categories.push({id:slug||makeId('subject'),name:name.trim(),icon:'bi-journal-bookmark',count:0});save(state);render();toast('Subject added.');}}
  else if(action==='edit-category'){const category=state.categories.find(item=>item.id===id);const name=prompt('Update subject name:',category?.name||'');if(category&&name?.trim()){category.name=name.trim();save(state);render();toast('Subject updated.');}}
  else if(action==='delete-category'){const category=state.categories.find(item=>item.id===id);if(id==='other'){toast('Keep Other subjects as a home for uncategorized books.','bi-info-circle');return;}if(category&&confirm(`Remove ${category.name}? Existing books will move under Other subjects.`)){state.books.forEach(book=>{if(book.category===id)book.category='other';});state.categories=state.categories.filter(item=>item.id!==id);save(state);render();toast('Subject removed.');}}
  else if(action==='resolve-report'){state.reported=state.reported.filter(report=>report.id!==id);save(state);render();toast('Report resolved.');}
});

app.addEventListener('submit',event=>{
  const form=event.target.closest('[data-form]');if(!form)return;event.preventDefault();
  const kind=form.dataset.form;const data=new FormData(form);
  if(kind==='search'){const q=String(data.get('q')||'').trim();go(`/explore${q?`?q=${encodeURIComponent(q)}`:''}`);}
  else if(kind==='explore-search'){const {params}=parsedRoute();const q=String(data.get('q')||'').trim();if(q)params.set('q',q);else params.delete('q');go(`/explore${params.size?`?${params}`:''}`);}
  else if(kind==='filters'){const next=new URLSearchParams();for(const key of ['category','condition','university','program','min','max']){const value=String(data.get(key)||'').trim();if(value)next.set(key,value);}const {params}=parsedRoute();if(params.get('q'))next.set('q',params.get('q'));go(`/explore${next.size?`?${next}`:''}`);}
  else if(kind==='login'){
    const user=login(String(data.get('email')||''),String(data.get('password')||''),Boolean(data.get('remember')));if(!user){form.querySelector('[data-error]').textContent='That email and password combination was not found. Try a demo account below.';return;}toast(`Welcome back, ${user.name.split(' ')[0]}.`);go(user.role==='admin'?'/admin':user.role==='seller'?'/seller':'/buyer');
  }
  else if(kind==='register'){
    const name=String(data.get('name')||'').trim(),email=String(data.get('email')||'').trim().toLowerCase(),password=String(data.get('password')||''),confirmPassword=String(data.get('confirm')||''),role=String(data.get('role')||'buyer');
    const error=form.querySelector('[data-error]');
    if(password.length<6){error.textContent='Choose a password with at least 6 characters.';return;}
    if(password!==confirmPassword){error.textContent='Those passwords do not match yet.';return;}
    if(state.users.some(item=>item.email.toLowerCase()===email)){error.textContent='There is already a demo account with that email.';return;}
    const user={id:makeId('u'),name,email,password,role:role==='seller'?'seller':'buyer',university:String(data.get('university')||'').trim(),faculty:String(data.get('faculty')||'').trim(),program:String(data.get('program')||'').trim(),joined:today(),bio:'New to Echoo and ready for another chapter.',initials:name.split(/\s+/).slice(0,2).map(part=>part[0]).join('').toUpperCase(),color:['sage','blue','plum','sand'][state.users.length%4]};state.users.push(user);state.currentUserId=user.id;sessionStorage.setItem('echoo.session',user.id);localStorage.setItem('echoo.remembered',user.id);save(state);toast(`Your ${user.role} account is ready.`);go(user.role==='seller'?'/seller':'/buyer');
  }
  else if(kind==='book'){
    const user=activeUser(state);if(!user||user.role!=='seller')return;
    const bookId=form.dataset.id;const old=state.books.find(item=>item.id===bookId);if(bookId&&(!old||old.sellerId!==user.id)){toast('You can only edit your own listings.','bi-exclamation-circle');return;}
    const book={id:old?.id||makeId('b'),title:String(data.get('title')||'').trim(),author:String(data.get('author')||'').trim(),isbn:String(data.get('isbn')||'').trim(),category:String(data.get('category')||'other'),description:String(data.get('description')||'').trim(),price:Number(data.get('price')),originalPrice:Number(data.get('originalPrice'))||0,condition:String(data.get('condition')||'Good'),status:old?.status||'Available',sellerId:user.id,university:String(data.get('university')||'').trim(),faculty:String(data.get('faculty')||'').trim(),program:String(data.get('program')||'').trim(),course:String(data.get('course')||'').trim()||'General studies',date:old?.date||today(),cover:old?.cover||({ 'computer-science':'algorithms',mathematics:'calculus',engineering:'design',economics:'economics',business:'business',languages:'english',medicine:'biology',law:'law',psychology:'thinking' }[String(data.get('category'))]||'design'),featured:old?.featured||false,image:removePendingImage?'':pendingImage||old?.image||'',images:removePendingImage?[]:pendingImages.length?pendingImages:old?.images||[]};
    if(!book.title||!book.author||!book.isbn||!book.description||!state.categories.some(item=>item.id===book.category)||!['New','Like New','Good','Acceptable'].includes(book.condition)||!Number.isFinite(book.price)||book.price<0||!book.university||!book.faculty||!book.program){form.querySelector('[data-error]').textContent='Please fill in all required fields and choose a valid subject, price, and condition.';return;}
    if(old)state.books=state.books.map(item=>item.id===old.id?book:item);else state.books.unshift(book);
    pendingImage='';pendingImages=[];removePendingImage=false;save(state);toast(old?'Your listing has been updated.':'Your book is on the shelf.');go('/seller/listings');
  }
  else if(kind==='profile'){
    const user=activeUser(state);if(!user)return;user.name=String(data.get('name')||'').trim();user.university=String(data.get('university')||'').trim();user.faculty=String(data.get('faculty')||'').trim();user.program=String(data.get('program')||'').trim();user.bio=String(data.get('bio')||'').trim();user.initials=user.name.split(/\s+/).slice(0,2).map(part=>part[0]).join('').toUpperCase();if(pendingProfileImage)user.avatarImage=pendingProfileImage;pendingProfileImage='';save(state);toast('Your profile has been updated.');go('/profile');
  }
  else if(kind==='message'){
    const user=activeUser(state);if(!user)return;const text=String(data.get('message')||'').trim();const to=form.dataset.to,bookId=form.dataset.book;if(!text)return;
    let thread=form.dataset.thread;if(!thread)thread=makeId('t');state.messages.push({id:makeId('m'),thread,from:user.id,to,bookId,text,time:new Date().toISOString()});save(state);toast('Message sent to your fellow student.');go(`/messages?thread=${encodeURIComponent(thread)}`);
  }
});

app.addEventListener('change',event=>{
  if(event.target.matches('[data-change="sort-books"]')){const {params}=parsedRoute();params.set('sort',event.target.value);go(`/explore?${params}`);}
  if(event.target.matches('[data-change="status"]')){const book=state.books.find(item=>item.id===event.target.dataset.id);if(book){book.status=event.target.value;save(state);render();toast(`Listing marked ${book.status.toLowerCase()}.`);}}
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
  if(!event.target.closest('#mega-menu')&&!event.target.closest('.levels-trigger')){const menu=app.querySelector('#mega-menu');menu?.classList.remove('open');menu?.setAttribute('aria-hidden','true');app.querySelector('.levels-trigger')?.setAttribute('aria-expanded','false');}
});

render();
