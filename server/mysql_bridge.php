<?php
// Puente privado entre la API Python y PDO de XAMPP.
try {
    $host = getenv('FERREMAX_MYSQL_HOST') ?: '127.0.0.1';
    $port = getenv('FERREMAX_MYSQL_PORT') ?: '3306';
    $name = getenv('FERREMAX_MYSQL_DATABASE') ?: 'ferremax';
    $user = getenv('FERREMAX_MYSQL_USER') ?: 'root';
    $password = getenv('FERREMAX_MYSQL_PASSWORD') ?: '';
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET SESSION time_zone = '+00:00'");
    $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $pdo->exec("SET autocommit = 0");
    echo "{}\n";
} catch (PDOException $error) {
    echo json_encode(['error' => $error->getMessage()]), "\n";
    exit(1);
}

while (($line = fgets(STDIN)) !== false) {
    try {
        [$sql, $parameters] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
        $columns = [];
        $decimals = [];
        for ($i = 0; $i < $statement->columnCount(); $i++) {
            $metadata = $statement->getColumnMeta($i);
            $columns[] = $metadata['name'];
            if ($metadata['native_type'] === 'NEWDECIMAL') {
                $decimals[] = $i;
            }
        }
        $lastId = (int) $pdo->lastInsertId();
        $rows = $statement->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as &$row) {
            foreach ($decimals as $i) {
                if ($row[$i] !== null) {
                    $row[$i] = (float) $row[$i];
                }
            }
        }
        unset($row);
        echo json_encode([$columns, $rows, $statement->rowCount(), $lastId], JSON_THROW_ON_ERROR), "\n";
    } catch (Throwable $error) {
        echo json_encode(['error' => $error->getMessage(), 'state' => $error->getCode()]), "\n";
    }
}
