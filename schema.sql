-- Randeczkomat — struktura bazy danych.
-- Wykonuje ją automatycznie kreator setup.php (można też zaimportować ręcznie w phpMyAdmin).
-- Wszystko jest IF NOT EXISTS, więc ponowne uruchomienie niczego nie psuje.
-- InnoDB jest wymagany: klucze obce i kaskadowe usuwanie zdjęć.

CREATE TABLE IF NOT EXISTS `users` (
    `id`            INT AUTO_INCREMENT PRIMARY KEY,
    `username`      VARCHAR(50)  NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `display_name`  VARCHAR(50)  NOT NULL,
    `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ideas` (
    `id`             INT AUTO_INCREMENT PRIMARY KEY,
    `title`          VARCHAR(100) NOT NULL,
    `description`    TEXT,
    `suggested_date` DATETIME NULL,
    `is_done`        TINYINT(1) DEFAULT 0,
    `created_by`     INT,
    `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- main_photo_id celowo bez klucza obcego: gdy zdjęcie zniknie, aplikacja
-- sama pokaże pierwsze dodane (i unikamy cyklu dates <-> date_photos).
CREATE TABLE IF NOT EXISTS `dates` (
    `id`            INT AUTO_INCREMENT PRIMARY KEY,
    `idea_id`       INT NULL,
    `title`         VARCHAR(100) NOT NULL,
    `description`   TEXT,
    `location`      VARCHAR(255) NULL,
    `date_time`     DATETIME NOT NULL,
    `status`        ENUM('planned','done','cancelled') DEFAULT 'planned',
    `main_photo_id` INT NULL,
    `created_by`    INT,
    `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_dates_datetime` (`date_time`),
    FOREIGN KEY (`idea_id`)    REFERENCES `ideas`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `date_photos` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `date_id`     INT NOT NULL,
    `filepath`    VARCHAR(255) NOT NULL,
    `uploaded_by` INT,
    `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`date_id`)     REFERENCES `dates`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
