-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 13, 2025 at 10:38 PM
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
-- Database: `superbdeal_db1`
--

-- --------------------------------------------------------

--
-- Table structure for table `audit_trail`
--

CREATE TABLE `audit_trail` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `audit_trail`
--

INSERT INTO `audit_trail` (`id`, `user_id`, `action`, `role`, `timestamp`) VALUES
(4, 14, 'Logged in as customer', 'customer', '2025-08-13 01:05:00'),
(5, 15, 'Placed booking', 'customer', '2025-08-15 04:12:00'),
(6, 16, 'Payment processed', 'customer', '2025-08-26 00:25:00'),
(7, 17, 'Checked booking status', 'customer', '2025-09-05 09:25:00'),
(8, 18, 'Service feedback submitted', 'customer', '2025-09-08 01:00:00'),
(9, 19, 'Booking cancelled', 'customer', '2025-09-16 02:50:00'),
(10, 20, 'Requested invoice', 'customer', '2025-09-25 04:00:00'),
(11, 21, 'Changed password', 'customer', '2025-10-02 06:30:00'),
(12, 22, 'New booking placed', 'customer', '2025-10-13 08:00:00'),
(13, 23, 'Service completed', 'customer', '2025-10-27 01:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `blocked_dates`
--

CREATE TABLE `blocked_dates` (
  `id` int(11) NOT NULL,
  `blocked_date` date NOT NULL,
  `reason` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `blocked_dates`
--

INSERT INTO `blocked_dates` (`id`, `blocked_date`, `reason`, `created_by`, `created_at`) VALUES
(1, '2025-08-30', 'System maintenance', 14, '2025-08-13 05:20:00'),
(2, '2025-09-03', 'Holiday closure', 15, '2025-08-15 06:23:00'),
(3, '2025-09-16', 'Inventory audit', 16, '2025-08-26 03:45:00'),
(4, '2025-09-20', 'Staff team-building', 17, '2025-09-05 12:00:00'),
(5, '2025-10-01', 'Preventive maintenance', 18, '2025-09-08 07:23:00'),
(6, '2025-10-09', 'Special event', 19, '2025-09-16 08:00:00'),
(7, '2025-10-14', 'Water supply shutdown', 20, '2025-09-25 08:10:00'),
(8, '2025-10-21', 'Network upgrade', 21, '2025-10-02 11:45:00'),
(9, '2025-10-22', 'Year-end cleaning', 22, '2025-10-13 14:12:00'),
(10, '2025-11-05', 'Annual safety check', 23, '2025-10-27 06:59:00');

-- --------------------------------------------------------

--
-- Table structure for table `cars`
--

CREATE TABLE `cars` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `make` varchar(50) NOT NULL,
  `model` varchar(50) NOT NULL,
  `year` year(4) NOT NULL,
  `plate_number` varchar(20) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `cars`
--

INSERT INTO `cars` (`id`, `user_id`, `make`, `model`, `year`, `plate_number`) VALUES
(1, 4, 'Toyota', 'Vios', '2021', 'ABC 100'),
(2, 4, 'Honda', 'Civic', '2019', 'XYZ 999'),
(3, 3, 'Nissan', 'Navara', '2023', 'DEF 555');

-- --------------------------------------------------------

--
-- Table structure for table `contact_messages`
--

CREATE TABLE `contact_messages` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `message` text NOT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `contact_messages`
--

INSERT INTO `contact_messages` (`id`, `name`, `email`, `phone`, `message`, `submitted_at`) VALUES
(4, 'John Doe', 'john.doe@example.com', '09181110000', 'Can I ask for a Saturday body wash appointment?', '2025-08-13 02:12:00'),
(5, 'Jane Smith', 'jane.smith@example.com', '09182220000', 'Is engine cleaning available on weekdays?', '2025-08-15 05:30:00'),
(6, 'Mike Johnson', 'mikej@example.com', '09183330000', 'May I book for brake repair?', '2025-08-26 01:10:00'),
(7, 'Emily Brown', 'emilyb@example.com', '09184440000', 'Would you have slots for next week?', '2025-09-05 10:40:00'),
(8, 'Chris Lee', 'chrisl@example.com', '09185550000', 'How long does AC cleaning take?', '2025-09-08 02:10:00'),
(9, 'Anna Kim', 'annak@example.com', '09186660000', 'Can I get a quote for ceramic coating?', '2025-09-16 04:00:00'),
(10, 'David Wu', 'davidw@example.com', '09187770000', 'Is there a warranty for brake services?', '2025-09-25 05:40:00'),
(11, 'Sophia Lim', 'sophial@example.com', '09188880000', 'Do I get loyalty discount if booked online?', '2025-10-02 07:05:00'),
(12, 'Brian Tan', 'briant@example.com', '09189990000', 'Can I change my booking date?', '2025-10-13 09:00:00'),
(13, 'Rachel Ong', 'rachelo@example.com', '09181111000', 'Do you have birthday promos for customers?', '2025-10-27 03:15:00');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `car_id` int(11) DEFAULT NULL,
  `assigned_staff_id` int(11) DEFAULT NULL,
  `item_id` int(11) DEFAULT NULL,
  `is_tyre` tinyint(1) DEFAULT 0,
  `quantity` int(11) DEFAULT 1,
  `purchase_type` varchar(20) DEFAULT NULL,
  `buy_subtype` varchar(20) DEFAULT NULL,
  `delivery_address` text DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `shipping_fee` decimal(10,2) DEFAULT 0.00,
  `vehicle_type` varchar(50) DEFAULT NULL,
  `car_model` varchar(100) DEFAULT NULL,
  `plate_number` varchar(20) DEFAULT NULL,
  `contact_phone` varchar(20) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `appointment_date` datetime DEFAULT NULL,
  `service` text DEFAULT NULL,
  `priority` varchar(10) DEFAULT 'Medium',
  `status` varchar(50) DEFAULT 'pending',
  `draft` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `payment_id` varchar(255) DEFAULT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `full_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `down_payment_amount` decimal(10,2) DEFAULT 0.00,
  `remaining_amount` decimal(10,2) DEFAULT 0.00,
  `payment_status` enum('pending','partial_paid','paid','failed','canceled') DEFAULT 'pending',
  `staff_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `user_id`, `car_id`, `assigned_staff_id`, `item_id`, `is_tyre`, `quantity`, `purchase_type`, `buy_subtype`, `delivery_address`, `amount`, `shipping_fee`, `vehicle_type`, `car_model`, `plate_number`, `contact_phone`, `notes`, `appointment_date`, `service`, `priority`, `status`, `draft`, `created_at`, `payment_id`, `payment_method`, `full_amount`, `down_payment_amount`, `remaining_amount`, `payment_status`, `staff_id`) VALUES
(4, 14, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 1500.00, 0.00, NULL, NULL, NULL, NULL, 'Body wash for sedan.', '2025-08-15 09:00:00', 'Body Wash', 'Medium', 'completed', 0, '2025-08-13 03:11:00', NULL, 'cash', 1500.00, 0.00, 0.00, 'paid', 13),
(5, 15, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 2000.00, 0.00, NULL, NULL, NULL, NULL, 'Engine cleaning requested.', '2025-08-17 10:30:00', 'Engine Cleaning', 'High', 'pending', 0, '2025-08-15 06:40:00', NULL, 'card', 2000.00, 1000.00, 1000.00, 'partial_paid', 13),
(6, 16, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 3000.00, 0.00, NULL, NULL, NULL, NULL, 'Brake repair urgent.', '2025-08-27 14:00:00', 'Brake Repair', 'High', 'completed', 0, '2025-08-26 02:10:00', NULL, 'gcash', 3000.00, 0.00, 0.00, 'paid', 13),
(7, 17, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 1650.00, 0.00, NULL, NULL, NULL, NULL, 'Regular body wash.', '2025-09-09 08:30:00', 'Body Wash', 'Low', 'pending', 0, '2025-09-05 11:00:00', NULL, 'cash', 1650.00, 0.00, 1650.00, 'pending', 13),
(8, 18, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 2500.00, 0.00, NULL, NULL, NULL, NULL, 'AC cleaning and inspection.', '2025-09-13 12:45:00', 'AC System Recharge', 'Medium', 'completed', 0, '2025-09-08 03:40:00', NULL, 'card', 2500.00, 0.00, 0.00, 'paid', 13),
(9, 19, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 9000.00, 0.00, NULL, NULL, NULL, NULL, 'Ceramic coating quote.', '2025-09-20 13:00:00', 'Ceramic Coating', 'High', 'pending', 0, '2025-09-16 06:00:00', NULL, 'gcash', 9000.00, 3000.00, 6000.00, 'partial_paid', 13),
(10, 20, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 2700.00, 0.00, NULL, NULL, NULL, NULL, 'Brake service booked.', '2025-09-28 11:30:00', 'Brake Service', 'Medium', 'completed', 0, '2025-09-25 05:45:00', NULL, 'cash', 2700.00, 0.00, 0.00, 'paid', 13),
(11, 21, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 1900.00, 0.00, NULL, NULL, NULL, NULL, 'Body wash loyalty.', '2025-10-05 09:00:00', 'Body Wash', 'Low', 'completed', 0, '2025-10-02 08:00:00', NULL, 'card', 1900.00, 0.00, 0.00, 'paid', 13),
(12, 22, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 1850.00, 0.00, NULL, NULL, NULL, NULL, 'Date changed for booking.', '2025-10-15 16:30:00', 'Suspension Upgrade', 'Medium', 'pending', 0, '2025-10-13 10:01:00', NULL, 'gcash', 1850.00, 0.00, 1850.00, 'pending', 13),
(13, 23, NULL, 13, NULL, 0, 1, NULL, NULL, NULL, 3500.00, 0.00, NULL, NULL, NULL, NULL, 'Birthday body wash special.', '2025-10-29 11:00:00', 'Body Wash', 'Medium', 'completed', 0, '2025-10-27 04:21:00', NULL, 'cash', 3500.00, 0.00, 0.00, 'paid', 13),
(14, 14, NULL, 13, 1, 1, 2, NULL, NULL, '101 Jupiter St, Makati', 32000.00, 800.00, NULL, NULL, NULL, NULL, 'Bought 2 Pirelli P Zero tyres.', '2025-06-13 09:00:00', 'Tyre Purchase', 'Medium', 'completed', 0, '2025-06-11 02:15:00', NULL, 'gcash', 32000.00, 10000.00, 22000.00, 'partial_paid', 13),
(15, 15, NULL, 13, 2, 1, 4, NULL, NULL, '77 Taft Ave, Manila', 68000.00, 1200.00, NULL, NULL, NULL, NULL, 'Michelin Pilot Sport 4 x4 purchased.', '2025-07-16 10:00:00', 'Tyre Purchase', 'High', 'completed', 0, '2025-07-14 00:30:00', NULL, 'card', 68000.00, 0.00, 68000.00, 'paid', 13),
(16, 16, NULL, 13, 3, 1, 1, NULL, NULL, '456 Boni Ave, Mandaluyong', 12000.00, 500.00, NULL, NULL, NULL, NULL, 'Goodyear Eagle F1 single tyre.', '2025-05-20 13:45:00', 'Tyre Purchase', 'Low', 'completed', 0, '2025-05-18 07:40:00', NULL, 'cash', 12000.00, 0.00, 12000.00, 'paid', 13),
(17, 17, NULL, 13, 4, 1, 6, NULL, NULL, '22 C5 Rd, QC', 90000.00, 1800.00, NULL, NULL, NULL, NULL, 'Jianxin JX359 truck tyres bulk.', '2025-08-10 09:00:00', 'Tyre Purchase', 'High', 'completed', 0, '2025-08-09 01:15:00', NULL, 'gcash', 90000.00, 30000.00, 60000.00, 'partial_paid', 13),
(18, 18, NULL, 13, 1, 1, 2, NULL, NULL, '159 Ortigas Ave, Pasig', 33000.00, 600.00, NULL, NULL, NULL, NULL, '2x Pirelli Z Zero for sedan.', '2025-09-26 10:00:00', 'Tyre Purchase', 'Medium', 'completed', 0, '2025-09-24 05:10:00', NULL, 'card', 33000.00, 0.00, 33000.00, 'paid', 13),
(19, 19, NULL, 13, 2, 1, 1, NULL, NULL, '420 Malugay St, Makati', 17000.00, 300.00, NULL, NULL, NULL, NULL, 'Michelin Pilot Sport 4 fitted.', '2025-06-08 10:00:00', 'Tyre Purchase', 'Low', 'completed', 0, '2025-06-07 03:25:00', NULL, 'gcash', 17000.00, 0.00, 17000.00, 'paid', 13),
(20, 20, NULL, 13, 3, 1, 3, NULL, NULL, '393 Shaw Blvd, Mandaluyong', 36000.00, 1200.00, NULL, NULL, NULL, NULL, 'Goodyear Eagle F1 tires for SUV.', '2025-07-20 09:30:00', 'Tyre Purchase', 'Medium', 'completed', 0, '2025-07-19 06:32:00', NULL, 'cash', 36000.00, 0.00, 36000.00, 'paid', 13),
(21, 21, NULL, 13, 4, 1, 8, NULL, NULL, 'Km 18 Sucat Rd, Parañaque', 120000.00, 2500.00, NULL, NULL, NULL, NULL, 'Jianxin JX359 truck tyres, fleet order.', '2025-06-25 10:15:00', 'Tyre Purchase', 'High', 'completed', 0, '2025-06-23 05:31:00', NULL, 'gcash', 120000.00, 60000.00, 60000.00, 'partial_paid', 13),
(22, 22, NULL, 13, 1, 1, 4, NULL, NULL, '800 Aurora Blvd, QC', 64000.00, 1500.00, NULL, NULL, NULL, NULL, '4 Pirelli tyres, car service.', '2025-08-23 09:00:00', 'Tyre Purchase', 'Medium', 'completed', 0, '2025-08-21 02:45:00', NULL, 'gcash', 64000.00, 32000.00, 32000.00, 'partial_paid', 13),
(23, 23, NULL, 13, 3, 1, 2, NULL, NULL, '600 España Blvd, Manila', 24000.00, 700.00, NULL, NULL, NULL, NULL, 'Goodyear Eagle F1 pair for sedan.', '2025-10-03 11:00:00', 'Tyre Purchase', 'Medium', 'completed', 0, '2025-10-01 04:00:00', NULL, 'card', 24000.00, 0.00, 24000.00, 'paid', 13),
(24, 14, NULL, 13, 1, 1, 4, NULL, NULL, '88 Jupiter St, Makati', 64000.00, 1500.00, NULL, NULL, NULL, NULL, 'Purchased 4 Pirelli P Zero tyres.', '2025-11-04 10:00:00', 'Tyre Purchase', 'Medium', 'completed', 0, '2025-11-02 01:30:00', NULL, 'cash', 64000.00, 0.00, 0.00, 'paid', 13),
(25, 15, NULL, 13, 2, 1, 2, NULL, NULL, '53 Taft Ave, Manila', 34000.00, 900.00, NULL, NULL, NULL, NULL, 'Purchased 2 Michelin Pilot Sport 4 tyres and scheduled install.', '2025-11-12 08:00:00', 'Tyre Purchase', 'High', 'in_progress', 0, '2025-11-10 05:15:00', NULL, 'card', 34000.00, 15000.00, 19000.00, 'partial_paid', 13),
(26, 16, NULL, 13, 3, 1, 1, NULL, NULL, '12 Boni Ave, Mandaluyong', 12500.00, 500.00, NULL, NULL, NULL, NULL, 'Order for Goodyear Eagle F1 has been canceled by customer.', '2025-11-14 16:00:00', 'Tyre Purchase', 'Low', 'canceled', 0, '2025-11-13 06:42:00', NULL, 'gcash', 12500.00, 0.00, 0.00, 'canceled', 13),
(27, 17, NULL, 13, 4, 1, 2, NULL, NULL, '55 EDSA, QC', 26000.00, 800.00, NULL, NULL, NULL, NULL, 'Requested 2 Jianxin JX359 truck tyres. No staff assigned yet.', '2025-11-16 16:45:00', 'Tyre Purchase', 'Medium', 'in_progress', 0, '2025-11-06 02:12:00', NULL, 'cash', 26000.00, 0.00, 26000.00, 'pending', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `payment_webhooks`
--

CREATE TABLE `payment_webhooks` (
  `id` int(11) NOT NULL,
  `event_type` varchar(50) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `status` varchar(20) DEFAULT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `payment_webhooks`
--

INSERT INTO `payment_webhooks` (`id`, `event_type`, `payload`, `status`, `timestamp`) VALUES
(1, 'payment_succeeded', '{\"order_id\": 4, \"amount\": \"1500.00\"}', 'completed', '2025-08-15 01:30:00'),
(2, 'payment_partial', '{\"order_id\": 5, \"amount\": \"1000.00\"}', 'partial', '2025-08-17 03:00:00'),
(3, 'payment_succeeded', '{\"order_id\": 6, \"amount\": \"3000.00\"}', 'completed', '2025-08-27 06:05:00'),
(4, 'payment_pending', '{\"order_id\": 7, \"amount\": \"1650.00\"}', 'pending', '2025-09-09 01:20:00'),
(5, 'payment_succeeded', '{\"order_id\": 8, \"amount\": \"2500.00\"}', 'completed', '2025-09-13 04:50:00'),
(6, 'payment_partial', '{\"order_id\": 9, \"amount\": \"3000.00\"}', 'partial', '2025-09-20 05:22:00'),
(7, 'payment_succeeded', '{\"order_id\": 10, \"amount\": \"2700.00\"}', 'completed', '2025-09-28 04:00:00'),
(8, 'payment_succeeded', '{\"order_id\": 11, \"amount\": \"1900.00\"}', 'completed', '2025-10-05 01:15:00'),
(9, 'payment_pending', '{\"order_id\": 12, \"amount\": \"1850.00\"}', 'pending', '2025-10-15 08:45:00'),
(10, 'payment_succeeded', '{\"order_id\": 13, \"amount\": \"3500.00\"}', 'completed', '2025-10-29 04:10:00'),
(11, 'payment_partial', '{\"order_id\": 14, \"amount\": \"10000.00\"}', 'partial', '2025-06-11 02:20:00'),
(12, 'payment_succeeded', '{\"order_id\": 15, \"amount\": \"68000.00\"}', 'completed', '2025-07-14 00:45:00'),
(13, 'payment_succeeded', '{\"order_id\": 16, \"amount\": \"12000.00\"}', 'completed', '2025-05-18 08:00:00'),
(14, 'payment_partial', '{\"order_id\": 17, \"amount\": \"30000.00\"}', 'partial', '2025-08-09 01:25:00'),
(15, 'payment_succeeded', '{\"order_id\": 18, \"amount\": \"33000.00\"}', 'completed', '2025-09-24 06:10:00'),
(16, 'payment_succeeded', '{\"order_id\": 19, \"amount\": \"17000.00\"}', 'completed', '2025-06-07 03:30:00'),
(17, 'payment_succeeded', '{\"order_id\": 20, \"amount\": \"36000.00\"}', 'completed', '2025-07-19 06:50:00'),
(18, 'payment_partial', '{\"order_id\": 21, \"amount\": \"60000.00\"}', 'partial', '2025-06-23 05:35:00'),
(19, 'payment_partial', '{\"order_id\": 22, \"amount\": \"32000.00\"}', 'partial', '2025-08-21 03:00:00'),
(20, 'payment_succeeded', '{\"order_id\": 23, \"amount\": \"24000.00\"}', 'completed', '2025-10-01 04:15:00'),
(21, 'payment_succeeded', '{\"order_id\": 24, \"amount\": \"64000.00\"}', 'completed', '2025-11-04 02:15:00'),
(22, 'payment_partial', '{\"order_id\": 25, \"amount\": \"15000.00\"}', 'partial', '2025-11-12 00:10:00'),
(23, 'payment_canceled', '{\"order_id\": 26, \"amount\": \"12500.00\"}', 'canceled', '2025-11-13 06:50:00'),
(24, 'payment_pending', '{\"order_id\": 27, \"amount\": \"26000.00\"}', 'pending', '2025-11-08 01:10:00');

-- --------------------------------------------------------

--
-- Table structure for table `services`
--

CREATE TABLE `services` (
  `id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `prices` text NOT NULL,
  `description` text NOT NULL,
  `features` varchar(255) DEFAULT NULL,
  `duration` varchar(50) DEFAULT NULL,
  `warranty` varchar(50) DEFAULT NULL,
  `category` varchar(100) NOT NULL,
  `img` varchar(100) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `services`
--

INSERT INTO `services` (`id`, `title`, `prices`, `description`, `features`, `duration`, `warranty`, `category`, `img`) VALUES
(1, 'Oil Change', '{\"passenger\":\"₱1500–2000\",\"pickup_suv\":\"₱2000–2500\",\"light_truck\":\"₱2500–3000\"}', 'Basic oil change service.', 'Quick service|High-quality oil', '30 minutes', '3 months', 'Preventive Maintenance', 'assets/oil_change.jpg'),
(2, 'Brake Repair', '{\"passenger\":\"₱2000–3000\",\"pickup_suv\":\"₱2500–3500\",\"light_truck\":\"₱3000–4000\"}', 'Repair or replace brakes.', 'Pad replacement|Safety check', '2 hours', '6 months', 'Brake Services', 'assets/brake_repair.jpg'),
(3, 'Transmission Repair', '{\"passenger\":\"₱30000–50000\",\"pickup_suv\":\"₱40000–60000\",\"light_truck\":\"₱50000–70000\"}', 'Transmission diagnostics and repair.', 'Fluid change|Clutch adjustment', '5 hours', '12 months', 'Transmission', 'assets/transmission.jpg'),
(4, 'AC System Recharge', '{\"passenger\":\"₱2000–3000\",\"pickup_suv\":\"₱2500–3500\",\"light_truck\":\"₱3000–4000\"}', 'Recharge and clean AC for optimal cooling.', 'Freon refill|Leak check', '1 hour', '3 months', 'AC Services', 'assets/ac.jpg'),
(5, 'Brake System Overhaul', '{\"passenger\":\"₱5000–7000\",\"pickup_suv\":\"₱6000–8000\",\"light_truck\":\"₱7000–9000\"}', 'Complete brake inspection and replacement.', 'Pad replacement|Fluid flush|Rotor resurfacing', '3 hours', '6 months', 'Brake Services', NULL),
(6, 'Suspension Upgrade', '{\"passenger\":\"₱8000–10000\",\"pickup_suv\":\"₱9000–11000\",\"light_truck\":\"₱10000–12000\"}', 'Improve ride quality with new suspension.', 'Shock absorbers|Struts|Alignment', '2 hours', '6 months', 'Suspension', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `tyres`
--

CREATE TABLE `tyres` (
  `id` int(11) NOT NULL,
  `brand` varchar(50) NOT NULL,
  `title` varchar(100) NOT NULL,
  `size` varchar(50) NOT NULL,
  `pattern` varchar(50) DEFAULT NULL,
  `load_speed` varchar(50) DEFAULT NULL,
  `prices` text NOT NULL,
  `description` text NOT NULL,
  `features` varchar(255) DEFAULT NULL,
  `warranty` varchar(50) DEFAULT NULL,
  `stock` int(11) NOT NULL DEFAULT 0,
  `category` varchar(100) NOT NULL DEFAULT 'Premium Tyre Collection',
  `img` varchar(100) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `tyres`
--

INSERT INTO `tyres` (`id`, `brand`, `title`, `size`, `pattern`, `load_speed`, `prices`, `description`, `features`, `warranty`, `stock`, `category`, `img`) VALUES
(1, 'Pirelli', 'P Zero', '225/40R18', 'Asymmetric', '92Y', '{\"passenger\":\"₱15000–18000\",\"pickup_suv\":\"₱18000–21000\",\"light_truck\":\"₱20000–23000\"}', 'High-performance tire for sports cars.', 'Wet & dry grip|Low noise', '5 years', 20, 'Premium Tyre Collection', 'assets/pirelli_pzero.jpg'),
(2, 'Michelin', 'Pilot Sport 4', '225/45R17', 'Asymmetric', '91Y', '{\"passenger\":\"₱14000–17000\",\"pickup_suv\":\"₱16000–19000\",\"light_truck\":\"₱18000–21000\"}', 'High-performance summer tyre.', 'Excellent grip|Long-lasting', '5 years', 20, 'Premium Tyre Collection', 'assets/michelin_pilot.jpg'),
(3, 'Goodyear', 'Eagle F1', '235/40R18', 'Directional', '95W', '{\"passenger\":\"₱12000–15000\",\"pickup_suv\":\"₱14000–17000\",\"light_truck\":\"₱16000–19000\"}', 'All-season performance tyre.', 'Wet traction|Quiet ride', '4 years', 20, 'Premium Tyre Collection', 'assets/goodyear_eagle.jpg'),
(4, 'Jianxin', 'JX359', '1200R20', 'Radial', '156/153K', '{\"passenger\":\"₱12000–15000\",\"pickup_suv\":\"₱15000–18000\",\"light_truck\":\"₱18000–21000\"}', 'Truck tire suitable for heavy load conditions.', 'High load capacity|Durable', '3 years', 15, 'Premium Tyre Collection', 'assets/jianxin_jx359.jpg');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'customer',
  `provider` varchar(50) DEFAULT 'local',
  `social_id` varchar(255) DEFAULT NULL,
  `preferences` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `fullname`, `username`, `email`, `password`, `role`, `provider`, `social_id`, `preferences`, `created_at`, `updated_at`) VALUES
(13, 'Staff Demo', 'staffd', 'staffDemo@gmail.com', '$2y$10$WqDMAvCrvCa/YaYy7RJbUugocAwupyQ3ued3mUf0/1yZzVyqttR22', 'staff', 'local', NULL, NULL, '2025-11-13 08:11:45', '2025-11-13 08:11:45'),
(14, 'John Doe', 'johndoe', 'john.doe@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-08-13 01:00:00', '2025-08-13 01:00:00'),
(15, 'Jane Smith', 'janesmith', 'jane.smith@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-08-15 03:58:00', '2025-08-15 03:58:00'),
(16, 'Mike Johnson', 'mikej', 'mikej@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-08-26 00:20:00', '2025-08-26 00:20:00'),
(17, 'Emily Brown', 'emilyb', 'emilyb@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-09-05 09:10:00', '2025-09-05 09:10:00'),
(18, 'Chris Lee', 'chrisl', 'chrisl@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-09-08 00:42:00', '2025-09-08 00:42:00'),
(19, 'Anna Kim', 'annak', 'annak@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-09-16 02:00:00', '2025-09-16 02:00:00'),
(20, 'David Wu', 'davidw', 'davidw@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-09-25 03:33:00', '2025-09-25 03:33:00'),
(21, 'Sophia Lim', 'sophial', 'sophial@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-10-02 06:21:00', '2025-10-02 06:21:00'),
(22, 'Brian Tan', 'briant', 'briant@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-10-13 07:55:00', '2025-10-13 07:55:00'),
(23, 'Rachel Ong', 'rachelo', 'rachelo@example.com', '$2y$10$abcdefghijklmnopqrstuv', 'customer', 'local', NULL, NULL, '2025-10-27 00:10:00', '2025-10-27 00:10:00'),
(24, 'Manager Demo', 'MD2', 'managerDemo@gmail.com', '$2y$10$W3e4jk3nkSfy8UT9HmVsSuqAj3K5JUzUcS.KNgUdZ4X2IMYPMJnKe', 'manager', 'local', NULL, NULL, '2025-11-13 12:24:19', '2025-11-13 12:24:19'),
(25, 'Admin Demo', 'AAD', 'adminDemo@gmail.com', '$2y$10$dGVmQtEMSph5/T1P.vTt2.ONFGgvt4.3iYcc7lvPtIWUa3b9/okJa', 'admin', 'local', NULL, NULL, '2025-11-13 21:31:36', '2025-11-13 21:31:36');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_trail`
--
ALTER TABLE `audit_trail`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `blocked_dates`
--
ALTER TABLE `blocked_dates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `blocked_date` (`blocked_date`);

--
-- Indexes for table `cars`
--
ALTER TABLE `cars`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `plate_number` (`plate_number`);

--
-- Indexes for table `contact_messages`
--
ALTER TABLE `contact_messages`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_staff_id` (`staff_id`);

--
-- Indexes for table `payment_webhooks`
--
ALTER TABLE `payment_webhooks`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `tyres`
--
ALTER TABLE `tyres`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_trail`
--
ALTER TABLE `audit_trail`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `blocked_dates`
--
ALTER TABLE `blocked_dates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `cars`
--
ALTER TABLE `cars`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `contact_messages`
--
ALTER TABLE `contact_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `payment_webhooks`
--
ALTER TABLE `payment_webhooks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `services`
--
ALTER TABLE `services`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `tyres`
--
ALTER TABLE `tyres`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
