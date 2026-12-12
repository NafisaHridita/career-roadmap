# CareerRoadmap

CareerRoadmap is a PHP and MySQL web application that helps students explore careers. Students can take an interest quiz, get AI generated career suggestions, browse careers and skills, and request learning roadmaps. Administrators manage student records, quiz questions, and career information.

Career suggestions are for exploration and are not guarantees of ability, admission, or employment.

## Features

### Student

- Register, log in, and manage account details and password.
- Take the career interest quiz using approved questions; filter questions by study field.
- Receive AI generated career recommendations based on quiz responses and the career catalog; view saved recommendation history.
- Browse career descriptions and required skills in Career Explorer.
- Compare existing skills with a career's required skills.
- Request a career roadmap and ask the AI Career Assistant about careers and learning options.
- Manage a profile, update settings, or delete the account.

### Admin

- Review registrations and manage the student list.
- Generate draft quiz questions with AI; review, edit, approve, reject, and manage questions.
- Add, edit, search, and remove careers and maintain their descriptions and skills.
- Browse saved student recommendations.
- View reports, activity records, login lockout information, and export supported data as CSV.
- Manage the admin profile.

## Requirements

- Windows with XAMPP (Apache, PHP 8.1 or later, and MySQL/MariaDB)
- PHP MySQLi and `mysqlnd` support
- Internet access and an xAI API key for AI generation
- A modern web browser

No Composer or npm installation is required.

## Install with XAMPP

### 1. Put the project in htdocs

Place this folder at:

```text
C:\xampp\htdocs\CareerRoadmap
```

Open XAMPP Control Panel and start **Apache** and **MySQL**.

### 2. Import the database

1. Open [phpMyAdmin](http://localhost/phpmyadmin).
2. Choose **Import** and select `database.sql` from this project.
3. Start the import. The script creates and selects the `career_roadmap` database and its tables.

`database.sql` is the schema and does not contain your local account data. To move an existing installation with its records, export the database from phpMyAdmin and import that private backup on the other computer.

### 3. Set the database connection

In PowerShell, from the project folder, copy the example configuration:

```powershell
Copy-Item config/db.example.php config/db.php
```

The default local connection is MySQL at `127.0.0.1`, user `root`, no password, database `career_roadmap`. Edit `config/db.php` if your MySQL settings differ. This file is local and should not be committed.

### 4. Set up AI access

Copy the environment template:

```powershell
Copy-Item .env.example .env
```

Edit `.env` and set your xAI API key:

```ini
XAI_API_KEY=your_xai_api_key
CAREER_AI_MODEL=grok-4.7
```

Keep `.env` private and do not commit a real API key. AI powered quiz generation, recommendations, roadmaps, and assistant responses need a valid key and internet access. The AI model can be changed with `CAREER_AI_MODEL`.

### 5. Create the first admin

Run this in PowerShell from the project folder:

```powershell
C:\xampp\php\php.exe tools\setup.php
```

Enter the admin name, email, and password when prompted. The setup script also adds sample careers and quiz questions when those records are absent. It skips records that already exist when run again.

To create an admin without adding sample records:

```powershell
C:\xampp\php\php.exe tools\setup.php --admin-only
```

### 6. Open the site

Visit [http://localhost/CareerRoadmap/](http://localhost/CareerRoadmap/). Sign in with the admin account or register a student account.

## Database

The main schema is in `database.sql`. It includes account, career, question, quiz response, recommendation, profile, login attempt, and activity log tables. Foreign keys connect related records such as quiz options to questions and recommendations to users or careers. Some pages also create or update supporting tables and columns through helpers when needed.

For the schema relationships and query examples, see:

- [DATABASE_DESIGN.md](DATABASE_DESIGN.md) — tables, keys, relationships, and design notes
- [database_queries.sql](database_queries.sql) — SQL examples and reference queries; do not run the whole file as a batch
- [database_advanced.sql](database_advanced.sql) and [DATABASE_ADVANCED.md](DATABASE_ADVANCED.md) — Skill Profile module: views, stored function and procedures, triggers, indexes (admin **DB Lab** page shows them live)

## Project folders and files

| Path | What it contains |
|---|---|
| `student/` | Student dashboard, quiz, results, roadmap, profile, settings, and assistant pages |
| `admin/` | Admin dashboard, student and question management, careers, recommendations, reports, activity, and exports |
| `career/` | Career Explorer, career details, skill comparison, roadmaps, and recommendation history |
| `ai/` | AI configuration and generation endpoints |
| `includes/` | Shared authentication, database helpers, and admin tools |
| `assets/` | Styles, scripts, images, and uploaded profile photos |
| `config/db.example.php` | Database connection template |
| `database.sql` | Initial database schema |
| `tools/setup.php` | First-admin setup and optional sample data |
| `DEMO_GUIDE.md` | Project walkthrough and demo notes |

## Troubleshooting

| Problem | What to check |
|---|---|
| The site does not open | Confirm the folder is under `C:\xampp\htdocs\CareerRoadmap` and Apache is running. |
| Database connection error | Confirm MySQL is running and the values in `config/db.php` match your local MySQL setup. |
| Database tables are missing | Import `database.sql` into phpMyAdmin and check that `career_roadmap` is selected. |
| AI generation fails | Check internet access, `XAI_API_KEY` in `.env`, and that the xAI account can use the configured model. |
| Profile photos do not appear after moving computers | Copy the relevant files from `assets/uploads/admin_profiles/` and `assets/uploads/student_profiles/`. |
