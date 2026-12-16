<?php
// A weboldal álláslistája: GET /api/allasok.php -> {"allasok": [...], "teruletek": [...]}.
// Forrás: a webgyökéren kívüli állásfájl (lib/common.php: jobs_file()). Csak a látható állások
// és csak az ismert mezők mennek ki; hibánál nincs részlet (a weboldal a buildkori listát mutatja).
declare(strict_types=1);

require_once __DIR__ . '/lib/common.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'GET' && $method !== 'HEAD') {
    header('Allow: GET, HEAD');
    fail(405, 'method');
}

$data = read_jobs_data();
if ($data === null) {
    fail(503, 'unavailable');
}

$out = ['allasok' => public_jobs($data['allasok'])];
if (isset($data['teruletek']) && is_array($data['teruletek'])) {
    $out['teruletek'] = public_depts($data['teruletek']);
}
// hibás (pl. érvénytelen UTF-8) tartalomnál ne menjen ki üres 200-as válasz: a weboldal ilyenkor
// a buildkori listát mutatja
$json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false) {
    error_log('debaru: az állásfájl nem alakítható JSON-ná: ' . json_last_error_msg());
    fail(503, 'unavailable');
}
http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
echo $json;
