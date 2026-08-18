-- ============================================================
-- Complaint Management System — Generic Demo Schema
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ── Locations ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `locations` (
  `id`            int(11)                       NOT NULL AUTO_INCREMENT,
  `location_name` varchar(255)                  NOT NULL,
  `status`        enum('Active','Inactive')      NOT NULL DEFAULT 'Active',
  `created_at`    timestamp                     NOT NULL DEFAULT current_timestamp(),
  `updated_at`    timestamp                     NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_locations_location_name` (`location_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `locations` (`id`, `location_name`, `status`) VALUES
(1, 'Head Office',  'Active'),
(2, 'Branch A',     'Active'),
(3, 'Branch B',     'Active'),
(4, 'Branch C',     'Active');

-- ── Departments ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `departments` (
  `DepartmentId`   int(11)      NOT NULL AUTO_INCREMENT,
  `location_id`    int(11)      NOT NULL DEFAULT 1,
  `DepartmentName` varchar(150) NOT NULL,
  `DepartmentCode` varchar(50)  NOT NULL,
  PRIMARY KEY (`DepartmentId`),
  KEY `idx_departments_location_id` (`location_id`),
  CONSTRAINT `fk_departments_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `departments` (`DepartmentId`, `location_id`, `DepartmentName`, `DepartmentCode`) VALUES
(1,  1, 'Management',             'MGT'),
(2,  1, 'Human Resources',        'HR'),
(3,  1, 'Finance',                'FIN'),
(4,  1, 'Accounts',               'ACC'),
(5,  1, 'Information Technology', 'IT'),
(6,  1, 'Operations',             'OPS'),
(7,  1, 'Marketing',              'MKT'),
(8,  1, 'Legal',                  'LGL'),
(9,  1, 'Procurement',            'PRO'),
(10, 1, 'Administration',         'ADM'),
(11, 1, 'Security & Services',    'SEC'),
(12, 1, 'Maintenance',            'MNT'),
(13, 1, 'Public Relations',       'PR'),
(14, 1, 'Design',                 'DES'),
(15, 1, 'Research',               'RES'),
(16, 1, 'Events',                 'EVT'),
(17, 1, 'Sustainability',         'SUS'),
(18, 1, 'Corporate Communications','CC'),
(19, 1, 'Customer Service',       'CS'),
(20, 1, 'Not Available',          'NA');

-- ── Sub-departments ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `sub_departments` (
  `SubDepartmentId`   int(11)      NOT NULL AUTO_INCREMENT,
  `DepartmentId`      int(11)      NOT NULL,
  `location_id`       int(11)      NOT NULL DEFAULT 1,
  `SubDepartmentName` varchar(150) NOT NULL,
  PRIMARY KEY (`SubDepartmentId`),
  KEY `fk_subdept_dept` (`DepartmentId`),
  KEY `idx_sub_departments_location_id` (`location_id`),
  CONSTRAINT `fk_subdept_dept` FOREIGN KEY (`DepartmentId`) REFERENCES `departments` (`DepartmentId`) ON DELETE CASCADE,
  CONSTRAINT `fk_sub_departments_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── Users ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `login_crd` (
  `id`            int(11)                        NOT NULL AUTO_INCREMENT,
  `username`      varchar(100)                   NOT NULL,
  `email`         varchar(255)                   DEFAULT NULL,
  `password`      varchar(255)                   NOT NULL,
  `role`          enum('admin','staff','engineer') NOT NULL,
  `location_id`   int(11)                        NOT NULL DEFAULT 1,
  `department_id` int(11)                        DEFAULT NULL,
  `department`    varchar(100)                   DEFAULT NULL,
  `created_at`    timestamp                      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email`    (`email`),
  KEY `department_id`   (`department_id`),
  KEY `idx_login_crd_location_id` (`location_id`),
  CONSTRAINT `fk_login_crd_location`  FOREIGN KEY (`location_id`)   REFERENCES `locations`   (`id`),
  CONSTRAINT `login_crd_ibfk_1`       FOREIGN KEY (`department_id`) REFERENCES `departments` (`DepartmentId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `login_crd` (`id`, `username`, `email`, `password`, `role`, `location_id`, `department_id`, `created_at`) VALUES
(1, 'admin',     'admin@demo.com',    'admin123', 'admin',    1, NULL, NOW()),
(2, 'staff1',    'staff1@demo.com',   'staff123', 'staff',    1,  2,   NOW()),
(3, 'engineer1', 'eng1@demo.com',     'eng123',   'engineer', 1,  5,   NOW());

-- ── User profiles ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `user_profiles` (
  `user_id`     int(11)      NOT NULL,
  `profile_pic` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_user_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `login_crd` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── Notifications ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `notifications` (
  `id`          INT          NOT NULL AUTO_INCREMENT,
  `user_id`     INT          NOT NULL,
  `location_id` int(11)      NOT NULL DEFAULT 1,
  `message`     VARCHAR(500) NOT NULL,
  `link`        VARCHAR(255) DEFAULT NULL,
  `is_read`     TINYINT(1)   DEFAULT 0,
  `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX (`user_id`),
  KEY `idx_notifications_location_id` (`location_id`),
  CONSTRAINT `fk_notifications_user`     FOREIGN KEY (`user_id`)     REFERENCES `login_crd` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── Tickets ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `tickets` (
  `ticket_id`      int(11)                            NOT NULL AUTO_INCREMENT,
  `user_id`        int(11)                            NOT NULL,
  `location_id`    int(11)                            NOT NULL DEFAULT 1,
  `name`           varchar(150)                       NOT NULL,
  `email`          varchar(150)                       NOT NULL,
  `department`     varchar(100)                       NOT NULL,
  `sub_department` varchar(255)                       DEFAULT NULL,
  `subject`        varchar(255)                       NOT NULL,
  `description`    text                               NOT NULL,
  `priority`       enum('High','Medium','Low')         DEFAULT 'Medium',
  `status`         enum('open','in_progress','closed') DEFAULT 'open',
  `attachment`     varchar(255)                       DEFAULT NULL,
  `ticket_type`    varchar(100)                       DEFAULT NULL,
  `assigned_to`    int(11)                            DEFAULT NULL,
  `created_at`     timestamp                          NOT NULL DEFAULT current_timestamp(),
  `updated_at`     timestamp                          NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`ticket_id`),
  KEY `fk_tickets_user`       (`user_id`),
  KEY `idx_tickets_location_id` (`location_id`),
  CONSTRAINT `fk_tickets_user`     FOREIGN KEY (`user_id`)     REFERENCES `login_crd` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tickets_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `login_crd` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_location` FOREIGN KEY (`location_id`) REFERENCES `locations`  (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `tickets` (`ticket_id`,`user_id`,`location_id`,`name`,`email`,`department`,`subject`,`description`,`priority`,`status`,`created_at`,`updated_at`) VALUES
(1, 2, 1, 'Demo Staff',    'staff1@demo.com', 'Information Technology', 'Cannot access shared drive',    'Getting an error when trying to open the shared network drive.',      'High',   'open',        NOW(), NOW()),
(2, 2, 1, 'Demo Staff',    'staff1@demo.com', 'Maintenance',            'AC not working in Room 101',   'The air conditioning unit in Room 101 has stopped working.',          'Medium', 'in_progress', NOW(), NOW()),
(3, 2, 1, 'Demo Staff',    'staff1@demo.com', 'Human Resources',        'Leave policy clarification',   'Request for clarification on annual leave carry-forward policy.',     'Low',    'closed',      NOW(), NOW());

-- ── Ticket replies ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `ticket_replies` (
  `reply_id`    int(11)      NOT NULL AUTO_INCREMENT,
  `ticket_id`   int(11)      NOT NULL,
  `location_id` int(11)      NOT NULL DEFAULT 1,
  `message`     text         NOT NULL,
  `replied_by`  varchar(150) NOT NULL,
  `attachment`  varchar(255) DEFAULT NULL,
  `created_at`  timestamp    NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reply_id`),
  KEY `fk_replies_ticket`             (`ticket_id`),
  KEY `idx_ticket_replies_location_id` (`location_id`),
  CONSTRAINT `fk_replies_ticket`         FOREIGN KEY (`ticket_id`)   REFERENCES `tickets`   (`ticket_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ticket_replies_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `ticket_replies` (`reply_id`,`ticket_id`,`location_id`,`message`,`replied_by`,`created_at`) VALUES
(1, 1, 1, 'We have escalated this to the IT team. They will be in touch shortly.', 'admin', NOW()),
(2, 2, 1, 'Technician has been assigned and will visit tomorrow morning.',          'admin', NOW()),
(3, 3, 1, 'Please refer to Section 4 of the HR Policy document shared via email.', 'admin', NOW());

-- ── User subdepartment mapping ────────────────────────────────
CREATE TABLE IF NOT EXISTS `user_subdepartments` (
  `user_id`     INT    NOT NULL,
  `subdept_id`  INT    NOT NULL,
  `location_id` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`user_id`, `subdept_id`),
  CONSTRAINT `fk_us_user`   FOREIGN KEY (`user_id`)     REFERENCES `login_crd`       (`id`)             ON DELETE CASCADE,
  CONSTRAINT `fk_us_subdept` FOREIGN KEY (`subdept_id`) REFERENCES `sub_departments` (`SubDepartmentId`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_subdepartments_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS = 1;
COMMIT;
