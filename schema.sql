CREATE DATABASE IF NOT EXISTS school_daily_supply
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE school_daily_supply;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    mobile_number VARCHAR(30) NOT NULL,
    delivery_address VARCHAR(500) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    category VARCHAR(80) NOT NULL,
    description VARCHAR(500) NOT NULL,
    price DECIMAL(10,2) UNSIGNED NOT NULL,
    stock INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_products_name (name),
    KEY idx_products_category (category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_number VARCHAR(40) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    customer_name VARCHAR(120) NOT NULL,
    customer_email VARCHAR(190) NOT NULL,
    customer_mobile VARCHAR(30) NOT NULL,
    delivery_address VARCHAR(500) DEFAULT NULL,
    fulfillment ENUM('pickup', 'delivery') NOT NULL,
    payment_method ENUM('gcash', 'cod') NOT NULL,
    payment_status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
    order_status ENUM('placed', 'processing', 'ready', 'completed', 'cancelled')
        NOT NULL DEFAULT 'placed',
    total_amount DECIMAL(10,2) UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_order_number (order_number),
    KEY idx_orders_user_created (user_id, created_at),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    product_name VARCHAR(150) NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(10,2) UNSIGNED NOT NULL,
    line_total DECIMAL(10,2) UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('order_placed', 'payment_confirmed') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notifications_order_event (order_id, event_type),
    KEY idx_notifications_user_unread (user_id, read_at, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_notifications_order FOREIGN KEY (order_id) REFERENCES orders (id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO products (name, category, description, price, stock)
SELECT 'Classic ruled notebook', 'Paper & notebooks', 'A sturdy ruled notebook for class notes and everyday lists.', 45.00, 40
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Classic ruled notebook');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Ballpoint pen set (5)', 'Writing', 'Five smooth-writing blue ballpoint pens.', 55.00, 60
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Ballpoint pen set (5)');

INSERT INTO products (name, category, description, price, stock)
SELECT 'HB pencils (10)', 'Writing', 'A pack of sharpenable HB pencils for school and office.', 48.00, 35
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'HB pencils (10)');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Colored pencil set', 'Art supplies', 'Twelve colored pencils for drawing and projects.', 125.00, 20
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Colored pencil set');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Clear book (20 pockets)', 'Paper & notebooks', 'Protect and organize school reports and documents.', 89.00, 24
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Clear book (20 pockets)');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Everyday water bottle', 'Daily essentials', 'Reusable 600 ml bottle for school or daily errands.', 179.00, 18
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Everyday water bottle');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Canvas pencil case', 'Daily essentials', 'Simple zip pouch for pens, pencils, and small supplies.', 99.00, 22
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Canvas pencil case');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Sticky notes (3 pads)', 'Office supplies', 'Three pastel pads for reminders and quick notes.', 69.00, 30
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Sticky notes (3 pads)');

INSERT INTO products (name, category, description, price, stock)
SELECT 'School backpack', 'Bags & backpacks', 'A lightweight everyday backpack with a roomy main compartment.', 749.00, 12
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'School backpack');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Pocket calculator', 'Math supplies', 'A compact calculator for classroom arithmetic and homework.', 189.00, 18
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Pocket calculator');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Geometry set', 'Math supplies', 'Essential rulers and measuring tools for class and homework.', 85.00, 25
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Geometry set');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Watercolor brush set', 'Art supplies', 'A small set of brushes for painting and school art projects.', 145.00, 16
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Watercolor brush set');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Lunch container', 'Lunch & hydration', 'A reusable container for packed lunches and snacks.', 229.00, 14
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Lunch container');

INSERT INTO products (name, category, description, price, stock)
SELECT 'Insulated lunch bottle', 'Lunch & hydration', 'A reusable insulated bottle for school and everyday use.', 199.00, 20
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Insulated lunch bottle');

INSERT INTO notifications (user_id, order_id, event_type, created_at)
SELECT o.user_id, o.id, 'order_placed', o.created_at
FROM orders o
WHERE NOT EXISTS (
    SELECT 1 FROM notifications n WHERE n.order_id = o.id AND n.event_type = 'order_placed'
);

INSERT INTO notifications (user_id, order_id, event_type, created_at)
SELECT o.user_id, o.id, 'payment_confirmed', COALESCE(o.paid_at, o.created_at)
FROM orders o
WHERE o.payment_status = 'paid'
  AND NOT EXISTS (
      SELECT 1 FROM notifications n WHERE n.order_id = o.id AND n.event_type = 'payment_confirmed'
  );
