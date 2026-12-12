<?php
// [ashasuborna] My Skill Profile: skill CRUD, best matching careers, missing skills and saved careers (#45, #46, #54)
// Uses the student_skills and saved_careers tables, the fn_skill_match_percent function and the
// sp_top_matching_careers / sp_student_skill_gap procedures from database_suborna.sql.
session_start();
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../includes/admin_tools.php';
require_once __DIR__ . '/../includes/suborna_db.php';
careerPageRequireStudent();

$userId = (int)$_SESSION['user_id'];
$ready = ensureCareerTables($conn) && subornaDbReady($conn);
$levels = ['Beginner', 'Intermediate', 'Advanced'];
$self = 'my_skills.php';

// ---- Writes (Create / Update / Delete), then redirect so a refresh does not repeat them ----
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = requestText($_POST, 'action');
    $msg = '';
    try {
        if ($action === 'add' || $action === 'import') {
            // CREATE, or UPDATE the level when the skill already exists (UNIQUE user_id + skill_name).
            $names = $action === 'add' ? [requestText($_POST, 'skill_name')]
                : array_map('strval', array_filter((array)($_POST['have'] ?? []), 'is_string'));
            $level = in_array(requestText($_POST, 'skill_level'), $levels, true) ? requestText($_POST, 'skill_level') : 'Beginner';
            // Import from the Skill Gap page keeps the level of a skill that is already saved.
            $stmt = $conn->prepare('INSERT INTO student_skills (user_id, skill_name, skill_level) VALUES (?, ?, ?)
                                    ON DUPLICATE KEY UPDATE skill_level = ' . ($action === 'add' ? 'VALUES(skill_level)' : 'skill_level'));
            $added = 0;
            foreach ($names as $name) {
                $name = mb_substr($name, 0, 150);
                $stmt->bind_param('iss', $userId, $name, $level);
                $stmt->execute();   // the BEFORE INSERT trigger trims the name and rejects a blank one
                $added++;
            }
            $stmt->close();
            if ($added) logActivity($conn, 'skill_profile', "Added {$added} skill(s) to the skill profile");
            $msg = $added === 1 ? 'Skill saved.' : "{$added} skills saved to your profile.";
        } elseif ($action === 'level') {
            $level = requestText($_POST, 'skill_level');
            if (in_array($level, $levels, true)) {
                $id = (int)requestText($_POST, 'id');
                $stmt = $conn->prepare('UPDATE student_skills SET skill_level = ? WHERE student_skill_id = ? AND user_id = ?');
                $stmt->bind_param('sii', $level, $id, $userId);
                $stmt->execute();
                $stmt->close();
                $msg = 'Skill level updated.';
            }
        } elseif ($action === 'remove') {
            $id = (int)requestText($_POST, 'id');
            $stmt = $conn->prepare('DELETE FROM student_skills WHERE student_skill_id = ? AND user_id = ?');
            $stmt->bind_param('ii', $id, $userId);
            $stmt->execute();
            $stmt->close();
            $msg = 'Skill removed.';
        } elseif ($action === 'save') {
            // The AFTER INSERT trigger on saved_careers writes the Activity Log entry.
            $careerId = (int)requestText($_POST, 'career_id');
            $note = mb_substr(requestText($_POST, 'note'), 0, 255);
            $stmt = $conn->prepare('INSERT IGNORE INTO saved_careers (user_id, career_id, note) VALUES (?, ?, NULLIF(?, \'\'))');
            $stmt->bind_param('iis', $userId, $careerId, $note);
            $stmt->execute();
            $stmt->close();
            $msg = 'Career saved.';
        } elseif ($action === 'unsave') {
            $careerId = (int)requestText($_POST, 'career_id');
            $stmt = $conn->prepare('DELETE FROM saved_careers WHERE user_id = ? AND career_id = ?');
            $stmt->bind_param('ii', $userId, $careerId);
            $stmt->execute();
            $stmt->close();
            $msg = 'Career removed from your saved list.';
        }
    } catch (mysqli_sql_exception $e) {
        // A trigger SIGNAL or a CHECK constraint failure arrives here with its own message.
        $msg = 'Not saved: ' . preg_replace('/\s*\(trg_[a-z_]+\)/', '', $e->getMessage());
    }
    $back = requestText($_POST, 'back');
    $gap = (int)requestText($_POST, 'gap');
    header('Location: ' . ($back === 'skills' && $gap ? "skills.php?id={$gap}&saved=1" : $self . '?msg=' . urlencode($msg) . ($gap ? "&gap={$gap}" : '')));
    exit();
}

// ---- Reads ----
$mySkills = $suggestions = $top = $saved = $gapRows = [];
$gapCareer = null;
$gapPercent = 0;
if ($ready) {
    $mySkills = subornaQuery($conn, 'SELECT student_skill_id, skill_name, skill_level, added_at FROM student_skills WHERE user_id = ? ORDER BY skill_name', 'i', $userId);
    // Skills that careers ask for, most needed first (v_skill_demand view).
    $suggestions = subornaQuery($conn, 'SELECT skill_name, careers_needing FROM v_skill_demand ORDER BY careers_needing DESC, skill_name LIMIT 60');
    $top = subornaQuery($conn, 'CALL sp_top_matching_careers(?, ?)', 'ii', $userId, 6);
    $saved = subornaQuery($conn, 'SELECT c.career_id, c.career_name, c.demand_level, sc.note, sc.saved_at,
                                         fn_skill_match_percent(?, c.career_id) AS match_percent
                                  FROM saved_careers sc JOIN careers c ON c.career_id = sc.career_id
                                  WHERE sc.user_id = ? ORDER BY match_percent DESC, c.career_name', 'ii', $userId, $userId);
    $gapId = filter_input(INPUT_GET, 'gap', FILTER_VALIDATE_INT) ?: 0;
    if ($gapId) {
        $gapCareer = careerPageGetById($conn, $gapId);
        if ($gapCareer) {
            $gapRows = subornaQuery($conn, 'CALL sp_student_skill_gap(?, ?)', 'ii', $userId, $gapId);
            $gapPercent = (int)(subornaQuery($conn, 'SELECT fn_skill_match_percent(?, ?) AS p', 'ii', $userId, $gapId)[0]['p'] ?? 0);
        }
    }
}
$message = requestText($_GET, 'msg');
$best = $top ? (int)$top[0]['match_percent'] : 0;
$h = 'careerPageEscape';

function mySkillsSql(string $sql): string
{
    return '<details class="sql-used"><summary>SQL used</summary><code>' . careerPageEscape($sql) . '</code></details>';
}

careerPageStyles('My skill profile');
echo '<style>
.ms-stats{display:flex;gap:10px;flex-wrap:wrap;margin:8px 0 18px}.ms-stats span{padding:8px 14px;border:1px solid #30405f;border-radius:999px;background:#131d32}.ms-stats strong{color:#7ff0e0}
.ms-section{margin:22px 0;padding:20px;border:1px solid #2c3958;border-radius:16px;background:#0f182b}.ms-section h2{margin:0 0 6px;font-size:20px}
.ms-form{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0}.ms-form input[type=text]{flex:1;min-width:200px}
.ms-form input,.ms-form select,.ms-table select{padding:9px;border-radius:9px;border:1px solid #344363;background:#0d1526;color:#eef2ff}
.ms-table{width:100%;border-collapse:collapse;font-size:15px}.ms-table th,.ms-table td{padding:9px 8px;border-bottom:1px solid #26324f;text-align:left}.ms-table th{color:#9fb0cc;font-weight:600}
.ms-table form{display:inline;margin:0}.link-btn{background:none;border:0;color:#ff9fb4;cursor:pointer;padding:4px;font:inherit}
.match{font-size:26px;font-weight:800;color:#7ff0e0}.demand{font-size:12px;padding:2px 8px;border-radius:6px;background:#1d2a52;color:#b9c7ff;margin-left:6px}
.saved-tag{color:#ffd88a;font-weight:700}.sql-used{margin-top:10px;font-size:13px;color:#9fb0cc}.sql-used code{display:block;white-space:pre-wrap;margin-top:6px;padding:10px;border-radius:8px;background:#0a1120;color:#bfe3ff}
.notice-ok{padding:12px 16px;border-left:4px solid #48d6a8;border-radius:10px;background:#11261f;margin:10px 0}.notice-err{border-left-color:#ff7a99;background:#2a1019}
.hint{color:#9fb0cc;font-size:14px}
</style>';
echo '<main class="career-wrap">';
careerPageHeader('My skill profile');
echo '<p class="hint">Add the skills you already have. Your best matching careers, missing skills and saved careers update from the database.</p>';

if (!$ready) {
    echo '<p class="notice-ok notice-err">The skill profile tables are not ready. Ask the admin to open DB Lab and press Reinstall.</p></main></body></html>';
    exit();
}
if ($message !== '') echo '<p class="notice-ok' . (str_starts_with($message, 'Not saved') ? ' notice-err' : '') . '">' . $h($message) . '</p>';

echo '<div class="ms-stats"><span>My skills <strong>' . count($mySkills) . '</strong></span><span>Saved careers <strong>' . count($saved) . '</strong></span><span>Best match <strong>' . $best . '%</strong></span></div>';

// ---- 1. My skills (CRUD) ----
echo '<section class="ms-section" id="skills"><h2>1. My skills</h2>';
echo '<form method="post" class="ms-form"><input type="hidden" name="action" value="add">'
   . '<input type="text" name="skill_name" list="skill-suggestions" maxlength="150" placeholder="Type a skill, e.g. SQL" required aria-label="Skill name">'
   . '<select name="skill_level" aria-label="Skill level">';
foreach ($levels as $l) echo '<option>' . $l . '</option>';
echo '</select><button type="submit">Add skill</button></form><datalist id="skill-suggestions">';
foreach ($suggestions as $s) echo '<option value="' . $h($s['skill_name']) . '">needed by ' . (int)$s['careers_needing'] . ' career(s)</option>';
echo '</datalist>';
if (!$mySkills) echo '<p class="hint">No skills yet. Pick one from the suggestions: they are the skills careers ask for most.</p>';
else {
    echo '<table class="ms-table"><thead><tr><th>Skill</th><th>Level</th><th>Added</th><th></th></tr></thead><tbody>';
    foreach ($mySkills as $s) {
        echo '<tr><td>' . $h($s['skill_name']) . '</td><td><form method="post"><input type="hidden" name="action" value="level"><input type="hidden" name="id" value="' . (int)$s['student_skill_id'] . '"><select name="skill_level" onchange="this.form.submit()" aria-label="Level for ' . $h($s['skill_name']) . '">';
        foreach ($levels as $l) echo '<option' . ($l === $s['skill_level'] ? ' selected' : '') . '>' . $l . '</option>';
        echo '</select></form></td><td class="hint">' . $h(substr($s['added_at'], 0, 10)) . '</td><td><form method="post" onsubmit="return confirm(\'Remove this skill?\')"><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="' . (int)$s['student_skill_id'] . '"><button class="link-btn" type="submit">Remove</button></form></td></tr>';
    }
    echo '</tbody></table>';
}
echo mySkillsSql("INSERT INTO student_skills (user_id, skill_name, skill_level) VALUES (?, ?, ?)\n  ON DUPLICATE KEY UPDATE skill_level = VALUES(skill_level);\nUPDATE student_skills SET skill_level = ? WHERE student_skill_id = ? AND user_id = ?;\nDELETE FROM student_skills WHERE student_skill_id = ? AND user_id = ?;\n-- trg_student_skills_bi trims the name and blocks a blank skill");
echo '</section>';

// ---- 2. Best matching careers (stored procedure) ----
echo '<section class="ms-section" id="matches"><h2>2. Best matching careers</h2><p class="hint">Ranked by how many of each career\'s skills you already have.</p><div class="career-grid">';
foreach ($top as $c) {
    $pct = (int)$c['match_percent'];
    echo '<article class="career-card"><h3>' . $h($c['career_name']) . '</h3><div class="match">' . $pct . '%</div><div class="gap-bar"><span style="width:' . $pct . '%"></span></div>'
       . '<p class="hint">' . (int)$c['matched_skills'] . ' of ' . (int)$c['total_skills'] . ' skills</p>'
       . '<a class="career-link" href="' . $self . '?gap=' . (int)$c['career_id'] . '#gap">Missing skills</a> ';
    if ((int)$c['is_saved']) echo '<span class="saved-tag">★ Saved</span>';
    else echo '<form method="post" style="display:inline"><input type="hidden" name="action" value="save"><input type="hidden" name="career_id" value="' . (int)$c['career_id'] . '"><button type="submit">☆ Save</button></form>';
    echo '</article>';
}
echo '</div>' . mySkillsSql('CALL sp_top_matching_careers(:user_id, 6);  -- reads the v_student_career_match view') . '</section>';

// ---- 3. Missing skills for one career (stored procedure + function) ----
if ($gapCareer) {
    echo '<section class="ms-section" id="gap"><h2>3. Missing skills: ' . $h($gapCareer['career_name']) . '</h2><div class="match">' . $gapPercent . '% match</div><div class="gap-bar"><span style="width:' . $gapPercent . '%"></span></div>';
    if (!$gapRows) echo '<p>You have every skill this career lists. 🎉</p>';
    else {
        foreach ($gapRows as $g) echo '<span class="skill-pill gap-pill">' . $h($g['skill_name']) . '</span>';
        echo '<form method="post" action="roadmap.php?id=' . (int)$gapCareer['career_id'] . '">';
        foreach ($gapRows as $g) echo '<input type="hidden" name="focus[]" value="' . $h($g['skill_name']) . '">';
        echo '<p><button type="submit">Build a roadmap for these skills</button></p></form>';
    }
    echo mySkillsSql("CALL sp_student_skill_gap(:user_id, :career_id);  -- NOT EXISTS subquery\nSELECT fn_skill_match_percent(:user_id, :career_id);") . '</section>';
}

// ---- 4. Saved careers (JOIN + stored function) ----
echo '<section class="ms-section" id="saved"><h2>' . ($gapCareer ? '4' : '3') . '. Saved careers</h2>';
if (!$saved) echo '<p class="hint">Nothing saved yet. Press ☆ Save on a career above.</p>';
else {
    echo '<table class="ms-table"><thead><tr><th>Career</th><th>Match</th><th>Saved on</th><th></th></tr></thead><tbody>';
    foreach ($saved as $s) {
        echo '<tr><td>' . $h($s['career_name']) . ($s['demand_level'] ? '<span class="demand">' . $h($s['demand_level']) . ' demand</span>' : '') . '</td><td><strong>' . (int)$s['match_percent'] . '%</strong></td><td class="hint">' . $h(substr($s['saved_at'], 0, 10)) . '</td>'
           . '<td><a class="career-link" href="' . $self . '?gap=' . (int)$s['career_id'] . '#gap">Gap</a> <form method="post" style="display:inline"><input type="hidden" name="action" value="unsave"><input type="hidden" name="career_id" value="' . (int)$s['career_id'] . '"><button class="link-btn" type="submit">Remove</button></form></td></tr>';
    }
    echo '</tbody></table>';
}
echo mySkillsSql("SELECT c.career_name, fn_skill_match_percent(:user_id, c.career_id) AS match_percent\nFROM saved_careers sc JOIN careers c ON c.career_id = sc.career_id\nWHERE sc.user_id = :user_id ORDER BY match_percent DESC;\n-- trg_saved_careers_ai writes an Activity Log row on every save");
echo '</section></main><script src="../assets/page-navigation.js" defer></script></body></html>';
