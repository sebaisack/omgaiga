-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 17, 2026 at 08:18 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `talent_in_school`
--

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID',
  `title` varchar(255) NOT NULL COMMENT 'Announcement title (5-255 chars)',
  `description` text DEFAULT NULL COMMENT 'Brief overview of the event (optional, max ~1000 chars)',
  `talent_category` enum('Music','Dance','Theater/Drama','Visual Arts','Literary Arts','Sports','Culinary Arts','Technology','Academic') NOT NULL COMMENT 'Category of talent/competition',
  `venue` varchar(255) NOT NULL COMMENT 'Event location (max 255 chars)',
  `requirements` text DEFAULT NULL COMMENT 'Additional notes/requirements for participants (optional, max ~500 chars)',
  `start_datetime` datetime NOT NULL COMMENT 'Event start: YYYY-MM-DD HH:MM:SS',
  `end_datetime` datetime NOT NULL COMMENT 'Event end: YYYY-MM-DD HH:MM:SS',
  `status` enum('upcoming','ongoing','past') NOT NULL DEFAULT 'upcoming' COMMENT 'Event lifecycle status',
  `region` varchar(100) NOT NULL COMMENT 'Administrative region (e.g., Dar es Salaam)',
  `district` varchar(100) NOT NULL COMMENT 'District within region (e.g., Ilala)',
  `created_by` varchar(150) NOT NULL COMMENT 'Name of District Manager who created this',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Record creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last modification time'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`id`, `title`, `description`, `talent_category`, `venue`, `requirements`, `start_datetime`, `end_datetime`, `status`, `region`, `district`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'dfghj', 'dfghjkl', 'Dance', 'CCM kirumba', 'dfghjkl', '2026-05-17 17:49:00', '2026-05-26 20:49:00', 'upcoming', 'Dar es Salaam', 'Ubungo', 'ema emaa', '2026-05-17 14:49:52', '2026-05-17 14:49:52');

-- --------------------------------------------------------

--
-- Table structure for table `clubs`
--

CREATE TABLE `clubs` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID',
  `school_id` varchar(50) NOT NULL COMMENT 'References schools.school_id',
  `club_name` varchar(100) NOT NULL COMMENT 'Club name from approved whitelist (max 100 chars)',
  `focus_area` varchar(150) NOT NULL COMMENT 'Primary focus/activity area (e.g., Singing, Football)',
  `activities` text DEFAULT NULL COMMENT 'Detailed description of club activities (max 500 chars)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Club registration time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last modification time'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `clubs`
--

INSERT INTO `clubs` (`id`, `school_id`, `club_name`, `focus_area`, `activities`, `created_at`, `updated_at`) VALUES
(1, 'SCH-0001', 'Rumanyika Club', 'samples', 'samples', '2026-05-17 12:11:56', '2026-05-17 12:11:56'),
(2, 'SCH-0001', 'Mikumi club', 'hhkl', 'fghj', '2026-05-17 12:13:20', '2026-05-17 12:13:20'),
(3, 'SCH-0001', 'Serengeti  Club', 'playing football,netball,basket ball', 'playing football,netball,basket ball', '2026-05-17 14:33:53', '2026-05-17 14:33:53'),
(4, 'SCH-0003', 'Rumanyika Club', 'football', 'asdfghjk', '2026-05-17 17:07:10', '2026-05-17 17:07:10'),
(5, 'SCH-0003', 'Serengeti  Club', 'football', 'sd', '2026-05-17 17:07:30', '2026-05-17 17:07:30');

-- --------------------------------------------------------

--
-- Table structure for table `district_managers`
--

CREATE TABLE `district_managers` (
  `id` int(11) NOT NULL,
  `district_manager_id` varchar(20) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `surname` varchar(100) NOT NULL,
  `gender` enum('Male','Female','Other') NOT NULL,
  `email` varchar(255) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `region` varchar(100) NOT NULL,
  `district` varchar(100) NOT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `district_managers`
--

INSERT INTO `district_managers` (`id`, `district_manager_id`, `first_name`, `middle_name`, `surname`, `gender`, `email`, `username`, `password`, `region`, `district`, `profile_image`, `created_at`) VALUES
(3, 'DM-00003', 'ISACKgbvcdrt', 'ghjkmnbv', 'SEBASTIANdddd', 'Male', 'mjugcded@gmail.com', 'dm_sebastiandddd', '$2y$10$B.zDoyzTHGijatVL2qv1oOYAeAGX.vfhn4joNwyngUywCRYTGHFPy', 'Dar es Salaam', 'Ilala', NULL, '2026-05-17 14:28:49'),
(4, 'DM-00004', 'ema', 'emaa', 'emaa', 'Male', 'ema2@gmail.com', 'dm_emaa', '$2y$10$DAMPoxplwemYe9bLb5olK.KVOWB4rpsdaiErR2hQIYHZan2h5bM9C', 'Dar es Salaam', 'Ubungo', NULL, '2026-05-17 14:42:45');

-- --------------------------------------------------------

--
-- Table structure for table `district_result`
--

CREATE TABLE `district_result` (
  `result_id` int(11) NOT NULL COMMENT 'Internal auto-increment ID for district-level result records',
  `student_id` int(11) NOT NULL COMMENT 'References students.id (the student being assessed)',
  `talent_name` varchar(100) NOT NULL COMMENT 'Normalized talent name (e.g., "soccer", "choir singing")',
  `total_score` decimal(5,2) DEFAULT NULL COMMENT 'Marks entered by Sport Teacher (0.00 - 100.00)',
  `grade` varchar(3) DEFAULT NULL COMMENT 'Letter grade: A+, A, B+, B, C, D, E, F',
  `grade_point` decimal(3,1) DEFAULT NULL COMMENT 'Numeric grade point: 1.0, 1.5, 2.0, ... 4.5',
  `status` enum('Pending','Not Pending') DEFAULT 'Not Pending' COMMENT 'Pending (≥50%) / Not Pending (<50%)',
  `remarks` varchar(255) DEFAULT NULL COMMENT 'Teacher-entered remarks (max 255 chars)',
  `uploaded_by` varchar(100) NOT NULL COMMENT 'Sport Teacher ID/name who uploaded this result',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'First time result was recorded',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last modification time',
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'When result was uploaded to district view',
  `id` int(11) DEFAULT NULL,
  `club_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `district_result`
--

INSERT INTO `district_result` (`result_id`, `student_id`, `talent_name`, `total_score`, `grade`, `grade_point`, `status`, `remarks`, `uploaded_by`, `created_at`, `updated_at`, `uploaded_at`, `id`, `club_id`) VALUES
(1, 2, 'Poetry', 100.00, 'A+', 1.0, 'Pending', 'Excellent', 'ISACK SEBASTIAN', '2026-05-17 13:23:52', '2026-05-17 13:23:52', '2026-05-17 13:23:52', NULL, NULL),
(2, 1, 'Choir Singing', 100.00, 'A+', 1.0, 'Pending', 'Excellent', 'ISACK SEBASTIAN', '2026-05-17 13:23:52', '2026-05-17 13:23:52', '2026-05-17 13:23:52', NULL, NULL),
(3, 3, 'Ballroom Dance', 100.00, 'A+', 1.0, 'Pending', 'Excellent', 'ema emaa', '2026-05-17 15:18:00', '2026-05-17 15:18:00', '2026-05-17 15:18:00', NULL, NULL),
(4, 7, 'Story Writing', 100.00, 'A+', 1.0, 'Pending', 'Excellent', 'ema emaa', '2026-05-17 17:22:18', '2026-05-17 17:22:18', '2026-05-17 17:22:18', NULL, NULL),
(5, 6, 'Story Writing', 100.00, 'A+', 1.0, 'Pending', 'Excellent', 'ema emaa', '2026-05-17 17:22:18', '2026-05-17 17:22:18', '2026-05-17 17:22:18', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `head_teachers`
--

CREATE TABLE `head_teachers` (
  `id` int(11) NOT NULL,
  `teacher_id` varchar(20) NOT NULL COMMENT 'Auto-generated: HT-0001, HT-0002, etc.',
  `username` varchar(100) NOT NULL COMMENT 'Auto-generated login: ht_johndoe',
  `full_name` varchar(150) NOT NULL COMMENT 'Full name as entered during registration',
  `email` varchar(255) NOT NULL COMMENT 'Official email address',
  `phone` varchar(15) NOT NULL COMMENT '10-digit phone number (validated)',
  `profile_image` varchar(255) DEFAULT NULL COMMENT 'Filename of uploaded photo',
  `school_id` varchar(50) NOT NULL COMMENT 'References schools.school_id',
  `school_name` varchar(255) NOT NULL COMMENT 'Denormalized school name for quick display',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password (PASSWORD_DEFAULT/bcrypt)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `head_teachers`
--

INSERT INTO `head_teachers` (`id`, `teacher_id`, `username`, `full_name`, `email`, `phone`, `profile_image`, `school_id`, `school_name`, `password`, `created_at`, `updated_at`) VALUES
(1, 'HT-0001', 'ht_mr_elisha', 'Mr Elisha', 'sebastianisack8@gmail.com', '0752122502', NULL, 'SCH-0001', 'sahara secondary school', '$2y$10$EBZlN3R5t0u3n22rBNt9KOH6rBXy3EehI7akkYF20PW0a50toC/Mi', '2026-05-17 11:50:09', '2026-05-17 11:50:09');

-- --------------------------------------------------------

--
-- Table structure for table `results`
--

CREATE TABLE `results` (
  `result_id` int(11) NOT NULL COMMENT 'Internal auto-increment ID for result records',
  `student_id` int(11) NOT NULL COMMENT 'References students.id (the student being assessed)',
  `talent_name` varchar(100) NOT NULL COMMENT 'Normalized talent name (lowercase, trimmed) - e.g., "soccer", "choir singing"',
  `total_score` decimal(5,2) DEFAULT NULL COMMENT 'Marks entered by teacher (0.00 - 100.00)',
  `grade` varchar(3) DEFAULT NULL COMMENT 'Letter grade: A+, A, B+, B, C, D, E, F',
  `grade_point` decimal(3,1) DEFAULT NULL COMMENT 'Numeric grade point: 1.0, 1.5, 2.0, ... 4.5',
  `status` varchar(20) DEFAULT 'Not Set' COMMENT 'Pending / Not Pending / Not Set (based on marks >= 50)',
  `remarks` varchar(255) DEFAULT NULL COMMENT 'Teacher-entered remarks (max 255 chars)',
  `auto_remarks` varchar(255) DEFAULT NULL COMMENT 'System-generated remarks based on score (Excellent, Good, etc.)',
  `uploaded_by` varchar(100) NOT NULL COMMENT 'Sport Teacher ID/name who uploaded this result',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'First time result was recorded',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last time result was modified',
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT '✅ THE MISSING COLUMN - Used in your SELECT query',
  `club_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `results`
--

INSERT INTO `results` (`result_id`, `student_id`, `talent_name`, `total_score`, `grade`, `grade_point`, `status`, `remarks`, `auto_remarks`, `uploaded_by`, `created_at`, `updated_at`, `uploaded_at`, `club_id`) VALUES
(1, 2, 'poetry', 100.00, 'A+', 1.0, 'Pending', 'fff', 'Excellent', 'SPT-0001', '2026-05-17 12:14:39', '2026-05-17 17:15:16', '2026-05-17 12:14:39', NULL),
(2, 1, 'choir singing', 90.00, 'A+', 1.0, 'Promoted', '', 'Excellent', 'SPT-0001', '2026-05-17 12:14:39', '2026-05-17 15:21:30', '2026-05-17 12:14:39', NULL),
(3, 3, 'ballroom dance', 88.00, 'A', 1.5, 'Promoted', '', 'Very good', 'SPT-0001', '2026-05-17 14:36:30', '2026-05-17 14:46:59', '2026-05-17 14:36:30', NULL),
(4, 5, 'ballet', 75.00, 'A', 1.5, 'Promoted', 'exallent', 'Very good', 'SPT-0001', '2026-05-17 16:13:34', '2026-05-17 17:15:06', '2026-05-17 16:13:34', NULL),
(5, 4, 'ballet', 100.00, 'A+', 1.0, 'Pending', 'good', 'Excellent', 'SPT-0001', '2026-05-17 16:13:34', '2026-05-17 17:15:14', '2026-05-17 16:13:34', NULL),
(6, 7, 'story writing', 90.00, 'A+', 1.0, 'Promoted', '', 'Excellent', 'SPT-0002', '2026-05-17 17:10:05', '2026-05-17 17:20:47', '2026-05-17 17:10:05', NULL),
(7, 6, 'story writing', 99.00, 'A+', 1.0, 'Promoted', '', 'Excellent', 'SPT-0002', '2026-05-17 17:10:05', '2026-05-17 17:20:47', '2026-05-17 17:10:05', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `schools`
--

CREATE TABLE `schools` (
  `id` int(11) NOT NULL,
  `school_id` varchar(20) NOT NULL,
  `school_name` varchar(255) NOT NULL,
  `address` varchar(255) NOT NULL,
  `region` varchar(100) NOT NULL,
  `district` varchar(100) NOT NULL,
  `ward` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `schools`
--

INSERT INTO `schools` (`id`, `school_id`, `school_name`, `address`, `region`, `district`, `ward`, `phone`, `created_at`) VALUES
(1, 'SCH-0001', 'sahara secondary school', 'mikocheni', 'Dar es Salaam', 'Ubungo', 'Ubungo', '0752122502', '2026-05-17 11:44:39'),
(2, 'SCH-0002', 'mwanza sec', 'mikocheni', 'Dar es Salaam', 'Ubungo', 'Mabibo', '0752122502', '2026-05-17 13:30:30'),
(3, 'SCH-0003', 'seba secondary school', 'mikocheni', 'Dar es Salaam', 'Ubungo', 'Ubungo', '0752122502', '2026-05-17 14:31:55');

-- --------------------------------------------------------

--
-- Table structure for table `sport_teachers`
--

CREATE TABLE `sport_teachers` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID for ordering/queries',
  `teacher_id` varchar(20) NOT NULL COMMENT 'Auto-generated: SPT-0001, SPT-0002, etc.',
  `username` varchar(100) NOT NULL COMMENT 'Auto-generated login: spt_johndoe, spt_johndoe1, etc.',
  `full_name` varchar(150) NOT NULL COMMENT 'Full name of sport teacher',
  `gender` enum('Male','Female') NOT NULL COMMENT 'Gender selection',
  `phone` varchar(15) NOT NULL COMMENT '10-digit phone number (validated: /^[0-9]{10}$/)',
  `email` varchar(255) NOT NULL COMMENT 'Official email address (must be unique)',
  `profile_image` varchar(255) DEFAULT NULL COMMENT 'Filename of uploaded profile photo',
  `school_id` varchar(50) NOT NULL COMMENT 'References schools.school_id',
  `school_name` varchar(255) NOT NULL COMMENT 'Denormalized school name for quick display',
  `region` varchar(100) NOT NULL COMMENT 'Administrative region',
  `district` varchar(100) NOT NULL COMMENT 'District within region',
  `ward` varchar(100) NOT NULL COMMENT 'Ward within district',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password using PASSWORD_DEFAULT (bcrypt)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Record creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update time'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `sport_teachers`
--

INSERT INTO `sport_teachers` (`id`, `teacher_id`, `username`, `full_name`, `gender`, `phone`, `email`, `profile_image`, `school_id`, `school_name`, `region`, `district`, `ward`, `password`, `created_at`, `updated_at`) VALUES
(1, 'SPT-0001', 'spt_mr_elisha', 'Mr Elisha', 'Male', '0752122502', 'sebastianisack8@gmail.com', NULL, 'SCH-0001', 'sahara secondary school', 'Dar es Salaam', 'Ubungo', 'Ubungo', '$2y$10$L/PcNFepJtrl0SzVt1U17O4/PC5OB1drWlZ2EyVyUFV0uW6OEAHgK', '2026-05-17 11:48:55', '2026-05-17 11:48:55'),
(2, 'SPT-0002', 'spt_mwaisa', 'mwaisa', 'Male', '0752122502', 'mwaisa@gmail.com', 'upload_img/profiles/st_SPT-0002_48714712d8d3faf9.jpg', 'SCH-0003', 'seba secondary school', 'Dar es Salaam', 'Ubungo', 'Ubungo', '$2y$10$SpiQqeejhHVJXMo9/Zrr.uneH/YGi7xmyl8PxCbBeHLKQtbGHSGh6', '2026-05-17 17:03:50', '2026-05-17 17:06:15');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID',
  `username` varchar(50) NOT NULL COMMENT 'Auto-generated login: johndoe, johndoe1, etc. (max 30 chars + counter)',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password using PASSWORD_DEFAULT (bcrypt)',
  `student_name` varchar(100) NOT NULL COMMENT 'Full name of student (max 100 chars)',
  `age` tinyint(3) UNSIGNED DEFAULT NULL COMMENT 'Age in years (validated: 4-25, nullable)',
  `standard` varchar(50) NOT NULL COMMENT 'Class/Grade level (e.g., Form 2, Standard 5)',
  `email` varchar(120) NOT NULL COMMENT 'Student email address (must be unique across system)',
  `phone` varchar(15) DEFAULT NULL COMMENT '10-digit phone number (optional, validated: /^[0-9]{10}$/)',
  `school_id` varchar(50) NOT NULL COMMENT 'References schools.school_id',
  `club` varchar(100) NOT NULL COMMENT 'Club name from registered clubs (references clubs.club_name)',
  `talent` varchar(100) NOT NULL COMMENT 'Selected talent from categorized list (Music, Dance, Sports, etc.)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Registration time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last modification time',
  `club_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `username`, `password`, `student_name`, `age`, `standard`, `email`, `phone`, `school_id`, `club`, `talent`, `created_at`, `updated_at`, `club_id`) VALUES
(1, 'sss', '$2y$10$uQ7aaCqSDTKsq9CaIhLzfOisCcswvLzhti56OBddzNMqeaBm75Lme', 'sss', 22, 'form 3', 'sebastianisack8@gmail.com', '0009987654', 'SCH-0001', 'Rumanyika Club', 'Choir Singing', '2026-05-17 12:12:45', '2026-05-17 13:26:39', NULL),
(2, 'jumamosi', '$2y$10$rNpJZJj0pZHWxyD4M.eRAO0KdB4KizOx7r.xwdKgAhXhylC0yaHJe', 'jumamosi', 22, 'form 3', 'juma@gmail.com', '0998765445', 'SCH-0001', 'Mikumi club', 'Poetry', '2026-05-17 12:14:14', '2026-05-17 12:14:14', NULL),
(3, 'james', '$2y$10$lKZ48Dguwu/X4UkiPwwLR.LpbD8dxfOIczClG/rN6G6QTs2BM3R9O', 'james', 22, 'form 4', 'jamesmusa@gmail.com', '0998765456', 'SCH-0001', 'Rumanyika Club', 'Ballroom Dance', '2026-05-17 14:35:07', '2026-05-17 14:35:07', NULL),
(4, 'sssssss', '$2y$10$9goBwG9bMFG13ByVzAKyTOcO4HlhZq6e5UbGy1wcOijvORyIvoDhW', 'sssssss', 22, 'form 3', 'simba@gmail.com', '1234987654', 'SCH-0001', 'Rumanyika Club', 'Ballet', '2026-05-17 16:02:09', '2026-05-17 16:02:09', NULL),
(5, 'gggg', '$2y$10$6oba7WMYeT108k8qFmxHLOhAdaRzVcMk6U8S1Q.GDajZB5U3Tn7B.', 'gggg', 22, 'form 3', 'simba44@gmail.com', '1234987654', 'SCH-0001', 'Rumanyika Club', 'Ballet', '2026-05-17 16:02:24', '2026-05-17 16:02:24', NULL),
(6, 'julias', '$2y$10$QyKaWtjbsHpUG1QzICTPaeSvVoNn3L/HXoEQnOmIRoJ373uj9jq.a', 'julias', 22, 'form 4', 'julias@gmail.com', '1234567890', 'SCH-0003', 'Rumanyika Club', 'Story Writing', '2026-05-17 17:08:36', '2026-05-17 17:08:36', NULL),
(7, 'charles', '$2y$10$26AmbdUGIa.ZlSYRvcTYRuLPZGXLp0SXBv7tmd8UGcpfRfu57Q.Mi', 'charles', 22, 'form 4', 'julias6@gmail.com', '1234567890', 'SCH-0003', 'Rumanyika Club', 'Story Writing', '2026-05-17 17:09:14', '2026-05-17 17:09:14', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `super_admins`
--

CREATE TABLE `super_admins` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `username` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `gender` enum('Male','Female') DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `super_admins`
--

INSERT INTO `super_admins` (`id`, `name`, `username`, `email`, `phone`, `gender`, `password`, `created_at`, `updated_at`) VALUES
(1, 'Super Administrator', 'admin', 'admin@gmail.com', NULL, NULL, 'admin123', '2026-05-17 11:14:50', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `wards_managers`
--

CREATE TABLE `wards_managers` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID',
  `ward_manager_id` varchar(20) NOT NULL COMMENT 'Auto-generated: WM-00001, WM-00002, etc.',
  `username` varchar(100) NOT NULL COMMENT 'Auto-generated login: wm_surname, wm_surname1, etc.',
  `first_name` varchar(100) NOT NULL COMMENT 'First name of ward manager',
  `middle_name` varchar(100) DEFAULT NULL COMMENT 'Middle name (optional)',
  `surname` varchar(100) NOT NULL COMMENT 'Surname/last name',
  `gender` enum('Male','Female','Other') NOT NULL COMMENT 'Gender selection',
  `email` varchar(255) NOT NULL COMMENT 'Official email address (must be unique)',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password using PASSWORD_DEFAULT (bcrypt)',
  `profile_image` varchar(255) DEFAULT NULL COMMENT 'Filename of uploaded profile photo',
  `region` varchar(100) NOT NULL COMMENT 'Administrative region (e.g., Dar es Salaam)',
  `district` varchar(100) NOT NULL COMMENT 'District within region (e.g., Ilala)',
  `ward` varchar(100) NOT NULL COMMENT 'Ward within district (e.g., Buguruni)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Record creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update time'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `wards_managers`
--

INSERT INTO `wards_managers` (`id`, `ward_manager_id`, `username`, `first_name`, `middle_name`, `surname`, `gender`, `email`, `password`, `profile_image`, `region`, `district`, `ward`, `created_at`, `updated_at`) VALUES
(1, 'WM-00001', 'wm_sebastian', 'ISACK', 'nyarob', 'SEBASTIAN', 'Male', 'sebastianisack8@gmail.com', '$2y$10$Jq1H62wAMYhJCwvRkbUb9uWEjKyhBAGril2TuHAZ1iJAtsB/SUcZa', NULL, 'Dar es Salaam', 'Ubungo', 'Mabibo', '2026-05-17 11:50:48', '2026-05-17 11:50:48'),
(2, 'WM-00002', 'wm_musa', 'kaka', 'nyarob', 'musa', 'Male', 'kakamusa@gmail.com', '$2y$10$XtjysCMpLGxe92ysk3A8xeZegspwElSxkVWOD38C837xphpF0oLZu', NULL, 'Dar es Salaam', 'Ubungo', 'Ubungo', '2026-05-17 13:31:48', '2026-05-17 13:31:48'),
(3, 'WM-00003', 'wm_cvbnm', 'kjhgfd', 'dvnm,', 'cvbnm,', 'Male', 'dfghjkl@gmail.com', '$2y$10$CR0/pDVT4HZ.Xc6w/PoI6ujPuEe1vrNGMoOm/2MDl9Kg5buAtyaYi', NULL, 'Dar es Salaam', 'Ubungo', 'Mbezi', '2026-05-17 14:19:21', '2026-05-17 14:19:21'),
(4, 'WM-00004', 'wm_sebastianfff', 'ISACKfffff', 'dfghjkgdsse', 'SEBASTIANfff', 'Male', 'sebastihhhhh@gmail.com', '$2y$10$umGVNE1Gs7yzqvXOt0866uJDwaEtGsNsZ9sy3EtCa8LHpt6wL6bPW', NULL, 'Dar es Salaam', 'Ubungo', 'Kibamba', '2026-05-17 14:27:53', '2026-05-17 14:27:53');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `clubs`
--
ALTER TABLE `clubs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `district_managers`
--
ALTER TABLE `district_managers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `district_manager_id` (`district_manager_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_region_district` (`region`,`district`),
  ADD KEY `idx_search` (`first_name`,`surname`,`district_manager_id`);

--
-- Indexes for table `district_result`
--
ALTER TABLE `district_result`
  ADD PRIMARY KEY (`result_id`);

--
-- Indexes for table `head_teachers`
--
ALTER TABLE `head_teachers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `teacher_id` (`teacher_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `results`
--
ALTER TABLE `results`
  ADD PRIMARY KEY (`result_id`);

--
-- Indexes for table `schools`
--
ALTER TABLE `schools`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `school_id` (`school_id`),
  ADD UNIQUE KEY `school_name` (`school_name`);

--
-- Indexes for table `sport_teachers`
--
ALTER TABLE `sport_teachers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `teacher_id` (`teacher_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `super_admins`
--
ALTER TABLE `super_admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `wards_managers`
--
ALTER TABLE `wards_managers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ward_manager_id` (`ward_manager_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID', AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `clubs`
--
ALTER TABLE `clubs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID', AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `district_managers`
--
ALTER TABLE `district_managers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `district_result`
--
ALTER TABLE `district_result`
  MODIFY `result_id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID for district-level result records', AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `head_teachers`
--
ALTER TABLE `head_teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `results`
--
ALTER TABLE `results`
  MODIFY `result_id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID for result records', AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `schools`
--
ALTER TABLE `schools`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `sport_teachers`
--
ALTER TABLE `sport_teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID for ordering/queries', AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID', AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `super_admins`
--
ALTER TABLE `super_admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `wards_managers`
--
ALTER TABLE `wards_managers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID', AUTO_INCREMENT=5;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
