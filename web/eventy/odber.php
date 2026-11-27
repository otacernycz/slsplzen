<?php
declare(strict_types=1);

// Odběr pozvánek na akce (formulář #odber na /eventy/).
// Kontakt jde do pracovní Google tabulky přes Apps Script (EVENT_SHEET_WEBHOOK
// + EVENT_SHEET_TOKEN v ../ecomail-config.php) jako „akce" odber_pozvanek,
// skript pošle i notifikaci. Když je nastavený ECOMAIL_EVENT_LIST_ID, kontakt
// se navíc vždy uloží do tohoto seznamu se štítkem „odber-pozvanek" (pro
// rozesílání pozvánek). Jinak slouží Ecomail jen jako záloha, když tabulka selže.

header('Content-Type: application/json; charset=utf-8');

const EVENT_ID = 'odber_pozvanek';

function respond(int $status, bool $success, string $message = ''): void {
    http_response_code($status);
    echo json_encode(['success' => $success, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, false, 'Method not allowed.');
}

function field(string $key, int $max = 300): string {
    $v = isset($_POST[$key]) ? trim((string) $_POST[$key]) : '';
    $v = str_replace(["\r", "\n"], ' ', $v);
    return mb_substr($v, 0, $max);
}

// Honeypot: vyplní ho jen robot. Tváříme se, že je vše v pořádku.
if (field('web') !== '') {
    respond(200, true);
}

$name   = field('name', 120);
$email  = field('email', 160);
$phone  = preg_replace('/[^0-9+]/', '', field('phone', 30));
$zajmy  = field('zajmy');
$zdroj  = field('zdroj', 60) ?: 'eventy';
$kampan = field('kampan', 100);

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, false, 'Vyplňte prosím jméno a platný e-mail.');
}
if ($phone !== '' && strlen(preg_replace('/\D/', '', $phone)) < 9) {
    respond(422, false, 'Telefon vypadá neúplně. Opravte ho, nebo pole nechte prázdné.');
}

$configFile = __DIR__ . '/../ecomail-config.php';
if (!is_file($configFile)) {
    error_log('eventy/odber.php: missing ../ecomail-config.php');
    respond(500, false, 'Přihlášení je dočasně mimo provoz. Zkuste to prosím později.');
}
require $configFile;

/* ---------- Pracovní tabulka (Google Apps Script) ---------- */
$sheetOk = false;
if (defined('EVENT_SHEET_WEBHOOK') && (string) EVENT_SHEET_WEBHOOK !== '') {
    $ch = curl_init((string) EVENT_SHEET_WEBHOOK);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'token' => defined('EVENT_SHEET_TOKEN') ? (string) EVENT_SHEET_TOKEN : '',
            'event_id' => EVENT_ID,
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'vztah' => '',
            'zajmy' => $zajmy,
            'zdroj' => $zdroj,
            'kampan' => $kampan,
        ], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_FOLLOWLOCATION => true, // Apps Script odpovídá přesměrováním
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    $sheetResponse = curl_exec($ch);
    $sheetCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $sheetData = is_string($sheetResponse) ? json_decode($sheetResponse, true) : null;
    $sheetOk = $sheetCode >= 200 && $sheetCode < 300 && is_array($sheetData) && !empty($sheetData['ok']);
    if (!$sheetOk) {
        error_log('eventy/odber.php: sheet webhook failed - HTTP ' . $sheetCode . ' ' . (string) $sheetResponse);
    }
}

/* ---------- Ecomail ---------- */
// Vlastní seznam pro akce → ukládat vždy. Bez něj jen záloha do hlavního
// seznamu (bez spuštění minikurzových automatizací), když selže tabulka.
$eventList = defined('ECOMAIL_EVENT_LIST_ID') ? (string) ECOMAIL_EVENT_LIST_ID : '';
$listId = $eventList !== '' ? $eventList : (!$sheetOk && defined('ECOMAIL_LIST_ID') ? (string) ECOMAIL_LIST_ID : '');
$ecomailOk = false;
if ($listId !== '' && defined('ECOMAIL_API_KEY')) {
    $slug = function (string $v): string {
        $v = strtr(mb_strtolower($v), ['á'=>'a','č'=>'c','ď'=>'d','é'=>'e','ě'=>'e','í'=>'i','ň'=>'n','ó'=>'o','ř'=>'r','š'=>'s','ť'=>'t','ú'=>'u','ů'=>'u','ý'=>'y','ž'=>'z']);
        return trim(preg_replace('/[^a-z0-9]+/', '-', $v), '-');
    };
    $tags = ['odber-pozvanek', 'zdroj-' . $slug($zdroj)];
    if ($kampan !== '') $tags[] = 'kampan-' . $slug($kampan);
    foreach (array_filter(array_map('trim', explode(';', $zajmy))) as $z) {
        $tags[] = 'zajem-' . $slug($z);
    }
    $nameParts = preg_split('/\s+/', $name, 2);

    $ch = curl_init('https://api2.ecomailapp.cz/lists/' . rawurlencode($listId) . '/subscribe');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'subscriber_data' => [
                'email' => $email,
                'name' => $nameParts[0],
                'surname' => $nameParts[1] ?? '',
                'phone' => $phone,
                'tags' => $tags,
            ],
            'trigger_autoresponders' => false,
            'update_existing' => true,
            'resubscribe' => false,
        ], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['key: ' . ECOMAIL_API_KEY, 'Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    $ecomailOk = $response !== false && $httpCode >= 200 && $httpCode < 300;
    if (!$ecomailOk) {
        error_log('eventy/odber.php: Ecomail failed - HTTP ' . $httpCode . ' ' . $curlError . ' ' . (string) $response);
    }
}

if ($sheetOk || $ecomailOk) {
    respond(200, true);
}
respond(502, false, 'Přihlášení se nepodařilo uložit. Zkuste to prosím znovu.');
