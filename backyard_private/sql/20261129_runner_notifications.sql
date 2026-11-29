CREATE TABLE IF NOT EXISTS runner_notification_events (
 event_key VARCHAR(120) PRIMARY KEY,
 runner_id INT UNSIGNED NULL,
 title VARCHAR(180) NOT NULL,
 body VARCHAR(500) NOT NULL,
 target_path VARCHAR(180) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(runner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- A persistent activation boundary prevents a historical first import from
-- sending old runs, while allowing later uploads to notify without a 24h cutoff.
INSERT IGNORE INTO runner_notification_events(event_key,title,body,target_path)
 VALUES('system:enabled','Notifications enabled','','dashboard.php');
CREATE TABLE IF NOT EXISTS runner_notification_deliveries (
 event_key VARCHAR(120) NOT NULL,
 subscription_id BIGINT UNSIGNED NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 delivered_at DATETIME NULL,
 available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(event_key,subscription_id),
 FOREIGN KEY(event_key) REFERENCES runner_notification_events(event_key) ON DELETE CASCADE,
 FOREIGN KEY(subscription_id) REFERENCES push_subscriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
