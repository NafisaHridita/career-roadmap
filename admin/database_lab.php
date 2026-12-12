<?php
// [ashasuborna] DB Lab: shows and runs the database objects of database_suborna.sql (#55)
// ER diagram, keys and constraints, indexes with EXPLAIN, views, stored function and procedures,
// triggers with the career_audit history, a transaction demo and the normalization notes.
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { header('Location: ../login.php'); exit(); }
require_once '../config/db.php'; require_once '../includes/module_helpers.php'; require_once '../includes/admin_tools.php'; require_once '../includes/suborna_db.php';
ensureAdminToolTables($conn);
$ready = subornaDbReady($conn);
$message = ''; $error = ''; $demo = [];
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

// ---- Buttons ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = requestText($_POST, 'action');
    if ($action === 'reinstall') {
        $errors = subornaDbInstall($conn);
        $ready = !$errors;
        if ($errors) $error = 'Reinstall finished with errors: ' . implode(' | ', $errors);
        else $message = 'database_suborna.sql ran again: ' . count(subornaDbStatements()) . ' statements, no errors.';
    } elseif ($action === 'trigger_test' && $ready) {
        // A blank skill must be stopped by the BEFORE INSERT trigger; the transaction is rolled back either way.
        $conn->begin_transaction();
        try {
            $uid = (int)$_SESSION['user_id']; $blank = '   ';
            $stmt = $conn->prepare('INSERT INTO student_skills (user_id, skill_name) VALUES (?, ?)');
            $stmt->bind_param('is', $uid, $blank);
            $stmt->execute();
            $demo['trigger'] = ['ok' => false, 'text' => 'The blank skill was accepted (the trigger is missing).'];
        } catch (mysqli_sql_exception $ex) {
            $demo['trigger'] = ['ok' => true, 'text' => 'Blocked by the trigger: ' . $ex->getMessage()];
        }
        $conn->rollback();
    } elseif ($action === 'transaction_test' && $ready) {
        // START TRANSACTION, insert a row, count, ROLLBACK, count again: the row is gone.
        $count = static fn() => (int)$conn->query('SELECT COUNT(*) FROM career_audit')->fetch_row()[0];
        $steps = ['Rows in career_audit before: ' . $count()];
        $conn->begin_transaction();
        $steps[] = 'START TRANSACTION';
        $conn->query("INSERT INTO career_audit (career_id, action, new_name, changed_by) VALUES (0, 'INSERT', 'Transaction demo row', 'DB Lab')");
        $steps[] = 'INSERT INTO career_audit ... → rows inside the transaction: ' . $count();
        $conn->rollback();
        $steps[] = 'ROLLBACK';
        $steps[] = 'Rows after ROLLBACK: ' . $count() . ' (the inserted row was undone)';
        $demo['transaction'] = $steps;
    }
}

// ---- Inputs for the procedure demos ----
$students = $ready ? subornaQuery($conn, "SELECT u.user_id, u.name, COUNT(ss.student_skill_id) AS skills FROM users u LEFT JOIN student_skills ss ON ss.user_id = u.user_id WHERE u.role = 'student' GROUP BY u.user_id, u.name ORDER BY skills DESC, u.name") : [];
$careers = $ready ? subornaQuery($conn, 'SELECT career_id, career_name FROM careers ORDER BY career_name') : [];
$sid = (int)(filter_input(INPUT_GET, 'student', FILTER_VALIDATE_INT) ?: ($students[0]['user_id'] ?? 0));
// Default career: the selected student's best match, so the demo opens on a meaningful result.
$bestCareer = ($ready && $sid) ? (subornaQuery($conn, 'SELECT career_id FROM v_student_career_match WHERE user_id = ? ORDER BY match_percent DESC, career_name LIMIT 1', 'i', $sid)[0]['career_id'] ?? 0) : 0;
$cid = (int)(filter_input(INPUT_GET, 'career', FILTER_VALIDATE_INT) ?: ($bestCareer ?: ($careers[0]['career_id'] ?? 0)));

$myTables = ['student_skills', 'saved_careers', 'skill_goals', 'career_audit', 'login_attempts', 'activity_log'];
$related = array_merge($myTables, ['careers', 'career_skills', 'users']);
$status = subornaDbStatus($conn);

$inList = static fn(array $names) => "'" . implode("','", array_map([$conn, 'real_escape_string'], $names)) . "'";
$safe = static function (callable $fn) { try { return $fn(); } catch (Throwable $e) { return [['error' => $e->getMessage()]]; } };

if ($ready) {
    $rowCounts = [];
    foreach ($myTables as $t) $rowCounts[$t] = (int)$conn->query("SELECT COUNT(*) FROM `$t`")->fetch_row()[0];
    $constraints = $safe(fn() => subornaQuery($conn, "SELECT tc.TABLE_NAME AS `table`, tc.CONSTRAINT_NAME AS name, tc.CONSTRAINT_TYPE AS type,
            GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION) AS columns,
            MAX(CONCAT(k.REFERENCED_TABLE_NAME, '(', k.REFERENCED_COLUMN_NAME, ')')) AS `references`,
            MAX(rc.DELETE_RULE) AS on_delete
        FROM information_schema.TABLE_CONSTRAINTS tc
        LEFT JOIN information_schema.KEY_COLUMN_USAGE k ON k.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA AND k.TABLE_NAME = tc.TABLE_NAME AND k.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
        LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS rc ON rc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA AND rc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME AND rc.TABLE_NAME = tc.TABLE_NAME
        WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME IN (" . $inList($myTables) . ")
        GROUP BY tc.TABLE_NAME, tc.CONSTRAINT_NAME, tc.CONSTRAINT_TYPE
        ORDER BY FIELD(tc.TABLE_NAME, " . $inList($myTables) . "), FIELD(tc.CONSTRAINT_TYPE, 'PRIMARY KEY', 'UNIQUE', 'FOREIGN KEY', 'CHECK')"));
    $checks = $safe(fn() => subornaQuery($conn, "SELECT TABLE_NAME AS `table`, CONSTRAINT_NAME AS name, CHECK_CLAUSE AS rule FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN (" . $inList($myTables) . ")"));
    $indexes = $safe(fn() => subornaQuery($conn, "SELECT TABLE_NAME AS `table`, INDEX_NAME AS `index`, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns,
            IF(MIN(NON_UNIQUE) = 0, 'UNIQUE', 'NON-UNIQUE') AS kind, MAX(INDEX_TYPE) AS type
        FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (" . $inList($related) . ")
        GROUP BY TABLE_NAME, INDEX_NAME ORDER BY FIELD(TABLE_NAME, " . $inList($related) . "), INDEX_NAME = 'PRIMARY' DESC, INDEX_NAME"));
    $explainSkill = (string)($conn->query("SELECT skill_name FROM career_skills WHERE skill_name <> '' ORDER BY career_skill_id LIMIT 1")->fetch_row()[0] ?? 'SQL');
    $explainWith = $safe(fn() => subornaQuery($conn, 'EXPLAIN SELECT career_id FROM career_skills WHERE skill_name = ?', 's', $explainSkill));
    $explainWithout = $safe(fn() => subornaQuery($conn, 'EXPLAIN SELECT career_id FROM career_skills IGNORE INDEX (idx_career_skills_name) WHERE skill_name = ?', 's', $explainSkill));
    $viewDefs = $safe(fn() => subornaQuery($conn, 'SELECT TABLE_NAME AS name, VIEW_DEFINITION AS definition FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $inList(SUBORNA_VIEWS) . ')'));
    $viewDefs = array_column($viewDefs, 'definition', 'name');
    $viewRows = [
        'v_career_overview' => $safe(fn() => subornaQuery($conn, 'SELECT * FROM v_career_overview ORDER BY times_saved DESC, skill_count DESC LIMIT 10')),
        'v_student_career_match' => $safe(fn() => subornaQuery($conn, 'SELECT * FROM v_student_career_match WHERE user_id = ? ORDER BY match_percent DESC LIMIT 10', 'i', $sid)),
        'v_skill_demand' => $safe(fn() => subornaQuery($conn, 'SELECT * FROM v_skill_demand ORDER BY careers_needing DESC, students_having DESC LIMIT 10')),
        'v_login_security' => $safe(fn() => subornaQuery($conn, 'SELECT * FROM v_login_security ORDER BY recent_failed DESC, last_attempt DESC LIMIT 10')),
        // [ashasuborna] Learning plan and Student Insights views (#58, #60)
        'v_goal_progress' => $safe(fn() => subornaQuery($conn, 'SELECT * FROM v_goal_progress ORDER BY percent_done DESC LIMIT 10')),
        'v_student_leaderboard' => $safe(fn() => subornaQuery($conn, 'SELECT * FROM v_student_leaderboard ORDER BY progress_score DESC LIMIT 10')),
    ];
    $viewSql = [
        'v_career_overview' => 'SELECT * FROM v_career_overview ORDER BY times_saved DESC, skill_count DESC LIMIT 10;',
        'v_student_career_match' => "SELECT * FROM v_student_career_match WHERE user_id = {$sid} ORDER BY match_percent DESC LIMIT 10;",
        'v_skill_demand' => 'SELECT * FROM v_skill_demand ORDER BY careers_needing DESC, students_having DESC LIMIT 10;',
        'v_login_security' => 'SELECT * FROM v_login_security ORDER BY recent_failed DESC, last_attempt DESC LIMIT 10;',
        'v_goal_progress' => 'SELECT * FROM v_goal_progress ORDER BY percent_done DESC LIMIT 10;',
        'v_student_leaderboard' => 'SELECT * FROM v_student_leaderboard ORDER BY progress_score DESC LIMIT 10;',
    ];
    $routineDefs = $safe(fn() => subornaQuery($conn, 'SELECT ROUTINE_NAME AS name, ROUTINE_TYPE AS type, ROUTINE_DEFINITION AS definition FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME IN (' . $inList(SUBORNA_ROUTINES) . ')'));
    $routineDefs = array_column($routineDefs, null, 'name');
    // [ashasuborna] Second career for sp_compare_careers: the first one that is not $cid (#59)
    $cid2 = 0; foreach ($careers as $c) { if ((int)$c['career_id'] !== $cid) { $cid2 = (int)$c['career_id']; break; } }
    $calls = [
        ["SELECT fn_skill_match_percent({$sid}, {$cid}) AS match_percent;", $safe(fn() => subornaQuery($conn, 'SELECT fn_skill_match_percent(?, ?) AS match_percent', 'ii', $sid, $cid)), 'fn_skill_match_percent', 'Stored function: one number, usable inside any SELECT.'],
        ["CALL sp_student_skill_gap({$sid}, {$cid});", $safe(fn() => subornaQuery($conn, 'CALL sp_student_skill_gap(?, ?)', 'ii', $sid, $cid)), 'sp_student_skill_gap', 'Missing skills with a NOT EXISTS subquery.'],
        ["CALL sp_top_matching_careers({$sid}, 5);", $safe(fn() => subornaQuery($conn, 'CALL sp_top_matching_careers(?, 5)', 'i', $sid)), 'sp_top_matching_careers', 'Reads the v_student_career_match view; EXISTS subquery marks saved careers.'],
        ['CALL sp_category_report();', $safe(fn() => subornaQuery($conn, 'CALL sp_category_report()')), 'sp_category_report', 'GROUP BY ... WITH ROLLUP adds the grand total row.'],
        ["CALL sp_compare_careers({$sid}, {$cid}, {$cid2});", $safe(fn() => subornaQuery($conn, 'CALL sp_compare_careers(?, ?, ?)', 'iii', $sid, $cid, $cid2)), 'sp_compare_careers', 'FULL OUTER JOIN made from LEFT JOIN UNION LEFT JOIN, then GROUP BY; used by career/compare.php.'],
    ];
    $triggers = $safe(fn() => subornaQuery($conn, 'SELECT TRIGGER_NAME AS name, ACTION_TIMING AS timing, EVENT_MANIPULATION AS event, EVENT_OBJECT_TABLE AS `table`, ACTION_STATEMENT AS definition FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN (' . $inList(SUBORNA_TRIGGERS) . ') ORDER BY EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION'));
    $audit = $safe(fn() => subornaQuery($conn, 'SELECT audit_id, career_id, action, old_name, new_name, old_demand, new_demand, changed_by, changed_at FROM career_audit ORDER BY audit_id DESC LIMIT 12'));
}

function labTable(array $rows, array $skip = []): string
{
    if (!$rows) return '<p class="hint">No rows.</p>';
    if (isset($rows[0]['error'])) return '<p class="note err">' . e($rows[0]['error']) . '</p>';
    $cols = array_values(array_diff(array_keys($rows[0]), $skip));
    $html = '<div class="scroll"><table><thead><tr>';
    foreach ($cols as $c) $html .= '<th>' . e($c) . '</th>';
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr>';
        foreach ($cols as $c) $html .= '<td>' . ($r[$c] === null ? '<span class="hint">NULL</span>' : e($r[$c])) . '</td>';
        $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}
function labSql(string $sql): string { return '<pre class="sql">' . e(trim($sql)) . '</pre>'; }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>DB Lab | CareerRoadmap</title>
<style>body{font:16px Arial;margin:0}.wrap{max-width:1150px;margin:32px auto;padding:26px;border-radius:12px}</style>
<link rel="stylesheet" href="../assets/cute-theme.css?v=20261115-motion3"><?=adminToolsStyles()?>
<style>
table{width:100%;border-collapse:collapse;font-size:14px}th,td{padding:8px 10px;border-bottom:1px solid #26324f;text-align:left;vertical-align:top}th{color:#9fb0cc;font-weight:600;white-space:nowrap}
.scroll{overflow-x:auto;margin:8px 0}.lab{margin:22px 0;padding:20px;border:1px solid #2c3958;border-radius:14px;background:#0f182b}.lab h2{margin:0 0 4px;font-size:20px}.lab h3{margin:18px 0 6px;font-size:16px;color:#bff7ee}
.crit{display:inline-block;margin-left:8px;padding:2px 9px;border-radius:6px;background:#1d2a52;color:#b9c7ff;font-size:12px;vertical-align:middle}
.toc{display:flex;flex-wrap:wrap;gap:8px;margin:6px 0 4px}.toc a{padding:6px 12px;border-radius:999px;background:#151f36;border:1px solid #36456a;color:#cfe0ff;text-decoration:none;font-size:14px}.toc a:hover{border-color:#7ff0e0}
pre.sql{white-space:pre-wrap;margin:8px 0;padding:12px;border-radius:9px;background:#0a1120;border:1px solid #22304d;color:#bfe3ff;font:13px Consolas,monospace}
details{margin:8px 0}summary{cursor:pointer;color:#7ff0e0}.ok-pill{color:#7ff0b8;font-weight:bold}.bad-pill{color:#ffa3b5;font-weight:bold}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px}.er svg{width:100%;height:auto;background:#0a1120;border-radius:12px;border:1px solid #22304d}
.inline{display:inline}.steps li{margin:4px 0;font-family:Consolas,monospace;font-size:14px}
</style></head>
<body class="neon-app"><a class="admin-home-icon" href="dashboard.php" aria-label="Admin dashboard" title="Admin dashboard"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3.5 10 8.5-7 8.5 7"/><path d="M5.5 9v11h13V9M9 20v-6h6v6"/></svg></a><a href="../logout.php" style="position:fixed;top:18px;right:22px;background:#5633a3;color:white;padding:10px 16px;border-radius:6px;text-decoration:none;z-index:10">Logout</a>
<main class="wrap"><?=adminToolsNav('database_lab.php')?>
<h1>DB Lab <span class="crit">Suborna's database part</span></h1>
<p class="hint">Every object below lives in <code>database_suborna.sql</code> and runs live on the <code>career_roadmap</code> database.</p>
<?php if($message):?><p class="note ok"><?=e($message)?></p><?php endif;?><?php if($error):?><p class="note err"><?=e($error)?></p><?php endif;?>
<div class="stats">
<?php foreach(['tables'=>count(SUBORNA_TABLES),'views'=>count(SUBORNA_VIEWS),'routines'=>count(SUBORNA_ROUTINES),'triggers'=>count(SUBORNA_TRIGGERS)] as $k=>$want):?><span><?=ucfirst($k)?> <strong><?=$status[$k]?>/<?=$want?></strong></span><?php endforeach;?>
<form method="post" class="inline"><input type="hidden" name="action" value="reinstall"><button type="submit" title="Runs database_suborna.sql again">Reinstall</button></form>
</div>
<nav class="toc" aria-label="Sections"><a href="#er">1 ER diagram</a><a href="#keys">2 Keys &amp; constraints</a><a href="#indexes">3 Indexes</a><a href="#views">4 Views</a><a href="#routines">5 Function &amp; procedures</a><a href="#triggers">6 Triggers</a><a href="#transactions">7 Transactions</a><a href="#normal">8 Normalization</a><a href="#sqlmap">9 SQL map</a></nav>
<?php if(!$ready):?><p class="note err">The module is not installed yet. Press Reinstall.</p></main></body></html><?php exit(); endif;?>

<section class="lab er" id="er"><h2>1. ER diagram of my part <span class="crit">A2 · B1</span></h2>
<p class="hint">Solid line = foreign key (crow's foot = many side). Dashed line = logical link kept without a foreign key on purpose.</p>
<svg viewBox="0 0 1000 470" role="img" aria-label="ER diagram: users 1-to-many student_skills, users many-to-many careers through saved_careers, careers 1-to-many career_skills, careers to career_audit by trigger, login_attempts and activity_log">
<defs><style>.box{fill:#131d32;stroke:#4b6aa8;stroke-width:1.5}.mine{stroke:#7ff0e0;stroke-width:2.2}.hd{fill:#cfe0ff;font:bold 15px Arial}.at{fill:#9fb0cc;font:12px Consolas,monospace}.pk{fill:#ffd88a;font:12px Consolas,monospace}.fk{fill:#a5dcff;font:12px Consolas,monospace}.ln{stroke:#7ff0e0;stroke-width:1.6;fill:none}.dl{stroke:#8a96b3;stroke-width:1.4;stroke-dasharray:6 5;fill:none}.lb{fill:#7ff0e0;font:bold 12px Arial}.lg{fill:#8a96b3;font:12px Arial}</style></defs>
<rect class="box" x="30" y="150" width="190" height="112" rx="10"/><text class="hd" x="45" y="174">users</text><text class="pk" x="45" y="196">PK user_id</text><text class="at" x="45" y="214">name, email (UNIQUE)</text><text class="at" x="45" y="232">role, created_at</text>
<rect class="box mine" x="330" y="20" width="230" height="130" rx="10"/><text class="hd" x="345" y="44">student_skills ★</text><text class="pk" x="345" y="66">PK student_skill_id</text><text class="fk" x="345" y="84">FK user_id → users</text><text class="at" x="345" y="102">skill_name, skill_level</text><text class="at" x="345" y="120">UNIQUE(user_id, skill_name)</text><text class="at" x="345" y="138">CHECK skill_name not blank</text>
<rect class="box mine" x="330" y="195" width="230" height="118" rx="10"/><text class="hd" x="345" y="219">saved_careers ★</text><text class="pk" x="345" y="241">PK saved_id</text><text class="fk" x="345" y="259">FK user_id → users</text><text class="fk" x="345" y="277">FK career_id → careers</text><text class="at" x="345" y="295">UNIQUE(user_id, career_id)</text>
<rect class="box" x="670" y="195" width="190" height="112" rx="10"/><text class="hd" x="685" y="219">careers</text><text class="pk" x="685" y="241">PK career_id</text><text class="at" x="685" y="259">career_name, category</text><text class="at" x="685" y="277">demand_level ★ (ENUM)</text>
<rect class="box" x="670" y="20" width="200" height="100" rx="10"/><text class="hd" x="685" y="44">career_skills</text><text class="pk" x="685" y="66">PK career_skill_id</text><text class="fk" x="685" y="84">FK career_id → careers</text><text class="at" x="685" y="102">skill_name (indexed ★)</text>
<rect class="box mine" x="670" y="350" width="210" height="100" rx="10"/><text class="hd" x="685" y="374">career_audit ★</text><text class="pk" x="685" y="396">PK audit_id</text><text class="at" x="685" y="414">career_id (no FK), action</text><text class="at" x="685" y="432">old/new name, changed_by</text>
<rect class="box mine" x="30" y="330" width="200" height="100" rx="10"/><text class="hd" x="45" y="354">login_attempts ★</text><text class="pk" x="45" y="376">PK attempt_id</text><text class="at" x="45" y="394">email, success</text><text class="at" x="45" y="412">INDEX(email, attempted_at)</text>
<rect class="box mine" x="330" y="350" width="230" height="100" rx="10"/><text class="hd" x="345" y="374">activity_log ★</text><text class="pk" x="345" y="396">PK log_id</text><text class="at" x="345" y="414">user_id (no FK), action</text><text class="at" x="345" y="432">INDEX(action), INDEX(user_id)</text>
<rect class="box mine" x="30" y="10" width="200" height="118" rx="10"/><text class="hd" x="45" y="34">skill_goals ★</text><text class="pk" x="45" y="56">PK goal_id</text><text class="fk" x="45" y="74">FK user_id → users</text><text class="fk" x="45" y="92">FK career_id → careers</text><text class="at" x="45" y="110">status ENUM, target_date</text>
<path class="ln" d="M125 150 L125 128"/><text class="lb" x="132" y="146">1</text><text class="lb" x="132" y="138"></text><text class="lb" x="104" y="140">N</text>
<path class="ln" d="M220 185 L330 85"/><text class="lb" x="236" y="160">1</text><text class="lb" x="306" y="100">N</text><path class="ln" d="M322 85 l8 -8 M322 85 l8 8"/>
<path class="ln" d="M220 225 L330 250"/><text class="lb" x="236" y="216">1</text><text class="lb" x="306" y="238">N</text><path class="ln" d="M322 250 l8 -8 M322 250 l8 8"/>
<path class="ln" d="M670 250 L560 250"/><text class="lb" x="648" y="242">1</text><text class="lb" x="568" y="242">N</text><path class="ln" d="M568 250 l-8 -8 M568 250 l-8 8"/>
<path class="ln" d="M765 195 L765 120"/><text class="lb" x="772" y="185">1</text><text class="lb" x="772" y="136">N</text>
<path class="dl" d="M775 307 L775 350"/><text class="lg" x="784" y="334">written by triggers</text>
<path class="dl" d="M125 262 L125 330"/><text class="lg" x="132" y="300">email (no FK)</text>
<path class="dl" d="M210 262 L350 350"/><text class="lg" x="250" y="322">user_id (no FK)</text>
<text class="lg" x="600" y="160">users ⟷ careers = many-to-many via saved_careers</text>
</svg>
<h3>Rows in my tables</h3>
<div class="stats"><?php foreach($rowCounts as $t=>$n):?><span><?=e($t)?> <strong><?=$n?></strong></span><?php endforeach;?></div>
</section>

<section class="lab" id="keys"><h2>2. Keys &amp; constraints <span class="crit">B1 · B4</span></h2>
<p class="hint">Read live from <code>information_schema</code>. PRIMARY KEY = row identity, UNIQUE = no duplicates, FOREIGN KEY = valid parent row (CASCADE removes children with the parent), CHECK = value rule.</p>
<?=labTable($constraints)?>
<h3>CHECK constraints</h3><?=labTable($checks)?>
<p class="hint">No foreign key on <code>login_attempts.email</code> (wrong emails must be recorded too) or <code>activity_log.user_id</code> / <code>career_audit.career_id</code> (history must survive when the user or career is deleted).</p>
</section>

<section class="lab" id="indexes"><h2>3. Indexes &amp; EXPLAIN <span class="crit">B4</span></h2>
<?=labTable($indexes)?>
<div class="grid2">
<div><h3>With idx_career_skills_name</h3><?=labSql("EXPLAIN SELECT career_id FROM career_skills\nWHERE skill_name = '".$explainSkill."';")?><?=labTable($explainWith)?></div>
<div><h3>Same query, index ignored</h3><?=labSql("EXPLAIN SELECT career_id FROM career_skills IGNORE INDEX (idx_career_skills_name)\nWHERE skill_name = '".$explainSkill."';")?><?=labTable($explainWithout)?></div>
</div>
<p class="hint">With the index, <code>type = ref</code> and <code>key = idx_career_skills_name</code>: MariaDB jumps straight to the matching rows. Without it, <code>type = ALL</code> means a full table scan.</p>
</section>

<section class="lab" id="views"><h2>4. Views <span class="crit">B2</span></h2>
<form method="get" class="toolbar"><label>Student for the match view <select name="student"><?php foreach($students as $s):?><option value="<?=(int)$s['user_id']?>"<?=$sid===(int)$s['user_id']?' selected':''?>><?=e($s['name'])?> (<?=(int)$s['skills']?> skills)</option><?php endforeach;?></select></label><input type="hidden" name="career" value="<?=$cid?>"><button>Show</button></form>
<?php foreach($viewRows as $name=>$rows):?>
<h3><?=e($name)?></h3><?=labSql($viewSql[$name])?><?=labTable($rows)?>
<details><summary>View definition (CREATE VIEW)</summary><?=labSql('CREATE OR REPLACE VIEW '.$name.' AS '.($viewDefs[$name]??''))?></details>
<?php endforeach;?>
</section>

<section class="lab" id="routines"><h2>5. Stored function &amp; procedures <span class="crit">B2</span></h2>
<form method="get" class="toolbar" action="#routines"><label>Student <select name="student"><?php foreach($students as $s):?><option value="<?=(int)$s['user_id']?>"<?=$sid===(int)$s['user_id']?' selected':''?>><?=e($s['name'])?> (<?=(int)$s['skills']?> skills)</option><?php endforeach;?></select></label>
<label>Career <select name="career"><?php foreach($careers as $c):?><option value="<?=(int)$c['career_id']?>"<?=$cid===(int)$c['career_id']?' selected':''?>><?=e($c['career_name'])?></option><?php endforeach;?></select></label><button>Run</button></form>
<?php foreach($calls as [$sql,$rows,$routine,$about]):?>
<h3><?=e($routine)?></h3><p class="hint"><?=e($about)?></p><?=labSql($sql)?><?=labTable($rows)?>
<details><summary>Definition</summary><?=labSql(($routineDefs[$routine]['definition']??''))?></details>
<?php endforeach;?>
<h3>sp_unlock_login</h3><p class="hint">Used by Activity log → Unlock. Runs a DELETE and an INSERT inside one transaction with an EXIT HANDLER that rolls back on any error.</p>
<?=labSql("CALL sp_unlock_login('student@example.com', 'admin', @removed);\nSELECT @removed;")?>
<details><summary>Definition</summary><?=labSql($routineDefs['sp_unlock_login']['definition']??'')?></details>
<h3>sp_plan_goals</h3><p class="hint">Used by My Learning Plan. INSERT IGNORE … SELECT with NOT EXISTS copies the missing skills into skill_goals; the OUT parameter returns ROW_COUNT().</p>
<?=labSql("CALL sp_plan_goals(:user_id, :career_id, 4, @added);\nSELECT @added;")?>
<details><summary>Definition</summary><?=labSql($routineDefs['sp_plan_goals']['definition']??'')?></details>
</section>

<section class="lab" id="triggers"><h2>6. Triggers <span class="crit">B2</span></h2>
<?=labTable($triggers,['definition'])?>
<?php foreach($triggers as $t): if(isset($t['error'])) break;?><details><summary><?=e($t['name'])?></summary><?=labSql($t['definition'])?></details><?php endforeach;?>
<h3>Trigger test: insert a blank skill</h3>
<form method="post" action="#triggers"><input type="hidden" name="action" value="trigger_test"><button type="submit">Run trigger test</button></form>
<?php if(isset($demo['trigger'])):?><p class="note <?=$demo['trigger']['ok']?'ok':'err'?>"><?=e($demo['trigger']['text'])?></p><?php endif;?>
<h3>career_audit (filled only by trg_careers_ai / _au / _ad)</h3>
<p class="hint">Add, edit or delete a career on the <a class="btn-link" href="careers.php">Careers</a> page and its row appears here with the admin's name.</p>
<?=labTable($audit)?>
</section>

<section class="lab" id="transactions"><h2>7. Transactions <span class="crit">B4</span></h2>
<table><thead><tr><th>Where</th><th>What happens</th></tr></thead><tbody>
<tr><td><code>sp_unlock_login</code></td><td>START TRANSACTION → DELETE failed attempts → INSERT activity_log → COMMIT; any error → ROLLBACK + RESIGNAL.</td></tr>
<tr><td><code>admin/careers.php</code> delete</td><td>begin_transaction → DELETE career_skills → UPDATE ai_recommendations → DELETE careers → commit, or rollback on error.</td></tr>
<tr><td>Trigger test above</td><td>The test insert runs inside a transaction that is always rolled back, so no test data stays.</td></tr>
</tbody></table>
<h3>Live ROLLBACK demo</h3>
<form method="post" action="#transactions"><input type="hidden" name="action" value="transaction_test"><button type="submit">Run transaction demo</button></form>
<?php if(isset($demo['transaction'])):?><ol class="steps"><?php foreach($demo['transaction'] as $s):?><li><?=e($s)?></li><?php endforeach;?></ol><?php endif;?>
<p class="hint">ACID: Atomicity (all or nothing), Consistency (constraints stay true), Isolation (others do not see uncommitted rows), Durability (committed data survives a restart, InnoDB).</p>
</section>

<section class="lab" id="normal"><h2>8. Normalization <span class="crit">B1</span></h2>
<table><thead><tr><th>Table</th><th>1NF</th><th>2NF</th><th>3NF</th></tr></thead><tbody>
<tr><td>student_skills</td><td>One skill per row, no lists in a cell</td><td>Single-column key (student_skill_id); UNIQUE(user_id, skill_name) is the natural key and skill_level depends on the whole pair</td><td>Student name/email are not copied here, only user_id</td></tr>
<tr><td>saved_careers</td><td>One saved career per row</td><td>note and saved_at depend on the whole (user_id, career_id) pair</td><td>Career name and demand are read through the FK, not stored again</td></tr>
<tr><td>skill_goals</td><td>One goal (skill) per row</td><td>status, target_date depend on the whole (user_id, skill_name) natural key</td><td>Career name read through FK career_id; completed_at is set by a trigger, CHECK keeps it consistent with status</td></tr>
<tr><td>career_audit</td><td>Atomic old/new values</td><td>Single-column key</td><td>Stores a snapshot on purpose: history must stay correct after the career changes</td></tr>
<tr><td>login_attempts</td><td>One attempt per row</td><td>Single-column key</td><td>Lock status is computed (v_login_security), not stored</td></tr>
<tr><td>activity_log</td><td>One event per row</td><td>Single-column key</td><td>user_name is a snapshot for history, like career_audit</td></tr>
</tbody></table>
<p class="hint">Before: the Skill Gap checker forgot the ticked skills. Now the skills are stored once in <code>student_skills</code>, and match % is derived by a view and a function instead of being saved (no update anomalies).</p>
</section>

<section class="lab" id="sqlmap"><h2>9. Where each SQL type is used <span class="crit">B2 · B3</span></h2>
<table><thead><tr><th>Type</th><th>Example in my code</th><th>File</th></tr></thead><tbody>
<tr><td>CREATE</td><td>INSERT … ON DUPLICATE KEY UPDATE (add skill), INSERT IGNORE (save career)</td><td>career/my_skills.php</td></tr>
<tr><td>READ</td><td>SELECT skills, saved careers JOIN careers</td><td>career/my_skills.php</td></tr>
<tr><td>UPDATE</td><td>UPDATE student_skills SET skill_level</td><td>career/my_skills.php</td></tr>
<tr><td>DELETE</td><td>DELETE skill / unsave career, DELETE login_attempts</td><td>career/my_skills.php, sp_unlock_login</td></tr>
<tr><td>JOIN</td><td>CROSS JOIN + LEFT JOIN (match), JOIN saved_careers ↔ careers</td><td>v_student_career_match, my_skills.php</td></tr>
<tr><td>Subquery</td><td>NOT EXISTS, EXISTS, correlated COUNT(*)</td><td>sp_student_skill_gap, sp_top_matching_careers, v_career_overview, v_skill_demand</td></tr>
<tr><td>Aggregate</td><td>COUNT, SUM, ROUND, GROUP BY, WITH ROLLUP, CASE</td><td>v_login_security, sp_category_report, admin/reports.php</td></tr>
<tr><td>View / Function / Procedure / Trigger</td><td>6 views, 1 function, 6 procedures, 7 triggers</td><td>database_suborna.sql</td></tr>
<tr><td>Window function</td><td>RANK() OVER, NTILE(4) OVER</td><td>admin/student_insights.php</td></tr>
<tr><td>GROUP BY · HAVING / anti-join</td><td>Most planned skills, students with no skill profile (LEFT JOIN … IS NULL)</td><td>admin/student_insights.php</td></tr>
<tr><td>FULL OUTER JOIN (emulated)</td><td>LEFT JOIN UNION LEFT JOIN</td><td>sp_compare_careers, career/compare.php</td></tr>
<tr><td>INSERT … SELECT</td><td>Missing skills → learning goals</td><td>sp_plan_goals, career/learning_plan.php</td></tr>
<tr><td>Transaction</td><td>START TRANSACTION … COMMIT / ROLLBACK</td><td>sp_unlock_login, admin/careers.php, this page</td></tr>
<tr><td>Index</td><td>idx_career_skills_name, idx_careers_category_demand, idx_activity_log_user, composite UNIQUE keys</td><td>database_suborna.sql</td></tr>
</tbody></table>
</section>
</main><script src="../assets/page-navigation.js" defer></script></body></html>
