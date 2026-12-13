# Merged feature-এর Query Guide

এই guide-এ main branch-এ merge হওয়া feature-এর সব SQL query এক জায়গায় রাখা আছে, যাতে:

1. **Demo-তে** phpMyAdmin-এ চালিয়ে দেখানো যায়
2. **নিজে পড়ে** বোঝা আর মুখস্থ করা যায়
3. প্রতিটা query **কোন feature-এর, কোন file-এর কোন লাইনে** আছে তা এক নজরে পাওয়া যায়

| File | কী আছে |
|---|---|
| [`database_queries1.sql`](../database_queries1.sql) (repo-র root-এ) | সব query, অংশ A থেকে I পর্যন্ত। সরাসরি চালানো যায় |
| `docs/MERGED_QUERIES_GUIDE.md` (এই file) | বাংলায় ব্যাখ্যা, কোথায় কোন code, demo-র ক্রম, viva প্রশ্ন |

> **নিরাপদ:** SQL file-এর সব `INSERT`, `UPDATE` আর `DELETE` চলে `START TRANSACTION … ROLLBACK`-এর ভেতরে। তাই পুরো file চালালেও database-এর কোনো data বদলায় না।

---

## ১. কীভাবে চালাবেন

### phpMyAdmin দিয়ে (demo-র জন্য সবচেয়ে ভালো)
1. XAMPP-এ **Apache** আর **MySQL** চালু করুন।
2. খুলুন http://localhost/phpmyadmin
3. বাঁ দিক থেকে **career_roadmap** database-এ click করুন।
4. উপরে **SQL** tab-এ যান।
5. `database_queries1.sql` থেকে প্রথমে উপরের **`SET @…`** লাইনগুলো copy করুন।
6. এরপর যে অংশটা দেখাতে চান (যেমন **B2**) সেটা copy করুন।
7. দুটো একসাথে paste করে **Go** চাপুন।
8. নিচে ফলাফলের table আসবে।

### Terminal দিয়ে (পুরো file একবারে)
```powershell
C:\xampp\mysql\bin\mysql -u root career_roadmap < database_queries1.sql
```

---

## ১.১ Marking-এর কোন point কোথায়

| Marking point | `database_queries1.sql`-এর কোন অংশে |
|---|---|
| Tables designed, keys, constraints, relationships, normalization | **অংশ A** (A1–A8) |
| CRUD: Create | B3, B6, C2, C3, G3 |
| CRUD: Read | B1, C1, C4, C7, D2, F1, G1, G2 |
| CRUD: Update | C2, C6, H2 |
| CRUD: Delete | B3, B5, C3, C6, D3 |
| Joins | D2, D3, D4, F3 (LEFT JOIN), E2 (JOIN), A8 (JOIN) |
| Subqueries | **অংশ I** (I1–I5) |
| Aggregates | B2, B4, C5, D1, E1–E7, F2, F3 (COUNT, COUNT DISTINCT, MAX, GROUP BY, HAVING) |
| Transaction | C6 |
| Views / triggers / procedures | এই feature-গুলোতে ব্যবহার হয়নি |

### Table design সহজ ভাষায় (অংশ A)

| Table | Primary key | অন্য key বা constraint | Relationship |
|---|---|---|---|
| `careers` | `career_id` | `demand_level` ENUM (শুধু High, Medium, Low) | 1টা career → অনেক `career_skills` |
| `career_skills` | `career_skill_id` | FOREIGN KEY `career_id` → `careers` | অনেক skill → 1টা career |
| `login_attempts` | `attempt_id` | INDEX `(email, attempted_at)`, NOT NULL, DEFAULT | Email দিয়ে login-এর সাথে যুক্ত |
| `activity_log` | `log_id` | INDEX `created_at`, INDEX `action` | `user_id` দিয়ে users-এর সাথে যুক্ত (ইচ্ছা করেই FK নেই, user মুছলেও log থাকে) |

**কেন normalized:**
- **1NF:** প্রতিটা ঘরে একটা মান। Skill কমা দিয়ে একসাথে না রেখে `career_skills`-এ আলাদা row।
- **2NF:** প্রতিটা table-এর primary key একটা column, তাই key-এর অর্ধেকের উপর কোনো column নির্ভর করে না।
- **3NF:** Login attempt আর log আলাদা table-এ, `users`-এর ভেতরে অতিরিক্ত column হিসেবে নয়। Skill অন্য table-এ বারবার লেখা নেই, দরকার হলে `career_id` দিয়ে JOIN করা হয়।

---

## ২. কোন query কোথায় (feature → SQL file-এর অংশ → app-এর code)

Code-এর link খুললে GitHub-এর **main** branch-এ ঠিক সেই লাইনটা দেখা যাবে।

### A. Table (DDL)
| অংশ | Feature | Query | App-এর code |
|---|---|---|---|
| A1 | #37, #38 Login attempts table | `CREATE TABLE login_attempts … INDEX (email, attempted_at)` | [admin_tools.php:22](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L22) |
| A2 | #38 Activity log table | `CREATE TABLE activity_log … INDEX (created_at), INDEX (action)` | [admin_tools.php:31](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L31) |
| A3 | #10 Skill-এর table | `career_skills`, প্রতিটা skill আলাদা row | [database.sql:108](https://github.com/NafisaHridita/career-roadmap/blob/main/database.sql#L108) |
| A4 | #16, #39 নতুন column আর auto-update | `SHOW COLUMNS … LIKE` → `ALTER TABLE … ADD COLUMN` | [module_helpers.php:13](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/module_helpers.php#L13) |
| A5 | Key আর constraint | `information_schema.TABLE_CONSTRAINTS` | — |
| A6 | Relationship (FK) | `information_schema.KEY_COLUMN_USAGE` | — |
| A7 | Index | `SHOW INDEX FROM login_attempts` | — |
| A8 | Normalization-এর প্রমাণ | `careers JOIN career_skills` | — |

### B. Login ও Security
| অংশ | Feature | Query | App-এর code |
|---|---|---|---|
| B1 | #5, #7 Login | `SELECT … FROM users WHERE email = ?` | [login.php:41](https://github.com/NafisaHridita/career-roadmap/blob/main/login.php#L41) |
| B2 | #6 Lockout check | `COUNT(*)`, `TIMESTAMPDIFF`, `MAX`, `INTERVAL 15 MINUTE` | [admin_tools.php:114](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L114) |
| B3 | #6 Login-এর চেষ্টা লেখা | `INSERT INTO login_attempts`, সফল হলে `DELETE` | [admin_tools.php:142](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L142) |
| B4 | #23 এখন lock করা email | `GROUP BY email, ip_address HAVING COUNT(*) >= 5` | [admin_tools.php:164](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L164) |
| B5 | #23 Unlock button | `DELETE FROM login_attempts WHERE email = ? AND success = 0` | [admin_tools.php:180](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L180) |
| B6 | #1 সব ঘটনার log | `INSERT INTO activity_log (…)` | [admin_tools.php:95](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php#L95) |

### C. Career Management
| অংশ | Feature | Query | App-এর code |
|---|---|---|---|
| C1 | #13 Duplicate আটকানো | `WHERE LOWER(career_name) = LOWER(?) AND career_id <> ?` | [careers.php:16](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L16) |
| C2 | #16 Career যোগ আর edit | `INSERT INTO careers (… category, demand_level)`, `UPDATE careers SET …` | [careers.php:64](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L64), [77](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L77) |
| C3 | #10 Skill row | `DELETE FROM career_skills` → প্রতিটা skill-এর জন্য `INSERT` | [module_helpers.php:42](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/module_helpers.php#L42) |
| C4 | #14, #16 Search + filter | তিনটা column-এ `LIKE`, `AND category = ? AND demand_level = ?` | [careers.php:106](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L106) |
| C5 | #15 মোট সংখ্যা | `SELECT COUNT(*) FROM careers` | [careers.php:114](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L114) |
| C6 | #12 নিরাপদ delete | **Transaction:** `DELETE` skill → `UPDATE` AI result → `DELETE` career | [careers.php:31-45](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php#L31-L45) |
| C7 | #17 Careers CSV | `SELECT … FROM careers ORDER BY career_name` | [export.php:13](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/export.php#L13) |

### D. AI Recommendations (admin)
| অংশ | Feature | Query | App-এর code |
|---|---|---|---|
| D1 | #18 Summary | `COUNT(*)`, `COUNT(DISTINCT user_id)`, `MAX(created_at)` | [recommendations.php:43](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/recommendations.php#L43) |
| D2 | #19 Search | `LEFT JOIN users … WHERE u.name LIKE ? OR …` | [recommendations.php:35-38](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/recommendations.php#L35-L38) |
| D3 | #20 Delete | `SELECT u.name …`, তারপর `DELETE FROM career_recommendations` | [recommendations.php:16-18](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/recommendations.php#L16-L18) |
| D4 | #21 CSV | `LEFT JOIN users` | [export.php:18](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/export.php#L18) |

### E. Reports (#22)
| অংশ | কী দেখায় | Query | App-এর code |
|---|---|---|---|
| E1 | 8টা card | প্রতিটা card-এর জন্য একটা `COUNT(*)` | [reports.php:16-21](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L16-L21) |
| E2 | Quiz দেওয়া student | `COUNT(DISTINCT …) + JOIN` | [reports.php:23](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L23) |
| E3 | Login আর failed login | `NOW() - INTERVAL 14 DAY` | [reports.php:24-25](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L24-L25) |
| E4 | দৈনিক chart | `GROUP BY DATE(created_at)` | [reports.php:37-38](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L37-L38) |
| E5 | সবচেয়ে বেশি suggest হওয়া career | `result_text LIKE '%career%'` | [reports.php:43](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L43) |
| E6 | Category আর Demand | `COALESCE(NULLIF(…))` + `GROUP BY` | [reports.php:51-52](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L51-L52) |
| E7 | সবচেয়ে দরকারি skill | `GROUP BY … HAVING … LIMIT 8` | [reports.php:55](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php#L55) |

### F. Activity Log (#23) ও CSV (#24)
| অংশ | Feature | Query | App-এর code |
|---|---|---|---|
| F1 | Filter + search | `WHERE action = ? AND (… LIKE ?) ORDER BY log_id DESC LIMIT 200` | [activity.php:34](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/activity.php#L34) |
| F2 | উপরের pill | `COUNT(*) … created_at >= CURDATE()` | [activity.php:39-40](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/activity.php#L39-L40) |
| F3 | Students CSV | `LEFT JOIN … GROUP BY u.user_id` | [export.php:23](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/export.php#L23) |

### G. Student-এর দিক
| অংশ | Feature | Query | App-এর code |
|---|---|---|---|
| G1 | #26 Skill Gap | career-এর তালিকা SELECT (match % হিসাব হয় PHP-তে) | [skills.php:3](https://github.com/NafisaHridita/career-roadmap/blob/main/career/skills.php#L3) |
| G2 | #30 AI-কে পাঠানো career catalog | `SELECT career_name, description, required_skills FROM careers` | [quiz_result.php:40](https://github.com/NafisaHridita/career-roadmap/blob/main/student/quiz_result.php#L40) |
| G3 | #30 AI-এর ফল save | `INSERT INTO career_recommendations` | [quiz_result.php:94](https://github.com/NafisaHridita/career-roadmap/blob/main/student/quiz_result.php#L94) |

### H. প্রথমবারের Setup (#40)
| অংশ | কী করে | Query | App-এর code |
|---|---|---|---|
| H1 | আগে থেকে আছে কিনা দেখে | `COUNT(*)` admin, career আর প্রশ্নের | [setup.php:22](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php#L22) |
| H2 | শুধু খালি ঘর পূরণ করে | `UPDATE … WHERE (category IS NULL OR category = '')` | [setup.php:110](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php#L110) |

### যে feature-এ কোনো query নেই
এগুলোর কাজ PHP, JavaScript বা setting দিয়ে হয়, তাই এদের SQL লাগে না:
- #2, #4, #8, #9, #11: PHP
- #3: JavaScript
- #25, #35: session check
- #27–#29: AI prompt আর design
- #31–#34: AI-এর setting
- #36, #41–#44: file, documentation আর CI

---

## ২.১ File অনুযায়ী: কোন merge হওয়া file-এ কী query

নিচের 11টা file-এ ashasuborna account থেকে merge হওয়া query আছে। এগুলো 16–19 Nov-এর commit, merge হয়েছে PR #1 আর তার আগের commit দিয়ে।

| File (GitHub main) | Query | SQL file-এর অংশ |
|---|---|---|
| [admin/reports.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/reports.php) | COUNT, COUNT DISTINCT + JOIN, INTERVAL, GROUP BY DATE, COALESCE, GROUP BY + HAVING | E1–E7 |
| [admin/careers.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/careers.php) | INSERT, UPDATE, LOWER() duplicate check, LIKE search, filter, COUNT, transaction delete | C1, C2, C4–C6 |
| [includes/admin_tools.php](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/admin_tools.php) | CREATE TABLE, lockout COUNT + TIMESTAMPDIFF, INSERT/DELETE login_attempts, GROUP BY + HAVING, INSERT activity_log | A1, A2, B2–B6 |
| [includes/module_helpers.php](https://github.com/NafisaHridita/career-roadmap/blob/main/includes/module_helpers.php) | SHOW COLUMNS + ALTER TABLE, skill row DELETE + INSERT | A4, C3 |
| [admin/recommendations.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/recommendations.php) | COUNT, COUNT DISTINCT, MAX, LEFT JOIN search, DELETE | D1–D3 |
| [admin/export.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/export.php) | 3টা CSV query, LEFT JOIN + GROUP BY | C7, D4, F3 |
| [admin/activity.php](https://github.com/NafisaHridita/career-roadmap/blob/main/admin/activity.php) | WHERE + LIKE filter, COUNT … CURDATE() | F1, F2 |
| [login.php](https://github.com/NafisaHridita/career-roadmap/blob/main/login.php) | SELECT user by email | B1 |
| [student/quiz_result.php](https://github.com/NafisaHridita/career-roadmap/blob/main/student/quiz_result.php) | Career catalog SELECT | G2 |
| [tools/setup.php](https://github.com/NafisaHridita/career-roadmap/blob/main/tools/setup.php) | COUNT, INSERT, UPDATE শুধু খালি ঘরে | H1, H2 |
| [database.sql](https://github.com/NafisaHridita/career-roadmap/blob/main/database.sql) | CREATE TABLE login_attempts, activity_log, career_skills | A1–A3 |

এই commit-গুলো GitHub-এ দেখুন: https://github.com/NafisaHridita/career-roadmap/commits/main?author=ashasuborna

---

## ৩. Subquery নিয়ে সত্যি কথা

- Merge হওয়া page-গুলোতে **কোনো subquery নেই।** সেখানে কাজ হয়েছে JOIN, aggregate, GROUP BY + HAVING আর transaction দিয়ে।
- SQL file-এর **অংশ I**-এ 5টা subquery আছে **শুধু অনুশীলনের জন্য।** একই table থেকে নতুন প্রশ্নের উত্তর বের করে, app-এর কোনো page এগুলো চালায় না:

| অংশ | ধরন | কী বের করে |
|---|---|---|
| I1 | Scalar subquery (`> (SELECT AVG …)`) | গড়ের চেয়ে বেশি skill লাগে এমন career |
| I2 | `IN (SELECT …)` | কোন career-এ SQL লাগে |
| I3 | `NOT EXISTS (SELECT …)` | কোন student এখনো AI result পায়নি |
| I4 | Correlated subquery (`SELECT`-এর ভেতরে) | প্রতিটা career-এর skill সংখ্যা |
| I5 | Derived table (`FROM (SELECT …) t`) | কোন email-এ সবচেয়ে বেশি ভুল login |

---

## ৪. Concept সহজ ভাষায়

| Concept | এক লাইনে | কোথায় দেখবেন |
|---|---|---|
| **DDL** | Table বানানো বা বদলানো (`CREATE`, `ALTER`) | A1–A4 |
| **DML** | Data যোগ, বদল বা মোছা (`INSERT`, `UPDATE`, `DELETE`) | B3, C2, C3 |
| **WHERE + LIKE** | শর্ত দিয়ে খোঁজা। `%` মানে "যেকোনো লেখা" | C4, D2, F1 |
| **LOWER()** | সব ছোট হাতের অক্ষর করে তুলনা, তাই `Data` আর `data` একই ধরা হয় | C1 |
| **JOIN** | দুই table-এর মিলে যাওয়া row জোড়া লাগায় | E2 |
| **LEFT JOIN** | বাঁ দিকের সব row রাখে, ডানে মিল না থাকলেও (যেমন 0 result-এর student) | D2, F3 |
| **COUNT / COUNT DISTINCT / MAX** | গোনা, আলাদা মান গোনা, সবচেয়ে বড় মান | D1, E1 |
| **GROUP BY** | একই মানের row-গুলোকে এক দলে এনে প্রতি দলের হিসাব | E4, E6 |
| **HAVING** | GROUP BY-এর **পরে** দলের উপর শর্ত (WHERE কাজ করে GROUP BY-এর আগে) | B4, E7 |
| **INTERVAL / NOW() / CURDATE()** | তারিখের হিসাব, যেমন "গত 14 দিন" | B2, E3 |
| **COALESCE / NULLIF** | খালি বা NULL মানের জায়গায় "Not set" দেখায় | E6 |
| **Transaction** | কয়েকটা কাজ একসাথে: হয় সব হবে (COMMIT), নয়তো কিছুই না (ROLLBACK) | C6 |
| **Prepared statement** | App-এ মান বসে `?` দিয়ে, তাই SQL injection হয় না | সব query |
| **Index** | বই-এর সূচির মতো, খোঁজা দ্রুত করে | A1, A2 |

---

## ৫. Demo-র ক্রম (10 মিনিটে)

1. **A1:** `SHOW CREATE TABLE login_attempts` চালান। Table আর index দেখান।
2. **B1 → B2:** Login query, তারপর lockout-এর হিসাব। বলবেন: "5 বার ভুল হলে 15 মিনিট lock।"
3. **B4:** `GROUP BY … HAVING` দিয়ে এখন lock করা email-এর তালিকা।
4. **C1:** `@new_name = 'data analyst'` দিয়ে চালান। Data Analyst পাওয়া যাবে, তাই app duplicate আটকাবে।
5. **C4:** Search আর filter।
6. **C6:** Transaction চালান।
   - ভেতরে career-এর সংখ্যা 1 কমে।
   - ROLLBACK-এর পরে আবার আগের সংখ্যা ফিরে আসে।
   - এটাই atomicity।
7. **D1, D2:** Summary আর LEFT JOIN search।
8. **E4 → E7:** দৈনিক chart (`GROUP BY DATE`) আর top skill (`HAVING`)।
9. **F3:** LEFT JOIN + GROUP BY। যে student-এর কোনো result নেই, তাকেও 0 দেখায়।
10. **I2 / I3:** Subquery-র উদাহরণ। বলবেন: "এগুলো একই table থেকে অনুশীলনের subquery।"

---

## ৬. Viva-র সম্ভাব্য প্রশ্ন

**প্রশ্ন: WHERE আর HAVING-এর পার্থক্য কী?**
উত্তর: WHERE row বাছাই করে GROUP BY-এর আগে। HAVING দল বাছাই করে GROUP BY-এর পরে। যেমন B4-এ `HAVING COUNT(*) >= 5` দিয়ে শুধু 5 বা তার বেশি ভুল করা email রাখি।

**প্রশ্ন: JOIN আর LEFT JOIN-এর পার্থক্য কী?**
উত্তর: JOIN রাখে শুধু দুই দিকে মিল থাকা row। LEFT JOIN বাঁ দিকের সব row রাখে। F3-এ LEFT JOIN দিয়েছি, যাতে result না থাকা student-ও তালিকায় 0 নিয়ে আসে।

**প্রশ্ন: Delete-এ transaction কেন?**
উত্তর: তিনটা কাজ আছে। মাঝপথে একটা ব্যর্থ হলে database এলোমেলো হয়ে যেত। Transaction থাকলে হয় তিনটাই হয়, নয়তো ROLLBACK হয়ে কোনোটাই হয় না।

**প্রশ্ন: Duplicate নাম কীভাবে আটকাও?**
উত্তর: `LOWER(career_name) = LOWER(?)` দিয়ে বড়-ছোট হাতের অক্ষরের তফাত ছাড়া মেলাই। `career_id <> ?` দিয়ে edit হওয়া career-টাকে বাদ দিই।

**প্রশ্ন: SQL injection কীভাবে আটকাও?**
উত্তর: সব query prepared statement। ব্যবহারকারীর লেখা `?`-এর জায়গায় আলাদা করে পাঠানো হয়, SQL-এর অংশ হিসেবে চলে না।

**প্রশ্ন: Lockout-এর হিসাব কীভাবে হয়?**
উত্তর: `login_attempts`-এ গত 15 মিনিটের ভুল চেষ্টা `COUNT(*)` করি। 5 বা তার বেশি হলে lock। `TIMESTAMPDIFF` দিয়ে কত সেকেন্ড বাকি তা বের করি।

**প্রশ্ন: তোমার merge হওয়া অংশে subquery আছে?**
উত্তর: Page-গুলোতে নেই, সেখানে JOIN আর aggregate দিয়ে কাজ হয়েছে। একই table থেকে subquery-র 5টা অনুশীলন SQL file-এর অংশ I-এ আছে।
