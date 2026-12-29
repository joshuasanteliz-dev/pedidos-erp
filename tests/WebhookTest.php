<?php

declare(strict_types=1);

namespace PedidosErp\Tests;

use PedidosErp\AppFactory;
use PedidosErp\Database;
use PedidosErp\OrderRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;

final class WebhookTest extends TestCase
{
    private const string SECRET = 'secreto-solo-para-tests';
    private App $app;

    protected function setUp(): void
    {
        $this->app = AppFactory::create(new OrderRepository(Database::open(':memory:')), self::SECRET);
    }

    public function testStoresASignedOrderAndShowsItsStatus(): void
    {
        $response = $this->send(self::order());
        self::assertSame(202, $response->getStatusCode());

        $id = json_decode((string) $response->getBody(), true)['id'];
        $shown = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', "/orders/$id"));
        $order = json_decode((string) $shown->getBody(), true);
        self::assertSame('pending', $order['status']);
        self::assertSame(4500, $order['total_cents']);
    }

    public function testRepeatedWebhookReturnsTheSameOrder(): void
    {
        $first = $this->send(self::order());
        $second = $this->send(self::order());

        self::assertSame(200, $second->getStatusCode());
        self::assertSame((string) $first->getBody(), (string) $second->getBody());
    }

    public function testSameIdentifierWithOtherContentIsAConflict(): void
    {
        $this->send(self::order());
        $changed = self::order();
        $changed['lines'][0]['quantity'] = 3;
        $changed['total_cents'] = 6000;

        self::assertSame(409, $this->send($changed)->getStatusCode());
    }

    public function testRejectsAWrongSignature(): void
    {
        self::assertSame(401, $this->send(self::order(), 'firma-falsa')->getStatusCode());
    }

    #[DataProvider('invalidOrders')]
    public function testRejectsInvalidOrders(array $changes): void
    {
        self::assertSame(422, $this->send([...self::order(), ...$changes])->getStatusCode());
    }

    public static function invalidOrders(): iterable
    {
        yield 'sin líneas' => [['lines' => []]];
        yield 'total que no cuadra' => [['total_cents' => 1]];
        yield 'otra moneda' => [['currency' => 'USD']];
        yield 'cantidad cero' => [['lines' => [['sku' => 'A', 'quantity' => 0, 'unit_price_cents' => 1]]]];
        yield 'línea que no es un objeto' => [['lines' => ['A']]];
        yield 'identificador vacío' => [['external_id' => '']];
    }

    public function testUnknownOrderIsNotFound(): void
    {
        $response = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', '/orders/nada'));
        self::assertSame(404, $response->getStatusCode());
    }

    private function send(array $order, ?string $signature = null): ResponseInterface
    {
        $body = json_encode($order, JSON_THROW_ON_ERROR);
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/webhooks/orders')
            ->withHeader('X-Signature', $signature ?? hash_hmac('sha256', $body, self::SECRET));
        $request->getBody()->write($body);

        return $this->app->handle($request);
    }

    private static function order(): array
    {
        return [
            'shop' => 'tienda-b2b',
            'external_id' => 'P-1001',
            'currency' => 'EUR',
            'lines' => [
                ['sku' => 'TAZA-01', 'quantity' => 2, 'unit_price_cents' => 1500],
                ['sku' => 'CAFE-05', 'quantity' => 1, 'unit_price_cents' => 1500],
            ],
            'total_cents' => 4500,
        ];
    }
}
