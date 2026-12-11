-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 10, 2026 at 05:25 AM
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
-- Database: `solahtech`
--

-- --------------------------------------------------------

--
-- Table structure for table `customer_order`
--

CREATE TABLE `customer_order` (
  `order_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `customer_phone` varchar(20) DEFAULT NULL,
  `order_date` date NOT NULL,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid',
  `order_status` enum('Pending','Processing','Packed','Shipped','Delivered','Cancelled') NOT NULL DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customer_order`
--

INSERT INTO `customer_order` (`order_id`, `staff_id`, `customer_name`, `customer_phone`, `order_date`, `total_amount`, `payment_status`, `order_status`) VALUES
(1, 2, 'Hannah Lee', '012-1112222', '2026-10-14', 2199.00, 'Paid', 'Processing'),
(2, 2, 'Nadia Rahman', '013-3334444', '2026-10-13', 138.00, 'Paid', 'Packed'),
(3, 2, 'Ivy Choo', '014-5556666', '2026-10-12', 1349.00, 'Unpaid', 'Pending');

-- --------------------------------------------------------

--
-- Table structure for table `inventory`
--

CREATE TABLE `inventory` (
  `stock_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `available_quantity` int(11) NOT NULL DEFAULT 0,
  `reserved_quantity` int(11) NOT NULL DEFAULT 0,
  `reorder_level` int(11) NOT NULL DEFAULT 5,
  `storage_location` varchar(50) DEFAULT NULL,
  `last_updated` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `inventory`
--

INSERT INTO `inventory` (`stock_id`, `product_id`, `available_quantity`, `reserved_quantity`, `reorder_level`, `storage_location`, `last_updated`) VALUES
(1, 1, 6, 0, 3, 'KL-A1-01', '2026-10-21 22:58:23'),
(2, 2, 14, 1, 5, 'KL-B2-02', '2026-10-21 22:58:23'),
(3, 3, 9, 2, 4, 'KL-A3-03', '2026-10-21 22:58:23'),
(4, 4, 3, 0, 6, 'KL-B4-04', '2026-10-21 22:58:23'),
(5, 5, 48, 0, 15, 'KL-A1-05', '2026-10-21 22:58:23'),
(6, 6, 7, 1, 4, 'KL-B2-06', '2026-10-21 22:58:23'),
(7, 7, 0, 0, 6, 'KL-A3-07', '2026-10-21 22:58:23'),
(8, 8, 3, 0, 3, 'KL-B4-08', '2026-12-10 10:47:17'),
(9, 9, 15, 0, 5, NULL, '2026-12-10 10:56:40'),
(10, 10, 2, 0, 5, NULL, '2026-12-10 10:58:37'),
(11, 11, 1, 0, 10, NULL, '2026-12-10 11:02:55');

-- --------------------------------------------------------

--
-- Table structure for table `login_lock`
--

CREATE TABLE `login_lock` (
  `user_id` int(11) NOT NULL,
  `failed_attempts` int(11) NOT NULL DEFAULT 0,
  `locked_until` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `order_detail`
--

CREATE TABLE `order_detail` (
  `order_detail_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_detail`
--

INSERT INTO `order_detail` (`order_detail_id`, `order_id`, `product_id`, `quantity`, `unit_price`, `subtotal`) VALUES
(1, 1, 2, 1, 2199.00, 2199.00),
(2, 2, 5, 2, 69.00, 138.00),
(3, 3, 8, 1, 1349.00, 1349.00);

-- --------------------------------------------------------

--
-- Table structure for table `order_password_reset`
--

CREATE TABLE `order_password_reset` (
  `user_id` int(11) NOT NULL,
  `must_change` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `product`
--

CREATE TABLE `product` (
  `product_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `supplier_id` int(11) DEFAULT NULL,
  `product_name` varchar(150) NOT NULL,
  `sku` varchar(30) NOT NULL,
  `category` varchar(60) NOT NULL,
  `brand` varchar(60) DEFAULT NULL,
  `specification` varchar(255) DEFAULT NULL,
  `selling_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `product_status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product`
--

INSERT INTO `product` (`product_id`, `admin_id`, `supplier_id`, `product_name`, `sku`, `category`, `brand`, `specification`, `selling_price`, `product_status`, `description`) VALUES
(1, 1, NULL, 'Custom Office PC i5 / 16GB', 'PC-1001', 'Komputer (Office/Custom)', 'SolahTech', 'Intel i5, 16GB, 512GB SSD', 2399.00, 'Active', NULL),
(2, 1, NULL, 'Lenovo IdeaPad Slim 3 15\"', 'LT-1002', 'Laptop', 'Lenovo', 'Ryzen 5, 8GB, 512GB', 2199.00, 'Active', NULL),
(3, 1, NULL, 'Epson EcoTank L3250', 'IP-1003', 'Ink Printer', 'Epson', 'A4 All-in-One, Wi-Fi', 749.00, 'Active', NULL),
(4, 1, NULL, 'HP 79A Black Toner', 'TN-1004', 'Toner', 'HP', 'CF279A', 239.00, 'Active', NULL),
(5, 1, NULL, 'Logitech G102 Mouse', 'MS-1005', 'Mouse (Wired/Wireless)', 'Logitech', 'Wired, 8000 DPI', 69.00, 'Active', NULL),
(6, 1, NULL, 'AMD Ryzen 5 7600', 'CP-1007', 'Processor (CPU)', 'AMD', '6-core, AM5', 789.00, 'Active', NULL),
(7, 1, NULL, 'Samsung 980 NVMe 1TB', 'SD-1009', 'SSD/HDD/NVMe', 'Samsung', 'PCIe 3.0, 1TB', 369.00, 'Active', NULL),
(8, 1, 1, 'RTX 4060 8GB Dual', 'GP-1010', 'Graphics Card (GPU)', 'ASUS', '8GB GDDR6', 1349.00, 'Active', ''),
(9, 1, 1, 'Logitech MX Master 3S', 'MS-2001', 'Mouse(Wireless)', 'Logitech', 'Wireless, 8000 DPI, Bluetooth', 429.00, 'Active', 'High-precision wireless mouse for professionals.'),
(10, 1, 2, 'Samsung Odyssey G3 Monitor', 'MN-2002', 'Monitor', 'Samsung', '24 Inch, 144Hz, IPS', 699.00, 'Active', 'Gaming monitor with high refresh rate'),
(11, 1, 3, 'TP-Link Archer AX10 Router', 'RT-2003', 'Networking', 'TP-Link', 'Wi-Fi 6, Dual Band', 249.00, 'Inactive', 'Budget Wi-Fi 6 router');

-- --------------------------------------------------------

--
-- Table structure for table `purchase`
--

CREATE TABLE `purchase` (
  `purchase_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `purchase_date` date NOT NULL,
  `delivery_date` date DEFAULT NULL,
  `total_cost` decimal(12,2) NOT NULL DEFAULT 0.00,
  `purchase_status` enum('Pending','Processing','Shipped','Delivered','Cancelled') NOT NULL DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchase`
--

INSERT INTO `purchase` (`purchase_id`, `admin_id`, `supplier_id`, `purchase_date`, `delivery_date`, `total_cost`, `purchase_status`) VALUES
(1, 1, 3, '2026-10-09', NULL, 7380.00, 'Processing'),
(2, 1, 2, '2026-10-02', NULL, 2850.00, 'Delivered');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_detail`
--

CREATE TABLE `purchase_detail` (
  `purchase_detail_id` int(11) NOT NULL,
  `purchase_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_cost` decimal(10,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchase_detail`
--

INSERT INTO `purchase_detail` (`purchase_detail_id`, `purchase_id`, `product_id`, `quantity`, `unit_cost`, `subtotal`) VALUES
(1, 1, 7, 20, 369.00, 7380.00),
(2, 2, 4, 15, 190.00, 2850.00);

-- --------------------------------------------------------

--
-- Table structure for table `stock_adjustment`
--

CREATE TABLE `stock_adjustment` (
  `adjustment_id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `adjustment_type` enum('Increase','Decrease','Correction') NOT NULL,
  `quantity_changed` int(11) NOT NULL,
  `adjustment_reason` varchar(255) DEFAULT NULL,
  `adjustment_date` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `supplier`
--

CREATE TABLE `supplier` (
  `supplier_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `supplier_name` varchar(100) NOT NULL,
  `contact_person` varchar(100) DEFAULT NULL,
  `supplier_phone` varchar(20) DEFAULT NULL,
  `supplier_email` varchar(100) DEFAULT NULL,
  `supplier_address` varchar(255) DEFAULT NULL,
  `supplier_status` enum('Active','Inactive') NOT NULL DEFAULT 'Active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `supplier`
--

INSERT INTO `supplier` (`supplier_id`, `admin_id`, `supplier_name`, `contact_person`, `supplier_phone`, `supplier_email`, `supplier_address`, `supplier_status`) VALUES
(1, 1, 'Nexa Distribution Sdn Bhd', 'Aiman Hakim', '+60 12 480 9921', 'sales@nexadist.my', 'Shah Alam, Selangor', 'Active'),
(2, 1, 'Synergy Peripherals', 'Daniel Lim', '+60 17 883 2610', 'orders@synergy.my', 'Petaling Jaya, Selangor', 'Active'),
(3, 1, 'Core Hardware Supply', 'Farah Zain', '+60 19 625 7719', 'hello@corehw.my', 'Georgetown, Penang', 'Active'),
(4, 1, 'Pixel Accessories', 'Melissa Tan', '+60 16 392 4108', 'accounts@pixelacc.my', 'Johor Bahru, Johor', 'Inactive');

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

CREATE TABLE `user` (
  user_id       INT AUTO_INCREMENT PRIMARY KEY,
  user_name     VARCHAR(50)  NOT NULL UNIQUE,
  user_password VARCHAR(255) NOT NULL,            -- password_hash() output
  user_email    VARCHAR(100) NOT NULL UNIQUE,
  user_phone    VARCHAR(20),
  user_role     ENUM('admin','staff') NOT NULL
) ENGINE=InnoDB;

-- USER (admin) registers SUPPLIER
CREATE TABLE supplier (
  supplier_id      INT AUTO_INCREMENT PRIMARY KEY,
  admin_id         INT NOT NULL,
  supplier_name    VARCHAR(100) NOT NULL,
  contact_person   VARCHAR(100),
  supplier_phone   VARCHAR(20),
  supplier_email   VARCHAR(100),
  supplier_address VARCHAR(255),
  supplier_status  ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  outstanding_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  CONSTRAINT fk_supplier_admin FOREIGN KEY (admin_id) REFERENCES `user`(user_id)
) ENGINE=InnoDB;

-- USER (admin) manages PRODUCT
-- NOTE: product_name and sku are not in the ERD but the UI needs them.
CREATE TABLE product (
  product_id     INT AUTO_INCREMENT PRIMARY KEY,
  admin_id       INT NOT NULL,
  product_name   VARCHAR(150) NOT NULL,
  sku            VARCHAR(30)  NOT NULL UNIQUE,
  category       VARCHAR(60)  NOT NULL,
  brand          VARCHAR(60),
  specification  VARCHAR(255),
  selling_price  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  product_status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  CONSTRAINT fk_product_admin FOREIGN KEY (admin_id) REFERENCES `user`(user_id)
) ENGINE=InnoDB;

-- PRODUCT has INVENTORY (1:1)
CREATE TABLE inventory (
  stock_id           INT AUTO_INCREMENT PRIMARY KEY,
  product_id         INT NOT NULL UNIQUE,
  available_quantity INT NOT NULL DEFAULT 0,
  reserved_quantity  INT NOT NULL DEFAULT 0,
  reorder_level      INT NOT NULL DEFAULT 5,
  storage_location   VARCHAR(50),
  last_updated       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_inventory_product FOREIGN KEY (product_id) REFERENCES product(product_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- INVENTORY has STOCK_ADJUSTMENT; USER performs it
CREATE TABLE stock_adjustment (
  adjustment_id     INT AUTO_INCREMENT PRIMARY KEY,
  stock_id          INT NOT NULL,
  staff_id          INT NOT NULL,
  adjustment_type   ENUM('Increase','Decrease','Correction') NOT NULL,
  quantity_changed  INT NOT NULL,
  adjustment_reason VARCHAR(255),
  adjustment_date   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_adj_stock FOREIGN KEY (stock_id) REFERENCES inventory(stock_id) ON DELETE CASCADE,
  CONSTRAINT fk_adj_staff FOREIGN KEY (staff_id) REFERENCES `user`(user_id)
) ENGINE=InnoDB;

-- USER (admin) creates PURCHASE; SUPPLIER supplies PURCHASE
CREATE TABLE purchase (
  purchase_id     INT AUTO_INCREMENT PRIMARY KEY,
  admin_id        INT NOT NULL,
  supplier_id     INT NOT NULL,
  purchase_date   DATE NOT NULL,
  delivery_date   DATE NULL,
  total_cost      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  payment_status  ENUM('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid',
  purchase_status ENUM('Pending','Processing','Shipped','Delivered','Cancelled') NOT NULL DEFAULT 'Pending',
  CONSTRAINT fk_purchase_admin    FOREIGN KEY (admin_id)    REFERENCES `user`(user_id),
  CONSTRAINT fk_purchase_supplier FOREIGN KEY (supplier_id) REFERENCES supplier(supplier_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE purchase_detail (
  purchase_detail_id INT AUTO_INCREMENT PRIMARY KEY,
  purchase_id INT NOT NULL,
  product_id  INT NOT NULL,
  quantity    INT NOT NULL,
  unit_cost   DECIMAL(10,2) NOT NULL,
  subtotal    DECIMAL(12,2) NOT NULL,
  CONSTRAINT fk_pd_purchase FOREIGN KEY (purchase_id) REFERENCES purchase(purchase_id) ON DELETE CASCADE,
  CONSTRAINT fk_pd_product  FOREIGN KEY (product_id)  REFERENCES product(product_id)
) ENGINE=InnoDB;

-- USER (staff) creates CUSTOMER_ORDER
CREATE TABLE customer_order (
  order_id       INT AUTO_INCREMENT PRIMARY KEY,
  staff_id       INT NOT NULL,
  customer_name  VARCHAR(100) NOT NULL,
  customer_phone VARCHAR(20),
  order_date     DATE NOT NULL,
  total_amount   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  payment_status ENUM('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid',
  order_status   ENUM('Pending','Processing','Packed','Shipped','Delivered','Cancelled') NOT NULL DEFAULT 'Pending',
  CONSTRAINT fk_order_staff FOREIGN KEY (staff_id) REFERENCES `user`(user_id)
) ENGINE=InnoDB;

CREATE TABLE order_detail (
  order_detail_id INT AUTO_INCREMENT PRIMARY KEY,
  order_id   INT NOT NULL,
  product_id INT NOT NULL,
  quantity   INT NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  subtotal   DECIMAL(12,2) NOT NULL,
  CONSTRAINT fk_od_order   FOREIGN KEY (order_id)   REFERENCES customer_order(order_id) ON DELETE CASCADE,
  CONSTRAINT fk_od_product FOREIGN KEY (product_id) REFERENCES product(product_id)
) ENGINE=InnoDB;

-- ---------------- Sample data ----------------
-- Logins: admin / admin123  and  staff / staff123 (stored hashed)
INSERT INTO `user` (user_name,user_password,user_email,user_phone,user_role) VALUES
('admin','$2y$10$RnAhG0RZvJfXUzp1UxIbleekbli.bJ42Hv1TYDGSIlwJfgKaEnmA2','admin@solahtech.my','012-3456789','admin'),
('staff','$2y$10$qICs8zMevdnDZtU6goqN/uigoI.HbivdqIwdxmK8W7vuNybX9yqVu','staff@solahtech.my','013-9876543','staff');

INSERT INTO supplier (admin_id,supplier_name,contact_person,supplier_phone,supplier_email,supplier_address,supplier_status) VALUES
(1,'Nexa Distribution Sdn Bhd','Aiman Hakim','+60 12 480 9921','sales@nexadist.my','Shah Alam, Selangor','Active'),
(1,'Synergy Peripherals','Daniel Lim','+60 17 883 2610','orders@synergy.my','Petaling Jaya, Selangor','Active'),
(1,'Core Hardware Supply','Farah Zain','+60 19 625 7719','hello@corehw.my','Georgetown, Penang','Active'),
(1,'Pixel Accessories','Melissa Tan','+60 16 392 4108','accounts@pixelacc.my','Johor Bahru, Johor','Inactive');

INSERT INTO product (admin_id,product_name,sku,category,brand,specification,selling_price) VALUES
(1,'Custom Office PC i5 / 16GB','PC-1001','Komputer (Office/Custom)','SolahTech','Intel i5, 16GB, 512GB SSD',2399),
(1,'Lenovo IdeaPad Slim 3 15"','LT-1002','Laptop','Lenovo','Ryzen 5, 8GB, 512GB',2199),
(1,'Epson EcoTank L3250','IP-1003','Ink Printer','Epson','A4 All-in-One, Wi-Fi',749),
(1,'HP 79A Black Toner','TN-1004','Toner','HP','CF279A',239),
(1,'Logitech G102 Mouse','MS-1005','Mouse (Wired/Wireless)','Logitech','Wired, 8000 DPI',69),
(1,'AMD Ryzen 5 7600','CP-1007','Processor (CPU)','AMD','6-core, AM5',789),
(1,'Samsung 980 NVMe 1TB','SD-1009','SSD/HDD/NVMe','Samsung','PCIe 3.0, 1TB',369),
(1,'RTX 4060 8GB Dual','GP-1010','Graphics Card (GPU)','ASUS','8GB GDDR6',1349);

INSERT INTO inventory (product_id,available_quantity,reserved_quantity,reorder_level,storage_location) VALUES
(1,6,0,3,'KL-A1-01'),(2,14,1,5,'KL-B2-02'),(3,9,2,4,'KL-A3-03'),(4,3,0,6,'KL-B4-04'),
(5,48,0,15,'KL-A1-05'),(6,7,1,4,'KL-B2-06'),(7,0,0,6,'KL-A3-07'),(8,4,0,3,'KL-B4-08');

INSERT INTO customer_order (staff_id,customer_name,customer_phone,order_date,total_amount,payment_status,order_status) VALUES
(2,'Hannah Lee','012-1112222','2026-10-14',2199,'Paid','Processing'),
(2,'Nadia Rahman','013-3334444','2026-10-13',138,'Paid','Packed'),
(2,'Ivy Choo','014-5556666','2026-10-12',1349,'Unpaid','Pending');
INSERT INTO order_detail (order_id,product_id,quantity,unit_price,subtotal) VALUES
(1,2,1,2199,2199),(2,5,2,69,138),(3,8,1,1349,1349);

INSERT INTO purchase (admin_id,supplier_id,purchase_date,total_cost,payment_status,purchase_status) VALUES
(1,3,'2026-10-09',7380,'Unpaid','Processing'),(1,2,'2026-10-02',2850,'Paid','Delivered');
INSERT INTO purchase_detail (purchase_id,product_id,quantity,unit_cost,subtotal) VALUES
(1,7,20,369,7380),(2,4,15,190,2850);

UPDATE supplier s
SET s.outstanding_balance = (
    SELECT COALESCE(SUM(p.total_cost), 0.00)
    FROM purchase p
    WHERE p.supplier_id = s.supplier_id
      AND p.payment_status = 'Unpaid'
      AND p.purchase_status <> 'Cancelled'
);
  `user_id` int(11) NOT NULL,
  `user_name` varchar(50) NOT NULL,
  `user_password` varchar(255) NOT NULL,
  `user_email` varchar(100) NOT NULL,
  `user_phone` varchar(20) DEFAULT NULL,
  `user_role` enum('admin','staff') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`user_id`, `user_name`, `user_password`, `user_email`, `user_phone`, `user_role`) VALUES
(1, 'admin', '$2y$10$RnAhG0RZvJfXUzp1UxIbleekbli.bJ42Hv1TYDGSIlwJfgKaEnmA2', 'admin@solahtech.my', '012-3456789', 'admin'),
(2, 'staff', '$2y$10$qICs8zMevdnDZtU6goqN/uigoI.HbivdqIwdxmK8W7vuNybX9yqVu', 'staff@solahtech.my', '013-9876543', 'staff');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `customer_order`
--
ALTER TABLE `customer_order`
  ADD PRIMARY KEY (`order_id`),
  ADD KEY `fk_order_staff` (`staff_id`);

--
-- Indexes for table `inventory`
--
ALTER TABLE `inventory`
  ADD PRIMARY KEY (`stock_id`),
  ADD UNIQUE KEY `product_id` (`product_id`);

--
-- Indexes for table `login_lock`
--
ALTER TABLE `login_lock`
  ADD PRIMARY KEY (`user_id`);

--
-- Indexes for table `order_detail`
--
ALTER TABLE `order_detail`
  ADD PRIMARY KEY (`order_detail_id`),
  ADD KEY `fk_od_order` (`order_id`),
  ADD KEY `fk_od_product` (`product_id`);

--
-- Indexes for table `order_password_reset`
--
ALTER TABLE `order_password_reset`
  ADD PRIMARY KEY (`user_id`);

--
-- Indexes for table `product`
--
ALTER TABLE `product`
  ADD PRIMARY KEY (`product_id`),
  ADD UNIQUE KEY `sku` (`sku`),
  ADD KEY `fk_product_admin` (`admin_id`),
  ADD KEY `fk_product_supplier` (`supplier_id`);

--
-- Indexes for table `purchase`
--
ALTER TABLE `purchase`
  ADD PRIMARY KEY (`purchase_id`),
  ADD KEY `fk_purchase_admin` (`admin_id`),
  ADD KEY `fk_purchase_supplier` (`supplier_id`);

--
-- Indexes for table `purchase_detail`
--
ALTER TABLE `purchase_detail`
  ADD PRIMARY KEY (`purchase_detail_id`),
  ADD KEY `fk_pd_purchase` (`purchase_id`),
  ADD KEY `fk_pd_product` (`product_id`);

--
-- Indexes for table `stock_adjustment`
--
ALTER TABLE `stock_adjustment`
  ADD PRIMARY KEY (`adjustment_id`),
  ADD KEY `fk_adj_stock` (`stock_id`),
  ADD KEY `fk_adj_staff` (`staff_id`);

--
-- Indexes for table `supplier`
--
ALTER TABLE `supplier`
  ADD PRIMARY KEY (`supplier_id`),
  ADD KEY `fk_supplier_admin` (`admin_id`);

--
-- Indexes for table `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `user_name` (`user_name`),
  ADD UNIQUE KEY `user_email` (`user_email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `customer_order`
--
ALTER TABLE `customer_order`
  MODIFY `order_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `inventory`
--
ALTER TABLE `inventory`
  MODIFY `stock_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `order_detail`
--
ALTER TABLE `order_detail`
  MODIFY `order_detail_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `product`
--
ALTER TABLE `product`
  MODIFY `product_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `purchase`
--
ALTER TABLE `purchase`
  MODIFY `purchase_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `purchase_detail`
--
ALTER TABLE `purchase_detail`
  MODIFY `purchase_detail_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `stock_adjustment`
--
ALTER TABLE `stock_adjustment`
  MODIFY `adjustment_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `supplier`
--
ALTER TABLE `supplier`
  MODIFY `supplier_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `user`
--
ALTER TABLE `user`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `customer_order`
--
ALTER TABLE `customer_order`
  ADD CONSTRAINT `fk_order_staff` FOREIGN KEY (`staff_id`) REFERENCES `user` (`user_id`);

--
-- Constraints for table `inventory`
--
ALTER TABLE `inventory`
  ADD CONSTRAINT `fk_inventory_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`product_id`) ON DELETE CASCADE;

--
-- Constraints for table `login_lock`
--
ALTER TABLE `login_lock`
  ADD CONSTRAINT `fk_login_lock_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `order_detail`
--
ALTER TABLE `order_detail`
  ADD CONSTRAINT `fk_od_order` FOREIGN KEY (`order_id`) REFERENCES `customer_order` (`order_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_od_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`product_id`);

--
-- Constraints for table `product`
--
ALTER TABLE `product`
  ADD CONSTRAINT `fk_product_admin` FOREIGN KEY (`admin_id`) REFERENCES `user` (`user_id`),
  ADD CONSTRAINT `fk_product_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `supplier` (`supplier_id`);

--
-- Constraints for table `purchase`
--
ALTER TABLE `purchase`
  ADD CONSTRAINT `fk_purchase_admin` FOREIGN KEY (`admin_id`) REFERENCES `user` (`user_id`),
  ADD CONSTRAINT `fk_purchase_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `supplier` (`supplier_id`);

--
-- Constraints for table `purchase_detail`
--
ALTER TABLE `purchase_detail`
  ADD CONSTRAINT `fk_pd_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`product_id`),
  ADD CONSTRAINT `fk_pd_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchase` (`purchase_id`) ON DELETE CASCADE;

--
-- Constraints for table `stock_adjustment`
--
ALTER TABLE `stock_adjustment`
  ADD CONSTRAINT `fk_adj_staff` FOREIGN KEY (`staff_id`) REFERENCES `user` (`user_id`),
  ADD CONSTRAINT `fk_adj_stock` FOREIGN KEY (`stock_id`) REFERENCES `inventory` (`stock_id`) ON DELETE CASCADE;

--
-- Constraints for table `supplier`
--
ALTER TABLE `supplier`
  ADD CONSTRAINT `fk_supplier_admin` FOREIGN KEY (`admin_id`) REFERENCES `user` (`user_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
