<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
$db = WomanLab\Support\Database::connection();
$client = new WomanLab\Services\MercadoPagoClient((string) ($_ENV['MP_ACCESS_TOKEN'] ?? ''));
$count = (new WomanLab\Services\MercadoPagoProcessor($db, $client))->run();
fwrite(STDOUT, sprintf("Eventos Mercado Pago procesados: %d\n", $count));