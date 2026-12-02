CREATE DATABASE IF NOT EXISTS edu_library
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE edu_library;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(120) NOT NULL,
    username VARCHAR(40) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'librarian', 'administrator') NOT NULL DEFAULT 'student',
    marketing_opt_in TINYINT(1) NOT NULL DEFAULT 0,
    marketing_unsubscribe_token CHAR(64) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_marketing_token (marketing_unsubscribe_token)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS books (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(180) NOT NULL,
    author VARCHAR(140) NOT NULL,
    category VARCHAR(100) NOT NULL DEFAULT 'General',
    description TEXT NOT NULL,
    total_copies SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_books_title (title),
    KEY idx_books_category (category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS loans (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    status ENUM('pending', 'borrowed', 'returned', 'rejected') NOT NULL DEFAULT 'pending',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    due_at DATETIME NULL,
    returned_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_loans_user_status (user_id, status),
    KEY idx_loans_book_status (book_id, status),
    CONSTRAINT fk_loans_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_loans_book FOREIGN KEY (book_id) REFERENCES books (id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS loan_reminders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    loan_id INT UNSIGNED NOT NULL,
    reminder_type ENUM('due_soon', 'overdue') NOT NULL,
    status ENUM('pending', 'sending', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'pending',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(255) NULL,
    attempted_at DATETIME NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_loan_reminder_type (loan_id, reminder_type),
    KEY idx_loan_reminder_delivery (status, reminder_type),
    CONSTRAINT fk_loan_reminders_loan FOREIGN KEY (loan_id) REFERENCES loans (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS password_resets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_resets_token (token_hash),
    KEY idx_password_resets_user (user_id, expires_at),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS support_tickets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    subject VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('open', 'in_progress', 'resolved') NOT NULL DEFAULT 'open',
    staff_reply TEXT NULL,
    handled_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_support_status_created (status, created_at),
    KEY idx_support_user_created (user_id, created_at),
    CONSTRAINT fk_support_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_support_staff FOREIGN KEY (handled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS support_ai_usage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_support_ai_user_created (user_id, created_at),
    CONSTRAINT fk_support_ai_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subscriptions (
    user_id INT UNSIGNED NOT NULL,
    status ENUM('inactive', 'pending', 'active', 'expired', 'cancelled') NOT NULL DEFAULT 'inactive',
    provider VARCHAR(30) NOT NULL DEFAULT 'paystack',
    amount_kes INT UNSIGNED NOT NULL DEFAULT 3000,
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_subscriptions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subscription_grants (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT UNSIGNED NOT NULL,
    granted_by INT UNSIGNED NULL,
    grace_days SMALLINT UNSIGNED NOT NULL,
    reason VARCHAR(500) NOT NULL,
    previous_ends_at DATETIME NULL,
    new_ends_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_subscription_grants_student_created (student_id, created_at),
    KEY idx_subscription_grants_admin_created (granted_by, created_at),
    CONSTRAINT fk_subscription_grants_student FOREIGN KEY (student_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_subscription_grants_admin FOREIGN KEY (granted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS welcome_guide_deliveries (
    user_id INT UNSIGNED NOT NULL,
    status ENUM('pending', 'sending', 'sent', 'failed') NOT NULL DEFAULT 'pending',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(255) NULL,
    attempted_at DATETIME NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    KEY idx_welcome_guide_status_attempted (status, attempted_at),
    CONSTRAINT fk_welcome_guide_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS paystack_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    reference VARCHAR(100) NOT NULL,
    amount_kes INT UNSIGNED NOT NULL,
    gateway_transaction_id VARCHAR(32) NULL,
    gateway_response VARCHAR(255) NULL,
    status ENUM('pending', 'success', 'failed') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_paystack_reference (reference),
    UNIQUE KEY uq_paystack_gateway_transaction (gateway_transaction_id),
    KEY idx_paystack_user_created (user_id, created_at),
    CONSTRAINT fk_paystack_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payment_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    transaction_id BIGINT UNSIGNED NOT NULL,
    status ENUM('open', 'reviewed') NOT NULL DEFAULT 'open',
    note TEXT NOT NULL,
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payment_review_transaction (transaction_id),
    KEY idx_payment_review_status_updated (status, updated_at),
    CONSTRAINT fk_payment_reviews_transaction FOREIGN KEY (transaction_id) REFERENCES paystack_transactions (id) ON DELETE CASCADE,
    CONSTRAINT fk_payment_reviews_staff FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_activity (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    summary VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_staff_activity_created (created_at),
    KEY idx_staff_activity_actor_created (actor_id, created_at),
    CONSTRAINT fk_staff_activity_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS gemini_usage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_gemini_usage_user_date (user_id, created_at),
    CONSTRAINT fk_gemini_usage_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS promo_campaigns (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    campaign_date DATE NOT NULL,
    subject VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_promo_campaign_date (campaign_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS promo_deliveries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    campaign_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    status ENUM('pending', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'pending',
    error_message VARCHAR(255) NULL,
    sent_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_promo_delivery_recipient (campaign_id, user_id),
    KEY idx_promo_delivery_status (campaign_id, status),
    CONSTRAINT fk_promo_delivery_campaign FOREIGN KEY (campaign_id) REFERENCES promo_campaigns (id) ON DELETE CASCADE,
    CONSTRAINT fk_promo_delivery_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO books (title, author, category, description, total_copies)
SELECT 'Things Fall Apart', 'Chinua Achebe', 'Fiction', 'A landmark novel exploring community, change, and identity.', 3
WHERE NOT EXISTS (SELECT 1 FROM books WHERE title = 'Things Fall Apart' AND author = 'Chinua Achebe');

INSERT INTO books (title, author, category, description, total_copies)
SELECT 'A Brief History of Time', 'Stephen Hawking', 'Science', 'An accessible journey through the universe and modern cosmology.', 2
WHERE NOT EXISTS (SELECT 1 FROM books WHERE title = 'A Brief History of Time' AND author = 'Stephen Hawking');

INSERT INTO books (title, author, category, description, total_copies)
SELECT 'The Psychology of Money', 'Morgan Housel', 'Personal development', 'Timeless lessons about wealth, behavior, and making better decisions.', 2
WHERE NOT EXISTS (SELECT 1 FROM books WHERE title = 'The Psychology of Money' AND author = 'Morgan Housel');

INSERT INTO books (title, author, category, description, total_copies)
SELECT 'Introduction to Algorithms', 'Thomas H. Cormen et al.', 'Technology', 'A comprehensive reference for understanding essential algorithms.', 1
WHERE NOT EXISTS (SELECT 1 FROM books WHERE title = 'Introduction to Algorithms' AND author = 'Thomas H. Cormen et al.');
