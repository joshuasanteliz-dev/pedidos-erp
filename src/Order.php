<?php

declare(strict_types=1);

namespace PedidosErp;

/** Pedido ya validado. Los importes van en céntimos para no arrastrar errores de redondeo. */
final readonly class Order
{
    /** @param list<array{sku: string, quantity: int, unit_price_cents: int}> $lines */
    private function __construct(
        public string $shop,
        public string $externalId,
        public string $currency,
        public array $lines,
        public int $totalCents,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        foreach (['shop', 'external_id'] as $field) {
            if (!is_string($data[$field] ?? null) || !preg_match('/^[\w.-]{1,64}$/D', $data[$field])) {
                throw new InvalidOrder("El campo $field es obligatorio y admite hasta 64 letras, números, puntos o guiones.");
            }
        }
        if (($data['currency'] ?? null) !== 'EUR') {
            throw new InvalidOrder('Solo se aceptan pedidos en EUR.');
        }
        if (!is_array($data['lines'] ?? null) || !array_is_list($data['lines']) || $data['lines'] === []) {
            throw new InvalidOrder('El pedido necesita al menos una línea.');
        }

        $lines = [];
        $total = 0;
        foreach ($data['lines'] as $i => $line) {
            $sku = $line['sku'] ?? null;
            $quantity = $line['quantity'] ?? null;
            $price = $line['unit_price_cents'] ?? null;
            if (!is_string($sku) || $sku === ''
                || !is_int($quantity) || $quantity < 1 || $quantity > 10_000
                || !is_int($price) || $price < 0 || $price > 100_000_000) {
                throw new InvalidOrder("La línea $i no es válida.");
            }
            $lines[] = ['sku' => $sku, 'quantity' => $quantity, 'unit_price_cents' => $price];
            $total += $quantity * $price;
        }
        if (($data['total_cents'] ?? null) !== $total) {
            throw new InvalidOrder('El total no coincide con la suma de las líneas.');
        }

        return new self($data['shop'], $data['external_id'], 'EUR', $lines, $total);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'shop' => $this->shop,
            'external_id' => $this->externalId,
            'currency' => $this->currency,
            'lines' => $this->lines,
            'total_cents' => $this->totalCents,
        ];
    }
}
