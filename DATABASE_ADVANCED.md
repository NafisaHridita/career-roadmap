# Advanced database module (Skill Profile, Learning Plan, DB Lab)

Final-update guide for the individual criteria **B1–B4**. Everything here is live in the app:

- **Admin → DB Lab:** http://127.0.0.1:8080/admin/database_lab.php (shows and runs every object below)
- **Student → My Skill Profile:** http://127.0.0.1:8080/career/my_skills.php (uses the objects in a real feature)
- **SQL source:** [database_advanced.sql](database_advanced.sql) (import after `database.sql`; safe to run again)

## Summary

| Kind | Count | Names |
|---|---|---|
| New tables | 4 | `student_skills`, `saved_careers`, `skill_goals`, `career_audit` |
| Earlier tables (my part) | 2 | `login_attempts`, `activity_log` |
| Views | 6 | `v_career_overview`, `v_student_career_match`, `v_skill_demand`, `v_login_security`, `v_goal_progress`, `v_student_leaderboard` |
| Stored function | 1 | `fn_skill_match_percent` |
| Stored procedures | 6 | `sp_student_skill_gap`, `sp_top_matching_careers`, `sp_category_report`, `sp_unlock_login`, `sp_plan_goals`, `sp_compare_careers` |
| Triggers | 7 | `trg_student_skills_bi`, `trg_careers_ai`, `trg_careers_au`, `trg_careers_ad`, `trg_saved_careers_ai`, `trg_skill_goals_bu`, `trg_skill_goals_au` |
| New indexes | 3 + 4 keys | `idx_career_skills_name`, `idx_careers_category_demand`, `idx_activity_log_user`, plus the UNIQUE/FK indexes of the new tables |

---

## B1. Tables, keys, constraints, relationships, normalization (8 marks)

### ER diagram (my part)

```
users (PK user_id) 1 ──< N  student_skills (PK student_skill_id, FK user_id, UNIQUE(user_id, skill_name), CHECK)
users (PK user_id) 1 ──< N  saved_careers  (PK saved_id, FK user_id, FK career_id, UNIQUE(user_id, career_id)) N >── 1 careers (PK career_id)
careers 1 ──< N career_skills (FK career_id)
careers ··· career_audit   (career_id kept WITHOUT FK; rows written by triggers)
login_attempts (email, no FK)      activity_log (user_id, no FK)
```

`users ⟷ careers` is a **many-to-many** relationship, resolved by the junction table `saved_careers`.
DB Lab section 1 draws this diagram.

### Tables

| Table | Keys | Constraints | Why |
|---|---|---|---|
| [`student_skills`](database_advanced.sql#L18) | PK `student_skill_id`; UNIQUE `(user_id, skill_name)` | FK `user_id → users` ON DELETE CASCADE; CHECK name not blank; ENUM `skill_level` | A student's skills, one per row. Deleting a user deletes their skills. |
| [`saved_careers`](database_advanced.sql#L34) | PK `saved_id`; UNIQUE `(user_id, career_id)` | FK `user_id → users`, FK `career_id → careers`, both CASCADE | Junction table for users ⟷ careers; the same career cannot be saved twice. |
| [`career_audit`](database_advanced.sql#L51) | PK `audit_id`; INDEX `(career_id, changed_at)` | ENUM `action` | Change history. No FK on purpose: history must remain after a career is deleted. |
| `login_attempts` | PK `attempt_id`; INDEX `(email, attempted_at)` | NOT NULL, DEFAULT | No FK on email: attempts for wrong or unknown emails must be stored too. |
| `activity_log` | PK `log_id`; INDEX `action`, `created_at`, `user_id` | NOT NULL | No FK on user_id: audit history survives account deletion. |

### Normalization

- **1NF:** every cell holds one value. A student's skills are separate rows, not a comma list.
- **2NF:** each table has a single-column surrogate PK. The natural composite keys (`user_id, skill_name`) and (`user_id, career_id`) are enforced by UNIQUE, and the extra columns (`skill_level`, `note`, `saved_at`) depend on the whole pair.
- **3NF:** no transitive dependencies. Student name/email and career name/demand are **not copied**: they are reached through the foreign keys. Derived values such as match % and lock status are **computed** by a view or function, not stored, so there are no update anomalies.
- **Deliberate snapshots:** `career_audit.old_name/new_name` and `activity_log.user_name` copy values on purpose, because history must show what was true at that time.

---

## B2. SQL implementation (10 marks)

| Type | Where | What it shows |
|---|---|---|
| **CREATE** (INSERT) | [my_skills.php:21](career/my_skills.php#L21) | `INSERT … ON DUPLICATE KEY UPDATE` (upsert using the UNIQUE key), `INSERT IGNORE` for saving a career |
| **READ** (SELECT) | [my_skills.php:91](career/my_skills.php#L91) | skills list, saved careers JOIN careers |
| **UPDATE** | [my_skills.php:39](career/my_skills.php#L39) | `UPDATE student_skills SET skill_level …` |
| **DELETE** | [my_skills.php:49](career/my_skills.php#L49), [my_skills.php:65](career/my_skills.php#L65) | remove a skill, unsave a career |
| **JOINs** | [v_student_career_match](database_advanced.sql#L92) | `CROSS JOIN` users × careers, `JOIN` career_skills, `LEFT JOIN` student_skills |
| **Subqueries** | [sp_student_skill_gap](database_advanced.sql#L160), [v_career_overview](database_advanced.sql#L80), [sp_top_matching_careers](database_advanced.sql#L175) | `NOT EXISTS`, correlated `COUNT(*)`, `EXISTS` |
| **Aggregates** | [v_login_security](database_advanced.sql#L117), [sp_category_report](database_advanced.sql#L191) | `COUNT`, `SUM`, `MAX`, `ROUND`, `GROUP BY`, `WITH ROLLUP`, `CASE` |
| **Views** | [lines 80–127](database_advanced.sql#L80) | 4 views, used by the procedures, the student page and DB Lab |
| **Function** | [fn_skill_match_percent](database_advanced.sql#L135) | `DECLARE`, `SELECT … INTO`, `IF`, `RETURN` |
| **Procedures** | [lines 160–224](database_advanced.sql#L160) | IN/OUT parameters, transaction, `EXIT HANDLER` |
| **Triggers** | [lines 233–288](database_advanced.sql#L233) | BEFORE INSERT validation with `SIGNAL`; AFTER INSERT/UPDATE/DELETE audit; AFTER INSERT log |

How the app calls them: [advanced_db.php:86](includes/advanced_db.php#L86) `advancedQuery()` runs a prepared `CALL` and reads the extra result set a procedure returns.

---

## B3. Code walkthrough: how the app talks to the DB (6 marks)

1. **Connection:** [config/db.php](config/db.example.php) opens `mysqli` to `career_roadmap` with `utf8mb4`. PHP 8.1+ mysqli throws `mysqli_sql_exception` on errors.
2. **Install:** [advanced_db.php:14](includes/advanced_db.php#L14) splits `database_advanced.sql` (including `DELIMITER $$` blocks). [advanced_db.php:73](includes/advanced_db.php#L73) `advancedDbReady()` checks `information_schema` and installs whatever is missing. `tools/setup.php` and the DB Lab **Reinstall** button use the same file.
3. **Student flow: add a skill.** Form POST → [my_skills.php:21](career/my_skills.php#L21) prepared `INSERT` → trigger `trg_student_skills_bi` trims or rejects the name → on error the `catch` at [my_skills.php:73](career/my_skills.php#L73) shows the trigger's message → redirect (Post/Redirect/Get) → page reads `CALL sp_top_matching_careers` and `fn_skill_match_percent`.
4. **Skill Gap page:** [skills.php:18](career/skills.php#L18) pre-ticks boxes from `student_skills`. **Save ticked skills** posts to `my_skills.php` (`action=import`).
5. **Admin career change:** [careers.php:9](admin/careers.php#L9) sets `@app_user`. INSERT/UPDATE/DELETE on `careers` fires the audit triggers, which save the admin's name.
6. **Unlock:** Activity log → Unlock → [admin_tools.php:184](includes/admin_tools.php#L184) `CALL sp_unlock_login(?, ?, @removed)` → `SELECT @removed`.
7. **Safety:** every value goes through prepared statements (`bind_param`), so there is no SQL injection. `user_id` always comes from the session, so a student can only change their own rows (`WHERE … AND user_id = ?`).

---

## B4. Viva: DBMS concepts in my part (8 marks)

| Concept | Where to point |
|---|---|
| **Primary key** | Every table has a surrogate `AUTO_INCREMENT` PK. |
| **Candidate / composite key** | `UNIQUE(user_id, skill_name)`, `UNIQUE(user_id, career_id)` |
| **Foreign key + referential actions** | `ON DELETE CASCADE ON UPDATE CASCADE` on both new junction/child tables. DB Lab section 2 lists them live. |
| **CHECK / ENUM / NOT NULL / DEFAULT** | `chk_student_skill_name`, `skill_level ENUM`, `added_at DEFAULT CURRENT_TIMESTAMP` |
| **Index** | `idx_career_skills_name`: DB Lab section 3 runs `EXPLAIN` with and without it (`type=ref` vs `type=ALL`, 1 row vs 48 rows). Composite index `(category, demand_level)` follows the leftmost-prefix rule. |
| **Transaction / ACID** | `sp_unlock_login` (START TRANSACTION … COMMIT, EXIT HANDLER → ROLLBACK). Careers delete in `admin/careers.php`. DB Lab "Run transaction demo" shows a row disappearing after ROLLBACK. Note: AUTO_INCREMENT values are **not** rolled back. |
| **Trigger** | BEFORE vs AFTER; `NEW`/`OLD` row values; `SIGNAL SQLSTATE '45000'` stops a bad insert. DB Lab "Run trigger test". |
| **View** | A stored SELECT. It stores no data, so it is always current. |
| **Function vs procedure** | A function returns one value and can be used inside SELECT. A procedure is called with CALL, can return result sets and use OUT parameters and transactions. |
| **Normalization** | See B1. |

## Demo order (about 5 minutes)

1. **Student → My Skill Profile:** add `SQL`, try a blank skill (trigger blocks it), change a level, open **Missing skills**, press **☆ Save**.
2. **Skill Gap page:** boxes are pre-ticked from the profile. Tick more and press **Save ticked skills to my profile**.
3. **Admin → Careers:** add or edit a career, then open **DB Lab → 6 Triggers** to see the `career_audit` rows.
4. **DB Lab:** 1 ER diagram → 2 Keys → 3 EXPLAIN → 4 Views → 5 Procedures (change student/career, press Run) → 7 Transaction demo.
5. **Activity log → Unlock:** the log line ends with `(sp_unlock_login)`.
6. **Student → My Learning Plan:** pick a career, press **Create goals from missing skills** (`sp_plan_goals`), move a goal to **Done**: the triggers stamp `completed_at` and add the skill to the skill profile.
7. **Student → Compare:** two careers side by side (`sp_compare_careers`, a FULL OUTER JOIN built from LEFT JOIN UNION LEFT JOIN).
8. **Admin → Student Insights:** ranking with `RANK() OVER` / `NTILE(4) OVER`, most planned skills (GROUP BY … HAVING), students with no profile (anti-join), click a student for details.

## Added in the second update (#57–#60)

| Feature | Page | Database objects | SQL ideas to explain |
|---|---|---|---|
| My Learning Plan | [career/learning_plan.php](career/learning_plan.php) | `skill_goals` (2 FKs, UNIQUE, ENUM, CHECK), `sp_plan_goals`, `v_goal_progress`, `trg_skill_goals_bu`, `trg_skill_goals_au` | INSERT … SELECT with NOT EXISTS, OUT parameter + ROW_COUNT(), BEFORE vs AFTER UPDATE triggers, conditional SUM, DATEDIFF |
| Compare careers | [career/compare.php](career/compare.php) | `sp_compare_careers`, `v_career_overview`, `fn_skill_match_percent` | FULL OUTER JOIN emulated with LEFT JOIN UNION LEFT JOIN, GROUP BY, EXISTS |
| Student Insights (admin) | [admin/student_insights.php](admin/student_insights.php) | `v_student_leaderboard`, `v_goal_progress`, `sp_top_matching_careers` | Window functions RANK/NTILE, derived tables, scalar subqueries, GROUP BY … HAVING, anti-join, LIKE search with a prepared statement |

**Viva points**
- `CHECK (status = 'done' OR completed_at IS NULL)` keeps the row consistent; the BEFORE UPDATE trigger fills `completed_at`, so the app never sets it.
- The AFTER UPDATE trigger writes to another table (`student_skills`), which a BEFORE trigger should not do: the row change must succeed first.
- `INSERT IGNORE` with `UNIQUE(user_id, skill_name)` means running the plan twice never creates duplicate goals.
- MariaDB has no FULL OUTER JOIN; the UNION of two LEFT JOINs returns skills from either career.
- `RANK()` gives equal scores the same rank, `NTILE(4)` splits students into four groups.
