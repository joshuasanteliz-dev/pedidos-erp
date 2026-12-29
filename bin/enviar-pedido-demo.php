<?php

declare(strict_types=1);

// Hace de tienda: firma un pedido de ejemplo y lo envía al webhook.
$body = json_encode([
    'shop' => 'tienda-demo',
    'external_id' => $argv[1] ?? 'P-1001',
    'currency' => 'EUR',
    'lines' => [['sku' => 'TAZA-01', 'quantity' => 2, 'unit_price_cents' => 1500]],
    'total_cents' => 3000,
], JSON_THROW_ON_ERROR);

$curl = curl_init((getenv('APP_URL') ?: 'http://127.0.0.1:8080') . '/webhooks/orders');
curl_setopt_array($curl, [
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'X-Signature: ' . hash_hmac('sha256', $body, (string) getenv('WEBHOOK_SECRET')),
    ],
    CURLOPT_RETURNTRANSFER => true,
]);
$response = curl_exec($curl);
echo curl_getinfo($curl, CURLINFO_RESPONSE_CODE), ' ', $response === false ? curl_error($curl) : $response, PHP_EOL;
