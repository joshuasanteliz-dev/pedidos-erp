<?php

declare(strict_types=1);

namespace PedidosErp;

final readonly class HttpErpClient implements ErpClient
{
    public function __construct(private string $baseUrl, private int $timeoutSeconds = 5)
    {
    }

    public function createOrder(string $idempotencyKey, string $payload): string
    {
        $curl = curl_init(rtrim($this->baseUrl, '/') . '/orders');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Idempotency-Key: $idempotencyKey"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
        ]);
        $body = curl_exec($curl);
        if ($body === false) {
            throw new ErpError('Sin conexión con el ERP: ' . curl_error($curl), true);
        }

        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status < 200 || $status >= 300) {
            throw new ErpError("El ERP respondió $status", $status >= 500 || $status === 429 || $status === 408);
        }
        $reference = json_decode($body, true)['reference'] ?? null;
        if (!is_string($reference) || $reference === '') {
            throw new ErpError('El ERP respondió sin referencia', true);
        }

        return $reference;
    }
}
