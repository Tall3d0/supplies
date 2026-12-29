<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

try {
    $pdo = db();
} catch (PDOException $exception) {
    error_log('Supply store database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Database setup required</title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body class="setup-page">
        <main class="setup-card">
            <p class="eyebrow">SUPPLY ESSENTIAL</p>
            <h1>Database setup required</h1>
            <p>Start MySQL in XAMPP, then import <code>schema.sql</code> in phpMyAdmin. Reload this page after setup.</p>
            <p class="muted">The database connection details can be changed with the SUPPLY_DB_HOST, SUPPLY_DB_NAME, SUPPLY_DB_USER, and SUPPLY_DB_PASS environment variables.</p>
        </main>
    </body>
    </html>
    <?php
    exit;
}

function require_login(): int
{
    if (empty($_SESSION['user_id'])) {
        flash('error', 'Please log in before continuing to checkout.');
        redirect('?page=auth&mode=login');
    }

    return (int) $_SESSION['user_id'];
}

function render_error_page(string $title, string $message): void
{
    http_response_code(400);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($title) ?> | Supply Essential</title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body class="setup-page">
        <main class="setup-card">
            <p class="eyebrow">SUPPLY ESSENTIAL</p>
            <h1><?= e($title) ?></h1>
            <p><?= e($message) ?></p>
            <a class="button button-primary" href="index.php">Back to store</a>
        </main>
    </body>
    </html>
    <?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'signup') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $mobile = trim((string) ($_POST['mobile_number'] ?? ''));
        $address = trim((string) ($_POST['delivery_address'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if (!preg_match('/^[0-9]{11}$/D', $mobile)) {
            flash('error', 'Mobile number must contain exactly 11 digits.');
            redirect('?page=auth&mode=signup');
        }
        if ($fullName === '' || strlen($fullName) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 190 || $address === '' || strlen($address) > 500) {
            flash('error', 'Check your name, email, mobile number, and delivery address, then try again.');
            redirect('?page=auth&mode=signup');
        }
        if (strlen($password) < 8) {
            flash('error', 'Choose a password with at least 8 characters.');
            redirect('?page=auth&mode=signup');
        }
        if (!hash_equals($password, $confirmPassword)) {
            flash('error', 'The password and confirmation do not match.');
            redirect('?page=auth&mode=signup');
        }

        try {
            $statement = $pdo->prepare(
                'INSERT INTO users (full_name, email, mobile_number, delivery_address, password_hash)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $statement->execute([$fullName, $email, $mobile, $address, password_hash($password, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $pdo->lastInsertId();
            flash('success', 'Your account is ready. You can continue shopping.');
            redirect('index.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                flash('error', 'An account already uses that email address. Try logging in instead.');
                redirect('?page=auth&mode=signup');
            }
            throw $exception;
        }
    }

    if ($action === 'login') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $statement = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $statement->execute([$email]);
        $account = $statement->fetch();

        if (!$account || !password_verify($password, $account['password_hash'])) {
            flash('error', 'Email or password is incorrect.');
            redirect('?page=auth&mode=login');
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $account['id'];
        flash('success', 'Welcome back.');
        redirect('index.php');
    }

    if ($action === 'update_profile') {
        $userId = require_login();
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $mobile = trim((string) ($_POST['mobile_number'] ?? ''));
        $address = trim((string) ($_POST['delivery_address'] ?? ''));
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmNewPassword = (string) ($_POST['confirm_new_password'] ?? '');
        $passwordChangeRequested = $currentPassword !== '' || $newPassword !== '' || $confirmNewPassword !== '';

        if ($fullName === '' || strlen($fullName) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 190 || !preg_match('/^[0-9]{11}$/D', $mobile)
            || $address === '' || strlen($address) > 500) {
            flash('error', 'Check your name, email, 11-digit mobile number, and delivery address.');
            redirect('?page=profile');
        }

        if ($passwordChangeRequested) {
            if ($currentPassword === '' || $newPassword === '' || $confirmNewPassword === '') {
                flash('error', 'Enter your current password and fill in both new password fields.');
                redirect('?page=profile');
            }
            if (strlen($newPassword) < 8) {
                flash('error', 'Your new password must be at least 8 characters.');
                redirect('?page=profile');
            }
            if (!hash_equals($newPassword, $confirmNewPassword)) {
                flash('error', 'The new password and confirmation do not match.');
                redirect('?page=profile');
            }

            $passwordStatement = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
            $passwordStatement->execute([$userId]);
            $passwordAccount = $passwordStatement->fetch();
            if (!$passwordAccount || !password_verify($currentPassword, $passwordAccount['password_hash'])) {
                flash('error', 'Your current password is incorrect.');
                redirect('?page=profile');
            }
        }

        try {
            $sql = 'UPDATE users
                    SET full_name = ?, email = ?, mobile_number = ?, delivery_address = ?';
            $parameters = [$fullName, $email, $mobile, $address];
            if ($passwordChangeRequested) {
                $sql .= ', password_hash = ?';
                $parameters[] = password_hash($newPassword, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id = ?';
            $parameters[] = $userId;

            $statement = $pdo->prepare($sql);
            $statement->execute($parameters);
            flash(
                'success',
                $passwordChangeRequested
                    ? 'Your account information and password have been updated.'
                    : 'Your account information has been updated.'
            );
            redirect('?page=profile');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                flash('error', 'Another account already uses that email address.');
                redirect('?page=profile');
            }
            throw $exception;
        }
    }

    if ($action === 'logout') {
        unset($_SESSION['user_id'], $_SESSION['cart']);
        session_regenerate_id(true);
        flash('success', 'You have been logged out.');
        redirect('index.php');
    }

    if ($action === 'add_to_cart') {
        $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT);
        if (!$productId || !$quantity || $quantity < 1 || $quantity > 99) {
            flash('error', 'Choose a valid item quantity.');
            redirect('index.php');
        }

        $statement = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = ?');
        $statement->execute([$productId]);
        $product = $statement->fetch();
        if (!$product || (int) $product['stock'] < 1) {
            flash('error', 'That item is currently unavailable.');
            redirect('index.php');
        }

        $cart = $_SESSION['cart'] ?? [];
        $nextQuantity = (int) ($cart[$productId] ?? 0) + $quantity;
        if ($nextQuantity > (int) $product['stock']) {
            flash('error', 'Only ' . (int) $product['stock'] . ' of that item are currently in stock.');
            redirect('index.php');
        }

        $cart[$productId] = $nextQuantity;
        $_SESSION['cart'] = $cart;
        flash('success', $product['name'] . ' added to your cart.');
        redirect('index.php');
    }

    if ($action === 'update_cart') {
        $quantities = $_POST['quantity'] ?? [];
        if (!is_array($quantities)) {
            flash('error', 'Invalid cart update.');
            redirect('?page=cart');
        }

        $cart = $_SESSION['cart'] ?? [];
        foreach ($quantities as $productId => $rawQuantity) {
            $id = filter_var($productId, FILTER_VALIDATE_INT);
            $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
            if (!$id || $quantity === false || $quantity < 0 || $quantity > 99) {
                flash('error', 'Cart quantities must be between 0 and 99.');
                redirect('?page=cart');
            }
            if ($quantity === 0) {
                unset($cart[$id]);
            } else {
                $cart[$id] = $quantity;
            }
        }

        $_SESSION['cart'] = $cart;
        flash('success', 'Cart updated.');
        redirect('?page=cart');
    }

    if ($action === 'place_order') {
        $userId = require_login();
        $fulfillment = (string) ($_POST['fulfillment'] ?? '');
        $paymentMethod = (string) ($_POST['payment_method'] ?? '');
        if (!in_array($fulfillment, ['pickup', 'delivery'], true)
            || !in_array($paymentMethod, ['gcash', 'cod'], true)) {
            flash('error', 'Choose a valid fulfillment and payment method.');
            redirect('?page=checkout');
        }

        $items = cart_items($pdo);
        if ($items === []) {
            flash('error', 'Your cart is empty.');
            redirect('?page=cart');
        }

        $userStatement = $pdo->prepare(
            'SELECT full_name, email, mobile_number, delivery_address FROM users WHERE id = ?'
        );
        $userStatement->execute([$userId]);
        $customer = $userStatement->fetch();
        if (!$customer) {
            unset($_SESSION['user_id']);
            flash('error', 'Please log in again to continue.');
            redirect('?page=auth&mode=login');
        }

        try {
            $pdo->beginTransaction();
            $cart = $_SESSION['cart'] ?? [];
            $ids = array_values(array_filter(array_map('intval', array_keys($cart))));
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $lockStatement = $pdo->prepare(
                "SELECT id, name, price, stock FROM products WHERE id IN ($placeholders) FOR UPDATE"
            );
            $lockStatement->execute($ids);
            $lockedProducts = $lockStatement->fetchAll();
            if (count($lockedProducts) !== count($ids)) {
                throw new RuntimeException('One or more cart items are no longer available.');
            }

            $productById = [];
            $totalCents = 0;
            foreach ($lockedProducts as $product) {
                $id = (int) $product['id'];
                $quantity = (int) ($cart[$id] ?? 0);
                if ($quantity < 1 || $quantity > (int) $product['stock']) {
                    throw new RuntimeException('Stock changed for ' . $product['name'] . '. Review your cart.');
                }
                $product['quantity'] = $quantity;
                $product['line_cents'] = (int) round((float) $product['price'] * 100) * $quantity;
                $totalCents += $product['line_cents'];
                $productById[$id] = $product;
            }

            $orderNumber = 'SDS-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $deliveryAddress = $fulfillment === 'delivery' ? $customer['delivery_address'] : null;
            $orderStatement = $pdo->prepare(
                'INSERT INTO orders
                    (order_number, user_id, customer_name, customer_email, customer_mobile,
                     delivery_address, fulfillment, payment_method, total_amount)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $orderStatement->execute([
                $orderNumber,
                $userId,
                $customer['full_name'],
                $customer['email'],
                $customer['mobile_number'],
                $deliveryAddress,
                $fulfillment,
                $paymentMethod,
                number_format($totalCents / 100, 2, '.', ''),
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $itemStatement = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price, line_total)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stockStatement = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?');

            foreach ($productById as $id => $product) {
                $itemStatement->execute([
                    $orderId,
                    $id,
                    $product['name'],
                    $product['quantity'],
                    $product['price'],
                    number_format($product['line_cents'] / 100, 2, '.', ''),
                ]);
                $stockStatement->execute([$product['quantity'], $id, $product['quantity']]);
                if ($stockStatement->rowCount() !== 1) {
                    throw new RuntimeException('Stock changed while placing your order. Please review your cart.');
                }
            }

            $notificationStatement = $pdo->prepare(
                "INSERT INTO notifications (user_id, order_id, event_type) VALUES (?, ?, 'order_placed')"
            );
            $notificationStatement->execute([$userId, $orderId]);

            $pdo->commit();
            unset($_SESSION['cart']);
            redirect('?page=order&id=' . $orderId);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof RuntimeException) {
                flash('error', $exception->getMessage());
                redirect('?page=cart');
            }
            throw $exception;
        }
    }

    if ($action === 'demo_confirm_payment') {
        $userId = require_login();
        if (!DEMO_MODE) {
            render_error_page('Payment confirmation unavailable', 'Payment confirmation is disabled. Use a configured payment provider or verify payment through your store workflow.');
        }
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$orderId) {
            flash('error', 'Invalid order.');
            redirect('index.php');
        }

        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                "UPDATE orders SET payment_status = 'paid', paid_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND user_id = ? AND payment_status = 'pending'"
            );
            $statement->execute([$orderId, $userId]);
            $paymentConfirmed = $statement->rowCount() === 1;
            if ($paymentConfirmed) {
                $notificationStatement = $pdo->prepare(
                    "INSERT INTO notifications (user_id, order_id, event_type)
                     VALUES (?, ?, 'payment_confirmed')"
                );
                $notificationStatement->execute([$userId, $orderId]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        if (!$paymentConfirmed) {
            flash('error', 'This order could not be marked paid. It may already be paid or unavailable.');
        } else {
            flash('success', 'Demo payment confirmed. Your receipt is ready.');
        }
        redirect('?page=order&id=' . $orderId);
    }

    render_error_page('Action not found', 'The requested store action is not available.');
}

$user = current_user($pdo);
$page = (string) ($_GET['page'] ?? 'home');
$allowedPages = ['home', 'auth', 'cart', 'checkout', 'order', 'profile', 'my_orders', 'notifications'];
if (!in_array($page, $allowedPages, true)) {
    $page = 'home';
}
if ($page === 'profile' && !$user) {
    flash('error', 'Log in to view and edit your profile.');
    redirect('?page=auth&mode=login');
}
if ($page === 'my_orders' && !$user) {
    flash('error', 'Log in to view your orders.');
    redirect('?page=auth&mode=login');
}
if ($page === 'notifications' && !$user) {
    flash('error', 'Log in to view your notifications.');
    redirect('?page=auth&mode=login');
}
$cartItems = cart_items($pdo);
$cartCount = 0;
$cartTotal = 0;
foreach ($cartItems as $cartItem) {
    $cartCount += (int) $cartItem['quantity'];
    $cartTotal += (int) $cartItem['line_total'];
}
$flashMessage = take_flash();
$authMode = (string) ($_GET['mode'] ?? 'login');
$authMode = in_array($authMode, ['login', 'signup'], true) ? $authMode : 'login';

$myOrders = [];
if ($page === 'my_orders') {
    $ordersStatement = $pdo->prepare(
        'SELECT id, order_number, fulfillment, payment_method, payment_status,
                order_status, total_amount, created_at
         FROM orders
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $ordersStatement->execute([$user['id']]);
    $myOrders = $ordersStatement->fetchAll();
}

$notifications = [];
if ($page === 'notifications') {
    $notificationsStatement = $pdo->prepare(
        'SELECT n.id, n.event_type, n.created_at, n.read_at,
                o.id AS order_id, o.order_number, o.fulfillment, o.payment_method,
                o.payment_status, o.order_status, o.total_amount
         FROM notifications n
         INNER JOIN orders o ON o.id = n.order_id
         WHERE n.user_id = ?
         ORDER BY n.created_at DESC, n.id DESC'
    );
    $notificationsStatement->execute([$user['id']]);
    $notifications = $notificationsStatement->fetchAll();

    $markReadStatement = $pdo->prepare(
        'UPDATE notifications SET read_at = CURRENT_TIMESTAMP
         WHERE user_id = ? AND read_at IS NULL'
    );
    $markReadStatement->execute([$user['id']]);
}

$unreadNotificationCount = 0;
if ($user) {
    $unreadStatement = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL'
    );
    $unreadStatement->execute([$user['id']]);
    $unreadNotificationCount = (int) $unreadStatement->fetchColumn();
}

$order = null;
$orderItems = [];
if ($page === 'order') {
    $orderId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$user || !$orderId) {
        render_error_page('Order not found', 'Log in with the account that placed this order to view it.');
    }
    $orderStatement = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND user_id = ?');
    $orderStatement->execute([$orderId, $user['id']]);
    $order = $orderStatement->fetch();
    if (!$order) {
        render_error_page('Order not found', 'This order does not exist or is not linked to your account.');
    }
    $orderItemsStatement = $pdo->prepare(
        'SELECT product_name, quantity, unit_price, line_total FROM order_items WHERE order_id = ? ORDER BY id'
    );
    $orderItemsStatement->execute([$orderId]);
    $orderItems = $orderItemsStatement->fetchAll();
}

$search = trim((string) ($_GET['q'] ?? ''));
$products = [];
$categories = [];
$selectedCategory = '';
if ($page === 'home') {
    $categoryStatement = $pdo->query('SELECT DISTINCT category FROM products ORDER BY category');
    $categories = array_column($categoryStatement->fetchAll(), 'category');
    $requestedCategory = trim((string) ($_GET['category'] ?? ''));
    if (in_array($requestedCategory, $categories, true)) {
        $selectedCategory = $requestedCategory;
    }

    $conditions = [];
    $parameters = [];
    if ($search !== '') {
        $conditions[] = '(name LIKE ? OR category LIKE ? OR description LIKE ?)';
        $term = '%' . $search . '%';
        array_push($parameters, $term, $term, $term);
    }
    if ($selectedCategory !== '') {
        $conditions[] = 'category = ?';
        $parameters[] = $selectedCategory;
    }

    $sql = 'SELECT id, name, category, description, price, stock FROM products';
    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY category, name';
    $productStatement = $pdo->prepare($sql);
    $productStatement->execute($parameters);
    $products = $productStatement->fetchAll();
}

$categoryIcons = [
    'Paper & notebooks' => '📒',
    'Writing' => '✏️',
    'Art supplies' => '🎨',
    'Daily essentials' => '🎒',
    'Office supplies' => '📌',
    'Bags & backpacks' => '🎒',
    'Math supplies' => '📐',
    'Lunch & hydration' => '🥤',
];
$productImages = [
    'Classic ruled notebook' => 'assets/images/notebook.jpg',
    'Ballpoint pen set (5)' => 'assets/images/writing.jpg',
    'HB pencils (10)' => 'assets/images/writing.jpg',
    'Colored pencil set' => 'assets/images/art-supplies.jpg',
    'Clear book (20 pockets)' => 'assets/images/school-supplies.jpg',
    'Everyday water bottle' => 'assets/images/water-bottle.jpg',
    'Canvas pencil case' => 'assets/images/school-supplies.jpg',
    'Sticky notes (3 pads)' => 'assets/images/notebook.jpg',
    'School backpack' => 'assets/images/backpack-unsplash.jpg',
    'Pocket calculator' => 'assets/images/calculator.jpg',
    'Geometry set' => 'assets/images/calculator.jpg',
    'Watercolor brush set' => 'assets/images/art-supplies.jpg',
    'Lunch container' => 'assets/images/school-supplies.jpg',
    'Insulated lunch bottle' => 'assets/images/water-bottle.jpg',
];
$categoryImages = [
    'Paper & notebooks' => 'assets/images/notebook.jpg',
    'Writing' => 'assets/images/writing.jpg',
    'Art supplies' => 'assets/images/art-supplies.jpg',
    'Daily essentials' => 'assets/images/school-supplies.jpg',
    'Office supplies' => 'assets/images/school-supplies.jpg',
    'Bags & backpacks' => 'assets/images/backpack-unsplash.jpg',
    'Math supplies' => 'assets/images/calculator.jpg',
    'Lunch & hydration' => 'assets/images/water-bottle.jpg',
];
$allProductsUrl = '?page=home' . ($search !== '' ? '&q=' . rawurlencode($search) : '') . '#products';
$flashClass = $flashMessage ? ($flashMessage['type'] === 'success' ? 'notice-success' : 'notice-error') : '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Shop school and daily supplies with pickup or delivery options.">
    <title><?= $page === 'order' && $order ? 'Order ' . e($order['order_number']) : 'School & Daily Supplies' ?> | Supply Essential</title>
    <link rel="stylesheet" href="style.css">
    <script src="app.js" defer></script>
</head>
<body>
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="index.php" aria-label="Supply Essential home">
            <span class="brand-mark">S</span>
            <span><strong>Supply Essential</strong><small>School &amp; everyday essentials</small></span>
        </a>
        <div class="header-tools">
            <form class="search-form" method="get" action="index.php" role="search">
                <input type="hidden" name="page" value="home">
                <label class="sr-only" for="store-search">Search items</label>
                <span aria-hidden="true">⌕</span>
                <input id="store-search" type="search" name="q" value="<?= e($search) ?>" placeholder="Search notebooks, pens...">
                <button class="search-button" type="submit">Search</button>
            </form>
            <nav class="account-nav" aria-label="Account and shopping">
                <a class="nav-link" href="?page=cart">Cart <span class="cart-count"><?= $cartCount ?></span></a>
                <?php if ($user): ?>
                    <a class="nav-link" href="?page=profile">Profile</a>
                    <a class="nav-link notification-nav-link" href="?page=notifications">
                        Notifications
                        <?php if ($unreadNotificationCount > 0): ?>
                            <span class="notification-count"><?= $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount ?></span>
                        <?php endif; ?>
                    </a>
                    <a class="nav-link" href="?page=my_orders">My Orders</a>
                    <a class="nav-link" href="index.php#products">Shop</a>
                    <form method="post" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="logout">
                        <button class="button button-quiet" type="submit">Log out</button>
                    </form>
                <?php else: ?>
                    <a class="nav-link" href="?page=auth&amp;mode=login#auth">Log in</a>
                    <a class="button button-primary button-small" href="?page=auth&amp;mode=signup#auth">Sign up</a>
                <?php endif; ?>
            </nav>
        </div>
    </div>
</header>

<main class="page-shell">
    <?php if ($flashMessage): ?>
        <div class="notice <?= e($flashClass) ?>" role="status"><?= e($flashMessage['message']) ?></div>
    <?php endif; ?>

    <?php if ($page === 'home'): ?>
        <section class="hero">
            <div class="hero-copy">
                <p class="eyebrow">A LITTLE MORE READY FOR EVERY DAY</p>
                <h1>Good supplies.<br><span>Great school days.</span></h1>
                <p>Find classroom favorites and everyday essentials, all in one convenient shop.</p>
                <a class="button button-light" href="#products">Browse supplies <span aria-hidden="true">↓</span></a>
                <div class="hero-perks"><span>✓ Easy ordering</span><span>✓ Pickup or delivery</span></div>
            </div>
            <div class="hero-art" aria-hidden="true">
                <div class="hero-sun"></div><div class="hero-notebook">✎</div>
                <div class="hero-pencil">✏</div><div class="hero-note">Ready,<br>set, learn!</div>
                <div class="hero-dot dot-one"></div><div class="hero-dot dot-two"></div>
            </div>
        </section>

        <section class="section-block" id="products">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">THE STORE</p>
                    <h2><?= $selectedCategory !== '' ? e($selectedCategory) : ($search !== '' ? 'Search results' : 'Supplies for your day') ?></h2>
                    <?php if ($search !== ''): ?><p class="muted">Showing matches for “<?= e($search) ?>”.</p><?php endif; ?>
                </div>
                <span class="item-count"><?= count($products) ?> items</span>
            </div>
            <nav class="category-filters" aria-label="Filter products by category">
                <a class="category-chip <?= $selectedCategory === '' ? 'active' : '' ?>" href="<?= e($allProductsUrl) ?>">All items</a>
                <?php foreach ($categories as $category): ?>
                    <?php $categoryUrl = '?page=home&category=' . rawurlencode($category) . ($search !== '' ? '&q=' . rawurlencode($search) : '') . '#products'; ?>
                    <a class="category-chip <?= $selectedCategory === $category ? 'active' : '' ?>" href="<?= e($categoryUrl) ?>"><?= e($category) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ($products): ?>
                <div class="product-grid">
                    <?php foreach ($products as $product): ?>
                        <?php $imagePath = $productImages[$product['name']] ?? $categoryImages[$product['category']] ?? 'assets/images/school-supplies.jpg'; ?>
                        <article class="product-card">
                            <div class="product-art">
                                <img src="<?= e($imagePath) ?>" alt="<?= e($product['name']) ?>" loading="lazy" decoding="async">
                                <small><?= e($product['category']) ?></small>
                            </div>
                            <div class="product-info">
                                <h3><?= e($product['name']) ?></h3>
                                <p><?= e($product['description']) ?></p>
                                <div class="product-bottom">
                                    <div><strong><?= money((int) round((float) $product['price'] * 100)) ?></strong>
                                        <small><?= (int) $product['stock'] > 0 ? (int) $product['stock'] . ' in stock' : 'Out of stock' ?></small>
                                    </div>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="add_to_cart">
                                        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                        <input type="hidden" name="quantity" value="1">
                                        <button class="button button-add" type="submit" <?= (int) $product['stock'] < 1 ? 'disabled' : '' ?>>
                                            <?= (int) $product['stock'] > 0 ? 'Add to cart +' : 'Unavailable' ?>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state"><span>⌕</span><h3>No matching supplies</h3><p>Try another search, or browse all of our items.</p><a class="button button-primary" href="index.php">View all items</a></div>
            <?php endif; ?>
        </section>

        <section class="service-strip">
            <div><span class="service-icon">🛍</span><strong>Simple checkout</strong><small>Review your cart before placing an order.</small></div>
            <div><span class="service-icon">📍</span><strong>Pickup or delivery</strong><small>Choose the option that works for you.</small></div>
            <div><span class="service-icon">💳</span><strong>Flexible payment</strong><small>GCash or cash on delivery / pickup.</small></div>
        </section>
        <div class="dashboard-back-row">
            <button class="button button-outline" id="dashboard-back" type="button">
                <span aria-hidden="true">←</span> Back
            </button>
        </div>

    <?php elseif ($page === 'auth'): ?>
        <section class="auth-layout" id="auth">
            <div class="auth-intro">
                <p class="eyebrow">YOUR STORE ACCOUNT</p>
                <h1>Shopping made<br><span>simple.</span></h1>
                <p>Create an account to save your delivery details and keep checkout easy.</p>
                <div class="auth-note"><span>✓</span> One account for your cart and orders</div>
                <div class="auth-note"><span>✓</span> Choose pickup or delivery at checkout</div>
            </div>
            <div class="auth-card">
                <div class="auth-tabs">
                    <a class="<?= $authMode === 'login' ? 'active' : '' ?>" href="?page=auth&amp;mode=login#auth">Log in</a>
                    <a class="<?= $authMode === 'signup' ? 'active' : '' ?>" href="?page=auth&amp;mode=signup#auth">Create account</a>
                </div>
                <?php if ($authMode === 'signup'): ?>
                    <h2>Create your account</h2>
                    <p class="muted">All fields are required.</p>
                    <form method="post" class="form-stack" id="signup-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="signup">
                        <label>Full name<input name="full_name" type="text" autocomplete="name" maxlength="120" required></label>
                        <label>Email address<input name="email" type="email" autocomplete="email" maxlength="190" placeholder="sample@gmail.com" required></label>
                        <label>Mobile number<input name="mobile_number" type="text" inputmode="numeric" autocomplete="tel-national" minlength="11" maxlength="11" pattern="[0-9]{11}" title="Enter exactly 11 digits." placeholder="09XXXXXXXXX" required></label>
                        <label>Delivery address<textarea name="delivery_address" autocomplete="street-address" maxlength="500" rows="2" placeholder="House no, Purok, Barangay, Municipality" required></textarea></label>
                        <div class="form-row">
                            <label>Password<input name="password" type="password" autocomplete="new-password" minlength="8" required></label>
                            <label>Confirm password<input name="confirm_password" type="password" autocomplete="new-password" minlength="8" required></label>
                        </div>
                        <button class="button button-primary button-wide" type="submit">Create account</button>
                    </form>
                <?php else: ?>
                    <h2>Welcome back</h2>
                    <p class="muted">Log in to continue to your cart and orders.</p>
                    <form method="post" class="form-stack">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="login">
                        <label>Email address<input name="email" type="email" autocomplete="email" required></label>
                        <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
                        <button class="button button-primary button-wide" type="submit">Log in</button>
                    </form>
                    <p class="form-footnote">New to Supply Essential? <a href="?page=auth&amp;mode=signup#auth">Create an account</a></p>
                <?php endif; ?>
            </div>
        </section>
        <div class="page-back-row">
            <a class="button button-outline" href="index.php#products"><span aria-hidden="true">←</span> Back to store items</a>
        </div>

    <?php elseif ($page === 'notifications' && $user): ?>
        <section class="content-panel">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">ACCOUNT UPDATES</p>
                    <h1>Notifications</h1>
                    <p class="muted">Your order and payment transaction records.</p>
                </div>
                <a class="text-link" href="?page=my_orders">View all orders →</a>
            </div>
            <?php if ($notifications): ?>
                <div class="notification-list">
                    <?php foreach ($notifications as $notification): ?>
                        <?php $isPaymentNotice = $notification['event_type'] === 'payment_confirmed'; ?>
                        <article class="notification-record <?= $notification['read_at'] === null ? 'is-unread' : '' ?>">
                            <span class="notification-record-icon" aria-hidden="true"><?= $isPaymentNotice ? '✓' : '🧾' ?></span>
                            <div class="notification-record-copy">
                                <div class="notification-record-heading">
                                    <h2><?= $isPaymentNotice ? 'Payment confirmed' : 'Order placed' ?></h2>
                                    <?php if ($notification['read_at'] === null): ?><span class="unread-label">New</span><?php endif; ?>
                                </div>
                                <p><?= $isPaymentNotice ? 'Payment was recorded for transaction ' : 'A transaction record was created for order ' ?><strong><?= e($notification['order_number']) ?></strong>.</p>
                                <div class="notification-record-meta">
                                    <span><?= e(date('M j, Y · g:i A', strtotime($notification['created_at']))) ?></span>
                                    <span><?= $notification['fulfillment'] === 'pickup' ? 'Store pickup' : 'Delivery' ?></span>
                                    <span><?= $notification['payment_method'] === 'gcash' ? 'GCash' : 'Cash on delivery / pickup' ?></span>
                                    <span><?= $notification['payment_status'] === 'paid' ? 'Paid' : 'Payment pending' ?></span>
                                </div>
                            </div>
                            <div class="notification-record-total">
                                <strong><?= money((int) round((float) $notification['total_amount'] * 100)) ?></strong>
                                <a class="button button-outline button-small" href="?page=order&amp;id=<?= (int) $notification['order_id'] ?>">Transaction details</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state"><span>🔔</span><h2>No notifications yet</h2><p>Order and payment transaction records will appear here.</p><a class="button button-primary" href="index.php#products">Shop supplies</a></div>
            <?php endif; ?>
        </section>

    <?php elseif ($page === 'my_orders' && $user): ?>
        <section class="content-panel">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">YOUR ACCOUNT</p>
                    <h1>My Orders</h1>
                    <p class="muted">Review your order status, payment, and receipts.</p>
                </div>
                <a class="text-link" href="index.php#products">Shop supplies →</a>
            </div>
            <?php if ($myOrders): ?>
                <div class="orders-list">
                    <?php foreach ($myOrders as $customerOrder): ?>
                        <article class="order-list-item">
                            <div class="order-list-details">
                                <strong><?= e($customerOrder['order_number']) ?></strong>
                                <small><?= e(date('M j, Y · g:i A', strtotime($customerOrder['created_at']))) ?></small>
                                <span><?= $customerOrder['fulfillment'] === 'pickup' ? 'Store pickup' : 'Delivery' ?> · <?= $customerOrder['payment_method'] === 'gcash' ? 'GCash' : 'Cash on delivery / pickup' ?></span>
                            </div>
                            <div class="order-list-status">
                                <span class="status-pill <?= $customerOrder['payment_status'] === 'paid' ? 'status-paid' : 'status-pending' ?>">
                                    <?= $customerOrder['payment_status'] === 'paid' ? 'Paid' : 'Payment pending' ?>
                                </span>
                                <span class="order-status"><?= e(ucfirst($customerOrder['order_status'])) ?></span>
                            </div>
                            <div class="order-list-total">
                                <strong><?= money((int) round((float) $customerOrder['total_amount'] * 100)) ?></strong>
                                <a class="button button-outline button-small" href="?page=order&amp;id=<?= (int) $customerOrder['id'] ?>">View details</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state"><span>📦</span><h2>No orders yet</h2><p>Your placed orders will appear here.</p><a class="button button-primary" href="index.php#products">Shop supplies</a></div>
            <?php endif; ?>
        </section>

    <?php elseif ($page === 'profile' && $user): ?>
        <section class="content-panel profile-panel">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">YOUR ACCOUNT</p>
                    <h1>Profile information</h1>
                    <p class="muted">Update the details used for your account and delivery.</p>
                </div>
            </div>
            <form method="post" class="form-stack profile-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">
                <label>Full name
                    <input name="full_name" type="text" autocomplete="name" maxlength="120" value="<?= e($user['full_name']) ?>" required>
                </label>
                <label>Email address
                    <input name="email" type="email" autocomplete="email" maxlength="190" value="<?= e($user['email']) ?>" required>
                </label>
                <label>Mobile number
                    <input name="mobile_number" type="text" inputmode="numeric" autocomplete="tel-national" minlength="11" maxlength="11" pattern="[0-9]{11}" title="Enter exactly 11 digits." value="<?= e($user['mobile_number']) ?>" required>
                </label>
                <label>Delivery address
                    <textarea name="delivery_address" autocomplete="street-address" maxlength="500" rows="3" placeholder="House no, Purok, Barangay, Municipality" required><?= e($user['delivery_address']) ?></textarea>
                </label>
                <div class="password-section">
                    <h2>Change password</h2>
                    <p class="muted">Leave these fields blank to keep your current password.</p>
                </div>
                <label>Current password
                    <span class="password-input-wrap">
                        <input id="current-password" name="current_password" type="password" autocomplete="current-password">
                        <button class="password-toggle" type="button" data-toggle-password="current-password" data-password-label="Current password" aria-label="Show current password" aria-pressed="false">Show</button>
                    </span>
                </label>
                <label>New password
                    <span class="password-input-wrap">
                        <input id="new-password" name="new_password" type="password" autocomplete="new-password" minlength="8">
                        <button class="password-toggle" type="button" data-toggle-password="new-password" data-password-label="New password" aria-label="Show new password" aria-pressed="false">Show</button>
                    </span>
                </label>
                <label>Confirm new password
                    <span class="password-input-wrap">
                        <input id="confirm-new-password" name="confirm_new_password" type="password" autocomplete="new-password" minlength="8">
                        <button class="password-toggle" type="button" data-toggle-password="confirm-new-password" data-password-label="Confirm new password" aria-label="Show confirm new password" aria-pressed="false">Show</button>
                    </span>
                </label>
                <button class="button button-primary" type="submit">Save changes</button>
            </form>
            <div class="page-back-row">
                <a class="button button-outline" href="index.php#products"><span aria-hidden="true">←</span> Back to store items</a>
            </div>
        </section>

    <?php elseif ($page === 'cart'): ?>
        <section class="content-panel">
            <div class="section-heading">
                <div><p class="eyebrow">YOUR SELECTION</p><h1>Your cart</h1></div>
                <a class="text-link" href="index.php">← Continue shopping</a>
            </div>
            <?php if ($cartItems): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_cart">
                    <div class="cart-list">
                        <?php foreach ($cartItems as $item): ?>
                            <div class="cart-row">
                                <div class="cart-product-icon"><?= e($categoryIcons[$item['category']] ?? '📦') ?></div>
                                <div class="cart-product-name"><strong><?= e($item['name']) ?></strong><small><?= money((int) round((float) $item['price'] * 100)) ?> each · <?= (int) $item['stock'] ?> in stock</small></div>
                                <label class="quantity-label">Qty<input type="number" name="quantity[<?= (int) $item['id'] ?>]" value="<?= (int) $item['quantity'] ?>" min="0" max="<?= min(99, (int) $item['stock']) ?>"></label>
                                <strong class="line-total"><?= money((int) $item['line_total']) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="cart-summary">
                        <button class="button button-outline" type="submit">Update cart</button>
                        <div class="cart-total"><span>Subtotal</span><strong><?= money($cartTotal) ?></strong></div>
                    </div>
                </form>
                <div class="checkout-callout"><div><strong>Ready to check out?</strong><small>Choose pickup or delivery and your preferred payment.</small></div>
                    <a class="button button-primary" href="?page=checkout">Continue to checkout <span aria-hidden="true">→</span></a></div>
            <?php else: ?>
                <div class="empty-state"><span>🛒</span><h2>Your cart is waiting</h2><p>Add a few school or everyday essentials to get started.</p><a class="button button-primary" href="index.php#products">Browse supplies</a></div>
            <?php endif; ?>
            <div class="page-back-row">
                <a class="button button-outline" href="index.php#products"><span aria-hidden="true">←</span> Back to store items</a>
            </div>
        </section>

    <?php elseif ($page === 'checkout'): ?>
        <?php if (!$user): ?>
            <section class="empty-state checkout-login"><span>👋</span><h1>Log in to check out</h1><p>Your cart will be saved while you sign in or create an account.</p><a class="button button-primary" href="?page=auth&amp;mode=login">Log in or sign up</a></section>
        <?php elseif (!$cartItems): ?>
            <section class="empty-state checkout-login"><span>🛒</span><h1>Your cart is empty</h1><p>Add items before continuing to checkout.</p><a class="button button-primary" href="index.php">Browse supplies</a></section>
        <?php else: ?>
            <section class="checkout-layout">
                <div class="checkout-main">
                    <p class="eyebrow">ALMOST THERE</p><h1>Checkout</h1>
                    <form method="post" class="checkout-form" id="checkout-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="place_order">
                        <fieldset class="choice-fieldset">
                            <legend><span class="step-number">1</span> How would you like to get your order?</legend>
                            <label class="choice-card">
                                <input type="radio" name="fulfillment" value="pickup" checked>
                                <span class="choice-content"><strong>Store pickup</strong><small>Collect your order from the store.</small></span>
                                <span class="choice-price">Free</span>
                            </label>
                            <label class="choice-card">
                                <input type="radio" name="fulfillment" value="delivery">
                                <span class="choice-content"><strong>Delivery</strong><small>Delivered to your saved address.</small></span>
                                <span class="choice-price">Address on file</span>
                            </label>
                            <div class="address-note" id="delivery-address">
                                <strong>Delivery address</strong><span><?= e($user['delivery_address']) ?></span>
                            </div>
                        </fieldset>
                        <fieldset class="choice-fieldset">
                            <legend><span class="step-number">2</span> Choose a payment method</legend>
                            <label class="choice-card">
                                <input type="radio" name="payment_method" value="gcash" checked>
                                <span class="payment-badge gcash-badge">G</span>
                                <span class="choice-content"><strong>GCash</strong><small>Online payment. A real gateway is not connected in this demo.</small></span>
                            </label>
                            <label class="choice-card">
                                <input type="radio" name="payment_method" value="cod">
                                <span class="payment-badge cash-badge">₱</span>
                                <span class="choice-content"><strong>Cash on delivery / pickup</strong><small>Pay cash when you receive or collect your order.</small></span>
                            </label>
                        </fieldset>
                        <button class="button button-primary button-wide" type="submit">Place order · <?= money($cartTotal) ?></button>
                        <p class="muted tiny">You can review your order status after placing it. A receipt is shown after payment is confirmed.</p>
                    </form>
                </div>
                <aside class="order-summary">
                    <p class="eyebrow">ORDER SUMMARY</p><h2>Your items</h2>
                    <?php foreach ($cartItems as $item): ?>
                        <div class="summary-row"><span><?= (int) $item['quantity'] ?> × <?= e($item['name']) ?></span><strong><?= money((int) $item['line_total']) ?></strong></div>
                    <?php endforeach; ?>
                    <div class="summary-total"><span>Total</span><strong><?= money($cartTotal) ?></strong></div>
                    <a class="text-link" href="?page=cart">Edit cart</a>
                </aside>
            </section>
        <?php endif; ?>

    <?php elseif ($page === 'order' && $order): ?>
        <section class="order-page">
            <div class="order-heading">
                <p class="eyebrow"><?= $order['payment_status'] === 'paid' ? 'PAYMENT CONFIRMED' : 'ORDER PLACED' ?></p>
                <h1><?= $order['payment_status'] === 'paid' ? 'Your receipt is ready.' : 'Thanks for your order.' ?></h1>
                <p><?= $order['payment_status'] === 'paid' ? 'Keep this receipt for your records.' : 'Your order is saved. The receipt will be available after payment is confirmed.' ?></p>
            </div>
            <div class="receipt-card <?= $order['payment_status'] === 'paid' ? 'receipt-ready' : '' ?>">
                <div class="receipt-top">
                    <div><p class="eyebrow">SUPPLY ESSENTIAL</p><h2><?= $order['payment_status'] === 'paid' ? 'Payment receipt' : 'Order summary' ?></h2></div>
                    <span class="status-pill <?= $order['payment_status'] === 'paid' ? 'status-paid' : 'status-pending' ?>"><?= $order['payment_status'] === 'paid' ? 'Paid' : 'Payment pending' ?></span>
                </div>
                <div class="receipt-meta">
                    <div><small>Order number</small><strong><?= e($order['order_number']) ?></strong></div>
                    <div><small>Placed</small><strong><?= e(date('M j, Y · g:i A', strtotime($order['created_at']))) ?></strong></div>
                    <div><small>Customer</small><strong><?= e($order['customer_name']) ?></strong></div>
                    <div><small>Fulfillment</small><strong><?= $order['fulfillment'] === 'pickup' ? 'Store pickup' : 'Delivery' ?></strong></div>
                    <?php if ($order['delivery_address']): ?><div class="receipt-address"><small>Delivery address</small><strong><?= e($order['delivery_address']) ?></strong></div><?php endif; ?>
                    <div><small>Payment method</small><strong><?= $order['payment_method'] === 'gcash' ? 'GCash' : 'Cash on delivery / pickup' ?></strong></div>
                </div>
                <div class="receipt-lines">
                    <?php foreach ($orderItems as $item): ?>
                        <div class="summary-row"><span><?= (int) $item['quantity'] ?> × <?= e($item['product_name']) ?></span><strong><?= money((int) round((float) $item['line_total'] * 100)) ?></strong></div>
                    <?php endforeach; ?>
                </div>
                <div class="summary-total"><span>Total <?= $order['payment_status'] === 'paid' ? 'paid' : 'due' ?></span><strong><?= money((int) round((float) $order['total_amount'] * 100)) ?></strong></div>
                <?php if ($order['payment_status'] !== 'paid'): ?>
                    <div class="payment-pending-note">
                        <strong><?= $order['payment_method'] === 'gcash' ? 'GCash payment is pending.' : 'Cash is due at handoff.' ?></strong>
                        <span><?= DEMO_MODE ? 'For this local demo only, use the button below to simulate payment confirmation. No money is transferred.' : 'Payment must be verified by your configured payment provider or store staff.' ?></span>
                    </div>
                    <?php if (DEMO_MODE): ?>
                        <form method="post" class="demo-payment">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="demo_confirm_payment">
                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                            <button class="button button-primary button-wide" type="submit">
                                <?= $order['payment_method'] === 'gcash' ? 'Simulate GCash payment' : 'Simulate cash collected' ?>
                            </button>
                            <small>Demo only — this does not charge or transfer money.</small>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="receipt-paid-note">Payment confirmed on <?= e(date('M j, Y · g:i A', strtotime($order['paid_at']))) ?>. Thank you for shopping with us.</div>
                    <button class="button button-outline print-button" type="button" onclick="window.print()">Print receipt</button>
                <?php endif; ?>
            </div>
            <a class="text-link back-to-store" href="index.php">← Back to store</a>
        </section>
    <?php endif; ?>
</main>

<footer class="site-footer">
    <div><a class="brand footer-brand" href="index.php"><span class="brand-mark">S</span><span><strong>Supply Essential</strong><small>School &amp; everyday essentials</small></span></a>
        <p>Thoughtful supplies for school, work, and all the in-between.</p></div>
    <span>© <?= date('Y') ?> Supply Essential · Local demo store</span>
</footer>
</body>
</html>
