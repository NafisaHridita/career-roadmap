# CareerRoadmap on another laptop

Use this checklist when moving the working project and its data to a second computer.

## 1. Copy the project files

Install XAMPP and Git on the second laptop. Get the latest project into:

`C:\xampp\htdocs\CareerRoadmap`

You can clone/pull from GitHub, or copy the project folder. Git does **not** include the local database, `.env`, `config/db.php`, or ignored profile-photo uploads.

## 2. Move the existing database and accounts

On the current laptop, open phpMyAdmin, select `career_roadmap`, choose **Export**, keep **Quick** and **SQL**, then click **Export**. Save the private SQL backup somewhere you can transfer safely. It contains student/admin account records and project data; do not commit it to Git or post it publicly.

On the second laptop:

1. Open XAMPP and start **Apache** and **MySQL**.
2. Open `http://localhost/phpmyadmin`, click **New**, create a database named `career_roadmap` with an `utf8mb4` collation, select it, then use **Import** to import that SQL backup.
3. Copy `config/db.example.php` to `config/db.php` and set the second laptop's MySQL connection details. The standard XAMPP default is `127.0.0.1`, user `root`, blank password, database `career_roadmap`.
4. Open `http://localhost/CareerRoadmap/`.

Importing the live database backup preserves the current admin account, students, quiz questions/results, careers, and saved data. The committed `database.sql` is the schema for a fresh database; it does not contain your current records. When restoring a full backup, do not import over a populated database you need to keep.

If you want a clean demo database instead of the existing accounts and records, import `database.sql` and run `C:\xampp\php\php.exe tools\setup.php` once to create an admin and sample records. Do not run the setup script to make a duplicate admin when the full database backup already includes one.

## 3. Set up registration and reset emails

The address students type during registration receives the verification code. The SMTP mailbox is the **sender** that delivers it; these are different email addresses.

On the second laptop, copy `.env.example` to `.env` and set the SMTP sender's details:

```ini
MAIL_FROM_ADDRESS=your-sender@gmail.com
MAIL_SMTP_USERNAME=your-sender@gmail.com
MAIL_SMTP_PASSWORD=your-new-app-password
MAIL_SMTP_HOST=smtp.gmail.com
MAIL_SMTP_PORT=587
MAIL_SMTP_SECURITY=tls
APP_BASE_URL=http://localhost/CareerRoadmap
```

For Gmail, create an App Password in the sender Google account and put it in `MAIL_SMTP_PASSWORD`. Keep it private; never put it in Git or send it in chat. The sender address and SMTP username should match the mailbox that issued the App Password. Update the same three sender values (`MAIL_FROM_ADDRESS`, `MAIL_SMTP_USERNAME`, `MAIL_SMTP_PASSWORD`) on the current laptop too if you are changing the sending mailbox there.

`.env` is intentionally ignored by Git. A Git pull will not bring it to the second laptop. Set it up locally on each computer. AI keys such as `XAI_API_KEY` are separate from SMTP and only needed for the corresponding AI provider.

## 4. Copy profile images

If you want the profile photos to appear on the second laptop, privately copy the contents of `assets/uploads/admin_profiles/` and `assets/uploads/student_profiles/` into the same folders there. The SQL database stores their paths, while Git intentionally ignores those uploaded files.

## Account email/password versus SMTP

- Student sign-in email/password are account fields in the `users` table. Students can update them in **Settings**.
- Admin sign-in email is edited in **Admin profile**. The password is the admin account password stored as a hash in the database.
- SMTP username/password are only for sending verification and reset emails. Changing SMTP does not change anybody's project login.

Never edit a password hash in phpMyAdmin by typing a normal password. Use the project account flow or create/recover an admin only when the database has no usable admin.
