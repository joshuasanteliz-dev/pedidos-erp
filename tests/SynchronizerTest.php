<?php

declare(strict_types=1);

namespace PedidosErp\Tests;

use PedidosErp\Database;
use PedidosErp\ErpClient;
use PedidosErp\ErpError;
use PedidosErp\Order;
use PedidosErp\OrderRepository;
use PedidosErp\Synchronizer;
use PHPUnit\Framework\TestCase;

final class SynchronizerTest extends TestCase
{
    private OrderRepository $orders;
    private string $id;

    protected function setUp(): void
    {
        $this->orders = new OrderRepository(Database::open(':memory:'));
        $order = Order::fromArray([
            'shop' => 'tienda-b2b',
            'external_id' => 'P-1001',
            'currency' => 'EUR',
            'lines' => [['sku' => 'TAZA-01', 'quantity' => 1, 'unit_price_cents' => 1500]],
            'total_cents' => 1500,
        ]);
        $this->id = $this->orders->save($order, 1000)['id'];
    }

    public function testSendsAPendingOrderOnlyOnce(): void
    {
        $erp = $this->erp();
        $sync = new Synchronizer($this->orders, $erp);

        self::assertSame(1, $sync->run(1000)['synced']);
        self::assertSame(0, $sync->run(9999)['synced']);
        self::assertSame([$this->id], $erp->keys);
        self::assertSame('ERP-1', $this->orders->find($this->id)['erp_reference']);
    }

    public function testWaitsBeforeRetryingATemporaryFailure(): void
    {
        $erp = $this->erp(new ErpError('El ERP respondió 503', true));
        $sync = new Synchronizer($this->orders, $erp);

        self::assertSame(1, $sync->run(1000)['retried']);
        self::assertSame(['synced' => 0, 'retried' => 0, 'failed' => 0], $sync->run(1059));
        self::assertSame(1, $sync->run(1060)['synced']);
        self::assertSame([$this->id, $this->id], $erp->keys, 'El reintento usa la misma clave de idempotencia');
    }

    public function testStopsAfterFiveTemporaryFailures(): void
    {
        $sync = new Synchronizer($this->orders, $this->erp(...array_fill(0, 9, new ErpError('503', true))));
        for ($i = 0; $i < 9; $i++) {
            $sync->run(1000 + $i * 10_000);
        }

        $order = $this->orders->find($this->id);
        self::assertSame('failed', $order['status']);
        self::assertSame(5, $order['attempts']);
    }

    public function testDoesNotRetryAPermanentError(): void
    {
        $sync = new Synchronizer($this->orders, $this->erp(new ErpError('El ERP respondió 400', false)));

        self::assertSame(1, $sync->run(1000)['failed']);
        self::assertSame(1, $this->orders->find($this->id)['attempts']);
    }

    private function erp(ErpError ...$errors): ErpClient
    {
        return new class ($errors) implements ErpClient {
            /** @var list<string> */
            public array $keys = [];

            public function __construct(private array $errors)
            {
            }

            public function createOrder(string $idempotencyKey, string $payload): string
            {
                $this->keys[] = $idempotencyKey;
                if ($error = array_shift($this->errors)) {
                    throw $error;
                }

                return 'ERP-1';
            }
        };
    }
}
