-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 06, 2026 at 03:25 PM
-- Server version: 8.0.30
-- PHP Version: 8.5.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `hydrolog`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `id_user` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`id_user`) VALUES
(1);

-- --------------------------------------------------------

--
-- Table structure for table `bahan`
--

CREATE TABLE `bahan` (
  `id_bahan` int NOT NULL,
  `nama_bahan` varchar(100) NOT NULL,
  `kategori` varchar(50) NOT NULL,
  `satuan` varchar(20) NOT NULL,
  `stok` decimal(10,2) NOT NULL DEFAULT '0.00',
  `harga_satuan` decimal(12,2) NOT NULL,
  `id_user` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `bahan`
--

INSERT INTO `bahan` (`id_bahan`, `nama_bahan`, `kategori`, `satuan`, `stok`, `harga_satuan`, `id_user`) VALUES
(1, 'Benih Selada Grand Rapids', 'Benih', 'bungkus', '10.00', '25000.00', 2),
(2, 'Nutrisi AB Mix Sayur Daun', 'Nutrisi', 'liter', '20.00', '35000.00', 2),
(3, 'Rockwool Cultilene', 'Media Tanam', 'slab', '15.00', '65000.00', 2);

-- --------------------------------------------------------

--
-- Table structure for table `batch_tanam`
--

CREATE TABLE `batch_tanam` (
  `id_batch` int NOT NULL,
  `tgl_tanam` date DEFAULT NULL,
  `tgl_semai` date DEFAULT NULL,
  `estimasi_panen` date DEFAULT NULL,
  `jumlah_bibit` int DEFAULT NULL,
  `status` varchar(30) DEFAULT NULL,
  `id_tanaman` int NOT NULL,
  `id_instalasi` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `batch_tanam`
--

INSERT INTO `batch_tanam` (`id_batch`, `tgl_tanam`, `tgl_semai`, `estimasi_panen`, `jumlah_bibit`, `status`, `id_tanaman`, `id_instalasi`) VALUES
(1, '2026-11-01', '2026-10-01', '2026-12-01', 180, 'Panen', 1, 1),
(2, '2026-11-20', '2026-11-08', '2026-12-18', 140, 'Selesai', 2, 2),
(3, '2026-12-08', '2026-12-02', '2027-01-07', 10, 'Selesai', 1, 1);

-- --------------------------------------------------------

--
-- Table structure for table `benih`
--

CREATE TABLE `benih` (
  `id_bahan` int NOT NULL,
  `varietas` varchar(100) NOT NULL,
  `daya_kecambah` decimal(5,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `benih`
--

INSERT INTO `benih` (`id_bahan`, `varietas`, `daya_kecambah`) VALUES
(1, 'Grand Rapids', '92.00');

-- --------------------------------------------------------

--
-- Table structure for table `detail_penjualan`
--

CREATE TABLE `detail_penjualan` (
  `id_penjualan` int NOT NULL,
  `id_panen` int NOT NULL,
  `berat_kg` decimal(10,2) NOT NULL,
  `harga_per_kg` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `detail_penjualan`
--

INSERT INTO `detail_penjualan` (`id_penjualan`, `id_panen`, `berat_kg`, `harga_per_kg`) VALUES
(1, 1, '20.00', '22000.00'),
(2, 1, '5.50', '20000.00'),
(2, 2, '5.00', '15000.00'),
(3, 4, '5.00', '10000.00'),
(4, 5, '2.00', '15000.00');

-- --------------------------------------------------------

--
-- Table structure for table `hama_penyakit`
--

CREATE TABLE `hama_penyakit` (
  `id_hama` int NOT NULL,
  `nama_hama` varchar(100) NOT NULL,
  `jenis` varchar(50) NOT NULL,
  `gejala` text NOT NULL,
  `penanganan` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `hama_penyakit`
--

INSERT INTO `hama_penyakit` (`id_hama`, `nama_hama`, `jenis`, `gejala`, `penanganan`) VALUES
(1, 'Kutu Daun (Aphids)', 'Hama', 'Daun mengeriting dan lengket', 'Semprot pestisida nabati bawang putih'),
(2, 'Busuk Akar (Pythium)', 'Penyakit', 'Akar berwarna coklat berlendir dan tanaman layu', 'Kuras tandon dan tambahkan hidrogen peroksida food grade');

-- --------------------------------------------------------

--
-- Table structure for table `instalasi`
--

CREATE TABLE `instalasi` (
  `id_instalasi` int NOT NULL,
  `nama_instalasi` varchar(100) NOT NULL,
  `lokasi` varchar(150) DEFAULT NULL,
  `kapasitas_lubang` int DEFAULT NULL,
  `id_user` int DEFAULT NULL,
  `id_sistem` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `instalasi`
--

INSERT INTO `instalasi` (`id_instalasi`, `nama_instalasi`, `lokasi`, `kapasitas_lubang`, `id_user`, `id_sistem`) VALUES
(1, 'GH-A Rak 1', 'Greenhouse Utama', 200, 2, 1),
(2, 'GH-B Bak 1', 'Greenhouse Samping', 150, 2, 2);

-- --------------------------------------------------------

--
-- Table structure for table `langganan_petani`
--

CREATE TABLE `langganan_petani` (
  `id_langganan` int NOT NULL,
  `id_user` int NOT NULL,
  `paket` enum('pro') NOT NULL DEFAULT 'pro',
  `durasi_bulan` int NOT NULL,
  `nominal` decimal(12,2) NOT NULL,
  `metode_pembayaran` varchar(50) NOT NULL,
  `bukti_pembayaran` varchar(255) NOT NULL,
  `status_pembayaran` enum('Menunggu Konfirmasi','Lunas','Ditolak') NOT NULL DEFAULT 'Menunggu Konfirmasi',
  `catatan` text,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `disetujui_pada` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `media_tanam`
--

CREATE TABLE `media_tanam` (
  `id_bahan` int NOT NULL,
  `jenis_media` varchar(100) NOT NULL,
  `ukuran` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `media_tanam`
--

INSERT INTO `media_tanam` (`id_bahan`, `jenis_media`, `ukuran`) VALUES
(3, 'Rockwool', '100x15x7.5 cm');

-- --------------------------------------------------------

--
-- Table structure for table `monitoring_nutrisi`
--

CREATE TABLE `monitoring_nutrisi` (
  `id_monitoring` int NOT NULL,
  `tanggal` datetime NOT NULL,
  `ph` decimal(4,2) DEFAULT NULL,
  `ppm` int DEFAULT NULL,
  `suhu_air` decimal(5,2) DEFAULT NULL,
  `catatan` text,
  `id_batch` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `monitoring_nutrisi`
--

INSERT INTO `monitoring_nutrisi` (`id_monitoring`, `tanggal`, `ph`, `ppm`, `suhu_air`, `catatan`, `id_batch`) VALUES
(1, '2026-11-10 08:00:00', '6.00', 700, '24.50', 'Kondisi air normal dan jernih', 1),
(2, '2026-11-15 08:30:00', '6.80', 900, '26.00', 'pH dan PPM sedikit naik di luar rentang ideal, perlu tambah air baku', 1),
(3, '2026-11-25 08:15:00', '6.30', 1150, '24.00', 'Pertumbuhan Pakcoy stabil', 2);

-- --------------------------------------------------------

--
-- Table structure for table `nutrisi`
--

CREATE TABLE `nutrisi` (
  `id_bahan` int NOT NULL,
  `jenis_larutan` varchar(100) NOT NULL,
  `konsentrasi_ppm` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `nutrisi`
--

INSERT INTO `nutrisi` (`id_bahan`, `jenis_larutan`, `konsentrasi_ppm`) VALUES
(2, 'AB Mix Daun', 1200);

-- --------------------------------------------------------

--
-- Table structure for table `panen`
--

CREATE TABLE `panen` (
  `id_panen` int NOT NULL,
  `tgl_panen` date NOT NULL,
  `berat_kg` decimal(10,2) NOT NULL,
  `grade` varchar(20) DEFAULT NULL,
  `harga_per_kg` decimal(12,2) NOT NULL DEFAULT '0.00',
  `diperbarui_pada` datetime DEFAULT NULL,
  `id_batch` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `panen`
--

INSERT INTO `panen` (`id_panen`, `tgl_panen`, `berat_kg`, `grade`, `harga_per_kg`, `id_batch`) VALUES
(1, '2026-12-01', '25.50', 'Grade A', '0.00', 1),
(2, '2026-12-02', '5.00', 'Grade B', '0.00', 1),
(4, '2026-12-06', '20.00', 'Grade A (Super)', '0.00', 2),
(5, '2026-12-07', '100.00', 'Grade A', '15000.00', 1);

-- --------------------------------------------------------

--
-- Table structure for table `pelanggan`
--

CREATE TABLE `pelanggan` (
  `id_pelanggan` int NOT NULL,
  `nama_pelanggan` varchar(100) NOT NULL,
  `kontak` varchar(20) DEFAULT NULL,
  `alamat` text,
  `jenis` varchar(30) DEFAULT NULL,
  `id_user` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `pelanggan`
--

INSERT INTO `pelanggan` (`id_pelanggan`, `nama_pelanggan`, `kontak`, `alamat`, `jenis`, `id_user`) VALUES
(1, 'Resto Sehat Bandung', '081234567890', 'Jl. Setiabudi No. 45, Bandung', 'Restoran', 3),
(2, 'Pasar Modern Setiabudi', '081987654321', 'Jl. Dr. Setiabudi No. 120, Bandung', 'Pasar', NULL),
(3, 'Amelia Ananda Tirtaputri', NULL, NULL, NULL, 4);

-- --------------------------------------------------------

--
-- Table structure for table `pemakaian_bahan`
--

CREATE TABLE `pemakaian_bahan` (
  `id_batch` int NOT NULL,
  `id_bahan` int NOT NULL,
  `jumlah` decimal(10,2) NOT NULL,
  `tanggal` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `pemakaian_bahan`
--

INSERT INTO `pemakaian_bahan` (`id_batch`, `id_bahan`, `jumlah`, `tanggal`) VALUES
(1, 1, '1.00', '2026-10-20'),
(1, 2, '2.00', '2026-11-01'),
(1, 3, '1.00', '2026-10-20'),
(2, 2, '1.50', '2026-11-20');

-- --------------------------------------------------------

--
-- Table structure for table `penjualan`
--

CREATE TABLE `penjualan` (
  `id_penjualan` int NOT NULL,
  `tanggal` datetime NOT NULL,
  `id_pelanggan` int NOT NULL,
  `id_user` int DEFAULT NULL,
  `status_pesanan` varchar(30) NOT NULL DEFAULT 'Diproses',
  `status_pembayaran` enum('Belum Dibayar','Menunggu Verifikasi','Lunas','Gagal','Kedaluwarsa') NOT NULL DEFAULT 'Belum Dibayar',
  `kurir_pengiriman` varchar(100) DEFAULT NULL,
  `nomor_resi` varchar(100) DEFAULT NULL,
  `catatan_pengiriman` varchar(255) DEFAULT NULL,
  `biaya_layanan` decimal(12,2) NOT NULL DEFAULT '2000.00',
  `komisi_platform` decimal(12,2) NOT NULL DEFAULT '0.00',
  `diperbarui_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `penjualan`
--

INSERT INTO `penjualan` (`id_penjualan`, `tanggal`, `id_pelanggan`, `id_user`, `status_pesanan`, `status_pembayaran`, `kurir_pengiriman`, `nomor_resi`, `catatan_pengiriman`, `biaya_layanan`, `komisi_platform`, `diperbarui_pada`) VALUES
(1, '2026-12-01 14:00:00', 1, 2, 'Diproses', 'Lunas', NULL, NULL, NULL, '2000.00', '0.00', '2026-12-06 10:08:43'),
(2, '2026-12-02 10:30:00', 2, 2, 'Diproses', 'Lunas', NULL, NULL, NULL, '2000.00', '0.00', '2026-12-06 10:08:43'),
(3, '2026-12-06 03:22:00', 1, 1, 'Dikirim', 'Lunas', 'Kurir Internal', 'HDL-20261206-03', NULL, '2000.00', '0.00', '2026-12-06 10:34:11'),
(4, '2026-12-06 19:16:31', 1, 1, 'Dikirim', 'Lunas', 'JNE', 'HDL-20261206-03', NULL, '2000.00', '0.00', '2026-12-06 19:17:49');

--
-- Table structure for table `pembayaran`
--

CREATE TABLE `pembayaran` (
  `id_pembayaran` int NOT NULL AUTO_INCREMENT,
  `id_penjualan` int NOT NULL,
  `metode_pembayaran` varchar(50) NOT NULL,
  `nominal_bayar` decimal(12,2) NOT NULL,
  `status_bayar` enum('Belum Dibayar','Menunggu Verifikasi','Lunas','Gagal','Kedaluwarsa') NOT NULL DEFAULT 'Belum Dibayar',
  `bukti_bayar` varchar(255) DEFAULT NULL,
  `nomor_referensi` varchar(100) DEFAULT NULL,
  `batas_bayar` datetime DEFAULT NULL,
  `dibayar_pada` datetime DEFAULT NULL,
  `diverifikasi_pada` datetime DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pembayaran`),
  KEY `idx_pembayaran_penjualan` (`id_penjualan`),
  CONSTRAINT `fk_pembayaran_penjualan` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan` (`id_penjualan`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `pembayaran`
--

INSERT INTO `pembayaran` (`id_pembayaran`, `id_penjualan`, `metode_pembayaran`, `nominal_bayar`, `status_bayar`, `bukti_bayar`, `nomor_referensi`, `batas_bayar`, `dibayar_pada`, `diverifikasi_pada`, `dibuat_pada`) VALUES
(1, 1, 'Transfer Bank (BCA / BRI / BSI)', '442000.00', 'Lunas', NULL, NULL, NULL, '2026-12-01 14:00:00', NULL, '2026-12-01 14:00:00'),
(2, 2, 'Transfer Bank (BCA / BRI / BSI)', '187000.00', 'Lunas', NULL, NULL, NULL, '2026-12-02 10:30:00', NULL, '2026-12-02 10:30:00'),
(3, 3, 'Transfer Bank (BCA / BRI / BSI)', '52000.00', 'Lunas', NULL, NULL, NULL, '2026-12-06 03:22:00', NULL, '2026-12-06 03:22:00'),
(4, 4, 'Transfer Bank (BCA / BRI / BSI)', '32000.00', 'Lunas', NULL, NULL, NULL, '2026-12-06 19:16:31', NULL, '2026-12-06 19:16:31');

-- --------------------------------------------------------

--
-- Table structure for table `komplain_pesanan`
--

CREATE TABLE `komplain_pesanan` (
  `id_komplain` int NOT NULL,
  `id_penjualan` int NOT NULL,
  `id_pelanggan` int NOT NULL,
  `kategori` varchar(100) NOT NULL,
  `deskripsi` text NOT NULL,
  `status_komplain` varchar(30) NOT NULL DEFAULT 'Menunggu Tanggapan',
  `tanggapan_penjual` text,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ditanggapi_pada` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `petani`
--

CREATE TABLE `petani` (
  `id_user` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `petani`
--

INSERT INTO `petani` (`id_user`) VALUES
(2);

-- --------------------------------------------------------

--
-- Table structure for table `serangan_hama`
--

CREATE TABLE `serangan_hama` (
  `id_batch` int NOT NULL,
  `id_hama` int NOT NULL,
  `tanggal` date NOT NULL,
  `tingkat_serangan` varchar(50) NOT NULL,
  `tindakan` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `serangan_hama`
--

INSERT INTO `serangan_hama` (`id_batch`, `id_hama`, `tanggal`, `tingkat_serangan`, `tindakan`) VALUES
(1, 1, '2026-11-12', 'Ringan', 'Pemangkasan daun terinfeksi dan semprot pestisida nabati');

-- --------------------------------------------------------

--
-- Table structure for table `sistem_hidroponik`
--

CREATE TABLE `sistem_hidroponik` (
  `id_sistem` int NOT NULL,
  `nama_sistem` varchar(100) NOT NULL,
  `deskripsi` text,
  `id_user` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `sistem_hidroponik`
--

INSERT INTO `sistem_hidroponik` (`id_sistem`, `nama_sistem`, `deskripsi`, `id_user`) VALUES
(1, 'NFT', 'Nutrient Film Technique dengan aliran air tipis terus-menerus', 2),
(2, 'DWC', 'Deep Water Culture sistem rakit apung', 2);

-- --------------------------------------------------------

--
-- Table structure for table `tanaman`
--

CREATE TABLE `tanaman` (
  `id_tanaman` int NOT NULL,
  `nama_tanaman` varchar(100) NOT NULL,
  `umur_panen_hari` int DEFAULT NULL,
  `ph_min` decimal(4,2) DEFAULT NULL,
  `ph_max` decimal(4,2) DEFAULT NULL,
  `ppm_min` int DEFAULT NULL,
  `ppm_max` int DEFAULT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `id_user` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `tanaman`
--

INSERT INTO `tanaman` (`id_tanaman`, `nama_tanaman`, `umur_panen_hari`, `ph_min`, `ph_max`, `ppm_min`, `ppm_max`, `gambar`, `id_user`) VALUES
(1, 'Selada Hijau', 30, '5.50', '6.50', 560, 840, NULL, 2),
(2, 'Pakcoy', 28, '6.00', '7.00', 1050, 1400, 'tanaman_1796553170_bf5e32e7.jpg', 2),
(4, 'Bayam ', 25, '5.50', '6.50', 30, 42, 'tanaman_1796553046_73613991.jpg', 2);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id_user` int NOT NULL,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL,
  `nama_kebun` varchar(150) DEFAULT NULL,
  `kontak` varchar(50) DEFAULT NULL,
  `alamat_kebun` text,
  `foto_profil` varchar(255) DEFAULT NULL,
  `status_akun` enum('pending_mitra','mitra_aktif','beku_jualan') NOT NULL DEFAULT 'mitra_aktif',
  `paket_langganan` enum('gratis','pro') NOT NULL DEFAULT 'gratis',
  `pro_berlaku_hingga` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id_user`, `nama`, `username`, `password`, `role`, `nama_kebun`, `kontak`, `alamat_kebun`, `foto_profil`, `status_akun`) VALUES
(1, 'Admin HydroLog', 'admin', '$2y$10$FdGU/.sYTk1FHrToazzvZ.3GZaQuvdxN4a/tab5EqM/forTiBv0iu', 'admin', NULL, NULL, NULL, NULL, 'mitra_aktif'),
(2, 'Petani Budi', 'petani', '$2y$10$.lb.C.Jzt/6pWRZhYbxbP.e3spa5zEZz94ipf0c9YbD2EQPvqmSHO', 'petani', 'Kebun Budi', NULL, NULL, NULL, 'mitra_aktif'),
(3, 'Resto Sehat Bandung', 'pelanggan', '$2y$10$moaAOEbmaIxUsdib/QZsTusH751kMLluAMS6adC8K//mXrDijVBka', 'pelanggan', NULL, NULL, NULL, NULL, 'mitra_aktif'),
(4, 'Amelia Ananda Tirtaputri', 'ameliaatirta_', '$2y$12$8Gs0VgRRCcaElwStqroi2.0iCWLwzjUhJNDD.WfLBdY.5q5GXaajK', 'pelanggan', NULL, NULL, NULL, NULL, 'mitra_aktif'),
(5, 'Salma Nabila', 'salmahidroponik', '$2y$12$Xcs.Kev5Mb62XhPayrt6led4QIo1q7u7CxbtQNRtLlRAifV60aKZC', 'petani', NULL, NULL, NULL, NULL, 'pending_mitra');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id_user`);

--
-- Indexes for table `bahan`
--
ALTER TABLE `bahan`
  ADD PRIMARY KEY (`id_bahan`),
  ADD KEY `id_user` (`id_user`);

--
-- Indexes for table `batch_tanam`
--
ALTER TABLE `batch_tanam`
  ADD PRIMARY KEY (`id_batch`),
  ADD KEY `id_tanaman` (`id_tanaman`),
  ADD KEY `id_instalasi` (`id_instalasi`);

--
-- Indexes for table `benih`
--
ALTER TABLE `benih`
  ADD PRIMARY KEY (`id_bahan`);

--
-- Indexes for table `detail_penjualan`
--
ALTER TABLE `detail_penjualan`
  ADD PRIMARY KEY (`id_penjualan`,`id_panen`),
  ADD KEY `id_panen` (`id_panen`);

--
-- Indexes for table `hama_penyakit`
--
ALTER TABLE `hama_penyakit`
  ADD PRIMARY KEY (`id_hama`);

--
-- Indexes for table `instalasi`
--
ALTER TABLE `instalasi`
  ADD PRIMARY KEY (`id_instalasi`),
  ADD KEY `id_sistem` (`id_sistem`),
  ADD KEY `fk_instalasi_petani` (`id_user`);

--
-- Indexes for table `langganan_petani`
--
ALTER TABLE `langganan_petani`
  ADD PRIMARY KEY (`id_langganan`),
  ADD KEY `id_user` (`id_user`);

--
-- Indexes for table `media_tanam`
--
ALTER TABLE `media_tanam`
  ADD PRIMARY KEY (`id_bahan`);

--
-- Indexes for table `monitoring_nutrisi`
--
ALTER TABLE `monitoring_nutrisi`
  ADD PRIMARY KEY (`id_monitoring`),
  ADD KEY `id_batch` (`id_batch`);

--
-- Indexes for table `nutrisi`
--
ALTER TABLE `nutrisi`
  ADD PRIMARY KEY (`id_bahan`);

--
-- Indexes for table `panen`
--
ALTER TABLE `panen`
  ADD PRIMARY KEY (`id_panen`),
  ADD KEY `id_batch` (`id_batch`);

--
-- Indexes for table `pelanggan`
--
ALTER TABLE `pelanggan`
  ADD PRIMARY KEY (`id_pelanggan`);

--
-- Indexes for table `pemakaian_bahan`
--
ALTER TABLE `pemakaian_bahan`
  ADD PRIMARY KEY (`id_batch`,`id_bahan`,`tanggal`),
  ADD KEY `id_bahan` (`id_bahan`);

--
-- Indexes for table `penjualan`
--
ALTER TABLE `penjualan`
  ADD PRIMARY KEY (`id_penjualan`),
  ADD KEY `id_pelanggan` (`id_pelanggan`),
  ADD KEY `id_user` (`id_user`);

--
-- Indexes for table `komplain_pesanan`
--
ALTER TABLE `komplain_pesanan`
  ADD PRIMARY KEY (`id_komplain`),
  ADD KEY `id_penjualan` (`id_penjualan`),
  ADD KEY `id_pelanggan` (`id_pelanggan`);

--
-- Indexes for table `petani`
--
ALTER TABLE `petani`
  ADD PRIMARY KEY (`id_user`);

--
-- Indexes for table `serangan_hama`
--
ALTER TABLE `serangan_hama`
  ADD PRIMARY KEY (`id_batch`,`id_hama`,`tanggal`),
  ADD KEY `id_hama` (`id_hama`);

--
-- Indexes for table `sistem_hidroponik`
--
ALTER TABLE `sistem_hidroponik`
  ADD PRIMARY KEY (`id_sistem`),
  ADD KEY `id_user` (`id_user`);

--
-- Indexes for table `tanaman`
--
ALTER TABLE `tanaman`
  ADD PRIMARY KEY (`id_tanaman`),
  ADD KEY `fk_tanaman_user` (`id_user`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `bahan`
--
ALTER TABLE `bahan`
  MODIFY `id_bahan` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `batch_tanam`
--
ALTER TABLE `batch_tanam`
  MODIFY `id_batch` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `hama_penyakit`
--
ALTER TABLE `hama_penyakit`
  MODIFY `id_hama` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `instalasi`
--
ALTER TABLE `instalasi`
  MODIFY `id_instalasi` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `langganan_petani`
--
ALTER TABLE `langganan_petani`
  MODIFY `id_langganan` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `monitoring_nutrisi`
--
ALTER TABLE `monitoring_nutrisi`
  MODIFY `id_monitoring` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `panen`
--
ALTER TABLE `panen`
  MODIFY `id_panen` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `pelanggan`
--
ALTER TABLE `pelanggan`
  MODIFY `id_pelanggan` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `penjualan`
--
ALTER TABLE `penjualan`
  MODIFY `id_penjualan` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `komplain_pesanan`
--
ALTER TABLE `komplain_pesanan`
  MODIFY `id_komplain` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sistem_hidroponik`
--
ALTER TABLE `sistem_hidroponik`
  MODIFY `id_sistem` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `tanaman`
--
ALTER TABLE `tanaman`
  MODIFY `id_tanaman` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin`
--
ALTER TABLE `admin`
  ADD CONSTRAINT `admin_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`);

--
-- Constraints for table `batch_tanam`
--
ALTER TABLE `batch_tanam`
  ADD CONSTRAINT `batch_tanam_ibfk_1` FOREIGN KEY (`id_tanaman`) REFERENCES `tanaman` (`id_tanaman`),
  ADD CONSTRAINT `batch_tanam_ibfk_2` FOREIGN KEY (`id_instalasi`) REFERENCES `instalasi` (`id_instalasi`);

--
-- Constraints for table `benih`
--
ALTER TABLE `benih`
  ADD CONSTRAINT `benih_ibfk_1` FOREIGN KEY (`id_bahan`) REFERENCES `bahan` (`id_bahan`) ON DELETE CASCADE;

--
-- Constraints for table `detail_penjualan`
--
ALTER TABLE `detail_penjualan`
  ADD CONSTRAINT `detail_penjualan_ibfk_1` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan` (`id_penjualan`),
  ADD CONSTRAINT `detail_penjualan_ibfk_2` FOREIGN KEY (`id_panen`) REFERENCES `panen` (`id_panen`);

--
-- Constraints for table `instalasi`
--
ALTER TABLE `instalasi`
  ADD CONSTRAINT `fk_instalasi_petani` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL,
  ADD CONSTRAINT `instalasi_ibfk_1` FOREIGN KEY (`id_sistem`) REFERENCES `sistem_hidroponik` (`id_sistem`);

--
-- Constraints for table `langganan_petani`
--
ALTER TABLE `langganan_petani`
  ADD CONSTRAINT `langganan_petani_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE;

--
-- Constraints for table `media_tanam`
--
ALTER TABLE `media_tanam`
  ADD CONSTRAINT `media_tanam_ibfk_1` FOREIGN KEY (`id_bahan`) REFERENCES `bahan` (`id_bahan`) ON DELETE CASCADE;

--
-- Constraints for table `monitoring_nutrisi`
--
ALTER TABLE `monitoring_nutrisi`
  ADD CONSTRAINT `monitoring_nutrisi_ibfk_1` FOREIGN KEY (`id_batch`) REFERENCES `batch_tanam` (`id_batch`);

--
-- Constraints for table `nutrisi`
--
ALTER TABLE `nutrisi`
  ADD CONSTRAINT `nutrisi_ibfk_1` FOREIGN KEY (`id_bahan`) REFERENCES `bahan` (`id_bahan`) ON DELETE CASCADE;

--
-- Constraints for table `panen`
--
ALTER TABLE `panen`
  ADD CONSTRAINT `panen_ibfk_1` FOREIGN KEY (`id_batch`) REFERENCES `batch_tanam` (`id_batch`);

--
-- Constraints for table `pemakaian_bahan`
--
ALTER TABLE `pemakaian_bahan`
  ADD CONSTRAINT `pemakaian_bahan_ibfk_1` FOREIGN KEY (`id_batch`) REFERENCES `batch_tanam` (`id_batch`),
  ADD CONSTRAINT `pemakaian_bahan_ibfk_2` FOREIGN KEY (`id_bahan`) REFERENCES `bahan` (`id_bahan`);

--
-- Constraints for table `penjualan`
--
ALTER TABLE `penjualan`
  ADD CONSTRAINT `penjualan_ibfk_1` FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`),
  ADD CONSTRAINT `penjualan_ibfk_2` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`);

--
-- Constraints for table `komplain_pesanan`
--
ALTER TABLE `komplain_pesanan`
  ADD CONSTRAINT `komplain_pesanan_ibfk_1` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan` (`id_penjualan`),
  ADD CONSTRAINT `komplain_pesanan_ibfk_2` FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`);

--
-- Constraints for table `petani`
--
ALTER TABLE `petani`
  ADD CONSTRAINT `petani_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`);

--
-- Constraints for table `serangan_hama`
--
ALTER TABLE `serangan_hama`
  ADD CONSTRAINT `serangan_hama_ibfk_1` FOREIGN KEY (`id_batch`) REFERENCES `batch_tanam` (`id_batch`),
  ADD CONSTRAINT `serangan_hama_ibfk_2` FOREIGN KEY (`id_hama`) REFERENCES `hama_penyakit` (`id_hama`);

--
-- Constraints for table `tanaman`
--
ALTER TABLE `tanaman`
  ADD CONSTRAINT `fk_tanaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;