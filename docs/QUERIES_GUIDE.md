# Query Guide

## Files

| File | Contents |
|---|---|
| [`database_queries1.sql`](../database_queries1.sql) | All queries and tables, parts A–J. Runnable. |
| `docs/QUERIES_GUIDE.md` | This index |

Safe to run: every `INSERT`, `UPDATE` and `DELETE` is inside `START TRANSACTION … ROLLBACK`, so no data changes.

## How to Run

1. phpMyAdmin → `career_roadmap` → **SQL** tab
2. Paste the `SET @…` lines from the top of the file, then one part
3. Click **Go**

Whole file:
```powershell
C:\xampp\mysql\bin\mysql -u root career_roadmap < database_queries1.sql
```

## Marking Points

| Point | Part |
|---|---|
| CRUD – Create | B3, B6, C2, C3, G3, H3, H4, H5 |
| CRUD – Read | B1, C1, C4, C5, C6, C7, D2, E5, F1, G1, G2, H3 |
| CRUD – Update | C2, C6, H2, H3 |
| CRUD – Delete | B3, B5, C3, C6, D3 |
| Joins | A8, D2, D3, D4, E2, F3 |
| Subqueries | I1–I5 |
| Aggregates | B2, B4, C5, D1, E1–E7, F2, F3 |
| Transaction | C6 |
| Views / triggers / procedures | Not used by these features |
| Tables, keys, constraints, relationships, normalization | A1–A8, J |

## Query Index

Order: queries (B–H), subqueries (I), tables (A, J). Code links point to the `main` branch.

### B. Login & Security
| Part | Feature | Query | Code |
|---|---|---|---|
| B1 | #5, #7 | Find user by email | [login.php:41](https://github.com/NafisaHridita/career-roadmap/blob/main/login.php#L41) |
| B2 | #6 | Lockout: `COUNT`, `TIMESTAMPDIFF`, `INTERVAL` | [admin_tools.php:114](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L114) |
| B3 | #6 | Record attempt: `INSERT` / `DELETE` | [admin_tools.php:142](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L142) |
| B4 | #23 | Locked logins: `GROUP BY … HAVING` | [admin_tools.php:164](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L164) |
| B5 | #23 | Unlock: `DELETE` | [admin_tools.php:180](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L180) |
| B6 | #1 | Activity log: `INSERT` | [admin_tools.php:95](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L95) |

### C. Career Management
| Part | Feature | Query | Code |
|---|---|---|---|
| C1 | #13 | Duplicate check: `LOWER()` | [careers.php:16](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L16) |
| C2 | #16 | Add / edit: `INSERT`, `UPDATE` | [careers.php:64](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L64) |
| C3 | #10 | Skill rows: `DELETE` + `INSERT` | [module_helpers.php:42](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/module_helpers.php#L42) |
| C4 | #14, #16 | Search + filter: `LIKE` | [careers.php:106](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L106) |
| C5 | #15 | Totals: `COUNT` | [careers.php:114](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L114) |
| C6 | #12 | Safe delete: transaction | [careers.php:31](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L31) |
| C7 | #17 | Careers CSV | [export.php:13](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/export.php#L13) |

### D. AI Recommendations
| Part | Feature | Query | Code |
|---|---|---|---|
| D1 | #18 | Summary: `COUNT`, `COUNT DISTINCT`, `MAX` | [recommendations.php:43](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/recommendations.php#L43) |
| D2 | #19 | Search: `LEFT JOIN` + `LIKE` | [recommendations.php:35](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/recommendations.php#L35) |
| D3 | #20 | Delete | [recommendations.php:16-18](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/recommendations.php#L16-L18) |
| D4 | #21 | CSV: `LEFT JOIN` | [export.php:18](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/export.php#L18) |

### E. Reports (#22)
| Part | Query | Code |
|---|---|---|
| E1 | Cards: `COUNT` | [reports.php:16](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L16) |
| E2 | `COUNT DISTINCT` + `JOIN` | [reports.php:23](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L23) |
| E3 | `INTERVAL N DAY` | [reports.php:24](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L24) |
| E4 | Daily chart: `GROUP BY DATE()` | [reports.php:37](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L37) |
| E5 | `LIKE` count | [reports.php:43](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L43) |
| E6 | `COALESCE` + `GROUP BY` | [reports.php:51](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L51) |
| E7 | Top skills: `HAVING` + `LIMIT` | [reports.php:55](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L55) |
| E8 | Report time: `DATE_FORMAT(NOW())` | [reports.php:71](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L71) |

### F. Activity Log & CSV
| Part | Feature | Query | Code |
|---|---|---|---|
| F1 | #23 | Filter + search | [activity.php:34](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/activity.php#L34) |
| F2 | #23 | Today counts | [activity.php:39](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/activity.php#L39) |
| F3 | #24 | Students CSV: `LEFT JOIN` + `GROUP BY` | [export.php:23](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/export.php#L23) |

### G. Student Side
| Part | Feature | Query | Code |
|---|---|---|---|
| G1 | #26 | Skill Gap career list | [skills.php:3](https://github.com/NafisaHridita/career-roadmap/blob/main/career/skills.php#L3) |
| G2 | #30 | AI career catalog | [quiz_result.php:40](https://github.com/NafisaHridita/career-roadmap/blob/main/student/quiz_result.php#L40) |
| G3 | #30 | Save AI result | [quiz_result.php:94](https://github.com/NafisaHridita/career-roadmap/blob/main/student/quiz_result.php#L94) |

### H. Setup (#40)
| Part | Query | Code |
|---|---|---|
| H1 | Existing data: `COUNT` | [setup.php:22](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php#L22) |
| H2 | Fill empty fields: `UPDATE … IS NULL` | [setup.php:110](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php#L110) |
| H3 | Admin account: find, `INSERT` or `UPDATE` | [setup.php:40](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php#L40) |
| H4 | Sample careers: `INSERT` | [setup.php:86](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php#L86) |
| H5 | Sample questions and options: `INSERT` | [setup.php:136](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php#L136) |

### I. Subqueries
| Part | Type | Result |
|---|---|---|
| I1 | Scalar | Careers needing more skills than average |
| I2 | `IN` | Careers that need SQL |
| I3 | `NOT EXISTS` | Students without an AI result |
| I4 | Correlated | Skill count per career |
| I5 | Derived table | Emails with most failed logins |

## Tables

| Type | Table | Part |
|---|---|---|
| New table | `login_attempts` | A1 |
| New table | `activity_log` | A2 |
| Columns added | `careers.category`, `careers.demand_level` | A4 |
| Used | `careers`, `career_skills`, `career_recommendations`, `users`, `ai_recommendations` | A3, C, D, E, F |
| All 7 tables (CREATE TABLE) | | J |
| Setup only | `questions`, `options` (defined in `database.sql`) | H1, H5 |

## Table Design

| Table | Primary key | Keys / constraints | Relationship |
|---|---|---|---|
| `users` | `user_id` | UNIQUE `email`, `account_status` ENUM | 1 user → N `career_recommendations` |
| `careers` | `career_id` | `demand_level` ENUM | 1 career → N `career_skills` |
| `career_skills` | `career_skill_id` | FK `career_id` → `careers` | N skills → 1 career |
| `career_recommendations` | `recommendation_id` | FK `user_id` → `users` ON DELETE CASCADE | N results → 1 user |
| `ai_recommendations` | `recommendation_id` | FK `career_id` → `careers`, FK `assessment_id` | N rows → 1 career |
| `login_attempts` | `attempt_id` | INDEX `(email, attempted_at)` | By email |
| `activity_log` | `log_id` | INDEX `created_at`, INDEX `action` | By `user_id` (no FK, log keeps history) |

**Normalization**
- **1NF:** one value per cell; each skill is its own row in `career_skills`.
- **2NF:** single-column primary keys.
- **3NF:** login attempts and log events in their own tables; skills joined by `career_id`, not repeated.

### A. Tables
| Part | Feature | Query | Code |
|---|---|---|---|
| A1 | #6, #37 | `login_attempts` DDL | [admin_tools.php:22](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L22) |
| A2 | #1, #23, #38 | `activity_log` DDL | [admin_tools.php:31](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L31) |
| A3 | #10 | `career_skills` DDL | [database.sql:108](https://github.com/NafisaHridita/career-roadmap/blob/main/database.sql#L108) |
| A4 | #16, #39 | `SHOW COLUMNS` → `ALTER TABLE ADD COLUMN` | [module_helpers.php:13](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/module_helpers.php#L13) |
| A5 | — | Keys and constraints | — |
| A6 | — | Foreign keys | — |
| A7 | — | Indexes | — |
| A8 | — | Normalization proof (JOIN) | — |

## Queries by File

| File | Parts |
|---|---|
| [admin/reports.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php) | E1–E7 |
| [admin/careers.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php) | C1, C2, C4–C6 |
| [includes/admin_tools.php](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php) | A1, A2, B2–B6 |
| [includes/module_helpers.php](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/module_helpers.php) | A4, C3 |
| [admin/recommendations.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/recommendations.php) | D1–D3 |
| [admin/export.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/export.php) | C7, D4, F3 |
| [admin/activity.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/activity.php) | F1, F2 |
| [login.php](https://github.com/NafisaHridita/career-roadmap/blob/main/login.php) | B1 |
| [student/quiz_result.php](https://github.com/NafisaHridita/career-roadmap/blob/main/student/quiz_result.php) | G2, G3 |
| [career/skills.php](https://github.com/NafisaHridita/career-roadmap/blob/main/career/skills.php) | G1 |
| [tools/setup.php](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php) | H1, H2 |
| [database.sql](https://github.com/NafisaHridita/career-roadmap/blob/main/database.sql) | A1–A3 |

## Demo Order

1. B2 – lockout count
2. B4 – `GROUP BY … HAVING`
3. C1 – duplicate check
4. C6 – transaction + rollback
5. D2 – `LEFT JOIN` search
6. E4, E7 – `GROUP BY DATE()`, `HAVING`
7. F3 – `LEFT JOIN` + `GROUP BY`
8. I2, I3 – subqueries
9. J – tables, keys, foreign keys
10. A8 – normalization proof
