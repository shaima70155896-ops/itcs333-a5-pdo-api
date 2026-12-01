<?php
declare(strict_types=1);

// JSON CRUD endpoint for products.

require_once __DIR__ . '/../../src/db.php';

header('Content-Type: application/json');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

function productById(PDO $pdo, int $id): array|false
{
    $query = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
    $query->execute([$id]);
    return $query->fetch();
}

function productInput(): array
{
    $body = json_decode(file_get_contents('php://input'));
    $name = $body->name ?? null;
    $price = $body->price ?? null;
    $stock = is_object($body) && property_exists($body, 'stock') ? $body->stock : 0;
    $fields = [];

    if (!is_string($name) || trim($name) === '' || preg_match('/\A.{1,100}\z/us', $name) !== 1) {
        $fields['name'] = 'Must be a non-blank string of 1 to 100 characters.';
    }
    if ((!is_int($price) && !is_float($price)) || !is_finite((float) $price) || $price < 0) {
        $fields['price'] = 'Must be a non-negative number.';
    }
    if (!is_int($stock) || $stock < 0) {
        $fields['stock'] = 'Must be a non-negative integer.';
    }
    if ($fields !== []) {
        respond(422, ['error' => 'validation', 'fields' => $fields]);
    }

    return ['name' => $name, 'price' => $price, 'stock' => $stock];
}

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, DELETE');
    respond(405, ['error' => 'method not allowed']);
}

$id = null;
if ($method === 'PUT' || $method === 'DELETE' || ($method === 'GET' && isset($_GET['id']))) {
    $rawId = $_GET['id'] ?? '';
    $id = is_string($rawId) && ctype_digit($rawId)
        ? filter_var(ltrim($rawId, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    if ($id === false) {
        respond(404, ['error' => 'not found']);
    }
}

$pdo = db();

switch ($method) {
    case 'GET':
        if ($id === null) {
            $query = $pdo->prepare('SELECT id, name, price, stock FROM products ORDER BY id');
            $query->execute();
            respond(200, $query->fetchAll());
        }

        $product = productById($pdo, $id);
        if ($product === false) {
            respond(404, ['error' => 'not found']);
        }
        respond(200, $product);

    case 'POST':
        $product = productInput();
        $query = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
        $query->execute($product);
        respond(201, ['id' => (int) $pdo->lastInsertId()] + $product);

    case 'PUT':
        $product = productInput();
        $pdo->beginTransaction();
        $query = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
        $query->execute($product + ['id' => $id]);
        $updated = productById($pdo, $id);
        $pdo->commit();

        if ($updated === false) {
            respond(404, ['error' => 'not found']);
        }
        respond(200, $updated);

    case 'DELETE':
        $query = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $query->execute([$id]);
        if ($query->rowCount() === 0) {
            respond(404, ['error' => 'not found']);
        }
        respond(200, ['deleted' => true]);
}
