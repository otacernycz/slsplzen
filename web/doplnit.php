<?php
declare(strict_types=1);

/**
 * Doplní ke kontaktu odpovědi z děkovací stránky (zkušenosti, zájmy).
 * Kontakt už existuje ze subscribe.php. Tady se jen upraví: neposílají se
 * štítky (Ecomail by jimi přepsal stávající) a nespouští se minikurz.
 */

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, bool $success) {
    http_response_code($status);
    echo json_encode(['success' => $success]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405, false);

$configFile = __DIR__ . '/ecomail-config.php';
if (!is_file($configFile)) {
    error_log('doplnit.php: missing ecomail-config.php');
    respond(500, false);
}
require $configFile;

function field(string $key): string {
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : '';
}

// Přesné texty, se kterými počítá i apps-script/minikurz-leady.gs (WEB_VALUES).
const ZKUSENOSTI = ['Minimální zkušenosti', 'Fondy (ETF, OPF, apod.)', 'Investiční nemovitosti',
    'Pokročilé nástroje (FKI, burza CP, apod.)'];
const ZAJMY = ['Investice do nemovitostí', 'Standardní fondy', 'Pokročilé investiční nástroje',
    'Konzultace s profesionálem'];

$email = field('email');
$phone = preg_replace('/[^0-9+]/', '', field('phone'));
$zkusenosti = in_array(field('zkusenosti'), ZKUSENOSTI, true) ? field('zkusenosti') : '';
$cil = in_array(field('cil'), ZAJMY, true) ? field('cil') : '';

$expected = hash_hmac('sha256', strtolower($email) . '|' . $phone, (string) ECOMAIL_API_KEY);
if (!hash_equals($expected, field('token'))) respond(403, false);
if ($zkusenosti === '' && $cil === '') respond(422, false);

function send(string $method, string $url, array $data, array $headers): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_FOLLOWLOCATION => true, // Apps Script odpovídá přesměrováním
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    // U POST nechat volbu na cURL: po přesměrování musí přejít na GET.
    if ($method === 'POST') curl_setopt($ch, CURLOPT_POST, true);
    else curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return [$code >= 200 && $code < 300, $code, (string) $body];
}

[$ecomailOk, $code, $body] = send('PUT',
    'https://api2.ecomailapp.cz/lists/' . rawurlencode((string) ECOMAIL_LIST_ID) . '/update-subscriber',
    ['email' => $email, 'subscriber_data' => [
        'custom_fields' => array_filter(['ZKUSENOSTI' => $zkusenosti, 'CIL' => $cil], 'strlen'),
    ]],
    ['key: ' . ECOMAIL_API_KEY]
);
if (!$ecomailOk) error_log('doplnit.php: Ecomail failed - HTTP ' . $code . ' ' . $body);

// Tabulka najde řádek podle e-mailu a jen ho doplní, druhá notifikace neodejde.
$sheetOk = false;
if (defined('MINIKURZ_SHEET_WEBHOOK') && (string) MINIKURZ_SHEET_WEBHOOK !== '') {
    [$sent, $code, $body] = send('POST', (string) MINIKURZ_SHEET_WEBHOOK, [
        'token' => defined('MINIKURZ_SHEET_TOKEN') ? (string) MINIKURZ_SHEET_TOKEN : '',
        'name' => mb_substr(field('name'), 0, 120),
        'email' => $email,
        'phone' => $phone,
        'zkusenosti' => $zkusenosti,
        'zajmy' => $cil,
        'zdroj' => mb_substr(field('zdroj'), 0, 60),
        'kampan' => mb_substr(field('kampan'), 0, 100),
    ], []);
    $data = json_decode($body, true);
    $sheetOk = $sent && is_array($data) && !empty($data['ok']);
    if (!$sheetOk) error_log('doplnit.php: sheet webhook failed - HTTP ' . $code . ' ' . $body);
}

respond($ecomailOk || $sheetOk ? 200 : 502, $ecomailOk || $sheetOk);
