<?php

declare(strict_types=1);

namespace PedidosErp;

/** Envía al ERP los pedidos pendientes. Pensado para un único proceso programado (cron). */
final readonly class Synchronizer
{
    private const int MAX_ATTEMPTS = 5;

    public function __construct(private OrderRepository $orders, private ErpClient $erp)
    {
    }

    /** @return array{synced: int, retried: int, failed: int} */
    public function run(int $now, int $limit = 50): array
    {
        $result = ['synced' => 0, 'retried' => 0, 'failed' => 0];
        foreach ($this->orders->due($now, $limit) as $order) {
            try {
                $reference = $this->erp->createOrder($order['id'], $order['payload']);
                $this->orders->markSynced($order['id'], $reference);
                $result['synced']++;
            } catch (ErpError $e) {
                $attempt = $order['attempts'] + 1;
                $retry = $e->retryable && $attempt < self::MAX_ATTEMPTS;
                // Espera 1, 2, 4 y 8 minutos entre intentos.
                $this->orders->markFailedAttempt($order['id'], $e->getMessage(), $retry ? $now + 60 * 2 ** ($attempt - 1) : null);
                $result[$retry ? 'retried' : 'failed']++;
            }
        }

        return $result;
    }
}
