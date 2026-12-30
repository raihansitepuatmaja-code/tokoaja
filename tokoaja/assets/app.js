const CSRF = document.querySelector('meta[name="csrf"]').content;
const WA_TOKO = window.TOKOKU_CONFIG.wa;
const GUDANG = window.TOKOKU_CONFIG.gudang;
const FALLBACK_IMG = 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="400" height="300"><rect width="400" height="300" fill="#e2e8f0"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#64748b" font-family="sans-serif" font-size="22" font-weight="bold">Tokoku</text></svg>');
const REV_TAGS = ['Kualitas Mantap','Pengiriman Cepat','Sesuai Foto','Packing Aman','Harga Terjangkau'];

let products = [], couponsPublic = [], categories = ['Semua'], cart = [], wishlist = [], recent = [], compareList = [], searchHist = [], returs = [];
let currentUser = null, selCat = 'Semua', onlyTop = false, onlyFav = false;
let activePid = null, activeRevs = [], pmQty = 1, pmVarian = '', revStars = 5, revTags = [];
let authRole = 'user', isReg = false, activePromo = '', promoDiscVal = 0, lastInvoice = '';
let trackMap = null, coMap = null, coMarker = null, coLat = null, coLng = null;
let adminUsersCache = [], adminOrdersCache = [], adminCouponsCache = [], toastT = null;
let fsTargetMs = Date.now() + 3 * 3600 * 1000;

try { cart = JSON.parse(localStorage.getItem('tokoku_cart') || '[]'); } catch(e) {}
try { wishlist = JSON.parse(localStorage.getItem('tokoku_wishlist') || '[]'); } catch(e) {}
try { recent = JSON.parse(localStorage.getItem('tokoku_recent') || '[]'); } catch(e) {}
try { searchHist = JSON.parse(localStorage.getItem('tokoku_shist') || '[]'); } catch(e) {}
try { returs = JSON.parse(localStorage.getItem('tokoku_returs') || '[]'); } catch(e) {}

const rp = n => 'Rp' + Number(n || 0).toLocaleString('id-ID');
const discPct = id => [20,25,15,30][Number(id || 0) % 4];
const origPrice = (h, p) => Math.round((Number(h) / (1 - p / 100)) / 1000) * 1000;
const stars = n => { const f = Math.max(0, Math.min(5, Math.round(Number(n) || 0))); return '★'.repeat(f) + '☆'.repeat(5 - f); };
const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
const safeUrl = u => (u && (u.startsWith('http://') || u.startsWith('https://') || u.startsWith('uploads/'))) ? u : FALLBACK_IMG;
const saveLS = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch(e) {} };
const closeModal = id => document.getElementById(id).classList.add('hidden');

function toast(msg, type = 'ok') {
  const el = document.getElementById('toastBox');
  el.className = type; el.textContent = msg; el.classList.remove('hidden');
  clearTimeout(toastT); toastT = setTimeout(() => el.classList.add('hidden'), 2600);
}

function playDing() {
  try {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const osc = ctx.createOscillator(), gain = ctx.createGain();
    osc.type = 'sine'; osc.frequency.setValueAtTime(880, ctx.currentTime);
    gain.gain.setValueAtTime(0.08, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.25);
    osc.connect(gain); gain.connect(ctx.destination);
    osc.start(); osc.stop(ctx.currentTime + 0.25);
  } catch (e) {}
}

function enableBrowserNotif() {
  if (!('Notification' in window)) return toast('Browser tidak mendukung notifikasi.', 'err');
  Notification.requestPermission().then(p => toast(p === 'granted' ? 'Notifikasi browser aktif!' : 'Izin notifikasi ditolak.', p === 'granted' ? 'ok' : 'err'));
}
function sendPushNotif(title, body) {
  if ('Notification' in window && Notification.permission === 'granted') new Notification(title, { body });
}

function toggleDarkMode() {
  const on = document.body.classList.toggle('dark-mode');
  saveLS('tokoku_dark', on ? '1' : '0');
  const btn = document.getElementById('darkToggleBtn');
  if (btn) btn.textContent = on ? '☀️ Terang' : '🌙 Gelap';
}
if (localStorage.getItem('tokoku_dark') === '1') document.body.classList.add('dark-mode');

async function apiGet(name, params = '') {
  const r = await fetch(`api.php?api=${encodeURIComponent(name)}${params}`);
  return r.json();
}
async function apiPost(name, body, isForm = false) {
  const opts = { method: 'POST', headers: { 'X-CSRF-Token': CSRF } };
  if (isForm) opts.body = body;
  else { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body || {}); }
  const r = await fetch(`api.php?api=${encodeURIComponent(name)}`, opts);
  return r.json();
}

// HERO SLIDER
let curSlide = 0, slideTimer = null;
function showSlide(n) {
  const slides = document.querySelectorAll('#heroSlides .hero-slide');
  const dots = document.querySelectorAll('#sliderDots .dot');
  if (!slides.length) return;
  curSlide = (n + slides.length) % slides.length;
  slides.forEach((s, i) => s.classList.toggle('active', i === curSlide));
  dots.forEach((d, i) => d.classList.toggle('on', i === curSlide));
}
function moveSlide(step) { showSlide(curSlide + step); restartSlide(); }
function goSlide(n) { showSlide(n); restartSlide(); }
function pauseSlide() { clearInterval(slideTimer); }
function resumeSlide() { restartSlide(); }
function restartSlide() { clearInterval(slideTimer); slideTimer = setInterval(() => showSlide(curSlide + 1), 4500); }

// FLASH SALE
async function loadFlashSale() {
  const j = await apiGet('get_flash_sale');
  if (j.ok && j.flash_sale_end) {
    fsTargetMs = new Date(j.flash_sale_end.replace(' ', 'T')).getTime();
    const inp = document.getElementById('fsEndInput');
    if (inp) inp.value = j.flash_sale_end.slice(0, 16).replace(' ', 'T');
  }
}
async function saveFlashSale() {
  const val = document.getElementById('fsEndInput').value;
  if (!val) return toast('Pilih tanggal & jam berakhir.', 'err');
  const j = await apiPost('save_flash_sale', { flash_sale_end: val.replace('T', ' ') + ':00' });
  if (!j.ok) return toast(j.message, 'err');
  fsTargetMs = new Date(j.flash_sale_end.replace(' ', 'T')).getTime();
  toast('Timer Flash Sale diperbarui!');
}
setInterval(() => {
  const diff = Math.max(0, Math.floor((fsTargetMs - Date.now()) / 1000));
  document.getElementById('fsH').textContent = String(Math.floor(diff / 3600)).padStart(2, '0');
  document.getElementById('fsM').textContent = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
  document.getElementById('fsS').textContent = String(diff % 60).padStart(2, '0');
}, 1000);

// LIVE SEARCH, RIWAYAT PENCARIAN & SLIDER HARGA
function saveSearchHist(q) {
  q = (q || '').trim(); if (!q) return;
  searchHist = [q, ...searchHist.filter(x => x.toLowerCase() !== q.toLowerCase())].slice(0, 5);
  saveLS('tokoku_shist', searchHist);
  renderSearchHist();
}
function renderSearchHist() {
  const el = document.getElementById('searchHistBox');
  if (!el) return;
  el.innerHTML = searchHist.map(q => `<button type="button" class="chip" onclick="document.getElementById('searchInput').value='${esc(q)}';onSearchInput()">${esc(q)}</button>`).join('');
}
function onSearchInput() {
  renderProducts();
  const q = document.getElementById('searchInput').value.toLowerCase().trim();
  const dd = document.getElementById('searchDropdown');
  if (!q) { dd.classList.add('hidden'); return; }
  const hits = products.filter(p => (p.nama + ' ' + p.kategori + ' ' + (p.varian||'')).toLowerCase().includes(q)).slice(0, 6);
  if (!hits.length) { dd.innerHTML = '<div class="muted" style="padding:10px 12px">Produk tidak ditemukan</div>'; dd.classList.remove('hidden'); return; }
  dd.innerHTML = hits.map(p => `<button type="button" class="search-dd-item" onmousedown="saveSearchHist('${esc(q)}');openProduct(${p.id});document.getElementById('searchDropdown').classList.add('hidden')"><img src="${esc(safeUrl(p.gambar))}" onerror="this.src='${FALLBACK_IMG}'" /><div style="min-width:0;flex:1"><div class="truncate" style="font-weight:700;font-size:12.5px">${esc(p.nama)}</div><div class="muted"><b style="color:var(--pri)">${rp(p.harga)}</b> · Stok ${p.stok}</div></div></button>`).join('');
  dd.classList.remove('hidden');
}
function onPriceSlider(val) {
  document.getElementById('maxPrice').value = val;
  const lbl = document.getElementById('sliderPriceLbl');
  if (lbl) lbl.textContent = rp(val);
  renderProducts();
}

// SESSION & NOTIFIKASI
async function syncSession() {
  const j = await apiGet('me');
  if (j.ok && j.user) {
    currentUser = j.user;
    if (Array.isArray(j.cart) && j.cart.length > 0) cart = j.cart;
    else if (cart.length > 0) await apiPost('sync_cart', { items: cart });
    wishlist = Array.isArray(j.wishlist) ? j.wishlist : [];
    saveLS('tokoku_cart', cart); saveLS('tokoku_wishlist', wishlist);
    loadNotifications();
  } else currentUser = null;
  renderAuth(); updateBadges();
}
async function loadNotifications() {
  if (!currentUser) return;
  const j = await apiGet('get_notifications'); if (!j.ok) return;
  document.getElementById('notifBadge').textContent = j.unread || 0;
  document.getElementById('navNotifBtn').classList.remove('hidden');
  document.getElementById('notifList').innerHTML = (j.data || []).map(n => `<div class="summary" style="border-color:${n.is_read?'var(--line)':'var(--pri)'}"><div class="between"><b>${esc(n.title)}</b><span class="muted">${esc(n.tanggal)}</span></div><div>${esc(n.message)}</div></div>`).join('') || '<div class="muted" style="text-align:center;padding:16px">Belum ada notifikasi.</div>';
}
async function openNotifications() {
  document.getElementById('notifModal').classList.remove('hidden');
  await loadNotifications(); await apiPost('mark_notifications_read');
  document.getElementById('notifBadge').textContent = '0';
}

async function loadProducts() {
  const [pr, cp] = await Promise.all([apiGet('get_products'), apiGet('get_public_coupons')]);
  if (pr.ok) products = pr.data || [];
  if (cp.ok) couponsPublic = cp.data || [];
  renderHeroCoupons(); renderCats(); renderProducts(); renderRecent();
  if (currentUser && currentUser.role === 'admin') { document.getElementById('stProd').textContent = products.length; renderAdminProducts(); }
}
function renderHeroCoupons() {
  document.getElementById('heroCoupons').innerHTML = couponsPublic.slice(0, 4).map(c => `<code title="Klik salin" style="cursor:pointer" onclick="navigator.clipboard?.writeText('${esc(c.code)}');toast('Kode ${esc(c.code)} berhasil disalin!')">${esc(c.code)}</code>`).join('');
}
function updateBadges() {
  document.getElementById('cartBadge').textContent = cart.reduce((a, b) => a + Number(b.qty || 0), 0);
  document.getElementById('favBadge').textContent = wishlist.length;
  document.getElementById('navFavBtn').classList.toggle('on', onlyFav);
}
function renderAuth() {
  const el = document.getElementById('authArea'), nb = document.getElementById('navNotifBtn');
  if (!currentUser) { nb.classList.add('hidden'); el.innerHTML = `<button class="btn btn-pri btn-sm" onclick="openAuth('user')">Masuk</button><button class="btn btn-dark btn-sm" onclick="openAuth('admin')">Admin</button>`; }
  else {
    nb.classList.remove('hidden');
    el.innerHTML = `<button class="nav-btn" onclick="openProfile()">👤 ${esc(currentUser.nama.split(' ')[0])}</button><button class="nav-btn" onclick="showView('orders')">📦 Pesanan</button>${currentUser.role==='admin'?`<button class="btn btn-dark btn-sm" onclick="showView('admin')">Admin</button>`:''}<button class="btn btn-red btn-sm" onclick="logout()">Keluar</button>`;
  }
}
function showView(v) {
  ['store','orders','track','admin'].forEach(k => document.getElementById(k + 'View').classList.toggle('hidden', k !== v));
  if (v === 'orders') loadUserOrders();
  if (v === 'admin') { loadAdminDashboard(); loadAdminOrders(); loadAdminUsers(); renderAdminProducts(); loadFlashSale(); renderAdminReturs(); }
  window.scrollTo({ top: 0 });
}

// KATALOG, COMPARE, WISHLIST, SHARE & BELI LANGSUNG
function renderCats() {
  categories = ['Semua', ...new Set(products.map(p => p.kategori))];
  document.getElementById('catBar').innerHTML = categories.map((c, i) => `<button class="chip ${selCat===c?'on':''}" onclick="selCat=categories[${i}];renderCats();renderProducts()">${esc(c)}</button>`).join('');
}
function toggleWishlistFilter() { onlyFav = !onlyFav; showView('store'); updateBadges(); renderProducts(); }
function toggleTop() { onlyTop = !onlyTop; document.getElementById('topBtn').classList.toggle('on', onlyTop); renderProducts(); }
function addAllWishlistToCart() {
  const items = products.filter(p => wishlist.includes(p.id) && Number(p.stok) > 0);
  if (!items.length) return toast('Tidak ada produk favorit yang ready stok.', 'err');
  items.forEach(p => addCart(p.id, '', 1));
  toast(`${items.length} produk favorit masuk keranjang!`);
}
function shareProduct(pid) {
  const url = `${location.origin}${location.pathname}?produk=${pid}`;
  if (navigator.clipboard) navigator.clipboard.writeText(url);
  toast('Link produk berhasil disalin!');
}
function checkSharedProductUrl() {
  const pid = new URLSearchParams(location.search).get('produk');
  if (pid && products.some(p => p.id === Number(pid))) openProduct(Number(pid));
}
function buyNow(pid, varian = '', qty = 1) {
  const p = products.find(x => x.id === Number(pid));
  if (!p || p.stok <= 0) return toast('Stok habis.', 'err');
  cart = [{ id: p.id, nama: p.nama, harga: p.harga, gambar: p.gambar, varian, qty }];
  persistCart();
  openCheckout();
}
function renderProducts() {
  const q = document.getElementById('searchInput').value.toLowerCase().trim(), sort = document.getElementById('sortSel').value;
  const minP = Number(document.getElementById('minPrice').value || 0), maxP = Number(document.getElementById('maxPrice').value || 0);
  const list = products.filter(p => {
    if (selCat !== 'Semua' && p.kategori !== selCat) return false;
    if (onlyFav && !wishlist.includes(p.id)) return false;
    if (onlyTop && Number(p.rating) < 4.8) return false;
    if (minP > 0 && p.harga < minP) return false;
    if (maxP > 0 && p.harga > maxP) return false;
    if (q && !(p.nama + ' ' + p.kategori + ' ' + (p.deskripsi||'') + ' ' + (p.varian||'')).toLowerCase().includes(q)) return false;
    return true;
  }).sort((a, b) => sort==='rating'?b.rating-a.rating:sort==='reviews'?b.review_count-a.review_count:sort==='price_asc'?a.harga-b.harga:sort==='price_desc'?b.harga-a.harga:sort==='discount'?discPct(b.id)-discPct(a.id):b.terjual-a.terjual);
  document.getElementById('catalogMeta').textContent = `Menampilkan ${list.length} produk`;
  document.getElementById('productGrid').innerHTML = list.map(p => {
    const pct = discPct(p.id), fav = wishlist.includes(p.id), vars = (p.varian || '').split(',').map(v => v.trim()).filter(Boolean);
    return `<article class="card"><div class="card-img" onclick="openProduct(${p.id})"><img loading="lazy" src="${esc(safeUrl(p.gambar))}" onerror="this.src='${FALLBACK_IMG}'" /><span class="disc-tag">-${pct}%</span><button class="fav-btn ${fav?'on':''}" onclick="event.stopPropagation();toggleWishlist(${p.id})">${fav?'♥':'♡'}</button><span class="cat-tag">${esc(p.kategori)}</span></div><div class="card-body"><div class="between muted"><span style="color:var(--gold);font-weight:800">★ ${Number(p.rating).toFixed(1)} (${p.review_count})</span><span>Terjual ${p.terjual}</span></div><div style="font-weight:700;cursor:pointer;min-height:38px" onclick="openProduct(${p.id})">${esc(p.nama)}</div><div style="margin-top:auto"><span class="price">${rp(p.harga)}</span><span class="strike">${rp(origPrice(p.harga, pct))}</span><div class="row" style="margin-top:7px"><button class="btn btn-pri btn-sm" style="flex:1" ${p.stok<=0?'disabled':''} onclick="${vars.length?`openProduct(${p.id})`:`addCart(${p.id},'',1)`}">${p.stok<=0?'Habis':(vars.length?'Varian':'+ Cart')}</button><button class="btn btn-dark btn-sm" ${p.stok<=0?'disabled':''} onclick="buyNow(${p.id},'',1)">Beli</button><button class="btn btn-out btn-sm" title="Bandingkan" onclick="toggleCompare(${p.id})">⚖️</button></div></div></div></article>`;
  }).join('') || '<div class="panel" style="grid-column:1/-1;text-align:center">Produk tidak ditemukan.</div>';
}
function toggleCompare(pid) {
  pid = Number(pid);
  if (compareList.includes(pid)) compareList = compareList.filter(x => x !== pid);
  else {
    if (compareList.length >= 3) return toast('Maksimal 3 produk untuk dibandingkan.', 'err');
    compareList.push(pid);
  }
  const btn = document.getElementById('compareFloatBtn');
  if (btn) { btn.classList.toggle('hidden', compareList.length === 0); btn.textContent = `⚖️ Bandingkan (${compareList.length})`; }
  toast(compareList.includes(pid) ? 'Ditambahkan ke perbandingan.' : 'Dihapus dari perbandingan.', 'info');
}
function openCompareModal() {
  const items = compareList.map(id => products.find(p => p.id === id)).filter(Boolean);
  if (items.length < 2) return toast('Pilih minimal 2 produk.', 'err');
  document.getElementById('compareContent').innerHTML = `<table style="width:100%"><thead><tr><th>Atribut</th>${items.map(p => `<th>${esc(p.nama)}</th>`).join('')}</tr></thead><tbody><tr><td>Harga</td>${items.map(p => `<td><b>${rp(p.harga)}</b></td>`).join('')}</tr><tr><td>Rating</td>${items.map(p => `<td>★ ${Number(p.rating).toFixed(1)} (${p.review_count})</td>`).join('')}</tr><tr><td>Stok</td>${items.map(p => `<td>${p.stok} pcs</td>`).join('')}</tr><tr><td>Terjual</td>${items.map(p => `<td>${p.terjual}</td>`).join('')}</tr><tr><td>Kategori</td>${items.map(p => `<td>${esc(p.kategori)}</td>`).join('')}</tr><tr><td>Aksi</td>${items.map(p => `<td><button class="btn btn-red btn-sm" onclick="toggleCompare(${p.id});openCompareModal()">Hapus</button></td>`).join('')}</tr></tbody></table>`;
  document.getElementById('compareModal').classList.remove('hidden');
}
async function toggleWishlist(pid) {
  pid = Number(pid);
  if (currentUser) {
    const j = await apiPost('toggle_wishlist', { product_id: pid }); if (!j.ok) return toast(j.message||'Gagal.','err');
    wishlist = j.liked ? [...new Set([...wishlist, pid])] : wishlist.filter(x => x !== pid);
    toast(j.liked ? 'Disimpan ke Favorit!' : 'Dihapus dari Favorit.', 'info');
  } else wishlist = wishlist.includes(pid) ? wishlist.filter(x => x !== pid) : [...wishlist, pid];
  saveLS('tokoku_wishlist', wishlist); updateBadges(); renderProducts();
}
function pushRecent(id) { recent = [Number(id), ...recent.filter(x => x !== Number(id))].slice(0, 6); saveLS('tokoku_recent', recent); renderRecent(); }
function clearRecent() { recent = []; saveLS('tokoku_recent', []); renderRecent(); }
function renderRecent() {
  const items = recent.map(id => products.find(p => p.id === id)).filter(Boolean);
  document.getElementById('recentSec').classList.toggle('hidden', items.length === 0);
  document.getElementById('recentGrid').innerHTML = items.map(p => `<button class="recent-item" onclick="openProduct(${p.id})"><img src="${esc(safeUrl(p.gambar))}" onerror="this.src='${FALLBACK_IMG}'" /><div style="min-width:0"><div class="truncate" style="font-size:11.5px;font-weight:700">${esc(p.nama)}</div><div style="font-size:11.5px;color:var(--pri);font-weight:800">${rp(p.harga)}</div></div></button>`).join('');
}

// DETAIL PRODUK & ULASAN
async function openProduct(id) {
  const p = products.find(x => x.id === Number(id)); if (!p) return;
  activePid = p.id; pmQty = 1; revStars = 5; revTags = []; pushRecent(p.id);
  const pct = discPct(p.id);
  document.getElementById('pmImg').src = safeUrl(p.gambar); document.getElementById('pmDisc').textContent = `-${pct}%`;
  document.getElementById('pmCat').textContent = p.kategori; document.getElementById('pmName').textContent = p.nama;
  document.getElementById('pmPrice').textContent = rp(p.harga); document.getElementById('pmStrike').textContent = rp(origPrice(p.harga, pct));
  document.getElementById('pmDesc').textContent = p.deskripsi || ''; document.getElementById('pmSold').textContent = p.terjual;
  document.getElementById('pmStock').textContent = p.stok; document.getElementById('pmQty').textContent = pmQty;
  const f = wishlist.includes(p.id); document.getElementById('pmFav').textContent = f ? '♥' : '♡'; document.getElementById('pmFav').classList.toggle('on', f);
  const vars = (p.varian || '').split(',').map(v => v.trim()).filter(Boolean); pmVarian = vars[0] || '';
  document.getElementById('pmVarWrap').classList.toggle('hidden', vars.length === 0);
  document.getElementById('pmVarChips').dataset.v = vars.join('|'); renderPmVars(vars);
  const btn = document.getElementById('pmAddBtn'); btn.disabled = p.stok <= 0;
  btn.onclick = () => { addCart(p.id, pmVarian, pmQty); closeModal('productModal'); };
  document.getElementById('revAuthor').value = currentUser ? currentUser.nama : '';
  renderStarPick(); renderRevTagPick();
  document.getElementById('productModal').classList.remove('hidden');
  await Promise.all([fetchRevs(p.id), loadProductExtras(p.id, p.gambar)]);
}
async function loadProductExtras(pid, mainImg) {
  const j = await apiGet('get_product_detail', `&id=${pid}`); if (!j.ok) return;
  const imgs = [{ image_url: mainImg }, ...(j.gallery || [])];
  document.getElementById('pmGallery').innerHTML = imgs.map(im => `<img src="${esc(safeUrl(im.image_url))}" onerror="this.src='${FALLBACK_IMG}'" onclick="document.getElementById('pmImg').src=this.src" style="width:52px;height:52px;object-fit:cover;border-radius:8px;cursor:pointer;border:1.5px solid var(--line)" />`).join('');
  document.getElementById('pmRelated').innerHTML = (j.related || []).map(r => `<div class="card" style="cursor:pointer" onclick="openProduct(${r.id})"><div class="card-img"><img src="${esc(safeUrl(r.gambar))}" onerror="this.src='${FALLBACK_IMG}'" /></div><div class="card-body"><div class="truncate" style="font-weight:700;font-size:12px">${esc(r.nama)}</div><div class="price" style="font-size:13.5px">${rp(r.harga)}</div></div></div>`).join('') || '<div class="muted">Belum ada produk serupa.</div>';
}
function renderPmVars(vars) { document.getElementById('pmVarChips').innerHTML = vars.map(v => `<button type="button" class="chip ${pmVarian===v?'on':''}" onclick="pmVarian=this.textContent;renderPmVars(document.getElementById('pmVarChips').dataset.v.split('|'))">${esc(v)}</button>`).join(''); }
function chgPmQty(d) { const p = products.find(x => x.id === activePid); pmQty = Math.min(p ? Math.max(1, p.stok) : 99, Math.max(1, pmQty + d)); document.getElementById('pmQty').textContent = pmQty; }
function renderStarPick() { document.getElementById('starPicker').innerHTML = [1,2,3,4,5].map(s => `<button type="button" class="star-btn ${s<=revStars?'on':''}" onclick="revStars=${s};renderStarPick()">★</button>`).join(''); }
function renderRevTagPick() { document.getElementById('revTagPick').innerHTML = REV_TAGS.map((t, i) => `<button type="button" class="chip ${revTags.includes(t)?'on':''}" onclick="togRevTag(${i})">${esc(t)}</button>`).join(''); }
function togRevTag(i) { const t = REV_TAGS[i]; revTags = revTags.includes(t) ? revTags.filter(x => x !== t) : [...revTags, t]; renderRevTagPick(); }
async function fetchRevs(pid) {
  const j = await apiGet('get_reviews', `&produk_id=${encodeURIComponent(pid)}`); activeRevs = j.ok ? (j.data || []) : [];
  const dist = {5:0,4:0,3:0,2:0,1:0}; let sum = 0; activeRevs.forEach(r => { dist[r.rating]++; sum += r.rating; });
  const avg = activeRevs.length ? (sum / activeRevs.length) : 5;
  document.getElementById('pmStars').textContent = stars(avg); document.getElementById('pmRating').textContent = avg.toFixed(1); document.getElementById('pmRevCnt').textContent = activeRevs.length;
  document.getElementById('revBars').innerHTML = [5,4,3,2,1].map(s => `<div class="bar-row"><span style="width:26px">${s}★</span><span class="bar-track"><span class="bar-fill" style="display:block;width:${activeRevs.length?Math.round(dist[s]/activeRevs.length*100):0}%"></span></span><span>${dist[s]}</span></div>`).join('');
  document.getElementById('revList').innerHTML = activeRevs.map(r => `<div class="rev-card"><div class="between"><div><b>${esc(r.nama)}</b> ${r.verified?'<span class="pill pill-ok">✓ Verified</span>':''} <div class="muted"><span style="color:var(--gold)">${stars(r.rating)}</span> · ${esc(r.tanggal)}</div></div><div class="row"><button class="btn btn-out btn-sm" onclick="markHelpful(${r.id})">👍 ${r.helpful}</button>${currentUser && r.nama === currentUser.nama ? `<button class="btn btn-red btn-sm" onclick="deleteMyReview(${r.id})">Hapus</button>` : ''}</div></div><p style="margin-top:5px">${esc(r.komentar)}</p></div>`).join('') || '<div class="muted">Belum ada ulasan.</div>';
}
async function deleteMyReview(rid) {
  if (!confirm('Hapus ulasan kamu?')) return;
  const j = await apiPost('delete_review', { id: rid });
  if (!j.ok) return toast(j.message || 'Gagal menghapus.', 'err');
  toast('Ulasan dihapus.'); await fetchRevs(activePid); await loadProducts();
}
async function markHelpful(rid) { const j = await apiPost('helpful_review', { id: rid }); if (!j.ok) return toast(j.message||'Gagal.','info'); await fetchRevs(activePid); }
async function submitReview(e) {
  e.preventDefault(); const fd = new FormData();
  fd.append('produk_id', activePid); fd.append('nama', document.getElementById('revAuthor').value.trim()); fd.append('rating', revStars);
  fd.append('tags', JSON.stringify(revTags)); fd.append('komentar', document.getElementById('revKom').value.trim());
  const f = document.getElementById('revFoto').files[0]; if (f) fd.append('foto', f);
  const j = await apiPost('add_review', fd, true); if (!j.ok) return toast(j.message,'err');
  document.getElementById('revKom').value = ''; await fetchRevs(activePid); await loadProducts(); toast('Ulasan tersimpan!');
}

// KERANJANG, CHECKOUT, HAVERSINE ONGKIR & PRINT INVOICE
let _cartSyncT = null;
function persistCart() { saveLS('tokoku_cart', cart); updateBadges(); renderCart(); if (currentUser) { clearTimeout(_cartSyncT); _cartSyncT = setTimeout(() => apiPost('sync_cart', { items: cart }), 400); } }
function addCart(id, varian = '', qty = 1) {
  const p = products.find(x => x.id === Number(id)); if (!p || p.stok <= 0) return toast('Stok habis.','err');
  const ex = cart.find(i => Number(i.id) === p.id && (i.varian || '') === varian);
  if (ex) ex.qty += qty; else cart.push({ id: p.id, nama: p.nama, harga: p.harga, gambar: p.gambar, varian, qty });
  persistCart(); toast(`${p.nama} masuk keranjang!`);
}
function chgCart(idx, d) { cart[idx].qty += d; if (cart[idx].qty <= 0) cart.splice(idx, 1); persistCart(); }
function openCart() { document.getElementById('cartDrawer').classList.remove('hidden'); renderCart(); }
function renderCart() {
  document.getElementById('cartTot').textContent = rp(cart.reduce((a, b) => a + b.harga * b.qty, 0));
  document.getElementById('cartList').innerHTML = cart.map((i, idx) => `<div class="row" style="padding:8px;border:1.5px solid var(--line);border-radius:12px;background:#f8fafc"><img src="${esc(safeUrl(i.gambar))}" onerror="this.src='${FALLBACK_IMG}'" style="width:46px;height:46px;border-radius:8px;object-fit:cover" /><div style="flex:1;min-width:0"><div class="truncate" style="font-weight:700">${esc(i.nama)}</div><div style="color:var(--pri);font-weight:800">${rp(i.harga)}</div></div><div class="row" style="gap:4px"><button class="btn btn-out btn-sm" onclick="chgCart(${idx},-1)">-</button><b>${i.qty}</b><button class="btn btn-out btn-sm" onclick="chgCart(${idx},1)">+</button></div></div>`).join('') || '<div class="muted" style="text-align:center;padding:30px">Keranjang kosong.</div>';
}
function haversineKm(lat1, lon1, lat2, lon2) {
  const R = 6371, dLat = (lat2 - lat1) * Math.PI / 180, dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon / 2) ** 2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}
function calcDistanceOngkir() {
  if (coLat === null || coLng === null) return;
  const km = haversineKm(GUDANG[0], GUDANG[1], coLat, coLng);
  const ong = Math.max(10000, Math.round(km * 2500 / 1000) * 1000);
  const lbl = document.getElementById('distOngkirLbl');
  if (lbl) lbl.textContent = `Estimasi jarak: ${km.toFixed(1)} km · Rekomendasi ongkir: ${rp(ong)}`;
}
function initCheckoutMap() {
  if (typeof L === 'undefined') return; if (coMap) { coMap.invalidateSize(); return; }
  const def = [coLat ?? -0.8920, coLng ?? 100.3580]; coMap = L.map('checkoutMap').setView(def, 12);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OSM' }).addTo(coMap);
  coMarker = L.marker(def, { draggable: true }).addTo(coMap);
  const upd = (lat, lng) => { coLat = Number(lat.toFixed(6)); coLng = Number(lng.toFixed(6)); document.getElementById('coCoordLbl').textContent = `${coLat}, ${coLng}`; calcDistanceOngkir(); };
  upd(def[0], def[1]); coMarker.on('dragend', e => upd(e.target.getLatLng().lat, e.target.getLatLng().lng));
  coMap.on('click', e => { coMarker.setLatLng(e.latlng); upd(e.latlng.lat, e.latlng.lng); });
}
function openCheckout() {
  if (!cart.length) return toast('Keranjang kosong.','err'); if (!currentUser) { closeModal('cartDrawer'); return openAuth('user'); }
  closeModal('cartDrawer'); activePromo = ''; promoDiscVal = 0;
  document.getElementById('coHp').value = currentUser.no_hp || ''; document.getElementById('coAlamat').value = currentUser.alamat || '';
  document.getElementById('coPromoChips').innerHTML = couponsPublic.map(c => `<button type="button" class="chip" onclick="document.getElementById('coPromo').value='${esc(c.code)}';applyPromo()">${esc(c.code)}</button>`).join('');
  updateCheckoutSum(); document.getElementById('checkoutModal').classList.remove('hidden'); setTimeout(initCheckoutMap, 160);
}
async function applyPromo() {
  const code = document.getElementById('coPromo').value.trim().toUpperCase(), sub = cart.reduce((a, b) => a + b.harga * b.qty, 0), ong = Number(document.getElementById('coKurir').value.split('|')[1] || 0);
  const j = await apiGet('check_coupon', `&code=${encodeURIComponent(code)}&subtotal=${sub}&ongkir=${ong}`), el = document.getElementById('promoMsg');
  if (j.ok) { activePromo = j.code; promoDiscVal = j.disc; el.style.color = 'var(--pri)'; el.textContent = '✓ ' + j.message; }
  else { activePromo = ''; promoDiscVal = 0; el.style.color = 'var(--red)'; el.textContent = j.message; }
  updateCheckoutSum();
}
function updateCheckoutSum() {
  const sub = cart.reduce((a, b) => a + b.harga * b.qty, 0), ong = Number(document.getElementById('coKurir').value.split('|')[1] || 0), prot = document.getElementById('coProt').checked ? 5000 : 0;
  const auto = sub >= 1000000 ? Math.min(Math.round(sub * 0.1), 150000) : (sub >= 500000 ? Math.round(sub * 0.05) : 0);
  document.getElementById('sSub').textContent = rp(sub); document.getElementById('sAuto').textContent = '-' + rp(auto); document.getElementById('sPromo').textContent = '-' + rp(promoDiscVal);
  document.getElementById('sOng').textContent = rp(ong); document.getElementById('sProt').textContent = rp(prot); document.getElementById('sTot').textContent = rp(Math.max(0, sub + ong + prot - auto - promoDiscVal));
}
async function submitOrder(e) {
  e.preventDefault(); const [kurir] = document.getElementById('coKurir').value.split('|'), metode = document.querySelector('input[name="metode"]:checked').value;
  const j = await apiPost('create_order', { no_hp: document.getElementById('coHp').value.trim(), alamat: document.getElementById('coAlamat').value.trim(), kurir, metode_bayar: metode, proteksi: document.getElementById('coProt').checked, promo_code: activePromo, catatan: document.getElementById('coCat').value.trim(), dest_lat: coLat, dest_lng: coLng, items: cart.map(c => ({ id: c.id, varian: c.varian || '', qty: c.qty })) });
  if (!j.ok) return toast(j.message, 'err');
  lastInvoice = j.invoice; cart = []; saveLS('tokoku_cart', []); updateBadges(); closeModal('checkoutModal');
  showInvoiceModal(j.invoice, j.metode_bayar, j.diskon, j.total); sendPushNotif('Pesanan Dibuat', `Invoice ${j.invoice} (${rp(j.total)})`); loadProducts(); loadNotifications();
}
function showInvoiceModal(inv, metode, diskon, total) {
  lastInvoice = inv; document.getElementById('invNum').textContent = inv; document.getElementById('invMet').textContent = metode;
  document.getElementById('invDis').textContent = '-' + rp(diskon); document.getElementById('invTot').textContent = rp(total);
  document.getElementById('invIns').textContent = metode === 'COD (Bayar di Tempat)' ? 'Siapkan uang pas saat kurir tiba.' : 'Transfer lalu unggah bukti bayar di menu Pesanan Saya.';
  document.getElementById('invWaLink').href = `https://wa.me/${WA_TOKO}?text=${encodeURIComponent(`Halo Tokoku, konfirmasi Invoice ${inv} (${rp(total)})`)}`;
  document.getElementById('invoiceModal').classList.remove('hidden');
}
function printInvoice() { window.print(); }

// PROFIL & AUTH
function openProfile() { document.getElementById('pfNama').value = currentUser.nama || ''; document.getElementById('pfHp').value = currentUser.no_hp || ''; document.getElementById('pfAlamat').value = currentUser.alamat || ''; document.getElementById('profileModal').classList.remove('hidden'); }
async function saveProfile(e) { e.preventDefault(); const j = await apiPost('update_profile', { nama: document.getElementById('pfNama').value.trim(), no_hp: document.getElementById('pfHp').value.trim(), alamat: document.getElementById('pfAlamat').value.trim() }); if (!j.ok) return toast(j.message,'err'); currentUser = j.user; renderAuth(); toast('Profil disimpan!'); }
async function savePassword(e) { e.preventDefault(); const j = await apiPost('change_password', { old_password: document.getElementById('pwOld').value, new_password: document.getElementById('pwNew').value }); if (!j.ok) return toast(j.message,'err'); toast('Password diubah!'); }
function openAuth(role) { authRole = role; isReg = false; document.getElementById('authErr').classList.add('hidden'); document.getElementById('authNama').classList.add('hidden'); document.getElementById('authTitle').textContent = role==='admin'?'Masuk Admin':'Masuk Akun'; document.getElementById('authTog').classList.toggle('hidden', role==='admin'); document.getElementById('authHint').innerHTML = role==='admin'?'Demo Admin: <b>admin@tokosepatu.com</b> / <b>password</b>':'Demo User: <b>pelanggan@tokosepatu.com</b> / <b>password</b>'; document.getElementById('authModal').classList.remove('hidden'); }
function toggleReg() { isReg = !isReg; document.getElementById('authNama').classList.toggle('hidden', !isReg); document.getElementById('authBtn').textContent = isReg?'Daftar':'Masuk'; }
async function submitAuth(e) { e.preventDefault(); const j = await apiPost(isReg?'register':'login', { nama: document.getElementById('authNama').value, email: document.getElementById('authEmail').value, password: document.getElementById('authPass').value, role: authRole }); if (!j.ok) { const er = document.getElementById('authErr'); er.textContent = j.message; er.classList.remove('hidden'); return; } currentUser = j.user; renderAuth(); updateBadges(); closeModal('authModal'); toast(`Halo, ${currentUser.nama}!`); loadNotifications(); if (currentUser.role==='admin') showView('admin'); }
async function logout() { await apiPost('logout'); currentUser = null; cart = []; wishlist = []; saveLS('tokoku_cart', []); saveLS('tokoku_wishlist', []); renderAuth(); updateBadges(); showView('store'); }

// PESANAN, FILTER, POIN, TIER MEMBER, RETUR & LACAK
function payBadge(ps) { const cls = ps==='Lunas'?'pill-ok':ps==='Ditolak'?'pill-bad':ps==='Menunggu Verifikasi'?'pill-blue':'pill-warn'; return `<span class="pill ${cls}">${esc(ps)}</span>`; }
function getMemberTier(totalBelanja) {
  if (totalBelanja >= 2000000) return { name: 'Gold', cls: 'pill-warn' };
  if (totalBelanja >= 500000) return { name: 'Silver', cls: 'pill-blue' };
  return { name: 'Bronze', cls: 'pill' };
}
function renderMemberBadge(ordersList) {
  const total = (ordersList || []).filter(o => o.status === 'Selesai').reduce((s, o) => s + Number(o.total_harga || 0), 0);
  const t = getMemberTier(total);
  const el = document.getElementById('memberTierLbl');
  if (el) { el.className = `pill ${t.cls}`; el.textContent = `🏅 ${t.name}`; }
}
function calcUserPoints(ordersList) {
  const totalSelesai = (ordersList || []).filter(o => o.status === 'Selesai').reduce((s, o) => s + Number(o.total_harga || 0), 0);
  const poin = Math.floor(totalSelesai * 0.01);
  const el = document.getElementById('userPointLbl');
  if (el) el.textContent = `${poin.toLocaleString('id-ID')} Poin`;
  return poin;
}
function filterOrdersUI(boxId, statusSelId, queryId) {
  const st = (document.getElementById(statusSelId)?.value || 'Semua');
  const q = (document.getElementById(queryId)?.value || '').toLowerCase().trim();
  document.querySelectorAll(`#${boxId} > div`).forEach(c => {
    const txt = c.textContent.toLowerCase();
    c.style.display = ((st === 'Semua' || txt.includes(st.toLowerCase())) && (!q || txt.includes(q))) ? '' : 'none';
  });
}
function openReturModal(invoice) {
  document.getElementById('returInv').value = invoice;
  document.getElementById('returModal').classList.remove('hidden');
}
function submitRetur(e) {
  e.preventDefault();
  const inv = document.getElementById('returInv').value, alasan = document.getElementById('returAlasan').value.trim();
  if (!alasan) return;
  returs.unshift({ invoice: inv, alasan, status: 'Menunggu Admin', tanggal: new Date().toLocaleDateString('id-ID') });
  saveLS('tokoku_returs', returs);
  closeModal('returModal'); toast('Pengajuan retur terkirim!'); renderAdminReturs();
}
function renderAdminReturs() {
  const el = document.getElementById('adminReturList'); if (!el) return;
  el.innerHTML = returs.map((r, i) => `<div class="summary" style="margin-bottom:8px"><div class="between"><b class="mono">${esc(r.invoice)}</b><span class="pill pill-warn">${esc(r.status)}</span></div><div>${esc(r.alasan)}</div><div class="row"><button class="btn btn-pri btn-sm" onclick="returs[${i}].status='Disetujui';saveLS('tokoku_returs',returs);renderAdminReturs();sendPushNotif('Retur Disetujui',r.invoice)">Setujui</button><button class="btn btn-red btn-sm" onclick="returs[${i}].status='Ditolak';saveLS('tokoku_returs',returs);renderAdminReturs()">Tolak</button></div></div>`).join('') || '<div class="muted">Belum ada pengajuan retur.</div>';
}
async function loadUserOrders() {
  if (!currentUser) return; const j = await apiGet('get_orders', '&mine=1');
  const list = j.data || []; calcUserPoints(list); renderMemberBadge(list);
  document.getElementById('userOrdersBox').innerHTML = list.map(o => `<div class="panel"><div class="between" style="margin-bottom:8px"><div><b class="mono" style="font-size:15px">${esc(o.invoice)}</b> <span class="pill ${o.status==='Dibatalkan'?'pill-bad':'pill-ok'}">${esc(o.status)}</span> ${payBadge(o.payment_status)}</div><b class="price">${rp(o.total_harga)}</b></div><div class="muted" style="margin-bottom:8px">${esc(o.kurir)} · ${esc(o.metode_bayar)} · ${esc(o.alamat)}</div><div class="row wrap"><button class="btn btn-pri btn-sm" onclick="quickTrack('${esc(o.invoice)}')">🗺️ Lacak</button><button class="btn btn-out btn-sm" onclick="showInvoiceModal('${esc(o.invoice)}','${esc(o.metode_bayar)}',${o.diskon},${o.total_harga})">🧾 Invoice</button>${o.metode_bayar!=='COD (Bayar di Tempat)' && o.status!=='Dibatalkan' && (o.payment_status==='Menunggu Bayar'||o.payment_status==='Ditolak')?`<button class="btn btn-blue btn-sm" onclick="openBukti(${o.id},'${esc(o.invoice)}')">📤 Bukti</button>`:''}${o.status==='Diproses'?`<button class="btn btn-red btn-sm" onclick="cancelUserOrder(${o.id})">Batalkan</button>`:''}${o.status==='Dikirim'?`<button class="btn btn-pri btn-sm" onclick="confirmReceived(${o.id})">✓ Diterima</button>`:''}${o.status==='Selesai'?`<button class="btn btn-amber btn-sm" onclick="openReturModal('${esc(o.invoice)}')">↩ Retur</button>`:''}</div></div>`).join('') || '<div class="panel muted" style="text-align:center">Belum ada pesanan.</div>';
}
function openBukti(oid, inv) { document.getElementById('buktiOrdId').value = oid; document.getElementById('buktiInvLbl').textContent = inv; document.getElementById('buktiModal').classList.remove('hidden'); }
async function submitBukti(e) { e.preventDefault(); const fd = new FormData(); fd.append('order_id', document.getElementById('buktiOrdId').value); fd.append('bukti', document.getElementById('buktiFile').files[0]); const j = await apiPost('upload_payment_proof', fd, true); if (!j.ok) return toast(j.message,'err'); closeModal('buktiModal'); toast('Bukti terkirim!'); loadUserOrders(); }
async function cancelUserOrder(id) { if (confirm('Batalkan pesanan?')) { await apiPost('cancel_order_user', { id }); loadUserOrders(); loadProducts(); } }
async function confirmReceived(id) { if (confirm('Konfirmasi diterima?')) { await apiPost('confirm_received', { id }); loadUserOrders(); } }
function quickTrack(inv) { document.getElementById('trackInv').value = inv; showView('track'); trackOrder(); }
async function trackOrder(e) {
  if (e) e.preventDefault(); const j = await apiGet('track_order', `&invoice=${encodeURIComponent(document.getElementById('trackInv').value.trim())}`), box = document.getElementById('trackResult');
  if (!j.ok) { box.innerHTML = `<div class="panel" style="color:var(--red)">${esc(j.message)}</div>`; return; }
  const o = j.data, steps = ['Diproses','Dikirim','Selesai'], idx = steps.indexOf(o.status), bad = o.status==='Dibatalkan';
  box.innerHTML = `<div class="panel"><div class="between"><b class="mono">${esc(o.invoice)}</b><div>${payBadge(o.payment_status)} <span class="pill">${esc(o.status)}</span></div></div>${bad?'':'<div id="trackMap" style="margin-top:10px"></div><div class="steps">'+steps.map((s,i)=>`<div class="step ${i<=idx?'on':''}"><div class="step-dot">${i<=idx?'✓':i+1}</div><div class="muted">${s}</div></div>`).join('')+'</div>'}</div>`;
  if (!bad && typeof L !== 'undefined') setTimeout(() => {
    if (trackMap) { trackMap.remove(); trackMap = null; }
    const dest = (o.dest_lat!==null && o.dest_lng!==null) ? [o.dest_lat, o.dest_lng] : [-0.8920, 100.3580];
    trackMap = L.map('trackMap').setView(dest, 12); L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(trackMap);
    L.polyline([GUDANG, dest], { color: '#059669', weight: 4, dashArray: '7,6' }).addTo(trackMap);
    L.marker(GUDANG).addTo(trackMap).bindPopup('Gudang Padang'); L.marker(dest).addTo(trackMap).bindPopup(esc(o.alamat));
    trackMap.fitBounds([GUDANG, dest], { padding: [36, 36] });
  }, 150);
}

// ADMIN, EXPORT CSV & BACKUP JSON
function exportCSV(rows, filename) {
  if (!rows.length) return toast('Tidak ada data untuk diekspor.', 'err');
  const csv = rows.map(r => r.map(v => `"${String(v ?? '').replace(/"/g, '""')}"`).join(',')).join('\n');
  const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = filename; a.click();
  URL.revokeObjectURL(a.href); toast(`Berhasil unduh ${filename}`);
}
function exportOrdersCSV() {
  exportCSV([['Invoice', 'Pembeli', 'Total', 'Metode', 'Status Bayar', 'Status Order'], ...adminOrdersCache.map(o => [o.invoice, o.nama_user, o.total_harga, o.metode_bayar, o.payment_status, o.status])], 'laporan_pesanan_tokoku.csv');
}
function exportUsersCSV() {
  exportCSV([['Nama', 'Email', 'Role', 'Total Belanja'], ...adminUsersCache.map(u => [u.nama, u.email, u.role, u.total_belanja])], 'laporan_user_tokoku.csv');
}
function exportBackupJSON() {
  const data = { exported_at: new Date().toISOString(), products, orders: adminOrdersCache, users: adminUsersCache, coupons: adminCouponsCache, returs };
  const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'backup_tokoku.json'; a.click();
  URL.revokeObjectURL(a.href); toast('Backup berhasil diunduh!');
}
function switchAdminTab(t) {
  document.querySelectorAll('.sub-tab').forEach(b => b.classList.toggle('on', b.dataset.atab === t));
  ['overview','products','orders','coupons','users','reviews'].forEach(k => document.getElementById('atab-' + k).classList.toggle('hidden', k !== t));
  if (t==='overview') loadAdminDashboard(); if (t==='orders') { loadAdminOrders(); renderAdminReturs(); } if (t==='coupons') loadAdminCoupons(); if (t==='users') loadAdminUsers(); if (t==='reviews') loadAdminReviews();
}
async function loadAdminDashboard() {
  const j = await apiGet('get_admin_dashboard'); if (!j.ok) return;
  document.getElementById('stProd').textContent = products.length;
  document.getElementById('stRate').textContent = '★ ' + (products.length ? (products.reduce((a, p) => a + Number(p.rating || 0), 0) / products.length).toFixed(1) : '0.0');
  const low = j.low_stock || []; document.getElementById('lowStockAlert').innerHTML = low.length ? `<div class="alert-box"><b>⚠ Stok Menipis:</b> ${low.map(p => `${esc(p.nama)} (${p.stok})`).join(' · ')}</div>` : '';
  const data = j.chart || [], maxV = Math.max(100000, ...data.map(d => d.omzet));
  document.getElementById('adminChart').innerHTML = `<svg viewBox="0 0 ${data.length*78+24} 214" width="100%">${data.map((d,i)=>{const bh=Math.max(4,Math.round((d.omzet/maxV)*150)),y=180-bh,x=24+i*78;return `<rect x="${x}" y="${y}" width="54" height="${bh}" rx="8" fill="#059669"/><text x="${x+27}" y="196" text-anchor="middle" font-size="11" fill="#64748b">${esc(d.label)}</text>`;}).join('')}</svg>`;
  document.getElementById('adminTopProd').innerHTML = (j.top_products || []).map(p => `<div class="between" style="padding:7px 0;border-bottom:1px solid #eef2f6"><b>${esc(p.nama)}</b><span class="pill pill-ok">Terjual ${p.terjual}</span></div>`).join('');
}
function renderAdminProducts() {
  document.getElementById('adminProdList').innerHTML = `<table><thead><tr><th>Produk</th><th>Harga</th><th>Stok</th><th>Aksi</th></tr></thead><tbody>${products.map(p=>`<tr><td><b>${esc(p.nama)}</b><div class="muted">${esc(p.kategori)}</div></td><td>${rp(p.harga)}</td><td>${p.stok}</td><td><button class="btn btn-amber btn-sm" onclick="editProduct(${p.id})">Edit</button> <button class="btn btn-red btn-sm" onclick="delProduct(${p.id})">Hapus</button></td></tr>`).join('')}</tbody></table>`;
}
function editProduct(id) {
  const p = products.find(x => x.id === id); if (!p) return;
  document.getElementById('pId').value = p.id; document.getElementById('pNama').value = p.nama; document.getElementById('pKat').value = p.kategori;
  document.getElementById('pHarga').value = p.harga; document.getElementById('pStok').value = p.stok; document.getElementById('pVarian').value = p.varian || '';
  document.getElementById('pGambar').value = p.gambar || ''; document.getElementById('pDesk').value = p.deskripsi || ''; document.getElementById('cancelEditProdBtn').classList.remove('hidden');
}
function resetProdForm() { document.getElementById('prodForm').reset(); document.getElementById('pId').value = '0'; document.getElementById('cancelEditProdBtn').classList.add('hidden'); }
async function saveProduct(e) {
  e.preventDefault(); const fd = new FormData();
  ['id','nama','kategori','harga','stok','varian','gambar','deskripsi'].forEach((k,i) => fd.append(k, document.getElementById(['pId','pNama','pKat','pHarga','pStok','pVarian','pGambar','pDesk'][i]).value.trim()));
  const f = document.getElementById('pFoto').files[0]; if (f) fd.append('foto', f);
  const gal = document.getElementById('pGaleri')?.files || []; for (let i = 0; i < gal.length; i++) fd.append('galeri[]', gal[i]);
  const j = await apiPost('save_product', fd, true); if (!j.ok) return toast(j.message,'err');
  toast('Produk disimpan!'); resetProdForm(); await loadProducts(); loadAdminDashboard();
}
async function delProduct(id) { if (confirm('Hapus produk?')) { await apiPost('delete_product', { id }); await loadProducts(); } }
async function loadAdminOrders() {
  const j = await apiGet('get_orders'); if (!j.ok) return; adminOrdersCache = j.data || [];
  document.getElementById('stOrd').textContent = adminOrdersCache.length;
  document.getElementById('stRev').textContent = rp(adminOrdersCache.filter(o => o.status !== 'Dibatalkan').reduce((a, o) => a + o.total_harga, 0));
  document.getElementById('adminOrdList').innerHTML = adminOrdersCache.map(o => `<div class="summary" style="margin-bottom:9px"><div class="between"><b class="mono">${esc(o.invoice)} — ${esc(o.nama_user)}</b><b>${rp(o.total_harga)}</b></div><div class="between"><div class="row wrap">${payBadge(o.payment_status)} <button class="btn btn-pri btn-sm" onclick="setPay(${o.id},'Lunas')">Lunas</button> <button class="btn btn-red btn-sm" onclick="setPay(${o.id},'Ditolak')">Tolak</button></div><select class="select" style="width:auto;padding:4px 8px" onchange="setOrdSt(${o.id},this.value)">${['Diproses','Dikirim','Selesai','Dibatalkan'].map(s=>`<option ${o.status===s?'selected':''}>${s}</option>`).join('')}</select></div></div>`).join('');
}
async function setOrdSt(id, status) { await apiPost('update_order_status', { id, status }); loadAdminOrders(); loadProducts(); }
async function setPay(id, payment_status) { await apiPost('update_payment_status', { id, payment_status }); loadAdminOrders(); }
async function loadAdminCoupons() {
  const j = await apiGet('get_coupons_admin'); if (!j.ok) return; adminCouponsCache = j.data || [];
  document.getElementById('adminCouponList').innerHTML = `<table><thead><tr><th>Kode</th><th>Tipe</th><th>Nilai</th><th>Aksi</th></tr></thead><tbody>${adminCouponsCache.map(c=>`<tr><td class="mono"><b>${esc(c.code)}</b></td><td>${esc(c.type)}</td><td>${c.value}</td><td><button class="btn btn-red btn-sm" onclick="delCoupon(${c.id})">Hapus</button></td></tr>`).join('')}</tbody></table>`;
}
function resetCouponForm() { document.getElementById('cId').value = '0'; document.getElementById('cCode').value = ''; }
async function saveCoupon(e) { e.preventDefault(); const j = await apiPost('save_coupon', { id: Number(document.getElementById('cId').value), code: document.getElementById('cCode').value, type: document.getElementById('cType').value, value: Number(document.getElementById('cVal').value), max_disc: Number(document.getElementById('cMax').value), min_spend: Number(document.getElementById('cMin').value), quota: Number(document.getElementById('cQuota').value), expires_at: document.getElementById('cExp').value, is_active: document.getElementById('cActive').checked }); if (!j.ok) return toast(j.message,'err'); toast('Kupon disimpan!'); loadAdminCoupons(); loadProducts(); }
async function delCoupon(id) { if (confirm('Hapus kupon?')) { await apiPost('delete_coupon', { id }); loadAdminCoupons(); loadProducts(); } }
async function loadAdminUsers() { const j = await apiGet('get_users'); if (!j.ok) return; adminUsersCache = j.data || []; document.getElementById('stUser').textContent = adminUsersCache.length; renderAdminUsers(); }
function renderAdminUsers() {
  const q = (document.getElementById('uSearch').value || '').toLowerCase(), rf = document.getElementById('uRoleF').value;
  const list = adminUsersCache.filter(u => (!q || (u.nama+u.email).toLowerCase().includes(q)) && (rf==='all' || u.role===rf));
  document.getElementById('adminUserList').innerHTML = `<table><thead><tr><th>User</th><th>Role</th><th>Belanja</th></tr></thead><tbody>${list.map(u=>`<tr><td><b>${esc(u.nama)}</b><div class="muted">${esc(u.email)}</div></td><td>${esc(u.role)}</td><td>${rp(u.total_belanja)}</td></tr>`).join('')}</tbody></table>`;
}
async function loadAdminReviews() { const j = await apiGet('get_all_reviews'); if (!j.ok) return; document.getElementById('adminRevList').innerHTML = (j.data || []).map(r => `<div class="summary" style="margin-bottom:7px"><div class="between"><b>${esc(r.nama)} → ${esc(r.nama_produk)}</b><button class="btn btn-red btn-sm" onclick="apiPost('delete_review',{id:${r.id}}).then(()=>loadAdminReviews())">Hapus</button></div><div>${esc(r.komentar)}</div></div>`).join(''); }

// CHATBOT KOKO (CHIBI)
function toggleChat() {
  const w = document.getElementById('chatWin'); w.classList.toggle('hidden');
  document.getElementById('chatTip').classList.toggle('hidden', !w.classList.contains('hidden'));
  if (!w.classList.contains('hidden') && !document.getElementById('chatMsgs').children.length) {
    botMsg('<b>Halo, aku Koko!</b><br>Tanya <b>pesanan terakhir</b>, <b>kupon</b>, <b>rating</b>, <b>di bawah 200rb</b>, <b>termurah</b>, <b>ready</b>, <b>keranjang</b>, <b>bayar</b>, atau ketik <b>INV-...</b> untuk lacak paket.');
  }
}
function botMsg(h) { const b = document.getElementById('chatMsgs'); b.insertAdjacentHTML('beforeend', `<div class="msg-b">${h}</div>`); b.scrollTop = b.scrollHeight; playDing(); }
function usrMsg(t) { const b = document.getElementById('chatMsgs'); b.insertAdjacentHTML('beforeend', `<div class="msg-u">${esc(t)}</div>`); b.scrollTop = b.scrollHeight; }
function quickChat(t) { document.getElementById('chatIn').value = t; sendChat(new Event('submit')); }
async function sendChat(e) {
  e.preventDefault(); const inp = document.getElementById('chatIn'), txt = inp.value.trim(); if (!txt) return; inp.value = ''; usrMsg(txt);
  const low = txt.toLowerCase(), invM = txt.match(/INV-[A-Z0-9-]+/i);
  if (invM) {
    const j = await apiGet('track_order', `&invoice=${encodeURIComponent(invM[0])}`);
    return botMsg(j.ok ? `<b>${esc(j.data.invoice)}</b>: ${esc(j.data.status)} (${esc(j.data.payment_status)})<br><button class="btn btn-pri btn-sm btn-full" style="margin-top:6px" onclick="quickTrack('${esc(j.data.invoice)}')">Buka Peta</button>` : 'Invoice tidak ditemukan.');
  }
  if (low.includes('pesanan terakhir') || low.includes('status pesanan')) {
    const j = await apiGet('get_last_order');
    if (!j.ok) return botMsg(esc(j.message));
    return botMsg(`<b>Pesanan Terakhir:</b><br><span class="mono">${esc(j.data.invoice)}</span><br>Status: <b>${esc(j.data.status)}</b> (${esc(j.data.payment_status)})<br>Total: <b>${rp(j.data.total_harga)}</b><br><button class="btn btn-pri btn-sm btn-full" style="margin-top:6px" onclick="quickTrack('${esc(j.data.invoice)}')">Lacak di Peta</button>`);
  }
  if (low.includes('kupon')) return botMsg(couponsPublic.map(c => `<b class="mono">${esc(c.code)}</b>`).join(', ') || 'Belum ada kupon aktif.');
  if (low.includes('rating')) return botMsg('<b>Rating Tertinggi:</b>' + [...products].sort((a,b)=>b.rating-a.rating).slice(0,3).map(p=>`<div class="chat-pc" style="cursor:pointer" onclick="openProduct(${p.id})"><img src="${esc(safeUrl(p.gambar))}"/><div><b>${esc(p.nama)}</b><div class="muted">${rp(p.harga)} · ★${Number(p.rating).toFixed(1)}</div></div></div>`).join(''));
  const priceMatch = low.match(/(?:di\s*bawah|maks|kurang\s*dari)\s*(\d+(?:[.,]\d+)?)\s*(rb|ribu|k|jt|juta)?/i);
  if (priceMatch) {
    let maxH = Number(priceMatch[1].replace(',', '.')); const unit = (priceMatch[2] || '').toLowerCase();
    if (unit === 'rb' || unit === 'ribu' || unit === 'k') maxH *= 1000;
    else if (unit === 'jt' || unit === 'juta') maxH *= 1000000;
    const kw = low.replace(priceMatch[0], '').replace(/rekomendasi|cari|produk|termurah|di\s*bawah/g, '').trim();
    const hits = products.filter(p => p.harga <= maxH && (!kw || (p.nama + ' ' + p.kategori).toLowerCase().includes(kw))).slice(0, 4);
    return botMsg(hits.length ? `<b>Produk ≤ ${rp(maxH)}:</b>` + hits.map(p => `<div class="chat-pc" style="cursor:pointer" onclick="openProduct(${p.id})"><img src="${esc(safeUrl(p.gambar))}"/><div><b>${esc(p.nama)}</b><div class="muted">${rp(p.harga)}</div></div></div>`).join('') : `Tidak ada produk ≤ ${rp(maxH)}.`);
  }
  if (low.includes('termurah') || low.includes('paling murah')) {
    const cheap = [...products].sort((a, b) => a.harga - b.harga).slice(0, 3);
    return botMsg('<b>Produk Termurah:</b>' + cheap.map(p => `<div class="chat-pc" style="cursor:pointer" onclick="openProduct(${p.id})"><img src="${esc(safeUrl(p.gambar))}"/><div><b>${esc(p.nama)}</b><div class="muted">${rp(p.harga)}</div></div></div>`).join(''));
  }
  if (low.includes('ready') || low.includes('tersedia')) {
    const ready = products.filter(p => Number(p.stok) > 0).slice(0, 4);
    return botMsg(ready.length ? '<b>Stok Ready:</b>' + ready.map(p => `<div class="chat-pc" style="cursor:pointer" onclick="openProduct(${p.id})"><img src="${esc(safeUrl(p.gambar))}"/><div><b>${esc(p.nama)}</b><div class="muted">${rp(p.harga)} · Stok ${p.stok}</div></div></div>`).join('') : 'Maaf, stok sedang kosong.');
  }
  if (low.includes('keranjang') || low.includes('cart')) {
    if (!cart.length) return botMsg('Keranjang kamu masih kosong.');
    const total = cart.reduce((s, i) => s + (i.harga * i.qty), 0);
    return botMsg(`<b>Isi Keranjang (${cart.length} item):</b><br>Total: <b>${rp(total)}</b><br><button class="btn btn-pri btn-sm btn-full" style="margin-top:6px" onclick="openCart()">Buka Keranjang</button>`);
  }
  if (low.includes('bayar') || low.includes('transfer') || low.includes('rekening')) {
    return botMsg('<b>Metode Pembayaran:</b><br>Transfer Bank / QRIS / E-Wallet / COD. Untuk non-COD, upload bukti bayar di menu <b>Pesanan</b> agar segera diproses.');
  }
  const hit = products.filter(p => (p.nama+' '+p.kategori).toLowerCase().includes(low)).slice(0,3);
  botMsg(hit.length ? hit.map(p=>`<div class="chat-pc" style="cursor:pointer" onclick="openProduct(${p.id})"><img src="${esc(safeUrl(p.gambar))}"/><div><b>${esc(p.nama)}</b><div class="muted">${rp(p.harga)}</div></div></div>`).join('') : 'Ketik <b>kupon</b>, <b>pesanan terakhir</b>, <b>rating</b>, <b>di bawah 200rb</b>, <b>termurah</b>, <b>ready</b>, <b>keranjang</b>, <b>bayar</b>, nama produk, atau <b>INV-...</b>.');
}

(async function init() { restartSlide(); await syncSession(); await loadProducts(); await loadFlashSale(); renderSearchHist(); checkSharedProductUrl(); renderAdminReturs(); })();