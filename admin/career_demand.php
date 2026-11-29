<?php

session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { header('Location: ../login.php'); exit(); }

require_once '../config/db.php'; require_once '../includes/module_helpers.php'; require_once '../includes/admin_tools.php';

//$error=''; $message='';

// Adds the category and demand_level columns (and the activity log) when missing.
ensureAdminToolTables($conn);


//function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

const CAREER_DEMAND = '[ 
	{
		"Career": "Data Scientist",
		"Industry": "Information Technology (IT)",
		"Current Job Market Demand": "High",
		"Career-wise Job Demand": "High compared to traditional data-related roles",
		"Job Vacancy Statistics": "Sample estimate – 120 vacancies",
		"Entry-level Opportunities": "Moderate",
		"Experienced-level Opportunities": "High",
		"Most Required Skills": "Python, SQL, Machine Learning, Statistics, Power BI",
		"Top Hiring Industries": "Software Companies, FinTech, E-commerce, Telecommunications",
        "Job Demand Status": "Growing",
        "Future Employment Opportunities": "Very Promising"
	},
  {
    "Job Demand Comparison": [
      {"TH": ["Related Career", "Demand Level"]},
      {"TD": ["Data Scientist", "High"]},
      {"TD": ["Machine Learning Engineer", "High"]},
		  {"TD": ["Business Intelligence Analyst", "High"]},
		  {"TD": ["Database Administrator", "Moderate"]}
    ]
  }
]';

	//try {
		$jsonarray = json_decode(CAREER_DEMAND, true);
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
		<?=adminToolsStyles()?><link rel="stylesheet" href="../assets/cute-theme.css?v=20261115-motion3">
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
		<?=adminToolsNav('careers.php')?>
		<h1> Trending Career <a class="btn-link" href="export.php?type=careers">⬇ Export CSV</a></h1>
		<p>
			To display currently popular and trending career opportunities.
		</p>

        <div class="grid">
			<section>
				<h2> </h2>
				<form method="post">
					<input type="hidden" name="career_id" value="<?= (int)($form['career_id']??0) ?>">
					<label> Career name <input name="career_name" maxlength="150" required value="<?=e($form['career_name']??'')?>"> </label>
					<label> Description <textarea name="description"><?=e($form['description']??'')?></textarea> </label>
					<label> Required skills (one per line) <textarea name="required_skills" required placeholder="Communication&#10;Problem solving"><?=e($form['required_skills']??'')?></textarea> </label>
					<div class="two">
						<label> Category <select name="category"> 
							<option value=""> Not set </option> 
							<?php foreach(CAREER_CATEGORIES as $cat):?> 
								<option<?=($form['category']??'')===$cat?' selected':''?>><?=e($cat)?></option>
							<?php endforeach;?>
						</select> </label>
						<label> Job demand <select name="demand_level">
							<option value=""> Not set </option>
							<?php foreach(CAREER_DEMAND_LEVELS as $lvl):?>
								<option<?=($form['demand_level']??'')===$lvl?' selected':''?>><?=e($lvl)?></option>
							<?php endforeach;?>
						</select></label>
					</div>
					<button name="save_career" value="1"> Save career </button>
					
				</form>
			</section>
			<section>
				<h2> Careers </h2>
				<form method="get" class="search filters">
				</form>
			</section>
			
			<section>
					<?php
						if (isset($form['career']) && $form['career'] > -1 && $form['career'] < count($jsonarray)) 
							foreach($jsonarray[$form['career']] as $key => $value) echo "<label><b>$key:</b></label> <input readonly value='$value' /> <br>";
						else echo ''; 
					?>
			</section>
			--
			</div>
		</main>
		<script src="../assets/page-navigation.js" defer></script>
	</body>
</html>