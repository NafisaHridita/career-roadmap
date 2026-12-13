-- =====================================================================
-- CareerRoadmap: queries, subqueries and tables
-- ---------------------------------------------------------------------
-- These are the same SQL statements the PHP pages run, copied out so
-- they can be run and studied in phpMyAdmin. The PHP code uses
-- prepared statements with "?"; here the "?" values are replaced by
-- @variables, set at the top of the file or of the part that uses them.
--
-- How to run:
--   phpMyAdmin -> career_roadmap -> SQL tab -> paste one section -> Go
--   or: C:\xampp\mysql\bin\mysql -u root career_roadmap < database_queries1.sql
--
-- Safe to run: every INSERT / UPDATE / DELETE is inside
-- START TRANSACTION ... ROLLBACK, so no data is changed.
--
-- Guide: docs/QUERIES_GUIDE.md
--
-- Order: 1. Queries (B - H)  2. Subqueries (I)  3. Tables (A, J)
--
-- Where each marking point is in this file
--   CRUD   Create : B3, B6, C2, C3, G3, H3, H4, H5
--          Read   : B1, C1, C4, C5, C6, C7, D2, E5, F1, G1, G2, H3
--          Update : C2, C6, H2, H3
--          Delete : B3, B5, C3, C6, D3
--   Joins          : A8 (JOIN), D2, D3, D4 (LEFT JOIN), E2 (JOIN), F3 (LEFT JOIN)
--   Subqueries     : PART I
--   Aggregates     : B2, B4, C5, D1, E1 - E7, F2, F3
--                    (COUNT, COUNT DISTINCT, MAX, GROUP BY, HAVING)
--   Transaction    : C6
--   Views / triggers / procedures: not used by these features
--   Tables, keys, constraints, relationships, normalization .. PART A, PART J
-- =====================================================================

-- Sample values used below
SET @email     = 'student1@test.com';
SET @ip        = '127.0.0.1';
SET @days      = 14;            -- Reports period: 7, 14 or 30
SET @lock_min  = 15;            -- LOGIN_LOCK_MINUTES
SET @max_fail  = 5;             -- LOGIN_MAX_FAILURES
SET @search    = '%SQL%';       -- search box text wrapped in % %
SET @career_id = 4;             -- any career_id from your careers table



-- #####################################################################
-- 1. QUERIES (PART B - H)
-- #####################################################################

-- =====================================================================
-- PART B. LOGIN AND SECURITY        login.php, includes/admin_tools.php
-- =====================================================================

-- B1 (#5, #7) Login: find the account by email.
--     PHP then checks the password with password_verify().
--     Wrong email and wrong password show the same message (#7).
SELECT user_id, name, email, role, account_status
FROM users
WHERE email = @email;

-- B2 (#6) Lockout check: failed attempts in the last 15 minutes
--     and seconds left until the lock ends.
SELECT COUNT(*) AS failures,
       TIMESTAMPDIFF(SECOND, NOW(), MAX(attempted_at) + INTERVAL @lock_min MINUTE) AS seconds_left
FROM login_attempts
WHERE email = @email
  AND ip_address = @ip
  AND success = 0
  AND attempted_at > NOW() - INTERVAL @lock_min MINUTE;

-- B3 (#6) Record attempts, and clear old failures after a good login.
START TRANSACTION;
INSERT INTO login_attempts (email, ip_address, success) VALUES (@email, @ip, 0);   -- wrong password
DELETE FROM login_attempts WHERE email = @email AND ip_address = @ip AND success = 0; -- after success
INSERT INTO login_attempts (email, ip_address, success) VALUES (@email, @ip, 1);   -- good login
ROLLBACK;

-- B4 (#23) Locked right now: GROUP BY + HAVING.
SELECT email, ip_address, COUNT(*) AS failures, MAX(attempted_at) AS last_attempt
FROM login_attempts
WHERE success = 0
  AND attempted_at > NOW() - INTERVAL @lock_min MINUTE
GROUP BY email, ip_address
HAVING COUNT(*) >= @max_fail
ORDER BY last_attempt DESC;

-- B5 (#23) Unlock button: remove the failed attempts of one email.
START TRANSACTION;
DELETE FROM login_attempts WHERE email = @email AND success = 0;
SELECT ROW_COUNT() AS rows_removed;
ROLLBACK;

-- B6 (#1) Every event is written to the activity log (logActivity()).
START TRANSACTION;
INSERT INTO activity_log (user_id, user_name, action, details, ip_address)
VALUES (NULL, 'New Student', 'register', 'New registration: new@test.com', @ip);
ROLLBACK;


-- =====================================================================
-- PART C. CAREER MANAGEMENT        admin/careers.php, module_helpers.php
-- =====================================================================

-- C1 (#13) Duplicate check: same name in any letter case,
--     but not the career that is being edited (career_id <> ?).
SET @new_name = 'data analyst';
SET @editing_id = 0;               -- 0 when adding a new career
SELECT career_id, career_name
FROM careers
WHERE LOWER(career_name) = LOWER(@new_name)
  AND career_id <> @editing_id
LIMIT 1;

-- C2 (#16) Add and edit a career with category and demand.
START TRANSACTION;
INSERT INTO careers (career_name, description, required_skills, category, demand_level)
VALUES ('Test Career', 'Demo only', 'Python\nSQL\nGit', 'Technology', 'High');
SET @test_id = LAST_INSERT_ID();
UPDATE careers
SET career_name = 'Test Career 2', description = 'Edited', required_skills = 'Python\nSQL',
    category = 'Technology', demand_level = 'Medium'
WHERE career_id = @test_id;
SELECT * FROM careers WHERE career_id = @test_id;
ROLLBACK;

-- C3 (#10) Skill rows: delete the old rows, insert one row per skill.
START TRANSACTION;
DELETE FROM career_skills WHERE career_id = @career_id;
INSERT INTO career_skills (career_id, skill_name, importance) VALUES (@career_id, 'SQL', 'required');
INSERT INTO career_skills (career_id, skill_name, importance) VALUES (@career_id, 'Excel', 'required');
SELECT * FROM career_skills WHERE career_id = @career_id;
ROLLBACK;

-- C4 (#14, #16) Search in three columns + category and demand filter.
SELECT career_id, career_name, category, demand_level
FROM careers
WHERE (career_name LIKE @search OR description LIKE @search OR required_skills LIKE @search)
  AND category = 'Technology'
  AND demand_level = 'High'
ORDER BY career_name;

-- C5 (#15) Totals at the top of the page.
SELECT COUNT(*) AS careers FROM careers;
--     Skill total: PHP splits each list and adds the counts.
SELECT required_skills FROM careers;

-- C6 (#12) Safe delete: three steps in ONE transaction.
--     The name is read first, for the "Career deleted" log line.
--     Child rows first, so the foreign key allows the delete.
--     The page runs COMMIT; here we ROLLBACK so nothing is lost.
SELECT career_name FROM careers WHERE career_id = @career_id;
START TRANSACTION;
DELETE FROM career_skills WHERE career_id = @career_id;
UPDATE ai_recommendations SET career_id = NULL WHERE career_id = @career_id;
DELETE FROM careers WHERE career_id = @career_id;
SELECT COUNT(*) AS careers_inside_transaction FROM careers;
ROLLBACK;
SELECT COUNT(*) AS careers_after_rollback FROM careers;

-- C7 (#17) Careers CSV export.
SELECT career_id, career_name, category, demand_level, description, required_skills, created_at
FROM careers
ORDER BY career_name;


-- =====================================================================
-- PART D. AI RECOMMENDATIONS (ADMIN)          admin/recommendations.php
-- =====================================================================

-- D1 (#18) Summary: total results, how many students, latest date.
SELECT COUNT(*) AS total,
       COUNT(DISTINCT user_id) AS students,
       MAX(created_at) AS latest
FROM career_recommendations;

-- D2 (#19) Search by student name, email or career (LEFT JOIN).
SET @q = '%Test%';
SELECT r.recommendation_id, u.name, u.email, r.created_at
FROM career_recommendations r
LEFT JOIN users u ON u.user_id = r.user_id
WHERE u.name LIKE @q OR u.email LIKE @q OR r.result_text LIKE @q
ORDER BY r.created_at DESC, r.recommendation_id DESC;

-- D3 (#20) Delete one result (name is read first for the log).
START TRANSACTION;
SELECT u.name
FROM career_recommendations r
LEFT JOIN users u ON u.user_id = r.user_id
ORDER BY r.recommendation_id LIMIT 1;
DELETE FROM career_recommendations ORDER BY recommendation_id LIMIT 1;
ROLLBACK;

-- D4 (#21) AI results CSV export.
SELECT r.recommendation_id, u.name, u.email, r.created_at
FROM career_recommendations r
LEFT JOIN users u ON u.user_id = r.user_id
ORDER BY r.created_at DESC;


-- =====================================================================
-- PART E. REPORTS (#22)                               admin/reports.php
-- =====================================================================

-- E1 Headline cards: one COUNT per card.
SELECT COUNT(*) AS approved_students FROM users WHERE role = 'student' AND account_status = 'approved';
SELECT COUNT(*) AS pending_students  FROM users WHERE role = 'student' AND account_status = 'pending';
SELECT COUNT(*) AS admins            FROM users WHERE role = 'admin';
SELECT COUNT(*) AS careers           FROM careers;
SELECT COUNT(*) AS skills            FROM career_skills;
SELECT COUNT(*) AS ai_results        FROM career_recommendations;

-- E2 Students who took the quiz: COUNT DISTINCT + JOIN.
SELECT COUNT(DISTINCT r.user_id) AS quiz_students
FROM career_recommendations r
JOIN users u ON u.user_id = r.user_id
WHERE u.role = 'student';

-- E3 Logins and failed logins in the chosen period: INTERVAL.
SELECT COUNT(*) AS logins
FROM activity_log
WHERE action = 'login_success' AND created_at > NOW() - INTERVAL @days DAY;

SELECT COUNT(*) AS failed_logins
FROM activity_log
WHERE action IN ('login_failed', 'login_locked', 'login_blocked')
  AND created_at > NOW() - INTERVAL @days DAY;

-- E4 Daily charts: GROUP BY DATE().
--     Today's date comes from the database, so the chart days match it.
SELECT CURDATE() AS today;

SELECT DATE(created_at) AS day, COUNT(*) AS signups
FROM users
WHERE role = 'student' AND created_at > CURDATE() - INTERVAL @days DAY
GROUP BY day;

SELECT DATE(created_at) AS day, COUNT(*) AS quizzes
FROM career_recommendations
WHERE created_at > CURDATE() - INTERVAL @days DAY
GROUP BY day;

-- E5 Most recommended careers: LIKE per career name.
--     First the list of names, then one COUNT for each name.
SELECT career_name FROM careers ORDER BY career_name;

SELECT COUNT(*) AS results_mentioning_data_analyst
FROM career_recommendations
WHERE result_text LIKE '%Data Analyst%';

-- E6 Careers by category and by demand: COALESCE + NULLIF + GROUP BY.
SELECT COALESCE(NULLIF(category, ''), 'Not set') AS cat, COUNT(*) AS careers
FROM careers
GROUP BY cat
ORDER BY careers DESC, cat;

SELECT COALESCE(demand_level, 'Not set') AS demand, COUNT(*) AS careers
FROM careers
GROUP BY demand;

-- E7 Skills needed by the most careers: GROUP BY + HAVING + LIMIT.
SELECT skill_name, COUNT(DISTINCT career_id) AS careers
FROM career_skills
GROUP BY skill_name
HAVING careers > 0
ORDER BY careers DESC, skill_name
LIMIT 8;

-- E8 "Generated at" time under the report title.
SELECT DATE_FORMAT(NOW(), '%e %b %Y, %l:%i %p') AS generated_at;


-- =====================================================================
-- PART F. ACTIVITY LOG (#23) AND CSV (#24)   activity.php, export.php
-- =====================================================================

-- F1 Filter by action + search, newest first.
SELECT created_at, user_name, action, details, ip_address
FROM activity_log
WHERE action = 'login_failed'
  AND (user_name LIKE '%%' OR details LIKE '%%')
ORDER BY log_id DESC
LIMIT 200;

-- F2 Pills at the top: events today, failed logins today.
SELECT COUNT(*) AS events_today FROM activity_log WHERE created_at >= CURDATE();
SELECT COUNT(*) AS failed_today
FROM activity_log
WHERE created_at >= CURDATE()
  AND action IN ('login_failed', 'login_locked', 'login_blocked');

-- F3 Students CSV: LEFT JOIN + GROUP BY (students with 0 results stay in the list).
SELECT u.user_id, u.name, u.email, u.account_status, u.created_at,
       COUNT(r.recommendation_id) AS saved_ai_results
FROM users u
LEFT JOIN career_recommendations r ON r.user_id = u.user_id
WHERE u.role = 'student'
GROUP BY u.user_id
ORDER BY u.user_id DESC;


-- =====================================================================
-- PART G. STUDENT SIDE: SKILL GAP (#26) AND AI CATALOG (#30)
-- =====================================================================

-- G1 (#26) Careers for the Skill Gap page. The match % is worked
--     out in PHP (array_diff), not in SQL.
SELECT career_id, career_name, required_skills
FROM careers
ORDER BY career_name;

-- G2 (#30) Career catalog sent to the AI after the quiz.
SELECT career_name, description, required_skills
FROM careers
ORDER BY career_name;

-- G3 (#30) The AI result is saved for the student.
SELECT user_id INTO @student_id FROM users WHERE role = 'student' ORDER BY user_id LIMIT 1;
START TRANSACTION;
INSERT INTO career_recommendations (user_id, result_text) VALUES (@student_id, 'demo result');
ROLLBACK;


-- =====================================================================
-- PART H. FIRST-TIME SETUP (#40)                        tools/setup.php
-- =====================================================================

-- H1 Setup only adds data that is missing, so it is safe to run again.
SELECT COUNT(*) AS admins  FROM users     WHERE role = 'admin';
SELECT COUNT(*) AS careers FROM careers;
SELECT COUNT(*) AS approved_questions FROM questions WHERE status = 'approved';

-- H2 Fill category and demand only where they are still empty.
START TRANSACTION;
UPDATE careers
SET category = 'Data & Analytics', demand_level = 'High'
WHERE career_name = 'Data Analyst' AND (category IS NULL OR category = '');
SELECT ROW_COUNT() AS rows_filled;
ROLLBACK;

-- H3 Admin account: if the email exists, promote it to admin (keeps its
--     user_id); if not, create a new admin. PHP stores a password_hash().
SET @admin_email = 'setup-demo@test.com';
SET @admin_hash  = '$2y$10$demo.hash.only.for.this.example.not.a.real.password';
SELECT user_id FROM users WHERE email = @admin_email LIMIT 1;
START TRANSACTION;
INSERT INTO users (name, email, password, role, account_status)
VALUES ('Setup Admin', @admin_email, @admin_hash, 'admin', 'approved');
SET @admin_id = LAST_INSERT_ID();
UPDATE users SET name = 'Setup Admin', password = @admin_hash, role = 'admin', account_status = 'approved'
WHERE user_id = @admin_id;
ROLLBACK;

-- H4 Sample careers, added only when the careers table is empty.
--     Each career's skills are then saved as rows (C3).
START TRANSACTION;
INSERT INTO careers (career_name, description, required_skills)
VALUES ('Setup Demo Career', 'Added by setup.', 'Planning\nCommunication');
ROLLBACK;

-- H5 Sample quiz questions with four options (A - D), added only when
--     there are no approved questions.
START TRANSACTION;
INSERT INTO questions (question_text, category, status)
VALUES ('How do you prefer to work?', 'Work style', 'approved');
SET @question_id = LAST_INSERT_ID();
INSERT INTO options (option_label, question_id, option_text, score_value, category)
VALUES ('A', @question_id, 'Alone, focused on details', 0, 'Work style');
ROLLBACK;



-- #####################################################################
-- 2. SUBQUERIES (PART I)
-- #####################################################################

-- =====================================================================
-- PART I. SUBQUERIES
-- =====================================================================

-- I1 Scalar subquery in WHERE: careers that need more skills than average.
SELECT c.career_name, COUNT(cs.skill_name) AS skills
FROM careers c
JOIN career_skills cs ON cs.career_id = c.career_id
GROUP BY c.career_id, c.career_name
HAVING skills > (SELECT AVG(n) FROM (SELECT COUNT(*) AS n FROM career_skills GROUP BY career_id) t)
ORDER BY skills DESC;

-- I2 IN subquery: careers that need SQL.
SELECT career_name
FROM careers
WHERE career_id IN (SELECT career_id FROM career_skills WHERE skill_name = 'SQL');

-- I3 NOT EXISTS subquery: students who never got an AI result.
SELECT u.name, u.email
FROM users u
WHERE u.role = 'student'
  AND NOT EXISTS (SELECT 1 FROM career_recommendations r WHERE r.user_id = u.user_id);

-- I4 Correlated subquery in SELECT: skills of each career.
SELECT c.career_name,
       (SELECT COUNT(*) FROM career_skills cs WHERE cs.career_id = c.career_id) AS skills
FROM careers c
ORDER BY skills DESC, c.career_name;

-- I5 Derived table (subquery in FROM): emails with the most failed logins.
SELECT t.email, t.failures
FROM (SELECT email, COUNT(*) AS failures
      FROM login_attempts
      WHERE success = 0
      GROUP BY email) AS t
ORDER BY t.failures DESC
LIMIT 5;




-- #####################################################################
-- 3. TABLES (PART A, PART J)
-- #####################################################################

-- =====================================================================
-- PART A. TABLES, KEYS, CONSTRAINTS, RELATIONSHIPS, NORMALIZATION
--                                          database.sql, admin_tools.php
-- =====================================================================
-- Tables
--   New tables      : login_attempts (A1), activity_log (A2)
--   Columns added   : careers.category, careers.demand_level (A4)
--   Tables used     : careers, career_skills, career_recommendations, users,
--                     ai_recommendations (all 7 tables: PART J)
--   Setup only      : questions, options (H1, H5; defined in database.sql)
-- =====================================================================

-- A1 (#6, #37) Login attempts table, used by the lockout.
--     PRIMARY KEY attempt_id. INDEX (email, attempted_at) makes the
--     lockout COUNT fast. IF NOT EXISTS: safe to run again, an existing
--     table is left as it is.
CREATE TABLE IF NOT EXISTS login_attempts (
  attempt_id   INT AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(150) NOT NULL,
  ip_address   VARCHAR(45)  NOT NULL,
  success      TINYINT(1)   NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SHOW CREATE TABLE login_attempts;

-- A2 (#1, #23, #38) Activity log table. PRIMARY KEY log_id.
--     INDEX on created_at and action help the Reports counts and the
--     Activity Log filter. user_id has no foreign key on purpose: the
--     log keeps its history even after a user is deleted.
CREATE TABLE IF NOT EXISTS activity_log (
  log_id     INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NULL,
  user_name  VARCHAR(100) NULL,
  action     VARCHAR(60)  NOT NULL,
  details    VARCHAR(255) NULL,
  ip_address VARCHAR(45)  NULL,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (created_at),
  INDEX (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SHOW CREATE TABLE activity_log;

-- A3 (#10, #38) One row per required skill of a career.
--     PRIMARY KEY career_skill_id, FOREIGN KEY career_id -> careers.
--     PHP checks the table exists before saving skill rows (C3).
SHOW TABLES LIKE 'career_skills';
SHOW CREATE TABLE career_skills;

-- A4 (#16, #39) Columns added to careers.
--     demand_level is an ENUM, so only High / Medium / Low are allowed.
--     PHP runs the ALTER only when SHOW COLUMNS returns no row.
SHOW COLUMNS FROM careers LIKE 'category';
SHOW COLUMNS FROM careers LIKE 'demand_level';
-- ALTER TABLE careers ADD COLUMN category VARCHAR(60) NULL;
-- ALTER TABLE careers ADD COLUMN demand_level ENUM('High','Medium','Low') NULL;

--     users.created_at is needed by the Reports sign-up chart (E4).
SHOW COLUMNS FROM users LIKE 'created_at';
-- Run only if users.created_at is missing:
-- ALTER TABLE users ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;

-- A5 Keys and constraints of the tables these features use.
SELECT TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('users', 'careers', 'career_skills', 'career_recommendations',
                     'ai_recommendations', 'login_attempts', 'activity_log')
ORDER BY TABLE_NAME, CONSTRAINT_TYPE;

-- A6 Relationships (foreign keys).
--     careers 1 ---- N career_skills        (career_skills.career_id)
--     careers 1 ---- N ai_recommendations   (ai_recommendations.career_id,
--                                            set to NULL by the safe delete C6)
--     users   1 ---- N career_recommendations (joined in D2, E2, F3)
--     users   1 ---- N activity_log          (logical link by user_id, no FK)
SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND REFERENCED_TABLE_NAME IN ('careers', 'users')
  AND TABLE_NAME IN ('career_skills', 'ai_recommendations', 'career_recommendations');

-- A7 Indexes used by the lockout and the reports.
SHOW INDEX FROM login_attempts;

-- A8 Why it is normalized
--   1NF  Every column holds one value. Skills are not kept as one comma
--        list for searching and counting: each skill is its own row in
--        career_skills (C3), so it can be joined, counted and searched.
--   2NF  Every table has a single-column primary key (attempt_id,
--        log_id, career_skill_id, career_id), so no column can depend on
--        only part of the key.
--   3NF  Non-key columns depend only on the key. Login attempts and log
--        events are kept in their own tables instead of extra columns in
--        users, and a career's skills are not repeated inside other
--        tables: they are joined by career_id when needed.
--   Proof: one career, many skill rows, linked by the foreign key.
SELECT c.career_name, cs.skill_name
FROM careers c
JOIN career_skills cs ON cs.career_id = c.career_id
WHERE c.career_id = @career_id;


/* --------------------------------------------------------------------------
   J. Tables used by these features
   Fresh installs: import database.sql first. Each CREATE TABLE uses
   IF NOT EXISTS, so running it again leaves an existing table unchanged.
   New tables: login_attempts, activity_log.
   Columns added: careers.category, careers.demand_level.
   -------------------------------------------------------------------------- */

-- 1. Accounts. Login (B1), Reports (E) and the students CSV (F3) read it.
CREATE TABLE IF NOT EXISTS users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role VARCHAR(20) DEFAULT 'student',
  account_status ENUM('pending','approved') NOT NULL DEFAULT 'approved',
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Careers. Add, edit, delete, search and CSV (C1 - C7).
CREATE TABLE IF NOT EXISTS careers (
  career_id INT AUTO_INCREMENT PRIMARY KEY,
  career_name VARCHAR(150) NOT NULL,
  description TEXT NULL,
  required_skills TEXT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  category VARCHAR(60) NULL,
  demand_level ENUM('High','Medium','Low') NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Run only if careers.category is missing:
-- ALTER TABLE careers ADD COLUMN category VARCHAR(60) NULL;

-- Run only if careers.demand_level is missing:
-- ALTER TABLE careers ADD COLUMN demand_level ENUM('High','Medium','Low') NULL;

-- 3. One row per required skill of a career (C3, E7, A8).
CREATE TABLE IF NOT EXISTS career_skills (
  career_skill_id INT AUTO_INCREMENT PRIMARY KEY,
  career_id INT NULL,
  skill_name VARCHAR(150) NULL,
  importance VARCHAR(50) NULL,
  INDEX (career_id),
  CONSTRAINT career_skills_ibfk_1 FOREIGN KEY (career_id) REFERENCES careers(career_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Saved AI results. Summary, search, delete and CSV (D1 - D4, G3).
CREATE TABLE IF NOT EXISTS career_recommendations (
  recommendation_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  result_text MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id),
  INDEX (created_at),
  CONSTRAINT career_recommendations_user_fk FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Older AI table. The safe career delete (C6) sets career_id to NULL here.
CREATE TABLE IF NOT EXISTS ai_recommendations (
  recommendation_id INT AUTO_INCREMENT PRIMARY KEY,
  assessment_id INT NULL,
  career_id INT NULL,
  ai_explanation TEXT NULL,
  skill_gap TEXT NULL,
  learning_roadmap TEXT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (assessment_id),
  INDEX (career_id),
  CONSTRAINT ai_recommendations_ibfk_1 FOREIGN KEY (assessment_id) REFERENCES assessments(assessment_id),
  CONSTRAINT ai_recommendations_ibfk_2 FOREIGN KEY (career_id) REFERENCES careers(career_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Login attempts. Lockout and unlock (B2 - B5). New table.
CREATE TABLE IF NOT EXISTS login_attempts (
  attempt_id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(150) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Activity log. Log, filter, counts and CSV (B6, E3, F1, F2). New table.
--    user_id has no foreign key, so the log stays after a user is deleted.
CREATE TABLE IF NOT EXISTS activity_log (
  log_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  user_name VARCHAR(100) NULL,
  action VARCHAR(60) NOT NULL,
  details VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (created_at),
  INDEX (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- End of file
