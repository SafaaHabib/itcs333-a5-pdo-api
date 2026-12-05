<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/db.php';

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function get_json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);

    return is_array($data) ? $data : [];
}

function validate_product(array $data): array
{
    $fields = [];

    $name = $data['name'] ?? null;
    $price = $data['price'] ?? null;
    $stock = $data['stock'] ?? 0;

    if (!is_string($name) || trim($name) === '' || strlen(trim($name)) > 100) {
        $fields['name'] = 'Name must be between 1 and 100 characters.';
    }

    if (!is_numeric($price) || !is_finite((float)$price) || (float)$price < 0) {
        $fields['price'] = 'Price must be a number greater than or equal to 0.';
    }

    if (
        !(is_int($stock) || (is_string($stock) && preg_match('/^\d+$/', $stock)))
        || (int)$stock < 0
    ) {
        $fields['stock'] = 'Stock must be a non-negative integer.';
    }

    if ($fields !== []) {
        respond(422, [
            'error' => 'validation',
            'fields' => $fields
        ]);
    }

    return [
        'name' => trim($name),
        'price' => (float)$price,
        'stock' => (int)$stock
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$idRaw = $_GET['id'] ?? null;

$id = null;

if ($idRaw !== null) {
    if (!is_string($idRaw) || !ctype_digit($idRaw) || (int)$idRaw < 1) {
        respond(404, ['error' => 'not found']);
    }

    $id = (int)$idRaw;
}

try {
    $pdo = db();

    if ($method === 'GET') {
        if ($id === null) {
            $stmt = $pdo->prepare(
                'SELECT id, name, price, stock FROM products ORDER BY id'
            );
            $stmt->execute();

            respond(200, $stmt->fetchAll());
        }

        $stmt = $pdo->prepare(
            'SELECT id, name, price, stock FROM products WHERE id = :id'
        );
        $stmt->execute([':id' => $id]);

        $product = $stmt->fetch();

        if (!$product) {
            respond(404, ['error' => 'not found']);
        }

        respond(200, $product);
    }

    if ($method === 'POST') {
        $data = validate_product(get_json_body());

        $stmt = $pdo->prepare(
            'INSERT INTO products (name, price, stock)
             VALUES (:name, :price, :stock)'
        );

        $stmt->execute([
            ':name' => $data['name'],
            ':price' => $data['price'],
            ':stock' => $data['stock']
        ]);

        $newId = (int)$pdo->lastInsertId();

        respond(201, [
            'id' => $newId,
            'name' => $data['name'],
            'price' => $data['price'],
            'stock' => $data['stock']
        ]);
    }

    if ($method === 'PUT') {
        if ($id === null) {
            respond(404, ['error' => 'not found']);
        }

        $check = $pdo->prepare(
            'SELECT id FROM products WHERE id = :id'
        );
        $check->execute([':id' => $id]);

        if (!$check->fetch()) {
            respond(404, ['error' => 'not found']);
        }

        $data = validate_product(get_json_body());

        $stmt = $pdo->prepare(
            'UPDATE products
             SET name = :name, price = :price, stock = :stock
             WHERE id = :id'
        );

        $stmt->execute([
            ':name' => $data['name'],
            ':price' => $data['price'],
            ':stock' => $data['stock'],
            ':id' => $id
        ]);

        respond(200, [
            'id' => $id,
            'name' => $data['name'],
            'price' => $data['price'],
            'stock' => $data['stock']
        ]);
    }

    if ($method === 'DELETE') {
        if ($id === null) {
            respond(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare(
            'DELETE FROM products WHERE id = :id'
        );
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            respond(404, ['error' => 'not found']);
        }

        respond(200, ['deleted' => true]);
    }

    respond(405, ['error' => 'method not allowed']);

} catch (Throwable $e) {
    respond(500, ['error' => 'server error']);
}