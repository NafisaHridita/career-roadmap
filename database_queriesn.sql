/*
  Nafisa's project work: database query viva reference
  ===================================================
  Scope used for this file: authentication and registration, student pages,
  quiz flow, student profile/settings/account deletion, Career Explorer, and
  the core admin student/question/career-management work described by Nafisa.
  Admin recommendation management and features she identified as other
  contributors' work are intentionally not included.

  This file is a study/reference document, not a batch to run. PHP uses
  prepared statements; each ? is a value bound by PHP. Example values are
  explanatory only. Current quiz answers are held in the PHP session.
*/

USE career_roadmap;

/* ========================================================================== */
/* A. LOGIN AND REGISTRATION                                                  */
/* Files: login.php, register.php                                             */
/* ========================================================================== */

-- LOGIN / READ: find one account by the submitted email.
-- PHP verifies the submitted password against the stored password hash and
-- checks role before creating the session.
SELECT user_id, name, email, password, role, account_status
FROM users
WHERE email = ?
LIMIT 1;

-- REGISTRATION / READ: reject an email that is already in use.
SELECT user_id
FROM users
WHERE email = ?
LIMIT 1;

-- REGISTRATION / CREATE: save a new student account. The password parameter
-- must already be produced by PHP password_hash().
INSERT INTO users (name, email, password, role, account_status)
VALUES (?, ?, ?, 'student', 'pending');

-- LOGOUT has no SQL query: logout.php clears and destroys the PHP session.

/* ========================================================================== */
/* B. STUDENT ACCOUNT SETTINGS                                                */
/* File: student/settings.php                                                 */
/* ========================================================================== */

-- READ: get the signed-in student's stored password hash for verification of
-- the current password before changing email or password.
SELECT password
FROM users
WHERE user_id = ? AND role = 'student'
LIMIT 1;

-- READ: check whether another account already uses the requested email.
SELECT user_id
FROM users
WHERE email = ? AND user_id <> ?
LIMIT 1;

-- UPDATE: change the signed-in student's email after validation.
UPDATE users
SET email = ?
WHERE user_id = ? AND role = 'student';

-- UPDATE: save a newly hashed password after current-password and confirmation
-- checks in PHP.
UPDATE users
SET password = ?
WHERE user_id = ? AND role = 'student';

-- READ: show the student's current email in Settings.
SELECT email
FROM users
WHERE user_id = ? AND role = 'student'
LIMIT 1;

/* ========================================================================== */
/* C. STUDENT PROFILE                                                         */
/* File: student/profile.php                                                  */
/* ========================================================================== */

-- READ account identity, restricted to the signed-in student.
SELECT name, email
FROM users
WHERE user_id = ? AND role = 'student';

-- READ: make sure the new email belongs to no other user; <> means exclude
-- this student's own account row from the duplicate check.
SELECT user_id
FROM users
WHERE email = ? AND user_id <> ?
LIMIT 1;

-- READ the profile image path before replacing or removing an image.
SELECT photo_path
FROM admin_profiles
WHERE user_id = ?;

-- UPDATE or CREATE the profile row with an empty photo path when removing the
-- photo. PHP also deletes the corresponding image file from disk.
INSERT INTO admin_profiles (user_id, photo_path)
VALUES (?, NULL)
ON DUPLICATE KEY UPDATE photo_path = NULL;

-- UPDATE the account name and email.
UPDATE users
SET name = ?, email = ?
WHERE user_id = ? AND role = 'student';

-- CREATE or UPDATE profile fields. The user_id primary key means an existing
-- profile row is updated instead of duplicated.
INSERT INTO admin_profiles
  (user_id, phone, website, linkedin_url, github_url, photo_path, space_label)
VALUES (?, ?, ?, ?, ?, ?, ?)
ON DUPLICATE KEY UPDATE
  phone = VALUES(phone),
  website = VALUES(website),
  linkedin_url = VALUES(linkedin_url),
  github_url = VALUES(github_url),
  photo_path = VALUES(photo_path),
  space_label = VALUES(space_label);

-- DELETE old social links for this student before saving the submitted list.
DELETE FROM admin_profile_social_links
WHERE user_id = ?;

-- CREATE one submitted social link. PHP repeats this for each submitted link.
INSERT INTO admin_profile_social_links (user_id, app_name, profile_url, username)
VALUES (?, ?, ?, ?);

-- READ profile fields for display.
SELECT phone, website, linkedin_url, github_url, photo_path, space_label
FROM admin_profiles
WHERE user_id = ?;

-- READ the student's social links in insertion order.
SELECT app_name, profile_url, username
FROM admin_profile_social_links
WHERE user_id = ?
ORDER BY link_id;

-- The admin profile uses the same profile tables. Its account identity is
-- restricted to role='admin'; these are the corresponding profile-page queries.
SELECT name, email
FROM users
WHERE user_id = ? AND role = 'admin';

UPDATE users
SET name = ?, email = ?
WHERE user_id = ? AND role = 'admin';

SELECT phone, website, linkedin_url, github_url, photo_path, space_label
FROM admin_profiles
WHERE user_id = ?;

-- The profile fields use the same insert-or-update pattern shown above.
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

/* ========================================================================== */
/* D. STUDENT QUIZ                                                           */
/* File: student/quiz.php                                                     */
/* ========================================================================== */

-- READ quiz questions with their answer options. JOIN matches each option to
-- its question through question_id. Only approved questions are available.
SELECT q.question_id, q.question_text, o.option_label, o.option_text
FROM questions AS q
INNER JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved'
ORDER BY q.question_id, o.option_id;

-- Optional study-field filter. PHP adds this predicate only when a field is
-- selected; the field value is bound to ? as a prepared-statement parameter.
SELECT q.question_id, q.question_text, o.option_label, o.option_text
FROM questions AS q
INNER JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved'
  AND q.study_field = ?
ORDER BY q.question_id, o.option_id;

-- The selected answers are kept in the PHP session during the quiz; this
-- current quiz flow does not INSERT each answer into assessment_answers.

/* ========================================================================== */
/* E. STUDENT QUIZ RESULT AND HISTORY                                         */
/* Files: student/quiz_result.php, career/recommendation.php                  */
/* ========================================================================== */

-- READ the career catalog used as context for the quiz result generation.
SELECT career_name, description, required_skills
FROM careers
ORDER BY career_name;

-- CREATE: store the completed student's result text for later review.
INSERT INTO career_recommendations (user_id, result_text)
VALUES (?, ?);

-- READ: show the signed-in student's newest ten saved results.
SELECT result_text, created_at
FROM career_recommendations
WHERE user_id = ?
ORDER BY created_at DESC
LIMIT 10;

/* ========================================================================== */
/* F. CAREER EXPLORER AND SKILL GAP                                          */
/* Files: career/career_list.php, career/common.php, career/skills.php         */
/* ========================================================================== */

-- READ all careers for the Career Explorer and skill selector.
SELECT career_id, career_name, description, required_skills
FROM careers
ORDER BY career_name;

-- READ one career's information page by its ID.
SELECT career_id, career_name, description, required_skills
FROM careers
WHERE career_id = ?;

-- READ career names and skills for the Skill Gap Checker.
SELECT career_id, career_name, required_skills
FROM careers
ORDER BY career_name;

-- The app compares the student's selected skills with required_skills in PHP;
-- the percentage calculation itself is not a SQL aggregate.

/* ========================================================================== */
/* G. STUDENT ACCOUNT DELETION                                                */
/* File: student/delete_account.php                                           */
/* ========================================================================== */

-- READ: get the student's password hash; PHP checks the typed password.
SELECT password
FROM users
WHERE user_id = ? AND role = 'student'
LIMIT 1;

-- DELETE dependent legacy assessment answers. The subquery finds all
-- assessment IDs belonging to this student; IN selects their answer rows.
DELETE FROM assessment_answers
WHERE assessment_id IN (
  SELECT assessment_id
  FROM assessments
  WHERE user_id = ?
);

-- DELETE legacy AI recommendation rows attached to this student's assessments.
DELETE FROM ai_recommendations
WHERE assessment_id IN (
  SELECT assessment_id
  FROM assessments
  WHERE user_id = ?
);

-- DELETE this student's saved result history, assessments and profile data.
DELETE FROM career_recommendations WHERE user_id = ?;
DELETE FROM assessments WHERE user_id = ?;
DELETE FROM admin_profile_social_links WHERE user_id = ?;
DELETE FROM admin_profiles WHERE user_id = ?;

-- DELETE the student account last, after dependent rows are removed.
DELETE FROM users
WHERE user_id = ? AND role = 'student';

-- PHP executes the deletes above inside START TRANSACTION / COMMIT and rolls
-- back all deletions if any query fails. Do not run these manually without a
-- verified user ID and a database backup.

/* ========================================================================== */
/* H. ADMIN STUDENT MANAGEMENT                                                */
/* Files: admin/students.php, admin/students_list.php                         */
/* ========================================================================== */

-- READ registrations awaiting review.
SELECT user_id, name, email
FROM users
WHERE role = 'student' AND account_status = 'pending'
ORDER BY user_id DESC;

-- UPDATE: save the name and approve a pending student.
UPDATE users
SET name = ?, account_status = 'approved'
WHERE user_id = ?
  AND role = 'student'
  AND account_status = 'pending';

-- DELETE a pending registration when the admin chooses Delete.
DELETE FROM users
WHERE user_id = ?
  AND role = 'student'
  AND account_status = 'pending';

-- READ approved/saved students.
SELECT user_id, name, email
FROM users
WHERE role = 'student' AND account_status = 'approved'
ORDER BY user_id DESC;

-- DELETE an approved student from the saved list (this deletes that account).
DELETE FROM users
WHERE user_id = ?
  AND role = 'student'
  AND account_status = 'approved';

/* ========================================================================== */
/* I. ADMIN QUIZ QUESTION MANAGEMENT                                          */
/* Files: admin/add_question.php, admin/manage_questions.php,                   */
/*        admin/question_list.php,                                             */
/*        admin/edit_question.php                                             */
/* ========================================================================== */

-- CREATE: after AI returns each question, save it as pending with its study
-- field. PHP reads the inserted question ID to attach its four answer options.
INSERT INTO questions (question_text, category, study_field, status)
VALUES (?, ?, ?, 'pending');

-- CREATE: PHP repeats this statement for every option on the new question.
INSERT INTO options (question_id, option_text, score_value, category)
VALUES (?, ?, 0, ?);

-- READ pending/rejected questions and count their options. LEFT JOIN keeps a
-- question in the list even if it currently has no options. COUNT is aggregate.
SELECT q.question_id, q.question_text, q.category, q.study_field, q.status,
       COUNT(o.option_id) AS option_count
FROM questions AS q
LEFT JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = ?
GROUP BY q.question_id
ORDER BY q.question_id DESC;

-- Filter the same list by a chosen study field (optional condition).
SELECT q.question_id, q.question_text, q.category, q.study_field, q.status,
       COUNT(o.option_id) AS option_count
FROM questions AS q
LEFT JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = ? AND q.study_field = ?
GROUP BY q.question_id
ORDER BY q.question_id DESC;

-- READ approved questions and option counts for the approved-question list.
SELECT q.question_id, q.question_text, q.category, q.study_field,
       COUNT(o.option_id) AS option_count
FROM questions AS q
LEFT JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved'
GROUP BY q.question_id
ORDER BY q.question_id DESC;

-- UPDATE question content/status during editing.
UPDATE questions
SET question_text = ?, category = ?, study_field = ?, status = ?
WHERE question_id = ?;

-- UPDATE moderation status to approved or rejected.
UPDATE questions
SET status = ?
WHERE question_id = ?;

-- DELETE options before their question so the foreign-key relationship does
-- not leave options pointing at a missing question.
DELETE FROM options WHERE question_id = ?;
DELETE FROM questions WHERE question_id = ?;

-- Approved-question deletion locks and checks the question first, then removes
-- options and the approved question within one PHP transaction.
SELECT question_id
FROM questions
WHERE question_id = ? AND status = 'approved'
FOR UPDATE;

DELETE FROM options WHERE question_id = ?;
DELETE FROM questions
WHERE question_id = ? AND status = 'approved';

/* ========================================================================== */
/* J. ADMIN CAREER CATALOG: CORE CAREER FIELDS                                */
/* Files: admin/careers.php, career pages                                     */
/* ========================================================================== */

-- READ a career before editing it.
SELECT * FROM careers WHERE career_id = ?;

-- READ the career name to check for a duplicate before save.
SELECT career_id
FROM careers
WHERE LOWER(career_name) = LOWER(?)
  AND career_id <> ?
LIMIT 1;

-- CREATE a career with its core fields. Any extra catalog fields are not part
-- of this student's core feature reference.
INSERT INTO careers (career_name, description, required_skills)
VALUES (?, ?, ?);

-- UPDATE a career's name, description and required skills.
UPDATE careers
SET career_name = ?, description = ?, required_skills = ?
WHERE career_id = ?;

-- READ careers for the catalog; actual page may add optional search/filter
-- conditions based on the form.
SELECT career_id, career_name, description, required_skills
FROM careers
ORDER BY career_name;

/* ========================================================================== */
/* K. SQL CONCEPT EXAMPLES FOR VIVA                                           */
/* These are study examples; they explain SQL concepts and are not claimed as  */
/* separate live pages unless noted above.                                   */
/* ========================================================================== */

-- CRUD summary:
-- CREATE = INSERT, READ = SELECT, UPDATE = UPDATE, DELETE = DELETE.

-- JOIN example (also used by the student quiz): question + answer options.
SELECT q.question_id, q.question_text, o.option_label, o.option_text
FROM questions AS q
INNER JOIN options AS o ON o.question_id = q.question_id
WHERE q.status = 'approved';

-- Aggregate example: count approved questions in each study field.
SELECT study_field, COUNT(*) AS question_count
FROM questions
WHERE status = 'approved'
GROUP BY study_field
HAVING COUNT(*) >= 2
ORDER BY question_count DESC;

-- Correlated scalar subquery example: count options separately for every
-- approved question. The inner query uses the outer q.question_id.
SELECT q.question_id, q.question_text,
       (SELECT COUNT(*)
        FROM options AS o
        WHERE o.question_id = q.question_id) AS option_count
FROM questions AS q
WHERE q.status = 'approved';

-- IN subquery example: list students who have saved recommendation records.
SELECT u.user_id, u.name, u.email
FROM users AS u
WHERE u.role = 'student'
  AND u.user_id IN (
    SELECT r.user_id
    FROM career_recommendations AS r
  );

-- EXISTS example: list careers with at least one required skill row.
SELECT c.career_id, c.career_name
FROM careers AS c
WHERE EXISTS (
  SELECT 1
  FROM career_skills AS cs
  WHERE cs.career_id = c.career_id
    AND cs.importance = 'required'
);

-- NOT EXISTS example: find careers without any career_skills rows.
SELECT c.career_id, c.career_name
FROM careers AS c
WHERE NOT EXISTS (
  SELECT 1
  FROM career_skills AS cs
  WHERE cs.career_id = c.career_id
);

