<?php
declare(strict_types=1);

// Loopback test fixture, not an application endpoint.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use MonkeysLegion\Live\LiveServiceProvider;

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/assets/monkeysjs.min.js') {
    header('Content-Type: application/javascript');
    readfile(getenv('MONKEYSJS_BROWSER_BUNDLE'));
    return;
}
if ($path === '/_live' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode((string) file_get_contents('php://input'), true, flags: JSON_THROW_ON_ERROR);
    if (($body['calls'] ?? null) !== [['method' => 'save', 'args' => [2, 'draft']]]) {
        http_response_code(422);
        return;
    }
    header('Content-Type: application/json');
    echo json_encode(['type' => 'full', 'html' => '<section><output id="live-result">Saved draft 2</output></section>']);
    return;
}

$nonce = bin2hex(random_bytes(32));
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce' 'strict-dynamic'; style-src 'self' 'nonce-$nonce'; connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
$live = (new LiveServiceProvider('browser-fixture-key'))->getDirectiveProvider();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Live CSP fixture</title><?= $live->renderStyles($nonce) ?></head>
<body>
<div m-data="{ count: 0, name: 'draft' }">
  <button id="count" @click="count += 2">Increment</button>
  <input id="name" m-model="name">
  <output id="binding" m-text="name + ': ' + count"></output>
</div>
<section data-ml-id="draft" data-ml-component="Draft" data-ml-snapshot='{"component":"Draft","id":"draft","state":{},"checksum":"fixture"}'>
  <button id="save" ml:click="save(2, 'draft')">Save</button>
  <output id="live-result" ml:loading>Waiting</output>
</section>
<?= $live->renderScripts($nonce) ?>
</body></html>
