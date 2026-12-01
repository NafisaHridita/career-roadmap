<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    header('Location: ../login.php');
    exit();
}
require_once '../ai/generate_roadmap.php';

$report = $_SESSION['quiz_result_report'] ?? null;
$requestedCareer = trim((string)($_GET['career'] ?? ''));
$selectedCareer = null;
foreach ((array)($report['careers'] ?? []) as $career) {
    if (is_array($career) && hash_equals((string)($career['name'] ?? ''), $requestedCareer)) {
        $selectedCareer = $career;
        break;
    }
}

if (($_GET['generate'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $payload = json_decode((string)file_get_contents('php://input'), true);
    $requestedCareer = trim((string)($payload['career'] ?? $requestedCareer));
    $selectedCareer = null;
    foreach ((array)($report['careers'] ?? []) as $career) {
        if (is_array($career) && hash_equals((string)($career['name'] ?? ''), $requestedCareer)) {
            $selectedCareer = $career;
            break;
        }
    }
    if (!$selectedCareer) {
        http_response_code(400);
        echo json_encode(['error' => 'Choose one of the career paths shown in your results.']);
        exit;
    }
    $cacheKey = hash('sha256', $requestedCareer);
    $cached = $_SESSION['career_path_roadmaps'][$cacheKey] ?? null;
    if (is_array($cached) && count($cached['stages'] ?? []) === 4) {
        echo json_encode(['roadmap' => $cached], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    @set_time_limit(660);
    $skills = array_slice(array_values(array_filter(array_map('strval', (array)($selectedCareer['skills_to_build'] ?? [])))), 0, 12);
    $result = careerAiGenerateStructuredRoadmap($requestedCareer, $skills);
    if (!$result['ok']) {
        http_response_code(502);
        echo json_encode(['error' => $result['error'] ?? 'Could not create this roadmap. Please try again.'], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    $_SESSION['career_path_roadmaps'][$cacheKey] = $result['roadmap'];
    echo json_encode(['roadmap' => $result['roadmap']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$cacheKey = $requestedCareer !== '' ? hash('sha256', $requestedCareer) : '';
$cachedRoadmap = $cacheKey !== '' ? ($_SESSION['career_path_roadmaps'][$cacheKey] ?? null) : null;
if (!is_array($cachedRoadmap) || count($cachedRoadmap['stages'] ?? []) !== 4) $cachedRoadmap = null;
$careerSkills = $selectedCareer ? array_values(array_filter(array_map('strval', (array)($selectedCareer['skills_to_build'] ?? [])))) : [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $selectedCareer ? $escape($selectedCareer['name']) . ' Roadmap' : 'Career Roadmap' ?></title>
    <link rel="stylesheet" href="../assets/cute-theme.css?v=20261115-motion3">
    <style>
        :root{color-scheme:dark;--ink:#f5f2ff;--muted:#b7bdd4;--line:#ffffff20;--mint:#8df1dd;--violet:#bb9bff;--peach:#ffb6a3}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:22px clamp(14px,4vw,42px) 50px;background:radial-gradient(ellipse at 78% 6%,#4a367b55,transparent 32%),radial-gradient(ellipse at 10% 45%,#11665e2e,transparent 33%),linear-gradient(145deg,#080e20,#0b1225 52%,#11132b);color:var(--ink);font:16px/1.6 Inter,"Segoe UI",Arial,sans-serif}.universe{max-width:1180px;margin:auto}.report-top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin:0 0 24px}.home-link{display:inline-flex;align-items:center;gap:8px;padding:9px 15px;border:1px solid var(--line);border-radius:999px;color:var(--ink);text-decoration:none;background:#ffffff09;transition:transform .2s,border-color .2s}.home-link:hover{transform:translateY(-2px);border-color:var(--mint)}.top-note{margin:0;color:#abb5d3;font-size:.78rem;letter-spacing:.13em;text-transform:uppercase}
        .roadmap-panel{padding:clamp(18px,3vw,30px);border:1px solid var(--line);border-radius:24px;background:linear-gradient(145deg,#131d36ed,#0f172bfa);box-shadow:0 18px 52px #03071238}.roadmap-intro{display:flex;align-items:flex-start;gap:14px}.map-icon{display:grid;place-items:center;width:46px;height:46px;flex:none;border-radius:15px;background:#bb9bff18;color:var(--violet);font-size:1.25rem}.roadmap-intro h1{margin:0;font-size:clamp(1.65rem,4vw,2.25rem);line-height:1.2;letter-spacing:-.035em}.roadmap-intro p{margin:8px 0 0;color:var(--muted)}.career-name{color:var(--mint)}.skill-focus{display:flex;flex-wrap:wrap;gap:8px;margin:18px 0 0}.skill-focus span{padding:6px 10px;border:1px solid #bb9bff28;border-radius:10px;background:#bb9bff12;color:#e1d5ff;font-size:.8rem}
        .goal-card{margin-top:22px;padding:16px 19px;border:1px solid #8df1dd28;border-radius:15px;background:#8df1dd0a;color:#dce8f5}.route-diagram{display:block;width:100%;height:auto;margin:20px 0 5px;overflow:visible}.route-path{fill:none;stroke:#7ce7dc;stroke-width:5;stroke-linecap:round;stroke-dasharray:10 11;animation:path-flow 14s linear infinite}.route-node{fill:#131c34;stroke:#8df1dd;stroke-width:4}.route-number{fill:#f5f2ff;font:700 14px Inter,Arial,sans-serif;text-anchor:middle;dominant-baseline:central}.route-caption{fill:#aeb9d4;font:12px Inter,Arial,sans-serif;text-anchor:middle}.stage-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px;margin-top:18px}.stage-card{position:relative;padding:19px;border:1px solid #ffffff1a;border-radius:19px;background:linear-gradient(140deg,#18233e,#121a30);transition:transform .3s,border-color .3s}.stage-card:hover{transform:translateY(-4px);border-color:#bb9bff75}.stage-kicker{display:flex;align-items:center;gap:9px;margin:0 0 9px;color:var(--mint);font-size:.75rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase}.stage-dot{width:28px;height:28px;display:grid;place-items:center;border-radius:9px;background:#8df1dd18;color:var(--mint)}.stage-card h2{margin:0;font-size:1.12rem}.stage-focus{margin:7px 0 11px;color:#c1cae0;font-size:.91rem}.stage-card ul{margin:0;padding-left:19px;color:#e4e7f2}.stage-card li{padding-left:3px;margin:6px 0;font-size:.9rem}.milestone{margin-top:13px;padding-top:12px;border-top:1px solid #ffffff16;color:#e9d9ff;font-size:.86rem}.video-link{display:inline-flex;align-items:center;gap:9px;margin-top:14px;padding:8px 11px;border:1px solid #ffb6a34a;border-radius:12px;background:#ffb6a30b;color:#ffd1c2;text-decoration:none;font-size:.82rem;transition:background .2s,transform .2s}.video-link:hover{transform:translateY(-2px);background:#ffb6a31b}.play-icon{display:grid;place-items:center;width:24px;height:24px;border-radius:50%;background:#ffb6a322;color:#ffb6a3;font-size:.65rem}
        .loading-box{display:grid;place-items:center;min-height:220px;margin-top:20px;border:1px solid #ffffff16;border-radius:18px;background:#0c152a;color:#c8d4eb;text-align:center}.loading-spinner{width:38px;height:38px;margin:0 auto 14px;border:3px solid #334562;border-top-color:#71efe0;border-right-color:#a291ff;border-radius:50%;animation:spin .85s linear infinite}.error-box{margin-top:20px;padding:16px 18px;border:1px solid #ff9eaf70;border-radius:14px;background:#401e30;color:#ffd4df}.retry-button{margin-top:12px;padding:9px 14px;border:1px solid #69dfd1;border-radius:11px;background:#173b42;color:#b8fff2;font:700 .9rem Inter,"Segoe UI",Arial,sans-serif;cursor:pointer}.footer-note{margin:20px 0 0;color:#8792b1;font-size:.78rem;text-align:center}@keyframes path-flow{to{stroke-dashoffset:-168}}@keyframes spin{to{transform:rotate(360deg)}}
        @media(max-width:760px){.stage-grid{grid-template-columns:1fr}.top-note{font-size:.65rem}.report-top{align-items:flex-start}.route-diagram{margin-top:15px}}
        @media(prefers-reduced-motion:reduce){*,*:before,*:after{scroll-behavior:auto!important;animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}
    </style>
</head>
<body class="neon-app">
<main class="universe">
    <nav class="report-top"><a class="home-link" href="quiz_result.php?ready=1">← <span>Career results</span></a><p class="top-note">Career constellation · 12-week roadmap</p></nav>
    <?php if (!$selectedCareer): ?>
        <section class="roadmap-panel"><h1>Choose a career path first</h1><p>Open your career results and choose one of the suggested paths to build its roadmap.</p><a class="home-link" href="quiz_result.php?ready=1">Back to career results</a></section>
    <?php else: ?>
        <section class="roadmap-panel" id="roadmapPanel" data-career="<?= $escape($selectedCareer['name']) ?>">
            <header class="roadmap-intro"><span class="map-icon" aria-hidden="true">↗</span><div><h1>12-week roadmap</h1><p>Career path: <strong class="career-name"><?= $escape($selectedCareer['name']) ?></strong></p><p>Four practical stages shaped around this career and its skills.</p></div></header>
            <?php if ($careerSkills): ?><div class="skill-focus" aria-label="Skills this roadmap focuses on"><?php foreach ($careerSkills as $skill): ?><span><?= $escape($skill) ?></span><?php endforeach; ?></div><?php endif; ?>
            <div id="roadmapContent" aria-live="polite"><?php if ($cachedRoadmap): ?><div class="goal-card"><?= $escape($cachedRoadmap['goal']) ?></div><?php else: ?><div class="loading-box"><div><div class="loading-spinner" aria-hidden="true"></div><strong>Preparing a roadmap for <?= $escape($selectedCareer['name']) ?></strong><p>Building your four practical stages…</p></div></div><?php endif; ?></div>
            <p class="footer-note">Use this as a flexible starting point. Adjust the pace to fit your time and local learning options.</p>
        </section>
    <?php endif; ?>
</main>
<script>
const panel=document.getElementById('roadmapPanel');
const content=document.getElementById('roadmapContent');
const careerName=panel?.dataset.career||'';
const cachedRoadmap=<?=json_encode($cachedRoadmap, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?: 'null'?>;
const make=(tag,className,text)=>{const node=document.createElement(tag);if(className)node.className=className;if(text!==undefined)node.textContent=String(text);return node;};
function renderRoadmap(roadmap){
    content.replaceChildren();
    content.append(make('div','goal-card',roadmap.goal||'A practical plan you can adapt to your schedule.'));
    const labels=['Explore','Learn','Build','Review'];const x=[85,365,645,925];const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');svg.setAttribute('viewBox','0 0 1010 112');svg.setAttribute('class','route-diagram');svg.setAttribute('role','img');svg.setAttribute('aria-label','Four connected roadmap stages');
    const path=document.createElementNS('http://www.w3.org/2000/svg','path');path.setAttribute('d','M85 40 C190 40 215 70 365 70 S480 40 645 40 S760 70 925 70');path.setAttribute('class','route-path');svg.append(path);
    (roadmap.stages||[]).forEach((stage,index)=>{const cx=x[index]||85;const cy=index%2===0?40:70;const circle=document.createElementNS('http://www.w3.org/2000/svg','circle');circle.setAttribute('cx',cx);circle.setAttribute('cy',cy);circle.setAttribute('r','18');circle.setAttribute('class','route-node');svg.append(circle);const number=document.createElementNS('http://www.w3.org/2000/svg','text');number.setAttribute('x',cx);number.setAttribute('y',cy);number.setAttribute('class','route-number');number.textContent=String(index+1);svg.append(number);const caption=document.createElementNS('http://www.w3.org/2000/svg','text');caption.setAttribute('x',cx);caption.setAttribute('y','108');caption.setAttribute('class','route-caption');caption.textContent=labels[index]||'Stage '+(index+1);svg.append(caption)});
    content.append(svg);
    const grid=make('div','stage-grid');(roadmap.stages||[]).forEach((stage,index)=>{const card=make('article','stage-card');const kicker=make('p','stage-kicker');kicker.append(make('span','stage-dot',String(index+1)),document.createTextNode(' '+(stage.timeframe||'Stage '+(index+1))));card.append(kicker,make('h2','',stage.title||'Learning stage'),make('p','stage-focus',stage.focus||''));const list=make('ul');(Array.isArray(stage.actions)?stage.actions:[]).forEach(action=>list.append(make('li','',action)));card.append(list,make('div','milestone','Milestone: '+(stage.milestone||'Complete one practical task.')));if(stage.video_search){const link=make('a','video-link');link.href='https://www.youtube.com/results?search_query='+encodeURIComponent(String(stage.video_search).slice(0,180));link.target='_blank';link.rel='noopener noreferrer';link.append(make('span','play-icon','▶'),make('span','','Find video lessons'));card.append(link)}grid.append(card)});content.append(grid);
}
async function loadRoadmap(){if(!panel||!content||!careerName)return;if(cachedRoadmap){renderRoadmap(cachedRoadmap);return}try{const response=await fetch('career_roadmap.php?generate=1&career='+encodeURIComponent(careerName),{method:'POST',headers:{'Accept':'application/json'}});const data=await response.json();if(!response.ok||!data.roadmap)throw new Error(data.error||'Could not create this roadmap. Please try again.');renderRoadmap(data.roadmap)}catch(error){const box=make('div','error-box');box.append(make('p','',error.message||'Could not create this roadmap. Please try again.'));const retry=make('button','retry-button','Try again');retry.type='button';retry.addEventListener('click',()=>{content.replaceChildren(make('div','loading-box','Preparing your roadmap…'));loadRoadmap()});box.append(retry);content.replaceChildren(box)}}
if(panel)loadRoadmap();
</script>
<script src="../assets/page-navigation.js" defer></script>
</body>
</html>
