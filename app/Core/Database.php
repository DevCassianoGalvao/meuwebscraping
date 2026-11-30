<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    public static function connect(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            Env::required('DB_HOST'),
            (int) Env::get('DB_PORT', '3306'),
            Env::required('DB_DATABASE'),
        );

        $pdo = new PDO($dsn, Env::required('DB_USERNAME'), Env::get('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // Brasil sem horário de verão desde 2019: -03:00 fixo dispensa as tabelas de fuso do MySQL.
        $pdo->exec("SET time_zone = '-03:00'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");

        return $pdo;
    }
}
