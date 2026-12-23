<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/../sql/schema.sql'));
$db = Game\Db::connect();
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    $db->exec($statement);
}
echo "Таблицы готовы.\n";
