<?php

$dbHost = getenv('DB_HOST') ?: 'mysql';
$dbName = getenv('DB_NAME') ?: 'reviews_db';
$dbUser = getenv('DB_USER') ?: 'reviews_user';
$dbPass = getenv('DB_PASS') ?: 'reviews_pass';

$dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";
$pdo = new PDO($dsn, $dbUser, $dbPass);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec('CREATE TABLE IF NOT EXISTS api_keys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    key_hash VARCHAR(255) NOT NULL,
    description VARCHAR(255),
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;');

$pdo->exec('CREATE TABLE IF NOT EXISTS reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    user_name VARCHAR(255) NOT NULL,
    rating INT NOT NULL,
    comment TEXT,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;');

$plainKey = bin2hex(random_bytes(16));
$keyHash = password_hash($plainKey, PASSWORD_DEFAULT);

$stmt = $pdo->prepare('INSERT INTO api_keys (key_hash, description, active, created_at) VALUES (:key_hash, :description, :active, :created_at)');
$stmt->execute([
    'key_hash' => $keyHash,
    'description' => 'Initial key',
    'active' => 1,
    'created_at' => date('c'),
]);

echo "Your new API key (save it, it will not be shown again):\n";
echo $plainKey . "\n";
