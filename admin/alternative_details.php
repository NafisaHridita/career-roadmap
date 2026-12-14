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

	const INPUT_ALTERNATIVE_DETAILS = [
		['Career Name', 'career', ['UI/UX Designer']],
		['Educational Qualification', 'education', CAREER_EDUCATION],
        ['Existing Skills', 'skill', ['Photoshop', 'Illustrator', 'Creativity', 'Designing']],
        ['Preferred Location', 'location', CAREER_LOCATION]
	];

	const ALTERNATIVE_DETAILS = '[
    [
    {
        "UI/UX Designer (Suitable Career)": [
            "Career Category: Design / Technology · Location: Bangladesh",
            "A UI/UX Designer creates user-friendly digital interfaces and improves the overall experience of websites, mobile applications, and software."
        ],
        "1. Job Responsibilities": [
            "Design website and mobile application interfaces.",
            "Create wireframes and interactive prototypes.",
            "Conduct user research.",
            "Improve user experience and usability.",
            "Collaborate with developers and product teams."
        ],
        "2. Required Educational Qualifications": [
            "Bachelor\'s degree in CSE, Graphic Design, Multimedia or related fields preferred.",
            "Relevant skills and practical portfolio are also important."
        ],
        "3. Required Technical and Soft Skills": {
                    "Technical Skills (Required)": [
                "Figma", "Wireframing and Prototyping", "UI Design Principles", "User Research", "Usability Testing"
            ],
            "Soft Skills (Required)": [
                "Creativity", "Communication", "Problem Solving", "Critical Thinking"
            ]
        },
        "4. Average Salary Range": [
            ["Experience Level", "Estimated Monthly Salary"],
            ["Entry-Level (0–2 years)", "৳20,000–৳35,000"],
            ["Mid-Level (3–5 years)", "৳40,000–৳70,000"],
            ["Senior-Level (5+ years)", "৳80,000–৳1,20,000+"]
        ],
        "5. Current Job Market Demand": [
            "High Demand (Sample)",
            "Opportunities in software companies and IT firms.",
            "Demand in web and mobile application development.",
            "Freelancing and remote work opportunities."
        ],
        "6. Future Career Scope": [
            "Senior UI/UX Designer", "Product Designer", "UX Researcher", "Design Team Lead", "Design Manager"
        ],
        "7. Related Career Opportunities": [
            "1. Graphic Designer", "2. Product Designer", "3. Web Designer", "4. UX Researcher", "5. Frontend Developer"
        ],
        "8. Skill Gap Information": [
            ["Existing Skills", "Status"],
            ["Photoshop", "Available"],
            ["Illustrator", "Available"],
            ["Creativity", "Available"],
            ["Figma", "Need to Learn"],
            ["Prototyping", "Need to Learn"],
            ["User Research", "Need to Learn"]
        ],
        "9. Recommended Learning Resources": [
            "Figma Official Tutorials",
            "Google UX Design Certificate – Coursera",
            "Interaction Design Foundation",
            "YouTube UI/UX Design Tutorials"
        ],
        "10. Career Suitability Analysis": [
            {"Overall Compatibility": "85%"},
            {"Education Match": "Good"},
            {"Existing Skills Match": "High"},
            {"Learning Requirements": "Moderate"},
            {"Career Growth Potential": "High"},
            {"Recommendation": "This career could be a suitable option based on the user\'s existing design skills. Learning Figma, prototyping, and user research would improve career readiness."}
        ]
    }
    ]
    ]';

	//try {
		$jsonarray = json_decode(ALTERNATIVE_DETAILS, true);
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
			<h1>Alternative Career Transition Details</h1>
			<p>To provide complete information about a selected alternative or related career so users can evaluate whether it is suitable for their interests, qualifications, existing skills, and career goals.</p>

			<div class="grid">
				<section>
					<h2>Find Related Careers</h2>
					<form method="post">
						<div class="three">
							<?php
								foreach (INPUT_ALTERNATIVE_DETAILS as [$caption, $var, $list]) {
									parse_input($caption, $var, $list, $form); 
								}
							?>
						</div>
						<button name="find_trend" value="1">Find Related Careers</button>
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
