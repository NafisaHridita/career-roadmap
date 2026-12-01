# CareerRoadmap

CareerRoadmap is a PHP and MySQL web application for student career exploration. Students answer a field-filtered interest quiz, review AI-generated career suggestions, explore career information, and build a learning plan for a path they choose. Administrators manage quiz questions and career data and review reports.

Career suggestions are starting points for exploration. They are not guarantees of a student's ability, admission, or employment.

## Features

### Student portal

- **Verified registration and account access:** students register with an email and password, then confirm the email with a six-digit code. Students can log in after verification; admin review does not block login.
- **Career interest quiz:** approved questions are presented one at a time. A filter icon and dropdown let a student choose a study field; the quiz then shows matching questions. “All fields” is also available.
- **Career recommendations:** quiz answers and the admin career catalog are sent to the configured AI provider. A structured result provides ten career options, evidence from the answers, day-to-day work, skills to build, a practical first step, and a reality check.
- **Choose a career path:** each recommendation links to its own roadmap page. The student chooses a path first; the separate page builds a four-stage, 12-week plan for that career.
- **Career Explorer:** browse career descriptions and required skills.
- **Skill Gap Checker:** select skills already known to see a match estimate and remaining skills.
- **Learning roadmaps:** request an AI learning plan, including a plan focused on skills still to build.
- **AI Career Assistant:** ask questions about careers, skills, and learning options.
- **Recommendation history, profile, settings, and account deletion.**
- **Password recovery:** students can request an email link to reset a forgotten password.

The quiz and question tools share these study fields:

`Arts`, `Commerce`, `Science`, `Finance`, `Engineering`, `Business & Management`, `Computing & Information Technology`, `Medicine & Health Sciences`, `Law & Legal Studies`, `Education & Teaching`, `Social Sciences`, `Agriculture & Environmental Studies`, `Design & Creative Arts`, `Media & Communication`, `Architecture & Built Environment`, `Hospitality & Tourism`, and `Vocational & Technical Studies`.

### Admin portal

- **Dashboard:** entry points for student management, quiz questions, careers, and saved recommendations.
- **Question generation and review:** generate AI-drafted questions for a selected field; drafts are saved as pending. Edit, approve, reject, or delete questions.
- **Question lists and filters:** edit approved questions after approval, filter question lists by study field, and bulk-delete selected approved questions.
- **Career management:** add, edit, search, and remove careers; maintain descriptions, required skills, categories, and demand levels.
- **AI recommendations:** search saved student results, show or hide details, print a result, export CSV, or remove a result.
- **Reports and analytics:** review registrations, quiz results, career recommendations, categories, demand, and skills.
- **Activity log:** inspect account and admin activity, search or filter events, and unlock a locked login.
- **Student list tools, admin profile, and CSV exports.**

### Account and data safeguards

- Passwords are stored as hashes.
- Login creates a new session ID and limits repeated incorrect password attempts.
- Student and admin pages check the signed-in role.
- Verification codes and password-reset links expire; reset tokens are stored as hashes.
- `.env` and `config/db.php` are local configuration files and are excluded from Git. `.htaccess` blocks direct web access to `.env`.

## Technology

- PHP 8.1 or later with MySQLi and `mysqlnd`
- MySQL or MariaDB
- Apache; XAMPP is the documented local setup
- HTML, CSS, and JavaScript
- Optional AI provider: xAI Grok or local Ollama
- SMTP account for registration verification and password-reset email

No Composer or npm install is required.

## Project structure

| Path | Purpose |
|---|---|
| `student/` | Student dashboard, quiz, career results, selected-path roadmap, profile, settings, and AI assistant |
| `admin/` | Admin dashboard, question tools, career management, recommendations, reports, activity, and exports |
| `career/` | Career Explorer, career details, skill matching, roadmap, and recommendation history |
| `ai/` | Shared AI configuration and question, recommendation, roadmap, and assistant generation |
| `includes/` | Authentication, email verification, password reset, admin tools, and shared module helpers |
| `config/db.example.php` | Template for the local database connection |
| `database.sql` | `career_roadmap` database schema |
| `database_queries.sql` | Readable examples of SELECT, JOIN, INSERT, UPDATE, DELETE, grouping, and subqueries for the project schema |
| `tools/setup.php` | Command-line first-admin setup and optional sample data |
| `assets/` | Styles, scripts, images, and profile uploads |
| `DEMO_GUIDE.md` | Demo walkthrough, feature checks, and troubleshooting notes |

## Setup on Windows with XAMPP

### 1. Install and place the project

Install XAMPP with PHP 8.1+ and MySQL/MariaDB. Put the project folder here:

```text
C:\xampp\htdocs\CareerRoadmap
```

Open the XAMPP Control Panel and start **Apache** and **MySQL**.

### 2. Create the database

1. Open [http://localhost/phpmyadmin](http://localhost/phpmyadmin).
2. Choose **Import** and select the project's `database.sql`.
3. Start the import. The script creates the `career_roadmap` database and its tables; you do not need to create the database first.

The schema import uses `CREATE TABLE IF NOT EXISTS`, so importing it again preserves existing rows. To carry over real project data from another computer, use a private export of that computer's database instead of relying on the schema file alone; see [Moving the project to another computer](#moving-the-project-to-another-computer).

### 3. Configure the database connection

From PowerShell in the project folder, copy the template:

```powershell
Copy-Item config/db.example.php config/db.php
```

Edit `config/db.php` if the local MySQL host, username, password, or database name differs. The template uses:

```php
new mysqli('127.0.0.1', 'root', '', 'career_roadmap');
```

`config/db.php` is intentionally ignored by Git. Do not commit real database credentials.

### 4. Configure email and AI

Create the local environment file:

```powershell
Copy-Item .env.example .env
```

Edit `.env` and replace the example values. Keep this file private.

#### Email delivery

Email is used for student verification and password reset. Configure an SMTP provider that supports username/password SMTP authentication. For Gmail, use an App Password rather than your usual account password:

```ini
APP_BASE_URL=http://localhost/CareerRoadmap
MAIL_FROM_ADDRESS=your-sender@gmail.com
MAIL_FROM_NAME=CareerRoadmap
MAIL_SMTP_HOST=smtp.gmail.com
MAIL_SMTP_PORT=587
MAIL_SMTP_SECURITY=tls
MAIL_SMTP_USERNAME=your-sender@gmail.com
MAIL_SMTP_PASSWORD=your-app-password
```

Outlook.com can receive messages. Sending from an Outlook.com mailbox requires OAuth2, which is not supported by the simple username/password SMTP configuration above.

#### AI provider

**xAI Grok (default):** add a valid xAI key to `.env`:

```ini
XAI_API_KEY=your_xai_api_key
CAREER_AI_MODEL=grok-4.7
```

The default endpoint is `https://api.x.ai/v1/responses`. The provider may charge for API usage.

**Ollama (local):** install and start [Ollama](https://ollama.com/), then download the default local model:

```powershell
ollama pull llama3.2
```

Add these settings to `.env`:

```ini
CAREER_AI_PROVIDER=ollama
OLLAMA_MODEL=llama3.2
```

Local generation does not need an xAI key, but can take longer, especially on a laptop.

### 5. Create the first admin account

Run the setup script from the project folder:

```powershell
C:\xampp\php\php.exe tools\setup.php
```

Follow the prompts for the admin name, email, and password (at least eight characters). On a new database, the script also adds eight sample careers and eight approved quiz questions. It skips sample data when those records already exist, so it can be rerun safely.

The setup questions use the `General` field. Choose **All fields** in the student quiz to use these samples. To try a specific field filter, generate or edit questions for that field in the admin portal and approve them.

To create or recover an admin without seeding sample careers or questions:

```powershell
C:\xampp\php\php.exe tools\setup.php --admin-only
```

### 6. Open the application

Visit [http://localhost/CareerRoadmap/](http://localhost/CareerRoadmap/). Sign in with the admin account, then register a student account using an email inbox you can access. Student registration requires SMTP delivery for its verification code.

## Moving the project to another computer

Project files alone do not include local database credentials, saved database records, or necessarily all uploaded profile images.

1. On the original computer, use phpMyAdmin **Export** on the `career_roadmap` database and save the SQL backup privately.
2. Copy the project folder to `C:\xampp\htdocs\CareerRoadmap` on the new computer.
3. Start Apache and MySQL, then import the private database backup into MySQL. If the export does not create the database, create `career_roadmap` first.
4. Create `config/db.php` from `config/db.example.php` and update the connection values.
5. Create `.env` from `.env.example`; set the new computer's application URL, SMTP settings, and AI settings.
6. If profile photos need to be preserved, copy the matching files under `assets/uploads/admin_profiles/` and `assets/uploads/student_profiles/`.
7. Open the site and sign in with the restored account.

The database backup contains student and admin account data, questions, careers, and saved results. Keep it private and do not commit it to Git. If an admin account must be recovered, use the `--admin-only` setup command above.

## Database overview

`database.sql` defines 15 tables:

- **Accounts and access:** `users`, `registration_verifications`, `password_reset_tokens`, `login_attempts`
- **Questions and assessments:** `questions`, `options`, `assessments`, `assessment_answers`
- **Career data and results:** `careers`, `career_skills`, `career_recommendations`, `ai_recommendations`
- **Admin data and audit:** `admin_profiles`, `admin_profile_social_links`, `activity_log`

Some modules also include compatibility helpers that create a missing module table or add a missing column when the module is opened.

## Common troubleshooting

| Issue | Check |
|---|---|
| Site is not found | Confirm the folder is `C:\xampp\htdocs\CareerRoadmap` and Apache is running. |
| MySQL connection fails | Confirm MySQL is running and `config/db.php` has the correct host, username, password, and database. |
| Verification or reset email does not arrive | Check the SMTP host, port, security mode, username, password/App Password, sender address, spam folder, and `APP_BASE_URL`. |
| Grok generation fails | Check `XAI_API_KEY`, the selected model, internet access, and API account access. |
| Ollama generation fails | Confirm Ollama is running and the configured model has been downloaded with `ollama pull`. |
| Profile photos are missing after migration | Restore the relevant files under `assets/uploads/` from the original computer. |

For a guided walkthrough and feature checks, see [DEMO_GUIDE.md](DEMO_GUIDE.md).
