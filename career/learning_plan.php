<?php
// [ashasuborna] My Learning Plan: goal board (To do / Doing / Done) built from the missing skills (#57, #58)
// Uses the skill_goals table, sp_plan_goals (INSERT ... SELECT ... NOT EXISTS), the v_goal_progress view,
// and two triggers: completed_at is stamped automatically, and a finished goal joins the skill profile.
session_start();
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../includes/admin_tools.php';
require_once __DIR__ . '/../includes/suborna_db.php';
careerPageRequireStudent();

$userId = (int)$_SESSION['user_id'];
$ready = ensureCareerTables($conn) && subornaDbReady($conn);
$statuses = ['todo' => 'To do', 'doing' => 'Doing', 'done' => 'Done'];
$self = 'learning_plan.php';

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = requestText($_POST, 'action');
    $goalId = (int)requestText($_POST, 'goal_id');
    $msg = '';
    try {
        if ($action === 'plan') {
            $careerId = (int)requestText($_POST, 'career_id');
            $weeks = max(1, min(52, (int)requestText($_POST, 'weeks')));
            subornaQuery($conn, 'CALL sp_plan_goals(?, ?, ?, @added)', 'iii', $userId, $careerId, $weeks);
            $added = (int)($conn->query('SELECT @added')->fetch_row()[0] ?? 0);
            if ($added) logActivity($conn, 'skill_profile', "Created {$added} learning goal(s)");
            $msg = $added ? "{$added} goal(s) added from your missing skills." : 'No new goals: you already have or plan every skill of that career.';
        } elseif ($action === 'move' && isset($statuses[requestText($_POST, 'status')])) {
            // The BEFORE/AFTER UPDATE triggers stamp completed_at and copy a finished skill to student_skills.
            $status = requestText($_POST, 'status');
            $stmt = $conn->prepare('UPDATE skill_goals SET status = ? WHERE goal_id = ? AND user_id = ?');
            $stmt->bind_param('sii', $status, $goalId, $userId);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();
            $msg = $changed && $status === 'done' ? 'Goal done! The skill was added to your skill profile.' : 'Goal moved.';
        } elseif ($action === 'date') {
            $raw = requestText($_POST, 'target_date');
            $date = DateTime::createFromFormat('!Y-m-d', $raw);
            $value = ($date && $date->format('Y-m-d') === $raw) ? $raw : null;
            $stmt = $conn->prepare('UPDATE skill_goals SET target_date = ? WHERE goal_id = ? AND user_id = ?');
            $stmt->bind_param('sii', $value, $goalId, $userId);
            $stmt->execute();
            $stmt->close();
            $msg = $value ? 'Target date saved.' : 'Target date cleared.';
        } elseif ($action === 'delete') {
            $stmt = $conn->prepare('DELETE FROM skill_goals WHERE goal_id = ? AND user_id = ?');
            $stmt->bind_param('ii', $goalId, $userId);
            $stmt->execute();
            $stmt->close();
            $msg = 'Goal removed.';
        }
    } catch (mysqli_sql_exception $e) {
        $msg = 'Not saved: ' . $e->getMessage();
    }
    header('Location: ' . $self . '?msg=' . urlencode($msg));
    exit();
}

$careers = $progress = $goals = [];
$suggested = 0;
if ($ready) {
    $careers = subornaQuery($conn, 'SELECT career_id, career_name, fn_skill_match_percent(?, career_id) AS match_percent FROM careers ORDER BY match_percent DESC, career_name', 'i', $userId);
    $suggested = (int)($careers[0]['career_id'] ?? 0);
    $progress = subornaQuery($conn, 'SELECT * FROM v_goal_progress WHERE user_id = ? ORDER BY percent_done DESC, career_name', 'i', $userId);
    $goals = subornaQuery($conn, "SELECT g.goal_id, g.skill_name, g.status, g.target_date, g.completed_at, c.career_name,
                                         DATEDIFF(g.target_date, CURDATE()) AS days_left
                                  FROM skill_goals g JOIN careers c ON c.career_id = g.career_id
                                  WHERE g.user_id = ?
                                  ORDER BY g.target_date IS NULL, g.target_date, g.skill_name", 'i', $userId);
}
$byStatus = ['todo' => [], 'doing' => [], 'done' => []];
foreach ($goals as $g) $byStatus[$g['status']][] = $g;
$total = count($goals);
$done = count($byStatus['done']);
$overdue = count(array_filter($goals, static fn($g) => $g['status'] !== 'done' && $g['days_left'] !== null && (int)$g['days_left'] < 0));
$message = requestText($_GET, 'msg');
$h = 'careerPageEscape';

careerPageStyles('My learning plan');
echo '<style>
.ms-stats{display:flex;gap:10px;flex-wrap:wrap;margin:8px 0 18px}.ms-stats span{padding:8px 14px;border:1px solid #30405f;border-radius:999px;background:#131d32}.ms-stats strong{color:#7ff0e0}
.ms-section{margin:22px 0;padding:20px;border:1px solid #2c3958;border-radius:16px;background:#0f182b}.ms-section h2{margin:0 0 6px;font-size:20px}
.ms-form{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0}.ms-form select,.ms-form input,.goal input[type=date]{padding:9px;border-radius:9px;border:1px solid #344363;background:#0d1526;color:#eef2ff}
.board{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}@media(max-width:760px){.board{grid-template-columns:1fr}}
.col{padding:12px;border-radius:14px;background:#0b1324;border:1px solid #24314f;min-height:120px}.col h3{margin:0 0 10px;font-size:16px}.col h3 small{color:#9fb0cc;font-weight:400}
.goal{padding:12px;margin:0 0 10px;border-radius:12px;background:#131d32;border:1px solid #30405f}.goal strong{display:block;margin-bottom:4px}.goal .meta{font-size:13px;color:#9fb0cc}
.goal .late{color:#ffa3b5;font-weight:700}.goal .soon{color:#ffd88a}.goal form{display:inline;margin:0}.goal .row{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:8px}
.goal button{padding:5px 10px;font-size:13px}.link-btn{background:none!important;border:0!important;color:#ff9fb4!important;cursor:pointer;box-shadow:none!important}
.col.done .goal{opacity:.85;border-color:#2f6b55}.prog{display:grid;grid-template-columns:1fr auto;gap:4px 12px;align-items:center;margin:10px 0}
.notice-ok{padding:12px 16px;border-left:4px solid #48d6a8;border-radius:10px;background:#11261f;margin:10px 0}.notice-err{border-left-color:#ff7a99;background:#2a1019}.hint{color:#9fb0cc;font-size:14px}
.sql-used{margin-top:10px;font-size:13px;color:#9fb0cc}.sql-used code{display:block;white-space:pre-wrap;margin-top:6px;padding:10px;border-radius:8px;background:#0a1120;color:#bfe3ff}
</style>';
echo '<main class="career-wrap">';
careerPageHeader('My learning plan');
echo '<p class="hint">Turn the skills you are missing into goals, move them across the board, and finished goals join your skill profile automatically.</p>';
if (!$ready) { echo '<p class="notice-ok notice-err">The learning plan is not ready. Ask the admin to open DB Lab and press Reinstall.</p></main></body></html>'; exit(); }
if ($message !== '') echo '<p class="notice-ok' . (str_starts_with($message, 'Not saved') ? ' notice-err' : '') . '">' . $h($message) . '</p>';

echo '<div class="ms-stats"><span>Goals <strong>' . $total . '</strong></span><span>Done <strong>' . $done . '</strong></span><span>Progress <strong>' . ($total ? (int)round($done / $total * 100) : 0) . '%</strong></span><span>Overdue <strong>' . $overdue . '</strong></span></div>';

// ---- Create a plan (stored procedure) ----
echo '<section class="ms-section"><h2>1. Create a plan</h2><p class="hint">Pick a career: every skill of it that is not in your skill profile becomes a goal with a target date.</p>'
   . '<form method="post" class="ms-form"><input type="hidden" name="action" value="plan"><select name="career_id" aria-label="Career">';
foreach ($careers as $c) echo '<option value="' . (int)$c['career_id'] . '"' . ((int)$c['career_id'] === $suggested ? ' selected' : '') . '>' . $h($c['career_name']) . ' (' . (int)$c['match_percent'] . '% match)</option>';
echo '</select><label class="hint">Finish in <select name="weeks" aria-label="Weeks">';
foreach ([2, 4, 8, 12] as $w) echo '<option value="' . $w . '"' . ($w === 4 ? ' selected' : '') . '>' . $w . ' weeks</option>';
echo '</select></label><button type="submit">Create goals from missing skills</button></form>'
   . '<details class="sql-used"><summary>SQL used</summary><code>CALL sp_plan_goals(:user_id, :career_id, :weeks, @added);  SELECT @added;
-- INSERT IGNORE INTO skill_goals (...) SELECT ... FROM career_skills cs
--   WHERE cs.career_id = :career_id AND NOT EXISTS (SELECT 1 FROM student_skills ...)</code></details></section>';

// ---- Progress per career (view) ----
if ($progress) {
    echo '<section class="ms-section"><h2>2. Progress by career</h2>';
    foreach ($progress as $p) {
        $pct = (int)$p['percent_done'];
        echo '<div class="prog"><div><strong>' . $h($p['career_name']) . '</strong> <span class="hint">' . (int)$p['done'] . ' of ' . (int)$p['total_goals'] . ' done' . ($p['next_deadline'] ? ' · next deadline ' . $h($p['next_deadline']) : '') . '</span><div class="gap-bar"><span style="width:' . $pct . '%"></span></div></div><strong>' . $pct . '%</strong></div>';
    }
    echo '<details class="sql-used"><summary>SQL used</summary><code>SELECT * FROM v_goal_progress WHERE user_id = :user_id;
-- view: COUNT(*), SUM(status = \'done\'), MIN(CASE WHEN status &lt;&gt; \'done\' THEN target_date END) ... GROUP BY user_id, career_id</code></details></section>';
}

// ---- Board ----
echo '<section class="ms-section"><h2>' . ($progress ? '3' : '2') . '. Goal board</h2>';
if (!$goals) echo '<p class="hint">No goals yet. Create a plan above.</p>';
else {
    echo '<div class="board">';
    $order = array_keys($statuses);
    foreach ($statuses as $key => $label) {
        echo '<div class="col ' . $key . '"><h3>' . $label . ' <small>(' . count($byStatus[$key]) . ')</small></h3>';
        foreach ($byStatus[$key] as $g) {
            $i = array_search($key, $order, true);
            $days = $g['days_left'] === null ? null : (int)$g['days_left'];
            $when = '';
            if ($key === 'done') $when = 'Done ' . $h(substr((string)$g['completed_at'], 0, 10));
            elseif ($days !== null) $when = $days < 0 ? '<span class="late">' . abs($days) . ' day(s) overdue</span>' : ($days <= 7 ? '<span class="soon">' . $days . ' day(s) left</span>' : $days . ' days left');
            echo '<div class="goal"><strong>' . $h($g['skill_name']) . '</strong><div class="meta">' . $h($g['career_name']) . ($when ? ' · ' . $when : '') . '</div><div class="row">';
            if ($i > 0) echo '<form method="post"><input type="hidden" name="action" value="move"><input type="hidden" name="goal_id" value="' . (int)$g['goal_id'] . '"><input type="hidden" name="status" value="' . $order[$i - 1] . '"><button type="submit" title="Move to ' . $statuses[$order[$i - 1]] . '">← ' . $statuses[$order[$i - 1]] . '</button></form>';
            if ($i < 2) echo '<form method="post"><input type="hidden" name="action" value="move"><input type="hidden" name="goal_id" value="' . (int)$g['goal_id'] . '"><input type="hidden" name="status" value="' . $order[$i + 1] . '"><button type="submit" title="Move to ' . $statuses[$order[$i + 1]] . '">' . $statuses[$order[$i + 1]] . ' →</button></form>';
            echo '</div>';
            if ($key !== 'done') echo '<div class="row"><form method="post"><input type="hidden" name="action" value="date"><input type="hidden" name="goal_id" value="' . (int)$g['goal_id'] . '"><input type="date" name="target_date" value="' . $h((string)$g['target_date']) . '" onchange="this.form.submit()" aria-label="Target date for ' . $h($g['skill_name']) . '"></form>'
               . '<form method="post" onsubmit="return confirm(\'Remove this goal?\')"><input type="hidden" name="action" value="delete"><input type="hidden" name="goal_id" value="' . (int)$g['goal_id'] . '"><button type="submit" class="link-btn">Remove</button></form></div>';
            echo '</div>';
        }
        echo '</div>';
    }
    echo '</div>';
}
echo '<details class="sql-used"><summary>SQL used</summary><code>UPDATE skill_goals SET status = :status WHERE goal_id = :id AND user_id = :user_id;
-- trg_skill_goals_bu (BEFORE UPDATE): sets completed_at when status becomes done
-- trg_skill_goals_au (AFTER UPDATE): INSERT INTO student_skills ... ON DUPLICATE KEY UPDATE, and an activity_log row
SELECT g.*, DATEDIFF(g.target_date, CURDATE()) AS days_left FROM skill_goals g JOIN careers c ... WHERE g.user_id = :user_id;</code></details></section>';
echo '</main><script src="../assets/page-navigation.js" defer></script></body></html>';
