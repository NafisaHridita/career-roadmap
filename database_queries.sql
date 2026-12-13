/*
  CareerRoadmap database query reference
  ======================================
  Table definitions and the normal fresh-install schema are in database.sql.
  This file documents the queries used by the PHP pages and the additive
  migrations currently performed by includes/module_helpers.php and
  admin/question_helpers.php.

  Section 11 is the consolidated query catalogue for the PHP application,
  including student, admin, setup, report, and helper queries. See
  my_database_queries.sql for the feature-focused viva reference based on the
  student's stated project scope.

  This is a reference file: do not run the entire file as a batch. Set the
  @variables for the record you intend to work with, then run only the query
  needed. PHP uses prepared statements for values; keep doing that in PHP.

  Database connection settings are in config/db.php:
  database=career_roadmap, host=localhost, user=root (local XAMPP default).
*/

USE career_roadmap;

/* --------------------------------------------------------------------------
   1. Schema checks and additive migrations
   Fresh installs: import database.sql first. These checks show the columns
   expected by the current application. Do not run ALTER statements if the
   corresponding column already exists.
   -------------------------------------------------------------------------- */

SHOW TABLES;
SHOW COLUMNS FROM users;
SHOW COLUMNS FROM questions;
SHOW COLUMNS FROM options;
SHOW COLUMNS FROM careers;
SHOW COLUMNS FROM admin_profiles;
-- Run only if users.account_status is missing:
-- ALTER TABLE users
--   ADD COLUMN account_status ENUM('pending','approved') NOT NULL DEFAULT 'approved';

-- Run only if questions.status is missing:
-- ALTER TABLE questions
--   ADD COLUMN status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending';

-- Run only if options.option_label is missing:
-- ALTER TABLE options ADD COLUMN option_label VARCHAR(50) NULL AFTER option_id;

-- Run only if careers.required_skills is missing:
-- ALTER TABLE careers ADD COLUMN required_skills TEXT NULL;

-- Run only if careers.created_at is missing:
-- ALTER TABLE careers ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;

-- Run only if admin_profiles.space_label is missing:
-- ALTER TABLE admin_profiles ADD COLUMN space_label VARCHAR(40) NULL;

/* The helpers create these tables when a related page is opened. */
CREATE TABLE IF NOT EXISTS careers (
  career_id INT AUTO_INCREMENT PRIMARY KEY,
  career_name VARCHAR(150) NOT NULL,
  description TEXT NULL,
  required_skills TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS career_recommendations (
  recommendation_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  result_text MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id),
  INDEX (created_at),
  CONSTRAINT career_recommendations_user_fk FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_profiles (
  user_id INT PRIMARY KEY,
  phone VARCHAR(40) NULL,
  website VARCHAR(255) NULL,
  linkedin_url VARCHAR(255) NULL,
  github_url VARCHAR(255) NULL,
  photo_path VARCHAR(255) NULL,
  space_label VARCHAR(40) NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT admin_profiles_user_fk FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_profile_social_links (
  link_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  app_name VARCHAR(80) NOT NULL,
  profile_url VARCHAR(500) NULL,
  username VARCHAR(120) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id),
  CONSTRAINT admin_profile_social_links_user_fk FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Existing installations created before these relationships were added can
-- apply the constraints below after confirming there are no orphan user IDs.
-- ALTER TABLE career_recommendations
--   ADD CONSTRAINT career_recommendations_user_fk
--   FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE;
-- ALTER TABLE admin_profiles
--   ADD CONSTRAINT admin_profiles_user_fk
--   FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE;
-- ALTER TABLE admin_profile_social_links
--   ADD CONSTRAINT admin_profile_social_links_user_fk
--   FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE;

/* --------------------------------------------------------------------------
   2. Authentication and registration (login.php, register.php)
   Password values stored in users.password must be password_hash() output.
   -------------------------------------------------------------------------- */

-- Login looks up the account by email; PHP verifies password_hash with
-- password_verify() and checks role/account_status.
SET @email = 'student@example.com';
SELECT user_id, name, email, password, role
FROM users
WHERE email = @email
LIMIT 1;

-- Registration (PHP binds a password_hash() result as @password_hash).
-- New students are pending in the admin review list; login is not blocked by
-- being absent from the admin's saved-student list.
SET @name = 'Student Name';
SET @email = 'student@example.com';
SET @password_hash = '$2y$example_hash_created_by_php_password_hash';
INSERT INTO users (name, email, password, role, account_status)
VALUES (@name, @email, @password_hash, 'student', 'pending');

/* --------------------------------------------------------------------------
   3. Admin student review and saved list (admin/students*.php)
   Saving a pending registration approves the account and changes its name.
   The saved list is the approved-student list; removing from it deletes the
   student account as implemented in the current PHP page.
   -------------------------------------------------------------------------- */

SELECT user_id, name, email
FROM users
WHERE role = 'student' AND account_status = 'pending'
ORDER BY user_id DESC;

-- Save/approve one pending student (set @user_id and @name first).
SET @user_id = 1;
SET @name = 'Updated Student Name';
UPDATE users
SET name = @name, account_status = 'approved'
WHERE user_id = @user_id
  AND role = 'student'
  AND account_status = 'pending';

-- Delete one pending registration (destructive; run only for the intended ID).
-- DELETE FROM users
-- WHERE user_id = @user_id AND role = 'student' AND account_status = 'pending';

SELECT user_id, name, email
FROM users
WHERE role = 'student' AND account_status = 'approved'
ORDER BY user_id DESC;

-- Remove one saved student account (destructive; run only for the intended ID).
-- DELETE FROM users
-- WHERE user_id = @user_id AND role = 'student' AND account_status = 'approved';

/* --------------------------------------------------------------------------
   4. Admin and student profiles (admin/profile.php, student/profile.php)
   Both profile pages currently share admin_profiles and
   admin_profile_social_links, keyed by users.user_id.
   -------------------------------------------------------------------------- */

SET @user_id = 1;
SELECT name, email
FROM users
WHERE user_id = @user_id AND role IN ('admin','student');

SELECT phone, website, linkedin_url, github_url, photo_path, space_label, updated_at
FROM admin_profiles
WHERE user_id = @user_id;

SELECT app_name, profile_url, username
FROM admin_profile_social_links
WHERE user_id = @user_id
ORDER BY link_id;

-- Save profile fields. PHP uses INSERT ... ON DUPLICATE KEY UPDATE.
SET @phone = '';
SET @website = '';
SET @linkedin_url = '';
SET @github_url = '';
SET @photo_path = NULL;
SET @space_label = 'Admin Space';
INSERT INTO admin_profiles
  (user_id, phone, website, linkedin_url, github_url, photo_path, space_label)
VALUES
  (@user_id, @phone, @website, @linkedin_url, @github_url, @photo_path, @space_label)
ON DUPLICATE KEY UPDATE
  phone = VALUES(phone), website = VALUES(website),
  linkedin_url = VALUES(linkedin_url), github_url = VALUES(github_url),
  photo_path = VALUES(photo_path), space_label = VALUES(space_label);

-- Change the account name/email after validating them in the application.
-- UPDATE users SET name = 'New Name', email = 'new@example.com'
-- WHERE user_id = @user_id AND role IN ('admin','student');

-- Replace all social links for one profile; PHP does this in a transaction-like
-- save flow and inserts each submitted row afterward.
-- DELETE FROM admin_profile_social_links WHERE user_id = @user_id;
INSERT INTO admin_profile_social_links (user_id, app_name, profile_url, username)
VALUES (@user_id, 'Instagram', 'https://instagram.com/example', 'example');

-- Clear the stored profile photo path (the PHP page also removes its local file).
-- UPDATE admin_profiles SET photo_path = NULL WHERE user_id = @user_id;

/* --------------------------------------------------------------------------
   5. Quiz question generation, moderation and options
   (admin/add_question.php, edit_question.php, manage_questions.php,
   question_list.php, student/quiz.php)
   -------------------------------------------------------------------------- */

-- Admin generated questions are initially pending.
SET @question_text = 'What type of work interests you most?';
SET @category = 'Career Interest';
INSERT INTO questions (question_text, category, status)
VALUES (@question_text, @category, 'pending');
SET @question_id = LAST_INSERT_ID();

-- Add options for the just-created question. Labels are customizable.
INSERT INTO options (question_id, option_label, option_text, score_value, category)
VALUES
  (@question_id, 'A', 'Solving practical problems', 0, @category),
  (@question_id, 'B', 'Helping people learn', 0, @category),
  (@question_id, 'C', 'Designing or creating things', 0, @category),
  (@question_id, 'D', 'Planning and organizing work', 0, @category);

-- Admin question review list; optional status filter is supplied by PHP.
SELECT q.question_id, q.question_text, q.category, q.status,
       COUNT(o.option_id) AS option_count
FROM questions AS q
LEFT JOIN options AS o ON o.question_id = q.question_id
GROUP BY q.question_id, q.question_text, q.category, q.status
ORDER BY q.question_id DESC;

-- Filter the admin review list by one selected moderation status.
SET @status = 'pending';
SELECT q.question_id, q.question_text, q.category, q.status,
       COUNT(o.option_id) AS option_count
FROM questions AS q
LEFT JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = @status
GROUP BY q.question_id, q.question_text, q.category, q.status
ORDER BY q.question_id DESC;

-- Load one question and its options for editing.
SELECT question_text, category, status
FROM questions WHERE question_id = @question_id;
SELECT option_label, option_text
FROM options WHERE question_id = @question_id ORDER BY option_id;

-- Update text/category/status; option edits replace the current option rows.
UPDATE questions
SET question_text = @question_text, category = @category, status = 'pending'
WHERE question_id = @question_id;
-- DELETE FROM options WHERE question_id = @question_id;

-- Moderation status changes. Set status to pending/approved/rejected as needed.
SET @status = 'approved';
UPDATE questions SET status = @status WHERE question_id = @question_id;

-- Student quiz fetches approved questions with their answers/options.
SELECT q.question_id, q.question_text, o.option_label, o.option_text
FROM questions AS q
JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved'
ORDER BY q.question_id, o.option_id;

-- Approved-question list shown to admin.
SELECT q.question_id, q.question_text, q.category,
       COUNT(o.option_id) AS option_count
FROM questions AS q
LEFT JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved'
GROUP BY q.question_id, q.question_text, q.category
ORDER BY q.question_id DESC;

-- Delete question options before deleting the question where FK cascading is
-- not configured (used by admin moderation pages).
-- DELETE FROM options WHERE question_id = @question_id;
-- DELETE FROM questions WHERE question_id = @question_id;

-- Approved-question removal is wrapped in a transaction in PHP.
-- START TRANSACTION;
-- SELECT question_id FROM questions
-- WHERE question_id = @question_id AND status = 'approved' FOR UPDATE;
-- DELETE FROM options WHERE question_id = @question_id;
-- DELETE FROM questions WHERE question_id = @question_id AND status = 'approved';
-- COMMIT;

/* --------------------------------------------------------------------------
   6. Career catalogue and skills (admin/careers.php, career/*.php)
   -------------------------------------------------------------------------- */

SELECT career_id, career_name, description, required_skills
FROM careers ORDER BY career_name;

SELECT career_id, career_name, description, required_skills
FROM careers WHERE career_id = @career_id;

-- The quiz result flow also reads the catalogue before matching careers.
SELECT career_name, description, required_skills
FROM careers ORDER BY career_name;

INSERT INTO careers (career_name, description, required_skills)
VALUES ('Career Name', 'Career description', 'Skill one\nSkill two');

UPDATE careers
SET career_name = 'Updated Career Name',
    description = 'Updated description',
    required_skills = 'Skill one\nSkill two'
WHERE career_id = @career_id;

-- When career_skills exists, the helper syncs it from required_skills text.
-- It removes the old rows for the career, then inserts each skill as required.
-- DELETE FROM career_skills WHERE career_id = @career_id;
INSERT INTO career_skills (career_id, skill_name, importance)
VALUES (@career_id, 'Communication', 'required');

-- Career removal also clears related skill/recommendation links first.
-- UPDATE ai_recommendations SET career_id = NULL WHERE career_id = @career_id;
-- DELETE FROM career_skills WHERE career_id = @career_id;
-- DELETE FROM careers WHERE career_id = @career_id;

/* --------------------------------------------------------------------------
   7. AI recommendations and result history
   -------------------------------------------------------------------------- */

-- The current quiz result flow stores the generated text in this table.
SET @result_text = 'Generated career result text';
INSERT INTO career_recommendations (user_id, result_text)
VALUES (@user_id, @result_text);

-- Student sees their last ten recommendations.
SELECT result_text, created_at
FROM career_recommendations
WHERE user_id = @user_id
ORDER BY created_at DESC
LIMIT 10;

-- Admin views recommendation history with student identity.
SELECT r.recommendation_id, r.result_text, r.created_at, u.name, u.email
FROM career_recommendations AS r
LEFT JOIN users AS u ON u.user_id = r.user_id
ORDER BY r.created_at DESC;

/* --------------------------------------------------------------------------
   8. Legacy assessment-based schema (present in database.sql)
   -------------------------------------------------------------------------- */

-- The current quiz stores answers in the PHP session and recommendation text
-- in career_recommendations. These legacy tables remain in database.sql for
-- the earlier assessment/recommendation design.
-- INSERT INTO assessments (user_id, result_summary) VALUES (@user_id, 'Summary');
-- INSERT INTO assessment_answers (assessment_id, question_id, option_id)
-- VALUES (@assessment_id, @question_id, @option_id);
-- INSERT INTO ai_recommendations
--   (assessment_id, career_id, ai_explanation, skill_gap, learning_roadmap)
-- VALUES (@assessment_id, @career_id, 'Explanation', 'Skills to build', 'Learning plan');

/* --------------------------------------------------------------------------
   9. Useful checks while debugging the local database
   -------------------------------------------------------------------------- */

SELECT user_id, name, email, role, account_status FROM users ORDER BY user_id;
SELECT question_id, category, status, question_text FROM questions ORDER BY question_id;
SELECT option_id, question_id, option_label, option_text FROM options ORDER BY question_id, option_id;
SELECT career_id, career_name, required_skills FROM careers ORDER BY career_name;
SELECT recommendation_id, user_id, created_at FROM career_recommendations ORDER BY created_at DESC;

-- tools/setup.php checks these counts before offering sample seed data.
SELECT COUNT(*) AS admin_count FROM users WHERE role = 'admin';
SELECT COUNT(*) AS career_count FROM careers;
SELECT COUNT(*) AS approved_question_count FROM questions WHERE status = 'approved';

/* --------------------------------------------------------------------------
   10. Core SQL examples: SELECT, JOIN, INSERT, UPDATE, DELETE and subqueries
   These are learning/reference examples for the CareerRoadmap schema.
   Run read-only SELECT examples freely. Use the sample INSERT/UPDATE/DELETE
   statements only on a development database and review their WHERE conditions.
   -------------------------------------------------------------------------- */

-- SELECT with filtering and sorting
SET @study_field = 'Business & Management';
SELECT question_id, question_text, category, study_field
FROM questions
WHERE status = 'approved'
  AND study_field = @study_field
ORDER BY question_id DESC;

-- JOIN: show approved questions together with their answer options
SELECT q.question_id, q.question_text, o.option_label, o.option_text
FROM questions AS q
INNER JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved'
ORDER BY q.question_id, o.option_id;

-- GROUP BY and HAVING: count questions in each field; show fields with 2+ questions
SELECT study_field, COUNT(*) AS question_count
FROM questions
WHERE status = 'approved'
GROUP BY study_field
HAVING COUNT(*) >= 2
ORDER BY question_count DESC, study_field;

-- INSERT: create one pending question for a supported study field
SET @new_question_text = 'Which type of project would you most like to try?';
SET @new_question_category = 'Interests';
SET @new_study_field = 'Business & Management';
INSERT INTO questions (question_text, category, study_field, status)
VALUES (@new_question_text, @new_question_category, @new_study_field, 'pending');
SET @new_question_id = LAST_INSERT_ID();

-- Add its four options
INSERT INTO options (question_id, option_label, option_text, score_value, category)
VALUES
  (@new_question_id, 'A', 'Plan a small business project', 0, @new_question_category),
  (@new_question_id, 'B', 'Compare costs and budgets', 0, @new_question_category),
  (@new_question_id, 'C', 'Create a promotion plan', 0, @new_question_category),
  (@new_question_id, 'D', 'Organize a team task', 0, @new_question_category);

-- UPDATE: edit only the question inserted above; WHERE prevents a table-wide change
UPDATE questions
SET question_text = 'What kind of project would you most like to try?'
WHERE question_id = @new_question_id;

-- DELETE: remove one question and its options together.
-- This example is commented out so it cannot delete data accidentally.
-- SET @question_id_to_delete = 123; -- replace with the exact question_id
-- START TRANSACTION;
-- DELETE FROM options WHERE question_id = @question_id_to_delete;
-- DELETE FROM questions WHERE question_id = @question_id_to_delete;
-- COMMIT;
-- Use ROLLBACK instead of COMMIT if you need to cancel before saving.

-- SUBQUERY 1 (scalar/correlated): count answer options for each approved question
SELECT q.question_id, q.question_text,
       (SELECT COUNT(*)
        FROM options AS o
        WHERE o.question_id = q.question_id) AS option_count
FROM questions AS q
WHERE q.status = 'approved'
ORDER BY q.question_id DESC;

-- SUBQUERY 2 (IN): list students who have at least one saved quiz recommendation
SELECT u.user_id, u.name, u.email
FROM users AS u
WHERE u.role = 'student'
  AND u.user_id IN (
      SELECT r.user_id
      FROM career_recommendations AS r
  )
ORDER BY u.name;

-- SUBQUERY 3 (EXISTS): list careers that have at least one required skill row
SELECT c.career_id, c.career_name
FROM careers AS c
WHERE EXISTS (
    SELECT 1
    FROM career_skills AS cs
    WHERE cs.career_id = c.career_id
      AND cs.importance = 'required'
)
ORDER BY c.career_name;

-- SUBQUERY 4 (NOT EXISTS): find careers that do not yet have skill rows
SELECT c.career_id, c.career_name
FROM careers AS c
WHERE NOT EXISTS (
    SELECT 1
    FROM career_skills AS cs
    WHERE cs.career_id = c.career_id
)
ORDER BY c.career_name;

/* --------------------------------------------------------------------------
   11. Full-project PHP query catalogue (runtime query patterns)
   This section collects query patterns from the PHP pages so this file can
   be used as a single SQL viva reference. A ? is a PHP prepared-statement
   parameter; bind values in PHP and do not replace it with untrusted input.
   Dynamic filters are shown as optional WHERE conditions. This file remains
   a reference: do not execute the whole file as one script.
   -------------------------------------------------------------------------- */

/* 11.1 Authentication and registration: login.php, register.php */
-- Login selects one account by the submitted email; PHP checks the password
-- hash and the role after fetching this row.
SELECT user_id, name, email, password, role, account_status
FROM users
WHERE email = ?
LIMIT 1;

-- Registration checks whether the email is already in use.
SELECT user_id
FROM users
WHERE email = ?
LIMIT 1;

-- A new registration is a student account and starts as pending.
INSERT INTO users (name, email, password, role, account_status)
VALUES (?, ?, ?, 'student', 'pending');

-- Registration/login/admin actions are also written to the shared activity log.
INSERT INTO activity_log (user_id, user_name, action, details, ip_address)
VALUES (?, ?, ?, ?, ?);

/* 11.2 Student settings: student/settings.php */
SELECT password
FROM users
WHERE user_id = ? AND role = 'student'
LIMIT 1;

SELECT user_id
FROM users
WHERE email = ? AND user_id <> ?
LIMIT 1;

UPDATE users
SET email = ?
WHERE user_id = ? AND role = 'student';

UPDATE users
SET password = ?
WHERE user_id = ? AND role = 'student';

SELECT email
FROM users
WHERE user_id = ? AND role = 'student'
LIMIT 1;

/* 11.3 Student profile: student/profile.php */
SELECT name, email
FROM users
WHERE user_id = ? AND role = 'student';

-- READ: reject an email already used by a different account when editing the
-- student profile. user_id <> ? excludes the signed-in student's own row.
SELECT user_id
FROM users
WHERE email = ? AND user_id <> ?
LIMIT 1;

SELECT photo_path
FROM admin_profiles
WHERE user_id = ?;

-- Remove the photo path from the profile row (the image file is removed by PHP).
INSERT INTO admin_profiles (user_id, photo_path)
VALUES (?, NULL)
ON DUPLICATE KEY UPDATE photo_path = NULL;

-- Student dashboard reads the profile photo and display label.
SELECT photo_path, space_label
FROM admin_profiles
WHERE user_id = ?;

UPDATE users
SET name = ?, email = ?
WHERE user_id = ? AND role = 'student';

INSERT INTO admin_profiles
  (user_id, phone, website, linkedin_url, github_url, photo_path, space_label)
VALUES (?, ?, ?, ?, ?, ?, ?)
ON DUPLICATE KEY UPDATE
  phone = VALUES(phone), website = VALUES(website),
  linkedin_url = VALUES(linkedin_url), github_url = VALUES(github_url),
  photo_path = VALUES(photo_path), space_label = VALUES(space_label);

DELETE FROM admin_profile_social_links
WHERE user_id = ?;

INSERT INTO admin_profile_social_links (user_id, app_name, profile_url, username)
VALUES (?, ?, ?, ?);

SELECT phone, website, linkedin_url, github_url, photo_path, space_label
FROM admin_profiles
WHERE user_id = ?;

SELECT app_name, profile_url, username
FROM admin_profile_social_links
WHERE user_id = ?
ORDER BY link_id;

/* 11.4 Student quiz: student/quiz.php */
-- The field condition is appended only when a field is selected.
SELECT q.question_id, q.question_text, o.option_label, o.option_text
FROM questions AS q
JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved'
  AND q.study_field = ?
ORDER BY q.question_id, o.option_id;

-- The same quiz query when the student chooses All fields (no study_field predicate).
SELECT q.question_id, q.question_text, o.option_label, o.option_text
FROM questions AS q
JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved'
ORDER BY q.question_id, o.option_id;

/* 11.5 Student result and career pages */
-- Student quiz result flow reads the career catalog before asking AI to prepare
-- the result. Quiz answers are held in the PHP session in the current flow.
SELECT career_name, description, required_skills
FROM careers
ORDER BY career_name;

INSERT INTO career_recommendations (user_id, result_text)
VALUES (?, ?);

SELECT result_text, created_at
FROM career_recommendations
WHERE user_id = ?
ORDER BY created_at DESC
LIMIT 10;

SELECT career_id, career_name, description, required_skills
FROM careers
ORDER BY career_name;

SELECT career_id, career_name, description, required_skills
FROM careers
WHERE career_id = ?;

SELECT career_id, career_name, required_skills
FROM careers
ORDER BY career_name;

/* 11.6 Student account deletion: student/delete_account.php
   Executed inside one transaction after confirming the student's password.
   These statements remove dependent rows before removing the user row.
   The two IN statements are the live correlated feature's subqueries. */
DELETE FROM assessment_answers
WHERE assessment_id IN (
  SELECT assessment_id FROM assessments WHERE user_id = ?
);

DELETE FROM ai_recommendations
WHERE assessment_id IN (
  SELECT assessment_id FROM assessments WHERE user_id = ?
);

DELETE FROM career_recommendations WHERE user_id = ?;
DELETE FROM assessments WHERE user_id = ?;
DELETE FROM admin_profile_social_links WHERE user_id = ?;
DELETE FROM admin_profiles WHERE user_id = ?;
DELETE FROM users WHERE user_id = ? AND role = 'student';

/* 11.7 Admin student and question management */
-- Pending and approved student lists; the WHERE status changes for each page.
SELECT user_id, name, email
FROM users
WHERE role = 'student' AND account_status = 'pending'
ORDER BY user_id DESC;

SELECT user_id, name, email
FROM users
WHERE role = 'student' AND account_status = 'approved'
ORDER BY user_id DESC;

UPDATE users
SET name = ?, account_status = 'approved'
WHERE user_id = ? AND role = 'student' AND account_status = 'pending';

DELETE FROM users
WHERE user_id = ? AND role = 'student' AND account_status = 'pending';

DELETE FROM users
WHERE user_id = ? AND role = 'student' AND account_status = 'approved';

-- AI-generated questions save a study field and begin pending.
INSERT INTO questions (question_text, category, study_field, status)
VALUES (?, ?, ?, 'pending');

INSERT INTO options (question_id, option_text, score_value, category)
VALUES (?, ?, 0, ?);

SELECT q.question_id, q.question_text, q.category, q.study_field, q.status,
       COUNT(o.option_id) AS option_count
FROM questions AS q
LEFT JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = ? AND q.study_field = ?
GROUP BY q.question_id
ORDER BY q.question_id DESC;

SELECT question_text, category, study_field, status
FROM questions
WHERE question_id = ?;

SELECT option_label, option_text
FROM options
WHERE question_id = ?
ORDER BY option_id;

UPDATE questions
SET question_text = ?, category = ?, study_field = ?, status = ?
WHERE question_id = ?;

DELETE FROM options WHERE question_id = ?;

INSERT INTO options (question_id, option_label, option_text, score_value, category)
VALUES (?, ?, ?, 0, ?);

UPDATE questions SET status = ? WHERE question_id = ?;

SELECT q.question_id
FROM questions AS q
WHERE q.question_id = ? AND q.status = 'approved'
FOR UPDATE;

DELETE FROM options WHERE question_id = ?;

DELETE FROM questions
WHERE question_id = ? AND status = 'approved';

/* 11.8 Admin career catalog management (admin/careers.php)
   Category/demand fields below belong to the additional catalog update feature. */
SELECT career_id
FROM careers
WHERE LOWER(career_name) = LOWER(?) AND career_id <> ?
LIMIT 1;

SELECT career_name FROM careers WHERE career_id = ?;

INSERT INTO careers (career_name, description, required_skills, category, demand_level)
VALUES (?, ?, ?, ?, ?);

UPDATE careers
SET career_name = ?, description = ?, required_skills = ?, category = ?, demand_level = ?
WHERE career_id = ?;

SELECT * FROM careers WHERE career_id = ?;

-- Optional filters are appended for search, category, and demand selections.
SELECT * FROM careers
WHERE (career_name LIKE ? OR description LIKE ? OR required_skills LIKE ?)
  AND category = ?
  AND demand_level = ?
ORDER BY career_name;

SELECT COUNT(*) AS career_total FROM careers;
SELECT required_skills FROM careers;

DELETE FROM career_skills WHERE career_id = ?;
UPDATE ai_recommendations SET career_id = NULL WHERE career_id = ?;
DELETE FROM careers WHERE career_id = ?;

/* 11.9 Admin profile: admin/profile.php */
SELECT name, email FROM users WHERE user_id = ? AND role = 'admin';
SELECT photo_path FROM admin_profiles WHERE user_id = ?;

UPDATE users SET name = ?, email = ?
WHERE user_id = ? AND role = 'admin';

INSERT INTO admin_profiles
  (user_id, phone, website, linkedin_url, github_url, photo_path, space_label)
VALUES (?, ?, ?, ?, ?, ?, ?)
ON DUPLICATE KEY UPDATE
  phone = VALUES(phone), website = VALUES(website),
  linkedin_url = VALUES(linkedin_url), github_url = VALUES(github_url),
  photo_path = VALUES(photo_path), space_label = VALUES(space_label);

DELETE FROM admin_profile_social_links WHERE user_id = ?;
INSERT INTO admin_profile_social_links (user_id, app_name, profile_url, username)
VALUES (?, ?, ?, ?);

/* 11.10 Admin recommendation page: admin/recommendations.php (not personal scope) */
SELECT u.name
FROM career_recommendations AS r
LEFT JOIN users AS u ON u.user_id = r.user_id
WHERE r.recommendation_id = ?;

DELETE FROM career_recommendations WHERE recommendation_id = ?;

SELECT r.recommendation_id, r.result_text, r.created_at, u.name, u.email
FROM career_recommendations AS r
LEFT JOIN users AS u ON u.user_id = r.user_id
WHERE u.name LIKE ? OR u.email LIKE ? OR r.result_text LIKE ?
ORDER BY r.created_at DESC, r.recommendation_id DESC;

SELECT COUNT(*) AS total,
       COUNT(DISTINCT user_id) AS students,
       MAX(created_at) AS latest
FROM career_recommendations;

/* 11.11 Reports dashboard: admin/reports.php (additional feature) */
SELECT COUNT(*) FROM users WHERE role = 'student' AND account_status = 'approved';
SELECT COUNT(*) FROM users WHERE role = 'student' AND account_status = 'pending';
SELECT COUNT(*) FROM users WHERE role = 'admin';
SELECT COUNT(*) FROM careers;
SELECT COUNT(*) FROM career_skills;
SELECT COUNT(*) FROM career_recommendations;

SELECT COUNT(DISTINCT r.user_id)
FROM career_recommendations AS r
JOIN users AS u ON u.user_id = r.user_id
WHERE u.role = 'student';

SELECT DATE(created_at) AS day, COUNT(*) AS total
FROM users
WHERE role = 'student' AND created_at > CURDATE() - INTERVAL ? DAY
GROUP BY day;

SELECT DATE(created_at) AS day, COUNT(*) AS total
FROM career_recommendations
WHERE created_at > CURDATE() - INTERVAL ? DAY
GROUP BY day;

SELECT career_name FROM careers ORDER BY career_name;
SELECT COUNT(*) FROM career_recommendations WHERE result_text LIKE ?;

SELECT COALESCE(NULLIF(category, ''), 'Not set') AS category_name, COUNT(*) AS total
FROM careers GROUP BY category_name ORDER BY total DESC, category_name;

SELECT COALESCE(demand_level, 'Not set') AS demand, COUNT(*) AS total
FROM careers GROUP BY demand;

SELECT skill_name, COUNT(DISTINCT career_id) AS career_count
FROM career_skills
GROUP BY skill_name
HAVING career_count > 0
ORDER BY career_count DESC, skill_name
LIMIT 8;

/* 11.12 Activity log, login lockout and CSV export (additional features) */
SELECT created_at, user_name, action, details, ip_address
FROM activity_log
WHERE action = ? AND (user_name LIKE ? OR details LIKE ?)
ORDER BY log_id DESC
LIMIT 200;

SELECT COUNT(*) FROM activity_log WHERE created_at >= CURDATE();

SELECT COUNT(*) FROM activity_log
WHERE created_at >= CURDATE()
  AND action IN ('login_failed', 'login_locked', 'login_blocked');

INSERT INTO activity_log (user_id, user_name, action, details, ip_address)
VALUES (?, ?, ?, ?, ?);

-- Actual lock status also calculates remaining seconds until the lock expires.
SELECT COUNT(*) AS n,
       TIMESTAMPDIFF(SECOND, NOW(), MAX(attempted_at) + INTERVAL ? MINUTE) AS secs
FROM login_attempts
WHERE email = ? AND ip_address = ? AND success = 0
  AND attempted_at > NOW() - INTERVAL ? MINUTE;

DELETE FROM login_attempts WHERE email = ? AND ip_address = ? AND success = 0;
INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, ?);

SELECT email, ip_address, COUNT(*) AS failures, MAX(attempted_at) AS last_attempt
FROM login_attempts
WHERE success = 0
GROUP BY email, ip_address
HAVING COUNT(*) >= ?
ORDER BY last_attempt DESC;

DELETE FROM login_attempts WHERE email = ? AND success = 0;

-- Reports: count successful and failed logins over the selected day range.
SELECT COUNT(*)
FROM activity_log
WHERE action = 'login_success'
  AND created_at > NOW() - INTERVAL ? DAY;

SELECT COUNT(*)
FROM activity_log
WHERE action IN ('login_failed', 'login_locked', 'login_blocked')
  AND created_at > NOW() - INTERVAL ? DAY;

SELECT CURDATE();
SELECT DATE_FORMAT(NOW(), '%e %b %Y, %l:%i %p');

-- CSV exports (admin/export.php):
SELECT career_id, career_name, category, demand_level, description,
       required_skills, required_skills AS skill_count, created_at
FROM careers ORDER BY career_name;

SELECT r.recommendation_id, u.name, u.email, r.created_at, r.result_text
FROM career_recommendations AS r
LEFT JOIN users AS u ON u.user_id = r.user_id
ORDER BY r.created_at DESC;

SELECT u.user_id, u.name, u.email, u.account_status, u.created_at,
       COUNT(r.recommendation_id) AS saved_results
FROM users AS u
LEFT JOIN career_recommendations AS r ON r.user_id = u.user_id
WHERE u.role = 'student'
GROUP BY u.user_id
ORDER BY u.user_id DESC;

/* 11.13 Login/profile setup helpers and first-time setup */
SHOW COLUMNS FROM users LIKE 'account_status';
ALTER TABLE users ADD COLUMN account_status ENUM('pending','approved') NOT NULL DEFAULT 'approved';
SHOW COLUMNS FROM users LIKE 'created_at';
ALTER TABLE users ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;
SHOW COLUMNS FROM questions LIKE 'status';
ALTER TABLE questions ADD COLUMN status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending';
SHOW COLUMNS FROM questions LIKE 'study_field';
ALTER TABLE questions ADD COLUMN study_field VARCHAR(40) NOT NULL DEFAULT 'General' AFTER category;
SHOW COLUMNS FROM options LIKE 'option_label';
ALTER TABLE options ADD COLUMN option_label VARCHAR(50) NULL AFTER option_id;
SHOW COLUMNS FROM careers LIKE 'required_skills';
SHOW TABLES LIKE 'career_skills';
SHOW COLUMNS FROM admin_profiles LIKE 'space_label';

-- The helper keeps one normalized skill row per career skill.
CREATE TABLE IF NOT EXISTS career_skills (
  career_skill_id INT AUTO_INCREMENT PRIMARY KEY,
  career_id INT NULL,
  skill_name VARCHAR(150) NULL,
  importance VARCHAR(50) NULL,
  INDEX (career_id),
  CONSTRAINT career_skills_career_fk
    FOREIGN KEY (career_id) REFERENCES careers(career_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The login lockout and activity helper tables, also defined in database.sql.
CREATE TABLE IF NOT EXISTS login_attempts (
  attempt_id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(150) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

SELECT COUNT(*) FROM users WHERE role = 'admin';
SELECT user_id FROM users WHERE email = ? LIMIT 1;
UPDATE users SET name = ?, password = ?, role = 'admin', account_status = 'approved' WHERE user_id = ?;
INSERT INTO users (name, email, password, role, account_status) VALUES (?, ?, ?, 'admin', 'approved');
SELECT COUNT(*) FROM careers;
SELECT COUNT(*) FROM questions WHERE status = 'approved';

-- Setup fills the extra career category/demand labels for its sample rows only
-- when a category has not already been entered.
UPDATE careers
SET category = ?, demand_level = ?
WHERE career_name = ? AND (category IS NULL OR category = '');

-- Sample career/question inserts are the same INSERT patterns already listed
-- in Sections 5, 6, and 10; the setup script skips seeding when rows exist.
-- AI generation endpoints generate remote AI responses and do not execute SQL.

