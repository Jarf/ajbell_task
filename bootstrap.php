<?php

declare(strict_types=1);

use App\Clock\SystemClock;
use App\Http\AppFactory;
use App\Ingest\FundMapper;
use App\Ingest\FundSource;
use App\Ingest\RefreshFunds;
use App\Storage\Migrator;
use App\Storage\PdoFundRepository;
use App\Storage\SqliteConnection;
use GuzzleHttp\Client;

// Builds and wires every object.

require __DIR__ . '/vendor/autoload.php';

/** @var array{database: string, sources: array<string, string>, timeout: float, connect_timeout: float} $config */
$config = require __DIR__ . '/config/funds.php';

$pdo = SqliteConnection::open($config['database']);
$repository = new PdoFundRepository($pdo);
$source = new FundSource(new Client(), $config['sources'], $config['timeout'], $config['connect_timeout']);

return [
    'http' => AppFactory::create($repository, static function (string $message): void {
        error_log($message);
    }),
    'migrator' => new Migrator($pdo, __DIR__ . '/migrations'),
    'refresh' => new RefreshFunds($source, new FundMapper(), $repository, new SystemClock()),
];
