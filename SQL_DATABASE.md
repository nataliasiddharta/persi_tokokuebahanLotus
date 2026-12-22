# Catatan Skrip SQL Basis Data

## Sistem Operasional Toko Bahan Kue Lotus

Dokumen ini menjelaskan skrip SQL **MySQL** pada proyek ini. Skema mengikuti ERD (`docs/PERANCANGAN SI-Copy of ERD FIX.drawio (1).png`) dan data store pada DFD fisik (DS 1 sampai DS 9). Seluruh data disimpan di MySQL; tidak ada berkas JSON penyimpan data.

- **Dialek:** MySQL 8.0.16 atau lebih baru, atau MariaDB 10.2.1 atau lebih baru (aturan `CHECK` diperiksa mulai versi tersebut).
- **Nama basis data:** `toko_lotus` (dibuat otomatis oleh `php php/init.php`).
- **Set karakter:** `utf8mb4`.
- **Kunci utama:** teks berformat kode, `varchar(20)` (akun `varchar(12)`): `AKN0001`, `PRD0001`, `SUP0001`, `PSD0001`, `RST0001`, `DRS0001`, `PNJ0001`, `DPJ0001`, `RPK0001`, `RSK0001`, `KDL0001`, `RTR0001`, `PGL0001`. Nomor urut dibuat oleh aplikasi (`id_baru()` di `php/lib.php`).

---

## 1. Daftar Tabel

| No | Tabel (entitas ERD) | Data store DFD | Berkas |
|----|---------------------|----------------|--------|
| 1 | `akun_pengguna` | DS 1 | `database/akun_pengguna.sql` |
| 2 | `produk` | DS 2 | `database/produk.sql` |
| 3 | `supplier` | DS 3 | `database/supplier.sql` |
| 4 | `persediaan` (satu baris per batch) | DS 4 | `database/operasional.sql` |
| 5 | `restok` | DS 4 (proses 3.2) | `database/operasional.sql` |
| 6 | `detail_restok` | DS 4 (proses 3.2) | `database/operasional.sql` |
| 7 | `repack` | proses 3.3 | `database/operasional.sql` |
| 8 | `penjualan` | DS 5 | `database/operasional.sql` |
| 9 | `detail_penjualan` | DS 5 | `database/operasional.sql` |
| 10 | `retur` (retur ke supplier) | DS 6 | `database/operasional.sql` |
| 11 | `barang_rusak` | DS 7 | `database/operasional.sql` |
| 12 | `pengeluaran_operasional` | DS 8 | `database/operasional.sql` |
| 13 | `barang_kadaluwarsa` | DS 9 | `database/operasional.sql` |

Total 13 entitas, sama dengan ERD.

## 2. Proses dan Tabel yang Dipakai

| Proses (DFD fisik) | Tabel |
|---|---|
| 1.1 Login | `akun_pengguna` (baca) |
| 1.2 Mengelola Akun | `akun_pengguna` |
| 2.1 Mengelola Data Produk | `produk`, `persediaan` (batch stok awal) |
| 2.2 Mengelola Data Supplier | `supplier` (termasuk `ketentuan_retur`) |
| 3.1 Transaksi Penjualan | `penjualan`, `detail_penjualan`, `persediaan` (kurangi stok) |
| 3.2 Persediaan | `restok`, `detail_restok`, `persediaan` (batch baru), `supplier`, `produk`, `barang_kadaluwarsa` dan `retur` (dibaca untuk peringatan) |
| 3.3 Repack | `repack`, `persediaan` (kurangi batch asal, buat batch hasil) |
| 3.4 Barang Rusak | `barang_rusak`, `persediaan` |
| 3.5 Barang Kadaluwarsa | `barang_kadaluwarsa`, `persediaan`, `detail_restok` dan `supplier` (penentu `BisaRetur` atau `NoRetur`) |
| 3.6 Barang Retur | `retur`, `barang_kadaluwarsa` (status penanganan), `persediaan`, `supplier` |
| 3.7 Pengeluaran Operasional | `pengeluaran_operasional`, `akun_pengguna` |
| 4.1 Laporan | membaca DS 4, 5, 6, 7, 8, dan 9 |

## 3. Aturan yang Dijaga Basis Data dan Aplikasi

- Harga jual lebih dari 0, batas minimum stok 0 atau lebih, stok tersedia tidak negatif (`CHECK`).
- `username`, `nama_produk`, `kode_produk`, `nama_supplier`, `nomor_struk`, dan pasangan (`id_produk`, `nomor_batch`) unik.
- Hubungan batch dengan supplier dicari lewat `detail_restok` (produk dan `nomor_batch` yang sama), sesuai ERD yang tidak memiliki kunci asing dari `persediaan` ke `detail_restok`.
- `retur.id_kadaluwarsa` menghubungkan relasi "ditindak_lanjuti" antara retur dan barang kadaluwarsa (kolom ini ditambahkan karena ERD hanya menggambar garis relasinya).
- Status barang kadaluwarsa: `MenungguRetur`, `DalamRetur`, `SelesaiRetur` (jenis `BisaRetur`), atau `Dihapuskan` (jenis `NoRetur`).
- Status retur: `Diajukan`, `ProsesRetur`, `Selesai`, `Ditolak`. Retur yang ditolak mengembalikan stok batch.
- Operasi yang mengubah beberapa tabel dijalankan dalam satu transaksi.

## 4. Pemindahan dari Skema Lama

`php php/init.php` mendeteksi skema lama (ID angka, tabel `batch_persediaan`, `restock`, `retur_produk`, dan seterusnya), menyalinnya ke tabel `*_lama`, membuat skema baru, memindahkan data (ID angka menjadi kode, misalnya `3` menjadi `PRD0003`), lalu menghapus tabel `*_lama`.

## 5. Skrip

### DS 1 akun_pengguna

```sql
CREATE TABLE akun_pengguna (
  id_akun      VARCHAR(12)  NOT NULL,
  nama_lengkap VARCHAR(100) NOT NULL,
  username     VARCHAR(50)  NOT NULL,
  password     VARCHAR(255) NOT NULL,
  role         ENUM('Pemilik', 'Kasir') NOT NULL,
  status_aktif ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  PRIMARY KEY (id_akun),
  UNIQUE KEY uq_akun_username (username)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

### DS 2 produk

```sql
CREATE TABLE produk (
  id_produk          VARCHAR(20)  NOT NULL,
  kode_produk        VARCHAR(20)  NOT NULL,
  nama_produk        VARCHAR(100) NOT NULL,
  kategori           VARCHAR(50)  NOT NULL,
  satuan             VARCHAR(30)  NOT NULL,
  harga_jual         INT          NOT NULL,
  batas_minimum_stok INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (id_produk),
  UNIQUE KEY uq_produk_kode (kode_produk),
  UNIQUE KEY uq_produk_nama (nama_produk),
  CONSTRAINT ck_produk_harga_jual CHECK (harga_jual > 0),
  CONSTRAINT ck_produk_batas_minimum CHECK (batas_minimum_stok >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

### DS 3 supplier

```sql
CREATE TABLE supplier (
  id_supplier     VARCHAR(20)  NOT NULL,
  nama_supplier   VARCHAR(100) NOT NULL,
  no_telepon      VARCHAR(20)  NOT NULL,
  alamat          TEXT         NOT NULL,
  ketentuan_retur ENUM('BisaRetur', 'NoRetur') NOT NULL DEFAULT 'BisaRetur',
  PRIMARY KEY (id_supplier),
  UNIQUE KEY uq_supplier_nama (nama_supplier)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

### Tabel operasional (DS 4 sampai DS 9)

```sql
CREATE TABLE persediaan (
  id_persediaan       VARCHAR(20) NOT NULL,
  id_produk           VARCHAR(20) NOT NULL,
  nomor_batch         VARCHAR(20) NOT NULL,
  tanggal_kadaluwarsa DATE        NULL,
  stok_tersedia       INT         NOT NULL DEFAULT 0,
  status_retur        ENUM('Normal', 'DalamRetur') NOT NULL DEFAULT 'Normal',
  PRIMARY KEY (id_persediaan),
  UNIQUE KEY uq_persediaan_batch (id_produk, nomor_batch),
  CONSTRAINT ck_persediaan_stok CHECK (stok_tersedia >= 0),
  CONSTRAINT fk_persediaan_id_produk FOREIGN KEY (id_produk) REFERENCES produk (id_produk)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE restok (
  id_restok       VARCHAR(20) NOT NULL,
  id_supplier     VARCHAR(20) NOT NULL,
  id_akun         VARCHAR(20) NOT NULL,
  nomor_nota      VARCHAR(25) NOT NULL,
  tanggal_restok DATETIME    NOT NULL,
  total_biaya     INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (id_restok),
  CONSTRAINT ck_restok_total CHECK (total_biaya >= 0),
  CONSTRAINT fk_restok_id_supplier FOREIGN KEY (id_supplier) REFERENCES supplier (id_supplier),
  CONSTRAINT fk_restok_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE detail_restok (
  id_detail_restok    VARCHAR(20) NOT NULL,
  id_restok           VARCHAR(20) NOT NULL,
  id_produk           VARCHAR(20) NOT NULL,
  nomor_batch         VARCHAR(20) NOT NULL,
  tanggal_kadaluwarsa DATETIME    NULL,
  jumlah_masuk        INT         NOT NULL,
  harga_beli          INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (id_detail_restok),
  CONSTRAINT ck_detail_restok_jumlah CHECK (jumlah_masuk > 0 AND harga_beli >= 0),
  CONSTRAINT fk_detail_restok_id_restok FOREIGN KEY (id_restok) REFERENCES restok (id_restok),
  CONSTRAINT fk_detail_restok_id_produk FOREIGN KEY (id_produk) REFERENCES produk (id_produk)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE repack (
  id_repack            VARCHAR(20)  NOT NULL,
  id_akun              VARCHAR(20)  NOT NULL,
  id_persediaan_asal   VARCHAR(20)  NOT NULL,
  id_persediaan_hasil  VARCHAR(20)  NOT NULL,
  tanggal_repack       DATE         NOT NULL,
  jumlah_asal          INT          NOT NULL,
  jumlah_hasil         INT          NOT NULL,
  keterangan           VARCHAR(255) NULL,
  PRIMARY KEY (id_repack),
  CONSTRAINT ck_repack_jumlah CHECK (jumlah_asal > 0 AND jumlah_hasil > 0),
  CONSTRAINT fk_repack_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun),
  CONSTRAINT fk_repack_id_persediaan_asal FOREIGN KEY (id_persediaan_asal) REFERENCES persediaan (id_persediaan),
  CONSTRAINT fk_repack_id_persediaan_hasil FOREIGN KEY (id_persediaan_hasil) REFERENCES persediaan (id_persediaan)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE penjualan (
  id_penjualan      VARCHAR(20) NOT NULL,
  id_akun           VARCHAR(20) NOT NULL,
  nomor_struk       VARCHAR(20) NOT NULL,
  tanggal_transaksi DATETIME    NOT NULL,
  total_harga       INT         NOT NULL,
  nominal_bayar     INT         NOT NULL,
  kembalian         INT         NOT NULL,
  metode_bayar      ENUM('Tunai', 'QRIS', 'TransferBank') NOT NULL,
  PRIMARY KEY (id_penjualan),
  UNIQUE KEY uq_penjualan_nomor (nomor_struk),
  CONSTRAINT ck_penjualan_total CHECK (total_harga >= 0 AND nominal_bayar >= 0 AND kembalian >= 0),
  CONSTRAINT fk_penjualan_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE detail_penjualan (
  id_detail_penjualan VARCHAR(20) NOT NULL,
  id_penjualan        VARCHAR(20) NOT NULL,
  id_persediaan       VARCHAR(20) NOT NULL,
  jumlah              INT         NOT NULL,
  harga_satuan        INT         NOT NULL,
  subtotal            INT         NOT NULL,
  diskon              INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (id_detail_penjualan),
  CONSTRAINT ck_detail_penjualan_jumlah CHECK (jumlah > 0 AND diskon >= 0 AND subtotal >= 0),
  CONSTRAINT fk_detail_penjualan_id_penjualan FOREIGN KEY (id_penjualan) REFERENCES penjualan (id_penjualan),
  CONSTRAINT fk_detail_penjualan_id_persediaan FOREIGN KEY (id_persediaan) REFERENCES persediaan (id_persediaan)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE barang_kadaluwarsa (
  id_kadaluwarsa     VARCHAR(20)  NOT NULL,
  id_akun            VARCHAR(20)  NOT NULL,
  id_persediaan      VARCHAR(20)  NOT NULL,
  tanggal_catat      DATETIME     NOT NULL,
  jumlah_kadaluwarsa INT          NOT NULL,
  jenis_penanganan   ENUM('BisaRetur', 'NoRetur') NOT NULL,
  status_penanganan  ENUM('MenungguRetur', 'DalamRetur', 'SelesaiRetur', 'Dihapuskan') NOT NULL,
  nilai_kerugian     INT          NOT NULL,
  keterangan         VARCHAR(255) NULL,
  PRIMARY KEY (id_kadaluwarsa),
  CONSTRAINT ck_kadaluwarsa_jumlah CHECK (jumlah_kadaluwarsa > 0 AND nilai_kerugian >= 0),
  CONSTRAINT fk_barang_kadaluwarsa_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun),
  CONSTRAINT fk_barang_kadaluwarsa_id_persediaan FOREIGN KEY (id_persediaan) REFERENCES persediaan (id_persediaan)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE retur (
  id_retur       VARCHAR(20)  NOT NULL,
  id_persediaan  VARCHAR(20)  NOT NULL,
  id_supplier    VARCHAR(20)  NULL,
  id_akun        VARCHAR(20)  NULL,
  id_kadaluwarsa VARCHAR(20)  NULL,
  tanggal_catat  DATE         NOT NULL,
  tanggal_retur  DATE         NULL,
  jumlah_retur   INT          NOT NULL,
  status_retur   ENUM('Diajukan', 'ProsesRetur', 'Selesai', 'Ditolak') NOT NULL,
  keterangan     VARCHAR(255) NULL,
  PRIMARY KEY (id_retur),
  CONSTRAINT ck_retur_jumlah CHECK (jumlah_retur > 0),
  CONSTRAINT fk_retur_id_persediaan FOREIGN KEY (id_persediaan) REFERENCES persediaan (id_persediaan),
  CONSTRAINT fk_retur_id_supplier FOREIGN KEY (id_supplier) REFERENCES supplier (id_supplier),
  CONSTRAINT fk_retur_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun),
  CONSTRAINT fk_retur_id_kadaluwarsa FOREIGN KEY (id_kadaluwarsa) REFERENCES barang_kadaluwarsa (id_kadaluwarsa)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE barang_rusak (
  id_barang_rusak   VARCHAR(20)  NOT NULL,
  id_persediaan     VARCHAR(20)  NOT NULL,
  id_akun           VARCHAR(20)  NOT NULL,
  tanggal_rusak     DATETIME     NOT NULL,
  jumlah_rusak      INT          NOT NULL,
  alasan_kerusakan  VARCHAR(50)  NOT NULL,
  keterangan        VARCHAR(255) NULL,
  nilai_kerugian    INT          NOT NULL,
  PRIMARY KEY (id_barang_rusak),
  CONSTRAINT ck_barang_rusak_jumlah CHECK (jumlah_rusak > 0 AND nilai_kerugian >= 0),
  CONSTRAINT fk_barang_rusak_id_persediaan FOREIGN KEY (id_persediaan) REFERENCES persediaan (id_persediaan),
  CONSTRAINT fk_barang_rusak_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE pengeluaran_operasional (
  id_pengeluaran     VARCHAR(20)  NOT NULL,
  id_pengaju         VARCHAR(20)  NOT NULL,
  id_penyetuju       VARCHAR(20)  NULL,
  tanggal_pengajuan  DATETIME     NOT NULL,
  keperluan          VARCHAR(150) NOT NULL,
  nominal            INT          NOT NULL,
  bukti_pengeluaran  BLOB         NULL,
  status_persetujuan ENUM('Menunggu', 'Disetujui', 'Ditolak') NOT NULL DEFAULT 'Menunggu',
  tanggal_keputusan  DATETIME     NULL,
  catatan_pemilik    VARCHAR(150) NULL,
  PRIMARY KEY (id_pengeluaran),
  CONSTRAINT ck_pengeluaran_nominal CHECK (nominal > 0),
  CONSTRAINT fk_pengeluaran_operasional_id_pengaju FOREIGN KEY (id_pengaju) REFERENCES akun_pengguna (id_akun),
  CONSTRAINT fk_pengeluaran_operasional_id_penyetuju FOREIGN KEY (id_penyetuju) REFERENCES akun_pengguna (id_akun)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

