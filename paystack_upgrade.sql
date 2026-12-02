USE edu_library;

ALTER TABLE subscriptions
    MODIFY provider VARCHAR(30) NOT NULL DEFAULT 'paystack';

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
