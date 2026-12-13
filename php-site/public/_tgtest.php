<?php
header('Content-Type: text/plain; charset=utf-8');

echo "curl: " . (function_exists('curl_init') ? 'YES' : 'NO') . "\n";
echo "allow_url_fopen: " . ini_get('allow_url_fopen') . "\n";
echo "openssl: " . (extension_loaded('openssl') ? 'YES' : 'NO') . "\n\n";

$token  = '9107816274:AAEYl_gFqt1dTkjpEAJONqWOgRMQFBW4-tw';
$chatId = '1930843884';

if (function_exists('curl_init')) {
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query(['chat_id' => $chatId, 'text' => 'curl test']),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    echo "cURL HTTP: $httpCode\n";
    echo "cURL error: $curlErr\n";
    echo "cURL response: " . substr((string) $response, 0, 500) . "\n";
} else {
    echo "cURL недоступен, пробуем file_get_contents...\n";
    $url = 'https://api.telegram.org/bot' . $token . '/sendMessage?chat_id=' . $chatId . '&text=fgc+test';
    $response = @file_get_contents($url);
    echo "file_get_contents: " . ($response === false ? 'FAILED' : substr($response, 0, 500)) . "\n";
}