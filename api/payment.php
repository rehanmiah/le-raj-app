<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

try {
    checkCsrf();

    $checkout = new Checkout(
        $backend,
        $catalog,
        new CheckoutStore($config['store']),
        $config
    );

    if (input('operation') === 'prepare') {
        $id = $checkout->prepare(
            'card',
            input('collectionName'),
            input('mode'),
            input('deliveryAddress')
        );
    } else {
        $id = input('id');
    }

    $payment = $checkout->beginPayment($id);

    echo json_encode([
        'id' => $id,
        'clientSecret' => $payment['clientSecret'],
        'publishableKey' => $payment['publishableKey'],
    ], JSON_THROW_ON_ERROR);

} catch (ServiceException | InvalidArgumentException $ex) {
    http_response_code(http_response_code() === 403 ? 403 : 400);

    echo json_encode([
        'error' => $ex->getMessage(),
    ]);

} catch (Throwable $ex) {
    error_log(sprintf(
        '[palace-payment] %s code=%s at %s:%d',
        get_class($ex),
        (string) $ex->getCode(),
        basename($ex->getFile()),
        $ex->getLine()
    ));
if ($ex instanceof PDOException) {
    error_log('[palace-payment] SQLite: ' . $ex->getMessage());
}
    http_response_code(500);

    echo json_encode([
        'error' => 'Payment service unavailable. Please contact the restaurant.',
    ]);
}
