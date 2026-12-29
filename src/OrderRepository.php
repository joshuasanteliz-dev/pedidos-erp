<?php

declare(strict_types=1);

namespace PedidosErp;

use PDO;
use PDOException;

final class OrderRepository
{
    public function __construct(private readonly PDO $db)
    {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    /**
     * Guarda el pedido una sola vez. La restricción UNIQUE decide quién gana si llegan dos avisos a la vez.
     *
     * @return array{id: string, created: bool}
     */
    public function save(Order $order, int $now): array
    {
        $payload = json_encode($order->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $hash = hash('sha256', $payload);
        $id = bin2hex(random_bytes(16));

        try {
            $this->db->prepare(
                "INSERT INTO orders (id, shop, external_id, body_hash, payload, total_cents, status, next_attempt_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)"
            )->execute([$id, $order->shop, $order->externalId, $hash, $payload, $order->totalCents, $now]);

            return ['id' => $id, 'created' => true];
        } catch (PDOException $e) {
            // 23000 es el código estándar de una restricción incumplida.
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }

        $query = $this->db->prepare('SELECT id, body_hash FROM orders WHERE shop = ? AND external_id = ?');
        $query->execute([$order->shop, $order->externalId]);
        $existing = $query->fetch();
        if (!hash_equals($existing['body_hash'], $hash)) {
            throw new OrderConflict('Ya existe un pedido con ese identificador y otro contenido.');
        }

        return ['id' => $existing['id'], 'created' => false];
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT id, shop, external_id, total_cents, status, erp_reference, attempts, last_error FROM orders WHERE id = ?'
        );
        $query->execute([$id]);

        return $query->fetch() ?: null;
    }

    /** @return list<array{id: string, payload: string, attempts: int}> */
    public function due(int $now, int $limit): array
    {
        $query = $this->db->prepare(
            "SELECT id, payload, attempts FROM orders
             WHERE status = 'pending' AND next_attempt_at <= ? ORDER BY next_attempt_at LIMIT $limit"
        );
        $query->execute([$now]);

        return $query->fetchAll();
    }

    public function markSynced(string $id, string $erpReference): void
    {
        $this->db->prepare(
            "UPDATE orders SET status = 'synced', erp_reference = ?, attempts = attempts + 1, last_error = NULL WHERE id = ?"
        )->execute([$erpReference, $id]);
    }

    public function markFailedAttempt(string $id, string $error, ?int $retryAt): void
    {
        $this->db->prepare(
            'UPDATE orders SET status = ?, attempts = attempts + 1, last_error = ?, next_attempt_at = ? WHERE id = ?'
        )->execute([$retryAt === null ? 'failed' : 'pending', mb_substr($error, 0, 255), $retryAt ?? 0, $id]);
    }
}
