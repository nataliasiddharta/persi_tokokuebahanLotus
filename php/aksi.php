<?php
// Aksi bisnis semua sub proses (1.2 - 4.1). Dipakai oleh halaman PHP; setiap kesalahan dilempar sebagai Tolak.
const ROLES = ['Pemilik', 'Kasir'];
const STATUSES = ['Aktif', 'Nonaktif'];
const KOLOM_AKUN = 'id_akun, nama_lengkap AS nama_pengguna, username, role, status_aktif AS status_akun';
const KOLOM_PRODUK = 'id_produk, kode_produk, nama_produk, kategori, satuan, harga_jual, batas_minimum_stok AS batas_stok_minimum';
const KOLOM_SUPPLIER = 'id_supplier, nama_supplier, no_telepon AS nomor_telepon, alamat, ketentuan_retur';

function ubah_baris(string $tabel, string $kunci, string $id, array $kolom): void {
    if (!$kolom) return;
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($kolom)));
    q("UPDATE $tabel SET $set WHERE $kunci = ?", [...array_values($kolom), $id]);
}
function tanggal_opsional($v): ?array {   // [nilai] bila valid (null = kosong), null bila tidak valid
    if ($v === null || $v === '') return [null];
    if (is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return [$v];
    return null;
}

function periksa_akun(array $b, bool $baru): array {
    $out = [];
    if ($baru || array_key_exists('nama_pengguna', $b)) {
        $v = trim(teks_bebas($b['nama_pengguna'] ?? ''));
        if ($v === '' || mb_strlen($v) > 100) return ['pesan' => 'Nama pengguna wajib diisi (maksimal 100 karakter).'];
        $out['nama_pengguna'] = $v;
    }
    if ($baru) {
        $u = mb_strtolower(trim(teks_bebas($b['username'] ?? '')));
        if (!preg_match('/^[a-z0-9._-]{3,50}$/D', $u)) return ['pesan' => 'Username 3-50 karakter: huruf kecil, angka, titik, garis bawah, atau strip.'];
        $out['username'] = $u;
    }
    if ($baru || (array_key_exists('kata_sandi', $b) && $b['kata_sandi'] !== '')) {
        $s = teks_bebas($b['kata_sandi'] ?? '');
        if (mb_strlen($s) < 8 || mb_strlen($s) > 200) return ['pesan' => 'Kata sandi minimal 8 karakter.'];
        $out['kata_sandi'] = $s;
    }
    if ($baru || array_key_exists('role', $b)) {
        if (!in_array($b['role'] ?? null, ROLES, true)) return ['pesan' => 'Role harus Pemilik atau Kasir.'];
        $out['role'] = $b['role'];
    }
    if ($baru || array_key_exists('status_akun', $b)) {
        $st = $b['status_akun'] ?? 'Aktif';
        if (!in_array($st, STATUSES, true)) return ['pesan' => 'Status akun harus Aktif atau Nonaktif.'];
        $out['status_akun'] = $st;
    }
    return ['nilai' => $out];
}

function periksa_produk(array $b, bool $baru, ?array $lama = null): array {
    $out = [];
    if ($baru) {
        $nama = teks($b['nama_produk'] ?? null);
        if ($nama === '' || mb_strlen($nama) > 100) return ['pesan' => 'Nama produk wajib diisi (maksimal 100 karakter).'];
        $out['nama_produk'] = $nama;
    } elseif (array_key_exists('nama_produk', $b) && mb_strtolower(teks($b['nama_produk'])) !== mb_strtolower($lama['nama_produk'])) {
        return ['pesan' => 'Nama produk tidak dapat diubah karena dipakai sebagai acuan riwayat stok dan penjualan.'];
    }
    if ($baru && ($b['kode_produk'] ?? '') === '') { /* kode dibuat otomatis */ }
    elseif ($baru || array_key_exists('kode_produk', $b)) {
        $k = teks($b['kode_produk'] ?? null);
        if (!preg_match('/^[A-Za-z0-9._-]{1,20}$/D', $k)) return ['pesan' => 'Kode produk 1-20 karakter: huruf, angka, titik, garis bawah, atau strip.'];
        $out['kode_produk'] = $k;
    }
    if ($baru || array_key_exists('kategori', $b)) {
        $kt = $baru && !array_key_exists('kategori', $b) ? 'Umum' : teks($b['kategori'] ?? null);
        if ($kt === '' || mb_strlen($kt) > 50) return ['pesan' => 'Kategori wajib diisi (maksimal 50 karakter).'];
        $out['kategori'] = $kt;
    }
    if ($baru || array_key_exists('satuan', $b)) {
        $sat = teks($b['satuan'] ?? null);
        if ($sat === '' || mb_strlen($sat) > 30) return ['pesan' => 'Satuan wajib diisi (maksimal 30 karakter).'];
        $out['satuan'] = $sat;
    }
    if ($baru || array_key_exists('harga_jual', $b)) {
        $h = bulat($b['harga_jual'] ?? null, 1, 1000000000);
        if ($h === null) return ['pesan' => 'Harga jual harus berupa bilangan bulat lebih besar dari 0.'];
        $out['harga_jual'] = $h;
    }
    if ($baru || array_key_exists('batas_stok_minimum', $b)) {
        $mn = bulat($b['batas_stok_minimum'] ?? null, 0, 1000000);
        if ($mn === null) return ['pesan' => 'Batas stok minimum harus berupa bilangan bulat 0 atau lebih.'];
        $out['batas_stok_minimum'] = $mn;
    }
    return ['nilai' => $out];
}
function produk_cari(string $id) { return q('SELECT ' . KOLOM_PRODUK . ' FROM produk WHERE id_produk = ? LIMIT 1', [$id])->fetch() ?: null; }

function periksa_supplier(array $b, bool $baru): array {
    $out = [];
    if ($baru || array_key_exists('nama_supplier', $b)) {
        $v = teks($b['nama_supplier'] ?? null);
        if ($v === '' || mb_strlen($v) > 100) return ['pesan' => 'Nama supplier wajib diisi (maksimal 100 karakter).'];
        $out['nama_supplier'] = $v;
    }
    if ($baru || array_key_exists('nomor_telepon', $b)) {
        $v = teks($b['nomor_telepon'] ?? null);
        if (!preg_match('/^[0-9+()\-\s]{6,20}$/D', $v) || strlen(preg_replace('/\D/', '', $v)) < 6) return ['pesan' => 'Nomor telepon tidak valid (6-20 karakter: angka, spasi, +, -, atau tanda kurung).'];
        $out['nomor_telepon'] = $v;
    }
    if ($baru || array_key_exists('alamat', $b)) {
        $v = teks($b['alamat'] ?? null);
        if ($v === '' || mb_strlen($v) > 255) return ['pesan' => 'Alamat wajib diisi (maksimal 255 karakter).'];
        $out['alamat'] = $v;
    }
    if ($baru || array_key_exists('ketentuan_retur', $b)) {
        $v = $baru && !array_key_exists('ketentuan_retur', $b) ? 'BisaRetur' : ($b['ketentuan_retur'] ?? null);
        if (!in_array($v, ['BisaRetur', 'NoRetur'], true)) return ['pesan' => 'Ketentuan retur harus BisaRetur atau NoRetur.'];
        $out['ketentuan_retur'] = $v;
    }
    return ['nilai' => $out];
}
function supplier_cari(string $id) { return q('SELECT ' . KOLOM_SUPPLIER . ' FROM supplier WHERE id_supplier = ? LIMIT 1', [$id])->fetch() ?: null; }

// ================= Pembantu umum =================
class Tolak extends Exception { public function __construct(public int $kode, string $pesan) { parent::__construct($pesan); } }
function tolak(int $kode, string $pesan): never { throw new Tolak($kode, $pesan); }

// Menjalankan fn dalam satu transaksi database (commit bila selesai, rollback bila gagal)
function transaksi(callable $fn) {
    $pdo = pdo();
    try { $pdo->beginTransaction(); $r = $fn(); $pdo->commit(); return $r; }
    catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && duplikat($e)) tolak(409, 'Data dengan nomor tersebut sudah ada (nomor transaksi atau nomor batch kembar).');
        throw $e;
    }
}
function stok_total(string $id_produk): int { return (int) q('SELECT COALESCE(SUM(stok_tersedia), 0) AS t FROM persediaan WHERE id_produk = ?', [$id_produk])->fetch()['t']; }
function status_stok(int $stok, int $min): string { return $stok === 0 ? 'Habis' : ($stok <= $min ? 'Menipis' : 'Aman'); }
function produk_ada(string $id): array {
    $r = q('SELECT id_produk, nama_produk, harga_jual, batas_minimum_stok AS batas_stok_minimum FROM produk WHERE id_produk = ?', [$id])->fetch();
    if (!$r) tolak(404, 'Produk tidak ditemukan.');
    return $r;
}
function id_produk_dari($v): string { $id = id_valid($v); if ($id === null) tolak(400, 'Produk tidak valid.'); return $id; }
function id_opsional($v, string $pesan): ?string { if ($v === null || $v === '') return null; $id = id_valid($v); if ($id === null) tolak(400, $pesan); return $id; }
function isi_teks($v, string $nama, int $maks, bool $wajib = true): string {
    $t = is_string($v) ? trim($v) : '';
    if ($wajib && $t === '') tolak(400, "$nama wajib diisi (maksimal $maks karakter).");
    if (mb_strlen($t) > $maks) tolak(400, "$nama maksimal $maks karakter.");
    return $t;
}
function jumlah_valid($v, string $pesan, int $maks = 1000000): int { $n = bulat($v, 1, $maks); if ($n === null) tolak(400, $pesan); return $n; }
function like_aman(string $t): string { return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $t); }   // untuk LIKE ... ESCAPE '!'

// Mengurangi stok produk per batch, yang paling cepat kadaluwarsa lebih dulu (FEFO). Batch Normal didahulukan.
// $id_batch (opsional) membatasi pengambilan pada satu batch. Mengembalikan [[id_persediaan, jumlah], ...].
function ambil(string $id_produk, int $jumlah, ?string $id_batch = null, bool $hanya_normal = false): array {
    $sql = 'SELECT id_persediaan, stok_tersedia FROM persediaan WHERE id_produk = ? AND stok_tersedia > 0'
        . ($hanya_normal ? " AND status_retur = 'Normal'" : '') . ($id_batch ? ' AND id_persediaan = ?' : '')
        . " ORDER BY (status_retur = 'Normal') DESC, (tanggal_kadaluwarsa IS NULL), tanggal_kadaluwarsa, id_persediaan";
    $sisa = $jumlah; $hasil = [];
    foreach (q($sql, $id_batch ? [$id_produk, $id_batch] : [$id_produk])->fetchAll() as $b) {
        if ($sisa <= 0) break;
        $ini = min($sisa, (int) $b['stok_tersedia']);
        $u = q('UPDATE persediaan SET stok_tersedia = stok_tersedia - ? WHERE id_persediaan = ? AND stok_tersedia >= ?', [$ini, $b['id_persediaan'], $ini]);
        if ($u->rowCount() !== 1) tolak(409, 'Stok berubah saat diproses. Silakan coba lagi.');
        $hasil[] = [$b['id_persediaan'], $ini]; $sisa -= $ini;
    }
    if ($sisa > 0) tolak(409, 'Stok tidak mencukupi.');
    return $hasil;
}
// Supplier asal sebuah batch (lewat detail_restok dengan produk dan nomor batch yang sama), atau null
function supplier_batch(string $id_persediaan): ?array {
    return q('SELECT s.id_supplier, s.nama_supplier, s.ketentuan_retur FROM persediaan p JOIN detail_restok d ON d.id_produk = p.id_produk AND d.nomor_batch = p.nomor_batch JOIN restok r ON r.id_restok = d.id_restok JOIN supplier s ON s.id_supplier = r.id_supplier WHERE p.id_persediaan = ? ORDER BY r.tanggal_restok DESC, r.id_restok DESC LIMIT 1', [$id_persediaan])->fetch() ?: null;
}
function supplier_ada($v): string {
    $id = id_valid($v);
    if ($id === null || !q('SELECT 1 FROM supplier WHERE id_supplier = ?', [$id])->fetch()) tolak(400, 'Supplier tidak ditemukan.');
    return $id;
}

// ================= 1.2 Mengelola Akun (Pemilik Toko) =================
function akun_daftar(): array { return q('SELECT ' . KOLOM_AKUN . ' FROM akun_pengguna ORDER BY id_akun')->fetchAll(); }
function akun_cari(string $id): ?array { return q('SELECT ' . KOLOM_AKUN . ' FROM akun_pengguna WHERE id_akun = ?', [$id])->fetch() ?: null; }
function akun_tambah(array $b): string {
    $r = periksa_akun($b, true);
    if (isset($r['pesan'])) tolak(400, $r['pesan']);
    $n = $r['nilai'];
    try {
        $id = id_baru('akun_pengguna', 'id_akun', 'AKN');
        q('INSERT INTO akun_pengguna (id_akun, nama_lengkap, username, password, role, status_aktif) VALUES (?, ?, ?, ?, ?, ?)', [$id, $n['nama_pengguna'], $n['username'], hash_sandi($n['kata_sandi']), $n['role'], $n['status_akun']]);
    } catch (PDOException $e) { if (duplikat($e)) tolak(409, 'Username sudah dipakai akun lain.'); throw $e; }
    return $id;
}
function akun_ubah(string $id, array $b): void {
    $akun = akun_cari($id);
    if (!$akun) tolak(404, 'Akun tidak ditemukan.');
    $r = periksa_akun($b, false);
    if (isset($r['pesan'])) tolak(400, $r['pesan']);
    $n = $r['nilai'];
    $pemilikAktifSetelah = ($n['role'] ?? $akun['role']) === 'Pemilik' && ($n['status_akun'] ?? $akun['status_akun']) === 'Aktif';
    $pemilikAktifSekarang = $akun['role'] === 'Pemilik' && $akun['status_akun'] === 'Aktif';
    if ($pemilikAktifSekarang && !$pemilikAktifSetelah && (int) q("SELECT COUNT(*) AS n FROM akun_pengguna WHERE role = 'Pemilik' AND status_aktif = 'Aktif' AND id_akun <> ?", [$id])->fetch()['n'] === 0)
        tolak(409, 'Minimal harus ada satu akun Pemilik yang aktif.');
    $kolom = [];
    foreach (['nama_pengguna' => 'nama_lengkap', 'role' => 'role', 'status_akun' => 'status_aktif'] as $k => $kol) if (isset($n[$k])) $kolom[$kol] = $n[$k];
    if (isset($n['kata_sandi'])) $kolom['password'] = hash_sandi($n['kata_sandi']);
    ubah_baris('akun_pengguna', 'id_akun', $id, $kolom);
}

// ================= 2.1 Mengelola Data Produk (Pemilik Toko) =================
function produk_daftar(): array { return q('SELECT ' . KOLOM_PRODUK . ', COALESCE((SELECT SUM(b.stok_tersedia) FROM persediaan b WHERE b.id_produk = produk.id_produk), 0) AS stok FROM produk ORDER BY nama_produk')->fetchAll(); }
function produk_tambah(array $b): string {
    $r = periksa_produk($b, true);
    if (isset($r['pesan'])) tolak(400, $r['pesan']);
    $n = $r['nilai'];
    $awal = ($b['stok_awal'] ?? '') === '' ? 0 : bulat($b['stok_awal'], 0, 1000000);
    $exp = tanggal_opsional($b['tanggal_kedaluwarsa'] ?? null);
    if ($awal === null || $exp === null) tolak(400, 'Stok awal atau tanggal kedaluwarsa tidak valid.');
    return transaksi(function () use ($n, $awal, $exp) {
        try {
            $id = id_baru('produk', 'id_produk', 'PRD');
            q('INSERT INTO produk (id_produk, kode_produk, nama_produk, kategori, satuan, harga_jual, batas_minimum_stok) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $n['kode_produk'] ?? ('SKU' . substr($id, 3)), $n['nama_produk'], $n['kategori'], $n['satuan'], $n['harga_jual'], $n['batas_stok_minimum']]);
        } catch (PDOException $e) { if (duplikat($e)) tolak(409, str_contains($e->getMessage(), 'kode') ? 'Kode produk sudah dipakai produk lain.' : 'Produk dengan nama tersebut sudah terdaftar.'); throw $e; }
        if ($awal > 0) buat_batch($id, $awal, $exp[0]);   // stok awal menjadi satu batch persediaan (DS 4)
        return $id;
    });
}
function produk_ubah(string $id, array $b): void {
    $lama = produk_cari($id);
    if (!$lama) tolak(404, 'Produk tidak ditemukan.');
    $r = periksa_produk($b, false, $lama);
    if (isset($r['pesan'])) tolak(400, $r['pesan']);
    $kol = [];
    foreach ($r['nilai'] as $k => $v) $kol[$k === 'batas_stok_minimum' ? 'batas_minimum_stok' : $k] = $v;
    try { ubah_baris('produk', 'id_produk', $id, $kol); } catch (PDOException $e) { if (duplikat($e)) tolak(409, 'Kode produk sudah dipakai produk lain.'); throw $e; }
}

// ================= 2.2 Mengelola Data Supplier (Pemilik Toko) =================
function supplier_daftar(): array { return q('SELECT ' . KOLOM_SUPPLIER . ' FROM supplier ORDER BY id_supplier')->fetchAll(); }
function supplier_tambah(array $b): string {
    $r = periksa_supplier($b, true);
    if (isset($r['pesan'])) tolak(400, $r['pesan']);
    $n = $r['nilai'];
    try {
        $id = id_baru('supplier', 'id_supplier', 'SUP');
        q('INSERT INTO supplier (id_supplier, nama_supplier, no_telepon, alamat, ketentuan_retur) VALUES (?, ?, ?, ?, ?)', [$id, $n['nama_supplier'], $n['nomor_telepon'], $n['alamat'], $n['ketentuan_retur']]);
    } catch (PDOException $e) { if (duplikat($e)) tolak(409, 'Supplier dengan nama tersebut sudah terdaftar.'); throw $e; }
    return $id;
}
function supplier_ubah(string $id, array $b): void {
    if (!supplier_cari($id)) tolak(404, 'Supplier tidak ditemukan.');
    $r = periksa_supplier($b, false);
    if (isset($r['pesan'])) tolak(400, $r['pesan']);
    $kol = $r['nilai']; if (isset($kol['nomor_telepon'])) { $kol['no_telepon'] = $kol['nomor_telepon']; unset($kol['nomor_telepon']); }
    try { ubah_baris('supplier', 'id_supplier', $id, $kol); } catch (PDOException $e) { if (duplikat($e)) tolak(409, 'Supplier dengan nama tersebut sudah terdaftar.'); throw $e; }
}

// ================= 3.1 Mengelola Transaksi Penjualan (Kasir dan Pemilik Toko) =================
function nomor_struk_berikut(): string {
    $r = q("SELECT nomor_struk FROM penjualan WHERE nomor_struk LIKE 'TRX-%' ORDER BY LENGTH(nomor_struk) DESC, nomor_struk DESC LIMIT 1")->fetch();
    return 'TRX-' . str_pad((string) ($r ? (int) substr($r['nomor_struk'], 4) + 1 : 1), 4, '0', STR_PAD_LEFT);
}
// $items: [id_produk => jumlah]. Harga satuan selalu dari tabel produk.
function jual(array $items, string $metode, ?string $bayarMentah, string $id_akun): array {
    if (!$items || count($items) > 100) tolak(400, 'Keranjang kosong atau terlalu besar.');
    $metodeBayar = ['Tunai' => 'Tunai', 'QRIS' => 'QRIS', 'Transfer bank' => 'TransferBank', 'TransferBank' => 'TransferBank'][$metode] ?? null;
    if (!$metodeBayar) tolak(400, 'Metode pembayaran tidak valid.');
    return transaksi(function () use ($items, $metodeBayar, $bayarMentah, $id_akun) {
        $total = 0; $detail = [];
        foreach ($items as $id => $jmlMentah) {
            $jml = bulat($jmlMentah, 1, 1000000);
            if ($jml === null) tolak(400, 'Jumlah tidak valid.');
            $pr = produk_ada(id_produk_dari((string) $id));
            foreach (ambil($pr['id_produk'], $jml, null, true) as [$pid, $n]) { $sub = $n * (int) $pr['harga_jual']; $detail[] = [$pid, $n, (int) $pr['harga_jual'], $sub]; $total += $sub; }
        }
        $bayar = ($bayarMentah === null || $bayarMentah === '') ? $total : bulat($bayarMentah, 0, 1000000000000);
        if ($bayar === null || $bayar < $total) tolak(400, 'Nominal pembayaran belum mencukupi.');
        $idj = id_baru('penjualan', 'id_penjualan', 'PNJ'); $nomor = nomor_struk_berikut();
        q('INSERT INTO penjualan (id_penjualan, id_akun, nomor_struk, tanggal_transaksi, total_harga, nominal_bayar, kembalian, metode_bayar) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$idj, $id_akun, $nomor, sekarang(), $total, $bayar, $bayar - $total, $metodeBayar]);
        foreach ($detail as [$pid, $n, $h, $sub]) q('INSERT INTO detail_penjualan (id_detail_penjualan, id_penjualan, id_persediaan, jumlah, harga_satuan, subtotal, diskon) VALUES (?, ?, ?, ?, ?, ?, 0)', [id_baru('detail_penjualan', 'id_detail_penjualan', 'DPJ'), $idj, $pid, $n, $h, $sub]);
        return ['id_penjualan' => $idj, 'nomor_struk' => $nomor, 'total' => $total, 'bayar' => $bayar, 'kembalian' => $bayar - $total];
    });
}
function struk_cari(string $nomor): ?array {
    $t = q('SELECT j.*, a.nama_lengkap FROM penjualan j JOIN akun_pengguna a ON a.id_akun = j.id_akun WHERE j.nomor_struk = ?', [$nomor])->fetch();
    if (!$t) return null;
    $t['items'] = q('SELECT p.nama_produk, b.nomor_batch, d.jumlah, d.harga_satuan, d.subtotal FROM detail_penjualan d JOIN persediaan b ON b.id_persediaan = d.id_persediaan JOIN produk p ON p.id_produk = b.id_produk WHERE d.id_penjualan = ? ORDER BY d.id_detail_penjualan', [$t['id_penjualan']])->fetchAll();
    return $t;
}

// ================= 3.2 Mengelola Persediaan =================
function persediaan_cari(string $kata): array {
    $kata = mb_substr(trim($kata), 0, 100);
    $rows = q('SELECT b.id_persediaan, b.nomor_batch, p.id_produk, p.nama_produk, p.satuan, b.stok_tersedia, p.batas_minimum_stok, b.status_retur, b.tanggal_kadaluwarsa FROM persediaan b JOIN produk p ON p.id_produk = b.id_produk'
        . ($kata !== '' ? " WHERE p.nama_produk LIKE ? ESCAPE '!' OR p.id_produk = ?" : '') . ' ORDER BY p.nama_produk, (b.tanggal_kadaluwarsa IS NULL), b.tanggal_kadaluwarsa, b.id_persediaan LIMIT 500',
        $kata !== '' ? ['%' . like_aman($kata) . '%', $kata] : [])->fetchAll();
    return array_map(fn($r) => $r + ['status_stok' => status_stok((int) $r['stok_tersedia'], (int) $r['batas_minimum_stok'])], $rows);
}
// Pengingat restock, peringatan kadaluwarsa (Pemilik), dan peringatan batch dalam retur "No Retur" (Kasir dan Pemilik)
function peringatan(bool $pemilik): array {
    $h = ['restock' => [], 'kadaluwarsa' => [], 'dalam_retur' => q("SELECT b.nomor_batch, p.nama_produk, b.stok_tersedia FROM persediaan b JOIN produk p ON p.id_produk = b.id_produk WHERE b.status_retur = 'DalamRetur' ORDER BY p.nama_produk")->fetchAll()];
    // Peringatan No Retur (Kasir dan Pemilik): batch yang hampir/sudah kadaluwarsa dari supplier berketentuan NoRetur (tidak bisa dikembalikan)
    $h['no_retur'] = q("SELECT DISTINCT b.nomor_batch, p.nama_produk, b.stok_tersedia, b.tanggal_kadaluwarsa, s.nama_supplier FROM persediaan b JOIN produk p ON p.id_produk = b.id_produk JOIN detail_restok d ON d.id_produk = b.id_produk AND d.nomor_batch = b.nomor_batch JOIN restok r ON r.id_restok = d.id_restok JOIN supplier s ON s.id_supplier = r.id_supplier WHERE s.ketentuan_retur = 'NoRetur' AND b.stok_tersedia > 0 AND b.tanggal_kadaluwarsa IS NOT NULL AND b.tanggal_kadaluwarsa <= ? ORDER BY b.tanggal_kadaluwarsa", [date('Y-m-d', time() + 30 * 86400)])->fetchAll();
    if (!$pemilik) return $h;
    foreach (q('SELECT p.id_produk, p.nama_produk, p.batas_minimum_stok, COALESCE((SELECT SUM(stok_tersedia) FROM persediaan b WHERE b.id_produk = p.id_produk), 0) AS stok FROM produk p ORDER BY p.nama_produk')->fetchAll() as $r) {
        $st = status_stok((int) $r['stok'], (int) $r['batas_minimum_stok']);
        if ($st !== 'Aman') $h['restock'][] = ['stok' => (int) $r['stok'], 'status_stok' => $st] + $r;
    }
    $hari = hari_ini();
    foreach (q('SELECT b.nomor_batch, p.nama_produk, b.stok_tersedia, b.tanggal_kadaluwarsa FROM persediaan b JOIN produk p ON p.id_produk = b.id_produk WHERE b.stok_tersedia > 0 AND b.tanggal_kadaluwarsa IS NOT NULL AND b.tanggal_kadaluwarsa <= ? ORDER BY b.tanggal_kadaluwarsa', [date('Y-m-d', time() + 30 * 86400)])->fetchAll() as $k)
        $h['kadaluwarsa'][] = $k + ['sudah' => substr((string) $k['tanggal_kadaluwarsa'], 0, 10) <= $hari];
    return $h;
}
function restok(array $B, string $id_akun): array {
    $nota = isi_teks($B['nomor_nota'] ?? null, 'Nomor nota', 25);
    $jml = jumlah_valid($B['jumlah_masuk'] ?? null, 'Jumlah masuk harus bilangan bulat lebih dari 0.');
    $adaExp = isset($B['tanggal_kedaluwarsa']) && $B['tanggal_kedaluwarsa'] !== '';
    $exp = $adaExp ? tanggal_valid($B['tanggal_kedaluwarsa']) : null;
    if ($adaExp && $exp === null) tolak(400, 'Tanggal kedaluwarsa tidak valid.');
    $harga = isset($B['harga_beli']) && $B['harga_beli'] !== '' ? bulat($B['harga_beli'], 0, 1000000000) : 0;
    if ($harga === null) tolak(400, 'Harga beli harus bilangan bulat 0 atau lebih.');
    return transaksi(function () use ($B, $id_akun, $nota, $jml, $exp, $harga) {
        $sup = supplier_ada($B['id_supplier'] ?? null);
        $pr = produk_ada(id_produk_dari($B['id_produk'] ?? null));
        [$idp, $nomorBatch] = buat_batch($pr['id_produk'], $jml, $exp);
        $idr = id_baru('restok', 'id_restok', 'RST');
        q('INSERT INTO restok (id_restok, id_supplier, id_akun, nomor_nota, tanggal_restok, total_biaya) VALUES (?, ?, ?, ?, ?, ?)', [$idr, $sup, $id_akun, $nota, sekarang(), $jml * $harga]);
        q('INSERT INTO detail_restok (id_detail_restok, id_restok, id_produk, nomor_batch, tanggal_kadaluwarsa, jumlah_masuk, harga_beli) VALUES (?, ?, ?, ?, ?, ?, ?)', [id_baru('detail_restok', 'id_detail_restok', 'DRS'), $idr, $pr['id_produk'], $nomorBatch, $exp ? "$exp 00:00:00" : null, $jml, $harga]);
        $total = stok_total($pr['id_produk']);
        return ['nomor_batch' => $nomorBatch, 'stok' => $total, 'status_stok' => status_stok($total, (int) $pr['batas_stok_minimum']), 'minimum' => (int) $pr['batas_stok_minimum'], 'nama' => $pr['nama_produk']];
    });
}

// ================= 3.3 Mengelola Repack (Pemilik Toko) =================
function repack(array $B, string $id_akun): array {
    $pakai = jumlah_valid($B['jumlah_induk_digunakan'] ?? null, 'Jumlah induk yang digunakan harus bilangan bulat lebih dari 0.');
    $hasil = jumlah_valid($B['jumlah_kemasan_dihasilkan'] ?? null, 'Jumlah kemasan dihasilkan harus bilangan bulat lebih dari 0.');
    $ket = isi_teks($B['keterangan'] ?? '', 'Keterangan', 255, false);
    return transaksi(function () use ($B, $id_akun, $pakai, $hasil, $ket) {
        $idInduk = id_opsional($B['id_batch_induk'] ?? null, 'Batch induk tidak valid.');
        $pr = produk_ada(id_produk_dari($B['id_produk'] ?? null));
        $cand = q("SELECT id_persediaan, tanggal_kadaluwarsa FROM persediaan WHERE id_produk = ? AND status_retur = 'Normal' AND stok_tersedia >= ?" . ($idInduk ? ' AND id_persediaan = ?' : '') . ' ORDER BY (tanggal_kadaluwarsa IS NULL), tanggal_kadaluwarsa, id_persediaan', $idInduk ? [$pr['id_produk'], $pakai, $idInduk] : [$pr['id_produk'], $pakai])->fetch();
        if (!$cand) tolak(409, 'Tidak ada batch dengan stok yang cukup untuk repack.');
        ambil($pr['id_produk'], $pakai, $cand['id_persediaan']);
        [$idh, $nomorBatch] = buat_batch($pr['id_produk'], $hasil, $cand['tanggal_kadaluwarsa']);   // batch hasil memakai kadaluwarsa batch induk
        q('INSERT INTO repack (id_repack, id_akun, id_persediaan_asal, id_persediaan_hasil, tanggal_repack, jumlah_asal, jumlah_hasil, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [id_baru('repack', 'id_repack', 'RPK'), $id_akun, $cand['id_persediaan'], $idh, hari_ini(), $pakai, $hasil, $ket !== '' ? $ket : null]);
        return ['nomor_batch' => $nomorBatch, 'hasil' => $hasil, 'nama' => $pr['nama_produk'], 'stok' => stok_total($pr['id_produk'])];
    });
}
function repack_daftar(): array {
    return q('SELECT x.id_repack, x.tanggal_repack, p.nama_produk, a.nomor_batch AS batch_asal, h.nomor_batch AS batch_hasil, x.jumlah_asal, x.jumlah_hasil, x.keterangan FROM repack x JOIN persediaan a ON a.id_persediaan = x.id_persediaan_asal JOIN persediaan h ON h.id_persediaan = x.id_persediaan_hasil JOIN produk p ON p.id_produk = a.id_produk ORDER BY x.id_repack DESC LIMIT 50')->fetchAll();
}

// ================= 3.4 Mengelola Barang Rusak (Pemilik Toko) =================
function barang_rusak(array $B, string $id_akun): array {
    $idB = id_valid($B['id_batch'] ?? null); if ($idB === null) tolak(400, 'Batch tidak valid.');
    $jml = jumlah_valid($B['jumlah_rusak'] ?? null, 'Jumlah rusak harus bilangan bulat lebih dari 0.');
    $alasan = isi_teks($B['jenis_kerusakan'] ?? null, 'Jenis kerusakan', 50); $ket = isi_teks($B['keterangan'] ?? '', 'Keterangan', 255, false);
    return transaksi(function () use ($id_akun, $idB, $jml, $alasan, $ket) {
        $x = q('SELECT id_produk FROM persediaan WHERE id_persediaan = ?', [$idB])->fetch();
        if (!$x) tolak(404, 'Batch tidak ditemukan.');
        $pr = produk_ada($x['id_produk']); $nilai = $jml * (int) $pr['harga_jual'];   // kerugian = jumlah x harga jual
        ambil($pr['id_produk'], $jml, $idB);
        q('INSERT INTO barang_rusak (id_barang_rusak, id_persediaan, id_akun, tanggal_rusak, jumlah_rusak, alasan_kerusakan, keterangan, nilai_kerugian) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [id_baru('barang_rusak', 'id_barang_rusak', 'RSK'), $idB, $id_akun, sekarang(), $jml, $alasan, $ket !== '' ? $ket : null, $nilai]);
        return ['nilai' => $nilai, 'jumlah' => $jml, 'nama' => $pr['nama_produk']];
    });
}
function rusak_daftar(): array {
    return q('SELECT r.id_barang_rusak, p.nama_produk, b.nomor_batch, r.tanggal_rusak, r.jumlah_rusak, r.alasan_kerusakan, r.keterangan, r.nilai_kerugian FROM barang_rusak r JOIN persediaan b ON b.id_persediaan = r.id_persediaan JOIN produk p ON p.id_produk = b.id_produk ORDER BY r.id_barang_rusak DESC LIMIT 100')->fetchAll();
}

// ================= 3.5 Mengelola Barang Kadaluwarsa (Pemilik Toko) =================
function kadaluwarsa_catat(array $B, string $id_akun): array {
    $idB = id_valid($B['id_batch'] ?? null); if ($idB === null) tolak(400, 'Batch tidak valid.');
    $jml = jumlah_valid($B['jumlah_kadaluwarsa'] ?? null, 'Jumlah kadaluwarsa harus bilangan bulat lebih dari 0.');
    $jenisBody = $B['jenis_penanganan'] ?? null;
    if ($jenisBody !== null && $jenisBody !== '' && !in_array($jenisBody, ['BisaRetur', 'NoRetur'], true)) tolak(400, 'Jenis penanganan harus BisaRetur atau NoRetur.');
    $ket = isi_teks($B['keterangan'] ?? '', 'Keterangan', 255, false);
    return transaksi(function () use ($id_akun, $idB, $jml, $jenisBody, $ket) {
        $x = q('SELECT id_produk, tanggal_kadaluwarsa FROM persediaan WHERE id_persediaan = ?', [$idB])->fetch();
        if (!$x) tolak(404, 'Batch tidak ditemukan.');
        if (!$x['tanggal_kadaluwarsa']) tolak(400, 'Batch ini tidak memiliki tanggal kadaluwarsa.');
        if (substr((string) $x['tanggal_kadaluwarsa'], 0, 10) > hari_ini()) tolak(400, 'Batch ini belum melewati tanggal kadaluwarsa.');
        $pr = produk_ada($x['id_produk']); $nilai = $jml * (int) $pr['harga_jual'];
        $sup = supplier_batch($idB);
        $jenis = $jenisBody ?: ($sup && $sup['ketentuan_retur'] === 'BisaRetur' ? 'BisaRetur' : 'NoRetur');
        ambil($pr['id_produk'], $jml, $idB);
        q('INSERT INTO barang_kadaluwarsa (id_kadaluwarsa, id_akun, id_persediaan, tanggal_catat, jumlah_kadaluwarsa, jenis_penanganan, status_penanganan, nilai_kerugian, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [id_baru('barang_kadaluwarsa', 'id_kadaluwarsa', 'KDL'), $id_akun, $idB, sekarang(), $jml, $jenis, $jenis === 'BisaRetur' ? 'MenungguRetur' : 'Dihapuskan', $nilai, $ket !== '' ? $ket : null]);
        return ['jenis' => $jenis, 'nilai' => $nilai, 'jumlah' => $jml, 'nama' => $pr['nama_produk']];
    });
}
function kadaluwarsa_daftar(): array {
    $rows = q("SELECT k.id_kadaluwarsa, k.id_persediaan, b.nomor_batch, p.nama_produk, k.tanggal_catat, k.jumlah_kadaluwarsa, k.nilai_kerugian, k.jenis_penanganan, k.status_penanganan, k.jumlah_kadaluwarsa - COALESCE((SELECT SUM(r.jumlah_retur) FROM retur r WHERE r.id_kadaluwarsa = k.id_kadaluwarsa AND r.status_retur <> 'Ditolak'), 0) AS sisa_retur FROM barang_kadaluwarsa k JOIN persediaan b ON b.id_persediaan = k.id_persediaan JOIN produk p ON p.id_produk = b.id_produk ORDER BY k.id_kadaluwarsa DESC LIMIT 100")->fetchAll();
    foreach ($rows as &$r) { $sp = supplier_batch($r['id_persediaan']); $r['nama_supplier'] = $sp['nama_supplier'] ?? null; $r['sisa_retur'] = $r['jenis_penanganan'] === 'BisaRetur' ? (int) $r['sisa_retur'] : 0; }
    return $rows;
}

// ================= 3.6 Mengelola Barang Retur / retur supplier (Pemilik Toko) =================
function sinkron_status_batch(string $id_persediaan): void {
    $buka = q("SELECT 1 FROM retur WHERE id_persediaan = ? AND id_kadaluwarsa IS NULL AND status_retur IN ('Diajukan', 'ProsesRetur')", [$id_persediaan])->fetch();
    q('UPDATE persediaan SET status_retur = ? WHERE id_persediaan = ?', [$buka ? 'DalamRetur' : 'Normal', $id_persediaan]);
}
function sinkron_status_kadaluwarsa(string $id_kdl): void {
    $k = q('SELECT jumlah_kadaluwarsa, jenis_penanganan FROM barang_kadaluwarsa WHERE id_kadaluwarsa = ?', [$id_kdl])->fetch();
    if (!$k || $k['jenis_penanganan'] !== 'BisaRetur') return;
    $aktif = (int) q("SELECT COUNT(*) AS n FROM retur WHERE id_kadaluwarsa = ? AND status_retur IN ('Diajukan', 'ProsesRetur')", [$id_kdl])->fetch()['n'];
    $selesai = (int) q("SELECT COALESCE(SUM(jumlah_retur), 0) AS t FROM retur WHERE id_kadaluwarsa = ? AND status_retur = 'Selesai'", [$id_kdl])->fetch()['t'];
    q('UPDATE barang_kadaluwarsa SET status_penanganan = ? WHERE id_kadaluwarsa = ?', [$selesai >= (int) $k['jumlah_kadaluwarsa'] ? 'SelesaiRetur' : ($aktif || $selesai ? 'DalamRetur' : 'MenungguRetur'), $id_kdl]);
}
// Tanpa id_kadaluwarsa: batch dipilih, stok disesuaikan. Dengan id_kadaluwarsa (dari 3.5): stok sudah dikurangi, hanya retur yang dicatat.
function retur_catat(array $B, string $id_akun): string {
    $jml = jumlah_valid($B['jumlah_retur'] ?? null, 'Jumlah retur harus bilangan bulat lebih dari 0.');
    $status = $B['status_retur'] ?? null;
    if (!in_array($status, ['Diajukan', 'ProsesRetur', 'Selesai'], true)) tolak(400, 'Status proses retur tidak valid.');
    $alasan = isi_teks($B['keterangan'] ?? null, 'Keterangan retur', 255);
    return transaksi(function () use ($B, $id_akun, $jml, $status, $alasan) {
        $idB = id_opsional($B['id_batch'] ?? null, 'Batch tidak valid.'); $idK = id_opsional($B['id_kadaluwarsa'] ?? null, 'Data barang kadaluwarsa tidak valid.');
        $tglRetur = $status === 'Selesai' ? hari_ini() : null;
        $supBody = isset($B['id_supplier']) && $B['id_supplier'] !== '' ? supplier_ada($B['id_supplier']) : null;
        if ($idK) {
            $k = q('SELECT id_persediaan, jumlah_kadaluwarsa, jenis_penanganan FROM barang_kadaluwarsa WHERE id_kadaluwarsa = ?', [$idK])->fetch();
            if (!$k) tolak(404, 'Data barang kadaluwarsa tidak ditemukan.');
            if ($k['jenis_penanganan'] !== 'BisaRetur') tolak(409, 'Barang kadaluwarsa ini ditetapkan NoRetur (dihapuskan), tidak dapat diretur.');
            $sudah = (int) q("SELECT COALESCE(SUM(jumlah_retur), 0) AS t FROM retur WHERE id_kadaluwarsa = ? AND status_retur <> 'Ditolak'", [$idK])->fetch()['t'];
            if ($jml > (int) $k['jumlah_kadaluwarsa'] - $sudah) tolak(409, 'Jumlah retur melebihi sisa barang kadaluwarsa yang belum diretur.');
            $sup = $supBody ?: (supplier_batch($k['id_persediaan'])['id_supplier'] ?? null);
            if (!$sup) tolak(400, 'Supplier wajib dipilih.');
            $id = id_baru('retur', 'id_retur', 'RTR');
            q('INSERT INTO retur (id_retur, id_persediaan, id_supplier, id_akun, id_kadaluwarsa, tanggal_catat, tanggal_retur, jumlah_retur, status_retur, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$id, $k['id_persediaan'], $sup, $id_akun, $idK, hari_ini(), $tglRetur, $jml, $status, $alasan]);
            sinkron_status_kadaluwarsa($idK);
            return $id;
        }
        $idP = null;
        if ($idB) { $x = q('SELECT id_produk FROM persediaan WHERE id_persediaan = ?', [$idB])->fetch(); if (!$x) tolak(404, 'Batch tidak ditemukan.'); $idP = $x['id_produk']; }
        if (!$idP) tolak(400, 'Pilih barang kadaluwarsa atau batch yang akan diretur.');
        $pr = produk_ada($idP); $last = null;
        foreach (ambil($pr['id_produk'], $jml, $idB) as [$pid, $n]) {
            $sup = $supBody ?: (supplier_batch($pid)['id_supplier'] ?? null);
            if (!$sup) tolak(400, 'Supplier wajib dipilih (batch ini tidak punya riwayat restok).');
            $last = id_baru('retur', 'id_retur', 'RTR');
            q('INSERT INTO retur (id_retur, id_persediaan, id_supplier, id_akun, tanggal_catat, tanggal_retur, jumlah_retur, status_retur, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$last, $pid, $sup, $id_akun, hari_ini(), $tglRetur, $n, $status, $alasan]);
            sinkron_status_batch($pid);
        }
        return $last;
    });
}
function retur_ubah_status(string $id, string $baru): void {
    if (!in_array($baru, ['ProsesRetur', 'Selesai', 'Ditolak'], true)) tolak(400, 'Status proses retur tidak valid.');
    transaksi(function () use ($id, $baru) {
        $x = q('SELECT id_persediaan, id_kadaluwarsa, jumlah_retur, status_retur FROM retur WHERE id_retur = ?', [$id])->fetch();
        if (!$x) tolak(404, 'Data retur tidak ditemukan.');
        if (in_array($x['status_retur'], ['Selesai', 'Ditolak'], true)) tolak(409, $x['status_retur'] === 'Selesai' ? 'Retur sudah selesai.' : 'Retur sudah ditolak.');
        if ($x['status_retur'] === $baru) tolak(409, 'Status retur tidak berubah.');
        q('UPDATE retur SET status_retur = ?, tanggal_retur = ? WHERE id_retur = ?', [$baru, $baru === 'Selesai' ? hari_ini() : null, $id]);
        if ($baru === 'Ditolak' && !$x['id_kadaluwarsa']) q('UPDATE persediaan SET stok_tersedia = stok_tersedia + ? WHERE id_persediaan = ?', [$x['jumlah_retur'], $x['id_persediaan']]);   // barang kembali ke persediaan
        if ($x['id_kadaluwarsa']) sinkron_status_kadaluwarsa($x['id_kadaluwarsa']); else sinkron_status_batch($x['id_persediaan']);
    });
}
function retur_daftar(): array {
    return q('SELECT r.id_retur, b.nomor_batch, p.nama_produk, s.nama_supplier, r.id_kadaluwarsa, r.tanggal_catat, r.tanggal_retur, r.jumlah_retur, r.keterangan, r.status_retur FROM retur r JOIN persediaan b ON b.id_persediaan = r.id_persediaan JOIN produk p ON p.id_produk = b.id_produk LEFT JOIN supplier s ON s.id_supplier = r.id_supplier ORDER BY r.id_retur DESC LIMIT 100')->fetchAll();
}

// ================= 3.7 Mengelola Pengeluaran Operasional =================
// Kasir mengajukan, Pemilik Toko memutuskan (pengajuan Pemilik langsung disetujui). Bukti berupa berkas (BLOB).
function pengeluaran_ajukan(array $B, ?array $berkas, array $s): string {
    $nominal = bulat($B['nominal'] ?? null, 1, 1000000000); if ($nominal === null) tolak(400, 'Nominal harus bilangan bulat lebih dari 0.');
    $kat = isi_teks($B['kategori'] ?? null, 'Kategori', 50); $desk = isi_teks($B['deskripsi'] ?? null, 'Deskripsi', 150);
    $keperluan = $kat . ' - ' . $desk;
    if (mb_strlen($keperluan) > 150) tolak(400, 'Keperluan (kategori dan deskripsi) maksimal 150 karakter.');
    $bukti = null;
    if ($berkas && ($berkas['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if ($berkas['error'] !== UPLOAD_ERR_OK || $berkas['size'] > 2 * 1024 * 1024) tolak(400, 'Bukti pengeluaran gagal diunggah (maksimal 2 MB).');
        $bukti = (string) file_get_contents($berkas['tmp_name']);
        if (!jenis_bukti($bukti)) tolak(400, 'Bukti pengeluaran harus berupa gambar (JPG, PNG) atau PDF.');
    }
    $pemilik = $s['role'] === 'Pemilik'; $waktu = sekarang(); $id = id_baru('pengeluaran_operasional', 'id_pengeluaran', 'PGL');
    $st = pdo()->prepare('INSERT INTO pengeluaran_operasional (id_pengeluaran, id_pengaju, id_penyetuju, tanggal_pengajuan, keperluan, nominal, bukti_pengeluaran, status_persetujuan, tanggal_keputusan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $st->bindValue(1, $id); $st->bindValue(2, $s['id_akun']); $st->bindValue(3, $pemilik ? $s['id_akun'] : null); $st->bindValue(4, $waktu); $st->bindValue(5, $keperluan);
    $st->bindValue(6, $nominal, PDO::PARAM_INT); $st->bindValue(7, $bukti, $bukti === null ? PDO::PARAM_NULL : PDO::PARAM_LOB); $st->bindValue(8, $pemilik ? 'Disetujui' : 'Menunggu'); $st->bindValue(9, $pemilik ? $waktu : null);
    $st->execute();
    return $id;
}
// Jenis berkas bukti dari isi berkas: mime atau null
function jenis_bukti(string $d): ?string {
    if (str_starts_with($d, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($d, "\x89PNG\r\n\x1a\n")) return 'image/png';
    if (str_starts_with($d, '%PDF-')) return 'application/pdf';
    return null;
}
function pengeluaran_putuskan(string $id, string $keputusan, string $catatan, string $id_akun): void {
    if (!in_array($keputusan, ['Disetujui', 'Ditolak'], true)) tolak(400, 'Keputusan tidak valid.');
    $cat = isi_teks($catatan, 'Catatan pemilik', 150, false);
    $u = q("UPDATE pengeluaran_operasional SET status_persetujuan = ?, id_penyetuju = ?, tanggal_keputusan = ?, catatan_pemilik = ? WHERE id_pengeluaran = ? AND status_persetujuan = 'Menunggu'", [$keputusan, $id_akun, sekarang(), $cat !== '' ? $cat : null, $id])->rowCount();
    if ($u !== 1) tolak(409, 'Pengajuan tidak ditemukan atau sudah diputuskan.');
}
function pengeluaran_daftar(?string $id_pengaju): array {
    return q('SELECT g.id_pengeluaran, g.tanggal_pengajuan, g.keperluan, g.nominal, (g.bukti_pengeluaran IS NOT NULL) AS ada_bukti, g.status_persetujuan, g.tanggal_keputusan, g.catatan_pemilik, a.nama_lengkap AS pengaju FROM pengeluaran_operasional g JOIN akun_pengguna a ON a.id_akun = g.id_pengaju'
        . ($id_pengaju ? ' WHERE g.id_pengaju = ?' : '') . ' ORDER BY g.id_pengeluaran DESC LIMIT 200', $id_pengaju ? [$id_pengaju] : [])->fetchAll();
}

// ================= 4.1 Mengelola Laporan (Pemilik Toko) =================
function laporan(string $dari, string $sampai): array {
    $per = [$dari, $sampai]; $batas = date('Y-m-d', time() + 30 * 86400);
    $satu = fn(string $sql, array $p = []): array => array_map('intval', q($sql, $p)->fetch());
    $r = [
        'persediaan' => $satu("SELECT COALESCE(SUM(stok_tersedia), 0) AS total_stok, COUNT(*) AS jumlah_batch, COALESCE(SUM(status_retur <> 'Normal'), 0) AS batch_dalam_retur, COALESCE(SUM(stok_tersedia > 0 AND tanggal_kadaluwarsa IS NOT NULL AND tanggal_kadaluwarsa <= ?), 0) AS batch_hampir_kadaluwarsa FROM persediaan", [$batas])
            + ['produk_menipis' => (int) q('SELECT COUNT(*) AS n FROM produk p WHERE COALESCE((SELECT SUM(stok_tersedia) FROM persediaan b WHERE b.id_produk = p.id_produk), 0) <= p.batas_minimum_stok')->fetch()['n']],
        'penjualan' => $satu('SELECT COUNT(*) AS jumlah_transaksi, COALESCE(SUM(total_harga), 0) AS total_penjualan FROM penjualan WHERE DATE(tanggal_transaksi) BETWEEN ? AND ?', $per),
        'retur' => $satu("SELECT COUNT(*) AS jumlah_retur, COALESCE(SUM(jumlah_retur), 0) AS unit_retur, COALESCE(SUM(status_retur IN ('Diajukan', 'ProsesRetur')), 0) AS menunggu FROM retur WHERE tanggal_catat BETWEEN ? AND ?", $per),
        'kadaluwarsa' => $satu('SELECT COUNT(*) AS jumlah_catatan, COALESCE(SUM(jumlah_kadaluwarsa), 0) AS unit, COALESCE(SUM(nilai_kerugian), 0) AS total_kerugian FROM barang_kadaluwarsa WHERE DATE(tanggal_catat) BETWEEN ? AND ?', $per),
        'rusak' => $satu('SELECT COUNT(*) AS jumlah_catatan, COALESCE(SUM(jumlah_rusak), 0) AS unit, COALESCE(SUM(nilai_kerugian), 0) AS total_kerugian FROM barang_rusak WHERE DATE(tanggal_rusak) BETWEEN ? AND ?', $per),
        'pengeluaran' => $satu("SELECT COALESCE(SUM(CASE WHEN status_persetujuan = 'Disetujui' THEN nominal END), 0) AS total_disetujui, COALESCE(SUM(status_persetujuan = 'Menunggu'), 0) AS menunggu, COALESCE(SUM(status_persetujuan = 'Ditolak'), 0) AS ditolak FROM pengeluaran_operasional WHERE DATE(tanggal_pengajuan) BETWEEN ? AND ?", $per),
    ];
    $r['daftar'] = [
        'persediaan' => q('SELECT b.nomor_batch, p.nama_produk, b.stok_tersedia, b.status_retur, b.tanggal_kadaluwarsa FROM persediaan b JOIN produk p ON p.id_produk = b.id_produk WHERE b.stok_tersedia > 0 ORDER BY p.nama_produk, b.id_persediaan LIMIT 200')->fetchAll(),
        'retur' => q('SELECT r.id_retur, p.nama_produk, b.nomor_batch, s.nama_supplier, r.tanggal_catat, r.jumlah_retur, r.status_retur FROM retur r JOIN persediaan b ON b.id_persediaan = r.id_persediaan JOIN produk p ON p.id_produk = b.id_produk LEFT JOIN supplier s ON s.id_supplier = r.id_supplier WHERE r.tanggal_catat BETWEEN ? AND ? ORDER BY r.id_retur DESC LIMIT 100', $per)->fetchAll(),
        'rusak' => q('SELECT r.id_barang_rusak, p.nama_produk, r.tanggal_rusak, r.jumlah_rusak, r.alasan_kerusakan, r.nilai_kerugian FROM barang_rusak r JOIN persediaan b ON b.id_persediaan = r.id_persediaan JOIN produk p ON p.id_produk = b.id_produk WHERE DATE(r.tanggal_rusak) BETWEEN ? AND ? ORDER BY r.id_barang_rusak DESC LIMIT 100', $per)->fetchAll(),
        'kadaluwarsa' => q('SELECT k.id_kadaluwarsa, p.nama_produk, b.nomor_batch, k.tanggal_catat, k.jumlah_kadaluwarsa, k.nilai_kerugian, k.jenis_penanganan, k.status_penanganan FROM barang_kadaluwarsa k JOIN persediaan b ON b.id_persediaan = k.id_persediaan JOIN produk p ON p.id_produk = b.id_produk WHERE DATE(k.tanggal_catat) BETWEEN ? AND ? ORDER BY k.id_kadaluwarsa DESC LIMIT 100', $per)->fetchAll(),
        'pengeluaran' => q('SELECT id_pengeluaran, tanggal_pengajuan, keperluan, nominal, status_persetujuan FROM pengeluaran_operasional WHERE DATE(tanggal_pengajuan) BETWEEN ? AND ? ORDER BY id_pengeluaran DESC LIMIT 100', $per)->fetchAll(),
    ];
    return $r;
}
function arsip_transaksi(string $nomor, ?string $dari, ?string $sampai): array {
    $nomor = mb_substr(trim($nomor), 0, 20);
    $rows = q("SELECT id_penjualan, nomor_struk, tanggal_transaksi, total_harga, metode_bayar FROM penjualan WHERE nomor_struk LIKE ? ESCAPE '!'" . ($dari && $sampai ? ' AND DATE(tanggal_transaksi) BETWEEN ? AND ?' : '') . ' ORDER BY id_penjualan DESC LIMIT 50',
        ['%' . like_aman($nomor) . '%', ...($dari && $sampai ? [$dari, $sampai] : [])])->fetchAll();
    foreach ($rows as &$t) $t['items'] = q('SELECT p.nama_produk, d.jumlah FROM detail_penjualan d JOIN persediaan b ON b.id_persediaan = d.id_persediaan JOIN produk p ON p.id_produk = b.id_produk WHERE d.id_penjualan = ? ORDER BY d.id_detail_penjualan', [$t['id_penjualan']])->fetchAll();
    return $rows;
}
function ringkasan_hari(): array {
    $h = q('SELECT COUNT(*) AS n, COALESCE(SUM(total_harga), 0) AS t FROM penjualan WHERE DATE(tanggal_transaksi) = ?', [hari_ini()])->fetch();
    return ['transaksi' => (int) $h['n'], 'penjualan' => (int) $h['t'], 'menunggu' => (int) q("SELECT COUNT(*) AS n FROM pengeluaran_operasional WHERE status_persetujuan = 'Menunggu'")->fetch()['n']];
}
