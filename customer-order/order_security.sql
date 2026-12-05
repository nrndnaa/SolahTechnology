CREATE TABLE IF NOT EXISTS order_password_reset (
  user_id     INT PRIMARY KEY,
  must_change TINYINT(1) NOT NULL DEFAULT 1,
  reset_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES `user`(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS login_lock (
  user_id         INT PRIMARY KEY,
  failed_attempts INT NOT NULL DEFAULT 0,
  locked_until    INT NULL,
  FOREIGN KEY (user_id) REFERENCES `user`(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
