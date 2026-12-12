<?php
// [ashasuborna] Student Insights: admin view of every student's skills, goals and saved careers (#60)
// Uses the v_student_leaderboard view, window functions (RANK, NTILE), GROUP BY ... HAVING,
// an anti-join (LEFT JOIN ... IS NULL), v_goal_progress and a per-student drill-down.
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { header('Location: ../login.php'); exit(); }
require_once '../config/db.php'; require_once '../includes/module_helpers.php'; require_once '../includes/admin_tools.php'; require_once '../includes/suborna_db.php';
ensureAdminToolTables($conn);
$ready = subornaDbReady($conn);
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

$search = mb_substr(requestText($_GET, 'q'), 0, 80);
$studentId = (int)requestText($_GET, 'student');
$board = $planned = $idle = $goalStats = $detail = [];
$totals = ['students' => 0, 'with_skills' => 0, 'goals' => 0, 'done' => 0];
if ($ready) {
    // Ranking with window functions over the view; the search uses a LIKE parameter.
    $like = '%' . $search . '%';
    $board = subornaQuery($conn, "SELECT RANK() OVER (ORDER BY progress_score DESC, best_match DESC) AS rank_no,
                                         NTILE(4) OVER (ORDER BY progress_score DESC, best_match DESC) AS quartile,
                                         l.*
                                  FROM v_student_leaderboard l
                                  WHERE l.name LIKE ? OR l.email LIKE ?
                                  ORDER BY rank_no, l.name", 'ss', $like, $like);
    $t = subornaQuery($conn, "SELECT COUNT(*) AS students, SUM(skills > 0) AS with_skills, SUM(goals_total) AS goals, SUM(goals_done) AS done FROM v_student_leaderboard");
    $totals = array_map('intval', $t[0] ?? $totals);
    // Skills most students are planning to learn: GROUP BY ... HAVING.
    $planned = subornaQuery($conn, "SELECT skill_name, COUNT(*) AS students, SUM(status = 'done') AS finished
                                    FROM skill_goals GROUP BY skill_name HAVING COUNT(*) >= 1
                                    ORDER BY students DESC, finished DESC, skill_name LIMIT 8");
    // Students who have not built a skill profile yet: anti-join.
    $idle = subornaQuery($conn, "SELECT u.user_id, u.name, u.email, u.created_at
                                 FROM users u LEFT JOIN student_skills s ON s.user_id = u.user_id
                                 WHERE u.role = 'student' AND s.student_skill_id IS NULL
                                 ORDER BY u.created_at DESC LIMIT 10");
    if ($studentId) {
        $who = subornaQuery($conn, "SELECT * FROM v_student_leaderboard WHERE user_id = ?", 'i', $studentId);
        if ($who) {
            $detail = [
                'who' => $who[0],
                'skills' => subornaQuery($conn, "SELECT skill_name, skill_level, added_at FROM student_skills WHERE user_id = ? ORDER BY skill_name", 'i', $studentId),
                'goals' => subornaQuery($conn, "SELECT career_name, total_goals, done, percent_done, next_deadline FROM v_goal_progress WHERE user_id = ? ORDER BY percent_done DESC", 'i', $studentId),
                'top' => subornaQuery($conn, "CALL sp_top_matching_careers(?, 3)", 'i', $studentId),
            ];
        }
    }
}
$quartileLabel = [1 => 'Top 25%', 2 => 'Upper middle', 3 => 'Lower middle', 4 => 'Needs a push'];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Student Insights | CareerRoadmap</title>
<style>body{font:16px Arial;margin:0}.wrap{max-width:1150px;margin:32px auto;padding:26px;border-radius:12px}</style>
<link rel="stylesheet" href="../assets/cute-theme.css?v=20261115-motion3"><?=adminToolsStyles()?>
<style>
table{width:100%;border-collapse:collapse;font-size:14px}th,td{padding:8px 10px;border-bottom:1px solid #26324f;text-align:left;vertical-align:top}th{color:#9fb0cc;font-weight:600;white-space:nowrap}
.scroll{overflow-x:auto;margin:8px 0}.lab{margin:22px 0;padding:20px;border:1px solid #2c3958;border-radius:14px;background:#0f182b}.lab h2{margin:0 0 4px;font-size:20px}
.crit{display:inline-block;margin-left:8px;padding:2px 9px;border-radius:6px;background:#1d2a52;color:#b9c7ff;font-size:12px;vertical-align:middle}
pre.sql{white-space:pre-wrap;margin:8px 0;padding:12px;border-radius:9px;background:#0a1120;border:1px solid #22304d;color:#bfe3ff;font:13px Consolas,monospace}
details{margin:8px 0}summary{cursor:pointer;color:#7ff0e0}.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px}.grid2>*{min-width:0}main.wrap .grid2 table{min-width:0}main.wrap .lab{overflow-x:auto}
.bar{height:8px;border-radius:99px;background:#1b2742;overflow:hidden;min-width:80px}.bar span{display:block;height:100%;background:linear-gradient(90deg,#48d6a8,#7ff0e0)}
.q1{color:#7ff0b8;font-weight:bold}.q4{color:#ffb4c4}.medal{font-size:18px}.search{display:flex;gap:8px;margin:8px 0}.search input{flex:1;padding:9px;border-radius:9px;border:1px solid #344363;background:#0d1526;color:#eef2ff}
tr.sel td{background:#14233f}
</style></head>
<body class="neon-app"><a class="admin-home-icon" href="dashboard.php" aria-label="Admin dashboard" title="Admin dashboard"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3.5 10 8.5-7 8.5 7"/><path d="M5.5 9v11h13V9M9 20v-6h6v6"/></svg></a><a href="../logout.php" style="position:fixed;top:18px;right:22px;background:#5633a3;color:white;padding:10px 16px;border-radius:6px;text-decoration:none;z-index:10">Logout</a>
<main class="wrap"><?=adminToolsNav('student_insights.php')?>
<h1>Student Insights</h1>
<p class="hint">How students use the skill profile and learning plan: ranking, popular goals and who still needs help.</p>
<?php if(!$ready):?><p class="note err">The database module is not installed. Open DB Lab and press Reinstall.</p></main></body></html><?php exit(); endif;?>
<div class="stats"><span>Students <strong><?=$totals['students']?></strong></span><span>With a skill profile <strong><?=$totals['with_skills']?></strong></span><span>Learning goals <strong><?=$totals['goals']?></strong></span><span>Goals done <strong><?=$totals['done']?></strong></span></div>

<?php if($detail): $w=$detail['who'];?>
<section class="lab" id="detail"><h2><?=e($w['name'])?> <span class="crit"><?=e($w['email'])?></span></h2>
<p class="hint">Skills <?=(int)$w['skills']?> · saved careers <?=(int)$w['saved_careers']?> · goals <?=(int)$w['goals_done']?>/<?=(int)$w['goals_total']?> done · best match <?=(int)$w['best_match']?>% · <a href="student_insights.php<?=$search!==''?'?q='.urlencode($search):''?>">close</a></p>
<div class="grid2">
<div><h3>Skills</h3><?php if(!$detail['skills']):?><p class="hint">No skills saved yet.</p><?php else:?><table><thead><tr><th>Skill</th><th>Level</th><th>Added</th></tr></thead><tbody><?php foreach($detail['skills'] as $s):?><tr><td><?=e($s['skill_name'])?></td><td><?=e($s['skill_level'])?></td><td><?=e(substr((string)$s['added_at'],0,10))?></td></tr><?php endforeach;?></tbody></table><?php endif;?></div>
<div><h3>Top matching careers</h3><?php if(!$detail['top']):?><p class="hint">No matches yet.</p><?php else:?><table><thead><tr><th>Career</th><th>Match</th></tr></thead><tbody><?php foreach($detail['top'] as $c):?><tr><td><?=e($c['career_name'])?></td><td><?=(int)$c['match_percent']?>%</td></tr><?php endforeach;?></tbody></table><?php endif;?>
<h3>Learning plan</h3><?php if(!$detail['goals']):?><p class="hint">No learning plan yet.</p><?php else:?><table><thead><tr><th>Career</th><th>Done</th><th>Next deadline</th></tr></thead><tbody><?php foreach($detail['goals'] as $g):?><tr><td><?=e($g['career_name'])?></td><td><?=(int)$g['done']?>/<?=(int)$g['total_goals']?> (<?=(int)$g['percent_done']?>%)</td><td><?=e($g['next_deadline']??'-')?></td></tr><?php endforeach;?></tbody></table><?php endif;?></div>
</div>
<details><summary>SQL used</summary><?='<pre class="sql">'.e("SELECT * FROM v_student_leaderboard WHERE user_id = :id;\nSELECT skill_name, skill_level, added_at FROM student_skills WHERE user_id = :id;\nSELECT * FROM v_goal_progress WHERE user_id = :id;\nCALL sp_top_matching_careers(:id, 3);").'</pre>'?></details>
</section>
<?php endif;?>

<section class="lab" id="ranking"><h2>Student ranking <span class="crit">window functions</span></h2>
<p class="hint">Progress score = skills × 2 + goals done × 3 + saved careers. Click a name for details.</p>
<form class="search" method="get"><input type="search" name="q" value="<?=e($search)?>" placeholder="Search by name or email" aria-label="Search students"><button type="submit">Search</button></form>
<div class="scroll"><table><thead><tr><th>Rank</th><th>Student</th><th>Skills</th><th>Saved</th><th>Goals</th><th>Best match</th><th>Score</th><th>Group</th><th>Last active</th></tr></thead><tbody>
<?php if(!$board):?><tr><td colspan="9" class="hint">No students found.</td></tr><?php endif;?>
<?php foreach($board as $r): $q=(int)$r['quartile']; $rk=(int)$r['rank_no'];?>
<tr<?=(int)$r['user_id']===$studentId?' class="sel"':''?>><td><?=$rk<=3&&$r['progress_score']>0?'<span class="medal">'.['','🥇','🥈','🥉'][$rk].'</span>':$rk?></td>
<td><a href="?student=<?=(int)$r['user_id']?><?=$search!==''?'&amp;q='.urlencode($search):''?>#detail"><?=e($r['name'])?></a><br><span class="hint"><?=e($r['email'])?></span></td>
<td><?=(int)$r['skills']?></td><td><?=(int)$r['saved_careers']?></td><td><?=(int)$r['goals_done']?>/<?=(int)$r['goals_total']?></td>
<td><?=(int)$r['best_match']?>%<div class="bar"><span style="width:<?=(int)$r['best_match']?>%"></span></div></td>
<td><strong><?=(int)$r['progress_score']?></strong></td><?php /* NTILE splits ties arbitrarily, so a zero score is shown as Not started */ ?><td class="<?=(int)$r['progress_score']===0?'q4':($q===1?'q1':($q===4?'q4':''))?>"><?=e((int)$r['progress_score']===0?'Not started':($quartileLabel[$q]??''))?></td><td><?=e($r['last_active']??'-')?></td></tr>
<?php endforeach;?></tbody></table></div>
<details><summary>SQL used</summary><?='<pre class="sql">'.e("SELECT RANK() OVER (ORDER BY progress_score DESC, best_match DESC) AS rank_no,\n       NTILE(4) OVER (ORDER BY progress_score DESC, best_match DESC) AS quartile, l.*\nFROM v_student_leaderboard l\nWHERE l.name LIKE :q OR l.email LIKE :q;\n-- the view: LEFT JOIN three GROUP BY derived tables + scalar subqueries for best_match and last_active").'</pre>'?></details>
</section>

<div class="grid2">
<section class="lab"><h2>Most planned skills <span class="crit">GROUP BY · HAVING</span></h2>
<?php if(!$planned):?><p class="hint">No learning goals yet. Students create them on My Learning Plan.</p><?php else:?>
<table><thead><tr><th>Skill</th><th>Students</th><th>Finished</th></tr></thead><tbody><?php foreach($planned as $p):?><tr><td><?=e($p['skill_name'])?></td><td><?=(int)$p['students']?></td><td><?=(int)$p['finished']?></td></tr><?php endforeach;?></tbody></table><?php endif;?>
<details><summary>SQL used</summary><?='<pre class="sql">'.e("SELECT skill_name, COUNT(*) AS students, SUM(status = 'done') AS finished\nFROM skill_goals GROUP BY skill_name HAVING COUNT(*) >= 1\nORDER BY students DESC LIMIT 8;").'</pre>'?></details>
</section>
<section class="lab"><h2>Students without a skill profile <span class="crit">anti-join</span></h2>
<?php if(!$idle):?><p class="hint">Every student has saved at least one skill.</p><?php else:?>
<table><thead><tr><th>Student</th><th>Joined</th></tr></thead><tbody><?php foreach($idle as $u):?><tr><td><a href="?student=<?=(int)$u['user_id']?>#detail"><?=e($u['name'])?></a><br><span class="hint"><?=e($u['email'])?></span></td><td><?=e(substr((string)$u['created_at'],0,10))?></td></tr><?php endforeach;?></tbody></table><?php endif;?>
<details><summary>SQL used</summary><?='<pre class="sql">'.e("SELECT u.user_id, u.name, u.email FROM users u\nLEFT JOIN student_skills s ON s.user_id = u.user_id\nWHERE u.role = 'student' AND s.student_skill_id IS NULL;").'</pre>'?></details>
</section>
</div>
</main><script src="../assets/page-navigation.js" defer></script></body></html>
