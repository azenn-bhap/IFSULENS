-- phpMyAdmin SQL Dump
-- version 6.0.0-dev+20261123.5add5a93ad
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 01, 2026 at 04:58 AM
-- Server version: 8.4.3
-- PHP Version: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_ifsu_lens`
--

-- --------------------------------------------------------

--
-- Table structure for table `borrowings`
--
CREATE TABLE `borrowings` (
  `id` int NOT NULL,
  `borrowing_code` varchar(20) NOT NULL COMMENT 'Contoh: BRW-20261130-001',
  `user_id` int NOT NULL COMMENT 'Peminjam (Siswa / Guru)',
  `approved_by` int DEFAULT NULL COMMENT 'Guru Pembina / Admin yang menyetujui',
  `approved_at` datetime DEFAULT NULL,
  `event_name` varchar(150) NOT NULL COMMENT 'Nama kegiatan, misal: Dokumentasi Classmeeting',
  `organization_name` varchar(100) NOT NULL COMMENT 'OSIS / Ekskul / Tugas Mapel',
  `borrow_date` datetime NOT NULL,
  `return_date` datetime NOT NULL,
  `actual_return_date` datetime DEFAULT NULL,
  `permission_letter_url` varchar(255) DEFAULT NULL COMMENT 'Foto/PDF surat izin atau disposisi',
  `guarantor_card_held` tinyint(1) DEFAULT '0' COMMENT 'Status kartu pelajar ditahan admin',
  `status` enum('pending','approved','rejected','borrowed','returned','overdue','cancelled') NOT NULL DEFAULT 'pending',
  `rejection_reason` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `borrowings`
--

INSERT INTO `borrowings` (`id`, `borrowing_code`, `user_id`, `approved_by`, `approved_at`, `event_name`, `organization_name`, `borrow_date`, `return_date`, `actual_return_date`, `permission_letter_url`, `guarantor_card_held`, `status`, `rejection_reason`, `created_at`) VALUES
(1, 'BRW-20261130-160', 5, 6, '2026-11-30 10:16:41', 'Dokumentasi Classmeet', 'Osis', '2026-11-30 10:10:00', '2026-12-02 10:10:00', '2026-11-30 19:49:10', 'uploads/letters/letter_1796008258_542.jpg', 0, 'returned', NULL, '2026-11-30 03:10:58'),
(2, 'BRW-20261201-0002', 5, 6, '2026-12-01 11:37:07', 'Classmeting', 'XII RPL 1', '2026-12-02 07:30:00', '2026-12-04 15:30:00', '2026-12-01 11:37:57', NULL, 0, 'returned', NULL, '2026-12-01 04:35:40');

-- --------------------------------------------------------

--
-- Table structure for table `borrowing_details`
--
CREATE TABLE `borrowing_details` (
  `id` int NOT NULL,
  `borrowing_id` int NOT NULL,
  `equipment_id` int NOT NULL,
  `pickup_checklist` text COMMENT 'Catatan kelengkapan & kondisi saat diambil',
  `return_checklist` text COMMENT 'Catatan kelengkapan & kondisi saat dikembalikan',
  `return_condition` enum('good','incomplete','damaged') DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `borrowing_details`
--

INSERT INTO `borrowing_details` (`id`, `borrowing_id`, `equipment_id`, `pickup_checklist`, `return_checklist`, `return_condition`) VALUES
(1, 1, 3, 'Body, Lens, Battery, Charger, SD Card, and Camera Bag verified complete.', 'All accessories returned in good working condition.', 'good'),
(2, 2, 8, 'Body, Lensa, Baterai, Charger, SD Card, dan Tas Kamera sudah dicek lengkap.', 'Semua aksesori dikembalikan dalam kondisi baik.', 'good'),
(3, 2, 7, 'Body, Lensa, Baterai, Charger, SD Card, dan Tas Kamera sudah dicek lengkap.', 'Semua aksesori dikembalikan dalam kondisi baik.', 'good'),
(4, 2, 12, 'Body, Lensa, Baterai, Charger, SD Card, dan Tas Kamera sudah dicek lengkap.', 'Semua aksesori dikembalikan dalam kondisi baik.', 'good');

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--
CREATE TABLE `categories` (
  `id` int NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` text
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `name`, `description`) VALUES
(1, 'Camera Body', 'Kamera DSLR dan Mirrorless sekolah'),
(2, 'Lens', 'Lensa fix, tele, dan zoom'),
(3, 'Stabilizer & Tripod', 'Gimbal dan tripod foto/video'),
(4, 'Audio & Lighting', 'Clip-on wireless mic dan lampu studio');

-- --------------------------------------------------------

--
-- Table structure for table `equipments`
--
CREATE TABLE `equipments` (
  `id` int NOT NULL,
  `category_id` int NOT NULL,
  `item_code` varchar(30) NOT NULL COMMENT 'Kode aset sekolah, misal: IFSU-CAM-001',
  `name` varchar(100) NOT NULL COMMENT 'Contoh: Sony Alpha A6400 Kit 16-50mm',
  `brand` varchar(50) DEFAULT NULL,
  `serial_number` varchar(100) DEFAULT NULL,
  `included_accessories` text COMMENT 'Daftar bawaan wajib: Baterai, Charger, Strap, Tutup Lensa, Tas',
  `image_url` varchar(255) DEFAULT NULL,
  `status` enum('available','borrowed','maintenance') NOT NULL DEFAULT 'available',
  `condition_note` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `equipments`
--

INSERT INTO `equipments` (`id`, `category_id`, `item_code`, `name`, `brand`, `serial_number`, `included_accessories`, `image_url`, `status`, `condition_note`, `created_at`) VALUES
(1, 1, 'IFSU-CAM-01', 'Sony A6400 Body + Kit 16-50mm', 'Sony', 'SN-SNY-88412', '1x Body, 1x Lensa Kit, 2x Baterai, 1x Charger, 1x SD Card 64GB, Tas Kamera', 'uploads/equipment/cam_06d3e60391b99183a5cc.jpg', 'available', NULL, '2026-11-30 01:54:51'),
(2, 1, 'IFSU-CAM-02', 'Canon EOS M50 Mark II', 'Canon', 'SN-CNN-55210', '1x Body, 1x Lensa 15-45mm, 1x Baterai, 1x Charger, Strap, Tas', 'uploads/equipment/cam_34f54db41c638d40f116.jpg', 'available', NULL, '2026-11-30 01:54:51'),
(3, 3, 'IFSU-GMB-01', 'DJI Ronin SC Gimbal', 'DJI', 'SN-DJI-99011', '1x Gimbal, 1x Mini Tripod, 1x Kabel Type-C, Hardcase', 'uploads/equipment/cam_ad1c01c881570cbae2af.jpg', 'available', NULL, '2026-11-30 01:54:51'),
(4, 1, 'IFSU-CAM-03', 'Sony Alpha A7 III Body', 'Sony', 'SN-SNY-A7M3-001', '1x Body, 2x Baterai NP-FZ100, 1x Charger, 1x SD Card 128GB, Strap, Tas Kamera', 'uploads/equipment/cam_caec14479fa8df7579e2.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(5, 1, 'IFSU-CAM-04', 'Canon EOS 90D + Kit 18-135mm', 'Canon', 'SN-CNN-90D-002', '1x Body, 1x Lensa 18-135mm, 2x Baterai LP-E6N, 1x Charger, 1x SD Card 64GB, Strap, Tas', 'uploads/equipment/cam_b2c04496485b7620ef50.webp', 'available', NULL, '2026-12-01 04:12:43'),
(6, 1, 'IFSU-CAM-05', 'Nikon Z50 + Kit 16-50mm', 'Nikon', 'SN-NKN-Z50-003', '1x Body, 1x Lensa 16-50mm, 2x Baterai, 1x Charger, 1x SD Card 64GB, Strap, Tas', 'uploads/equipment/cam_3c2271608d8a779b7f72.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(7, 1, 'IFSU-CAM-06', 'Sony ZV-E10 Vlog Kit', 'Sony', 'SN-SNY-ZVE10-004', '1x Body, 1x Lensa 16-50mm, 1x Baterai, 1x Charger, 1x SD Card 64GB, 1x Windscreen', 'uploads/equipment/cam_13bae59239fecc6bb349.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(8, 1, 'IFSU-CAM-07', 'GoPro HERO12 Black', 'GoPro', 'SN-GPR-H12-005', '1x Kamera, 2x Baterai, 1x Casing, 1x Mounting, 1x SD Card 128GB, Kabel USB-C', 'uploads/equipment/cam_60702c0ff40f23d4d330.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(9, 2, 'IFSU-LNS-01', 'Sigma 30mm f/1.4 DC DN (Sony E)', 'Sigma', 'SN-SGM-30-101', '1x Lensa, Front/Rear Cap, Lens Hood, Pouch', 'uploads/equipment/cam_f7c6f28c6ac6ee57e029.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(10, 2, 'IFSU-LNS-02', 'Canon EF 50mm f/1.8 STM', 'Canon', 'SN-CNN-50-102', '1x Lensa, Front/Rear Cap, Pouch', 'uploads/equipment/cam_e05af7d4ae8f4cdd6599.webp', 'available', NULL, '2026-12-01 04:12:43'),
(11, 2, 'IFSU-LNS-03', 'Tamron 70-300mm f/4.5-6.3 Di III RXD', 'Tamron', 'SN-TMR-70300-103', '1x Lensa, Front/Rear Cap, Lens Hood, Tas Lensa', 'uploads/equipment/cam_ee953678c9ab18fac723.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(12, 3, 'IFSU-GMB-02', 'Zhiyun Weebill 3S', 'Zhiyun', 'SN-ZHY-W3S-201', '1x Gimbal, 1x Handle Grip, 1x Tripod Mini, 1x Kabel USB-C, Hardcase', 'uploads/equipment/cam_b6ea2f5558d101930461.webp', 'available', NULL, '2026-12-01 04:12:43'),
(13, 3, 'IFSU-TRP-01', 'Tripod Video Fluid Head Libec', 'Libec', 'SN-LBC-TH-202', '1x Tripod, 1x Fluid Head, 1x Quick Release Plate, Tas Tripod', 'uploads/equipment/cam_f3bb3f1b6daf9b143f33.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(14, 3, 'IFSU-TRP-02', 'Monopod Manfrotto XPRO', 'Manfrotto', 'SN-MNF-XP-203', '1x Monopod, 1x Head Ball, Tas', 'uploads/equipment/cam_2ffab0416d2db05835e3.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(15, 4, 'IFSU-AUD-01', 'Rode Wireless GO II', 'Rode', 'SN-RDE-WG2-301', '1x Receiver, 2x Transmitter, 2x Lavalier, 3x Windscreen, Kabel USB-C, Pouch', 'uploads/equipment/cam_8a844a5e17d4c8aaf0b7.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(16, 4, 'IFSU-AUD-02', 'Rode VideoMic Pro+', 'Rode', 'SN-RDE-VMP-302', '1x Shotgun Mic, 1x Windscreen, 1x Kabel 3.5mm, 2x Baterai AA', 'uploads/equipment/cam_d0efef48375c723cfb8b.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(17, 4, 'IFSU-LGT-01', 'Godox SL-60W LED Video Light', 'Godox', 'SN-GDX-SL60-401', '1x Lampu, 1x Softbox, 1x Light Stand, 1x Adaptor, Tas', 'uploads/equipment/cam_7d481bd881ae2dce6c7b.jpg', 'available', NULL, '2026-12-01 04:12:43'),
(18, 4, 'IFSU-LGT-02', 'Godox TT600 Flash', 'Godox', 'SN-GDX-TT6-402', '1x Flash, 4x Baterai AA, 1x Diffuser, Pouch', 'uploads/equipment/cam_78655e0e60b07f0ad3c1.jpg', 'available', NULL, '2026-12-01 04:12:43');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--
CREATE TABLE `login_attempts` (
  `id` int NOT NULL,
  `identity_number` varchar(30) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `attempted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--
CREATE TABLE `users` (
  `id` int NOT NULL,
  `identity_number` varchar(30) NOT NULL COMMENT 'NIS untuk siswa, NIP untuk guru, username untuk admin',
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('student','teacher','admin') NOT NULL DEFAULT 'student',
  `class_or_unit` varchar(50) DEFAULT NULL COMMENT 'Contoh: XII RPL 1, Ekskul Fotografi, atau Staff Sarpras',
  `phone_number` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `avatar_url` varchar(255) DEFAULT NULL,
  `theme` enum('light','dark','auto') NOT NULL DEFAULT 'light',
  `language` enum('en','id') NOT NULL DEFAULT 'en',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `identity_number`, `full_name`, `email`, `password`, `role`, `class_or_unit`, `phone_number`, `is_active`, `avatar_url`, `theme`, `language`, `created_at`, `updated_at`) VALUES
(4, '12345678', 'Reza Adithya Putra Pratama', 'rezaadithyaputra@gmail.com', '$2y$10$.hpd4ZCIHmAQb6rM0sxBA.AMrTk84GeWOz939C8Z43RBee26acei2', 'admin', 'XII RPL 1  / Basket', '087737584688', 1, 'uploads/avatars/avatar_4_bdb1688d03198273.jpg', 'auto', 'en', '2026-11-30 02:11:40', '2026-12-01 04:57:20'),
(5, '12121212', 'Rehan', 'adwasdwa@gmail.com', '$2y$10$JraMAK32KgFXbqvL9TPzV.4pnTm/IpXqOD2PV6bmmJGZD9AIyBc/u', 'student', 'XII RPL 1', '087727246343', 1, NULL, 'dark', 'id', '2026-11-30 02:53:08', '2026-12-01 04:13:55'),
(6, 'guru', 'guru', 'guru@gmail.com', '$2y$10$fkojKyJodwEhhbu9i/lbDO6SdNj4qxAMiuT3XmGfFepCSSHq8Ahsm', 'teacher', 'Pembina', '087654321', 1, NULL, 'light', 'en', '2026-11-30 03:14:03', '2026-11-30 03:14:03');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `borrowings`
--
ALTER TABLE `borrowings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `borrowing_code` (`borrowing_code`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `approved_by` (`approved_by`),
  ADD KEY `idx_borrowings_status_dates` (`status`,`borrow_date`,`return_date`);

--
-- Indexes for table `borrowing_details`
--
ALTER TABLE `borrowing_details`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_borrowing_equipment` (`borrowing_id`,`equipment_id`),
  ADD KEY `borrowing_id` (`borrowing_id`),
  ADD KEY `equipment_id` (`equipment_id`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `equipments`
--
ALTER TABLE `equipments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `item_code` (`item_code`),
  ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_attempts_identity` (`identity_number`,`attempted_at`),
  ADD KEY `idx_attempts_ip` (`ip_address`,`attempted_at`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `identity_number` (`identity_number`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_users_role` (`role`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `borrowings`
--
ALTER TABLE `borrowings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `borrowing_details`
--
ALTER TABLE `borrowing_details`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `equipments`
--
ALTER TABLE `equipments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `borrowings`
--
ALTER TABLE `borrowings`
  ADD CONSTRAINT `borrowings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `borrowings_ibfk_2` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `borrowing_details`
--
ALTER TABLE `borrowing_details`
  ADD CONSTRAINT `borrowing_details_ibfk_1` FOREIGN KEY (`borrowing_id`) REFERENCES `borrowings` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `borrowing_details_ibfk_2` FOREIGN KEY (`equipment_id`) REFERENCES `equipments` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `equipments`
--
ALTER TABLE `equipments`
  ADD CONSTRAINT `equipments_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
