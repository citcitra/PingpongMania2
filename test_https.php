<?php
$ch = curl_init("https://192.168.4.1/status");

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CAINFO => "C:/PicoHTTPS/ca.crt",
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_TIMEOUT => 10
]);

$response = curl_exec($ch);

if ($response === false) {
    echo "ERROR: " . curl_error($ch) . PHP_EOL;
} else {
    echo $response . PHP_EOL;
}

curl_close($ch);
