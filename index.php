<?php declare(strict_types=1);
// ================================== PARAMETERS ==================================
$development_mode = true;
$computeURL = "http://localhost".dirname($_SERVER['PHP_SELF'])."/compute.php"; // compute.php delivers JSON stuff
$fiatsymbol = array("USD" => "$", "EUR" => "€");
//$fiatdefault = "USD";
// $lang = array("en" => "English", "fr" => "français", "es" => "español");
// $langdefault = "en";
date_default_timezone_set("Europe/Paris");
// ==================================

if ($development_mode) { 
	ini_set('display_errors', 1);
	ini_set('display_startup_errors', 1);
	$renewCSS = "?" . substr(bin2hex(random_bytes(6)), 0, 12);
} else {
	$renewCSS = "";
	error_reporting(0);
}
// functions ===============
function pretty(float $number, int $decimals):string {
	$number = number_format($number, $decimals, ".", "&nbsp;");
	if (strpos($number, '.') === false)
		return $number;
	list($int, $dec) = explode('.', $number, 2);
	return $int . ".<span class=\"decimals\">" . $dec . "</span>";
}

function is_private_ip(string $ip): bool {
	return !filter_var(
		$ip,
		FILTER_VALIDATE_IP,
		FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
	);
}

function disguise_curl(string $url):mixed {
	$curl = curl_init();

	// Setup headers - I used the same headers from Firefox version 2.0.0.6
	// below was split up because php.net said the line was too long. :/
	$header[0] = "Accept: text/xml,application/xml,application/xhtml+xml,";
	$header[0] .= "text/html;q=0.9,text/plain;q=0.8,image/png,*/*;q=0.5";
	$header[] = "Cache-Control: max-age=0";
	$header[] = "Connection: keep-alive";
	$header[] = "Keep-Alive: 300";
	$header[] = "Accept-Charset: ISO-8859-1,utf-8;q=0.7,*;q=0.7";
	$header[] = "Accept-Language: en-us,en;q=0.5";
	$header[] = "Pragma: "; // browsers keep this blank.

	curl_setopt($curl, CURLOPT_URL, $url);
	curl_setopt($curl, CURLOPT_USERAGENT, 'Googlebot/2.1 (+http://www.google.com/bot.html)');
	curl_setopt($curl, CURLOPT_HTTPHEADER, $header);
	curl_setopt($curl, CURLOPT_REFERER, 'http://www.google.com');
	curl_setopt($curl, CURLOPT_ENCODING, 'gzip,deflate');
	curl_setopt($curl, CURLOPT_AUTOREFERER, true);
	curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
	curl_setopt($curl, CURLOPT_TIMEOUT, 10);

	$html = curl_exec($curl); // execute the curl command
	curl_close($curl); // close the connection

	return $html; // and finally, return $html
}

// Determine IP in case accessing from behind Cloudflare.
if(!empty($_SERVER['HTTP_CLIENT_IP'])){
    $ip = $_SERVER['HTTP_CLIENT_IP'];
}elseif(!empty($_SERVER['HTTP_X_FORWARDED_FOR'])){
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
}else{
    $ip = $_SERVER['REMOTE_ADDR'];
}


// selected fiat currency ===============
$fiat = "USD";
if (isset($_GET["fiat"]) and in_array($_GET["fiat"], array_keys($fiatsymbol)))
	$fiat = $_GET["fiat"];
elseif (!is_private_ip($ip)) { // detection of an European country (hence EUR) if public IP is known
	$Europe = array("AL","AD","AM","AT","AZ","BY","BE","BA","BG","CH","CY","CZ","DE","DK","EE","ES","FR","FI","FO","GB","GE","GI","GR","HR","HU","IE","IS","IT","KZ","LI","LT","LU","LV","MC","MD","ME","MK","MT","NL","NO","PL","PT","RO","RS","RU","SE","SI","SK","SM","TR","UA","VA");
	$IPAPI = disguise_curl("https://ipapi.co/" . $ip . "/country/");
	if ($IPAPI and in_array(strtoupper(trim($IPAPI)), $Europe))
		$fiat = "EUR";
}
// fetch calculated values by compute.php ===============
$ch = curl_init($computeURL);
curl_setopt_array($ch, [
	CURLOPT_RETURNTRANSFER => true,
	CURLOPT_TIMEOUT => 5,
]);
$curl_res = curl_exec($ch);
if ($curl_res === false)
	die("cURL error (3) : " . curl_error($ch));
curl_close($ch);
$data = json_decode($curl_res, true);
if (!is_array($data))
	die("Invalid JSON response (1)");
//echo "<pre>"; print_r($data); echo "</pre>";die;

// What's this loop doing?
foreach ($data["APY"] as $timestamp => $APY) { // current APYs
	continue;
}
//echo "<pre>"; print_r($data); echo "</pre>";die;


// check if CoinGecko sent the price
if ((int) $data["CoinGeckoprice"][$fiat]["current"] <= 0)
	$pricealert = "<div class=\"pricealert\">Oops&nbsp;! Dash price was not sent by CoinGecko.<br>Please retry later to get the right numbers on this page.</div>";
else
	$pricealert = "";


// show current collaterals in green if their current fiat value is higher than one year ago
$collateralvalue["MN"][$fiat]["365d"] = $data["simulationpast365d"]["collateralpricepast365d"]["MN"][$fiat];
$collateralvalue["MN"][$fiat]["current"] = round(1000 * $data["CoinGeckoprice"][$fiat]["current"], 0);
$collateralvalue["Evo"][$fiat]["365d"] = $data["simulationpast365d"]["collateralpricepast365d"]["Evo"][$fiat];
$collateralvalue["Evo"][$fiat]["current"] = round(4000 * $data["CoinGeckoprice"][$fiat]["current"], 0);
foreach ($collateralvalue as $type => $stuff) {
	if ($stuff[$fiat]["current"] >= $stuff[$fiat]["365d"])
		$collateralcolour[$type] = "green";
	else
		$collateralcolour[$type] = "";
}

?>
<!DOCTYPE html>
<html lang="en">
	<head>
		<title>Dash yield - masternodes &amp; Evonodes earnings</title>
		<meta charset="utf-8">
		<meta name="viewport" content="width=device-width,initial-scale=1">
		<meta name="description" content="Dash yield, masternodes and Evonodes earnings calculator.">
		<meta property="og:title" content="Dash yield - masternodes and Evonodes earnings">
		<meta property="og:url" content="https://<?php echo $_SERVER["HTTP_HOST"] . $_SERVER["REQUEST_URI"]; ?>">
		<meta property="og:image" content="images/favicons/favicon-192.png">
		<meta property="og:type" content="website">
		<meta property="og:description" content="Dash yield, masternodes and Evonodes earnings calculator.">
		<meta property="og:locale" content="en_US">
		<link rel="icon" href="images/favicons/favicon-32.png" sizes="32x32">
		<link rel="icon" href="images/favicons/favicon-128.png" sizes="128x128">
		<link rel="icon" href="images/favicons/favicon-192.png" sizes="192x192">
		<!-- Android -->
		<link rel="shortcut icon" sizes="192x192" href="images/favicons/favicon-192.png">
		<!-- iOS -->
		<link rel="apple-touch-icon" href="images/favicons/favicon-128.png" sizes="128x128">
		<link rel="apple-touch-icon" href="images/favicons/favicon-192.png" sizes="192x192">
		<link rel="stylesheet" href="style.css<?php echo $renewCSS; ?>" type="text/css">
		<script src="JS/localdate.js"></script>
		<script src="JS/tippy/popper2.11.8.js"></script>
		<script src="JS/tippy/tippy6.3.7.js"></script>
	</head>
<body onLoad="showLocalDate('.localdate');">

<table><tr>
<td class="title">

<!-- TITLE box ================================= -->
<div class="box title">
	<a class="refresh" href="./">
		<div class="banner">DRAFT</div>
		<img src="images/dash_digitalcash.png" alt="Dash" class="logo">
		<span class="subbrand">yield</span>
	</a>
	<br><span class="blue">masternode &amp; Evonode <b>earnings</b></span>
	<p class="small">
		<b>Dash</b> is a <?php echo floor((time() - strtotime("2014-01-18 00:00:00")) / (365 * 24 * 60 * 60)); ?>-year-old proven cryptocurrency.
		<br>Since 2015, <b>masternodes &amp; Evonodes</b> are servers anyone can run to <b>secure Dash network</b> and <b>earn rewards</b>.
		<br>Learn more about <a href="https://www.dash.org/" target="_blank"><b>Dash</b></a> and <a href="https://docs.dash.org/en/stable/docs/user/masternodes/" target="_blank"><b>masternodes &amp; Evonodes</b></a>.
	</p>
	<p class="smaller">
		<br>Page <a href="./">refresh</a>ed on <b><span class="localdate"><?php echo date("d M. Y, H:i"); ?></span></b>.
		<br>All numbers on this page are approximate.
		<br>Hover over any ℹ️ to learn more.
	</p>
</div>



	<!-- SETTINGS box ================================= -->
	<div class="box boxborder boxsmall">
		<div class="subtitle subsubtitle">⚙️ Settings</div>
		<a href="./?fiat=USD">US dollar</a> | <a href="./?fiat=EUR">euro</a>
		<!-- <br>
		<a href="./?lang=en">English</a> — <a href="./?lang=fr">French</a> -->
	</div>

	<!-- LINKS box ================================= -->
	<div class="box boxborder boxsmall">
		<div class="subtitle subsubtitle">🤝 More info&nbsp;? Need help&nbsp;?</div>
		<p class="small">
			<b><a href="https://www.dash.org/" target="_blank">Dash.org</a></b> | <a href="https://docs.dash.org/en/stable/docs/user/masternodes/" target="_blank">masternodes &amp; Evonodes</a> | <b><a href="https://discordapp.com/invite/PXbUxJB" target="_blank">Dash Discord</a></b> | <a href="https://twitter.com/Dashpay" target="_blank">Dash X</a> | <a href="https://www.dash.org/forum/" target="_blank">Dash forum</a> | <a href="https://reddit.com/r/dashpay/" target="_blank">Dash Reddit</a> | <a href="https://crowdnode.io/" target="_blank">CrowdNode</a>
		</p>
	</div>

</td>
<td class="stuff">

<!-- MARKET PRICE box ================================= -->
<div class="box boxborder">
	<div class="subtitle">Market <span class="boldsub">price</span>
		<div class="bubble" data-tippy-content="Price provided by CoinGecko,<br><?php echo date("jS F Y, H:i", $data["CoinGeckoprice"][$fiat]["time"]); ?>.">
			today
			<span class="info">ℹ️</span>
		</div>
	</div>
	<span class="subblock">
		<span class="blue bigger"><b><?php echo pretty(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2) . "</b></span> " . $fiatsymbol[$fiat]; ?> / <img alt="Đ" src="images/black-d-250.png" class="D">
	</span><?php echo $pricealert; ?>
</div>

<!-- YEARLY EARNINGS box ================================= -->
<div class="box boxborder boxyearnings">
	<div class="subtitle">🗓️&nbsp;&nbsp;Dash Masternode &amp; Evonode <span class="boldsub">yearly earnings</span>
		<div class="bubble" data-tippy-content="Percentages computed by XKCD’s functions that are based on current Dash parameters.">
			today
			<span class="info">ℹ️</span>
		</div>
	</div>
	<div class="subblock">
		<b>1 Masternode</b>
		<div class="bubble" data-tippy-content="Running a masternode requires a Đ&nbsp;1000 collateral. The server running the masternode also involves some costs, usually minor.">
				<img alt="Đ" src="images/black-d-250.png" class="D"> 1000
				<span class="info">ℹ️</span>
		</div>
	</div>
	<div class="subblock">
		<span class="arrow">→</span> 
		<span class="green"><span class="about">≈</span>&nbsp;<?php echo pretty($APY["MN"], 2); ?> %</span>
		<span class="arrow">→</span> 
		<span class="about">≈</span>&nbsp;<img alt="Đ" src="images/black-d-250.png" class="D"> 

		<?php echo pretty($data["rewards"]["yearly"]["MN"]["DASH"], 1) ; ?>
		<div class="bubble" data-tippy-content="The % of yearly earnings may vary throughout one year, depending in particular on variations of the total number of active masternodes.<br>Whatever this % becomes, you <b>WILL</b> earn Dash as long as your masternode is running properly.">	if % is stable <span class="info">ℹ️</span>
		</div>
	</div>
	<br>
	<div class="subblock">
		<span class="arrow">↪︎</span> 
		worth <span class="about">≈</span>&nbsp;<?php echo $fiatsymbol[$fiat] . " " . pretty(round($data["rewards"]["yearly"]["MN"][$fiat], 0), 0) ; ?>
		<div class="bubble" data-tippy-content="This is a <?php echo $fiatsymbol[$fiat]; ?> earnings simulation assuming today’s Dash market price (≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2); ?>) remains stable for one year.<br>Whatever the price becomes, you <b>WILL</b> earn something as long as your masternode is running properly.">
				if price is stable
				<span class="info">ℹ️</span>
		</div>
	</div>
	<hr>
	<div class="subblock">
		<b>1 Evonode</b>
		<div class="bubble" data-tippy-content="Running an Evonode requires a Đ&nbsp;4000 collateral. The server running the Evonode also involves some costs, usually minor.">
				<img alt="Đ" src="images/black-d-250.png" class="D"> 4000
				<span class="info">ℹ️</span>
		</div>
	</div>
	<div class="subblock">
		<span class="arrow">→</span> 
		<span class="green"><span class="about">≈</span> <b><?php echo pretty($APY["Evo"], 2); ?> %</b></span> 
		<span class="arrow">→</span> 
		<span class="about">≈</span> <img alt="Đ" src="images/black-d-250.png" class="D"> 
		<?php echo pretty($data["rewards"]["yearly"]["Evo"]["DASH"], 1) ; ?> 
		<div class="bubble" data-tippy-content="Yearly earnings % may vary during one year.<br>Whatever the % becomes, you <b>WILL</b> earn Dash as long as your masternode runs correctly.">
				if % is stable
				<span class="info">ℹ️</span>
		</div>
	</div>
	<br>
	<div class="subblock">
		<span class="arrow">↪︎</span> 
		worth <span class="about">≈</span> <?php echo $fiatsymbol[$fiat] . " " . pretty(round($data["rewards"]["yearly"]["Evo"][$fiat], 0), 0) ; ?>
		<div class="bubble" data-tippy-content="This is a <?php echo $fiatsymbol[$fiat]; ?> earnings simulation if today’s Dash market price (≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2); ?>) is stable during one year.<br>Whatever the price becomes, you <b>WILL</b> earn something as long as your Evonode runs correctly.">
				if price is stable
				<span class="info">ℹ️</span>
		</div>
	</div>
</div>


<!-- ONE-YEAR-AGO SIMULATION box ================================= -->
<div class="box boxborder">
	<div class="subtitle">🧮&nbsp;&nbsp;“What would my <span class="boldsub">earnings</span> be <span class="boldsub">today</span><br>if I had started a Masternode or Evonode <span class="boldsub">one year ago</span>&nbsp;?”
		<div class="bubble" data-tippy-content="A way to estimate your Dash masternode & Evonode returns.">
			<span class="info">ℹ️</span>
		</div>
	</div>
	<span class="subblock">
		<b>1 Masternode</b>
	</span>
	<div class="subblock">
		<span class="arrow">→</span> 
		I bought a <img alt="Đ" src="images/black-d-250.png" class="D"> 1000 collateral
		<span class="arrow">→</span> 
		<?php echo "<span class=\"about\">≈</span>&nbsp;" . $fiatsymbol[$fiat] . " " . pretty($collateralvalue["MN"][$fiat]["365d"], 0); ?>
		<div class="bubble" data-tippy-content="This was the approximate <?php echo $fiatsymbol[$fiat]; ?> price of a Đ&nbsp;1000 masternode collateral one year ago (Dash price was ≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["365d"], 2), 2) . " on ≈&nbsp;" . date("jS F Y", $data["CoinGeckoprice"][$fiat]["time"] - (365 * 24 * 60 * 60)); ?>).">
				1 year ago
				<span class="info">ℹ️</span>
		</div>
	</div>

	<br>
	<div class="subblock indentright">
		<span class="arrow">↪︎</span>
		then earned <span class="about">≈</span>&nbsp;<span class="green"><img alt="Đ" src="images/black-d-250.png" class="D"> <?php echo pretty($data["simulationpast365d"]["rewardspast365d"]["MN"]["DASH365d"], 1); ?></span>
		<div class="bubble" data-tippy-content="If your masternode properly worked, it automatically received this approximate amount of Dash rewards for one year.<br>(The average masternode APY for the last 365 days was ≈&nbsp;<?php echo $data["simulationpast365d"]["rewardspast365d"]["MN"]["APY365d"]; ?>%.)">
				during the last 365 days
				<span class="info">ℹ️</span>
		</div>
	</div>
	<div class="subblock">
		<span class="arrow">→</span>
		worth <span class="about">≈</span>&nbsp;<span class="green"><?php echo $fiatsymbol[$fiat] . "&nbsp;" . pretty(round($data["simulationpast365d"]["rewardspast365d"]["MN"][$fiat], 0), 0); ?></span>
		<div class="bubble" data-tippy-content="If you had started your masternode one year ago, its earnings over one year would be approximately worth this <?php echo $fiatsymbol[$fiat]; ?> amount at today's Dash market price (≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2); ?>).">
				today
				<span class="info">ℹ️</span>
		</div>
	</div>
	<br>
	<div class="subblock indentright">
		<span class="arrow">↪︎</span>
		<i>whereas my <img alt="Đ" src="images/black-d-250.png" class="D"> 1000 collateral is worth <span class="about">≈</span>&nbsp;<?php echo "<span class=\"" . $collateralcolour["MN"] . "\">" . $fiatsymbol[$fiat] . "&nbsp;" . pretty($collateralvalue["MN"][$fiat]["current"], 0); ?></span></i>
		<div class="bubble" data-tippy-content="Your Đ&nbsp;1000 collateral,  bought one year ago, would be approximately worth this <?php echo $fiatsymbol[$fiat]; ?> amount at today's Dash market price (≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2); ?>).">
				today
				<span class="info">ℹ️</span>
		</div>
	</div>
	<hr>	
	<span class="subblock">
		<b>1 Evonode</b>
	</span>
	<div class="subblock">
		<span class="arrow">→</span> 
		I bought a <img alt="Đ" src="images/black-d-250.png" class="D"> 4000 collateral 
		<span class="arrow">→</span> 
		<?php echo "<span class=\"about\">≈</span>&nbsp;" . $fiatsymbol[$fiat] . " " . pretty($collateralvalue["Evo"][$fiat]["365d"], 0); ?>
		<div class="bubble" data-tippy-content="This was the approximate <?php echo $fiatsymbol[$fiat]; ?> price of a Đ&nbsp;4000 Evonode collateral one year ago (Dash price was ≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["365d"], 2), 2) . " on ≈&nbsp;" . date("jS F Y", $data["CoinGeckoprice"][$fiat]["time"] - (365 * 24 * 60 * 60)); ?>).">
				1 year ago
				<span class="info">ℹ️</span>
		</div>
	</div>
	<br>
	<div class="subblock indentright">
		<span class="arrow">↪︎</span>
		then earned <span class="about">≈</span>&nbsp;<span class="green"><img alt="Đ" src="images/black-d-250.png" class="D"> <?php echo pretty($data["simulationpast365d"]["rewardspast365d"]["Evo"]["DASH365d"], 1); ?></span>
		<div class="bubble" data-tippy-content="If your Evonode properly worked, it automatically received this approximate amount of Dash rewards for one year.<br>(The average Evonode APY for the last 365 days was ≈&nbsp;<?php echo $data["simulationpast365d"]["rewardspast365d"]["Evo"]["APY365d"]; ?>%.)">
				during the last 365 days
				<span class="info">ℹ️</span>
		</div>
	</div>
	<div class="subblock">
		<span class="arrow">→</span> 
		worth <span class="about">≈</span>&nbsp;<span class="green"><?php echo $fiatsymbol[$fiat] . "&nbsp;" . pretty(round($data["simulationpast365d"]["rewardspast365d"]["Evo"][$fiat], 0), 0); ?></span>
		<div class="bubble" data-tippy-content="If you had started your Evonode one year ago, its earnings over one year would be approximately worth this <?php echo $fiatsymbol[$fiat]; ?> amount at today's Dash market price (≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2); ?>).">
				today
				<span class="info">ℹ️</span>
		</div>
	</div>
	<br>
	<div class="subblock indentright">
		<span class="arrow">↪︎</span>
		<i>whereas my <img alt="Đ" src="images/black-d-250.png" class="D"> 4000 collateral is worth <span class="about">≈</span>&nbsp;<?php echo "<span class=\"" . $collateralcolour["Evo"] . "\">" . $fiatsymbol[$fiat] . "&nbsp;" . pretty($collateralvalue["Evo"][$fiat]["current"], 0); ?></span></i>
		<div class="bubble" data-tippy-content="Your Đ&nbsp;4000 collateral,  bought one year ago, would be approximately worth this <?php echo $fiatsymbol[$fiat]; ?> amount at today's Dash market price (≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2); ?>).">
				today
				<span class="info">ℹ️</span>
		</div>
	</div>
</div>

<!-- CROWDNODE box ================================= -->
<div class="box boxborder">
	<div class="subtitle">👫👫👫&nbsp;&nbsp;CrowdNode <span class="boldsub">yearly earnings</span>
		<div class="bubble" data-tippy-content="CrowdNode is a third party online service providing Dash staking through shared accounts.<br>CrowdNode is useful if you do not own a full Dash collateral (masternode or Evonode), and/or if you do not wish to manage your masternode or Evonode yourself.">
			<span class="info">ℹ️</span>
		</div>
		<a class="box" href="https://crowdnode.io/" target="_blank">CrowdNode ↗️</a>
	</div>
	<div class="subblock">
		<b>trusted deposit</b>
		<div class="bubble" data-tippy-content="You can entrust your Dash deposit to CrowdNode (“custodial funds”), they will manage it for you.">
				<span class="info">ℹ️</span>
		</div>
		<span class="arrow">→</span> 
		<span class="green"><span class="about">≈</span>&nbsp;<?php echo pretty($data["CrowdNode"]["combinedAPYafterfees"]["trusted"], 2); ?> %</span> 
		<div class="bubble" data-tippy-content="The % of CrowdNode yearly earnings (trusted deposits) may vary throughout one year, depending on several factors (notably CrowdNode fees and total number of masternodes/Evonodes).">
				<span class="info">after fees ℹ️</span>
		</div>
	</div>
	<br>
	<div class="subblock indentright">
		<span class="arrow">↪︎</span>
		<img alt="Đ" src="images/black-d-250.png" class="D"> <?php echo $data["CrowdNode"]["simulation"]["DASHdeposit"]; ?> deposit 
		<div class="bubble" data-tippy-content="This is an example of a deposit. CrowdNode accepts trusted deposits starting from Đ&nbsp;0.5.">
				example
				<span class="info">ℹ️</span>
		</div>
		<span class="arrow">→</span>
		<span class="about">≈</span>&nbsp;<img alt="Đ" src="images/black-d-250.png" class="D"> 
		<?php echo pretty($data["CrowdNode"]["simulation"]["yearly"]["trusted"]["DASH"], 1) ; ?>
		<div class="bubble" data-tippy-content="The % of CrowdNode yearly earnings (trusted deposits) may vary throughout one year, depending on several factors (notably CrowdNode fees and total number of masternodes/Evonodes).">
				if % is stable
				<span class="info">ℹ️</span>
		</div>
		<span class="arrow">→</span>
		worth <span class="about">≈</span>&nbsp;<?php echo $fiatsymbol[$fiat] . " " . pretty(round($data["CrowdNode"]["simulation"]["yearly"]["trusted"][$fiat], 0), 0) ; ?>
		<div class="bubble" data-tippy-content="This is a CrowdNode <?php echo $fiatsymbol[$fiat]; ?> earnings simulation (trusted deposits) assuming today’s CrowdNode yearly % and Dash market price (≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2); ?>) remains stable for one year.<br>Whatever the % and price become, you <b>WILL</b> earn something using CrowdNode.">
				if price is stable
				<span class="info">ℹ️</span>
		</div>
	</div>
	<hr>
	<div class="subblock">
		<b>trustless deposit</b>
		<div class="bubble" data-tippy-content="You can use CrowdNode services without entrusting them with your deposit (“non-custodial shares”), over which you will retain full control.">
				<span class="info">ℹ️</span>
		</div>
		<span class="arrow">→</span> 
		<span class="green"><span class="about">≈</span>&nbsp;<?php echo pretty($data["CrowdNode"]["combinedAPYafterfees"]["trustless"], 2); ?> %</span> 
		<div class="bubble" data-tippy-content="The % of CrowdNode yearly earnings (trustless deposits) may vary throughout one year, depending on several factors (notably CrowdNode fees and total number of masternodes/Evonodes).">
				<span class="info">after fees ℹ️</span>
		</div>
	</div>
	<br>
	<div class="subblock indentright">
		<span class="arrow">↪︎</span>
		<img alt="Đ" src="images/black-d-250.png" class="D"> <?php echo $data["CrowdNode"]["simulation"]["DASHdeposit"]; ?> deposit 
		<div class="bubble" data-tippy-content="This is an example of a deposit. CrowdNode accepts trustless deposits starting from Đ&nbsp;100.">
				example
				<span class="info">ℹ️</span>
		</div>
		<span class="arrow">→</span>
		<span class="about">≈</span>&nbsp;<img alt="Đ" src="images/black-d-250.png" class="D"> 
		<?php echo pretty($data["CrowdNode"]["simulation"]["yearly"]["trustless"]["DASH"], 1) ; ?>
		<div class="bubble" data-tippy-content="The % of CrowdNode yearly earnings (trustless deposits) may vary throughout one year, depending on several factors (notably CrowdNode fees and total number of masternodes/Evonodes).">
				if % is stable
				<span class="info">ℹ️</span>
		</div>
		<span class="arrow">→</span>
		worth <span class="about">≈</span>&nbsp;<?php echo $fiatsymbol[$fiat] . " " . pretty(round($data["CrowdNode"]["simulation"]["yearly"]["trustless"][$fiat], 0), 0) ; ?>
		<div class="bubble" data-tippy-content="This is a CrowdNode <?php echo $fiatsymbol[$fiat]; ?> earnings simulation (trustless deposits) assuming today’s CrowdNode yearly % and Dash market price (≈&nbsp;<?php echo $fiatsymbol[$fiat] . "&nbsp;" . number_format(round($data["CoinGeckoprice"][$fiat]["current"], 2), 2); ?>) remains stable for one year.<br>Whatever the % and price become, you <b>WILL</b> earn something using CrowdNode.">
				if price is stable
				<span class="info">ℹ️</span>
		</div>
	</div>
</div>


<!-- LINKS box ================================= -->
<!--
<footer class="box boxborder boxsmall">
	<div class="subtitle subsubtitle">🤝 More info&nbsp;? Need help&nbsp;?</div>
	<p class="small">
		<b><a href="https://www.dash.org/" target="_blank">Dash.org</a></b> | <a href="https://docs.dash.org/en/stable/docs/user/masternodes/" target="_blank">masternode &amp; Evonodes</a> | <b><a href="https://discordapp.com/invite/PXbUxJB" target="_blank">Dash Discord</a></b> | <a href="https://www.dash.org/forum/" target="_blank">Dash forum</a> | <a href="https://reddit.com/r/dashpay/" target="_blank">Dash Reddit</a> | <a href="https://twitter.com/Dashpay" target="_blank">Dash X</a>
	</p>
</footer>
-->
</td>
</tr></table>
<script>
	tippy('[data-tippy-content]', { maxWidth: 300, zIndex: 30000, placement: 'top', allowHTML: true });
</script>

</body></html>
