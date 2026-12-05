CREATE DATABASE IF NOT EXISTS equiprent CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE equiprent;

CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    phone         VARCHAR(15)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('customer','owner','admin') NOT NULL DEFAULT 'customer',
    status        ENUM('active','suspended') NOT NULL DEFAULT 'active',
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE cities (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    city_name  VARCHAR(100) NOT NULL,
    province   VARCHAR(50)  NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_city_province (city_name, province)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_profiles (
    user_id       INT UNSIGNED PRIMARY KEY,
    cnic          VARCHAR(15)  NOT NULL UNIQUE,
    address       VARCHAR(255) NOT NULL,
    city_id       INT UNSIGNED NOT NULL,
    profile_photo VARCHAR(255) NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_customer_cnic CHECK (cnic REGEXP '^[0-9]{5}-[0-9]{7}-[0-9]$'),
    FOREIGN KEY (user_id) REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE owner_profiles (
    user_id               INT UNSIGNED PRIMARY KEY,
    business_name         VARCHAR(150) NULL,
    cnic                  VARCHAR(15)  NOT NULL UNIQUE,
    address               VARCHAR(255) NOT NULL,
    city_id               INT UNSIGNED NOT NULL,
    verification_document VARCHAR(255) NULL,
    verification_status   ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    rejection_reason      VARCHAR(255) NULL,
    verified_by           INT UNSIGNED NULL,
    verified_at           DATETIME NULL,
    created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_owner_cnic CHECK (cnic REGEXP '^[0-9]{5}-[0-9]{7}-[0-9]$'),
    INDEX idx_owner_verification (verification_status),
    FOREIGN KEY (user_id)     REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (city_id)     REFERENCES cities(id) ON DELETE RESTRICT,
    FOREIGN KEY (verified_by) REFERENCES users(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE equipment (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id         INT UNSIGNED NOT NULL,
    category_id      INT UNSIGNED NOT NULL,
    city_id          INT UNSIGNED NOT NULL,
    title            VARCHAR(150) NOT NULL,
    description      TEXT NOT NULL,
    brand            VARCHAR(100) NULL,
    model            VARCHAR(100) NULL,
    daily_price      DECIMAL(10,2) NOT NULL,
    security_deposit DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    late_fee_per_day DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    condition_status ENUM('available','rented','under_maintenance','unavailable') NOT NULL DEFAULT 'available',
    is_active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_daily_price CHECK (daily_price > 0),
    CONSTRAINT chk_deposit     CHECK (security_deposit >= 0),
    CONSTRAINT chk_late_fee    CHECK (late_fee_per_day >= 0),
    INDEX idx_equipment_status (condition_status),
    INDEX idx_equipment_price (daily_price),
    FOREIGN KEY (owner_id)    REFERENCES owner_profiles(user_id) ON DELETE RESTRICT,
    FOREIGN KEY (category_id) REFERENCES categories(id)          ON DELETE RESTRICT,
    FOREIGN KEY (city_id)     REFERENCES cities(id)              ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE equipment_images (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    equipment_id INT UNSIGNED NOT NULL,
    image_path   VARCHAR(255) NOT NULL,
    is_primary   TINYINT(1) NOT NULL DEFAULT 0,
    uploaded_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bookings (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id         INT UNSIGNED NOT NULL,
    equipment_id        INT UNSIGNED NOT NULL,
    start_date          DATE NOT NULL,
    end_date            DATE NOT NULL,
    total_days          INT UNSIGNED NOT NULL,
    daily_price         DECIMAL(10,2) NOT NULL,
    rental_cost         DECIMAL(10,2) NOT NULL,
    security_deposit    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    late_fee_per_day    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount        DECIMAL(10,2) NOT NULL,
    status              ENUM('pending','confirmed','rejected','cancelled','active','completed','expired')
                        NOT NULL DEFAULT 'pending',
    customer_note       VARCHAR(255) NULL,
    rejection_reason    VARCHAR(255) NULL,
    cancellation_reason VARCHAR(255) NULL,
    confirmed_at        DATETIME NULL,
    picked_up_at        DATETIME NULL,
    completed_at        DATETIME NULL,
    cancelled_at        DATETIME NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_booking_dates  CHECK (end_date >= start_date),
    CONSTRAINT chk_booking_days   CHECK (total_days >= 1),
    CONSTRAINT chk_rental_cost    CHECK (rental_cost = daily_price * total_days),
    CONSTRAINT chk_total_amount   CHECK (total_amount = rental_cost + security_deposit),
    INDEX idx_booking_availability (equipment_id, status, start_date, end_date),
    INDEX idx_booking_status (status),
    FOREIGN KEY (customer_id)  REFERENCES customer_profiles(user_id) ON DELETE RESTRICT,
    FOREIGN KEY (equipment_id) REFERENCES equipment(id)              ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `returns` (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id           INT UNSIGNED NOT NULL UNIQUE,
    expected_return_date DATE NOT NULL,
    actual_return_date   DATE NOT NULL,
    late_days            INT UNSIGNED NOT NULL DEFAULT 0,
    late_fee             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    return_condition     ENUM('good','minor_damage','major_damage') NOT NULL DEFAULT 'good',
    damage_charge        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    damage_notes         VARCHAR(255) NULL,
    refund_amount        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    extra_due            DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    refund_status        ENUM('pending','refunded','not_applicable') NOT NULL DEFAULT 'pending',
    recorded_by          INT UNSIGNED NULL,
    created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_return_money CHECK (late_fee >= 0 AND damage_charge >= 0
                                       AND refund_amount >= 0 AND extra_due >= 0),
    CONSTRAINT chk_refund_or_due CHECK (refund_amount = 0 OR extra_due = 0),
    FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE RESTRICT,
    FOREIGN KEY (recorded_by) REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE booking_payments (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id      INT UNSIGNED NOT NULL,
    payment_type    ENUM('rental','deposit','late_fee','damage','refund') NOT NULL,
    amount          DECIMAL(10,2) NOT NULL,
    payment_method  ENUM('cash','bank_transfer','jazzcash','easypaisa') NOT NULL DEFAULT 'cash',
    status          ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
    transaction_ref VARCHAR(50) NULL UNIQUE,
    recorded_by     INT UNSIGNED NULL,
    paid_at         DATETIME NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_payment_amount CHECK (amount > 0),
    INDEX idx_payment_booking_type (booking_id, payment_type),
    FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE RESTRICT,
    FOREIGN KEY (recorded_by) REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE maintenance (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    equipment_id       INT UNSIGNED NOT NULL,
    related_booking_id INT UNSIGNED NULL,
    reported_by        INT UNSIGNED NULL,
    issue_description  TEXT NOT NULL,
    maintenance_cost   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status             ENUM('scheduled','in_progress','completed') NOT NULL DEFAULT 'scheduled',
    start_date         DATE NOT NULL,
    end_date           DATE NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_maint_cost  CHECK (maintenance_cost >= 0),
    CONSTRAINT chk_maint_dates CHECK (end_date IS NULL OR end_date >= start_date),
    INDEX idx_maint_status (status),
    FOREIGN KEY (equipment_id)       REFERENCES equipment(id) ON DELETE CASCADE,
    FOREIGN KEY (related_booking_id) REFERENCES bookings(id)  ON DELETE SET NULL,
    FOREIGN KEY (reported_by)        REFERENCES users(id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE reviews (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    rating     TINYINT UNSIGNED NOT NULL,
    comment    TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5),
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    type       ENUM('booking','payment','return','verification','system') NOT NULL DEFAULT 'system',
    title      VARCHAR(150) NOT NULL,
    message    VARCHAR(255) NOT NULL,
    link       VARCHAR(255) NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_user_read (user_id, is_read),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_logs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NULL,
    action     VARCHAR(50) NOT NULL,
    entity     VARCHAR(50) NOT NULL,
    entity_id  INT UNSIGNED NULL,
    old_value  TEXT NULL,
    new_value  TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_entity (entity, entity_id),
    INDEX idx_audit_created (created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
