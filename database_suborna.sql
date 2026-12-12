-- [ashasuborna] Skill Profile & Database Lab module (#45-#56)
-- Tables, keys, constraints, indexes, views, a stored function, stored procedures and triggers
-- for Suborna's part of CareerRoadmap. Import AFTER database.sql:
--   phpMyAdmin: select career_roadmap -> Import -> this file
--   or: C:\xampp\mysql\bin\mysql.exe -u root career_roadmap < database_suborna.sql
-- The app also installs it automatically (includes/suborna_db.php), and the admin
-- "DB Lab" page has a Reinstall button. Every statement is safe to run again.
-- Written for MariaDB 10.4 (XAMPP).

USE `career_roadmap`;

-- =====================================================================
-- 1. TABLES (3NF). Keys and constraints are explained in SUBORNA_DATABASE.md
-- =====================================================================

-- [ashasuborna] One row per (student, skill): the student's own skill profile (#45)
-- Many-to-one with users. UNIQUE(user_id, skill_name) stops duplicate skills per student.
CREATE TABLE IF NOT EXISTS `student_skills` (
  `student_skill_id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `skill_name` VARCHAR(150) NOT NULL,
  `skill_level` ENUM('Beginner','Intermediate','Advanced') NOT NULL DEFAULT 'Beginner',
  `added_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`student_skill_id`),
  UNIQUE KEY `uq_student_skill` (`user_id`, `skill_name`),
  KEY `idx_student_skills_name` (`skill_name`),
  CONSTRAINT `fk_student_skills_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_student_skill_name` CHECK (CHAR_LENGTH(TRIM(`skill_name`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- [ashasuborna] Saved (bookmarked) careers: many-to-many link between users and careers (#46)
-- Composite UNIQUE key makes each (student, career) pair appear once.
CREATE TABLE IF NOT EXISTS `saved_careers` (
  `saved_id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `career_id` INT NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `saved_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`saved_id`),
  UNIQUE KEY `uq_saved_career` (`user_id`, `career_id`),
  KEY `idx_saved_careers_career` (`career_id`),
  CONSTRAINT `fk_saved_careers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_saved_careers_career` FOREIGN KEY (`career_id`) REFERENCES `careers` (`career_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- [ashasuborna] Career change history, written only by triggers (#47)
-- No foreign key on career_id on purpose: the history must stay after a career is deleted.
CREATE TABLE IF NOT EXISTS `career_audit` (
  `audit_id` INT NOT NULL AUTO_INCREMENT,
  `career_id` INT NOT NULL,
  `action` ENUM('INSERT','UPDATE','DELETE') NOT NULL,
  `old_name` VARCHAR(150) DEFAULT NULL,
  `new_name` VARCHAR(150) DEFAULT NULL,
  `old_demand` VARCHAR(10) DEFAULT NULL,
  `new_demand` VARCHAR(10) DEFAULT NULL,
  `changed_by` VARCHAR(100) DEFAULT NULL,
  `changed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`audit_id`),
  KEY `idx_career_audit_career` (`career_id`, `changed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- 2. INDEXES on existing tables (#48)
-- =====================================================================
-- [ashasuborna] Speeds up the skill-matching JOINs (career_skills.skill_name = student_skills.skill_name)
CREATE INDEX IF NOT EXISTS `idx_career_skills_name` ON `career_skills` (`skill_name`);
-- [ashasuborna] Composite index for the Careers page filters (category + demand)
CREATE INDEX IF NOT EXISTS `idx_careers_category_demand` ON `careers` (`category`, `demand_level`);
-- [ashasuborna] Activity Log lookups by user
CREATE INDEX IF NOT EXISTS `idx_activity_log_user` ON `activity_log` (`user_id`);

-- =====================================================================
-- 3. VIEWS (#49)
-- =====================================================================

-- [ashasuborna] Career overview: LEFT JOIN + GROUP BY + correlated subquery
CREATE OR REPLACE VIEW `v_career_overview` AS
SELECT c.career_id,
       c.career_name,
       COALESCE(c.category, 'Uncategorised') AS category,
       COALESCE(c.demand_level, 'Unknown') AS demand_level,
       COUNT(cs.career_skill_id) AS skill_count,
       (SELECT COUNT(*) FROM saved_careers sc WHERE sc.career_id = c.career_id) AS times_saved
FROM careers c
LEFT JOIN career_skills cs ON cs.career_id = c.career_id
GROUP BY c.career_id, c.career_name, c.category, c.demand_level;

-- [ashasuborna] Skill match of every student against every career: CROSS JOIN + LEFT JOIN + aggregates
CREATE OR REPLACE VIEW `v_student_career_match` AS
SELECT u.user_id,
       u.name AS student_name,
       c.career_id,
       c.career_name,
       COUNT(cs.career_skill_id) AS total_skills,
       COUNT(ss.student_skill_id) AS matched_skills,
       ROUND(100 * COUNT(ss.student_skill_id) / COUNT(cs.career_skill_id)) AS match_percent
FROM users u
CROSS JOIN careers c
JOIN career_skills cs ON cs.career_id = c.career_id
LEFT JOIN student_skills ss ON ss.user_id = u.user_id AND ss.skill_name = cs.skill_name
WHERE u.role = 'student'
GROUP BY u.user_id, u.name, c.career_id, c.career_name;

-- [ashasuborna] Most needed skills: GROUP BY + HAVING-ready counts + scalar subquery
CREATE OR REPLACE VIEW `v_skill_demand` AS
SELECT cs.skill_name,
       COUNT(DISTINCT cs.career_id) AS careers_needing,
       (SELECT COUNT(*) FROM student_skills ss WHERE ss.skill_name = cs.skill_name) AS students_having
FROM career_skills cs
WHERE cs.skill_name IS NOT NULL AND cs.skill_name <> ''
GROUP BY cs.skill_name;

-- [ashasuborna] Login security summary per email: conditional aggregates + CASE (5 fails / 15 min = locked)
CREATE OR REPLACE VIEW `v_login_security` AS
SELECT la.email,
       COUNT(*) AS total_attempts,
       SUM(la.success = 1) AS successful,
       SUM(la.success = 0) AS failed,
       SUM(la.success = 0 AND la.attempted_at > NOW() - INTERVAL 15 MINUTE) AS recent_failed,
       MAX(la.attempted_at) AS last_attempt,
       CASE WHEN SUM(la.success = 0 AND la.attempted_at > NOW() - INTERVAL 15 MINUTE) >= 5
            THEN 'Locked' ELSE 'OK' END AS lock_status
FROM login_attempts la
GROUP BY la.email;

-- =====================================================================
-- 4. STORED FUNCTION (#50)
-- =====================================================================
-- [ashasuborna] Returns a student's match % (0-100) for one career
DROP FUNCTION IF EXISTS `fn_skill_match_percent`;
DELIMITER $$
CREATE FUNCTION `fn_skill_match_percent`(p_user_id INT, p_career_id INT)
RETURNS INT
READS SQL DATA
BEGIN
  DECLARE v_total INT DEFAULT 0;
  DECLARE v_have INT DEFAULT 0;
  SELECT COUNT(*) INTO v_total FROM career_skills WHERE career_id = p_career_id;
  IF v_total = 0 THEN
    RETURN 0;
  END IF;
  SELECT COUNT(*) INTO v_have
  FROM career_skills cs
  JOIN student_skills ss ON ss.skill_name = cs.skill_name AND ss.user_id = p_user_id
  WHERE cs.career_id = p_career_id;
  RETURN ROUND(100 * v_have / v_total);
END$$
DELIMITER ;

-- =====================================================================
-- 5. STORED PROCEDURES (#51)
-- =====================================================================

-- [ashasuborna] Missing skills of a student for a career: NOT EXISTS subquery
DROP PROCEDURE IF EXISTS `sp_student_skill_gap`;
DELIMITER $$
CREATE PROCEDURE `sp_student_skill_gap`(IN p_user_id INT, IN p_career_id INT)
READS SQL DATA
BEGIN
  SELECT cs.skill_name, COALESCE(cs.importance, 'Required') AS importance
  FROM career_skills cs
  WHERE cs.career_id = p_career_id
    AND NOT EXISTS (SELECT 1 FROM student_skills ss
                    WHERE ss.user_id = p_user_id AND ss.skill_name = cs.skill_name)
  ORDER BY cs.skill_name;
END$$
DELIMITER ;

-- [ashasuborna] Best matching careers for a student, read from the v_student_career_match view
DROP PROCEDURE IF EXISTS `sp_top_matching_careers`;
DELIMITER $$
CREATE PROCEDURE `sp_top_matching_careers`(IN p_user_id INT, IN p_limit INT)
READS SQL DATA
BEGIN
  SELECT m.career_id, m.career_name, m.matched_skills, m.total_skills, m.match_percent,
         EXISTS (SELECT 1 FROM saved_careers sc
                 WHERE sc.user_id = p_user_id AND sc.career_id = m.career_id) AS is_saved
  FROM v_student_career_match m
  WHERE m.user_id = p_user_id
  ORDER BY m.match_percent DESC, m.matched_skills DESC, m.career_name
  LIMIT p_limit;
END$$
DELIMITER ;

-- [ashasuborna] Careers per category with a grand total row: GROUP BY ... WITH ROLLUP
DROP PROCEDURE IF EXISTS `sp_category_report`;
DELIMITER $$
CREATE PROCEDURE `sp_category_report`()
READS SQL DATA
BEGIN
  SELECT COALESCE(category, 'ALL CATEGORIES') AS category,
         COUNT(*) AS careers,
         SUM(demand_level = 'High') AS high_demand,
         SUM(skill_count) AS skills,
         SUM(times_saved) AS times_saved
  FROM v_career_overview
  GROUP BY category WITH ROLLUP;
END$$
DELIMITER ;

-- [ashasuborna] Unlock a login inside a TRANSACTION: delete failed attempts + write the log, or roll back both
DROP PROCEDURE IF EXISTS `sp_unlock_login`;
DELIMITER $$
CREATE PROCEDURE `sp_unlock_login`(IN p_email VARCHAR(150), IN p_admin VARCHAR(100), OUT p_removed INT)
MODIFIES SQL DATA
BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;
  START TRANSACTION;
    DELETE FROM login_attempts WHERE email = LOWER(TRIM(p_email)) AND success = 0;
    SET p_removed = ROW_COUNT();
    IF p_removed > 0 THEN
      INSERT INTO activity_log (user_name, action, details)
      VALUES (p_admin, 'login_unlocked', CONCAT('Admin unlocked login for ', LOWER(TRIM(p_email)), ' (sp_unlock_login)'));
    END IF;
  COMMIT;
END$$
DELIMITER ;

-- =====================================================================
-- 6. TRIGGERS (#52)
-- =====================================================================

-- [ashasuborna] BEFORE INSERT: trims the skill name and rejects a blank one with SIGNAL
DROP TRIGGER IF EXISTS `trg_student_skills_bi`;
DELIMITER $$
CREATE TRIGGER `trg_student_skills_bi` BEFORE INSERT ON `student_skills`
FOR EACH ROW
BEGIN
  SET NEW.skill_name = TRIM(NEW.skill_name);
  IF NEW.skill_name = '' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Skill name cannot be empty (trg_student_skills_bi)';
  END IF;
END$$
DELIMITER ;

-- [ashasuborna] AFTER INSERT/UPDATE/DELETE on careers: write the change into career_audit
DROP TRIGGER IF EXISTS `trg_careers_ai`;
DELIMITER $$
CREATE TRIGGER `trg_careers_ai` AFTER INSERT ON `careers`
FOR EACH ROW
BEGIN
  INSERT INTO career_audit (career_id, action, new_name, new_demand, changed_by)
  VALUES (NEW.career_id, 'INSERT', NEW.career_name, NEW.demand_level, @app_user);
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS `trg_careers_au`;
DELIMITER $$
CREATE TRIGGER `trg_careers_au` AFTER UPDATE ON `careers`
FOR EACH ROW
BEGIN
  IF NOT (OLD.career_name <=> NEW.career_name) OR NOT (OLD.demand_level <=> NEW.demand_level)
     OR NOT (OLD.category <=> NEW.category) OR NOT (OLD.description <=> NEW.description) THEN
    INSERT INTO career_audit (career_id, action, old_name, new_name, old_demand, new_demand, changed_by)
    VALUES (NEW.career_id, 'UPDATE', OLD.career_name, NEW.career_name, OLD.demand_level, NEW.demand_level, @app_user);
  END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS `trg_careers_ad`;
DELIMITER $$
CREATE TRIGGER `trg_careers_ad` AFTER DELETE ON `careers`
FOR EACH ROW
BEGIN
  INSERT INTO career_audit (career_id, action, old_name, old_demand, changed_by)
  VALUES (OLD.career_id, 'DELETE', OLD.career_name, OLD.demand_level, @app_user);
END$$
DELIMITER ;

-- [ashasuborna] AFTER INSERT on saved_careers: adds an Activity Log entry automatically
DROP TRIGGER IF EXISTS `trg_saved_careers_ai`;
DELIMITER $$
CREATE TRIGGER `trg_saved_careers_ai` AFTER INSERT ON `saved_careers`
FOR EACH ROW
BEGIN
  INSERT INTO activity_log (user_id, user_name, action, details)
  SELECT u.user_id, u.name, 'career_saved', CONCAT('Saved career: ', c.career_name)
  FROM users u JOIN careers c ON c.career_id = NEW.career_id
  WHERE u.user_id = NEW.user_id;
END$$
DELIMITER ;
