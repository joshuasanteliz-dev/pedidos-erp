<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PedidosErp\AppFactory;
use PedidosErp\Database;
use PedidosErp\OrderRepository;

$db = Database::open(getenv('DB_PATH') ?: __DIR__ . '/../var/orders.sqlite');
AppFactory::create(new OrderRepository($db), (string) getenv('WEBHOOK_SECRET'))->run();
