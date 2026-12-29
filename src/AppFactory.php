<?php

declare(strict_types=1);

namespace PedidosErp;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Factory\AppFactory as SlimFactory;

final class AppFactory
{
    public static function create(OrderRepository $orders, string $secret): App
    {
        if (strlen($secret) < 16) {
            throw new \InvalidArgumentException('WEBHOOK_SECRET debe tener al menos 16 caracteres.');
        }

        $app = SlimFactory::create();
        $app->addRoutingMiddleware();
        $app->addErrorMiddleware(false, true, false)->getDefaultErrorHandler()->forceContentType('application/json');

        $app->post('/webhooks/orders', function (Request $request, Response $response) use ($orders, $secret): Response {
            // La firma se calcula sobre el cuerpo tal como llega, antes de interpretarlo.
            $body = (string) $request->getBody();
            if (!hash_equals(hash_hmac('sha256', $body, $secret), $request->getHeaderLine('X-Signature'))) {
                return self::json($response, 401, ['error' => 'Firma no válida.']);
            }
            $data = json_decode($body, true);
            if (!is_array($data)) {
                return self::json($response, 400, ['error' => 'El cuerpo no es un JSON válido.']);
            }

            try {
                $saved = $orders->save(Order::fromArray($data), time());
            } catch (InvalidOrder $e) {
                return self::json($response, 422, ['error' => $e->getMessage()]);
            } catch (OrderConflict $e) {
                return self::json($response, 409, ['error' => $e->getMessage()]);
            }

            return self::json($response, $saved['created'] ? 202 : 200, ['id' => $saved['id']]);
        });

        $app->get('/orders/{id}', function (Request $request, Response $response, array $args) use ($orders): Response {
            $order = $orders->find($args['id']);

            return $order === null
                ? self::json($response, 404, ['error' => 'Pedido no encontrado.'])
                : self::json($response, 200, $order);
        });

        return $app;
    }

    /** @param array<string, mixed> $data */
    private static function json(Response $response, int $status, array $data): Response
    {
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }
}
