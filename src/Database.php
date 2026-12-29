<?php

declare(strict_types=1);

namespace PedidosErp;

use PDO;

final class Database
{
    public static function open(string $path): PDO
    {
        if ($path !== ':memory:' && !is_dir(dirname($path))) {
            mkdir(dirname($path), 0o770, true);
        }
        $db = new PDO("sqlite:$path");
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

        return $db;
    }
}
