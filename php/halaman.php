<?php
// Halaman-halaman HTML sub proses 1.1 - 4.1. Setiap halaman: GET menampilkan (HTML Output), POST memproses formulir (HTML Form Input) lalu dialihkan.
declare(strict_types=1);

function butuh_peran(array $s, bool $hanyaPemilik): void {
    if ($hanyaPemilik && $s['role'] !== 'Pemilik') {
        http_response_code(403);
        halaman_galat('Akses ditolak', 'Halaman ini hanya dapat dibuka oleh Pemilik Toko.');
    }
}
function post_nilai(string $k): string { $v = $_POST[$k] ?? ''; return is_string($v) ? $v : ''; }
function get_nilai(string $k): string { $v = $_GET[$k] ?? ''; return is_string($v) ? trim($v) : ''; }
function opsi_produk(): array { $o = ['' => '— pilih produk —']; foreach (q('SELECT id_produk, kode_produk, nama_produk FROM produk ORDER BY nama_produk')->fetchAll() as $p) $o[$p['id_produk']] = $p['nama_produk'] . ' (' . $p['kode_produk'] . ')'; return $o; }
function opsi_supplier(string $kosong = '— pilih supplier —'): array { $o = ['' => $kosong]; foreach (q('SELECT id_supplier, nama_supplier FROM supplier ORDER BY nama_supplier')->fetchAll() as $s) $o[$s['id_supplier']] = $s['nama_supplier']; return $o; }
function opsi_batch(string $kondisi = 'b.stok_tersedia > 0', array $p = []): array {
    $o = ['' => '— pilih batch —'];
    foreach (q("SELECT b.id_persediaan, b.nomor_batch, pr.nama_produk, b.stok_tersedia, b.tanggal_kadaluwarsa FROM persediaan b JOIN produk pr ON pr.id_produk = b.id_produk WHERE $kondisi ORDER BY pr.nama_produk, (b.tanggal_kadaluwarsa IS NULL), b.tanggal_kadaluwarsa, b.id_persediaan", $p)->fetchAll() as $b)
        $o[$b['id_persediaan']] = $b['nama_produk'] . ' · ' . $b['nomor_batch'] . ' · stok ' . $b['stok_tersedia'] . ($b['tanggal_kadaluwarsa'] ? ' · exp ' . tgl($b['tanggal_kadaluwarsa']) : '');
    return $o;
}

// ================= 1.1 Login =================
function halaman_login(): void {
    $pesan = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = mb_strtolower(trim(post_nilai('username'))); $sandi = post_nilai('kata_sandi');
        $ip = klien_ip();
        if ($username === '' || $sandi === '' || mb_strlen($username) > 50 || mb_strlen($sandi) > 200) $pesan = 'Username dan kata sandi wajib diisi.';
        elseif (terblokir($ip, $username)) { http_response_code(429); $pesan = 'Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.'; }
        else {
            $akun = q('SELECT * FROM akun_pengguna WHERE username = ? LIMIT 1', [$username])->fetch() ?: null;
            $cocok = cek_sandi($sandi, $akun ? $akun['password'] : HASH_PALSU);
            if (!$akun || !$cocok) { catat_gagal($ip, $username); http_response_code(401); $pesan = 'Username atau kata sandi salah.'; }
            elseif ($akun['status_aktif'] !== 'Aktif') { http_response_code(403); $pesan = 'Akun tidak aktif. Hubungi Pemilik Toko.'; }
            else {
                reset_gagal($ip, $username);
                if (str_starts_with($akun['password'], 'scrypt$')) q('UPDATE akun_pengguna SET password = ? WHERE id_akun = ?', [hash_sandi($sandi), $akun['id_akun']]);
                sesi_buat(q('SELECT * FROM akun_pengguna WHERE id_akun = ?', [$akun['id_akun']])->fetch());
                alihkan('/');
            }
        }
    }
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#173d32"><title>Masuk — Lotus Operasional Toko</title><link rel="stylesheet" href="https://cdn-uicons.flaticon.com/2.6.0/uicons-regular-rounded/css/uicons-regular-rounded.css"><link rel="stylesheet" href="/css/style.css"><link rel="stylesheet" href="/css/ui.css"><link rel="stylesheet" href="/css/web.css"></head><body class="login-page"><main class="login-card"><div class="brand login-brand"><div class="brand-mark">L</div><div><div class="brand-name">Lotus</div><div class="brand-sub">Bahan Kue · Palembang</div></div></div><h1>Masuk</h1><p class="subheading">Gunakan akun Pemilik Toko atau Kasir untuk membuka sistem operasional.</p>'
        . '<form method="post" action="/login"><div class="field"><label for="username">Username</label><input id="username" name="username" value="' . e(mb_strtolower(trim(post_nilai('username')))) . '" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus></div>'
        . '<div class="field"><label for="kata-sandi">Kata sandi</label><input id="kata-sandi" name="kata_sandi" type="password" autocomplete="current-password" required></div>'
        . ($pesan ? '<div class="notice warn" role="alert">' . e($pesan) . '</div>' : '') . '<button class="btn btn-primary login-submit" type="submit">Masuk</button></form></main></body></html>';
    exit;
}

// ================= Ringkasan =================
function halaman_ringkasan(array $s): void {
    $pemilik = $s['role'] === 'Pemilik'; $r = ringkasan_hari(); $w = peringatan($pemilik);
    halaman_awal('Ringkasan', '/', $s);
    echo judul_halaman('Ringkasan', 'Halo, ' . $s['nama_pengguna'] . '. Ini kondisi toko hari ini.');
    echo '<div class="grid stats">' . kartu_stat('Penjualan hari ini', rupiah($r['penjualan']), $r['transaksi'] . ' transaksi', 'shopping-cart')
        . kartu_stat('Produk perlu restock', (string) count($w['restock']), $pemilik ? 'stok menipis atau habis' : 'dilihat oleh Pemilik Toko', 'boxes')
        . kartu_stat('Batch dalam retur', (string) count($w['dalam_retur']), 'tidak dijual sampai selesai', 'undo')
        . kartu_stat('Pengeluaran menunggu', (string) $r['menunggu'], 'menunggu keputusan Pemilik', 'wallet') . '</div>';
    echo '<div class="grid section-grid">';
    echo kartu('Pengingat restock', 'Produk yang stoknya di bawah atau sama dengan batas minimum', $pemilik
        ? tabel(['Produk' => fn($x) => e($x['nama_produk']), 'Stok' => fn($x) => e($x['stok']), 'Minimum' => fn($x) => e($x['batas_minimum_stok']), 'Status' => fn($x) => status_lencana($x['status_stok'])], $w['restock'], 'Semua stok aman.')
        : '<div class="empty-note">Pengingat restock ditampilkan untuk Pemilik Toko.</div>');
    echo kartu('Peringatan No Retur', 'Batch dalam proses retur (tidak dijual) dan batch hampir kadaluwarsa dari supplier No Retur', tabel(['Produk' => fn($x) => e($x['nama_produk']), 'Batch' => fn($x) => e($x['nomor_batch']), 'Stok' => fn($x) => e($x['stok_tersedia']), 'Keterangan' => fn($x) => isset($x['nama_supplier']) ? lencana('No Retur · exp ' . tgl($x['tanggal_kadaluwarsa']), 'danger') : lencana('Dalam retur', 'warn')], array_merge($w['dalam_retur'], $w['no_retur']), 'Tidak ada peringatan.'));
    echo '</div>';
    if ($pemilik) echo kartu('Peringatan kadaluwarsa', 'Batch yang kadaluwarsa dalam 30 hari atau sudah lewat', tabel(['Produk' => fn($x) => e($x['nama_produk']), 'Batch' => fn($x) => e($x['nomor_batch']), 'Stok' => fn($x) => e($x['stok_tersedia']), 'Kadaluwarsa' => fn($x) => e(tgl($x['tanggal_kadaluwarsa'])), 'Status' => fn($x) => lencana($x['sudah'] ? 'Sudah kadaluwarsa' : 'Segera', $x['sudah'] ? 'danger' : 'warn')], $w['kadaluwarsa'], 'Tidak ada batch yang mendekati kadaluwarsa.'));
    halaman_akhir();
}

// ================= 1.2 Mengelola Akun =================
function halaman_akun(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = post_nilai('id_akun');
        aksi($id !== '' ? '/akun?ubah=' . urlencode($id) : '/akun', function () use ($id) {
            if ($id === '') { akun_tambah($_POST); return 'Akun baru berhasil ditambahkan.'; }
            akun_ubah($id, $_POST); return 'Data akun berhasil diperbarui.';
        });
    }
    $ubah = get_nilai('ubah') !== '' ? akun_cari(get_nilai('ubah')) : null; $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Kelola Akun', '/akun', $s);
    echo judul_halaman('Kelola Akun', 'Tambah, ubah, dan nonaktifkan akun Kasir atau Pemilik Toko.');
    echo '<div class="grid section-grid">' . kartu('Daftar akun', count(akun_daftar()) . ' akun terdaftar', tabel([
        'Nama' => fn($a) => '<b>' . e($a['nama_pengguna']) . '</b><small class="product-meta">' . e($a['id_akun']) . '</small>', 'Username' => fn($a) => e($a['username']), 'Role' => fn($a) => lencana($a['role'], $a['role'] === 'Pemilik' ? 'info' : 'neutral'),
        'Status' => fn($a) => status_lencana($a['status_akun']), '' => fn($a) => '<a class="btn btn-light btn-sm" href="/akun?ubah=' . e(urlencode($a['id_akun'])) . '">Ubah</a>'], akun_daftar()));
    $a = $ubah ?: ['id_akun' => '', 'nama_pengguna' => '', 'username' => '', 'role' => 'Kasir', 'status_akun' => 'Aktif'];
    echo kartu($ubah ? 'Ubah akun' : 'Tambah akun', $ubah ? $a['username'] : 'Kata sandi minimal 8 karakter', form_awal('/akun', 'form-grid')
        . '<input type="hidden" name="id_akun" value="' . e($a['id_akun']) . '">' . f_isian('Nama lengkap', 'nama_pengguna', $L['nama_pengguna'] ?? $a['nama_pengguna'], 'text', 'required maxlength="100"', true)
        . f_isian('Username', 'username', $L['username'] ?? $a['username'], 'text', $ubah ? 'disabled' : 'required maxlength="50" autocapitalize="none"', true)
        . f_isian($ubah ? 'Kata sandi baru (kosongkan bila tidak diganti)' : 'Kata sandi', 'kata_sandi', '', 'password', ($ubah ? '' : 'required ') . 'minlength="8" autocomplete="new-password"', true)
        . f_pilih('Role', 'role', ['Kasir' => 'Kasir', 'Pemilik' => 'Pemilik Toko'], $L['role'] ?? $a['role']) . f_pilih('Status', 'status_akun', ['Aktif' => 'Aktif', 'Nonaktif' => 'Nonaktif'], $L['status_akun'] ?? $a['status_akun'])
        . '<div class="field full">' . tombol($ubah ? 'Simpan perubahan' : 'Tambah akun', 'primary', 'check') . ($ubah ? ' <a class="btn btn-light" href="/akun">Batal</a>' : '') . '</div></form>') . '</div>';
    halaman_akhir();
}

// ================= 2.1 Mengelola Data Produk =================
function halaman_produk(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = post_nilai('id_produk');
        aksi($id !== '' ? '/produk?ubah=' . urlencode($id) : '/produk', function () use ($id) {
            if ($id === '') { produk_tambah($_POST); return 'Produk baru berhasil ditambahkan.'; }
            produk_ubah($id, $_POST); return 'Data produk berhasil diperbarui.';
        });
    }
    $ubah = get_nilai('ubah') !== '' ? produk_cari(get_nilai('ubah')) : null; $L = $GLOBALS['LAMA'] ?? [];
    $p = $ubah ?: ['id_produk' => '', 'kode_produk' => '', 'nama_produk' => '', 'kategori' => 'Umum', 'satuan' => '', 'harga_jual' => '', 'batas_stok_minimum' => '10'];
    halaman_awal('Data Produk', '/produk', $s);
    echo judul_halaman('Data Produk', 'Kelola master produk. Stok masuk dicatat lewat Persediaan & Stok.');
    echo '<div class="grid section-grid">' . kartu('Daftar produk', '', tabel([
        'Produk' => fn($x) => '<b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . e($x['kode_produk']) . ' · ' . e($x['kategori']) . '</small>', 'Harga jual' => fn($x) => rupiah($x['harga_jual']) . ' / ' . e($x['satuan']),
        'Stok' => fn($x) => e($x['stok']), 'Minimum' => fn($x) => e($x['batas_stok_minimum']), 'Status' => fn($x) => status_lencana(status_stok((int) $x['stok'], (int) $x['batas_stok_minimum'])),
        '' => fn($x) => '<a class="btn btn-light btn-sm" href="/produk?ubah=' . e(urlencode($x['id_produk'])) . '">Ubah</a>'], produk_daftar()));
    echo kartu($ubah ? 'Ubah produk' : 'Tambah produk', $ubah ? $p['kode_produk'] : 'Stok awal (opsional) menjadi satu batch persediaan', form_awal('/produk')
        . '<input type="hidden" name="id_produk" value="' . e($p['id_produk']) . '">' . f_isian('Nama produk', 'nama_produk', $L['nama_produk'] ?? $p['nama_produk'], 'text', 'required maxlength="100"', true)
        . f_isian('Kode produk', 'kode_produk', $L['kode_produk'] ?? $p['kode_produk'], 'text', 'maxlength="30"', false, $ubah ? '' : 'Kosongkan untuk dibuat otomatis')
        . f_isian('Kategori', 'kategori', $L['kategori'] ?? $p['kategori'], 'text', 'required maxlength="50"') . f_isian('Satuan', 'satuan', $L['satuan'] ?? $p['satuan'], 'text', 'required maxlength="20" placeholder="kg, pak, pcs"')
        . f_isian('Harga jual (Rp)', 'harga_jual', (string) ($L['harga_jual'] ?? $p['harga_jual']), 'number', 'required min="1" step="1"') . f_isian('Batas minimum stok', 'batas_stok_minimum', (string) ($L['batas_stok_minimum'] ?? $p['batas_stok_minimum']), 'number', 'required min="0" step="1"')
        . ($ubah ? '' : f_isian('Stok awal', 'stok_awal', $L['stok_awal'] ?? '', 'number', 'min="0" step="1"') . f_isian('Tanggal kedaluwarsa stok awal', 'tanggal_kedaluwarsa', $L['tanggal_kedaluwarsa'] ?? '', 'date'))
        . '<div class="field full">' . tombol($ubah ? 'Simpan perubahan' : 'Tambah produk', 'primary', 'check') . ($ubah ? ' <a class="btn btn-light" href="/produk">Batal</a>' : '') . '</div></form>') . '</div>';
    halaman_akhir();
}

// ================= 2.2 Mengelola Data Supplier =================
function halaman_supplier(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = post_nilai('id_supplier');
        aksi($id !== '' ? '/supplier?ubah=' . urlencode($id) : '/supplier', function () use ($id) {
            if ($id === '') { supplier_tambah($_POST); return 'Supplier baru berhasil ditambahkan.'; }
            supplier_ubah($id, $_POST); return 'Data supplier berhasil diperbarui.';
        });
    }
    $ubah = get_nilai('ubah') !== '' ? supplier_cari(get_nilai('ubah')) : null; $L = $GLOBALS['LAMA'] ?? [];
    $p = $ubah ?: ['id_supplier' => '', 'nama_supplier' => '', 'nomor_telepon' => '', 'alamat' => '', 'ketentuan_retur' => 'BisaRetur'];
    halaman_awal('Data Supplier', '/supplier', $s);
    echo judul_halaman('Data Supplier', 'Kelola pemasok barang dan ketentuan retur masing-masing supplier.');
    echo '<div class="grid section-grid">' . kartu('Daftar supplier', '', tabel([
        'Supplier' => fn($x) => '<b>' . e($x['nama_supplier']) . '</b><small class="product-meta">' . e($x['id_supplier']) . '</small>', 'Telepon' => fn($x) => e($x['nomor_telepon']), 'Alamat' => fn($x) => e($x['alamat']),
        'Ketentuan retur' => fn($x) => status_lencana($x['ketentuan_retur']), '' => fn($x) => '<a class="btn btn-light btn-sm" href="/supplier?ubah=' . e(urlencode($x['id_supplier'])) . '">Ubah</a>'], supplier_daftar()));
    echo kartu($ubah ? 'Ubah supplier' : 'Tambah supplier', '', form_awal('/supplier') . '<input type="hidden" name="id_supplier" value="' . e($p['id_supplier']) . '">'
        . f_isian('Nama supplier', 'nama_supplier', $L['nama_supplier'] ?? $p['nama_supplier'], 'text', 'required maxlength="100"', true) . f_isian('Nomor telepon', 'nomor_telepon', $L['nomor_telepon'] ?? $p['nomor_telepon'], 'tel', 'required maxlength="20"')
        . f_pilih('Ketentuan retur', 'ketentuan_retur', ['BisaRetur' => 'Bisa retur', 'NoRetur' => 'No retur'], $L['ketentuan_retur'] ?? $p['ketentuan_retur']) . f_teks('Alamat', 'alamat', $L['alamat'] ?? $p['alamat'], 'required maxlength="255"')
        . '<div class="field full">' . tombol($ubah ? 'Simpan perubahan' : 'Tambah supplier', 'primary', 'check') . ($ubah ? ' <a class="btn btn-light" href="/supplier">Batal</a>' : '') . '</div></form>') . '</div>';
    halaman_akhir();
}

// ================= 3.1 Transaksi Penjualan =================
function stok_jual(): array {
    $r = []; foreach (q("SELECT p.id_produk, p.nama_produk, p.kode_produk, p.satuan, p.harga_jual, COALESCE(SUM(b.stok_tersedia), 0) AS stok FROM produk p LEFT JOIN persediaan b ON b.id_produk = p.id_produk AND b.status_retur = 'Normal' GROUP BY p.id_produk, p.nama_produk, p.kode_produk, p.satuan, p.harga_jual ORDER BY p.nama_produk")->fetchAll() as $x) $r[$x['id_produk']] = $x;
    return $r;
}
function halaman_penjualan(array $s): void {
    sesi_mulai();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') aksi('/penjualan', function () use ($s) {
        $keranjang = $_SESSION['keranjang'] ?? []; $a = post_nilai('aksi'); $id = id_valid(post_nilai('id_produk'));
        if ($a === 'tambah' || $a === 'ubah') {
            $jml = bulat(post_nilai('jumlah'), $a === 'ubah' ? 0 : 1, 100000); if ($jml === null || $id === null) tolak(400, 'Jumlah harus bilangan bulat lebih dari 0.');
            $stok = stok_jual()[$id] ?? tolak(404, 'Produk tidak ditemukan.');
            $baru = $a === 'tambah' ? ($keranjang[$id] ?? 0) + $jml : $jml;
            if ($baru > (int) $stok['stok']) tolak(409, 'Stok ' . $stok['nama_produk'] . ' tidak mencukupi (tersedia ' . $stok['stok'] . ').');
            if ($baru === 0) unset($keranjang[$id]); else $keranjang[$id] = $baru;
            $_SESSION['keranjang'] = $keranjang; return $a === 'tambah' ? 'Produk ditambahkan ke keranjang.' : 'Keranjang diperbarui.';
        }
        if ($a === 'hapus' && $id !== null) { unset($keranjang[$id]); $_SESSION['keranjang'] = $keranjang; return 'Produk dihapus dari keranjang.'; }
        if ($a === 'kosongkan') { $_SESSION['keranjang'] = []; return 'Keranjang dikosongkan.'; }
        if ($a === 'bayar') {
            $r = jual($keranjang, post_nilai('metode_bayar'), post_nilai('nominal_bayar'), $s['id_akun']);
            $_SESSION['keranjang'] = []; $GLOBALS['ALIH'] = '/struk?no=' . urlencode($r['nomor_struk']);
            return 'Transaksi ' . $r['nomor_struk'] . ' berhasil disimpan.';
        }
        tolak(400, 'Aksi tidak dikenal.');
    });
    $kata = mb_strtolower(get_nilai('cari')); $stok = stok_jual(); $keranjang = $_SESSION['keranjang'] ?? []; $total = 0; $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Transaksi Penjualan', '/penjualan', $s);
    echo judul_halaman('Transaksi Penjualan', 'Pilih produk, atur jumlah, lalu selesaikan pembayaran dan cetak struk.');
    $baris = array_filter($stok, fn($x) => $kata === '' || str_contains(mb_strtolower($x['nama_produk'] . ' ' . $x['kode_produk']), $kata));
    echo '<div class="grid section-grid">' . kartu('Pilih produk belanja', 'Hanya stok berstatus Normal yang dapat dijual',
        '<form method="get" action="/penjualan" class="toolbar"><div class="search"><input name="cari" value="' . e(get_nilai('cari')) . '" placeholder="Cari nama atau kode produk..." aria-label="Cari produk"></div>' . tombol('Cari', 'light', 'search') . '</form>'
        . tabel(['Produk' => fn($x) => '<b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . e($x['kode_produk']) . '</small>', 'Harga' => fn($x) => rupiah($x['harga_jual']) . ' / ' . e($x['satuan']), 'Stok' => fn($x) => e($x['stok']),
            '' => fn($x) => (int) $x['stok'] > 0 ? '<form method="post" action="/penjualan" class="inline-form">' . f_csrf() . '<input type="hidden" name="aksi" value="tambah"><input type="hidden" name="id_produk" value="' . e($x['id_produk']) . '"><input class="qty" type="number" name="jumlah" value="1" min="1" max="' . e($x['stok']) . '" aria-label="Jumlah"> ' . tombol_kecil('Tambah', 'primary') . '</form>' : lencana('Habis', 'danger')], $baris, 'Produk tidak ditemukan.'));
    $isi = '';
    if (!$keranjang) $isi = '<div class="empty-note">Belum ada produk dipilih.<br><small>Pilih produk di sebelah kiri untuk memulai.</small></div>';
    else {
        $isi .= '<div class="table-wrap"><table><thead><tr><th>Produk</th><th>Jumlah</th><th>Subtotal</th></tr></thead><tbody>';
        foreach ($keranjang as $id => $jml) { $x = $stok[$id] ?? null; if (!$x) continue; $sub = $jml * (int) $x['harga_jual']; $total += $sub;
            $isi .= '<tr><td><b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . rupiah($x['harga_jual']) . '</small></td><td><form method="post" action="/penjualan" class="inline-form">' . f_csrf() . '<input type="hidden" name="aksi" value="ubah"><input type="hidden" name="id_produk" value="' . e($id) . '"><input class="qty" type="number" name="jumlah" value="' . e($jml) . '" min="0" aria-label="Jumlah"> ' . tombol_kecil('Ubah') . '</form></td><td>' . rupiah($sub) . '</td></tr>'; }
        $isi .= '</tbody></table></div><div class="receipt-rule"></div><div class="receipt-total"><span>Subtotal</span><b>' . rupiah($total) . '</b></div><div class="receipt-total"><span>Diskon</span><span>Rp 0</span></div><div class="receipt-total grand"><span>Total tagihan</span><span>' . rupiah($total) . '</span></div>'
            . form_awal('/penjualan', 'form-grid pay') . '<input type="hidden" name="aksi" value="bayar">' . f_pilih('Metode pembayaran', 'metode_bayar', ['Tunai' => 'Tunai', 'QRIS' => 'QRIS', 'TransferBank' => 'Transfer bank'], $L['metode_bayar'] ?? 'Tunai')
            . f_isian('Nominal dibayar (Rp)', 'nominal_bayar', $L['nominal_bayar'] ?? '', 'number', 'min="0" step="1" placeholder="' . e($total) . '"', false, 'Kosong = pas') . '<div class="field full">' . tombol('Selesaikan pembayaran', 'primary', 'check') . '</div></form>'
            . form_kecil('/penjualan', ['aksi' => 'kosongkan'], tombol_kecil('Kosongkan keranjang', 'danger'));
    }
    echo kartu('Ringkasan tagihan', 'Transaksi baru · ' . nomor_struk_berikut(), $isi, lencana(count($keranjang) . ' item', 'info')) . '</div>';
    halaman_akhir();
}
function halaman_struk(array $s): void {
    $t = struk_cari(get_nilai('no')); if (!$t) { http_response_code(404); halaman_galat('Struk tidak ditemukan', 'Nomor struk tidak terdaftar.'); }
    halaman_awal('Struk ' . $t['nomor_struk'], '/penjualan', $s);
    echo judul_halaman('Struk Pembayaran', 'Transaksi berhasil disimpan.', '<a class="btn btn-light" href="/penjualan">Transaksi baru</a>');
    echo '<div class="receipt"><div class="receipt-head"><h3>Toko Bahan Kue Lotus</h3><p>Palembang</p></div><div class="receipt-rule"></div><div class="receipt-meta">No. ' . e($t['nomor_struk']) . '<br>' . e(tgl_jam($t['tanggal_transaksi'])) . ' · Kasir: ' . e($t['nama_lengkap']) . '</div><div class="receipt-rule"></div>';
    foreach ($t['items'] as $i) echo '<div class="receipt-total"><span>' . e($i['nama_produk']) . ' × ' . e($i['jumlah']) . '<br><small>' . rupiah($i['harga_satuan']) . ' · ' . e($i['nomor_batch']) . '</small></span><span>' . rupiah($i['subtotal']) . '</span></div>';
    echo '<div class="receipt-rule"></div><div class="receipt-total grand"><span>Total</span><span>' . rupiah($t['total_harga']) . '</span></div><div class="receipt-total"><span>Dibayar (' . e(teks_status($t['metode_bayar'])) . ')</span><span>' . rupiah($t['nominal_bayar']) . '</span></div><div class="receipt-total"><span>Kembalian</span><span>' . rupiah($t['kembalian']) . '</span></div></div>';
    halaman_akhir();
}
function halaman_arsip(array $s): void {
    butuh_peran($s, true);
    $dari = tanggal_valid(get_nilai('dari')); $sampai = tanggal_valid(get_nilai('sampai'));
    halaman_awal('Arsip Transaksi', '/laporan', $s);
    echo judul_halaman('Arsip Transaksi', 'Cari transaksi penjualan sebelumnya.', '<a class="btn btn-light" href="/laporan">Kembali ke laporan</a>');
    echo kartu('Cari transaksi', '', '<form method="get" action="/arsip" class="toolbar"><div class="search"><input name="cari" value="' . e(get_nilai('cari')) . '" placeholder="Nomor struk, contoh TRX-0001" aria-label="Nomor struk"></div><input type="date" name="dari" value="' . e($dari ?? '') . '" aria-label="Dari tanggal"><input type="date" name="sampai" value="' . e($sampai ?? '') . '" aria-label="Sampai tanggal">' . tombol('Cari', 'primary', 'search') . '</form>'
        . tabel(['Nomor' => fn($t) => '<a href="/struk?no=' . e(urlencode($t['nomor_struk'])) . '">' . e($t['nomor_struk']) . '</a>', 'Waktu' => fn($t) => e(tgl_jam($t['tanggal_transaksi'])), 'Barang' => fn($t) => e(implode(', ', array_map(fn($i) => $i['nama_produk'] . ' ×' . $i['jumlah'], $t['items']))), 'Pembayaran' => fn($t) => e(teks_status($t['metode_bayar'])), 'Total' => fn($t) => rupiah($t['total_harga'])], arsip_transaksi(get_nilai('cari'), $dari, $sampai), 'Tidak ada transaksi yang cocok.'));
    halaman_akhir();
}

// ================= 3.2 Persediaan dan Stok =================
function halaman_persediaan(array $s): void {
    $pemilik = $s['role'] === 'Pemilik';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { butuh_peran($s, true); aksi('/persediaan', function () use ($s) { $r = restok($_POST, $s['id_akun']); return 'Restok dicatat sebagai batch ' . $r['nomor_batch'] . '. Stok ' . $r['nama'] . ' sekarang ' . $r['stok'] . ' (' . $r['status_stok'] . ').'; }); }
    $L = $GLOBALS['LAMA'] ?? []; $w = peringatan($pemilik);
    halaman_awal('Persediaan & Stok', '/persediaan', $s);
    echo judul_halaman('Persediaan & Stok', 'Cek stok per batch, pengingat restock, dan catat barang masuk dari supplier.');
    if ($w['restock'] && $pemilik) echo '<div class="notice warn">' . ikon('exclamation') . '<span>Perlu restock: ' . e(implode(', ', array_map(fn($x) => $x['nama_produk'] . ' (' . $x['stok'] . ')', $w['restock']))) . '</span></div>';
    $kata = get_nilai('cari');
    if ($w['dalam_retur'] || $w['no_retur']) echo kartu('Peringatan No Retur', 'Batch dalam proses retur (tidak dijual) dan batch hampir kadaluwarsa dari supplier No Retur', tabel(['Produk' => fn($x) => e($x['nama_produk']), 'Batch' => fn($x) => e($x['nomor_batch']), 'Stok' => fn($x) => e($x['stok_tersedia']), 'Keterangan' => fn($x) => isset($x['nama_supplier']) ? lencana('No Retur · exp ' . tgl($x['tanggal_kadaluwarsa']), 'danger') : lencana('Dalam retur', 'warn')], array_merge($w['dalam_retur'], $w['no_retur']), 'Tidak ada peringatan.'));
    echo '<div class="grid section-grid">' . kartu('Stok per batch', 'Urutan: yang paling cepat kadaluwarsa lebih dulu (FEFO)',
        '<form method="get" action="/persediaan" class="toolbar"><div class="search"><input name="cari" value="' . e($kata) . '" placeholder="Cari nama produk..." aria-label="Cari produk"></div>' . tombol('Cari', 'light', 'search') . '</form>'
        . tabel(['Produk' => fn($x) => '<b>' . e($x['nama_produk']) . '</b>', 'Batch' => fn($x) => e($x['nomor_batch']), 'Stok' => fn($x) => e($x['stok_tersedia']) . ' ' . e($x['satuan']), 'Kadaluwarsa' => fn($x) => e(tgl($x['tanggal_kadaluwarsa'])), 'Batch' => fn($x) => status_lencana($x['status_retur']), 'Stok produk' => fn($x) => status_lencana($x['status_stok'])], persediaan_cari($kata), 'Belum ada persediaan.'));
    if ($pemilik) echo kartu('Catat restok', 'Barang masuk dari supplier menjadi batch baru', form_awal('/persediaan', 'form-grid') . f_pilih('Supplier', 'id_supplier', opsi_supplier(), $L['id_supplier'] ?? '', true, 'required') . f_pilih('Produk', 'id_produk', opsi_produk(), $L['id_produk'] ?? '', true, 'required')
        . f_isian('Nomor nota', 'nomor_nota', $L['nomor_nota'] ?? '', 'text', 'required maxlength="25"') . f_isian('Jumlah masuk', 'jumlah_masuk', $L['jumlah_masuk'] ?? '', 'number', 'required min="1" step="1"')
        . f_isian('Harga beli satuan (Rp)', 'harga_beli', $L['harga_beli'] ?? '', 'number', 'min="0" step="1"') . f_isian('Tanggal kedaluwarsa', 'tanggal_kedaluwarsa', $L['tanggal_kedaluwarsa'] ?? '', 'date')
        . '<div class="field full">' . tombol('Simpan restok', 'primary', 'check') . '</div></form>');
    else echo kartu('Catat restok', '', '<div class="empty-note">Pencatatan restok dilakukan oleh Pemilik Toko.</div>');
    echo '</div>';
    halaman_akhir();
}

// ================= 3.3 Repack =================
function halaman_repack(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') aksi('/repack', function () use ($s) { $r = repack($_POST, $s['id_akun']); return 'Repack selesai: batch ' . $r['nomor_batch'] . ' berisi ' . $r['hasil'] . ' kemasan ' . $r['nama'] . '.'; });
    $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Repack', '/repack', $s);
    echo judul_halaman('Repack', 'Ubah stok curah menjadi kemasan kecil. Hasil menjadi batch baru dengan kadaluwarsa batch asal.');
    echo '<div class="grid section-grid">' . kartu('Riwayat repack', '50 terakhir', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_repack'])), 'Produk' => fn($x) => e($x['nama_produk']), 'Batch asal' => fn($x) => e($x['batch_asal']), 'Dipakai' => fn($x) => e($x['jumlah_asal']), 'Batch hasil' => fn($x) => e($x['batch_hasil']), 'Hasil' => fn($x) => e($x['jumlah_hasil']), 'Keterangan' => fn($x) => e($x['keterangan'] ?? '-')], repack_daftar()))
        . kartu('Catat repack', '', form_awal('/repack') . f_pilih('Produk', 'id_produk', opsi_produk(), $L['id_produk'] ?? '', true, 'required') . f_pilih('Batch asal (opsional)', 'id_batch_induk', opsi_batch("b.stok_tersedia > 0 AND b.status_retur = 'Normal'"), $L['id_batch_induk'] ?? '', true)
        . f_isian('Jumlah asal dipakai', 'jumlah_induk_digunakan', $L['jumlah_induk_digunakan'] ?? '', 'number', 'required min="1" step="1"') . f_isian('Jumlah kemasan hasil', 'jumlah_kemasan_dihasilkan', $L['jumlah_kemasan_dihasilkan'] ?? '', 'number', 'required min="1" step="1"')
        . f_teks('Keterangan', 'keterangan', $L['keterangan'] ?? '', 'maxlength="255"') . '<div class="field full">' . tombol('Simpan repack', 'primary', 'check') . '</div></form>') . '</div>';
    halaman_akhir();
}

// ================= 3.4 Barang Rusak =================
function halaman_rusak(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') aksi('/barang-rusak', function () use ($s) { $r = barang_rusak($_POST, $s['id_akun']); return $r['jumlah'] . ' ' . $r['nama'] . ' dicatat rusak. Kerugian ' . rupiah($r['nilai']) . '.'; });
    $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Barang Rusak', '/barang-rusak', $s);
    echo judul_halaman('Barang Rusak', 'Catat barang rusak. Stok batch berkurang dan nilai kerugian dihitung dari harga jual.');
    echo '<div class="grid section-grid">' . kartu('Riwayat barang rusak', '100 terakhir', tabel(['Tanggal' => fn($x) => e(tgl_jam($x['tanggal_rusak'])), 'Produk' => fn($x) => e($x['nama_produk']), 'Batch' => fn($x) => e($x['nomor_batch']), 'Jumlah' => fn($x) => e($x['jumlah_rusak']), 'Jenis kerusakan' => fn($x) => e($x['alasan_kerusakan']), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian'])], rusak_daftar()))
        . kartu('Catat barang rusak', '', form_awal('/barang-rusak') . f_pilih('Batch', 'id_batch', opsi_batch(), $L['id_batch'] ?? '', true, 'required') . f_isian('Jumlah rusak', 'jumlah_rusak', $L['jumlah_rusak'] ?? '', 'number', 'required min="1" step="1"')
        . f_isian('Jenis kerusakan', 'jenis_kerusakan', $L['jenis_kerusakan'] ?? '', 'text', 'required maxlength="50" placeholder="Kemasan sobek, basah, pecah..."') . f_teks('Keterangan', 'keterangan', $L['keterangan'] ?? '', 'maxlength="255"') . '<div class="field full">' . tombol('Simpan', 'primary', 'check') . '</div></form>') . '</div>';
    halaman_akhir();
}

// ================= 3.5 Barang Kadaluwarsa =================
function halaman_kadaluwarsa(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') aksi('/kadaluwarsa', function () use ($s) { $r = kadaluwarsa_catat($_POST, $s['id_akun']); return $r['jumlah'] . ' ' . $r['nama'] . ' dicatat kadaluwarsa (' . teks_status($r['jenis']) . '). Kerugian ' . rupiah($r['nilai']) . '.'; });
    $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Barang Kadaluwarsa', '/kadaluwarsa', $s);
    echo judul_halaman('Barang Kadaluwarsa', 'Catat batch yang sudah lewat tanggal kadaluwarsa. Bila supplier mengizinkan retur, ajukan retur ke supplier.');
    $w = peringatan(true);
    echo kartu('Peringatan kadaluwarsa', 'Batch yang kadaluwarsa dalam 30 hari atau sudah lewat', tabel(['Produk' => fn($x) => e($x['nama_produk']), 'Batch' => fn($x) => e($x['nomor_batch']), 'Stok' => fn($x) => e($x['stok_tersedia']), 'Kadaluwarsa' => fn($x) => e(tgl($x['tanggal_kadaluwarsa'])), 'Status' => fn($x) => lencana($x['sudah'] ? 'Sudah kadaluwarsa' : 'Segera', $x['sudah'] ? 'danger' : 'warn')], $w['kadaluwarsa'], 'Tidak ada batch yang mendekati kadaluwarsa.'));
    echo '<div class="grid section-grid">' . kartu('Riwayat barang kadaluwarsa', '', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_catat'])), 'Produk' => fn($x) => '<b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . e($x['nomor_batch']) . ' · ' . e($x['nama_supplier'] ?? 'tanpa supplier') . '</small>', 'Jumlah' => fn($x) => e($x['jumlah_kadaluwarsa']), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian']), 'Penanganan' => fn($x) => status_lencana($x['jenis_penanganan']) . ' ' . status_lencana($x['status_penanganan']),
        '' => fn($x) => $x['sisa_retur'] > 0 ? '<a class="btn btn-light btn-sm" href="/retur?kdl=' . e(urlencode($x['id_kadaluwarsa'])) . '">Ajukan retur</a>' : ''], kadaluwarsa_daftar()))
        . kartu('Catat barang kadaluwarsa', 'Hanya batch yang sudah lewat tanggal kadaluwarsa', form_awal('/kadaluwarsa') . f_pilih('Batch', 'id_batch', opsi_batch('b.stok_tersedia > 0 AND b.tanggal_kadaluwarsa IS NOT NULL AND b.tanggal_kadaluwarsa <= ?', [hari_ini()]), $L['id_batch'] ?? '', true, 'required')
        . f_isian('Jumlah kadaluwarsa', 'jumlah_kadaluwarsa', $L['jumlah_kadaluwarsa'] ?? '', 'number', 'required min="1" step="1"') . f_pilih('Jenis penanganan', 'jenis_penanganan', ['' => 'Ikuti ketentuan supplier', 'BisaRetur' => 'Bisa retur', 'NoRetur' => 'No retur (dihapuskan)'], $L['jenis_penanganan'] ?? '')
        . f_teks('Keterangan', 'keterangan', $L['keterangan'] ?? '', 'maxlength="255"') . '<div class="field full">' . tombol('Simpan', 'primary', 'check') . '</div></form>') . '</div>';
    halaman_akhir();
}

// ================= 3.6 Retur Supplier =================
function halaman_retur(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post_nilai('aksi') === 'status') aksi('/retur', function () { retur_ubah_status(post_nilai('id_retur'), post_nilai('status_retur')); return 'Status retur diperbarui.'; });
        aksi('/retur' . (post_nilai('id_kadaluwarsa') !== '' ? '?kdl=' . urlencode(post_nilai('id_kadaluwarsa')) : ''), function () use ($s) { retur_catat($_POST, $s['id_akun']); return 'Retur supplier dicatat.'; });
    }
    $L = $GLOBALS['LAMA'] ?? []; $kdl = get_nilai('kdl'); $opsiK = ['' => '— retur dari batch (stok dikurangi) —'];
    foreach (kadaluwarsa_daftar() as $k) if ($k['sisa_retur'] > 0) $opsiK[$k['id_kadaluwarsa']] = $k['nama_produk'] . ' · ' . $k['nomor_batch'] . ' · sisa ' . $k['sisa_retur'];
    $kdlPilih = $L['id_kadaluwarsa'] ?? $kdl;
    halaman_awal('Retur Supplier', '/retur', $s);
    echo judul_halaman('Retur Supplier', 'Catat dan pantau pengembalian barang ke supplier.');
    echo '<div class="grid section-grid">' . kartu('Daftar retur', '100 terakhir', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_catat'])), 'Produk' => fn($x) => '<b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . e($x['nomor_batch']) . ' · ' . e($x['nama_supplier'] ?? '-') . '</small>', 'Jumlah' => fn($x) => e($x['jumlah_retur']), 'Alasan' => fn($x) => e($x['keterangan'] ?? '-'), 'Status' => fn($x) => status_lencana($x['status_retur']),
        '' => function ($x) { if (in_array($x['status_retur'], ['Selesai', 'Ditolak'], true)) return ''; $h = ''; foreach ($x['status_retur'] === 'Diajukan' ? ['ProsesRetur' => 'Proses', 'Selesai' => 'Selesai', 'Ditolak' => 'Tolak'] : ['Selesai' => 'Selesai', 'Ditolak' => 'Tolak'] as $st => $t) $h .= form_kecil('/retur', ['aksi' => 'status', 'id_retur' => $x['id_retur'], 'status_retur' => $st], tombol_kecil($t, $st === 'Ditolak' ? 'danger' : 'light')); return $h; }], retur_daftar()))
        . kartu('Catat retur', '', form_awal('/retur') . f_pilih('Barang kadaluwarsa', 'id_kadaluwarsa', $opsiK, (string) $kdlPilih, true) . f_pilih('Atau batch', 'id_batch', opsi_batch("b.stok_tersedia > 0"), $L['id_batch'] ?? '', true)
        . f_pilih('Supplier', 'id_supplier', opsi_supplier('— otomatis dari riwayat restok —'), $L['id_supplier'] ?? '', true) . f_isian('Jumlah retur', 'jumlah_retur', $L['jumlah_retur'] ?? '', 'number', 'required min="1" step="1"')
        . f_pilih('Status proses', 'status_retur', ['Diajukan' => 'Diajukan', 'ProsesRetur' => 'Proses retur', 'Selesai' => 'Selesai'], $L['status_retur'] ?? 'Diajukan') . f_teks('Alasan retur', 'keterangan', $L['keterangan'] ?? '', 'required maxlength="255"')
        . '<div class="field full">' . tombol('Simpan retur', 'primary', 'check') . '</div></form>') . '</div>';
    halaman_akhir();
}

// ================= 3.7 Pengeluaran Operasional =================
function halaman_pengeluaran(array $s): void {
    $pemilik = $s['role'] === 'Pemilik';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post_nilai('aksi') === 'keputusan') { butuh_peran($s, true); aksi('/pengeluaran', function () use ($s) { pengeluaran_putuskan(post_nilai('id_pengeluaran'), post_nilai('keputusan'), post_nilai('catatan_pemilik'), $s['id_akun']); return 'Keputusan pengeluaran disimpan.'; }); }
        aksi('/pengeluaran', function () use ($s) { pengeluaran_ajukan($_POST, $_FILES['bukti'] ?? null, $s); return $s['role'] === 'Pemilik' ? 'Pengeluaran dicatat dan langsung disetujui.' : 'Pengajuan pengeluaran dikirim ke Pemilik Toko.'; });
    }
    $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Pengeluaran', '/pengeluaran', $s);
    echo judul_halaman('Pengeluaran Operasional', $pemilik ? 'Setujui atau tolak pengajuan, dan catat pengeluaran toko.' : 'Ajukan pengeluaran. Pemilik Toko yang memutuskan.');
    echo '<div class="grid section-grid">' . kartu('Daftar pengeluaran', $pemilik ? 'Semua pengajuan' : 'Pengajuan Anda', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_pengajuan'])), 'Keperluan' => fn($x) => e($x['keperluan']) . '<small class="product-meta">oleh ' . e($x['pengaju']) . ($x['catatan_pemilik'] ? ' · catatan: ' . e($x['catatan_pemilik']) : '') . '</small>', 'Nominal' => fn($x) => rupiah($x['nominal']), 'Bukti' => fn($x) => $x['ada_bukti'] ? '<a href="/bukti?id=' . e(urlencode($x['id_pengeluaran'])) . '" target="_blank" rel="noopener">Lihat</a>' : '-', 'Status' => fn($x) => status_lencana($x['status_persetujuan']),
        'Keputusan' => fn($x) => $pemilik && $x['status_persetujuan'] === 'Menunggu' ? '<form method="post" action="/pengeluaran" class="inline-form">' . f_csrf() . '<input type="hidden" name="aksi" value="keputusan"><input type="hidden" name="id_pengeluaran" value="' . e($x['id_pengeluaran']) . '"><input name="catatan_pemilik" maxlength="150" placeholder="Catatan" aria-label="Catatan"> <button class="btn btn-primary btn-sm" name="keputusan" value="Disetujui">Setujui</button> <button class="btn btn-danger btn-sm" name="keputusan" value="Ditolak">Tolak</button></form>' : ''], pengeluaran_daftar($pemilik ? null : $s['id_akun'])))
        . kartu($pemilik ? 'Catat pengeluaran' : 'Ajukan pengeluaran', 'Bukti berupa gambar JPG/PNG atau PDF, maksimal 2 MB', form_awal('/pengeluaran', 'form-grid', true) . f_isian('Kategori', 'kategori', $L['kategori'] ?? '', 'text', 'required maxlength="50" placeholder="Listrik, Plastik, Transport..."') . f_isian('Nominal (Rp)', 'nominal', $L['nominal'] ?? '', 'number', 'required min="1" step="1"')
        . f_isian('Deskripsi', 'deskripsi', $L['deskripsi'] ?? '', 'text', 'required maxlength="100"', true) . f_isian('Bukti pengeluaran', 'bukti', '', 'file', 'accept="image/jpeg,image/png,application/pdf"', true) . '<div class="field full">' . tombol($pemilik ? 'Simpan' : 'Kirim pengajuan', 'primary', 'check') . '</div></form>') . '</div>';
    halaman_akhir();
}
function halaman_bukti(array $s): never {
    $id = id_valid(get_nilai('id')); $r = $id ? q('SELECT id_pengaju, bukti_pengeluaran FROM pengeluaran_operasional WHERE id_pengeluaran = ?', [$id])->fetch() : null;
    if (!$r || $r['bukti_pengeluaran'] === null || ($s['role'] !== 'Pemilik' && $r['id_pengaju'] !== $s['id_akun'])) { http_response_code(404); halaman_galat('Bukti tidak ditemukan', 'Bukti pengeluaran tidak tersedia.'); }
    $d = is_resource($r['bukti_pengeluaran']) ? stream_get_contents($r['bukti_pengeluaran']) : (string) $r['bukti_pengeluaran'];
    $mime = jenis_bukti($d) ?? 'application/octet-stream';
    header('Content-Type: ' . $mime); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'"); header('Content-Disposition: inline; filename="bukti-' . $id . '"'); echo $d; exit;
}

// ================= 4.1 Laporan Toko =================
function halaman_laporan(array $s): void {
    butuh_peran($s, true);
    $dari = tanggal_valid(get_nilai('dari')) ?? date('Y-m-01'); $sampai = tanggal_valid(get_nilai('sampai')) ?? hari_ini();
    if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
    $r = laporan($dari, $sampai); $d = $r['daftar'];
    halaman_awal('Laporan Toko', '/laporan', $s);
    echo judul_halaman('Laporan Toko', 'Ringkasan penjualan, persediaan, retur, kadaluwarsa, barang rusak, dan pengeluaran per periode.', '<a class="btn btn-light" href="/arsip">' . ikon('archive') . 'Arsip Transaksi</a>');
    echo '<form method="get" action="/laporan" class="toolbar"><label>Dari <input type="date" name="dari" value="' . e($dari) . '"></label><label>Sampai <input type="date" name="sampai" value="' . e($sampai) . '"></label>' . tombol('Tampilkan', 'primary', 'search') . '</form>';
    echo '<div class="grid stats">' . kartu_stat('Penjualan', rupiah($r['penjualan']['total_penjualan']), $r['penjualan']['jumlah_transaksi'] . ' transaksi', 'shopping-cart') . kartu_stat('Stok total', (string) $r['persediaan']['total_stok'], $r['persediaan']['jumlah_batch'] . ' batch · ' . $r['persediaan']['produk_menipis'] . ' produk menipis', 'boxes')
        . kartu_stat('Kerugian kadaluwarsa + rusak', rupiah($r['kadaluwarsa']['total_kerugian'] + $r['rusak']['total_kerugian']), $r['kadaluwarsa']['unit'] + $r['rusak']['unit'] . ' unit', 'broken-image') . kartu_stat('Pengeluaran disetujui', rupiah($r['pengeluaran']['total_disetujui']), $r['pengeluaran']['menunggu'] . ' menunggu', 'wallet') . '</div>';
    echo kartu('Persediaan saat ini', $r['persediaan']['batch_hampir_kadaluwarsa'] . ' batch hampir kadaluwarsa · ' . $r['persediaan']['batch_dalam_retur'] . ' dalam retur', tabel(['Produk' => fn($x) => e($x['nama_produk']), 'Batch' => fn($x) => e($x['nomor_batch']), 'Stok' => fn($x) => e($x['stok_tersedia']), 'Kadaluwarsa' => fn($x) => e(tgl($x['tanggal_kadaluwarsa'])), 'Batch' => fn($x) => status_lencana($x['status_retur'])], $d['persediaan']));
    echo kartu('Retur supplier', $r['retur']['jumlah_retur'] . ' retur · ' . $r['retur']['unit_retur'] . ' unit', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_catat'])), 'Produk' => fn($x) => e($x['nama_produk']) . ' · ' . e($x['nomor_batch']), 'Supplier' => fn($x) => e($x['nama_supplier'] ?? '-'), 'Jumlah' => fn($x) => e($x['jumlah_retur']), 'Status' => fn($x) => status_lencana($x['status_retur'])], $d['retur'], 'Tidak ada retur pada periode ini.'));
    echo kartu('Barang kadaluwarsa', rupiah($r['kadaluwarsa']['total_kerugian']) . ' kerugian', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_catat'])), 'Produk' => fn($x) => e($x['nama_produk']) . ' · ' . e($x['nomor_batch']), 'Jumlah' => fn($x) => e($x['jumlah_kadaluwarsa']), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian']), 'Penanganan' => fn($x) => status_lencana($x['jenis_penanganan']) . ' ' . status_lencana($x['status_penanganan'])], $d['kadaluwarsa'], 'Tidak ada catatan pada periode ini.'));
    echo kartu('Barang rusak', rupiah($r['rusak']['total_kerugian']) . ' kerugian', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_rusak'])), 'Produk' => fn($x) => e($x['nama_produk']), 'Jumlah' => fn($x) => e($x['jumlah_rusak']), 'Jenis' => fn($x) => e($x['alasan_kerusakan']), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian'])], $d['rusak'], 'Tidak ada catatan pada periode ini.'));
    echo kartu('Pengeluaran operasional', rupiah($r['pengeluaran']['total_disetujui']) . ' disetujui', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_pengajuan'])), 'Keperluan' => fn($x) => e($x['keperluan']), 'Nominal' => fn($x) => rupiah($x['nominal']), 'Status' => fn($x) => status_lencana($x['status_persetujuan'])], $d['pengeluaran'], 'Tidak ada pengeluaran pada periode ini.'));
    halaman_akhir();
}
