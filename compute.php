<?php declare(strict_types=1);
// ================================== PARAMETERS ==================================
include '.config.php';
$development_mode = true;
$fiatcurrencies = array("USD", "EUR");
date_default_timezone_set("Europe/Paris"); // how to manage that ?


// ==================================
if ($development_mode) { 
	ini_set('display_errors', 1);
	ini_set('display_startup_errors', 1);
}else error_reporting(0);

// ================================== FUNCTIONS ==================================

// curl
function http_get_json(string $url):array {
	$ch = curl_init($url);
	curl_setopt_array($ch, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_USERAGENT      => "Mozilla/5.0",
		CURLOPT_TIMEOUT        => 12,
	]);
	$resp = curl_exec($ch);
	if ($resp === false) {
		throw new Exception("cURL error (1) : " . curl_error($ch));
	}
	curl_close($ch);//		var_dump($resp);die;
	$json = json_decode($resp, true);
	if ($json === null) {
		throw new Exception("Invalid JSON response (2) : " . substr($resp, 0, 200));
	}
	return $json;
}

// local Dash Core node request function
function dash_rpc(string $method, array $params = []):array|int {
	global $urlDC, $userDC, $passwordDC;
	$payload = json_encode([
		'method' => $method,
		'params' => $params,
		'id'     => 1
	]);
	$ch = curl_init($urlDC);
	curl_setopt_array($ch, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
		CURLOPT_USERPWD        => "$userDC:$passwordDC",
		CURLOPT_POSTFIELDS     => $payload,
		CURLOPT_HTTPHEADER     => ['Content-Type: application/json']
	]);
	$response = curl_exec($ch);//var_dump($response);die;
	if ($response === false) {
		throw new Exception('cURL error (2) : ' . curl_error($ch));
	}
	$data = json_decode($response, true);
	if (isset($data['error']) && $data['error'] !== null) {
		throw new Exception('RPC Error: ' . json_encode($data['error']));
	}
	return $data['result'];
}

// calculates simple interest + real annualized APY for a list of daily rates
function calculateInterestAndAPY(array $data, int $period_start, int $period_end, string $type, $amount):array {
	
	if ($period_end < $period_start)
		return ["error" => "The end date is earlier than the start date."];
	// Lambda to sort the data.
	usort($data, function($a, $b) { return $a[0] <=> $b[0]; });
	// Construct the validity intervals
	$intervals = [];
	$casetype = array("MN" => 1, "Evo" => 2);
	for ($i = 0; $i < count($data); $i++) {
		$ts_start = $data[$i][0];
		$rate = floatval($data[$i][$casetype[$type]]);

		if (!isset($data[$i+1]))
			$ts_end = $period_end;
		else
			$ts_end = $data[$i+1][0] - 1;
		$intervals[] = [
			"start" => $ts_start,
			"end"   => $ts_end,
			"rate"  => $rate
		];
	}
	// Interest calculation
	$total_interest = 0;
	foreach ($intervals as $iv) {
		$effective_start = max($iv["start"], $period_start);
		$effective_end   = min($iv["end"],   $period_end);
		if ($effective_end < $effective_start) {
			continue;
		}
		$days = ($effective_end - $effective_start + 1) / 86400;
		$total_interest += $amount * ($iv["rate"] / 100) * ($days / 365);
	}
	// Total duration of the period
	$total_days = ($period_end - $period_start + 1) / 86400;
	// APY annualized proportional
	$apy = ($total_interest / $amount) * (365 / $total_days) * 100;
	return [
		"interest" => $total_interest,
		"apy"      => $apy,
		"days"     => $total_days
	];
}


// ================================== JSON GENERATION ==================================

$now = time();
$caution = array("MN" => 1000, "Evo" => 4000);
$defaut = array("monnaies" => array("USD","EUR"));
foreach ($defaut as $cle => $valeur)
	$$cle = $valeur;

$JSON["generated"] = time();

// retrieving price data from CoinGecko API ==================================
// CoinGecko API limit : "5 to 15 calls par minute"
// https://support.coingecko.com/hc/en-us/articles/4538771776153-What-is-the-rate-limit-for-CoinGecko-API-public-plan

$minutesCoinGecko = 3;
if (file_exists(".cache/.lastCoinGecko.json")) {
	$lastCoinGecko = file_get_contents(".cache/.lastCoinGecko.json");
	if (json_validate($lastCoinGecko))
		$lastCoinGecko = json_decode($lastCoinGecko, TRUE);
	else
		die("JSON error : " . json_last_error_msg());
}
if (isset($lastCoinGecko) and isset($lastCoinGecko["USD"]["time"]) and ($now - $lastCoinGecko["USD"]["time"]) < ($minutesCoinGecko * 60)) { // No CoinGecko API call, retrieving local CoinGecko JSON file
	$JSON["CoinGeckoprice"] = $lastCoinGecko;	
} else { // CoinGecko API call
	$skipwritingCoinGecko = FALSE;
	foreach ($fiatcurrencies as $fiatcurrency) {
		try {
			// A SINGLE query to obtain both exchange rates for a given currency: the current rate and the rate from one year ago
			$url = "https://api.coingecko.com/api/v3/coins/dash/market_chart?vs_currency=" . strtolower($fiatcurrency) . "&days=365";
			$data = http_get_json($url);
			if (!isset($data["prices"]) || !is_array($data["prices"])) {
				throw new Exception("Unexpected format: no 'prices' field.");
			}
			$prices = $data["prices"];
			$JSON["CoinGeckoprice"][$fiatcurrency]["time"] = $now;
			$JSON["CoinGeckoprice"][$fiatcurrency]["365d"] = round($prices[0][1], 2);
			$JSON["CoinGeckoprice"][$fiatcurrency]["current"] = round($prices[count($prices) - 1][1], 2);
		} catch (Exception $e) { // error fetching CoinGecko API, retrieving local CoinGecko JSON file
			$JSON["CoinGeckoprice"] = $lastCoinGecko;
			$skipwritingCoinGecko = TRUE;
		}
	}
	// echo "<pre>"; print_r($JSON); echo "</pre>"; exit;
	// writing the CoinGecko JSON file
	if (!$skipwritingCoinGecko) {
		$JSONCoinGecko = json_encode($JSON["CoinGeckoprice"], JSON_PRETTY_PRINT);
		if ($JSONCoinGecko === false)
			die("JSON error : " . json_last_error_msg());
		elseif (file_put_contents("./.cache/.lastCoinGecko.json", $JSONCoinGecko) === false)
			die("Write to file failed.");
	}
}

// Calculation of the two ROIs (APYs) from the XKCD script ==================================
include(".compute-APY-XKCD.php");
$MNcount = dash_rpc("masternode count");
$nbblocs = (int) dash_rpc('getblockcount');
$JSON["APY"][$now] = getMnApy((int) $MNcount["detailed"]["evo"]["enabled"], (int) $MNcount["detailed"]["regular"]["enabled"], getMnReward($nbblocs));
// echo "<pre>"; print_r($JSON["APY"][$now]); echo "</pre>";

// saved in the history of both ROIs (APYs) ======
if (file_exists(".cache/.APYhistory.json") and is_numeric($JSON["APY"][$now]["MN"]) and is_numeric($JSON["APY"][$now]["Evo"])) {
	$handle = fopen(".cache/.APYhistory.json", "r+");
	if (!$handle) {
		echo "ERROR: history file access impossible";
	} else {
		$contenu = fread($handle, filesize(".cache/.APYhistory.json"));
		if (!$contenu) {
			echo "ERROR: history reading impossible";
		} else {
			$historiqueAPY = json_decode($contenu, TRUE);
			// echo "<pre>tata "; print_r($historiqueAPY); echo "</pre>";
			array_push($historiqueAPY, array($now, $JSON["APY"][$now]["MN"], $JSON["APY"][$now]["Evo"]));
			// echo "<pre>tutu "; print_r($historiqueAPY); echo "</pre>";
			fseek($handle, 0);
			if (!fwrite($handle, json_encode($historiqueAPY)))
				echo "ERROR: history recording impossible";
		}
		fclose($handle);
	}
}

// Earnings calculation + simulation over 365 days ==================================

foreach ($caution as $type => $amount) {
	// Calculation of annual income for a MN and an Evo (in one fiat currency)
	$JSON["rewards"]["yearly"][$type]["DASH"] = round(($JSON["APY"][$now][$type] / 100) * $caution[$type], 8);
	foreach ($fiatcurrencies as $fiatcurrency) {
		$JSON["rewards"]["yearly"][$type][$fiatcurrency] = round($JSON["rewards"]["yearly"][$type]["DASH"] * $JSON["CoinGeckoprice"][$fiatcurrency]["current"], 2);
	}
//var_dump($JSON);die;

	// simulations over the previous 365 days
	foreach ($fiatcurrencies as $fiatcurrency) {
		$historiqueAPY = json_decode(file_get_contents(".cache/.APYhistory.json"), true);
		$rewardspast365d = calculateInterestAndAPY($historiqueAPY, ($now - (365 * 24 * 60 * 60)), $now, $type, $caution[$type]);
		$JSON["simulationpast365d"]["collateralpricepast365d"][$type][$fiatcurrency] = round($amount * $JSON["CoinGeckoprice"][$fiatcurrency]["365d"], 2);
		$JSON["simulationpast365d"]["rewardspast365d"][$type]["APY365d"] = round($rewardspast365d["apy"], 1);
		$JSON["simulationpast365d"]["rewardspast365d"][$type]["DASH365d"] = round($rewardspast365d["interest"], 1);
		$JSON["simulationpast365d"]["rewardspast365d"][$type][$fiatcurrency] = round($rewardspast365d["interest"] * $JSON["CoinGeckoprice"][$fiatcurrency]["current"], 2);
	}	
}

// CROWDNODE earnings calculation ==================================

//$CrowdNodenb = array("MN" => 11, "Evo" => 27);

// Check current number of CrowdNode servers if log is older than 1 hour ago
$minutesCrowdNode = 60;
if (file_exists("./.cache/.lastCrowdNode.json")) {
	$lastCrowdNode = file_get_contents("./.cache/.lastCrowdNode.json");
	if (json_validate($lastCrowdNode))
		$lastCrowdNode = json_decode($lastCrowdNode, TRUE);
	else
		die("JSON error : " . json_last_error_msg());
}

if (isset($lastCrowdNode) and isset($lastCrowdNode["time"]) and ($now - $lastCrowdNode["time"]) < ($minutesCrowdNode * 60)) { // No CrowdNode API call, retrieving local CrowdNode JSON file
	$CrowdNodenb = array("MN" => $lastCrowdNode["MN"], "Evo" => $lastCrowdNode["Evo"]);

} else { // CrowdNode API call
	$skipwritingCrowdNode = FALSE;
	try {
		$urlCrowdNode = "https://app.crowdnode.io/odata/portalmasternodes";
		$dataCrowdNode = http_get_json($urlCrowdNode);
		if (!isset($dataCrowdNode["value"]) || !is_array($dataCrowdNode["value"])) {
			throw new Exception("Unexpected format: no 'value' field.");
		}
		$CrowdNodenb = array("MN" => 0, "Evo" => 0);
		foreach ($dataCrowdNode["value"] as $dataCN) {
			$result = dash_rpc("getaddressbalance", [ ["addresses" => [$dataCN["Collateral"]]] ]);
			$balance_dash  = $result["balance"] / 100000000;
			if ((int) $balance_dash == 1000)
				$CrowdNodenb["MN"]++;
			elseif ((int) $balance_dash == 4000)
				$CrowdNodenb["Evo"]++;
		}
	} catch (Exception $e) { // error fetching CrowdNode API, retrieving local CrowdNode JSON file
		$CrowdNodenb = array("MN" => $lastCrowdNode["MN"], "Evo" => $lastCrowdNode["Evo"]);
		$skipwritingCrowdNode = TRUE;
	}

	// writing the CrowdNode JSON log file
	if (!$skipwritingCrowdNode) {
		$JSONCrowdNode = json_encode(["time" => time()] + $CrowdNodenb, JSON_PRETTY_PRINT);
		if ($JSONCrowdNode === false)
			die("JSON error : " . json_last_error_msg());
		elseif (file_put_contents("./.cache/.lastCrowdNode.json", $JSONCrowdNode) === false)
			die("Write to CrowdNode log failed.");
	}
}

// CrowdNode fees
$CrowdNodefee = array("trusted" => 0.65, "trustless" => 0.8);

// Calculation of CrowdNode combined APY (XKCD's formula)
$JSON["CrowdNode"]["combinedAPY"] = round((($CrowdNodenb["Evo"] * $JSON["APY"][$now]["Evo"] * 4) + ($CrowdNodenb["MN"] * $JSON["APY"][$now]["MN"])) / (($CrowdNodenb["Evo"] * 4) + $CrowdNodenb["MN"]), 2);
/*
$JSON["CrowdNode"]["combinedAPYafterfees"] = array(
		"trusted" => round($JSON["CrowdNode"]["combinedAPY"] * $CrowdNodefee["trusted"], 2), 
		"trustless" => round($JSON["CrowdNode"]["combinedAPY"] * $CrowdNodefee["trustless"], 2)
);
*/
foreach ($CrowdNodefee as $trustmode => $feepercent)
	$JSON["CrowdNode"]["combinedAPYafterfees"][$trustmode] = round($JSON["CrowdNode"]["combinedAPY"] * $feepercent, 2);

// Amount of DASH deposit for simulations
$JSON["CrowdNode"]["simulation"]["DASHdeposit"] = 100;

// Simulation of CrowdNode earnings for the coming 365 days
foreach ($JSON["CrowdNode"]["combinedAPYafterfees"] as $trustmode => $trustmodeAPY) {
	$JSON["CrowdNode"]["simulation"]["yearly"][$trustmode]["DASH"] = round(($trustmodeAPY / 100) * $JSON["CrowdNode"]["simulation"]["DASHdeposit"], 1);
	foreach ($fiatcurrencies as $fiatcurrency)
		$JSON["CrowdNode"]["simulation"]["yearly"][$trustmode][$fiatcurrency] = round($JSON["CrowdNode"]["simulation"]["yearly"][$trustmode]["DASH"] *  $JSON["CoinGeckoprice"][$fiatcurrency]["current"], 2);
}

// Estimation of CrowdNode earnings for the past 365 days (?????)
$JSON["CrowdNode"]["simulation"]["past365d"] = "to be done";


// ================================== HTML DISPLAY OR PURE JSON ==================================
if (isset($_GET["HTML"])) {
	echo "<pre>"; print_r($JSON); echo "</pre>";
} else {
	header('Content-Type: application/json');
	echo json_encode($JSON);
}

?>
