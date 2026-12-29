<?php

declare(strict_types=1);

namespace PedidosErp;

interface ErpClient
{
    /**
     * Crea el pedido en el ERP y devuelve su referencia.
     *
     * @throws ErpError
     */
    public function createOrder(string $idempotencyKey, string $payload): string;
}
