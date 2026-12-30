<?php
require_once __DIR__ . '/config.php';

$api = (string)($_GET['api'] ?? '');
if ($api === '') respondJson(['ok' => false, 'message' => 'Endpoint tidak ditentukan.'], 400);

$roApis = [
    'get_products','get_product_detail','get_flash_sale','get_last_order','get_public_coupons',
    'check_coupon','get_reviews','track_order','get_orders','get_admin_dashboard',
    'get_coupons_admin','get_users','get_user_detail','get_all_reviews',
    'export_orders','export_users','get_notifications'
];
if (in_array($api, $roApis, true)) session_write_close();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$postOnly = [
    'register','login','logout','update_profile','change_password','sync_cart','toggle_wishlist',
    'save_product','delete_product','delete_product_image','add_review','helpful_review',
    'delete_review','create_order','upload_payment_proof','cancel_order_user','confirm_received',
    'update_order_status','update_payment_status','save_coupon','delete_coupon','save_flash_sale',
    'update_user_admin','reset_user_password','mark_notifications_read'
];
if (in_array($api, $postOnly, true)) {
    if ($method !== 'POST') respondJson(['ok' => false, 'message' => 'Method tidak diizinkan.'], 405);
    verifyCsrf();
}

try {
    if ($api === 'me') {
        $u = currentUser();
        if ($u) {
            $st = $conn->prepare("SELECT id, nama, email, role, no_hp, alamat, is_active FROM users WHERE id = ? LIMIT 1");
            $st->bind_param('i', $u['id']);
            $st->execute();
            $fresh = $st->get_result()->fetch_assoc();
            if (!$fresh || (int)$fresh['is_active'] !== 1) {
                $_SESSION = [];
                respondJson(['ok' => true, 'user' => null, 'cart' => [], 'wishlist' => []]);
            }
            $u = [
                'id' => (int)$fresh['id'], 'nama' => $fresh['nama'], 'email' => $fresh['email'],
                'role' => $fresh['role'], 'no_hp' => $fresh['no_hp'] ?? '', 'alamat' => $fresh['alamat'] ?? '',
            ];
            $_SESSION['user'] = $u;
            $synced = fetchUserCartAndWishlist($conn, $u['id']);
            respondJson(['ok' => true, 'user' => $u, 'cart' => $synced['cart'], 'wishlist' => $synced['wishlist']]);
        }
        respondJson(['ok' => true, 'user' => null, 'cart' => [], 'wishlist' => []]);
    }

    if ($api === 'get_flash_sale') {
        $res = $conn->query("SELECT `value` FROM settings WHERE `key` = 'flash_sale_end' LIMIT 1");
        $end = $res && ($row = $res->fetch_assoc()) ? $row['value'] : date('Y-m-d H:i:s', strtotime('+3 hours'));
        respondJson(['ok' => true, 'flash_sale_end' => $end]);
    }

    if ($api === 'save_flash_sale') {
        requireAdmin();
        $end = trim(readJsonBody()['flash_sale_end'] ?? '');
        if ($end === '' || !strtotime($end)) respondJson(['ok' => false, 'message' => 'Format tanggal/waktu tidak valid.'], 400);
        $formatted = date('Y-m-d H:i:s', strtotime($end));
        $st = $conn->prepare("INSERT INTO settings (`key`, `value`) VALUES ('flash_sale_end', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
        $st->bind_param('s', $formatted);
        $st->execute();
        respondJson(['ok' => true, 'flash_sale_end' => $formatted]);
    }

    if ($api === 'get_product_detail') {
        $pid = (int)($_GET['id'] ?? 0);
        $st = $conn->prepare("SELECT id, image_url FROM product_images WHERE product_id = ? ORDER BY id ASC");
        $st->bind_param('i', $pid); $st->execute();
        $gallery = $st->get_result()->fetch_all(MYSQLI_ASSOC);

        $sp = $conn->prepare("SELECT kategori FROM products WHERE id = ? LIMIT 1");
        $sp->bind_param('i', $pid); $sp->execute();
        $pr = $sp->get_result()->fetch_assoc();
        $related = [];
        if ($pr) {
            $kat = $pr['kategori'];
            $sr = $conn->prepare("SELECT id, nama, harga, gambar, stok, terjual FROM products WHERE kategori = ? AND id != ? ORDER BY terjual DESC LIMIT 4");
            $sr->bind_param('si', $kat, $pid); $sr->execute();
            $related = $sr->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        respondJson(['ok' => true, 'gallery' => $gallery, 'related' => $related]);
    }

    if ($api === 'delete_product_image') {
        requireAdmin();
        $imgId = (int)(readJsonBody()['id'] ?? 0);
        $st = $conn->prepare("DELETE FROM product_images WHERE id = ?");
        $st->bind_param('i', $imgId); $st->execute();
        respondJson(['ok' => true]);
    }

    if ($api === 'get_last_order') {
        $me = currentUser();
        if (!$me) respondJson(['ok' => false, 'message' => 'Login dulu untuk cek status pesanan terakhir.'], 401);
        $st = $conn->prepare("SELECT invoice, status, payment_status, total_harga, created_at FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 1");
        $st->bind_param('i', $me['id']); $st->execute();
        $o = $st->get_result()->fetch_assoc();
        if (!$o) respondJson(['ok' => false, 'message' => 'Kamu belum memiliki pesanan.'], 404);
        $o['tanggal'] = fmtDate($o['created_at'], true);
        respondJson(['ok' => true, 'data' => $o]);
    }

    if ($api === 'get_notifications') {
        $me = currentUser();
        if (!$me) respondJson(['ok' => true, 'data' => [], 'unread' => 0]);
        $st = $conn->prepare("SELECT id, title, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 20");
        $st->bind_param('i', $me['id']); $st->execute();
        $res = $st->get_result();
        $rows = []; $unread = 0;
        while ($r = $res->fetch_assoc()) {
            if ((int)$r['is_read'] === 0) $unread++;
            $rows[] = ['id'=>(int)$r['id'],'title'=>$r['title'],'message'=>$r['message'],'is_read'=>(int)$r['is_read'],'tanggal'=>fmtDate($r['created_at'], true)];
        }
        respondJson(['ok' => true, 'data' => $rows, 'unread' => $unread]);
    }

    if ($api === 'mark_notifications_read') {
        $me = requireLogin();
        $st = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $st->bind_param('i', $me['id']); $st->execute();
        respondJson(['ok' => true]);
    }

    if ($api === 'register') {
        $in = readJsonBody();
        $nama = trim($in['nama'] ?? ''); $email = strtolower(trim($in['email'] ?? '')); $pass = (string)($in['password'] ?? '');
        if ($nama === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 5) respondJson(['ok'=>false,'message'=>'Nama, email valid, dan password min. 5 karakter wajib diisi.'], 400);
        $chk = $conn->prepare("SELECT id FROM users WHERE email = ?"); $chk->bind_param('s', $email); $chk->execute();
        if ($chk->get_result()->fetch_assoc()) respondJson(['ok'=>false,'message'=>'Email sudah terdaftar.'], 409);
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $st = $conn->prepare("INSERT INTO users (nama, email, password, role, no_hp, alamat, is_active) VALUES (?, ?, ?, 'user', '', '', 1)");
        $st->bind_param('sss', $nama, $email, $hash); $st->execute();
        $u = ['id'=>(int)$conn->insert_id,'nama'=>$nama,'email'=>$email,'role'=>'user','no_hp'=>'','alamat'=>''];
        $_SESSION['user'] = $u;
        respondJson(['ok' => true, 'user' => $u]);
    }

    if ($api === 'login') {
        $in = readJsonBody();
        $email = strtolower(trim($in['email'] ?? '')); $pass = (string)($in['password'] ?? ''); $wantRole = trim($in['role'] ?? '');
        $st = $conn->prepare("SELECT id, nama, email, password, role, no_hp, alamat, is_active FROM users WHERE email = ?");
        $st->bind_param('s', $email); $st->execute(); $row = $st->get_result()->fetch_assoc();
        if (!$row || !password_verify($pass, $row['password'])) respondJson(['ok'=>false,'message'=>'Email atau password salah.'], 401);
        if ((int)$row['is_active'] !== 1) respondJson(['ok'=>false,'message'=>'Akun kamu dinonaktifkan oleh admin.'], 403);
        if ($wantRole === 'admin' && $row['role'] !== 'admin') respondJson(['ok'=>false,'message'=>'Akun ini bukan akun Admin.'], 403);
        session_regenerate_id(true);
        $u = ['id'=>(int)$row['id'],'nama'=>$row['nama'],'email'=>$row['email'],'role'=>$row['role'],'no_hp'=>$row['no_hp']??'','alamat'=>$row['alamat']??''];
        $_SESSION['user'] = $u;
        $synced = fetchUserCartAndWishlist($conn, $u['id']);
        respondJson(['ok'=>true,'user'=>$u,'cart'=>$synced['cart'],'wishlist'=>$synced['wishlist']]);
    }

    if ($api === 'logout') { $_SESSION['user'] = null; unset($_SESSION['user']); session_regenerate_id(true); respondJson(['ok'=>true]); }

    if ($api === 'update_profile') {
        $me = requireLogin(); $in = readJsonBody();
        $nama = trim($in['nama'] ?? ''); $hp = trim($in['no_hp'] ?? ''); $alamat = trim($in['alamat'] ?? '');
        if ($nama === '') respondJson(['ok'=>false,'message'=>'Nama tidak boleh kosong.'], 400);
        $st = $conn->prepare("UPDATE users SET nama = ?, no_hp = ?, alamat = ? WHERE id = ?");
        $st->bind_param('sssi', $nama, $hp, $alamat, $me['id']); $st->execute();
        $me['nama'] = $nama; $me['no_hp'] = $hp; $me['alamat'] = $alamat; $_SESSION['user'] = $me;
        respondJson(['ok'=>true,'user'=>$me]);
    }

    if ($api === 'change_password') {
        $me = requireLogin(); $in = readJsonBody();
        $oldPass = (string)($in['old_password'] ?? ''); $newPass = (string)($in['new_password'] ?? '');
        if (strlen($newPass) < 5) respondJson(['ok'=>false,'message'=>'Password baru min. 5 karakter.'], 400);
        $st = $conn->prepare("SELECT password FROM users WHERE id = ?"); $st->bind_param('i', $me['id']); $st->execute();
        $row = $st->get_result()->fetch_assoc();
        if (!$row || !password_verify($oldPass, $row['password'])) respondJson(['ok'=>false,'message'=>'Password lama tidak sesuai.'], 400);
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $up = $conn->prepare("UPDATE users SET password = ? WHERE id = ?"); $up->bind_param('si', $hash, $me['id']); $up->execute();
        respondJson(['ok'=>true]);
    }

    if ($api === 'get_products') {
        $statsMap = [];
        $sr = $conn->query("SELECT product_id, ROUND(AVG(rating),1) avg_r, COUNT(*) cnt FROM reviews GROUP BY product_id");
        while ($s = $sr->fetch_assoc()) $statsMap[(int)$s['product_id']] = ['avg'=>(float)$s['avg_r'],'cnt'=>(int)$s['cnt']];
        $res = $conn->query("SELECT * FROM products ORDER BY terjual DESC, id DESC");
        $rows = [];
        while ($r = $res->fetch_assoc()) {
            $pid = (int)$r['id']; $st = $statsMap[$pid] ?? ['avg'=>5.0,'cnt'=>0];
            $rows[] = ['id'=>$pid,'nama'=>$r['nama'],'kategori'=>normalizeCategory($r['kategori']),'harga'=>(int)$r['harga'],'stok'=>(int)$r['stok'],'terjual'=>(int)$r['terjual'],'gambar'=>$r['gambar'],'deskripsi'=>$r['deskripsi']??'','varian'=>$r['varian']??'','rating'=>$st['avg'],'review_count'=>$st['cnt']];
        }
        respondJson(['ok'=>true,'data'=>$rows]);
    }

    if ($api === 'get_public_coupons') {
        $today = date('Y-m-d');
        $res = $conn->query("SELECT code, type, value, max_disc, min_spend, quota, used, expires_at FROM coupons WHERE is_active = 1 AND (expires_at IS NULL OR expires_at >= '{$today}') AND (quota = 0 OR used < quota) ORDER BY id ASC");
        $rows = [];
        while ($c = $res->fetch_assoc()) {
            $c['value']=(int)$c['value']; $c['max_disc']=(int)$c['max_disc']; $c['min_spend']=(int)$c['min_spend']; $c['quota']=(int)$c['quota']; $c['used']=(int)$c['used'];
            $rows[] = $c;
        }
        respondJson(['ok'=>true,'data'=>$rows]);
    }

    if ($api === 'check_coupon') {
        $code = strtoupper(trim($_GET['code'] ?? '')); $sub = max(0, (int)($_GET['subtotal'] ?? 0)); $ongkir = max(0, (int)($_GET['ongkir'] ?? 0));
        $st = $conn->prepare("SELECT * FROM coupons WHERE UPPER(code) = ? LIMIT 1"); $st->bind_param('s', $code); $st->execute();
        $c = $st->get_result()->fetch_assoc();
        if (!$c) respondJson(['ok'=>false,'message'=>'Kode kupon tidak ditemukan.','disc'=>0]);
        $ev = evaluateCoupon($c, $sub, $ongkir);
        respondJson(['ok'=>$ev['ok'],'code'=>$c['code'],'disc'=>$ev['disc'],'message'=>$ev['msg']]);
    }

    if ($api === 'sync_cart') {
        $me = requireLogin(); $items = is_array(readJsonBody()['items'] ?? null) ? readJsonBody()['items'] : [];
        $conn->begin_transaction();
        $del = $conn->prepare("DELETE FROM cart_items WHERE user_id = ?"); $del->bind_param('i', $me['id']); $del->execute();
        $ins = $conn->prepare("INSERT INTO cart_items (user_id, product_id, varian, qty) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE qty = VALUES(qty)");
        foreach ($items as $it) {
            $pid = (int)($it['id'] ?? 0); $qty = max(1, (int)($it['qty'] ?? 1)); $var = mb_substr(trim((string)($it['varian'] ?? '')), 0, 100);
            if ($pid <= 0) continue; $ins->bind_param('iisi', $me['id'], $pid, $var, $qty); $ins->execute();
        }
        $conn->commit(); respondJson(['ok'=>true]);
    }

    if ($api === 'toggle_wishlist') {
        $me = requireLogin(); $pid = (int)(readJsonBody()['product_id'] ?? 0);
        if ($pid <= 0) respondJson(['ok'=>false,'message'=>'Produk tidak valid.'], 400);
        $ck = $conn->prepare("SELECT 1 FROM wishlist_items WHERE user_id = ? AND product_id = ?"); $ck->bind_param('ii', $me['id'], $pid); $ck->execute();
        if ($ck->get_result()->fetch_assoc()) {
            $dl = $conn->prepare("DELETE FROM wishlist_items WHERE user_id = ? AND product_id = ?"); $dl->bind_param('ii', $me['id'], $pid); $dl->execute(); $liked = false;
        } else {
            $inW = $conn->prepare("INSERT IGNORE INTO wishlist_items (user_id, product_id) VALUES (?, ?)"); $inW->bind_param('ii', $me['id'], $pid); $inW->execute(); $liked = true;
        }
        respondJson(['ok'=>true,'liked'=>$liked]);
    }

    if ($api === 'save_product') {
        requireAdmin();
        $id = (int)($_POST['id'] ?? 0); $nama = trim($_POST['nama'] ?? ''); $kat = normalizeCategory($_POST['kategori'] ?? '');
        $harga = (int)($_POST['harga'] ?? 0); $stok = max(0, (int)($_POST['stok'] ?? 0)); $desk = trim($_POST['deskripsi'] ?? '');
        $var = trim($_POST['varian'] ?? ''); $gbr = trim($_POST['gambar'] ?? '');
        if ($nama === '' || $kat === '' || $harga <= 0) respondJson(['ok'=>false,'message'=>'Nama, kategori, dan harga valid wajib diisi.'], 400);
        if (isset($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) $gbr = handleImageUpload($_FILES['foto'], 'prod');
        if ($id > 0) {
            if ($gbr === '') { $cur = $conn->prepare("SELECT gambar FROM products WHERE id = ?"); $cur->bind_param('i', $id); $cur->execute(); $gbr = $cur->get_result()->fetch_assoc()['gambar'] ?? ''; }
            $st = $conn->prepare("UPDATE products SET nama=?, kategori=?, harga=?, stok=?, gambar=?, deskripsi=?, varian=? WHERE id=?");
            $st->bind_param('ssiisssi', $nama, $kat, $harga, $stok, $gbr, $desk, $var, $id); $st->execute();
            $savedId = $id;
        } else {
            if ($gbr === '') $gbr = 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=600&q=80';
            $st = $conn->prepare("INSERT INTO products (nama, kategori, harga, stok, terjual, gambar, deskripsi, varian) VALUES (?, ?, ?, ?, 0, ?, ?, ?)");
            $st->bind_param('ssiisss', $nama, $kat, $harga, $stok, $gbr, $desk, $var); $st->execute();
            $savedId = (int)$conn->insert_id;
        }
        if (!empty($_FILES['galeri']['name'][0])) {
            $insImg = $conn->prepare("INSERT INTO product_images (product_id, image_url) VALUES (?, ?)");
            foreach ($_FILES['galeri']['name'] as $idx => $name) {
                if (($_FILES['galeri']['error'][$idx] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $single = ['name'=>$name,'type'=>$_FILES['galeri']['type'][$idx],'tmp_name'=>$_FILES['galeri']['tmp_name'][$idx],'error'=>$_FILES['galeri']['error'][$idx],'size'=>$_FILES['galeri']['size'][$idx]];
                $url = handleImageUpload($single, 'gal');
                if ($url !== '') { $insImg->bind_param('is', $savedId, $url); $insImg->execute(); }
            }
        }
        respondJson(['ok'=>true,'id'=>$savedId]);
    }

    if ($api === 'delete_product') {
        requireAdmin(); $id = (int)(readJsonBody()['id'] ?? 0);
        foreach (['cart_items','wishlist_items','reviews','product_images'] as $tbl) { $d = $conn->prepare("DELETE FROM `{$tbl}` WHERE product_id = ?"); $d->bind_param('i', $id); $d->execute(); }
        $dp = $conn->prepare("DELETE FROM products WHERE id = ?"); $dp->bind_param('i', $id); $dp->execute();
        respondJson(['ok'=>true]);
    }

    if ($api === 'get_reviews') {
        $pid = (int)($_GET['produk_id'] ?? 0);
        $st = $conn->prepare("SELECT * FROM reviews WHERE product_id = ? ORDER BY id DESC"); $st->bind_param('i', $pid); $st->execute();
        $rows = []; $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $t = json_decode($r['tags'] ?: '[]', true);
            $rows[] = ['id'=>(int)$r['id'],'product_id'=>(int)$r['product_id'],'nama'=>$r['nama'],'rating'=>(int)$r['rating'],'tags'=>is_array($t)?$t:[],'komentar'=>$r['komentar'],'foto_url'=>$r['foto_url']??'','verified'=>(bool)$r['verified'],'helpful'=>(int)$r['helpful'],'tanggal'=>fmtDate($r['created_at'])];
        }
        respondJson(['ok'=>true,'data'=>$rows]);
    }

    if ($api === 'add_review') {
        $pid = (int)($_POST['produk_id'] ?? 0); $me = currentUser(); $uid = $me ? (int)$me['id'] : null;
        $nama = trim($_POST['nama'] ?? ($me['nama'] ?? 'Pembeli')); $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $td = json_decode($_POST['tags'] ?? '[]', true); $tagsJson = json_encode(is_array($td) ? array_values(array_map('strval', $td)) : [], JSON_UNESCAPED_UNICODE);
        $kom = trim($_POST['komentar'] ?? ''); if ($pid <= 0 || $kom === '') respondJson(['ok'=>false,'message'=>'Komentar wajib diisi.'], 400);
        $ver = 0;
        if ($uid !== null) {
            $ck = $conn->prepare("SELECT oi.id FROM order_items oi INNER JOIN orders o ON o.id = oi.order_id WHERE o.user_id = ? AND oi.product_id = ? AND o.status != 'Dibatalkan' LIMIT 1");
            $ck->bind_param('ii', $uid, $pid); $ck->execute(); if ($ck->get_result()->fetch_assoc()) $ver = 1;
        }
        $fotoUrl = isset($_FILES['foto']) ? handleImageUpload($_FILES['foto'], 'rev') : '';
        $st = $conn->prepare("INSERT INTO reviews (product_id, user_id, nama, rating, tags, komentar, foto_url, verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $st->bind_param('iisisssi', $pid, $uid, $nama, $rating, $tagsJson, $kom, $fotoUrl, $ver); $st->execute();
        respondJson(['ok'=>true,'id'=>(int)$conn->insert_id]);
    }

    if ($api === 'helpful_review') {
        $rid = (int)(readJsonBody()['id'] ?? 0); $me = currentUser(); $ukey = $me ? 'u:' . $me['id'] : 's:' . session_id();
        $ins = $conn->prepare("INSERT IGNORE INTO review_helpful (review_id, user_key) VALUES (?, ?)"); $ins->bind_param('is', $rid, $ukey); $ins->execute();
        if ($ins->affected_rows > 0) { $up = $conn->prepare("UPDATE reviews SET helpful = helpful + 1 WHERE id = ?"); $up->bind_param('i', $rid); $up->execute(); }
        else respondJson(['ok'=>false,'message'=>'Kamu sudah menyukai ulasan ini.'], 409);
        $sel = $conn->prepare("SELECT helpful FROM reviews WHERE id = ?"); $sel->bind_param('i', $rid); $sel->execute();
        respondJson(['ok'=>true,'helpful'=>(int)($sel->get_result()->fetch_assoc()['helpful'] ?? 0)]);
    }

    if ($api === 'create_order') {
        $me = requireLogin(); $in = readJsonBody();
        $hp = trim($in['no_hp'] ?? ''); $alamat = trim($in['alamat'] ?? '');
        $kurir = array_key_exists($in['kurir'] ?? '', COURIERS) ? $in['kurir'] : 'JNE Reguler'; $ongkir = COURIERS[$kurir];
        $metode = in_array($in['metode_bayar'] ?? '', PAYMENTS, true) ? $in['metode_bayar'] : 'QRIS';
        $catatan = trim($in['catatan'] ?? ''); $prot = !empty($in['proteksi']) ? 5000 : 0; $promoCode = strtoupper(trim($in['promo_code'] ?? ''));
        $itemsIn = $in['items'] ?? [];
        if ($hp === '' || $alamat === '' || !is_array($itemsIn) || empty($itemsIn)) respondJson(['ok'=>false,'message'=>'Nomor HP, alamat, dan keranjang wajib diisi.'], 400);
        $dLat = (isset($in['dest_lat']) && is_numeric($in['dest_lat'])) ? (float)$in['dest_lat'] : null;
        $dLng = (isset($in['dest_lng']) && is_numeric($in['dest_lng'])) ? (float)$in['dest_lng'] : null;

        $conn->begin_transaction();
        try {
            $subtotal = 0; $verified = [];
            $sp = $conn->prepare("SELECT id, nama, harga, stok, gambar FROM products WHERE id = ? FOR UPDATE");
            foreach ($itemsIn as $it) {
                $pid = (int)($it['id'] ?? 0); $qty = (int)($it['qty'] ?? 0); $var = mb_substr(trim((string)($it['varian'] ?? '')), 0, 100);
                if ($pid <= 0 || $qty <= 0) continue;
                $sp->bind_param('i', $pid); $sp->execute(); $p = $sp->get_result()->fetch_assoc();
                if (!$p) throw new RuntimeException('Ada produk yang tidak tersedia.');
                if ((int)$p['stok'] < $qty) throw new RuntimeException("Stok {$p['nama']} tersisa {$p['stok']}.");
                $subtotal += (int)$p['harga'] * $qty;
                $verified[] = ['product_id'=>(int)$p['id'],'nama'=>$p['nama'],'gambar'=>$p['gambar'],'varian'=>$var,'qty'=>$qty,'harga_satuan'=>(int)$p['harga']];
            }
            if (empty($verified)) throw new RuntimeException('Keranjang tidak valid.');
            $promoDisc = 0; $appliedCoupon = '';
            if ($promoCode !== '') {
                $sc = $conn->prepare("SELECT * FROM coupons WHERE UPPER(code) = ? FOR UPDATE"); $sc->bind_param('s', $promoCode); $sc->execute();
                $cRow = $sc->get_result()->fetch_assoc(); if (!$cRow) throw new RuntimeException('Kode kupon tidak ditemukan.');
                $ev = evaluateCoupon($cRow, $subtotal, $ongkir); if (!$ev['ok']) throw new RuntimeException($ev['msg']);
                $promoDisc = $ev['disc']; $appliedCoupon = $cRow['code'];
                $uc = $conn->prepare("UPDATE coupons SET used = used + 1 WHERE id = ?"); $cid = (int)$cRow['id']; $uc->bind_param('i', $cid); $uc->execute();
            }
            $diskon = calcAutoDiscount($subtotal) + $promoDisc;
            $total = max(0, $subtotal + $ongkir + $prot - $diskon);
            $inv = 'INV-' . date('Ymd') . '-' . random_int(1000, 9999); $uid = (int)$me['id'];

            $io = $conn->prepare("INSERT INTO orders (user_id, invoice, no_hp, alamat, kurir, ongkir, diskon, proteksi, total_harga, metode_bayar, catatan, status, payment_status, coupon_code, dest_lat, dest_lng) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Diproses', 'Menunggu Bayar', ?, ?, ?)");
            $io->bind_param('issssiiiisssdd', $uid, $inv, $hp, $alamat, $kurir, $ongkir, $diskon, $prot, $total, $metode, $catatan, $appliedCoupon, $dLat, $dLng);
            $io->execute(); $oid = (int)$conn->insert_id;

            $ii = $conn->prepare("INSERT INTO order_items (order_id, product_id, nama, gambar, varian, qty, harga_satuan) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $up = $conn->prepare("UPDATE products SET stok = stok - ?, terjual = terjual + ? WHERE id = ?");
            foreach ($verified as $vi) {
                $ii->bind_param('iisssii', $oid, $vi['product_id'], $vi['nama'], $vi['gambar'], $vi['varian'], $vi['qty'], $vi['harga_satuan']); $ii->execute();
                $up->bind_param('iii', $vi['qty'], $vi['qty'], $vi['product_id']); $up->execute();
            }
            $dc = $conn->prepare("DELETE FROM cart_items WHERE user_id = ?"); $dc->bind_param('i', $uid); $dc->execute();
            addNotification($conn, $uid, "Pesanan Dibuat: {$inv}", "Total tagihan Rp" . number_format($total, 0, ',', '.') . " via {$metode}.");
            $conn->commit();
            respondJson(['ok'=>true,'order_id'=>$oid,'invoice'=>$inv,'metode_bayar'=>$metode,'diskon'=>$diskon,'total'=>$total]);
        } catch (Throwable $ex) { $conn->rollback(); respondJson(['ok'=>false,'message'=>$ex->getMessage()], 400); }
    }

    if ($api === 'upload_payment_proof') {
        $me = requireLogin(); $oid = (int)($_POST['order_id'] ?? 0);
        $st = $conn->prepare("SELECT id, user_id, invoice FROM orders WHERE id = ?"); $st->bind_param('i', $oid); $st->execute();
        $o = $st->get_result()->fetch_assoc();
        if (!$o || ((int)$o['user_id'] !== (int)$me['id'] && $me['role'] !== 'admin')) respondJson(['ok'=>false,'message'=>'Pesanan tidak ditemukan.'], 404);
        $file = handleImageUpload($_FILES['bukti'] ?? [], 'bukti'); if ($file === '') respondJson(['ok'=>false,'message'=>'Pilih file bukti transfer dulu.'], 400);
        $up = $conn->prepare("UPDATE orders SET bukti_bayar = ?, payment_status = 'Menunggu Verifikasi' WHERE id = ?"); $up->bind_param('si', $file, $oid); $up->execute();
        addNotification($conn, (int)$o['user_id'], "Bukti Bayar Diterima", "Bukti transfer untuk {$o['invoice']} sedang diverifikasi admin.");
        respondJson(['ok'=>true,'bukti_bayar'=>$file]);
    }

    if ($api === 'cancel_order_user') {
        $me = requireLogin(); $oid = (int)(readJsonBody()['id'] ?? 0);
        $conn->begin_transaction();
        try {
            $st = $conn->prepare("SELECT id, user_id, invoice, status, coupon_code FROM orders WHERE id = ? FOR UPDATE"); $st->bind_param('i', $oid); $st->execute();
            $o = $st->get_result()->fetch_assoc();
            if (!$o || (int)$o['user_id'] !== (int)$me['id']) throw new RuntimeException('Pesanan tidak ditemukan.');
            if ($o['status'] !== 'Diproses') throw new RuntimeException('Hanya pesanan Diproses yang bisa dibatalkan.');
            restoreOrderInventory($conn, $oid, (string)($o['coupon_code'] ?? ''));
            $up = $conn->prepare("UPDATE orders SET status = 'Dibatalkan' WHERE id = ?"); $up->bind_param('i', $oid); $up->execute();
            addNotification($conn, (int)$me['id'], "Pesanan Dibatalkan", "Pesanan {$o['invoice']} dibatalkan & stok dikembalikan.");
            $conn->commit(); respondJson(['ok'=>true]);
        } catch (Throwable $ex) { $conn->rollback(); respondJson(['ok'=>false,'message'=>$ex->getMessage()], 400); }
    }

    if ($api === 'confirm_received') {
        $me = requireLogin(); $oid = (int)(readJsonBody()['id'] ?? 0);
        $st = $conn->prepare("UPDATE orders SET status = 'Selesai', payment_status = 'Lunas' WHERE id = ? AND user_id = ? AND status = 'Dikirim'");
        $st->bind_param('ii', $oid, $me['id']); $st->execute();
        if ($st->affected_rows === 0) respondJson(['ok'=>false,'message'=>'Pesanan belum dikirim atau tidak valid.'], 400);
        addNotification($conn, (int)$me['id'], "Pesanan Selesai", "Terima kasih sudah berbelanja di Tokoku!");
        respondJson(['ok'=>true]);
    }

    if ($api === 'track_order') {
        $inv = strtoupper(trim($_GET['invoice'] ?? ''));
        $st = $conn->prepare("SELECT o.*, u.nama AS nama_user FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE UPPER(o.invoice) = ? LIMIT 1");
        $st->bind_param('s', $inv); $st->execute(); $row = $st->get_result()->fetch_assoc();
        if (!$row) respondJson(['ok'=>false,'message'=>"Invoice {$inv} tidak ditemukan."], 404);
        respondJson(['ok'=>true,'data'=>attachOrderItems($conn, [$row])[0]]);
    }

    if ($api === 'get_orders') {
        $me = requireLogin(); $mine = isset($_GET['mine']) && $_GET['mine'] === '1';
        if ($me['role'] === 'admin' && !$mine) $rows = $conn->query("SELECT o.*, u.nama AS nama_user FROM orders o LEFT JOIN users u ON u.id = o.user_id ORDER BY o.id DESC")->fetch_all(MYSQLI_ASSOC);
        else { $st = $conn->prepare("SELECT o.*, u.nama AS nama_user FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.user_id = ? ORDER BY o.id DESC"); $st->bind_param('i', $me['id']); $st->execute(); $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC); }
        respondJson(['ok'=>true,'data'=>attachOrderItems($conn, $rows)]);
    }

    if ($api === 'update_order_status') {
        requireAdmin(); $in = readJsonBody(); $oid = (int)($in['id'] ?? 0); $newSt = trim($in['status'] ?? '');
        if ($oid <= 0 || !in_array($newSt, ['Diproses','Dikirim','Selesai','Dibatalkan'], true)) respondJson(['ok'=>false,'message'=>'Status tidak valid.'], 400);
        $conn->begin_transaction();
        try {
            $st = $conn->prepare("SELECT id, user_id, invoice, status, coupon_code FROM orders WHERE id = ? FOR UPDATE"); $st->bind_param('i', $oid); $st->execute();
            $o = $st->get_result()->fetch_assoc(); if (!$o) throw new RuntimeException('Pesanan tidak ditemukan.');
            if ($o['status'] !== 'Dibatalkan' && $newSt === 'Dibatalkan') restoreOrderInventory($conn, $oid, (string)($o['coupon_code'] ?? ''));
            elseif ($o['status'] === 'Dibatalkan' && $newSt !== 'Dibatalkan') deductOrderInventory($conn, $oid, (string)($o['coupon_code'] ?? ''));
            $up = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?"); $up->bind_param('si', $newSt, $oid); $up->execute();
            addNotification($conn, (int)$o['user_id'], "Status Pesanan Diperbarui", "Pesanan {$o['invoice']} kini berstatus: {$newSt}.");
            $conn->commit(); respondJson(['ok'=>true]);
        } catch (Throwable $ex) { $conn->rollback(); respondJson(['ok'=>false,'message'=>$ex->getMessage()], 400); }
    }

    if ($api === 'update_payment_status') {
        requireAdmin(); $in = readJsonBody(); $oid = (int)($in['id'] ?? 0); $ps = trim($in['payment_status'] ?? '');
        if ($oid <= 0 || !in_array($ps, ['Menunggu Bayar','Menunggu Verifikasi','Lunas','Ditolak'], true)) respondJson(['ok'=>false,'message'=>'Status bayar tidak valid.'], 400);
        $st = $conn->prepare("SELECT user_id, invoice FROM orders WHERE id = ?"); $st->bind_param('i', $oid); $st->execute(); $o = $st->get_result()->fetch_assoc();
        $up = $conn->prepare("UPDATE orders SET payment_status = ? WHERE id = ?"); $up->bind_param('si', $ps, $oid); $up->execute();
        if ($o) addNotification($conn, (int)$o['user_id'], "Pembayaran {$ps}", "Status pembayaran {$o['invoice']} diubah menjadi {$ps}.");
        respondJson(['ok'=>true]);
    }

    if ($api === 'get_admin_dashboard') {
        requireAdmin(); $days = [];
        for ($i = 6; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-{$i} days")); $days[$d] = ['date'=>$d,'label'=>date('d/m', strtotime($d)),'omzet'=>0,'cnt'=>0]; }
        $res = $conn->query("SELECT DATE(created_at) d, SUM(total_harga) omzet, COUNT(*) cnt FROM orders WHERE status != 'Dibatalkan' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at)");
        while ($r = $res->fetch_assoc()) if (isset($days[$r['d']])) { $days[$r['d']]['omzet']=(int)$r['omzet']; $days[$r['d']]['cnt']=(int)$r['cnt']; }
        $lowStock = $conn->query("SELECT id, nama, stok, kategori FROM products WHERE stok <= 5 ORDER BY stok ASC")->fetch_all(MYSQLI_ASSOC);
        $topProd = $conn->query("SELECT id, nama, terjual, stok, harga FROM products ORDER BY terjual DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);
        respondJson(['ok'=>true,'chart'=>array_values($days),'low_stock'=>$lowStock,'top_products'=>$topProd]);
    }

    if ($api === 'get_coupons_admin') { requireAdmin(); respondJson(['ok'=>true,'data'=>$conn->query("SELECT * FROM coupons ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC)]); }

    if ($api === 'save_coupon') {
        requireAdmin(); $in = readJsonBody();
        $id=(int)($in['id']??0); $code=strtoupper(preg_replace('/[^A-Z0-9_-]/i','',trim($in['code']??'')));
        $type=in_array($in['type']??'',['percent','fixed','free_ship'],true)?$in['type']:'percent';
        $value=max(0,(int)($in['value']??0)); $max=max(0,(int)($in['max_disc']??0)); $min=max(0,(int)($in['min_spend']??0));
        $quota=max(0,(int)($in['quota']??0)); $exp=trim($in['expires_at']??'')?:null; $act=!empty($in['is_active'])?1:0;
        if ($id > 0) { $st=$conn->prepare("UPDATE coupons SET type=?,value=?,max_disc=?,min_spend=?,quota=?,expires_at=?,is_active=? WHERE id=?"); $st->bind_param('siiiisii',$type,$value,$max,$min,$quota,$exp,$act,$id); }
        else { $st=$conn->prepare("INSERT INTO coupons (code,type,value,max_disc,min_spend,quota,expires_at,is_active) VALUES (?,?,?,?,?,?,?,?)"); $st->bind_param('ssiiiisi',$code,$type,$value,$max,$min,$quota,$exp,$act); }
        $st->execute(); respondJson(['ok'=>true]);
    }

    if ($api === 'delete_coupon') { requireAdmin(); $id=(int)(readJsonBody()['id']??0); $st=$conn->prepare("DELETE FROM coupons WHERE id=?"); $st->bind_param('i',$id); $st->execute(); respondJson(['ok'=>true]); }

    if ($api === 'get_users') {
        requireAdmin();
        $sql = "SELECT u.id, u.nama, u.email, u.role, u.no_hp, u.alamat, u.is_active, u.created_at, COALESCE(os.total_orders,0) total_orders, COALESCE(os.total_belanja,0) total_belanja, COALESCE(rs.total_reviews,0) total_reviews FROM users u LEFT JOIN (SELECT user_id, COUNT(*) total_orders, SUM(CASE WHEN status!='Dibatalkan' THEN total_harga ELSE 0 END) total_belanja FROM orders GROUP BY user_id) os ON os.user_id = u.id LEFT JOIN (SELECT user_id, COUNT(*) total_reviews FROM reviews WHERE user_id IS NOT NULL GROUP BY user_id) rs ON rs.user_id = u.id ORDER BY u.id DESC";
        $rows = []; $res = $conn->query($sql);
        while ($r = $res->fetch_assoc()) { $r['id']=(int)$r['id']; $r['is_active']=(int)$r['is_active']; $r['total_orders']=(int)$r['total_orders']; $r['total_belanja']=(int)$r['total_belanja']; $r['total_reviews']=(int)$r['total_reviews']; $rows[]=$r; }
        respondJson(['ok'=>true,'data'=>$rows]);
    }

    if ($api === 'get_user_detail') {
        requireAdmin(); $uid = (int)($_GET['user_id'] ?? 0);
        $st = $conn->prepare("SELECT id, nama, email, role, no_hp, alamat, is_active, created_at FROM users WHERE id = ?"); $st->bind_param('i', $uid); $st->execute();
        $u = $st->get_result()->fetch_assoc(); if (!$u) respondJson(['ok'=>false,'message'=>'User tidak ditemukan.'], 404);
        $u['tanggal_daftar'] = fmtDate($u['created_at'], true);
        $so = $conn->prepare("SELECT o.*, u.nama nama_user FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.user_id = ? ORDER BY o.id DESC"); $so->bind_param('i', $uid); $so->execute();
        $orders = attachOrderItems($conn, $so->get_result()->fetch_all(MYSQLI_ASSOC));
        $sr = $conn->prepare("SELECT r.id, r.product_id, r.rating, r.komentar, r.created_at, p.nama nama_produk FROM reviews r LEFT JOIN products p ON p.id = r.product_id WHERE r.user_id = ? ORDER BY r.id DESC"); $sr->bind_param('i', $uid); $sr->execute();
        respondJson(['ok'=>true,'user'=>$u,'orders'=>$orders,'reviews'=>$sr->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($api === 'update_user_admin') {
        $me = requireAdmin(); $in = readJsonBody(); $uid = (int)($in['id'] ?? 0); $role = ($in['role'] ?? 'user') === 'admin' ? 'admin' : 'user'; $act = !empty($in['is_active']) ? 1 : 0;
        if ($uid === (int)$me['id'] && ($role !== 'admin' || $act === 0)) respondJson(['ok'=>false,'message'=>'Tidak bisa menonaktifkan akun sendiri.'], 400);
        $up = $conn->prepare("UPDATE users SET role = ?, is_active = ? WHERE id = ?"); $up->bind_param('sii', $role, $act, $uid); $up->execute(); respondJson(['ok'=>true]);
    }

    if ($api === 'reset_user_password') {
        requireAdmin(); $in = readJsonBody(); $uid = (int)($in['id'] ?? 0); $pw = (string)($in['new_password'] ?? '');
        if (strlen($pw) < 5) respondJson(['ok'=>false,'message'=>'Password min. 5 karakter.'], 400);
        $hash = password_hash($pw, PASSWORD_DEFAULT); $up = $conn->prepare("UPDATE users SET password = ? WHERE id = ?"); $up->bind_param('si', $hash, $uid); $up->execute(); respondJson(['ok'=>true]);
    }

    if ($api === 'get_all_reviews') {
        requireAdmin(); $res = $conn->query("SELECT r.id, r.product_id, r.nama, r.rating, r.komentar, r.created_at, p.nama nama_produk FROM reviews r LEFT JOIN products p ON p.id = r.product_id ORDER BY r.id DESC");
        $rows = []; while ($r = $res->fetch_assoc()) { $r['tanggal'] = fmtDate($r['created_at'], true); $rows[] = $r; }
        respondJson(['ok'=>true,'data'=>$rows]);
    }

    if ($api === 'delete_review') {
        requireAdmin(); $rid = (int)(readJsonBody()['id'] ?? 0);
        $d1 = $conn->prepare("DELETE FROM review_helpful WHERE review_id = ?"); $d1->bind_param('i', $rid); $d1->execute();
        $d2 = $conn->prepare("DELETE FROM reviews WHERE id = ?"); $d2->bind_param('i', $rid); $d2->execute();
        respondJson(['ok'=>true]);
    }

    if ($api === 'export_orders') {
        requireAdmin(); header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="laporan_pesanan_' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w'); fputcsv($out, ['Invoice','Tanggal','Pembeli','No HP','Kurir','Metode','Status Bayar','Status Kirim','Kupon','Diskon','Ongkir','Total','Alamat']);
        $res = $conn->query("SELECT o.*, u.nama nama_user FROM orders o LEFT JOIN users u ON u.id = o.user_id ORDER BY o.id DESC");
        while ($o = $res->fetch_assoc()) fputcsv($out, array_map('csvSafe', [$o['invoice'],$o['created_at'],$o['nama_user'],$o['no_hp'],$o['kurir'],$o['metode_bayar'],$o['payment_status'],$o['status'],$o['coupon_code'],$o['diskon'],$o['ongkir'],$o['total_harga'],$o['alamat']]));
        fclose($out); exit;
    }

    if ($api === 'export_users') {
        requireAdmin(); header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="data_user_' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w'); fputcsv($out, ['ID','Nama','Email','Role','Aktif','No HP','Alamat','Tgl Daftar','Total Pesanan','Total Belanja']);
        $res = $conn->query("SELECT u.*, COALESCE(SUM(CASE WHEN o.status!='Dibatalkan' THEN o.total_harga ELSE 0 END), 0) belanja, COUNT(o.id) jml FROM users u LEFT JOIN orders o ON o.user_id = u.id GROUP BY u.id ORDER BY u.id DESC");
        while ($u = $res->fetch_assoc()) fputcsv($out, array_map('csvSafe', [$u['id'],$u['nama'],$u['email'],$u['role'],((int)$u['is_active']?'Ya':'Tidak'),$u['no_hp'],$u['alamat'],$u['created_at'],$u['jml'],$u['belanja']]));
        fclose($out); exit;
    }

    respondJson(['ok'=>false,'message'=>'Endpoint tidak dikenal.'], 404);
} catch (Throwable $e) {
    error_log('Tokoku API error [' . $api . ']: ' . $e->getMessage());
    respondJson(['ok'=>false,'message'=>$e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan server.'], 400);
}