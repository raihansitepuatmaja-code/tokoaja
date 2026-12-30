<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}
$CSRF_TOKEN = $_SESSION['csrf_token'];

require_once __DIR__ . '/koneksi.php';

const WHATSAPP_TOKO = '6281234567890';
const GUDANG_LAT = -0.9471;
const GUDANG_LNG = 100.4172;
const COURIERS = [
    'JNE Reguler' => 15000,
    'SiCepat' => 12000,
    'J&T Express' => 18000,
    'Ambil di Toko' => 0,
];
const PAYMENTS = [
    'QRIS',
    'Transfer Bank BCA',
    'Transfer Bank Mandiri',
    'GoPay / DANA',
    'COD (Bayar di Tempat)',
];

function respondJson(array $payload, int $code = 200): void {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function readJsonBody(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    return is_array($data) ? $data : [];
}

function fmtDate(?string $dt, bool $withTime = false): string {
    if (!$dt) return '-';
    $ts = strtotime($dt);
    return $ts ? date($withTime ? 'd M Y H:i' : 'd M Y', $ts) : '-';
}

function normalizeCategory(string $cat): string {
    $cat = trim(preg_replace('/\s+/', ' ', $cat));
    return mb_convert_case(mb_strtolower($cat, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

function currentUser(): ?array {
    return (isset($_SESSION['user']) && is_array($_SESSION['user'])) ? $_SESSION['user'] : null;
}

function verifyCsrf(): void {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    if (!is_string($sent) || !hash_equals($_SESSION['csrf_token'] ?? '', $sent)) {
        respondJson(['ok' => false, 'message' => 'Sesi keamanan tidak valid. Refresh halaman (Ctrl+F5).'], 403);
    }
}

function requireLogin(): array {
    $u = currentUser();
    if (!$u) respondJson(['ok' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
    return $u;
}

function requireAdmin(): array {
    $u = requireLogin();
    if (($u['role'] ?? '') !== 'admin') respondJson(['ok' => false, 'message' => 'Akses khusus admin.'], 403);
    return $u;
}

function csvSafe($val): string {
    $s = (string)$val;
    return ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true)) ? "'" . $s : $s;
}

function ensureColumn(mysqli $conn, string $table, string $column, string $definition): void {
    $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    if ($res && $res->num_rows === 0) {
        $conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

function handleImageUpload(array $file, string $prefix): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int)($file['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new RuntimeException('Upload gambar gagal atau ukuran melebihi 2MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Format gambar harus JPG, PNG, atau WEBP.');
    }
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Gagal menyimpan file gambar.');
    }
    return 'uploads/' . $name;
}

function bootstrapDb(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role ENUM('user','admin') NOT NULL DEFAULT 'user',
        no_hp VARCHAR(40) NOT NULL DEFAULT '',
        alamat TEXT,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    ensureColumn($conn, 'users', 'no_hp', "VARCHAR(40) NOT NULL DEFAULT ''");
    ensureColumn($conn, 'users', 'alamat', 'TEXT');
    ensureColumn($conn, 'users', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1');

    $conn->query("CREATE TABLE IF NOT EXISTS products (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama VARCHAR(180) NOT NULL,
        kategori VARCHAR(80) NOT NULL,
        harga INT NOT NULL,
        stok INT NOT NULL DEFAULT 0,
        terjual INT NOT NULL DEFAULT 0,
        gambar VARCHAR(500) NOT NULL DEFAULT '',
        deskripsi TEXT,
        varian VARCHAR(255) NOT NULL DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    ensureColumn($conn, 'products', 'varian', "VARCHAR(255) NOT NULL DEFAULT ''");
    $conn->query("UPDATE products SET kategori = 'Elektronik' WHERE LOWER(TRIM(kategori)) IN ('elekteronik','elektronik','elektro')");

    $conn->query("CREATE TABLE IF NOT EXISTS product_images (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        image_url VARCHAR(500) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_prod (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS settings (
        `key` VARCHAR(60) PRIMARY KEY,
        `value` TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("INSERT IGNORE INTO settings (`key`, `value`) VALUES ('flash_sale_end', '" . date('Y-m-d H:i:s', strtotime('+3 hours')) . "')");

    $conn->query("CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        invoice VARCHAR(60) NOT NULL UNIQUE,
        no_hp VARCHAR(40) NOT NULL DEFAULT '',
        alamat TEXT NOT NULL,
        kurir VARCHAR(80) NOT NULL,
        ongkir INT NOT NULL DEFAULT 0,
        diskon INT NOT NULL DEFAULT 0,
        proteksi INT NOT NULL DEFAULT 0,
        total_harga INT NOT NULL,
        metode_bayar VARCHAR(80) NOT NULL,
        catatan TEXT,
        status ENUM('Diproses','Dikirim','Selesai','Dibatalkan') NOT NULL DEFAULT 'Diproses',
        payment_status ENUM('Menunggu Bayar','Menunggu Verifikasi','Lunas','Ditolak') NOT NULL DEFAULT 'Menunggu Bayar',
        bukti_bayar VARCHAR(255) NOT NULL DEFAULT '',
        coupon_code VARCHAR(40) NOT NULL DEFAULT '',
        dest_lat DOUBLE NULL,
        dest_lng DOUBLE NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    ensureColumn($conn, 'orders', 'payment_status', "ENUM('Menunggu Bayar','Menunggu Verifikasi','Lunas','Ditolak') NOT NULL DEFAULT 'Menunggu Bayar'");
    ensureColumn($conn, 'orders', 'bukti_bayar', "VARCHAR(255) NOT NULL DEFAULT ''");
    ensureColumn($conn, 'orders', 'coupon_code', "VARCHAR(40) NOT NULL DEFAULT ''");
    ensureColumn($conn, 'orders', 'dest_lat', 'DOUBLE NULL');
    ensureColumn($conn, 'orders', 'dest_lng', 'DOUBLE NULL');

    $conn->query("CREATE TABLE IF NOT EXISTS order_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        product_id INT NOT NULL,
        nama VARCHAR(180) NOT NULL,
        gambar VARCHAR(500) NOT NULL DEFAULT '',
        varian VARCHAR(100) NOT NULL DEFAULT '',
        qty INT NOT NULL,
        harga_satuan INT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    ensureColumn($conn, 'order_items', 'varian', "VARCHAR(100) NOT NULL DEFAULT ''");

    $conn->query("CREATE TABLE IF NOT EXISTS reviews (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        user_id INT NULL,
        nama VARCHAR(120) NOT NULL,
        rating TINYINT NOT NULL,
        tags TEXT,
        komentar TEXT NOT NULL,
        foto_url VARCHAR(255) NOT NULL DEFAULT '',
        verified TINYINT(1) NOT NULL DEFAULT 0,
        helpful INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS review_helpful (
        review_id INT NOT NULL,
        user_key VARCHAR(80) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (review_id, user_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS coupons (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(40) NOT NULL UNIQUE,
        type ENUM('percent','fixed','free_ship') NOT NULL DEFAULT 'percent',
        value INT NOT NULL DEFAULT 0,
        max_disc INT NOT NULL DEFAULT 0,
        min_spend INT NOT NULL DEFAULT 0,
        quota INT NOT NULL DEFAULT 100,
        used INT NOT NULL DEFAULT 0,
        expires_at DATE NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS cart_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        product_id INT NOT NULL,
        varian VARCHAR(100) NOT NULL DEFAULT '',
        qty INT NOT NULL DEFAULT 1,
        UNIQUE KEY uq_cart_item (user_id, product_id, varian)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS wishlist_items (
        user_id INT NOT NULL,
        product_id INT NOT NULL,
        PRIMARY KEY (user_id, product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        title VARCHAR(140) NOT NULL,
        message TEXT NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function addNotification(mysqli $conn, int $userId, string $title, string $message): void {
    $st = $conn->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
    $st->bind_param('iss', $userId, $title, $message);
    $st->execute();
}

function attachOrderItems(mysqli $conn, array $orders): array {
    if (empty($orders)) return [];
    $ids = implode(',', array_map(fn($o) => (int)$o['id'], $orders));
    $res = $conn->query("SELECT * FROM order_items WHERE order_id IN ({$ids}) ORDER BY id ASC");
    $grouped = [];
    while ($row = $res->fetch_assoc()) {
        $grouped[(int)$row['order_id']][] = [
            'id' => (int)$row['id'],
            'order_id' => (int)$row['order_id'],
            'product_id' => (int)$row['product_id'],
            'nama' => $row['nama'],
            'gambar' => $row['gambar'],
            'varian' => $row['varian'] ?? '',
            'qty' => (int)$row['qty'],
            'harga_satuan' => (int)$row['harga_satuan'],
        ];
    }
    foreach ($orders as &$o) {
        $oid = (int)$o['id'];
        $o['id'] = $oid;
        $o['user_id'] = (int)$o['user_id'];
        $o['ongkir'] = (int)$o['ongkir'];
        $o['diskon'] = (int)$o['diskon'];
        $o['proteksi'] = (int)$o['proteksi'];
        $o['total_harga'] = (int)$o['total_harga'];
        $o['dest_lat'] = $o['dest_lat'] !== null ? (float)$o['dest_lat'] : null;
        $o['dest_lng'] = $o['dest_lng'] !== null ? (float)$o['dest_lng'] : null;
        $o['items'] = $grouped[$oid] ?? [];
    }
    return $orders;
}

function calcAutoDiscount(int $subtotal): int {
    if ($subtotal >= 1000000) return min((int)round($subtotal * 0.10), 150000);
    if ($subtotal >= 500000) return (int)round($subtotal * 0.05);
    return 0;
}

function evaluateCoupon(array $c, int $subtotal, int $ongkir): array {
    if ((int)$c['is_active'] !== 1) return ['ok' => false, 'msg' => 'Kupon sedang nonaktif.', 'disc' => 0];
    if (!empty($c['expires_at']) && $c['expires_at'] < date('Y-m-d')) {
        return ['ok' => false, 'msg' => 'Kupon sudah kedaluwarsa.', 'disc' => 0];
    }
    if ((int)$c['quota'] > 0 && (int)$c['used'] >= (int)$c['quota']) {
        return ['ok' => false, 'msg' => 'Kuota kupon sudah habis.', 'disc' => 0];
    }
    if ($subtotal < (int)$c['min_spend']) {
        return ['ok' => false, 'msg' => 'Minimal belanja Rp' . number_format((int)$c['min_spend'], 0, ',', '.') . '.', 'disc' => 0];
    }
    $disc = 0;
    if ($c['type'] === 'percent') {
        $disc = (int)round($subtotal * ((int)$c['value'] / 100));
        if ((int)$c['max_disc'] > 0) $disc = min($disc, (int)$c['max_disc']);
    } elseif ($c['type'] === 'fixed') {
        $disc = (int)$c['value'];
    } elseif ($c['type'] === 'free_ship') {
        $disc = $ongkir;
    }
    return ['ok' => true, 'msg' => "Kupon {$c['code']} berhasil diterapkan!", 'disc' => max(0, $disc)];
}

function fetchUserCartAndWishlist(mysqli $conn, int $uid): array {
    $cart = [];
    $st = $conn->prepare("SELECT c.product_id, c.varian, c.qty, p.nama, p.harga, p.gambar, p.stok FROM cart_items c INNER JOIN products p ON p.id = c.product_id WHERE c.user_id = ? ORDER BY c.id ASC");
    $st->bind_param('i', $uid);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $cart[] = [
            'id' => (int)$r['product_id'], 'nama' => $r['nama'], 'harga' => (int)$r['harga'],
            'gambar' => $r['gambar'], 'stok' => (int)$r['stok'], 'varian' => $r['varian'] ?? '', 'qty' => (int)$r['qty'],
        ];
    }
    $favs = [];
    $sw = $conn->prepare("SELECT product_id FROM wishlist_items WHERE user_id = ?");
    $sw->bind_param('i', $uid);
    $sw->execute();
    $wr = $sw->get_result();
    while ($w = $wr->fetch_assoc()) $favs[] = (int)$w['product_id'];
    return ['cart' => $cart, 'wishlist' => $favs];
}

function restoreOrderInventory(mysqli $conn, int $orderId, string $couponCode): void {
    $oi = $conn->prepare("SELECT product_id, qty FROM order_items WHERE order_id = ?");
    $oi->bind_param('i', $orderId);
    $oi->execute();
    $items = $oi->get_result()->fetch_all(MYSQLI_ASSOC);
    $up = $conn->prepare("UPDATE products SET stok = stok + ?, terjual = GREATEST(0, terjual - ?) WHERE id = ?");
    foreach ($items as $it) {
        $q = (int)$it['qty']; $pid = (int)$it['product_id'];
        $up->bind_param('iii', $q, $q, $pid);
        $up->execute();
    }
    if ($couponCode !== '') {
        $cc = strtoupper($couponCode);
        $uc = $conn->prepare("UPDATE coupons SET used = GREATEST(0, used - 1) WHERE UPPER(code) = ?");
        $uc->bind_param('s', $cc);
        $uc->execute();
    }
}

function deductOrderInventory(mysqli $conn, int $orderId, string $couponCode): void {
    $oi = $conn->prepare("SELECT product_id, qty, nama FROM order_items WHERE order_id = ?");
    $oi->bind_param('i', $orderId);
    $oi->execute();
    $items = $oi->get_result()->fetch_all(MYSQLI_ASSOC);
    $ck = $conn->prepare("SELECT stok FROM products WHERE id = ? FOR UPDATE");
    $up = $conn->prepare("UPDATE products SET stok = stok - ?, terjual = terjual + ? WHERE id = ?");
    foreach ($items as $it) {
        $pid = (int)$it['product_id']; $q = (int)$it['qty'];
        $ck->bind_param('i', $pid);
        $ck->execute();
        $pr = $ck->get_result()->fetch_assoc();
        if (!$pr || (int)$pr['stok'] < $q) throw new RuntimeException("Stok {$it['nama']} tidak cukup.");
        $up->bind_param('iii', $q, $q, $pid);
        $up->execute();
    }
    if ($couponCode !== '') {
        $cc = strtoupper($couponCode);
        $uc = $conn->prepare("UPDATE coupons SET used = used + 1 WHERE UPPER(code) = ?");
        $uc->bind_param('s', $cc);
        $uc->execute();
    }
}

try {
    if (empty($_SESSION['tokoku_db_ok']) || isset($_GET['reinstall'])) {
        bootstrapDb($conn);
        $_SESSION['tokoku_db_ok'] = 1;
    }
} catch (Throwable $e) {
    error_log('Tokoku bootstrap error: ' . $e->getMessage());
    respondJson(['ok' => false, 'message' => 'Gagal inisialisasi database.'], 500);
}