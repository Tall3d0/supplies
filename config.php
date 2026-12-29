<?php
declare(strict_types=1);

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

define('DB_HOST', getenv('SUPPLY_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('SUPPLY_DB_NAME') ?: 'school_daily_supply');
define('DB_USER', getenv('SUPPLY_DB_USER') ?: 'root');
define('DB_PASS', getenv('SUPPLY_DB_PASS') ?: '');
define('DEMO_MODE', filter_var(getenv('SUPPLY_DEMO_MODE') ?: 'true', FILTER_VALIDATE_BOOLEAN));

function db(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $connection = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your session expired. Reload the page and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $message = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $message;
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function current_user(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $statement = $pdo->prepare(
        'SELECT id, full_name, email, mobile_number, delivery_address
         FROM users WHERE id = ?'
    );
    $statement->execute([(int) $_SESSION['user_id']]);
    $user = $statement->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function cart_items(PDO $pdo): array
{
    $cart = $_SESSION['cart'] ?? [];
    if (!is_array($cart) || $cart === []) {
        return [];
    }

    $ids = array_values(array_filter(array_map('intval', array_keys($cart))));
    if ($ids === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = $pdo->prepare(
        "SELECT id, name, category, description, price, stock
         FROM products WHERE id IN ($placeholders) ORDER BY name"
    );
    $statement->execute($ids);

    $items = [];
    foreach ($statement->fetchAll() as $product) {
        $product['quantity'] = max(1, (int) ($cart[$product['id']] ?? 1));
        $product['line_total'] = (int) round((float) $product['price'] * 100) * $product['quantity'];
        $items[] = $product;
    }

    return $items;
}

function money(int $cents): string
{
    return '₱' . number_format($cents / 100, 2);
}
