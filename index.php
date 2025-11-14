<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

set_exception_handler(function (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal Server Error',
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
});

set_error_handler(function ($severity, $message, $file, $line) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal Server Error',
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE);
    exit;
});

$dbHost = getenv('DB_HOST') ?: 'mysql';
$dbName = getenv('DB_NAME') ?: 'reviews_db';
$dbUser = getenv('DB_USER') ?: 'reviews_user';
$dbPass = getenv('DB_PASS') ?: 'reviews_pass';

$dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";
$pdo = new PDO($dsn, $dbUser, $dbPass);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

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

function json_response($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function authenticate(PDO $pdo): void
{
    $headers = getallheaders();
    $apiKey = $headers['X-API-Key'] ?? $headers['x-api-key'] ?? null;

    if (!$apiKey) {
        json_response(['error' => 'Unauthorized', 'message' => 'API key is required'], 401);
    }

    $stmt = $pdo->query('SELECT id, key_hash, active FROM api_keys');
    $keys = $stmt->fetchAll();

    foreach ($keys as $key) {
        if ((int)$key['active'] !== 1) {
            continue;
        }
        if (password_verify($apiKey, $key['key_hash'])) {
            return;
        }
    }

    json_response(['error' => 'Unauthorized', 'message' => 'Invalid API key'], 401);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';

$uri = strtok($uri, '?');

$segments = array_values(array_filter(explode('/', $uri)));

if (count($segments) === 0) {
    json_response(['message' => 'Reviews API. Use /api/reviews endpoints.']);
}

if ($segments[0] !== 'api' || ($segments[1] ?? null) !== 'reviews') {
    json_response(['error' => 'Not Found'], 404);
}

authenticate($pdo);

$id = isset($segments[2]) ? (int)$segments[2] : null;

switch ($method) {
    case 'GET':
        if ($id === null) {
            $stmt = $pdo->query('SELECT * FROM reviews');
            $reviews = $stmt->fetchAll();
            json_response($reviews);
        } else {
            $stmt = $pdo->prepare('SELECT * FROM reviews WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $review = $stmt->fetch();
            if (!$review) {
                json_response(['error' => 'Not Found', 'message' => 'Review not found'], 404);
            }
            json_response($review);
        }
        break;

    case 'POST':
        if ($id !== null) {
            json_response(['error' => 'Bad Request', 'message' => 'POST does not accept ID in URL'], 400);
        }
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            json_response(['error' => 'Bad Request', 'message' => 'Invalid JSON'], 400);
        }

        $productId = $input['product_id'] ?? null;
        $userName = $input['user_name'] ?? null;
        $rating = $input['rating'] ?? null;
        $comment = $input['comment'] ?? null;

        $errors = [];
        if ($productId === null || !is_int($productId)) {
            $errors[] = 'product_id (INT) is required';
        }
        if ($userName === null || !is_string($userName) || $userName === '') {
            $errors[] = 'user_name (STRING) is required';
        }
        if ($rating === null || !is_int($rating) || $rating < 1 || $rating > 5) {
            $errors[] = 'rating (INT 1-5) is required';
        }
        if ($comment !== null && !is_string($comment)) {
            $errors[] = 'comment must be string if provided';
        }

        if ($errors) {
            json_response(['error' => 'Bad Request', 'messages' => $errors], 400);
        }

        $stmt = $pdo->prepare('INSERT INTO reviews (product_id, user_name, rating, comment, created_at) VALUES (:product_id, :user_name, :rating, :comment, :created_at)');
        $stmt->execute([
            'product_id' => $productId,
            'user_name' => $userName,
            'rating' => $rating,
            'comment' => $comment,
            'created_at' => date('c'),
        ]);

        $newId = (int)$pdo->lastInsertId();
        $stmt = $pdo->prepare('SELECT * FROM reviews WHERE id = :id');
        $stmt->execute(['id' => $newId]);
        $review = $stmt->fetch();

        json_response($review, 201);

    case 'PUT':
        if ($id === null) {
            json_response(['error' => 'Bad Request', 'message' => 'ID is required in URL'], 400);
        }

        $stmt = $pdo->prepare('SELECT * FROM reviews WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            json_response(['error' => 'Not Found', 'message' => 'Review not found'], 404);
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            json_response(['error' => 'Bad Request', 'message' => 'Invalid JSON'], 400);
        }

        $productId = $input['product_id'] ?? $existing['product_id'];
        $userName = $input['user_name'] ?? $existing['user_name'];
        $rating = $input['rating'] ?? $existing['rating'];
        $comment = array_key_exists('comment', $input) ? $input['comment'] : $existing['comment'];

        $errors = [];
        if (!is_int($productId)) {
            $errors[] = 'product_id must be INT';
        }
        if (!is_string($userName) || $userName === '') {
            $errors[] = 'user_name must be non-empty STRING';
        }
        if (!is_int($rating) || $rating < 1 || $rating > 5) {
            $errors[] = 'rating must be INT 1-5';
        }
        if ($comment !== null && !is_string($comment)) {
            $errors[] = 'comment must be string or null';
        }

        if ($errors) {
            json_response(['error' => 'Bad Request', 'messages' => $errors], 400);
        }

        $stmt = $pdo->prepare('UPDATE reviews SET product_id = :product_id, user_name = :user_name, rating = :rating, comment = :comment, updated_at = :updated_at WHERE id = :id');
        $stmt->execute([
            'product_id' => $productId,
            'user_name' => $userName,
            'rating' => $rating,
            'comment' => $comment,
            'updated_at' => date('c'),
            'id' => $id,
        ]);

        $stmt = $pdo->prepare('SELECT * FROM reviews WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $review = $stmt->fetch();

        json_response($review);

    case 'DELETE':
        if ($id === null) {
            json_response(['error' => 'Bad Request', 'message' => 'ID is required in URL'], 400);
        }

        $stmt = $pdo->prepare('SELECT id FROM reviews WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            json_response(['error' => 'Not Found', 'message' => 'Review not found'], 404);
        }

        $stmt = $pdo->prepare('DELETE FROM reviews WHERE id = :id');
        $stmt->execute(['id' => $id]);

        json_response(['message' => 'Review deleted']);

    default:
        json_response(['error' => 'Method Not Allowed'], 405);
}
