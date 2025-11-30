# dash-yield

Dash masternode & Evonode earnings calculator.

Run locally:
1. Serve from project root: `php -S localhost:8000 -t dash-yield`
2. Open http://localhost:8000/dash-yield/

(This repo contains PHP frontend files; see compute.php for backend JSON.)

Requires .config (not included) to define vars for:

    $urlDC
	$userDC
	$passwordDC