-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 06, 2026 at 09:59 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `bayanihan_hub`
--

-- --------------------------------------------------------

--
-- Table structure for table `activities`
--

CREATE TABLE `activities` (
  `id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text NOT NULL,
  `category` varchar(100) NOT NULL DEFAULT 'Community Service',
  `location` varchar(255) NOT NULL,
  `activity_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `slots_needed` int(11) NOT NULL DEFAULT 15,
  `qr_code_token` varchar(100) DEFAULT NULL,
  `status` enum('Planned','Upcoming','Ongoing','Completed','Cancelled') NOT NULL DEFAULT 'Planned',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activities`
--

INSERT INTO `activities` (`id`, `title`, `description`, `category`, `location`, `activity_date`, `start_time`, `end_time`, `slots_needed`, `qr_code_token`, `status`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Linis', 'Linis', 'Community Service', 'Paligawan', '2026-12-12', '19:45:00', '21:45:00', 15, 'BH-ACT-EBBB3682', 'Planned', 1, '2026-11-27 07:45:47', '2026-11-27 07:45:47'),
(2, 'Maglaba', 'Mamay', 'Clean-Up & Environment', 'Purok 2', '2026-11-26', '06:49:00', '08:49:00', 15, 'BH-ACT-3382BAA9', 'Ongoing', 1, '2026-11-27 07:49:35', '2026-11-27 07:49:35'),
(3, 'ijs', 'ghhghg', 'Community Service', 'hfhfhf', '2026-12-04', '16:15:00', '18:15:00', 15, 'BH-ACT-EDBE0634', 'Planned', 5, '2026-12-05 08:14:21', '2026-12-05 08:14:21');

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_role` varchar(20) NOT NULL DEFAULT 'user',
  `module` varchar(100) NOT NULL DEFAULT 'System',
  `action` varchar(150) NOT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT '127.0.0.1',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `user_role`, `module`, `action`, `details`, `ip_address`, `created_at`) VALUES
(1, 1, 'user', 'System', 'Created community activity', 'Created \"Linis\" scheduled on 2026-12-12 at Paligawan with 1 assigned volunteer(s)', '127.0.0.1', '2026-11-27 07:45:47'),
(2, 1, 'user', 'System', 'Created community activity', 'Created \"Maglaba\" scheduled on 2026-11-26 at Purok 2 with 1 assigned volunteer(s)', '127.0.0.1', '2026-11-27 07:49:35'),
(3, 2, 'user', 'System', 'Submitted assistance request', 'Submitted BH-AR001 (Food Assistance - Low urgency)', '127.0.0.1', '2026-11-30 05:48:53'),
(4, 4, 'user', 'Account & Security', 'Requested password reset', 'Generated password reset verification code for both123@gmail.com', '127.0.0.1', '2026-11-30 06:18:20'),
(5, 4, 'user', 'Account & Security', 'Requested password reset', 'Generated password reset verification code for both123@gmail.com', '127.0.0.1', '2026-11-30 06:42:23'),
(6, 1, 'user', 'System', 'Promoted user to Admin', 'Promoted ADMIN EMAIL (adminbayanihanhub@gmail.com) to System Admin', '127.0.0.1', '2026-12-04 13:28:19'),
(7, 6, 'user', 'Account & Security', 'Requested password reset', 'Sent password reset verification code to em18me01manuel@gmail.com', '127.0.0.1', '2026-12-04 13:31:59'),
(8, 6, 'user', 'Account & Security', 'Requested password reset', 'Sent password reset verification code to em18me01manuel@gmail.com', '127.0.0.1', '2026-12-04 13:42:25'),
(9, 5, 'user', 'System', 'Sent community notification', 'Sent \"baby\" (Assistance Request Decision - Both) to 1 recipient(s) (1 emails delivered)', '127.0.0.1', '2026-12-04 13:43:24'),
(10, 6, 'user', 'Account & Security', 'Requested password reset', 'Sent password reset verification code to em18me01manuel@gmail.com', '127.0.0.1', '2026-12-04 13:45:45'),
(11, 6, 'user', 'Account & Security', 'Requested password reset', 'Sent password reset verification code to em18me01manuel@gmail.com', '127.0.0.1', '2026-12-04 15:13:03'),
(12, 6, 'user', 'Account & Security', 'Password reset completed', 'Reset account password via OTP recovery (em18me01manuel@gmail.com)', '127.0.0.1', '2026-12-04 15:42:53'),
(13, 6, 'user', 'System', 'Submitted assistance request', 'Submitted BH-AR002 (Educational Assistance - Low urgency)', '127.0.0.1', '2026-12-05 07:48:44'),
(14, 5, 'user', 'System', 'Created community activity', 'Created \"ijs\" scheduled on 2026-12-04 at hfhfhf with 1 assigned volunteer(s)', '127.0.0.1', '2026-12-05 08:14:26'),
(15, 5, 'user', 'System', 'Updated administrator profile details', 'Updated profile for ADMIN MAIN EMAIL (adminbayanihanhub@gmail.com)', '127.0.0.1', '2026-12-05 08:16:27'),
(16, 6, 'user', 'System', 'Submitted assistance request', 'Submitted BH-AR003 (Emergency Assistance - High urgency)', '127.0.0.1', '2026-12-05 08:26:18');

-- --------------------------------------------------------

--
-- Table structure for table `activity_participants`
--

CREATE TABLE `activity_participants` (
  `id` int(11) NOT NULL,
  `activity_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `assignment_type` enum('Self-Joined','Admin-Assigned') NOT NULL DEFAULT 'Self-Joined',
  `task_role` varchar(100) NOT NULL DEFAULT 'General Volunteer',
  `assigned_by` int(11) DEFAULT NULL,
  `status` enum('Pending','Approved','Completed','Declined','Cancelled') NOT NULL DEFAULT 'Approved',
  `hours_rendered` decimal(5,2) NOT NULL DEFAULT 0.00,
  `joined_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_participants`
--

INSERT INTO `activity_participants` (`id`, `activity_id`, `user_id`, `assignment_type`, `task_role`, `assigned_by`, `status`, `hours_rendered`, `joined_at`, `updated_at`) VALUES
(1, 1, 3, 'Self-Joined', 'General Volunteer', NULL, '', 0.00, '2026-11-27 07:45:47', '2026-11-27 07:45:47'),
(2, 2, 3, 'Self-Joined', 'General Volunteer', NULL, '', 0.00, '2026-11-27 07:49:35', '2026-11-27 07:49:35'),
(3, 3, 6, 'Self-Joined', 'General Volunteer', NULL, '', 0.00, '2026-12-05 08:14:21', '2026-12-05 08:14:21');

-- --------------------------------------------------------

--
-- Table structure for table `assistance_requests`
--

CREATE TABLE `assistance_requests` (
  `id` int(11) NOT NULL,
  `reference_code` varchar(30) NOT NULL,
  `user_id` int(11) NOT NULL,
  `request_type` varchar(100) NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text NOT NULL,
  `urgency` enum('Low','Normal','High','Emergency') NOT NULL DEFAULT 'Normal',
  `beneficiaries_count` int(11) NOT NULL DEFAULT 1,
  `location` varchar(255) NOT NULL,
  `contact_number` varchar(20) DEFAULT NULL,
  `status` enum('Pending','Approved','In Progress','Completed','Rejected') NOT NULL DEFAULT 'Pending',
  `assigned_volunteer_id` int(11) DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `assistance_requests`
--

INSERT INTO `assistance_requests` (`id`, `reference_code`, `user_id`, `request_type`, `title`, `description`, `urgency`, `beneficiaries_count`, `location`, `contact_number`, `status`, `assigned_volunteer_id`, `admin_notes`, `created_at`, `updated_at`) VALUES
(1, 'BH-AR001', 2, 'Food Assistance', 'Food Assistance Request', 'Kain', 'Low', 1, '123 Mabini St., Brgy. San Isidro, Boac, Marinduque', '09171234501', 'Pending', NULL, NULL, '2026-11-30 05:48:53', '2026-11-30 05:48:53'),
(2, 'BH-AR002', 6, 'Educational Assistance', 'Educational Assistance Request', 'OKAY\n\nAdditional Information:\nOKAY', 'Low', 1, 'Purok 2, Paligawan Belete', '09451420980', 'Pending', NULL, NULL, '2026-12-05 07:48:44', '2026-12-05 07:48:44'),
(3, 'BH-AR003', 6, 'Emergency Assistance', 'Emergency Assistance Request', 'Hospital', 'High', 1, 'Purok 2, Paligawan Belete', '09451420980', 'Pending', NULL, NULL, '2026-12-05 08:26:18', '2026-12-05 08:26:18');

-- --------------------------------------------------------

--
-- Table structure for table `attendance_records`
--

CREATE TABLE `attendance_records` (
  `id` int(11) NOT NULL,
  `activity_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `qr_token` varchar(100) DEFAULT NULL,
  `scan_method` enum('QR Scan','Manual') NOT NULL DEFAULT 'QR Scan',
  `time_in` datetime DEFAULT NULL,
  `time_out` datetime DEFAULT NULL,
  `total_hours` decimal(5,2) NOT NULL DEFAULT 0.00,
  `status` enum('Present','Late','Absent','Excused') NOT NULL DEFAULT 'Present',
  `verified_by` int(11) DEFAULT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `notification_type` varchar(100) NOT NULL DEFAULT 'General Announcement',
  `delivery_method` varchar(50) NOT NULL DEFAULT 'Announcement',
  `message` text NOT NULL,
  `type` enum('Assistance','Volunteer','Attendance','Announcement','System') NOT NULL DEFAULT 'System',
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `email_sent` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `notification_type`, `delivery_method`, `message`, `type`, `link`, `is_read`, `email_sent`, `created_at`) VALUES
(1, 3, 'New Volunteer Assignment: Linis', 'General Announcement', 'Announcement', 'You have been assigned to \"Linis\" on Dec 12, 2026 at Paligawan.', 'System', NULL, 0, 0, '2026-11-27 07:45:47'),
(2, 3, 'New Volunteer Assignment: Maglaba', 'General Announcement', 'Announcement', 'You have been assigned to \"Maglaba\" on Nov 26, 2026 at Purok 2.', 'System', NULL, 0, 0, '2026-11-27 07:49:35'),
(3, 2, 'Assistance Request Submitted (BH-AR001)', 'General Announcement', 'Announcement', 'Your Food Assistance request (BH-AR001) with Low urgency has been received and is now Pending administrator review.', 'System', NULL, 0, 0, '2026-11-30 05:48:53'),
(4, 1, 'New Assistance Request (BH-AR001)', 'General Announcement', 'Announcement', 'Maria Santos Reyes submitted a Food Assistance request (Low urgency).', 'System', NULL, 0, 0, '2026-11-30 05:48:53'),
(5, 5, 'Promoted to System Administrator', 'General Announcement', 'Both', 'Your Bayanihan Hub account has been promoted to System Admin. You now have access to the Admin Dashboard.', 'System', NULL, 0, 0, '2026-12-04 13:28:14'),
(6, 6, 'baby', 'Assistance Request Decision', 'Both', 'baby', 'System', NULL, 0, 0, '2026-12-04 13:43:19'),
(7, 6, 'Assistance Request Submitted (BH-AR002)', 'General Announcement', 'Announcement', 'Your Educational Assistance request (BH-AR002) with Low urgency has been received and is now Pending administrator review.', 'System', NULL, 0, 0, '2026-12-05 07:48:44'),
(8, 1, 'New Assistance Request (BH-AR002)', 'General Announcement', 'Announcement', 'Eman Llanes Uel submitted a Educational Assistance request (Low urgency).', 'System', NULL, 0, 0, '2026-12-05 07:48:44'),
(9, 5, 'New Assistance Request (BH-AR002)', 'General Announcement', 'Announcement', 'Eman Llanes Uel submitted a Educational Assistance request (Low urgency).', 'System', NULL, 0, 0, '2026-12-05 07:48:44'),
(10, 6, 'New Volunteer Assignment: ijs', 'Volunteer Assignment', 'Both', 'You have been assigned to \"ijs\" (Community Service) on Dec 04, 2026 at 04:15 PM, located at hfhfhf.', 'System', NULL, 0, 0, '2026-12-05 08:14:21'),
(11, 6, 'Assistance Request Submitted (BH-AR003)', 'General Announcement', 'Announcement', 'Your Emergency Assistance request (BH-AR003) with High urgency has been received and is now Pending administrator review.', 'System', NULL, 0, 0, '2026-12-05 08:26:18'),
(12, 1, 'New Assistance Request (BH-AR003)', 'General Announcement', 'Announcement', 'Eman Llanes Uel submitted a Emergency Assistance request (High urgency).', 'System', NULL, 0, 0, '2026-12-05 08:26:18'),
(13, 5, 'New Assistance Request (BH-AR003)', 'General Announcement', 'Announcement', 'Eman Llanes Uel submitted a Emergency Assistance request (High urgency).', 'System', NULL, 0, 0, '2026-12-05 08:26:18');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `birth_date` date NOT NULL,
  `gender` varchar(30) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(150) NOT NULL,
  `address` text NOT NULL,
  `account_type` enum('Resident','Volunteer','Both','Admin') NOT NULL DEFAULT 'Resident',
  `role` enum('user','admin') NOT NULL DEFAULT 'user',
  `status` enum('active','inactive','suspended') NOT NULL DEFAULT 'active',
  `password` varchar(255) NOT NULL,
  `skills` varchar(255) DEFAULT NULL,
  `availability` varchar(100) DEFAULT 'Flexible',
  `profile_image` varchar(255) DEFAULT NULL,
  `reset_token` varchar(255) DEFAULT NULL,
  `reset_expires` datetime DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `emergency_contact` varchar(150) DEFAULT NULL,
  `emergency_phone` varchar(30) DEFAULT NULL,
  `emergency_relationship` varchar(80) DEFAULT NULL,
  `preferred_time` varchar(50) DEFAULT NULL,
  `volunteer_status` varchar(50) NOT NULL DEFAULT 'Available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `first_name`, `middle_name`, `last_name`, `birth_date`, `gender`, `phone`, `email`, `address`, `account_type`, `role`, `status`, `password`, `skills`, `availability`, `profile_image`, `reset_token`, `reset_expires`, `last_login`, `created_at`, `updated_at`, `emergency_contact`, `emergency_phone`, `emergency_relationship`, `preferred_time`, `volunteer_status`) VALUES
(1, 'Elena', 'Reyes', 'Navarro', '2021-02-24', 'Female', '09171234510', 'admin@bayanihanhub.com', '204 Quezon St., Brgy. Isok I, Boac, Marinduque', 'Admin', 'admin', 'active', '$2y$10$dwNIeSyPTHv2w5W44rKvYOPHn1bWx7MjoUCnYFE68a0nU/l4nDZFm', NULL, 'Flexible', NULL, NULL, NULL, '2026-12-04 21:26:18', '2026-11-22 03:40:46', '2026-12-04 13:26:18', NULL, NULL, NULL, NULL, 'Available'),
(2, 'Maria', 'Santos', 'Reyes', '2026-11-22', 'Female', '09171234501', 'resident@bayanihanhub.com', '123 Mabini St., Brgy. San Isidro, Boac, Marinduque', 'Resident', 'user', 'active', '$2y$10$yvqWdnJXT5Jt9CPYHOn.penlYIsmkCoIM/QMKakl74MEMPLIy.WVS', NULL, 'Flexible', NULL, NULL, NULL, '2026-12-04 20:45:47', '2026-11-22 03:47:43', '2026-12-04 12:45:47', NULL, NULL, NULL, NULL, 'Available'),
(3, 'Kay', 'Lei', 'Mei', '2026-11-04', 'Male', '09356237777', 'volunteer@bayanihanhub.com', 'Paligawan', 'Volunteer', 'user', 'active', '$2y$10$pFHwn4EWETqLbHWzI75DKOAlc/CvWVE6S.XOZlNapDSB5FfaODS2S', NULL, 'Flexible', NULL, NULL, NULL, '2026-11-26 20:04:22', '2026-11-26 12:04:09', '2026-11-26 12:04:22', NULL, NULL, NULL, NULL, 'Available'),
(4, 'gwyn', 'hunter', 'soul', '1990-01-05', 'Prefer not to say', '09991234123', 'both123@gmail.com', 'Land of Dawn', 'Both', 'user', 'active', '$2y$10$s6ssC/cv2Jj8Qti1QtBNfu9uPBgDV9Q7.h6jKdnXGAJXCnFH/EMya', NULL, 'Flexible', NULL, '176277', '2026-11-30 14:57:23', '2026-11-28 07:25:41', '2026-11-27 23:25:25', '2026-11-30 06:42:23', NULL, NULL, NULL, NULL, 'Available'),
(5, 'ADMIN', 'MAIN', 'EMAIL', '2000-01-01', 'Prefer not to say', '09451420980', 'adminbayanihanhub@gmail.com', 'Paligawan, Purok 2 Batangas', 'Admin', 'admin', 'active', '$2y$10$YVdveP9nYMF4YZRQGTOQAOKinGoRVrYzl7KPAc5IVC5lcSw4crqVW', NULL, 'Flexible', NULL, NULL, NULL, '2026-12-05 15:47:03', '2026-12-04 13:06:44', '2026-12-05 08:16:27', NULL, NULL, NULL, NULL, 'Available'),
(6, 'Eman', 'Llanes', 'Uel', '2007-02-14', 'Male', '09451420980', 'em18me01manuel@gmail.com', 'Purok 2, Paligawan Belete', 'Resident', 'user', 'active', '$2y$10$VyYTQ/8CRumcotRUZlabWeXcXUv9y69zk1Hcf/CAH97/6VizwJJyW', NULL, 'Flexible', NULL, NULL, NULL, '2026-12-05 16:19:46', '2026-12-04 13:30:58', '2026-12-05 08:19:46', NULL, NULL, NULL, NULL, 'Available');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activities`
--
ALTER TABLE `activities`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `qr_code_token` (`qr_code_token`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `activity_participants`
--
ALTER TABLE `activity_participants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_volunteer_activity` (`activity_id`,`user_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `assigned_by` (`assigned_by`);

--
-- Indexes for table `assistance_requests`
--
ALTER TABLE `assistance_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reference_code` (`reference_code`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `assigned_volunteer_id` (`assigned_volunteer_id`);

--
-- Indexes for table `attendance_records`
--
ALTER TABLE `attendance_records`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_attendance` (`activity_id`,`user_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `verified_by` (`verified_by`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activities`
--
ALTER TABLE `activities`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `activity_participants`
--
ALTER TABLE `activity_participants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `assistance_requests`
--
ALTER TABLE `assistance_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `attendance_records`
--
ALTER TABLE `attendance_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activities`
--
ALTER TABLE `activities`
  ADD CONSTRAINT `activities_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `activity_participants`
--
ALTER TABLE `activity_participants`
  ADD CONSTRAINT `activity_participants_ibfk_1` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `activity_participants_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `activity_participants_ibfk_3` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `assistance_requests`
--
ALTER TABLE `assistance_requests`
  ADD CONSTRAINT `assistance_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `assistance_requests_ibfk_2` FOREIGN KEY (`assigned_volunteer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `attendance_records`
--
ALTER TABLE `attendance_records`
  ADD CONSTRAINT `attendance_records_ibfk_1` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_records_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_records_ibfk_3` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
