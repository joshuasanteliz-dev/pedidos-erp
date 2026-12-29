<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PedidosErp\Database;
use PedidosErp\HttpErpClient;
use PedidosErp\OrderRepository;
use PedidosErp\Synchronizer;

$db = Database::open(getenv('DB_PATH') ?: __DIR__ . '/../var/orders.sqlite');
$erp = new HttpErpClient(getenv('ERP_URL') ?: 'http://127.0.0.1:4000');
$result = (new Synchronizer(new OrderRepository($db), $erp))->run(time());

echo "Sincronizados: {$result['synced']}. Para reintentar: {$result['retried']}. Fallidos: {$result['failed']}." . PHP_EOL;
