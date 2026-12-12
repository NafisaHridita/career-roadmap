# Database design and SQL implementation

This document describes the schema in `database.sql` and the query examples in
`database_queries.sql`. The schema targets MySQL/MariaDB with InnoDB.

## Tables, keys, and relationships

| Table | Primary key | Purpose and relationships |
|---|---|---|
| `users` | `user_id`; unique `email` | Student and admin accounts. Referenced by assessments, recommendation history, profiles, and social links. |
| `questions` | `question_id` | Quiz questions with a moderation status and study field. One question can have many options. |
| `options` | `option_id` | Answer choices. `question_id` references `questions.question_id`. |
| `assessments` | `assessment_id` | Legacy assessment record. `user_id` references `users.user_id`. |
| `assessment_answers` | `answer_id` | Legacy answers. References one assessment, question, and option. |
| `careers` | `career_id` | Career catalogue and descriptions. One career can have many skill rows and legacy AI recommendation rows. |
| `career_skills` | `career_skill_id` | One skill per row for a career. `career_id` references `careers.career_id`; reports can count and compare skills. |
| `career_recommendations` | `recommendation_id` | Current generated result history. `user_id` references `users.user_id`; deleting a user cascades to this history. |
| `ai_recommendations` | `recommendation_id` | Legacy assessment-based recommendation table. References assessments and careers. |
| `admin_profiles` | `user_id` | Optional profile fields for either role. Its key also references `users.user_id`, so each user has at most one profile row. |
| `admin_profile_social_links` | `link_id` | Zero or more social links per user; `user_id` references `users.user_id`. |
| `login_attempts` | `attempt_id` | Login throttling records, indexed by email and attempt time. |
| `activity_log` | `log_id` | Audit events. `user_id` is intentionally not a foreign key so history can remain after an account is removed. |

Foreign keys enforce the quiz, assessment, career, account, profile, and
recommendation relationships. Indexes support email lookup, child-row joins,
and date-based report queries. The schema creates parent tables before their
foreign-key dependents so a fresh phpMyAdmin import succeeds.

The added account/profile foreign keys are part of the `CREATE TABLE`
definitions. On an existing database, re-importing this file does not alter
tables that already exist; apply an explicit `ALTER TABLE ... ADD CONSTRAINT`
migration after checking that no orphan rows exist.

## Normalization rationale

- Account details live once in `users`; the unique email key prevents duplicate
  accounts.
- Questions and their choices are separate rows in `questions` and `options`,
  so choices are not repeated as columns on a question.
- Assessment answers are separate from assessments and reference the question
  and selected option instead of copying their text.
- Career skills are represented as rows in `career_skills`, allowing one
  career to have many skills and the same skill to be analyzed across careers.
- Profile fields and social links are separate from account credentials. The
  one-to-one profile uses `user_id` as its primary key; multiple social links
  use their own key.

The career catalogue also retains `careers.required_skills` as a multiline
text field for compatibility with current recommendation and display code.
`career_skills` is the row-based form used by skill reports. This means that
career skill data can be duplicated between the text field and skill rows;
that legacy compatibility field is a known denormalization. A future schema
migration can make `career_skills` the single source of truth after the PHP
read/write paths are migrated.

`assessments`, `assessment_answers`, and `ai_recommendations` are retained for
the earlier assessment workflow. The current quiz saves generated result text
in `career_recommendations` instead.

## SQL implementation in the project

`database_queries.sql` contains examples for:

- **CRUD:** `SELECT`, `INSERT`, `UPDATE`, and `DELETE` flows for accounts,
  questions/options, careers, and recommendations. Destructive sample deletes
  are commented out; the application runs its delete flows with specific IDs.
- **JOINs:** question-to-option, recommendation-to-user, and other related
  records.
- **Subqueries:** scalar counts plus `IN`, `EXISTS`, and `NOT EXISTS` examples.
- **Aggregates:** `COUNT`, `COUNT(DISTINCT ...)`, `GROUP BY`, and `HAVING`, also
  used by admin reports and question lists.

Views, a stored function, stored procedures and triggers are defined in
`database_advanced.sql` (Skill Profile, Learning Plan and DB Lab module). It adds the
`student_skills`, `saved_careers` and `career_audit` tables. See
[DATABASE_ADVANCED.md](DATABASE_ADVANCED.md) and the admin **DB Lab** page.
