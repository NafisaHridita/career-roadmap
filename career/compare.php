<?php
// [ashasuborna] Career Compare: two careers side by side with your match, shared and unique skills (#59)
// Uses sp_compare_careers (LEFT JOIN UNION LEFT JOIN = FULL OUTER JOIN, GROUP BY, EXISTS),
// v_career_overview (LEFT JOIN + correlated subquery) and fn_skill_match_percent.
session_start();
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../includes/admin_tools.php';
require_once __DIR__ . '/../includes/suborna_db.php';
careerPageRequireStudent();

$userId = (int)$_SESSION['user_id'];
$ready = ensureCareerTables($conn) && subornaDbReady($conn);
$h = 'careerPageEscape';

$careers = $ready ? subornaQuery($conn, 'SELECT career_id, career_name, fn_skill_match_percent(?, career_id) AS match_percent FROM careers ORDER BY match_percent DESC, career_name', 'i', $userId) : [];
$ids = array_map(static fn($c) => (int)$c['career_id'], $careers);
$a = (int)requestText($_GET, 'a');
$b = (int)requestText($_GET, 'b');
if (!in_array($a, $ids, true)) $a = $ids[0] ?? 0;
if (!in_array($b, $ids, true) || $b === $a) $b = current(array_filter($ids, static fn($id) => $id !== $a)) ?: 0;

$info = $rows = [];
if ($ready && $a && $b) {
    foreach (subornaQuery($conn, 'SELECT o.*, fn_skill_match_percent(?, o.career_id) AS match_percent,
                                         EXISTS (SELECT 1 FROM saved_careers s WHERE s.user_id = ? AND s.career_id = o.career_id) AS is_saved
                                  FROM v_career_overview o WHERE o.career_id IN (?, ?)', 'iiii', $userId, $userId, $a, $b) as $r) {
        $info[(int)$r['career_id']] = $r;
    }
    $rows = subornaQuery($conn, 'CALL sp_compare_careers(?, ?, ?)', 'iii', $userId, $a, $b);
}
$shared = count(array_filter($rows, static fn($r) => $r['in_a'] && $r['in_b']));
$total = count($rows);

careerPageStyles('Compare careers');
echo '<style>
.ms-section{margin:22px 0;padding:20px;border:1px solid #2c3958;border-radius:16px;background:#0f182b}.ms-section h2{margin:0 0 6px;font-size:20px}
.ms-form{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0}.ms-form select{padding:9px;border-radius:9px;border:1px solid #344363;background:#0d1526;color:#eef2ff;max-width:100%}
.cmp{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:700px){.cmp{grid-template-columns:1fr}}
.cmp .card{padding:16px;border-radius:14px;background:#131d32;border:1px solid #30405f}.cmp .card h3{margin:0 0 8px}.cmp dl{display:grid;grid-template-columns:auto 1fr;gap:4px 12px;margin:0}.cmp dt{color:#9fb0cc}
.big{font-size:30px;font-weight:800;color:#7ff0e0}.win{border-color:#48d6a8!important;box-shadow:0 0 0 1px #48d6a8 inset}
table.skills{width:100%;border-collapse:collapse;margin-top:8px}table.skills th,table.skills td{padding:8px 10px;border-bottom:1px solid #24314f;text-align:left}table.skills td.c{text-align:center}
.yes{color:#7ff0e0;font-weight:700}.no{color:#55627d}.have{color:#48d6a8}.need{color:#ffb4c4}.hint{color:#9fb0cc;font-size:14px}
.sql-used{margin-top:10px;font-size:13px;color:#9fb0cc}.sql-used code{display:block;white-space:pre-wrap;margin-top:6px;padding:10px;border-radius:8px;background:#0a1120;color:#bfe3ff}
.actions a{display:inline-block;margin:8px 8px 0 0}
</style>';
echo '<main class="career-wrap">';
careerPageHeader('Compare careers');
echo '<p class="hint">Pick two careers to see which skills they share, which are unique, and which ones you already have.</p>';
if (!$ready || count($ids) < 2) { echo '<p class="hint">At least two careers are needed to compare.</p></main></body></html>'; exit(); }

echo '<form method="get" class="ms-form"><select name="a" aria-label="First career">';
foreach ($careers as $c) echo '<option value="' . (int)$c['career_id'] . '"' . ((int)$c['career_id'] === $a ? ' selected' : '') . '>' . $h($c['career_name']) . ' (' . (int)$c['match_percent'] . '%)</option>';
echo '</select><strong>vs</strong><select name="b" aria-label="Second career">';
foreach ($careers as $c) echo '<option value="' . (int)$c['career_id'] . '"' . ((int)$c['career_id'] === $b ? ' selected' : '') . '>' . $h($c['career_name']) . ' (' . (int)$c['match_percent'] . '%)</option>';
echo '</select><button type="submit">Compare</button></form>';

$ma = (int)($info[$a]['match_percent'] ?? 0);
$mb = (int)($info[$b]['match_percent'] ?? 0);
echo '<section class="ms-section"><h2>Overview</h2><div class="cmp">';
foreach ([$a, $b] as $id) {
    $r = $info[$id] ?? [];
    $m = (int)($r['match_percent'] ?? 0);
    $isWin = $ma !== $mb && $m === max($ma, $mb);
    echo '<div class="card' . ($isWin ? ' win' : '') . '"><h3>' . $h($r['career_name'] ?? '') . ($isWin ? ' <small class="have">· better match for you</small>' : '') . '</h3>'
       . '<div class="big">' . $m . '%</div><div class="gap-bar"><span style="width:' . $m . '%"></span></div><dl>'
       . '<dt>Category</dt><dd>' . $h($r['category'] ?? '-') . '</dd>'
       . '<dt>Demand</dt><dd>' . $h($r['demand_level'] ?? '-') . '</dd>'
       . '<dt>Skills</dt><dd>' . (int)($r['skill_count'] ?? 0) . '</dd>'
       . '<dt>Saved by</dt><dd>' . (int)($r['times_saved'] ?? 0) . ' student(s)' . (!empty($r['is_saved']) ? ' · including you' : '') . '</dd></dl>'
       . '<div class="actions"><a href="skills.php?id=' . $id . '">Skill gap →</a><a href="career_details.php?id=' . $id . '">Details →</a></div></div>';
}
echo '</div><p class="hint">' . $shared . ' of ' . $total . ' skills are shared' . ($total ? ' (' . (int)round($shared / $total * 100) . '% overlap)' : '') . '.</p>'
   . '<details class="sql-used"><summary>SQL used</summary><code>SELECT o.*, fn_skill_match_percent(:user_id, o.career_id) AS match_percent,
       EXISTS (SELECT 1 FROM saved_careers s WHERE s.user_id = :user_id AND s.career_id = o.career_id) AS is_saved
FROM v_career_overview o WHERE o.career_id IN (:a, :b);</code></details></section>';

echo '<section class="ms-section"><h2>Skills side by side</h2><table class="skills"><thead><tr><th>Skill</th><th class="c">' . $h($info[$a]['career_name'] ?? 'A') . '</th><th class="c">' . $h($info[$b]['career_name'] ?? 'B') . '</th><th class="c">You</th></tr></thead><tbody>';
foreach ($rows as $r) {
    echo '<tr><td>' . $h($r['skill_name']) . ($r['in_a'] && $r['in_b'] ? ' <small class="hint">(shared)</small>' : '') . '</td>'
       . '<td class="c">' . ($r['in_a'] ? '<span class="yes">✔</span>' : '<span class="no">—</span>') . '</td>'
       . '<td class="c">' . ($r['in_b'] ? '<span class="yes">✔</span>' : '<span class="no">—</span>') . '</td>'
       . '<td class="c">' . ($r['you_have'] ? '<span class="have">Have</span>' : '<span class="need">Need</span>') . '</td></tr>';
}
echo '</tbody></table><p class="actions"><a href="learning_plan.php">Plan the skills you need →</a><a href="my_skills.php">My skill profile →</a></p>'
   . '<details class="sql-used"><summary>SQL used</summary><code>CALL sp_compare_careers(:user_id, :a, :b);
-- MariaDB has no FULL OUTER JOIN, so the procedure uses
-- (career A LEFT JOIN career B) UNION (career B LEFT JOIN career A), then GROUP BY skill_name,
-- and EXISTS (SELECT 1 FROM student_skills ...) for the "You" column.</code></details></section>';
echo '</main><script src="../assets/page-navigation.js" defer></script></body></html>';
