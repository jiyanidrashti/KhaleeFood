 


-- --------------------------------------------
-- 1. USERS (customers, owners, admin)
-- --------------------------------------------
CREATE TABLE users (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(100) NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    phone       VARCHAR(15),
    role        ENUM('customer', 'owner', 'admin') DEFAULT 'customer',
    address     TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- --------------------------------------------
-- 2. CUISINE CATEGORIES (e.g. Indian, Chinese)
-- --------------------------------------------
CREATE TABLE cuisines (
    id      INT AUTO_INCREMENT PRIMARY KEY,
    name    VARCHAR(100) NOT NULL UNIQUE,
    image   VARCHAR(255)
);

-- --------------------------------------------
-- 3. RESTAURANTS
-- --------------------------------------------
CREATE TABLE restaurants (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    owner_id        INT NOT NULL,
    name            VARCHAR(150) NOT NULL,
    description     TEXT,
    address         TEXT NOT NULL,
    city            VARCHAR(100),
    phone           VARCHAR(15),
    image           VARCHAR(255),
    cuisine_id      INT,
    opening_time    TIME DEFAULT '09:00:00',
    closing_time    TIME DEFAULT '23:00:00',
    delivery_time   INT DEFAULT 30,          -- minutes
    min_order       DECIMAL(8,2) DEFAULT 0,
    avg_rating      DECIMAL(3,2) DEFAULT 0.00,
    total_ratings   INT DEFAULT 0,
    is_open         TINYINT(1) DEFAULT 1,
    status          ENUM('pending','approved','blocked') DEFAULT 'pending',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id)   REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (cuisine_id) REFERENCES cuisines(id) ON DELETE SET NULL
);

-- --------------------------------------------
-- 4. MENU CATEGORIES (e.g. Starters, Mains)
-- --------------------------------------------
CREATE TABLE menu_categories (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    restaurant_id   INT NOT NULL,
    name            VARCHAR(100) NOT NULL,
    display_order   INT DEFAULT 0,
    FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
);

-- --------------------------------------------
-- 5. MENU ITEMS
-- --------------------------------------------
CREATE TABLE menu_items (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    restaurant_id   INT NOT NULL,
    category_id     INT,
    name            VARCHAR(150) NOT NULL,
    description     TEXT,
    price           DECIMAL(8,2) NOT NULL,
    image           VARCHAR(255),
    is_veg          TINYINT(1) DEFAULT 1,    -- 1=veg, 0=non-veg
    is_available    TINYINT(1) DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (restaurant_id) REFERENCES restaurants(id)      ON DELETE CASCADE,
    FOREIGN KEY (category_id)   REFERENCES menu_categories(id)  ON DELETE SET NULL
);

-- --------------------------------------------
-- 6. CART
-- --------------------------------------------
CREATE TABLE cart (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    menu_item_id    INT NOT NULL,
    restaurant_id   INT NOT NULL,
    quantity        INT DEFAULT 1,
    added_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_cart_item (user_id, menu_item_id),
    FOREIGN KEY (user_id)       REFERENCES users(id)        ON DELETE CASCADE,
    FOREIGN KEY (menu_item_id)  REFERENCES menu_items(id)   ON DELETE CASCADE,
    FOREIGN KEY (restaurant_id) REFERENCES restaurants(id)  ON DELETE CASCADE
);

-- --------------------------------------------
-- 7. ORDERS
-- --------------------------------------------
CREATE TABLE orders (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    user_id             INT NOT NULL,
    restaurant_id       INT NOT NULL,
    delivery_address    TEXT NOT NULL,
    total_amount        DECIMAL(10,2) NOT NULL,
    delivery_fee        DECIMAL(8,2) DEFAULT 30.00,
    payment_method      ENUM('cod','online') DEFAULT 'cod',
    payment_status      ENUM('pending','paid') DEFAULT 'pending',
    status              ENUM('placed','confirmed','preparing','out_for_delivery','delivered','cancelled') DEFAULT 'placed',
    note                TEXT,
    placed_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    delivered_at        TIMESTAMP NULL,
    FOREIGN KEY (user_id)       REFERENCES users(id)        ON DELETE CASCADE,
    FOREIGN KEY (restaurant_id) REFERENCES restaurants(id)  ON DELETE CASCADE
);

-- --------------------------------------------
-- 8. ORDER ITEMS (snapshot of what was ordered)
-- --------------------------------------------
CREATE TABLE order_items (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    order_id        INT NOT NULL,
    menu_item_id    INT NOT NULL,
    name            VARCHAR(150) NOT NULL,   -- saved name in case item is deleted later
    price           DECIMAL(8,2) NOT NULL,   -- saved price at time of order
    quantity        INT NOT NULL,
    FOREIGN KEY (order_id)      REFERENCES orders(id)       ON DELETE CASCADE,
    FOREIGN KEY (menu_item_id)  REFERENCES menu_items(id)   ON DELETE CASCADE
);

-- --------------------------------------------
-- 9. REVIEWS
-- --------------------------------------------
CREATE TABLE reviews (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    restaurant_id   INT NOT NULL,
    order_id        INT NOT NULL,
    rating          TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment         TEXT,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY one_review_per_order (user_id, order_id),
    FOREIGN KEY (user_id)       REFERENCES users(id)        ON DELETE CASCADE,
    FOREIGN KEY (restaurant_id) REFERENCES restaurants(id)  ON DELETE CASCADE,
    FOREIGN KEY (order_id)      REFERENCES orders(id)       ON DELETE CASCADE
);

-- ============================================
--  SAMPLE DATA — delete before submission
-- ============================================

-- Admin user (password: admin123)
INSERT INTO users (name, email, password, role) VALUES
('Admin', 'admin@foodie.com', 'admin123', 'admin');

-- Cuisines
INSERT INTO cuisines (name) VALUES
('Indian'), ('Chinese'), ('Italian'), ('Fast Food'), ('South Indian'), ('Biryani');

-- Sample restaurant owner (password: owner123)
INSERT INTO users (name, email, password, phone, role) VALUES
('Ramesh Kumar', 'owner@foodie.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '9876543210', 'owner');

-- Sample restaurant
INSERT INTO restaurants (owner_id, name, description, address, city, phone, cuisine_id, status) VALUES
(2, 'Spice Garden', 'Authentic Indian cuisine with rich flavours', '123 MG Road', 'Ahmedabad', '9876543210', 1, 'approved');

-- Menu categories
INSERT INTO menu_categories (restaurant_id, name, display_order) VALUES
(1, 'Starters', 1),
(1, 'Main Course', 2),
(1, 'Breads', 3),
(1, 'Desserts', 4);

-- Menu items
INSERT INTO menu_items (restaurant_id, category_id, name, description, price, is_veg) VALUES
(1, 1, 'Paneer Tikka',    'Grilled cottage cheese with spices',   180.00, 1),
(1, 1, 'Veg Manchurian',  'Crispy veggie balls in tangy sauce',   160.00, 1),
(1, 2, 'Dal Makhani',     'Slow-cooked black lentils in butter',  220.00, 1),
(1, 2, 'Paneer Butter Masala', 'Cottage cheese in rich tomato gravy', 260.00, 1),
(1, 3, 'Butter Naan',     'Soft leavened bread with butter',       50.00, 1),
(1, 3, 'Garlic Roti',     'Whole wheat bread with garlic',         40.00, 1),
(1, 4, 'Gulab Jamun',     'Soft milk dumplings in sugar syrup',    90.00, 1);

