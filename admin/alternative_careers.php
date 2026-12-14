<?php
	session_start();

	if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { header('Location: ../login.php'); exit(); }

	require_once '../config/db.php'; require_once '../includes/module_helpers.php'; require_once '../includes/admin_tools.php';
	require_once '../includes/common_data.php';

	// Adds the category and demand_level columns (and the activity log) when missing.
	ensureAdminToolTables($conn);

	// [ashasuborna] Form keeps input when a save fails (#13)
	// Keep what the admin typed when saving fails, so nothing has to be retyped.
	$form=$_POST;
	function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

	const INPUT_ALTERNATIVE_CAREER = [
		['Career Name', 'career', ['Web Developer']],
		['Education', 'education', CAREER_EDUCATION],
		['Skills', 'skills', ['Programming', 'HTML', 'CSS', 'Problem Solving']],
		['Interests', 'interests', CAREER_INTERESTS],
		['Preferred Industry', 'industry', CAREER_INDUSTRY]
	];

	const ALTERNATIVE_CAREER = '[[{
        "UI/UX Designer (92% Match)": [
            ["Designs user-friendly interfaces and improves user experience for websites and applications."],
            {"Required Skills": "UI Design, Figma, Creativity, User Research"},
            {"Education": "Bachelor\'s (CSE, Design or related field preferred)"},
            {"Average Salary": "BDT 25,000–60,000/month"},
            {"Demand": "High"},
            {"Future Scope": "Excellent"}
        ],
        "Frontend Developer (95% Match)": [
            ["Develops the visual and interactive parts of websites and web applications."],
            {"Required Skills": "HTML, CSS, JavaScript, React"},
            {"Education": "Bachelor\'s or equivalent skills"},
            {"Average Salary": "BDT 25,000–70,000/month"},
            {"Demand": "Very High"},
            {"Future Scope": "Excellent"}
        ],
        "Software Tester (QA Engineer) (85% Match)": [
            ["Tests software applications to identify bugs and ensure software quality."],
            {"Required Skills": "Testing, Problem Solving, Attention to Detail"},
            {"Education": "Bachelor\'s or equivalent skills"},
            {"Average Salary": "BDT 20,000–50,000/month"},
            {"Demand": "High"},
            {"Future Scope": "Good"}
        ],
        "Data Analyst (78% Match)": [
            ["Analyzes data to identify trends and support business decisions."],
            {"Required Skills": "Excel, SQL, Python, Analytical Thinking"},
            {"Education": "Bachelor\'s preferred"},
            {"Average Salary": "BDT 25,000–60,000/month"},
            {"Demand": "High"},
            {"Future Scope": "Excellent"}
        ]
    }]]';

	//try {
		$jsonarray = json_decode(ALTERNATIVE_CAREER, true);
	//	print_r($jsonarray);
	//} catch (JsonException $e) {
	//	echo "JSON Error: " . $e->getMessage();
	//}
?>

<!doctype html>
<html lang="en">
	<head>
		<meta charset="utf-8">
		<title>Career Management</title>
		<style>
			body{font:16px Arial;background:#f4f6fb;color:#172033;margin:0}.wrap{max-width:1050px;margin:32px auto;background:white;padding:26px;border-radius:12px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:24px}input,textarea{display:block;width:100%;box-sizing:border-box;padding:10px;margin:8px 0 14px}textarea{min-height:90px}button{padding:10px 16px}article{padding:12px;border-bottom:1px solid #ddd}.note{padding:10px;background:#eef6ff}
		</style>
		<style>
			.stats{display:flex;gap:12px;flex-wrap:wrap;margin:6px 0 16px}.stats span{padding:8px 14px;border:1px solid #36456a;border-radius:999px;background:#151f36;color:#cfe0ff}.stats strong{color:#7ff0e0}.note.ok{border-left:4px solid #48d6a8}.note.err{border-left:4px solid #ff7a99}.search{display:flex;gap:8px;align-items:center;margin:0 0 10px}.search input{margin:0;flex:1}.hint{color:#9fb0cc;font-size:14px}.pill{display:inline-block;margin:3px 4px 3px 0;padding:4px 10px;border-radius:999px;background:#18324a;color:#bff7ee;font-size:13px}.count{font-size:13px;font-weight:normal;color:#9fb0cc}.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}select{display:block;width:100%;padding:10px;margin:8px 0 14px}.filters{flex-wrap:wrap}.filters input[type=search]{flex:1 1 100%}.filters select{width:auto;flex:1;margin:0}.badges{margin:4px 0}.badge{display:inline-block;margin-right:6px;padding:3px 10px;border-radius:6px;font-size:12px;font-weight:bold}.badge.cat{background:#252a52;color:#c6c9ff}.badge.demand-high{background:#123a2c;color:#7ff0b8}.badge.demand-medium{background:#3a3214;color:#ffe08a}.badge.demand-low{background:#3a1a22;color:#ffa3b5}h1 .btn-link{font-size:14px;vertical-align:middle;margin-left:10px}
		</style>
		<?=adminToolsStyles()?>
		<link rel="stylesheet" href="../assets/cute-theme.css?v=20261115-motion3">
	</head>
	<body class="neon-app">
		<a class="admin-home-icon" href="dashboard.php" aria-label="Admin dashboard" title="Admin dashboard">
			<svg viewBox="0 0 24 24" aria-hidden="true">
				<path d="m3.5 10 8.5-7 8.5 7"/>
				<path d="M5.5 9v11h13V9M9 20v-6h6v6"/>
			</svg>
		</a>
		<a href="../logout.php" style="position:fixed;top:18px;right:22px;background:#5633a3;color:white;padding:10px 16px;border-radius:6px;text-decoration:none;z-index:10">Logout</a>
		<main class="wrap">
			<h1>Alternative Career Suggestions</h1>
			<p>To suggest alternative career options based on the user's skills, interests, education, and preferred career field.</p>

			<div class="grid">
				<section>
					<h2>Find Market Trends</h2>
					<form method="post">
						<div class="three">
							<?php
								foreach (INPUT_ALTERNATIVE_CAREER as [$caption, $var, $list]) {
									parse_input($caption, $var, $list, $form); 
								}
							?>
						</div>
						<button name="find_trend" value="1">Find Trend</button>
					</form>
				</section>
			
                <section>
					<?php
						if (isset($form['career']) && $form['career'] > -1 && $form['career'] < count($jsonarray))
							parse_output($jsonarray[$form['career']]);
						else echo ''; 
					?>
                </section>
            </div>

		</main>
		<script src="../assets/page-navigation.js" defer></script>
	</body>
</html>
