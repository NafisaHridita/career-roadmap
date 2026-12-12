<?php
// [ashasuborna] Installs and calls the database objects of database_suborna.sql (#53)
// The .sql file is the single source: this helper splits it on ; and on "DELIMITER $$" blocks,
// so phpMyAdmin import and the app create exactly the same tables, views, routines and triggers.

const SUBORNA_DB_FILE = __DIR__ . '/../database_suborna.sql';
const SUBORNA_TABLES = ['student_skills', 'saved_careers', 'career_audit', 'skill_goals'];
const SUBORNA_VIEWS = ['v_career_overview', 'v_student_career_match', 'v_skill_demand', 'v_login_security', 'v_goal_progress', 'v_student_leaderboard'];
const SUBORNA_ROUTINES = ['fn_skill_match_percent', 'sp_student_skill_gap', 'sp_top_matching_careers', 'sp_category_report', 'sp_unlock_login', 'sp_plan_goals', 'sp_compare_careers'];
const SUBORNA_TRIGGERS = ['trg_student_skills_bi', 'trg_careers_ai', 'trg_careers_au', 'trg_careers_ad', 'trg_saved_careers_ai', 'trg_skill_goals_bu', 'trg_skill_goals_au'];

// Splits the SQL file into single statements. Comment lines are dropped; inside a
// DELIMITER $$ block a statement ends at $$ instead of ;.
function subornaDbStatements(): array
{
    $sql = (string)@file_get_contents(SUBORNA_DB_FILE);
    $statements = [];
    $delimiter = ';';
    $buffer = '';
    foreach (preg_split('/\r\n|\n|\r/', $sql) as $line) {
        $trim = trim($line);
        if (preg_match('/^DELIMITER\s+(\S+)$/i', $trim, $m)) { $delimiter = $m[1]; continue; }
        if ($buffer === '' && ($trim === '' || str_starts_with($trim, '--'))) continue;
        $buffer .= $line . "\n";
        if (str_ends_with($trim, $delimiter)) {
            $statement = trim(substr(rtrim($buffer), 0, -strlen($delimiter)));
            if ($statement !== '' && !preg_match('/^USE\s/i', $statement)) $statements[] = $statement;
            $buffer = '';
        }
    }
    return $statements;
}

// Runs every statement. Returns the error messages (empty array = success).
function subornaDbInstall(mysqli $conn): array
{
    $errors = [];
    foreach (subornaDbStatements() as $statement) {
        try {
            $conn->query($statement);
        } catch (Throwable $e) {
            $errors[] = $e->getMessage() . ' — ' . substr(preg_replace('/\s+/', ' ', $statement), 0, 80);
        }
    }
    return $errors;
}

// Counts which of the module's objects exist in the current database.
function subornaDbStatus(mysqli $conn): array
{
    $count = static function (string $sql, array $names) use ($conn): int {
        $in = implode(',', array_fill(0, count($names), '?'));
        $stmt = $conn->prepare(str_replace('{IN}', $in, $sql));
        $stmt->bind_param(str_repeat('s', count($names)), ...$names);
        $stmt->execute();
        $n = (int)$stmt->get_result()->fetch_row()[0];
        $stmt->close();
        return $n;
    };
    try {
        return [
            'tables' => $count("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME IN ({IN})", SUBORNA_TABLES),
            'views' => $count('SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({IN})', SUBORNA_VIEWS),
            'routines' => $count('SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME IN ({IN})', SUBORNA_ROUTINES),
            'triggers' => $count('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN ({IN})', SUBORNA_TRIGGERS),
        ];
    } catch (Throwable $e) {
        return ['tables' => 0, 'views' => 0, 'routines' => 0, 'triggers' => 0];
    }
}

// Installs the module once if anything is missing. Returns true when everything exists.
function subornaDbReady(mysqli $conn): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $want = ['tables' => count(SUBORNA_TABLES), 'views' => count(SUBORNA_VIEWS), 'routines' => count(SUBORNA_ROUTINES), 'triggers' => count(SUBORNA_TRIGGERS)];
    if (subornaDbStatus($conn) == $want) return $ready = true;
    $errors = subornaDbInstall($conn);
    if ($errors) error_log('CareerRoadmap DB module install: ' . implode(' | ', $errors));
    return $ready = subornaDbStatus($conn) == $want;
}

// Runs a prepared CALL/SELECT and returns all rows of the first result set.
// A CALL returns an extra status result; the loop reads it so the connection stays usable.
function subornaQuery(mysqli $conn, string $sql, string $types = '', ...$params): array
{
    $stmt = $conn->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    while ($stmt->more_results() && $stmt->next_result()) {
        $extra = $stmt->get_result();
        if ($extra) $extra->free();
    }
    $stmt->close();
    return $rows;
}

// Tells the career_audit triggers who made the change (MySQL session variable @app_user).
function subornaSetAppUser(mysqli $conn): void
{
    try {
        $name = (string)($_SESSION['name'] ?? $_SESSION['email'] ?? 'system');
        $stmt = $conn->prepare('SET @app_user = ?');
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('CareerRoadmap @app_user: ' . $e->getMessage());
    }
}
