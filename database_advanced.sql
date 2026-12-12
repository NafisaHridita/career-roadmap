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

-- =====================================================================
-- 7. LEARNING PLAN, CAREER COMPARE, STUDENT INSIGHTS (#57-#60)
-- =====================================================================

-- [ashasuborna] Learning goals: one row per skill a student plans to learn (#57)
-- Two FKs (users, careers), UNIQUE(user_id, skill_name), ENUM status, CHECK keeps completed_at consistent.
CREATE TABLE IF NOT EXISTS `skill_goals` (
  `goal_id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `career_id` INT NOT NULL,
  `skill_name` VARCHAR(150) NOT NULL,
  `status` ENUM('todo','doing','done') NOT NULL DEFAULT 'todo',
  `target_date` DATE DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`goal_id`),
  UNIQUE KEY `uq_goal_skill` (`user_id`, `skill_name`),
  KEY `idx_goals_user_status` (`user_id`, `status`),
  KEY `idx_goals_career` (`career_id`),
  CONSTRAINT `fk_goals_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_goals_career` FOREIGN KEY (`career_id`) REFERENCES `careers` (`career_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_goal_completed` CHECK (`status` = 'done' OR `completed_at` IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- [ashasuborna] Goal progress per student and career: conditional aggregates (#58)
CREATE OR REPLACE VIEW `v_goal_progress` AS
SELECT g.user_id,
       g.career_id,
       c.career_name,
       COUNT(*) AS total_goals,
       SUM(g.status = 'todo') AS todo,
       SUM(g.status = 'doing') AS doing,
       SUM(g.status = 'done') AS done,
       ROUND(100 * SUM(g.status = 'done') / COUNT(*)) AS percent_done,
       MIN(CASE WHEN g.status <> 'done' THEN g.target_date END) AS next_deadline
FROM skill_goals g
JOIN careers c ON c.career_id = g.career_id
GROUP BY g.user_id, g.career_id, c.career_name;

-- [ashasuborna] One row per student for the admin Student Insights page: LEFT JOINs to derived tables + scalar subqueries (#60)
CREATE OR REPLACE VIEW `v_student_leaderboard` AS
SELECT u.user_id,
       u.name,
       u.email,
       COALESCE(sk.skills, 0) AS skills,
       COALESCE(sv.saved, 0) AS saved_careers,
       COALESCE(gl.goals_done, 0) AS goals_done,
       COALESCE(gl.goals_total, 0) AS goals_total,
       (SELECT MAX(m.match_percent) FROM v_student_career_match m WHERE m.user_id = u.user_id) AS best_match,
       (SELECT MAX(a.created_at) FROM activity_log a WHERE a.user_id = u.user_id) AS last_active,
       COALESCE(sk.skills, 0) * 2 + COALESCE(gl.goals_done, 0) * 3 + COALESCE(sv.saved, 0) AS progress_score
FROM users u
LEFT JOIN (SELECT user_id, COUNT(*) AS skills FROM student_skills GROUP BY user_id) sk ON sk.user_id = u.user_id
LEFT JOIN (SELECT user_id, COUNT(*) AS saved FROM saved_careers GROUP BY user_id) sv ON sv.user_id = u.user_id
LEFT JOIN (SELECT user_id, SUM(status = 'done') AS goals_done, COUNT(*) AS goals_total FROM skill_goals GROUP BY user_id) gl ON gl.user_id = u.user_id
WHERE u.role = 'student';

-- [ashasuborna] Creates goals from the missing skills: INSERT ... SELECT with NOT EXISTS, OUT parameter (#57)
DROP PROCEDURE IF EXISTS `sp_plan_goals`;
DELIMITER $$
CREATE PROCEDURE `sp_plan_goals`(IN p_user_id INT, IN p_career_id INT, IN p_weeks INT, OUT p_added INT)
MODIFIES SQL DATA
BEGIN
  INSERT IGNORE INTO skill_goals (user_id, career_id, skill_name, target_date)
  SELECT p_user_id, cs.career_id, cs.skill_name, CURDATE() + INTERVAL GREATEST(1, p_weeks) WEEK
  FROM career_skills cs
  WHERE cs.career_id = p_career_id
    AND cs.skill_name IS NOT NULL AND cs.skill_name <> ''
    AND NOT EXISTS (SELECT 1 FROM student_skills ss
                    WHERE ss.user_id = p_user_id AND ss.skill_name = cs.skill_name);
  SET p_added = ROW_COUNT();
END$$
DELIMITER ;

-- [ashasuborna] Side-by-side skills of two careers. MariaDB has no FULL OUTER JOIN, so it is built
-- from LEFT JOIN UNION RIGHT-side LEFT JOIN; a self-join of career_skills finds the shared skills (#59)
DROP PROCEDURE IF EXISTS `sp_compare_careers`;
DELIMITER $$
CREATE PROCEDURE `sp_compare_careers`(IN p_user_id INT, IN p_career_a INT, IN p_career_b INT)
READS SQL DATA
BEGIN
  SELECT x.skill_name,
         MAX(x.in_a) AS in_a,
         MAX(x.in_b) AS in_b,
         EXISTS (SELECT 1 FROM student_skills ss WHERE ss.user_id = p_user_id AND ss.skill_name = x.skill_name) AS you_have
  FROM (
    SELECT a.skill_name, 1 AS in_a, IF(b.career_skill_id IS NULL, 0, 1) AS in_b
    FROM career_skills a
    LEFT JOIN career_skills b ON b.career_id = p_career_b AND b.skill_name = a.skill_name
    WHERE a.career_id = p_career_a
    UNION
    SELECT b.skill_name, IF(a.career_skill_id IS NULL, 0, 1) AS in_a, 1 AS in_b
    FROM career_skills b
    LEFT JOIN career_skills a ON a.career_id = p_career_a AND a.skill_name = b.skill_name
    WHERE b.career_id = p_career_b
  ) x
  GROUP BY x.skill_name
  ORDER BY (MAX(x.in_a) + MAX(x.in_b)) DESC, x.skill_name;
END$$
DELIMITER ;

-- [ashasuborna] BEFORE UPDATE: stamps completed_at when a goal becomes done, clears it otherwise (#57)
DROP TRIGGER IF EXISTS `trg_skill_goals_bu`;
DELIMITER $$
CREATE TRIGGER `trg_skill_goals_bu` BEFORE UPDATE ON `skill_goals`
FOR EACH ROW
BEGIN
  IF NEW.status = 'done' AND OLD.status <> 'done' THEN
    SET NEW.completed_at = NOW();
  ELSEIF NEW.status <> 'done' THEN
    SET NEW.completed_at = NULL;
  END IF;
END$$
DELIMITER ;

-- [ashasuborna] AFTER UPDATE: a finished goal is added to the student's skill profile automatically (#57)
DROP TRIGGER IF EXISTS `trg_skill_goals_au`;
DELIMITER $$
CREATE TRIGGER `trg_skill_goals_au` AFTER UPDATE ON `skill_goals`
FOR EACH ROW
BEGIN
  IF NEW.status = 'done' AND OLD.status <> 'done' THEN
    INSERT INTO student_skills (user_id, skill_name, skill_level)
    VALUES (NEW.user_id, NEW.skill_name, 'Beginner')
    ON DUPLICATE KEY UPDATE skill_level = skill_level;
    INSERT INTO activity_log (user_id, user_name, action, details)
    SELECT u.user_id, u.name, 'goal_done', CONCAT('Finished learning goal: ', NEW.skill_name)
    FROM users u WHERE u.user_id = NEW.user_id;
  END IF;
END$$
DELIMITER ;
