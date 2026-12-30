<?php require_once __DIR__ . '/config.php'; ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf" content="<?= htmlspecialchars($CSRF_TOKEN, ENT_QUOTES, 'UTF-8') ?>" />
  <title>Toko Aja — Belanja Lengkap &amp; Modern</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
  <link rel="stylesheet" href="assets/style.css" />
  <script defer src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
</head>
<body>

<div id="toastBox" class="hidden"></div>

<header class="navbar">
  <div class="nav-in">
    <a href="#" class="brand" onclick="showView('store');return false;">
      <span class="brand-icon">🛍️</span><span>Toko Aja</span>
    </a>
    <div class="nav-search">
      <input id="searchInput" class="input" placeholder="Cari produk, varian, kategori..." autocomplete="off" oninput="onSearchInput()" onblur="setTimeout(()=>document.getElementById('searchDropdown').classList.add('hidden'),180)" />
      <div id="searchDropdown" class="search-dd hidden"></div>
    </div>
    <div class="row wrap" style="gap:6px;margin-left:auto">
      <button id="darkToggleBtn" class="nav-btn" onclick="toggleDarkMode()">🌙 Gelap</button>
      <button class="nav-btn" onclick="enableBrowserNotif()" title="Aktifkan Notif Desktop">🔔 Push</button>
      <button id="navNotifBtn" class="nav-btn hidden" onclick="openNotifications()">🔔 <span id="notifBadge" class="badge badge-r">0</span></button>
      <button id="navFavBtn" class="nav-btn" onclick="toggleWishlistFilter()">♥ Favorit <span id="favBadge" class="badge badge-r">0</span></button>
      <button class="nav-btn" onclick="showView('track')">📍 Lacak Paket</button>
      <button class="nav-btn" onclick="openCart()">🛒 Keranjang <span id="cartBadge" class="badge">0</span></button>
      <div id="authArea" class="row wrap" style="gap:6px"></div>
    </div>
  </div>
</header>

<main class="container">
  <div id="storeView">
    <section class="hero-slider" id="heroSlider" onmouseenter="pauseSlide()" onmouseleave="resumeSlide()">
      <div class="hero-bg-blob b1"></div>
      <div class="hero-bg-blob b2"></div>

      <div class="hero-slides" id="heroSlides">
        <div class="hero-slide active" style="--g1:#065f46;--g2:#059669;--g3:#0d9488">
          <div class="hero-content">
            <span class="hero-pill">✨ TOKO ONLINE LENGKAP</span>
            <h1>Belanja Aman, Varian Lengkap &amp; Lacak di Peta</h1>
            <p>Diskon otomatis s/d <b>10%</b>. Klik kode kupon di samping untuk langsung menyalin!</p>
            <div class="row wrap">
              <button class="btn hero-btn-main" onclick="document.getElementById('productGrid').scrollIntoView({behavior:'smooth'})">🔥 Lihat Katalog</button>
              <button class="btn hero-btn-ghost" onclick="showView('track')">🗺️ Lacak Pesanan</button>
            </div>
          </div>
          <div id="heroCoupons" class="hero-coupons"></div>
        </div>

        <div class="hero-slide" style="--g1:#7c2d12;--g2:#ea580c;--g3:#f59e0b">
          <div class="hero-content">
            <span class="hero-pill">⚡ FLASH SALE SPESIAL</span>
            <h1>Diskon Hingga 30% + Ekstra Voucher Kupon!</h1>
            <p>Promo terbatas untuk produk Elektronik, Fashion, &amp; Perawatan pilihan hari ini.</p>
            <div class="row wrap">
              <button class="btn hero-btn-main" onclick="document.getElementById('sortSel').value='discount';renderProducts();document.getElementById('productGrid').scrollIntoView({behavior:'smooth'})">💸 Cek Diskon Terbesar</button>
              <button class="btn hero-btn-ghost" onclick="navigator.clipboard?.writeText('HEMAT50');toast('Kode HEMAT50 disalin!')">Salin HEMAT50</button>
            </div>
          </div>
          <div class="hero-promo-art">
            <div class="promo-badge-float">
              <small>UP TO</small>
              <strong>30%</strong>
              <span>OFF</span>
            </div>
          </div>
        </div>

        <div class="hero-slide" style="--g1:#1e3a8a;--g2:#0284c7;--g3:#06b6d4">
          <div class="hero-content">
            <span class="hero-pill">🚚 PENGIRIMAN CEPAT</span>
            <h1>Gratis Ongkir &amp; Lacak Kurir Real-Time</h1>
            <p>Dukung pengiriman JNE, SiCepat, J&amp;T, atau Ambil di Toko dengan proteksi aman.</p>
            <div class="row wrap">
              <button class="btn hero-btn-main" onclick="navigator.clipboard?.writeText('GRATISONGKIR');toast('Kode GRATISONGKIR disalin!')">🎁 Pakai GRATISONGKIR</button>
              <button class="btn hero-btn-ghost" onclick="showView('track')">📍 Buka Peta</button>
            </div>
          </div>
          <div class="hero-promo-art">
            <div class="promo-badge-float ship">
              <small>PROMO</small>
              <strong>FREE</strong>
              <span>ONGKIR</span>
            </div>
          </div>
        </div>
      </div>

      <button class="slider-arrow prev" onclick="moveSlide(-1)" aria-label="Sebelumnya">‹</button>
      <button class="slider-arrow next" onclick="moveSlide(1)" aria-label="Berikutnya">›</button>
      <div class="slider-dots" id="sliderDots">
        <button class="dot on" onclick="goSlide(0)"></button>
        <button class="dot" onclick="goSlide(1)"></button>
        <button class="dot" onclick="goSlide(2)"></button>
      </div>
    </section>

    <div class="flash-bar">
      <div class="row wrap">
        <span style="background:#fff;color:var(--red);padding:3px 9px;border-radius:7px;font-weight:800;font-size:11px">⚡ FLASH SALE</span>
        <strong style="font-size:13px">Berakhir dalam:</strong>
        <span id="fsH" class="tbox">02</span><b>:</b><span id="fsM" class="tbox">45</span><b>:</b><span id="fsS" class="tbox">00</span>
      </div>
      <span style="font-size:12px;font-weight:700">Diskon otomatis 5% (≥Rp500rb) · 10% (≥Rp1jt)</span>
    </div>

    <div id="searchHistBox" class="row wrap" style="margin-bottom:10px;gap:6px"></div>

    <section id="recentSec" class="hidden" style="margin-bottom:14px">
      <div class="between" style="margin-bottom:6px"><b style="font-size:14px">👀 Terakhir Dilihat</b><button class="muted" onclick="clearRecent()">Hapus</button></div>
      <div id="recentGrid" class="recent-strip"></div>
    </section>

    <div class="between" style="margin-bottom:12px">
      <div id="catBar" class="chips"></div>
      <div class="row wrap">
        <button class="btn btn-pri btn-sm" onclick="addAllWishlistToCart()">+ Semua Favorit</button>
        <input id="minPrice" type="number" class="input" placeholder="Harga Min" style="width:102px;padding:6px 10px;border-radius:999px;font-size:12px" oninput="renderProducts()" />
        <input id="maxPrice" type="number" class="input" placeholder="Harga Max" style="width:102px;padding:6px 10px;border-radius:999px;font-size:12px" oninput="renderProducts()" />
        <div class="row" style="gap:5px">
          <input type="range" min="0" max="5000000" step="50000" value="5000000" style="width:90px" oninput="onPriceSlider(this.value)" />
          <span id="sliderPriceLbl" class="muted" style="font-weight:700">Rp5.000.000</span>
        </div>
        <button id="topBtn" class="chip chip-amber" onclick="toggleTop()">★ Rating 4.8+</button>
        <select id="sortSel" class="select" style="width:auto;padding:6px 11px;border-radius:999px;font-weight:700;font-size:12px" onchange="renderProducts()">
          <option value="popular">Terpopuler</option>
          <option value="rating">Rating Tertinggi</option>
          <option value="reviews">Ulasan Terbanyak</option>
          <option value="price_asc">Termurah</option>
          <option value="price_desc">Termahal</option>
          <option value="discount">Diskon Terbesar</option>
        </select>
      </div>
    </div>

    <div id="catalogMeta" class="muted" style="margin-bottom:8px;font-weight:600"></div>
    <div id="productGrid" class="grid"></div>
  </div>

  <section id="ordersView" class="hidden">
    <div class="between" style="margin-bottom:14px">
      <div>
        <div class="row wrap"><h2 style="font-size:22px;font-weight:800">📦 Pesanan Saya</h2><span id="userPointLbl" class="pill pill-ok">0 Poin</span><span id="memberTierLbl" class="pill">🏅 Bronze</span></div>
        <div class="muted">Upload bukti bayar, cetak invoice, batalkan pesanan, konfirmasi diterima, retur, atau ulas produk.</div>
      </div>
      <div class="row wrap">
        <input id="usrOrdQ" class="input" placeholder="Cari INV..." style="width:160px;padding:6px 10px" oninput="filterOrdersUI('userOrdersBox','usrOrdSt','usrOrdQ')" />
        <select id="usrOrdSt" class="select" style="width:auto;padding:6px 10px" onchange="filterOrdersUI('userOrdersBox','usrOrdSt','usrOrdQ')">
          <option value="Semua">Semua</option>
          <option value="Diproses">Diproses</option>
          <option value="Dikirim">Dikirim</option>
          <option value="Selesai">Selesai</option>
          <option value="Dibatalkan">Dibatalkan</option>
        </select>
        <button class="btn btn-out" onclick="showView('store')">← Kembali</button>
      </div>
    </div>
    <div id="userOrdersBox"></div>
  </section>

  <section id="trackView" class="hidden" style="max-width:860px;margin:0 auto">
    <div class="between" style="margin-bottom:14px">
      <div><h2 style="font-size:22px;font-weight:800">🗺️ Lacak Paket &amp; Peta Kurir</h2><div class="muted">Cek rute pengiriman dari Gudang Padang ke titik tujuan.</div></div>
      <button class="btn btn-out" onclick="showView('store')">← Kembali</button>
    </div>
    <form onsubmit="trackOrder(event)" class="row" style="margin-bottom:14px">
      <input id="trackInv" class="input mono" required placeholder="Contoh: INV-20261223-1234" style="text-transform:uppercase" />
      <button type="submit" class="btn btn-pri" style="white-space:nowrap">Lacak</button>
    </form>
    <div id="trackResult"></div>
  </section>

  <section id="adminView" class="hidden">
    <div class="between" style="margin-bottom:14px">
      <div><h2 style="font-size:22px;font-weight:800">🛠️ Dashboard Admin</h2><div class="muted">Laporan, produk &amp; galeri, timer flash sale, verifikasi bayar, retur, kupon, user, dan ulasan.</div></div>
      <div class="row wrap">
        <button class="btn btn-pri btn-sm" onclick="exportOrdersCSV()">⬇ Export Pesanan CSV</button>
        <button class="btn btn-pri btn-sm" onclick="exportUsersCSV()">⬇ Export User CSV</button>
        <button class="btn btn-dark btn-sm" onclick="exportBackupJSON()">💾 Backup JSON</button>
        <button class="btn btn-out btn-sm" onclick="showView('store')">Lihat Toko</button>
      </div>
    </div>
    <div id="lowStockAlert"></div>
    <div class="stats">
      <div class="stat"><div class="muted">Produk Aktif</div><div id="stProd" class="v">0</div></div>
      <div class="stat"><div class="muted">Total Pesanan</div><div id="stOrd" class="v" style="color:var(--pri)">0</div></div>
      <div class="stat"><div class="muted">Omzet Bersih</div><div id="stRev" class="v" style="color:var(--pri)">Rp0</div></div>
      <div class="stat"><div class="muted">Rating Rata-rata</div><div id="stRate" class="v" style="color:var(--gold)">★ 0.0</div></div>
      <div class="stat"><div class="muted">Total User</div><div id="stUser" class="v" style="color:var(--blue)">0</div></div>
    </div>
    <div class="sub-tabs">
      <button class="sub-tab on" data-atab="overview" onclick="switchAdminTab('overview')">📊 Ringkasan</button>
      <button class="sub-tab" data-atab="products" onclick="switchAdminTab('products')">📦 Produk</button>
      <button class="sub-tab" data-atab="orders" onclick="switchAdminTab('orders')">🚚 Pesanan</button>
      <button class="sub-tab" data-atab="coupons" onclick="switchAdminTab('coupons')">🎟️ Kupon</button>
      <button class="sub-tab" data-atab="users" onclick="switchAdminTab('users')">👥 User</button>
      <button class="sub-tab" data-atab="reviews" onclick="switchAdminTab('reviews')">★ Ulasan</button>
    </div>

    <div id="atab-overview" class="two">
      <div class="panel" style="grid-column:1/-1">
        <div class="between">
          <div><h3 style="font-size:15px;font-weight:800">⚡ Atur Waktu Berakhir Flash Sale</h3><div class="muted">Countdown di halaman utama otomatis mengikuti jadwal ini.</div></div>
          <div class="row wrap"><input id="fsEndInput" type="datetime-local" class="input" style="width:auto" /><button class="btn btn-pri btn-sm" onclick="saveFlashSale()">Simpan Timer</button></div>
        </div>
      </div>
      <div class="panel"><h3 style="font-size:15px;font-weight:800;margin-bottom:10px">📈 Grafik Omzet 7 Hari Terakhir</h3><div id="adminChart"></div></div>
      <div class="panel"><h3 style="font-size:15px;font-weight:800;margin-bottom:10px">🏆 Top 5 Produk Terlaris</h3><div id="adminTopProd"></div></div>
    </div>

    <div id="atab-products" class="hidden">
      <div class="panel">
        <div class="between" style="margin-bottom:10px">
          <h3 id="prodFormTitle" style="font-size:15px;font-weight:800">➕ Tambah Produk Baru</h3>
          <button type="button" id="cancelEditProdBtn" class="btn btn-out btn-sm hidden" onclick="resetProdForm()">Batal Edit</button>
        </div>
        <form onsubmit="saveProduct(event)" id="prodForm" class="two" style="gap:10px">
          <input type="hidden" id="pId" value="0" />
          <input id="pNama" class="input" required placeholder="Nama produk" />
          <input id="pKat" class="input" list="katList" required placeholder="Kategori (pilih/ketik)" />
          <datalist id="katList"><option value="Elektronik"></option><option value="Fashion"></option><option value="Perawatan"></option><option value="Rumah &amp; Dapur"></option></datalist>
          <input id="pHarga" class="input" type="number" min="1" required placeholder="Harga (Rp)" />
          <input id="pStok" class="input" type="number" min="0" required value="10" placeholder="Stok" />
          <input id="pVarian" class="input" placeholder="Varian (pisahkan koma)" />
          <input id="pGambar" class="input" placeholder="URL Gambar Utama (atau upload)" />
          <label class="pay-opt" style="border-style:dashed;justify-content:center"><span>📷 Foto Utama (maks 2MB)</span><input id="pFoto" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="document.getElementById('pFotoLbl').textContent=this.files[0]?.name||''" /></label>
          <label class="pay-opt" style="border-style:dashed;justify-content:center"><span>🖼️ Galeri Tambahan (bisa banyak)</span><input id="pGaleri" type="file" multiple accept="image/jpeg,image/png,image/webp" class="hidden" /></label>
          <div id="pFotoLbl" class="muted" style="grid-column:1/-1"></div>
          <textarea id="pDesk" class="textarea" rows="2" placeholder="Deskripsi produk" style="grid-column:1/-1"></textarea>
          <div style="grid-column:1/-1"><button class="btn btn-pri" type="submit">Simpan Produk</button></div>
        </form>
      </div>
      <div class="panel"><h3 style="font-size:15px;font-weight:800;margin-bottom:10px">Daftar Produk</h3><div id="adminProdList" class="tbl-wrap"></div></div>
    </div>

    <div id="atab-orders" class="hidden panel">
      <div class="between" style="margin-bottom:10px">
        <h3 style="font-size:15px;font-weight:800">Kelola Pesanan &amp; Pembayaran</h3>
        <div class="row wrap">
          <input id="admOrdQ" class="input" placeholder="Cari INV / nama..." style="width:170px;padding:6px 10px" oninput="filterOrdersUI('adminOrdList','admOrdSt','admOrdQ')" />
          <select id="admOrdSt" class="select" style="width:auto;padding:6px 10px" onchange="filterOrdersUI('adminOrdList','admOrdSt','admOrdQ')">
            <option value="Semua">Semua</option>
            <option value="Diproses">Diproses</option>
            <option value="Dikirim">Dikirim</option>
            <option value="Selesai">Selesai</option>
            <option value="Dibatalkan">Dibatalkan</option>
          </select>
          <button class="btn btn-out btn-sm" onclick="loadAdminOrders()">🔄 Refresh</button>
        </div>
      </div>
      <div id="adminOrdList"></div>
      <h3 style="font-size:15px;font-weight:800;margin:14px 0 8px">↩ Pengajuan Retur</h3>
      <div id="adminReturList"></div>
    </div>

    <div id="atab-coupons" class="hidden">
      <div class="panel">
        <h3 style="font-size:15px;font-weight:800;margin-bottom:10px">🎟️ Tambah / Edit Kupon</h3>
        <form onsubmit="saveCoupon(event)" class="two" style="gap:10px">
          <input type="hidden" id="cId" value="0" />
          <input id="cCode" class="input mono" required placeholder="Kode" style="text-transform:uppercase" />
          <select id="cType" class="select"><option value="percent">Persentase (%)</option><option value="fixed">Potongan Tetap (Rp)</option><option value="free_ship">Gratis Ongkir</option></select>
          <input id="cVal" class="input" type="number" min="0" value="10" placeholder="Nilai" />
          <input id="cMax" class="input" type="number" min="0" value="50000" placeholder="Maks Diskon" />
          <input id="cMin" class="input" type="number" min="0" value="0" placeholder="Min Belanja" />
          <input id="cQuota" class="input" type="number" min="0" value="100" placeholder="Kuota" />
          <input id="cExp" class="input" type="date" />
          <label class="pay-opt"><input id="cActive" type="checkbox" checked /> Kupon Aktif</label>
          <div style="grid-column:1/-1" class="row"><button type="submit" class="btn btn-pri">Simpan Kupon</button><button type="button" class="btn btn-out" onclick="resetCouponForm()">Reset</button></div>
        </form>
      </div>
      <div class="panel"><div id="adminCouponList" class="tbl-wrap"></div></div>
    </div>

    <div id="atab-users" class="hidden panel">
      <div class="between" style="margin-bottom:10px">
        <h3 style="font-size:15px;font-weight:800">👥 Kelola User</h3>
        <div class="row wrap">
          <input id="uSearch" class="input" placeholder="Cari nama / email..." style="width:190px;padding:6px 10px" oninput="renderAdminUsers()" />
          <select id="uRoleF" class="select" style="width:auto;padding:6px 10px" onchange="renderAdminUsers()"><option value="all">Semua</option><option value="user">User</option><option value="admin">Admin</option></select>
        </div>
      </div>
      <div id="adminUserList" class="tbl-wrap"></div>
    </div>

    <div id="atab-reviews" class="hidden panel"><div id="adminRevList"></div></div>
  </section>
</main>

<footer style="text-align:center;padding:24px 16px;margin-top:32px;border-top:1.5px solid var(--line);color:var(--muted,#64748b);font-size:13px;font-weight:600">
  Raihan atmaja sitepu (25101152630225)
</footer>

<!-- MODALS -->
<div id="notifModal" class="overlay hidden" onclick="if(event.target===this) closeModal('notifModal')">
  <div class="modal modal-md">
    <div class="between" style="margin-bottom:10px"><h3 style="font-size:18px;font-weight:800">🔔 Notifikasi</h3><button class="close-btn" onclick="closeModal('notifModal')">&times;</button></div>
    <div id="notifList" style="display:flex;flex-direction:column;gap:8px"></div>
  </div>
</div>

<div id="compareModal" class="overlay hidden" onclick="if(event.target===this) closeModal('compareModal')">
  <div class="modal modal-lg">
    <div class="between" style="margin-bottom:10px"><h3 style="font-size:18px;font-weight:800">⚖️ Perbandingan Produk</h3><button class="close-btn" onclick="closeModal('compareModal')">&times;</button></div>
    <div id="compareContent" class="tbl-wrap"></div>
  </div>
</div>

<div id="returModal" class="overlay hidden" onclick="if(event.target===this) closeModal('returModal')">
  <div class="modal modal-sm">
    <div class="between" style="margin-bottom:10px"><h3>↩ Ajukan Retur</h3><button class="close-btn" onclick="closeModal('returModal')">&times;</button></div>
    <form onsubmit="submitRetur(event)" style="display:flex;flex-direction:column;gap:9px">
      <input id="returInv" class="input mono" readonly />
      <textarea id="returAlasan" class="textarea" rows="3" required placeholder="Jelaskan alasan retur / kerusakan..."></textarea>
      <button type="submit" class="btn btn-pri btn-full">Kirim Pengajuan</button>
    </form>
  </div>
</div>

<div id="productModal" class="overlay hidden" onclick="if(event.target===this) closeModal('productModal')">
  <div class="modal modal-lg">
    <div class="two" style="border-bottom:1.5px solid var(--line);padding-bottom:16px;margin-bottom:14px">
      <div style="border-radius:14px;overflow:hidden;background:#e2e8f0;display:flex;flex-direction:column">
        <div style="position:relative;flex:1;min-height:240px">
          <img id="pmImg" style="width:100%;height:100%;max-height:310px;object-fit:cover" />
          <span id="pmDisc" class="disc-tag"></span>
          <button id="pmFav" class="fav-btn" onclick="toggleWishlist(activePid)">♡</button>
        </div>
        <div id="pmGallery" class="row wrap" style="padding:8px;background:#fff;border-top:1px solid var(--line);gap:6px"></div>
      </div>
      <div style="display:flex;flex-direction:column;gap:9px">
        <div class="between">
          <span id="pmCat" class="pill pill-ok"></span>
          <div class="row">
            <button class="btn btn-out btn-sm" onclick="shareProduct(activePid)">🔗 Bagikan</button>
            <button class="close-btn" onclick="closeModal('productModal')">&times;</button>
          </div>
        </div>
        <h3 id="pmName" style="font-size:19px;font-weight:800"></h3>
        <div class="muted"><span id="pmStars" style="color:var(--gold)"></span> <b id="pmRating"></b> (<span id="pmRevCnt">0</span>) · Terjual <b id="pmSold">0</b></div>
        <div><span id="pmPrice" class="price" style="font-size:23px"></span><span id="pmStrike" class="strike"></span></div>
        <p id="pmDesc" style="color:#475569;font-size:13px"></p>
        <div id="pmVarWrap" class="hidden"><div class="muted" style="font-weight:700;margin-bottom:4px">Pilih Varian:</div><div id="pmVarChips" class="chips"></div></div>
        <div class="between" style="margin-top:auto">
          <span class="muted">Stok: <b id="pmStock"></b></span>
          <div class="row"><button class="btn btn-out btn-sm" onclick="chgPmQty(-1)">-</button><b id="pmQty">1</b><button class="btn btn-out btn-sm" onclick="chgPmQty(1)">+</button></div>
        </div>
        <button id="pmAddBtn" class="btn btn-pri btn-full">+ Tambah ke Keranjang</button>
      </div>
    </div>
    <div id="revBars" style="margin-bottom:12px"></div>
    <form onsubmit="submitReview(event)" class="summary" style="gap:9px;margin-bottom:14px">
      <div class="between"><b>✍️ Tulis Ulasan</b><div id="starPicker"></div></div>
      <div id="revTagPick" class="chips"></div>
      <div class="two" style="gap:8px">
        <input id="revAuthor" class="input" required placeholder="Nama kamu" />
        <label class="pay-opt" style="border-style:dashed;justify-content:center"><span>📷 Foto</span><input id="revFoto" type="file" accept="image/*" class="hidden" /></label>
      </div>
      <textarea id="revKom" class="textarea" rows="2" required placeholder="Tulis pengalaman belanjamu..."></textarea>
      <div><button type="submit" class="btn btn-pri btn-sm">Kirim Ulasan</button></div>
    </form>
    <div id="revList" style="display:flex;flex-direction:column;gap:8px"></div>
    <div style="margin-top:18px;border-top:1.5px solid var(--line);padding-top:14px">
      <h4 style="font-size:15px;font-weight:800;margin-bottom:10px">✨ Produk Serupa</h4>
      <div id="pmRelated" class="grid" style="grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px"></div>
    </div>
  </div>
</div>

<div id="checkoutModal" class="overlay hidden" onclick="if(event.target===this) closeModal('checkoutModal')">
  <div class="modal modal-lg">
    <div class="between" style="margin-bottom:12px;border-bottom:1.5px solid var(--line);padding-bottom:8px"><h3 style="font-size:19px;font-weight:800">💳 Checkout &amp; Peta</h3><button class="close-btn" onclick="closeModal('checkoutModal')">&times;</button></div>
    <form onsubmit="submitOrder(event)" class="two">
      <div style="display:flex;flex-direction:column;gap:9px">
        <input id="coHp" class="input" required placeholder="No. HP / WhatsApp" />
        <textarea id="coAlamat" class="textarea" rows="2" required placeholder="Alamat Lengkap"></textarea>
        <div>
          <div class="between"><label class="muted"><b>Pin Titik Pengiriman</b></label><span id="coCoordLbl" class="mono muted"></span></div>
          <div id="checkoutMap"></div>
          <div id="distOngkirLbl" class="muted" style="font-weight:700;margin-top:4px"></div>
        </div>
        <select id="coKurir" class="select" onchange="updateCheckoutSum()">
          <option value="JNE Reguler|15000">JNE Reguler — Rp15.000</option>
          <option value="SiCepat|12000">SiCepat — Rp12.000</option>
          <option value="J&amp;T Express|18000">J&amp;T Express — Rp18.000</option>
          <option value="Ambil di Toko|0">Ambil di Toko — Gratis</option>
        </select>
        <label class="pay-opt"><input id="coProt" type="checkbox" onchange="updateCheckoutSum()" /> 🛡️ Proteksi Pengiriman (+Rp5.000)</label>
      </div>
      <div style="display:flex;flex-direction:column;gap:10px">
        <div class="pay-grid">
          <?php foreach (PAYMENTS as $i => $pm): ?>
            <label class="pay-opt" <?= $i===4?'style="grid-column:1/-1"':'' ?>><input type="radio" name="metode" value="<?= htmlspecialchars($pm, ENT_QUOTES, 'UTF-8') ?>" <?= $i===0?'checked':'' ?> /> <?= htmlspecialchars($pm, ENT_QUOTES, 'UTF-8') ?></label>
          <?php endforeach; ?>
        </div>
        <div>
          <div class="row" style="margin-bottom:5px"><input id="coPromo" class="input mono" placeholder="Kode kupon..." style="text-transform:uppercase" /><button type="button" class="btn btn-dark" onclick="applyPromo()">Pakai</button></div>
          <div id="coPromoChips" class="chips"></div>
          <div id="promoMsg" class="muted"></div>
        </div>
        <input id="coCat" class="input" placeholder="Catatan (opsional)" />
        <div class="summary">
          <div class="between"><span>Subtotal</span><b id="sSub">Rp0</b></div>
          <div class="between" style="color:var(--pri)"><span>Diskon Otomatis</span><b id="sAuto">-Rp0</b></div>
          <div class="between" style="color:var(--pri)"><span>Diskon Kupon</span><b id="sPromo">-Rp0</b></div>
          <div class="between"><span>Ongkir</span><b id="sOng">Rp0</b></div>
          <div class="between"><span>Proteksi</span><b id="sProt">Rp0</b></div>
          <div class="between" style="border-top:1px solid var(--line);padding-top:6px;font-size:15px;font-weight:800"><span>Total Bayar</span><span id="sTot" style="color:var(--pri)">Rp0</span></div>
        </div>
        <button id="coBtn" type="submit" class="btn btn-pri btn-full" style="padding:11px">Buat Pesanan Sekarang</button>
      </div>
    </form>
  </div>
</div>

<div id="invoiceModal" class="overlay hidden" onclick="if(event.target===this) closeModal('invoiceModal')">
  <div class="modal modal-sm" style="text-align:center">
    <h3 style="font-size:19px;font-weight:800">🧾 Invoice Pesanan</h3>
    <div id="invNum" class="mono" style="background:#f1f5f9;padding:8px;border-radius:10px;font-weight:800;font-size:16px;margin:10px 0"></div>
    <div class="summary" style="text-align:left;margin-bottom:12px">
      <div><b>Metode:</b> <span id="invMet"></span></div>
      <div><b>Total Hemat:</b> <span id="invDis" style="color:var(--pri);font-weight:800"></span></div>
      <div><b>Total Tagihan:</b> <span id="invTot" style="font-weight:800"></span></div>
      <div id="invIns" class="muted"></div>
    </div>
    <div style="display:flex;flex-direction:column;gap:7px">
      <a id="invWaLink" class="btn btn-wa btn-full" target="_blank" rel="noopener">💬 Konfirmasi ke WA Toko</a>
      <div class="row">
        <button class="btn btn-out" style="flex:1" onclick="printInvoice()">🖨️ Cetak PDF</button>
        <button class="btn btn-pri" style="flex:1" onclick="closeModal('invoiceModal');quickTrack(lastInvoice)">Lacak Paket</button>
      </div>
    </div>
  </div>
</div>

<div id="buktiModal" class="overlay hidden" onclick="if(event.target===this) closeModal('buktiModal')">
  <div class="modal modal-sm">
    <div class="between" style="margin-bottom:10px"><h3 style="font-size:17px;font-weight:800">📤 Upload Bukti Transfer</h3><button class="close-btn" onclick="closeModal('buktiModal')">&times;</button></div>
    <form onsubmit="submitBukti(event)" style="display:flex;flex-direction:column;gap:10px">
      <input type="hidden" id="buktiOrdId" />
      <div id="buktiInvLbl" class="mono muted"></div>
      <input id="buktiFile" type="file" accept="image/*" required class="input" />
      <button type="submit" class="btn btn-pri btn-full">Kirim Bukti</button>
    </form>
  </div>
</div>

<div id="profileModal" class="overlay hidden" onclick="if(event.target===this) closeModal('profileModal')">
  <div class="modal modal-md">
    <div class="between" style="margin-bottom:12px"><h3 style="font-size:18px;font-weight:800">👤 Profil &amp; Password</h3><button class="close-btn" onclick="closeModal('profileModal')">&times;</button></div>
    <form onsubmit="saveProfile(event)" style="display:flex;flex-direction:column;gap:9px;margin-bottom:14px">
      <input id="pfNama" class="input" required placeholder="Nama Lengkap" />
      <input id="pfHp" class="input" placeholder="No. HP" />
      <textarea id="pfAlamat" class="textarea" rows="2" placeholder="Alamat default"></textarea>
      <button type="submit" class="btn btn-pri">Simpan Profil</button>
    </form>
    <form onsubmit="savePassword(event)" style="display:flex;flex-direction:column;gap:8px;border-top:1.5px solid var(--line);padding-top:12px">
      <input id="pwOld" type="password" class="input" required placeholder="Password Lama" />
      <input id="pwNew" type="password" class="input" required minlength="5" placeholder="Password Baru" />
      <button type="submit" class="btn btn-dark">Ubah Password</button>
    </form>
  </div>
</div>

<div id="authModal" class="overlay hidden" onclick="if(event.target===this) closeModal('authModal')">
  <div class="modal modal-sm">
    <div class="between" style="margin-bottom:12px"><h3 id="authTitle" style="font-size:18px;font-weight:800">Masuk Akun</h3><button class="close-btn" onclick="closeModal('authModal')">&times;</button></div>
    <form onsubmit="submitAuth(event)" style="display:flex;flex-direction:column;gap:9px">
      <input id="authNama" class="input hidden" placeholder="Nama Lengkap" />
      <input id="authEmail" type="email" class="input" required placeholder="Email" />
      <input id="authPass" type="password" class="input" required placeholder="Password" />
      <div id="authErr" class="hidden" style="color:var(--red);font-size:12px;font-weight:700"></div>
      <button id="authBtn" type="submit" class="btn btn-pri btn-full">Masuk</button>
    </form>
    <div id="authHint" class="summary" style="margin-top:10px;font-size:11.5px"></div>
    <div id="authTog" class="muted" style="text-align:center;margin-top:10px">Belum punya akun? <button style="color:var(--pri);font-weight:800" onclick="toggleReg()">Daftar</button></div>
  </div>
</div>

<div id="userDetailModal" class="overlay hidden" onclick="if(event.target===this) closeModal('userDetailModal')">
  <div class="modal modal-lg">
    <div class="between" style="margin-bottom:10px"><h3 id="udTitle" style="font-size:18px;font-weight:800">Detail User</h3><button class="close-btn" onclick="closeModal('userDetailModal')">&times;</button></div>
    <div id="udMeta" class="muted" style="margin-bottom:10px"></div>
    <div id="udBody"></div>
  </div>
</div>

<div id="cartDrawer" class="overlay drawer-ov hidden" onclick="if(event.target===this) closeModal('cartDrawer')">
  <div class="drawer">
    <div class="between" style="padding-bottom:10px;border-bottom:1.5px solid var(--line);margin-bottom:10px"><h3 style="font-size:17px;font-weight:800">🛒 Keranjang</h3><button class="close-btn" onclick="closeModal('cartDrawer')">&times;</button></div>
    <div id="cartList" style="flex:1;overflow-y:auto;display:flex;flex-direction:column;gap:8px"></div>
    <div style="border-top:1.5px solid var(--line);padding-top:12px;margin-top:10px">
      <div class="between" style="font-size:16px;font-weight:800;margin-bottom:10px"><span>Subtotal</span><span id="cartTot" style="color:var(--pri)">Rp0</span></div>
      <button class="btn btn-pri btn-full" onclick="openCheckout()">Lanjut Checkout →</button>
    </div>
  </div>
</div>

<button id="compareFloatBtn" class="btn btn-dark hidden" style="position:fixed;bottom:22px;left:18px;z-index:115;box-shadow:0 10px 24px rgba(15,23,42,.28)" onclick="openCompareModal()">⚖️ Bandingkan (0)</button>

<div class="chat-dock">
  <div id="chatWin" class="chat-win hidden">
    <div class="chat-head">
      <div class="row" style="gap:8px">
        <span style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:50%;background:rgba(255,255,255,.18);border:1.5px solid rgba(255,255,255,.4)">
          <svg viewBox="0 0 64 64" width="22" height="22" fill="none" xmlns="http://www.w3.org/2000/svg">
            <line x1="32" y1="6" x2="32" y2="14" stroke="#fff" stroke-width="4" stroke-linecap="round"/>
            <circle cx="32" cy="5" r="4" fill="#6ee7b7"/>
            <rect x="12" y="14" width="40" height="34" rx="10" fill="#0f172a" stroke="#fff" stroke-width="3.5"/>
            <circle cx="24" cy="28" r="4.5" fill="#38bdf8"/>
            <circle cx="40" cy="28" r="4.5" fill="#38bdf8"/>
            <rect x="22" y="38" width="20" height="4" rx="2" fill="#e2e8f0"/>
          </svg>
        </span>
        <div>
          <div style="font-weight:800;font-size:13.5px">Robo — Asisten Toko Aja</div>
          <div style="font-size:10.5px;color:#d1fae5">● Promo, Rating &amp; Lacak Paket</div>
        </div>
      </div>
      <button class="close-btn" style="background:rgba(255,255,255,.2);color:#fff" onclick="toggleChat()">&times;</button>
    </div>
    <div id="chatMsgs" class="chat-msgs"></div>
    <div class="chat-quick">
      <button onclick="quickChat('Pesanan terakhir')">📦 Pesananku</button>
      <button onclick="quickChat('Kupon')">🎟️ Kupon</button>
      <button onclick="quickChat('Rating tertinggi')">★ Top Rating</button>
      <button onclick="quickChat('Di bawah 200rb')">💸 &lt;200rb</button>
      <button onclick="quickChat('Termurah')">💰 Termurah</button>
      <button onclick="quickChat('Ready')">✅ Ready</button>
    </div>
    <form onsubmit="sendChat(event)" class="chat-form">
      <input id="chatIn" class="input" placeholder="Tanya / ketik INV-..." style="border-radius:999px;padding:7px 12px" />
      <button type="submit" class="btn btn-pri btn-sm" style="border-radius:999px">Kirim</button>
    </form>
  </div>
  <button type="button" id="robotFab" onclick="toggleChat()" title="Tanya Asisten Robot" aria-label="Buka Chat Robot" style="width:62px;height:62px;border-radius:50%;background:linear-gradient(135deg,#0f172a,#059669);border:2.5px solid #38bdf8;box-shadow:0 10px 26px rgba(15,23,42,.38);display:flex;align-items:center;justify-content:center;cursor:pointer;margin-left:auto;transition:transform .2s ease">
    <svg viewBox="0 0 64 64" width="38" height="38" fill="none" xmlns="http://www.w3.org/2000/svg">
      <line x1="32" y1="6" x2="32" y2="14" stroke="#38bdf8" stroke-width="3.5" stroke-linecap="round"/>
      <circle cx="32" cy="5" r="4" fill="#38bdf8"/>
      <rect x="12" y="14" width="40" height="34" rx="10" fill="#1e293b" stroke="#38bdf8" stroke-width="3.5"/>
      <circle cx="24" cy="28" r="4.5" fill="#38bdf8"/>
      <circle cx="40" cy="28" r="4.5" fill="#38bdf8"/>
      <rect x="22" y="38" width="20" height="4" rx="2" fill="#e2e8f0"/>
      <rect x="6" y="25" width="6" height="12" rx="3" fill="#38bdf8"/>
      <rect x="52" y="25" width="6" height="12" rx="3" fill="#38bdf8"/>
    </svg>
  </button>
</div>

<script>
  window.TOKOKU_CONFIG = {
    wa: '<?= WHATSAPP_TOKO ?>',
    gudang: [<?= GUDANG_LAT ?>, <?= GUDANG_LNG ?>]
  };
</script>
<script src="assets/app.js"></script>
</body>
</html>