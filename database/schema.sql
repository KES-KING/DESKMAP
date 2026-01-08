CREATE DATABASE IF NOT EXISTS deskManageDB;
USE deskManageDB;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'viewer') NOT NULL DEFAULT 'viewer',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(60) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO app_settings (setting_key, setting_value) VALUES
('grid_cols', '30'),
('grid_rows', '30')
ON DUPLICATE KEY UPDATE setting_value = setting_value;

CREATE TABLE IF NOT EXISTS desks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    grid_x INT NOT NULL,
    grid_y INT NOT NULL,
    width INT DEFAULT 1,
    height INT DEFAULT 1,
    group_id INT NULL
);

CREATE TABLE IF NOT EXISTS employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    title VARCHAR(120) NOT NULL
);

CREATE TABLE IF NOT EXISTS computers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    inventory_number VARCHAR(50) NOT NULL,
    brand VARCHAR(50) NOT NULL,
    model VARCHAR(50) NOT NULL,
    cpu VARCHAR(100) NOT NULL,
    ram VARCHAR(50) NOT NULL,
    disk VARCHAR(50) NOT NULL,
    os VARCHAR(50) NOT NULL,
    serial_number VARCHAR(80) NULL
);

CREATE TABLE IF NOT EXISTS desk_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    color_hex CHAR(7) NOT NULL
);

CREATE TABLE IF NOT EXISTS desk_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    desk_id INT NOT NULL,
    employee_id INT NULL,
    computer_id INT NULL,
    assigned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    status ENUM('active', 'vacant') DEFAULT 'active',
    FOREIGN KEY (desk_id) REFERENCES desks(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id),
    FOREIGN KEY (computer_id) REFERENCES computers(id)
);

-- Default accounts (local demo):
-- itadmin / itadmin123 (admin)
-- yonetici / yonetici123 (viewer)
INSERT INTO users (username, password_hash, role) VALUES
('itadmin', '$2y$10$SNMicsqttsApNBcxnpcTU.VpgZw9h368AmekWUwCu876pYLWD4lVi', 'admin'),
('yonetici', '$2y$10$QnqNCSZBO.ygCQtHAe3ycOAE9u8ltBLK9fW17mONzJEWFOFDYM7JS', 'viewer');

INSERT INTO desk_groups (name, color_hex) VALUES
('Ag Operasyon', '#f5c16c'),
('Destek Masasi', '#a3d9a5'),
('Yonetim', '#f5a4a4'),
('Proje Takimi', '#9fc5f8');

ALTER TABLE desks
    ADD CONSTRAINT fk_desks_group
        FOREIGN KEY (group_id) REFERENCES desk_groups(id);

INSERT INTO desks (name, grid_x, grid_y, width, height, group_id) VALUES
('A-01', 1, 1, 1, 1, 1),
('A-02', 2, 1, 1, 1, 1),
('B-01', 1, 2, 1, 1, 2),
('B-02', 2, 2, 1, 1, 2),
('C-01', 3, 1, 1, 1, 3);

INSERT INTO employees (full_name, title) VALUES
('Ayse Demir', 'Kidemli Sistem Uzmani'),
('Mehmet Yilmaz', 'Ag Muhendisi'),
('Selin Arslan', 'Destek Uzmani'),
('Burak Aydin', 'IT Muduru');

INSERT INTO computers (inventory_number, brand, model, cpu, ram, disk, os, serial_number) VALUES
('INV-1001', 'Dell', 'Precision 3650', 'Intel i7-12700', '32 GB', '1 TB SSD', 'Windows 11 Pro', 'SN-11-1001'),
('INV-1002', 'Lenovo', 'ThinkStation P360', 'Intel i5-12500', '16 GB', '512 GB SSD', 'Windows 10 Pro', 'SN-11-1002'),
('INV-1003', 'HP', 'Z2 Mini', 'Intel i7-11700', '32 GB', '1 TB SSD', 'Ubuntu 22.04', 'SN-11-1003');

INSERT INTO desk_assignments (desk_id, employee_id, computer_id, status) VALUES
(1, NULL, 1, 'active'),
(1, 1, NULL, 'active'),
(1, 4, NULL, 'active'),
(2, NULL, 2, 'active'),
(2, 2, NULL, 'active'),
(3, NULL, 3, 'active'),
(3, 3, NULL, 'active'),
(4, NULL, NULL, 'vacant'),
(5, NULL, NULL, 'vacant');
-- EXISTING DATABASE UPGRADE GUIDE (run manually, preserves data)
-- 1) ALTER TABLE desks ADD COLUMN group_id INT NULL AFTER height;
-- 2) CREATE TABLE desk_groups (
--        id INT AUTO_INCREMENT PRIMARY KEY,
--        name VARCHAR(80) NOT NULL,
--        color_hex CHAR(7) NOT NULL
--    );
-- 3) INSERT INTO desk_groups (name, color_hex) VALUES
--        ('Ag Operasyon', '#f5c16c'),
--        ('Destek Masasi', '#a3d9a5'),
--        ('Yonetim', '#f5a4a4'),
--        ('Proje Takimi', '#9fc5f8');
-- 4) ALTER TABLE desks
--        ADD CONSTRAINT fk_desks_group
--            FOREIGN KEY (group_id) REFERENCES desk_groups(id);
-- 5) UPDATE desks SET group_id = 1 WHERE id IN (1,2);
--    UPDATE desks SET group_id = 2 WHERE id IN (3,4);
--    UPDATE desks SET group_id = 3 WHERE id = 5;
-- 6) CREATE TABLE users (
--        id INT AUTO_INCREMENT PRIMARY KEY,
--        username VARCHAR(60) NOT NULL UNIQUE,
--        password_hash VARCHAR(255) NOT NULL,
--        role ENUM('admin', 'viewer') NOT NULL DEFAULT 'viewer',
--        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
--    );
-- 7) INSERT INTO users (username, password_hash, role) VALUES
--        ('itadmin', '<HASH>', 'admin'),
--        ('yonetici', '<HASH>', 'viewer');

-- DB USER (remote access)
-- Run as MySQL root/DBA. Replace password and (if possible) restrict host instead of '%'
-- NOTE: config.php uses database name deskManageDB; this schema creates webapp2.
CREATE USER IF NOT EXISTS 'deskuser'@'%' IDENTIFIED BY 'deskpassword';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP ON deskManageDB.* TO 'deskuser'@'%';
FLUSH PRIVILEGES;
