-- SolahTech Inventory System - generated from ERD (MySQL / MariaDB, XAMPP)
CREATE DATABASE IF NOT EXISTS solahtech CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE solahtech;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS stock_adjustment, purchase_detail, order_detail, purchase, customer_order, inventory, product, supplier, `user`;
SET FOREIGN_KEY_CHECKS = 1;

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
