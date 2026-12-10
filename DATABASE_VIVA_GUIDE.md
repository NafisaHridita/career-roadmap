# Database viva guide

এই নোটটি CareerRoadmap-এর বর্তমান PHP ও SQL ফাইল দেখে তৈরি। ছবির `items`
table-এ `Lost`/`Found`/`Active` status যোগ করে `SUM()` করার উদাহরণটি এই
প্রজেক্টে নেই; সেটি আলাদা inventory example। CareerRoadmap-এ কাছাকাছি
aggregate কাজগুলো `COUNT()`, `MAX()`, `GROUP BY`, এবং `HAVING` দিয়ে করা হয়।

## Query count: viva-তে কী বলব

বর্তমান PHP source-এ **১৩০টি active MySQLi database call-site** আছে: `$conn->prepare()`
ও `$conn->query()` মিলিয়ে। এটি distinct SQL বাক্য বা মোট runtime execution-এর
সংখ্যা নয়। কোনো call loop বা page load-এ একাধিকবার চলতে পারে; আবার একটি
`prepare()` site-এ condition অনুযায়ী ভিন্ন SQL string-ও যেতে পারে। Commented-out
code গণনায় ধরা হয়নি।

| অংশ | PHP call-site |
|---|---:|
| Admin pages ও helpers | 65 |
| Student pages | 25 |
| Shared `includes/` helpers | 23 |
| `tools/setup.php` | 10 |
| `career/` pages | 4 |
| `login.php` ও `register.php` | 3 |
| **মোট** | **130** |

### File অনুযায়ী হিসাব

| ফাইল | Call-site |
|---|---:|
| `admin/activity.php` | 3 |
| `admin/add_question.php` | 2 |
| `admin/careers.php` | 9 |
| `admin/dashboard.php` | 1 |
| `admin/edit_question.php` | 5 |
| `admin/export.php` | 1 |
| `admin/manage_questions.php` | 4 |
| `admin/profile.php` | 11 |
| `admin/question_helpers.php` | 6 |
| `admin/question_list.php` | 4 |
| `admin/recommendations.php` | 5 |
| `admin/reports.php` | 9 |
| `admin/students.php` | 3 |
| `admin/students_list.php` | 2 |
| `career/career_list.php` | 1 |
| `career/common.php` | 1 |
| `career/recommendation.php` | 1 |
| `career/skills.php` | 1 |
| `includes/admin_tools.php` | 10 |
| `includes/module_helpers.php` | 13 |
| `login.php` | 1 |
| `register.php` | 2 |
| `student/dashboard.php` | 1 |
| `student/delete_account.php` | 2 |
| `student/profile.php` | 12 |
| `student/quiz.php` | 3 |
| `student/quiz_result.php` | 2 |
| `student/settings.php` | 5 |
| `tools/setup.php` | 10 |

`database.sql`-এ **১৩টি table definition** আছে। `database_queries.sql` হলো
শেখা/রেফারেন্সের query set; এটি PHP call-site count-এর অংশ নয় এবং import-এর
সময় নিজে থেকে চালানো হয় না।

## Query কোথায় কী কাজে লাগে

- **Authentication ও account:** `login.php`, `register.php`,
  `student/settings.php`, `student/profile.php`, `student/delete_account.php`;
  account খোঁজা, registration, profile/password update, account deletion।
- **Quiz ও question:** `student/quiz.php`, `student/quiz_result.php`,
  `admin/add_question.php`, `admin/edit_question.php`,
  `admin/manage_questions.php`, `admin/question_list.php`;
  প্রশ্ন/option পড়া, যোগ, সম্পাদনা, অনুমোদন ও মুছে ফেলা।
- **Career ও skills:** `admin/careers.php`, `career/common.php`,
  `career/career_list.php`, `career/skills.php`;
  career catalogue ও skill data পড়া/পরিবর্তন। `admin/market_trends.php`-এর
  পুরোনো CRUD code commented-out, তাই ১৩০ call-site-এর হিসাবে নেই।
- **Admin reports:** `admin/activity.php`, `admin/reports.php`,
  `admin/recommendations.php`, `admin/export.php`;
  log, recommendation, signup, career ও skill-এর তালিকা এবং হিসাব।
- **Shared setup/security:** `includes/admin_tools.php`,
  `includes/module_helpers.php`, `admin/question_helpers.php`,
  `tools/setup.php`;
  helper table তৈরি, schema column পরীক্ষা/যোগ, login-attempt limit, activity log
  এবং admin/sample data setup।

## Subquery কোথায়

বর্তমান runnable PHP code-এ **দুটি subquery** আছে—দুটিই
`student/delete_account.php`-এ:

1. `DELETE FROM assessment_answers WHERE assessment_id IN (SELECT assessment_id FROM assessments WHERE user_id=?)`
2. `DELETE FROM ai_recommendations WHERE assessment_id IN (SELECT assessment_id FROM assessments WHERE user_id=?)`

ভেতরের `SELECT` ওই student-এর assessment ID বের করে; বাইরের `DELETE` সেই
assessment-গুলোর answer/recommendation মুছে। এগুলো পুরোনো assessment schema-র
cleanup; বর্তমান quiz result `career_recommendations`-এ সংরক্ষিত হয়।

`database_queries.sql`-এ শেখার জন্য আরও চার ধরনের subquery উদাহরণ আছে:

- scalar subquery: প্রতিটি প্রশ্নের option count — প্রায় line 442
- `IN`: recommendation থাকা student — প্রায় line 453
- `EXISTS`: অন্তত একটি skill থাকা career — প্রায় line 462
- `NOT EXISTS`: skill row নেই এমন career — প্রায় line 473

এই চারটি reference query, PHP app-এর runtime subquery count-এর অংশ নয়।

## JOIN কোথায়

- `student/quiz.php`: `questions JOIN options` — প্রশ্নের সঙ্গে choices দেখায়।
- `admin/manage_questions.php` ও `admin/question_list.php`:
  `questions LEFT JOIN options` — option না থাকলেও question list-এ থাকে; `COUNT`
  দিয়ে option সংখ্যা দেখায়।
- `admin/recommendations.php` ও `admin/export.php`:
  `career_recommendations LEFT JOIN users` — ফলাফলের সঙ্গে student-এর নাম/email।
- `admin/reports.php`: recommendation-এর সঙ্গে `users` join করে student count।
- `database_queries.sql`: একই ধরনের JOIN-এর runnable example আছে।

## Aggregate কোথায়

- **Question list:** `admin/manage_questions.php`, `admin/question_list.php`-এ
  `COUNT(options)` + `GROUP BY` দিয়ে প্রতি প্রশ্নের option count।
- **Login/security:** `includes/admin_tools.php`-এ `COUNT`, `MAX`,
  `GROUP BY`, `HAVING` দিয়ে failed login গণনা ও lockout নির্ধারণ।
- **Activity:** `admin/activity.php`-এ আজকের মোট ও ব্যর্থ activity `COUNT`।
- **Reports:** `admin/reports.php`-এ student, career, recommendation, login,
  signup, category ও skill-এর `COUNT`; category/skill অনুযায়ী `GROUP BY` এবং
  top skills বাছতে `HAVING`।
- **Recommendation summary:** `admin/recommendations.php`-এ `COUNT`,
  `COUNT(DISTINCT user_id)`, `MAX(created_at)`।
- **Export:** `admin/export.php`-এ প্রতি student-এর recommendation count।
- **SQL reference:** `database_queries.sql`-এ `COUNT`, `GROUP BY`, `HAVING`
  উদাহরণ আছে।

এই প্রজেক্টে `SUM()`-ভিত্তিক Lost/Found/Active status query নেই। View, trigger,
বা stored procedure-ও সংজ্ঞায়িত হয়নি; বর্তমান কাজগুলো PHP prepared query-তেই
হয়।

## ছোট viva উত্তর

**প্রশ্ন: Database query মোট কয়টি?**  
**উত্তর:** PHP source-এ ১৩০টি active MySQLi query call-site আছে। এটা execution
count নয়—user action ও loop অনুযায়ী একই call একাধিকবার চলতে পারে।

**প্রশ্ন: Subquery কোথায় ব্যবহার হয়েছে?**  
**উত্তর:** Account delete করার সময় `student/delete_account.php`-এ দুটি `IN`
subquery দিয়ে ঐ user-এর assessment-এর child rows আগে delete করা হয়।

**প্রশ্ন: JOIN ও aggregate-এর উদাহরণ?**  
**উত্তর:** Quiz page-এ question-এর সঙ্গে options JOIN হয়। Admin question list-এ
`COUNT`/`GROUP BY` দিয়ে options গোনা হয়; reports-এ `COUNT` ও category অনুযায়ী
grouping আছে।

**প্রশ্ন: Screenshot-এর `SUM()` query কি এই project-এর?**  
**উত্তর:** না। ওটা `items` table-এর Lost/Found example। এই project-এ report-এর
জন্য মূলত `COUNT`, `MAX`, `GROUP BY`, `HAVING` ব্যবহার করা হয়েছে।
