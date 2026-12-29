<?php

declare(strict_types=1);

namespace PedidosErp;

final class ErpError extends \RuntimeException
{
    /** @param bool $retryable false si repetir la misma petición no puede arreglarlo */
    public function __construct(string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }
}
