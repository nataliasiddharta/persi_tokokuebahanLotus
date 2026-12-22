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
